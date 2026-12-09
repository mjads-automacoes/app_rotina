<?php

declare(strict_types=1);

// Esteira de Sites (site automático, 09/12/2026): todo cliente com LP no plano recebe o site em até 7 dias.

function sites_cliente(Nucleo $n, array $gestor, string $nome, string $entregavel = 'Tráfego + LP', string $status = 'ativo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids[$entregavel]]);
}

t('sites: onboarding de cliente com LP cria o cartão em Na fila com prazo de 7 dias', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Oficina Nova', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $s = $n->sites->cartoes($admin);
    eq(1, count($s));
    eq(['na_fila', '2026-12-16', 'Ana'], [$s[0]['coluna'], $s[0]['prazo'], $s[0]['gestor_nome']]);
    // cliente sem LP nao entra
    $d = sites_cliente($n, $ana, 'Só Tráfego', 'Tráfego', 'novo');
    $n->onboarding->concluir($ana, $d, new DateTimeImmutable('2026-12-09 10:00'));
    eq(1, count($n->sites->cartoes($admin)));
});

t('sites: clientes antigos com LP entram em Confirmar sem prazo; novo (sem onboarding), desligado e sem LP ficam fora', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    sites_cliente($n, $ana, 'Antigo LP');
    sites_cliente($n, $ana, 'Completo Antigo', 'Completo');
    sites_cliente($n, $ana, 'Só Tráfego', 'Tráfego');
    sites_cliente($n, $ana, 'Ainda Novo', 'Tráfego + LP', 'novo');
    sites_cliente($n, $ana, 'Saiu', 'Tráfego + LP', 'inativo');
    eq(2, $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00')));
    eq(0, $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:05')), 'não duplica');
    $s = $n->sites->cartoes($admin);
    eq(['Antigo LP', 'Completo Antigo'], array_column($s, 'cliente_nome'));
    eq([['confirmar', null], ['confirmar', null]], array_map(static fn (array $x): array => [$x['coluna'], $x['prazo']], $s));
});

t('sites: tirar o LP do plano ou desligar o cliente move para Não fazer com o motivo, sem apagar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Muda Plano');
    $d = sites_cliente($n, $ana, 'Vai Sair');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $n->clientes->atualizar($ana, $c, ['entregaveis' => $ids['Tráfego']]);
    $n->clientes->atualizar($ana, $d, ['status' => 'inativo']);
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 11:00'));
    $s = array_column($n->sites->cartoes($admin, true), null, 'cliente_nome');
    eq('nao_fazer', $s['Muda Plano']['coluna']);
    eq(true, str_contains(end($s['Muda Plano']['extra']['linha'])['texto'], 'sem LP'), 'motivo na linha do tempo');
    eq('nao_fazer', $s['Vai Sair']['coluna']);
    // entregue nao volta
    $n->pdo->exec("UPDATE esteira SET coluna = 'entregue' WHERE tipo = 'site'");
    $n->clientes->atualizar($ana, $d, ['status' => 'ativo']);
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 12:00'));
    eq(['entregue', 'entregue'], array_column($n->sites->cartoes($admin, true), 'coluna'));
});

t('sites: Falta dado e Com o cliente pausam o prazo; prazoSite pinta verde, amarelo e vermelho', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Pausa', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->moverEscritorio($id, 'falta_dado', 'falta logo', new DateTimeImmutable('2026-12-10 09:00'));
    $meio = $n->sites->prazoSite($n->sites->obter($id), new DateTimeImmutable('2026-12-11 09:00'));
    eq(['2026-12-17', 'pausado'], [$meio['prazo'], $meio['cor']], 'enquanto pausado o prazo anda junto');
    $n->sites->moverEscritorio($id, 'em_producao', 'logo chegou', new DateTimeImmutable('2026-12-12 09:00'));
    $e = $n->sites->obter($id);
    eq(['2026-12-18', 2], [$e['prazo'], $e['dias_pausados']]);
    eq('verde', $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-15 09:00'))['cor']);
    $p16 = $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-16 09:00'));
    eq(['amarelo', 2], [$p16['cor'], $p16['dias_restantes']]);
    eq('amarelo', $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-18 20:00'))['cor'], 'no dia do prazo ainda é amarelo');
    eq(['vermelho', -1], [$n->sites->prazoSite($e, new DateTimeImmutable('2026-12-19 09:00'))['cor'], $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-19 09:00'))['dias_restantes']]);
    $n->sites->moverEscritorio($id, 'entregue', 'ok', new DateTimeImmutable('2026-12-19 09:00'));
    eq('', $n->sites->prazoSite($n->sites->obter($id), new DateTimeImmutable('2026-12-30 09:00'))['cor'], 'entregue não tem cor de prazo');
});
