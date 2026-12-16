<?php

declare(strict_types=1);

// Onboarding com as informações do cliente (16/12/2026): cartão na aba Onboarding, leitura do escritório e ficha.

function ocart_marcar(Nucleo $n, int $id): void
{
    $n->pdo->prepare('UPDATE clientes SET em_onboarding = 1 WHERE id = ?')->execute([$id]);
}

function ocart_mcp(Nucleo $n, string $agente, string $ferramenta, array $args = []): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

t('v47: cliente em onboarding não aparece em Clientes; aparece com comOnboarding', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'PADARIA TESTE', 'dias' => ['segunda'], 'turno' => 'manha']);
    ocart_marcar($n, $id);
    eq([], array_column($n->clientes->listar($ana), 'id'), 'fora da lista padrão');
    eq([$id], array_column($n->clientes->listar($ana, null, true), 'id'), 'aparece com comOnboarding');
    eq(1, $n->clientes->buscar($ana, $id)['em_onboarding']);
    eq([], $n->clientes->buscar($ana, $id)['onboarding'], 'JSON vazio vira []');
    eq('', $n->clientes->buscar($ana, $id)['slug']);
});

t('v47: migração não marca clientes que já existem', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'ANTIGO', 'dias' => ['segunda'], 'turno' => 'manha']);
    $n->pdo->exec('PRAGMA user_version = 46');
    Db::migrate($n->pdo);
    eq(0, $n->clientes->buscar($ana, $id)['em_onboarding']);
});

t('v47: em onboarding (mesmo ativo) fica fora da Minha semana, da carteira das Metas e das ferramentas', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    ocart_marcar($n, $ids['bill']);
    $semana = $n->semana->semana($ana);
    $naSemana = array_merge(array_column($semana['sem_dia'], 'id'), ...array_map(fn ($d) => array_column($d, 'id'), array_values($semana['dias'])));
    ok(!in_array($ids['bill'], $naSemana, true), 'fora da Minha semana');
    ok(in_array($ids['lav'], $naSemana, true), 'os outros continuam');
    eq([], array_values(array_filter(array_column($n->semana->candidatos($ana, 'sexta'), 'id'), fn ($i) => $i === $ids['bill'])), 'fora dos candidatos');

    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $carteira = array_map('intval', $n->pdo->query("SELECT cliente_id FROM metas_carteira WHERE data = '2026-12-14'")->fetchAll(PDO::FETCH_COLUMN));
    ok(!in_array($ids['bill'], $carteira, true), 'fora da carteira das Metas');

    $lista = ocart_mcp($n, 'gestor_trafego', 'listar_clientes')['structuredContent'];
    ok(!in_array($ids['bill'], array_column($lista['clientes'], 'id'), true), 'fora do listar_clientes');
    $busca = ocart_mcp($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => 'BILL'])['structuredContent'];
    eq([], array_column(is_array($busca['clientes'] ?? null) ? $busca['clientes'] : $busca, 'id'), 'fora do buscar_cliente');
});
