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
    eq('rotina,sites,google,instagram', $n->auth->buscar($ana['id'])['abas'], 'gestora nao muda (a v39, a v45 e a v48 so acrescentam as abas Sites, Perfil Google e Perfil Instagram)');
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
    eq('rotina,sites,google,instagram', $n->auth->buscar($ana['id'])['abas'], 'gestora nao muda (a v39, a v45 e a v48 so acrescentam as abas Sites, Perfil Google e Perfil Instagram)');
});

t('v37: Gabrielly (gestora) ganha a aba Analise do dia e mantem as padrao; outros gestores nao mudam', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $g = $n->auth->criar('Gabrielly', 'gabrielly@exemplo.com', 'senhaforte1', 'gestor');
    $n->pdo->exec('PRAGMA user_version = 36');
    Db::migrate($n->pdo);
    $gu = $n->auth->buscar($g);
    $padrao = Auth::abasDe(['papel' => 'gestor', 'abas' => null]);
    ok(in_array('analise', Auth::abasDe($gu), true), 'Gabrielly ve a Analise do dia');
    eq([], array_values(array_diff($padrao, Auth::abasDe($gu))), 'mantem todas as abas padrao');
    ok(!in_array('analise', Auth::abasDe($n->auth->buscar($ana['id'])), true), 'outra gestora nao ve');
});

t('v42: Victória (gestora) entra no piloto da Analise do dia, com ou sem lista propria de abas; outros nao mudam', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $v = $n->auth->criar('Victória', 'victoria@exemplo.com', 'senhaforte1', 'gestor');
    $n->pdo->exec('PRAGMA user_version = 41');
    Db::migrate($n->pdo);
    $vu = $n->auth->buscar($v);
    $padrao = Auth::abasDe(['papel' => 'gestor', 'abas' => null]);
    ok(in_array('analise', Auth::abasDe($vu), true), 'Victória ve a Analise do dia');
    eq([], array_values(array_diff($padrao, Auth::abasDe($vu))), 'mantem todas as abas padrao');
    ok(!in_array('analise', Auth::abasDe($n->auth->buscar($ana['id'])), true), 'outra gestora nao ve');

    $n->auth->definirAbas($v, ['rotina', 'clientes']);
    $n->pdo->exec('PRAGMA user_version = 41');
    Db::migrate($n->pdo);
    $abas = Auth::abasDe($n->auth->buscar($v));
    ok(in_array('analise', $abas, true) && in_array('clientes', $abas, true) && !in_array('sites', $abas, true), 'lista propria: so ganha a Analise do dia');
});

t('v39: quem tem a aba Rotina ganha a aba Sites; quem nao tem, nao', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $n->auth->definirAbas($ana['id'], ['rotina', 'clientes']);
    $n->auth->definirAbas($beto['id'], ['designer']);
    $n->pdo->exec('PRAGMA user_version = 38');
    Db::migrate($n->pdo);
    eq('rotina,clientes,sites,google,instagram', $n->auth->buscar($ana['id'])['abas'], 'v45 acrescenta a aba Perfil Google');
    eq('designer', $n->auth->buscar($beto['id'])['abas']);
    ok(in_array('sites', Auth::abasDe($n->auth->buscar($ana['id'])), true), 'a aba Sites existe para a gestora');
});

t('v43: existe cliente_eventos com indice por tipo e data', function (): void {
    [$n] = nucleo_teste();
    $n->pdo->exec('DROP TABLE IF EXISTS cliente_eventos');
    $n->pdo->exec('PRAGMA user_version = 42');
    Db::migrate($n->pdo);
    $cols = array_column($n->pdo->query('PRAGMA table_info(cliente_eventos)')->fetchAll(), 'name');
    eq(['id', 'cliente_id', 'tipo', 'dia', 'motivo', 'autor_id', 'criado_em'], $cols);
    $idx = $n->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_cliente_eventos_tipo'")->fetchColumn();
    eq(1, (int) $idx);
    eq(Db::VERSAO, (int) $n->pdo->query('PRAGMA user_version')->fetchColumn());
});

t('v45: Analise do dia para todo gestor com cliente; lista propria so ganha a aba; social sem cliente nao muda', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $c = $n->auth->buscar($n->auth->criar('Carla', 'carla@exemplo.com', 'senhaforte1', 'gestor'));
    $d = $n->auth->buscar($n->auth->criar('Davi', 'davi@exemplo.com', 'senhaforte1', 'gestor'));
    $n->clientes->criar($ana, ['nome' => 'CLIENTE ANA', 'dias' => ['segunda'], 'turno' => 'manha']);
    $n->clientes->criar($beto, ['nome' => 'CLIENTE BETO', 'dias' => ['segunda'], 'turno' => 'manha']);
    $n->clientes->criar($c, ['nome' => 'CLIENTE CARLA', 'dias' => ['segunda'], 'turno' => 'manha']);
    $n->auth->definirAbas($ana['id'], ['rotina', 'clientes']);
    $n->auth->definirAbas($beto['id'], ['rotina', 'analise']);
    $n->auth->definirAbas($d['id'], ['designer']);
    $n->pdo->exec('PRAGMA user_version = 44');
    Db::migrate($n->pdo);
    eq('rotina,clientes,analise,google,instagram', $n->auth->buscar($ana['id'])['abas'], 'lista propria ganha a Analise do dia (e a v46, o Perfil Google)');
    eq('rotina,analise,google,instagram', $n->auth->buscar($beto['id'])['abas'], 'nao duplica');
    $abasC = Auth::abasDe($n->auth->buscar((int) $c["id"]));
    eq([], array_values(array_diff(Auth::abasDe(['papel' => 'gestor', 'abas' => null]), $abasC)), 'sem lista propria: mantem as padrao');
    ok(in_array('analise', $abasC, true), 'e ganha a Analise do dia');
    eq('designer', $n->auth->buscar($d['id'])['abas'], 'gestor sem cliente (social) nao muda');
});
