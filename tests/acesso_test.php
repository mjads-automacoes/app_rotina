<?php

declare(strict_types=1);

// v35 (04/12/2026): o administrador Guilherme volta a ver todas as abas (lista salva vira NULL).

t('v35: Guilherme (admin) passa a ver todas as abas; outros usuarios nao mudam', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $g = $n->auth->criar('Guilherme', 'guilherme@exemplo.com', 'senhaforte1', 'admin');
    $n->auth->definirAbas($g, ['rotina', 'clientes']);
    $n->auth->definirAbas($ana['id'], ['rotina']);
    $n->pdo->exec('PRAGMA user_version = 34');
    Db::migrate($n->pdo);
    $gu = $n->auth->buscar($g);
    eq(null, $gu['abas'], 'lista salva apagada');
    ok(in_array('analise', Auth::abasDe($gu), true), 've a aba Analise do dia');
    eq('rotina', $n->auth->buscar($ana['id'])['abas'], 'gestora nao muda');
});

t('v36: Brender Kennidy (admin) passa a ver todas as abas; outros usuarios nao mudam', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $b = $n->auth->criar('Brender Kennidy', 'brender@exemplo.com', 'senhaforte1', 'admin');
    $n->auth->definirAbas($b, ['rotina', 'clientes']);
    $n->auth->definirAbas($ana['id'], ['rotina']);
    $n->pdo->exec('PRAGMA user_version = 35');
    Db::migrate($n->pdo);
    $bu = $n->auth->buscar($b);
    eq(null, $bu['abas'], 'lista salva apagada');
    ok(in_array('analise', Auth::abasDe($bu), true), 've a aba Analise do dia');
    eq('rotina', $n->auth->buscar($ana['id'])['abas'], 'gestora nao muda');
});
