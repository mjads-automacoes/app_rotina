<?php

declare(strict_types=1);

// Pesquisa de satisfação do social media (09/12/2026): banco e regras.

/** Cria clientes com plano e situação direto no banco. Devolve os ids na ordem. */
function pesquisa_clientes(Nucleo $n, array $admin): array
{
    $defs = [['A Social', 'trafego_social', 'ativo'], ['B Social LP', 'trafego_social_lp', 'alerta'], ['C Só tráfego', 'trafego', 'ativo'], ['D Social inativo', 'trafego_social', 'inativo']];
    $ids = [];

    foreach ($defs as [$nome, $plano, $status]) {
        $id = $n->clientes->criar($admin, ['nome' => $nome, 'entregaveis' => $plano, 'status' => 'ativo']);
        $n->pdo->prepare('UPDATE clientes SET status = ? WHERE id = ?')->execute([$status, $id]);
        $ids[] = $id;
    }

    return $ids;
}

function pesquisa_uma(): array
{
    [$n, $admin] = nucleo_teste();
    $ids = pesquisa_clientes($n, $admin);
    $g = $n->pesquisas->gerarDoMes('2026-12');

    return [$n, $ids, $g[0]['token'], $g[0]['id']];
}

t('pesquisa: planos completo e completo_video também têm social e recebem pesquisa', function (): void {
    [$n, $admin] = nucleo_teste();
    $c1 = $n->clientes->criar($admin, ['nome' => 'E Completo', 'entregaveis' => 'completo', 'status' => 'ativo']);
    $c2 = $n->clientes->criar($admin, ['nome' => 'F Completo vídeo', 'entregaveis' => 'completo_video', 'status' => 'ativo']);
    $a = $n->pesquisas->gerarDoMes('2026-12');
    eq([$c1, $c2], array_column($a, 'cliente_id'));
});

t('pesquisa: gerarDoMes cria uma por cliente ativo com social e repete sem duplicar', function (): void {
    [$n, $admin] = nucleo_teste();
    $ids = pesquisa_clientes($n, $admin);
    $a = $n->pesquisas->gerarDoMes('2026-12');
    eq(2, count($a));
    eq([$ids[0], $ids[1]], array_column($a, 'cliente_id'));
    eq([true, true], array_column($a, 'nova'));

    foreach ($a as $p) {
        ok(preg_match('/^[a-f0-9]{32}$/', $p['token']) === 1);
    }

    $b = $n->pesquisas->gerarDoMes('2026-12');
    eq(array_column($a, 'id'), array_column($b, 'id'));
    eq([false, false], array_column($b, 'nova'));
    eq(2, (int) $n->pdo->query('SELECT COUNT(*) FROM pesquisas_social')->fetchColumn());
});

t('pesquisa: responder grava nota e texto uma vez só', function (): void {
    [$n, , $t] = pesquisa_uma();
    eq(false, $n->pesquisas->porToken($t)['respondida']);
    $n->pesquisas->responder($t, 8, 'mais fotos da loja');
    eq(true, $n->pesquisas->porToken($t)['respondida']);
    lanca(fn () => $n->pesquisas->responder($t, 9, 'x'), 'já');
});

t('pesquisa: validações', function (): void {
    [$n, , $t] = pesquisa_uma();
    lanca(fn () => $n->pesquisas->responder($t, 11, 'x'), 'nota');
    lanca(fn () => $n->pesquisas->responder($t, -1, 'x'), 'nota');
    lanca(fn () => $n->pesquisas->responder($t, 7, '   '), 'o que falta');
    lanca(fn () => $n->pesquisas->responder($t, 7, str_repeat('a', 1001)), '1000');
    lanca(fn () => $n->pesquisas->responder('naoexiste', 7, 'x'), 'não encontr');
    $n->pesquisas->responder($t, 10, '');
    eq(true, $n->pesquisas->porToken($t)['respondida']);
});

t('pesquisa: pendentes e marcarTratada', function (): void {
    [$n, , $t, $id] = pesquisa_uma();
    eq([], $n->pesquisas->pendentes());
    $n->pesquisas->responder($t, 6, 'postar mais');
    $p = $n->pesquisas->pendentes();
    eq(1, count($p));
    eq($id, $p[0]['id']);
    eq(6, $p[0]['nota']);
    eq('postar mais', $p[0]['falta_para_10']);
    $n->pesquisas->marcarTratada($id, 'regras gravadas');
    eq([], $n->pesquisas->pendentes());
    lanca(fn () => $n->pesquisas->marcarTratada($id, 'de novo'), 'já');
    lanca(fn () => $n->pesquisas->marcarTratada(9999, 'x'), 'não encontr');
});
