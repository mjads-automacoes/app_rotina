<?php

declare(strict_types=1);

// Integracoes Meta (System User Token) e Google Ads (app + OAuth + MCC): segredos cifrados, so admin, contas puxadas.

function cenario_plataformas(array $respostas = []): array
{
    [$n, $admin, $ana] = nucleo_teste();
    $chamadas = new ArrayObject();
    $http = static function (string $metodo, string $url, array $cab, ?string $corpo) use ($chamadas, $respostas): array {
        $chamadas[] = [$metodo, $url, $cab, $corpo];
        foreach ($respostas as $trecho => $resp) {
            if (str_contains($url, $trecho) || ($corpo !== null && str_contains($corpo, $trecho))) {
                return is_callable($resp) ? $resp($url, $corpo) : $resp;
            }
        }

        return ['status' => 404, 'json' => null];
    };
    $imp = new Importacao($n->pdo, $n->clientes, null, 'chave-de-teste-123');

    return [new Plataformas($n->pdo, $imp, $http), $n, $admin, $ana, $chamadas];
}

t('meta: token so do admin, conferido antes de guardar, cifrado; puxa contas e paginas com Instagram (com paginacao)', function (): void {
    $pg2 = 'https://graph.facebook.com/v27.0/me/adaccounts?after=X';
    [$pl, $n, $admin, $ana, $chamadas] = cenario_plataformas([
        '/me?fields=id,name' => ['status' => 200, 'json' => ['id' => '1', 'name' => 'Sistema']],
        'after=X' => ['status' => 200, 'json' => ['data' => [['account_id' => '222', 'name' => 'Bill Borracha']]]],
        '/me/adaccounts' => ['status' => 200, 'json' => ['data' => [['account_id' => '111', 'name' => 'Oficina']], 'paging' => ['next' => $pg2]]],
        '/me/accounts' => ['status' => 200, 'json' => ['data' => [['id' => '9', 'name' => 'Oficina Page', 'instagram_business_account' => ['id' => '77', 'username' => 'oficina']], ['id' => '8', 'name' => 'Sem IG']]]],
    ]);
    lanca(fn () => $pl->salvarMeta($ana, 'EAAx'), 'administrador');
    $e = $pl->salvarMeta($admin, 'EAA_segredo');
    eq([true, 2, 2], [$e['meta']['conectado'], $e['meta']['contas'], $e['meta']['paginas']]);
    $bruto = (string) $n->pdo->query("SELECT valor FROM configuracoes WHERE chave = 'meta_token'")->fetchColumn();
    ok($bruto !== '' && !str_contains($bruto, 'EAA_segredo'), 'token cifrado');
    $c = $pl->contas();
    eq([['id' => 'act_222', 'nome' => 'Bill Borracha'], ['id' => 'act_111', 'nome' => 'Oficina']], $c['meta_contas'], 'em ordem de nome');
    eq(['Oficina Page', 'oficina', '77'], [$c['meta_paginas'][0]['nome'], $c['meta_paginas'][0]['ig'], $c['meta_paginas'][0]['ig_id']]);
    ok(!str_contains(json_encode($c), 'EAA_segredo') && !str_contains(json_encode($pl->estado()), 'EAA_segredo'), 'o token nunca volta para a tela');
    ok(str_contains($chamadas[0][1], 'graph.facebook.com/v27.0/'), 'Graph API v27.0');
    $pl->removerMeta($admin);
    eq([false, []], [$pl->estado()['meta']['conectado'], $pl->contas()['meta_contas']]);
});

t('meta: token recusado nao e guardado', function (): void {
    [$pl, , $admin] = cenario_plataformas(['/me?fields' => ['status' => 400, 'json' => ['error' => ['message' => 'Invalid OAuth access token']]]]);
    lanca(fn () => $pl->salvarMeta($admin, 'EAA_ruim'), 'Invalid OAuth');
    eq(false, $pl->estado()['meta']['conectado']);
});

t('google: app + autorizacao (refresh token) + MCC com developer token; lista as contas de cada MCC', function (): void {
    [$pl, , $admin, $ana, $chamadas] = cenario_plataformas([
        'grant_type=authorization_code' => ['status' => 200, 'json' => ['access_token' => 'a', 'refresh_token' => 'R1']],
        'grant_type=refresh_token' => ['status' => 200, 'json' => ['access_token' => 'TOKEN_ACESSO']],
        'googleAds:search' => static fn (string $url, ?string $corpo): array => str_contains((string) $corpo, 'pageToken')
            ? ['status' => 200, 'json' => ['results' => [['customerClient' => ['id' => '3333333333', 'descriptiveName' => 'Auto Center']]]]]
            : ['status' => 200, 'json' => ['results' => [['customerClient' => ['id' => '1112223333', 'descriptiveName' => 'Bill Borracha']]], 'nextPageToken' => 'p2']],
    ]);
    lanca(fn () => $pl->salvarGoogleApp($admin, 'nao-e-id', 'x'), 'ID do cliente');
    lanca(fn () => $pl->salvarGoogleApp($ana, '1-abc.apps.googleusercontent.com', 'GOCSPX-x'), 'administrador');
    $pl->salvarGoogleApp($admin, '123-abc.apps.googleusercontent.com', 'GOCSPX-segredo');
    $url = $pl->urlAutorizacao($admin, 'https://rotina.test/integracoes/google/retorno', 'EST');
    ok(str_contains($url, 'accounts.google.com') && str_contains($url, rawurlencode(Plataformas::ESCOPO_GOOGLE)) && str_contains($url, 'access_type=offline') && str_contains($url, 'state=EST'), 'url de autorizacao');
    $pl->concluirAutorizacao($admin, 'CODIGO', 'https://rotina.test/integracoes/google/retorno');
    eq(true, $pl->estado()['google']['conectado']);
    lanca(fn () => $pl->salvarMcc($admin, '123', 'devtoken12345'), '10 números');
    $pl->salvarMcc($admin, '999-888-7777', 'DEV_TOKEN_abc123', 'MCC principal');
    $e = $pl->atualizar($admin);
    eq([[], 2], [$e['erros'], $e['google']['contas']]);
    eq(['Auto Center', 'Bill Borracha'], array_column($pl->contas()['google_contas'], 'nome'));
    eq('111-222-3333', $pl->contas()['google_contas'][1]['id'], 'id no formato 123-456-7890');
    $busca = array_values(array_filter((array) $chamadas->getArrayCopy(), static fn (array $c): bool => str_contains($c[1], 'googleAds:search')))[0];
    ok(str_contains($busca[1], '/v26/customers/9998887777/googleAds:search'), 'Google Ads API v26, consulta na MCC');
    ok(in_array('developer-token: DEV_TOKEN_abc123', $busca[2], true) && in_array('login-customer-id: 9998887777', $busca[2], true) && in_array('Authorization: Bearer TOKEN_ACESSO', $busca[2], true), 'cabecalhos do Google Ads');
    ok(!str_contains(json_encode($pl->estado()), 'DEV_TOKEN') && !str_contains(json_encode($pl->estado()), 'GOCSPX'), 'segredos nao voltam para a tela');
    $pl->removerMcc($admin, '999-888-7777');
    eq([], $pl->contas()['google_contas']);
});

t('ficha: as contas vinculadas e as cores clicaveis sao salvas; paginas aceitam varias', function (): void {
    [, $n, , $ana] = cenario_plataformas();
    $id = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $paginas = 'Oficina Page (9) · @oficina (77); Outra Página (8)';
    $n->clientes->atualizar($ana, $id, ['nome' => 'OFICINA', 'meta_conta_id' => 'act_1234567', 'google_ads_id' => '111-222-3333', 'meta_paginas' => $paginas, 'cores' => '#000000, #b4c62e']);
    $c = $n->clientes->buscar($ana, $id);
    eq(['act_1234567', '111-222-3333', $paginas, '#000000, #b4c62e'], [$c['meta_conta_id'], $c['google_ads_id'], $c['meta_paginas'], $c['cores']]);
});

t('google: sincroniza sozinho todas as MCCs da conta autorizada com um developer token', function (): void {
    [$pl, , $admin, $ana, $chamadas] = cenario_plataformas([
        'grant_type=authorization_code' => ['status' => 200, 'json' => ['access_token' => 'a', 'refresh_token' => 'R1']],
        'grant_type=refresh_token' => ['status' => 200, 'json' => ['access_token' => 'AC']],
        'listAccessibleCustomers' => ['status' => 200, 'json' => ['resourceNames' => ['customers/1111111111', 'customers/2222222222', 'customers/3333333333', 'customers/4444444444']]],
        'FROM customer_client' => static fn (string $url): array => ['status' => 200, 'json' => ['results' => [['customerClient' => ['id' => str_contains($url, '1111111111') ? '5555555555' : '6666666666', 'descriptiveName' => str_contains($url, '1111111111') ? 'Cliente A' : 'Cliente B']]]]],
        '/customers/1111111111/' => ['status' => 200, 'json' => ['results' => [['customer' => ['id' => '1111111111', 'descriptiveName' => 'MCC Principal', 'manager' => true, 'status' => 'ENABLED']]]]],
        '/customers/2222222222/' => ['status' => 200, 'json' => ['results' => [['customer' => ['id' => '2222222222', 'descriptiveName' => 'Conta comum', 'manager' => false]]]]],
        '/customers/3333333333/' => ['status' => 403, 'json' => ['error' => ['message' => 'sem acesso']]],
        '/customers/4444444444/' => ['status' => 200, 'json' => ['results' => [['customer' => ['id' => '4444444444', 'descriptiveName' => 'MCC Dois', 'manager' => true, 'status' => 'ENABLED']]]]],
    ]);
    $pl->salvarGoogleApp($admin, '123-abc.apps.googleusercontent.com', 'GOCSPX-x');
    $pl->concluirAutorizacao($admin, 'C', 'https://r/retorno');
    lanca(fn () => $pl->sincronizarMccs($ana, 'DEVTOKEN12345'), 'administrador');
    lanca(fn () => $pl->sincronizarMccs($admin), 'developer token');
    $e = $pl->sincronizarMccs($admin, 'DEVTOKEN12345');
    eq(['111-111-1111', '444-444-4444'], array_column($e['google']['mccs'], 'id'), 'so as MCCs (contas comuns e sem acesso ficam de fora)');
    eq(['MCC Principal', 'MCC Dois'], array_column($e['google']['mccs'], 'nome'));
    eq(true, $e['google']['dev_token']);
    eq(['Cliente A', 'Cliente B'], array_column($pl->contas()['google_contas'], 'nome'), 'contas das duas MCCs');
    ok(!str_contains(json_encode($e), 'DEVTOKEN'), 'token nao volta para a tela');
    $lista = array_values(array_filter($chamadas->getArrayCopy(), static fn (array $c): bool => str_contains($c[1], 'listAccessibleCustomers')))[0];
    eq('GET', $lista[0]);
    ok(in_array('developer-token: DEVTOKEN12345', $lista[2], true));
    // "Atualizar contas" tambem procura MCC nova
    eq(2, count($pl->atualizar($admin)['google']['mccs']));
});

t('meta: paginas e Instagram da conta de anuncios escolhida (promote_pages), no formato da ficha', function (): void {
    [$pl, , $admin, , $chamadas] = cenario_plataformas([
        '/me?fields=id,name' => ['status' => 200, 'json' => ['id' => '1']],
        'promote_pages' => ['status' => 200, 'json' => ['data' => [['id' => '9', 'name' => 'Oficina Page', 'instagram_business_account' => ['id' => '77', 'username' => 'oficina']], ['id' => '8', 'name' => 'Sem IG']]]],
        '/me/' => ['status' => 200, 'json' => ['data' => []]],
    ]);
    lanca(fn () => $pl->paginasDaConta('act_1234567'), 'Conecte o Meta');
    $pl->salvarMeta($admin, 'EAA_x');
    lanca(fn () => $pl->paginasDaConta('1234; drop'), 'inválida');
    $p = $pl->paginasDaConta('act_1234567');
    eq([['valor' => 'Oficina Page (9) · @oficina (77)', 'nome' => 'Oficina Page', 'extra' => '@oficina'], ['valor' => 'Sem IG (8)', 'nome' => 'Sem IG', 'extra' => 'sem Instagram']], $p);
    ok(str_contains(end($chamadas->getArrayCopy())[1] ?? '', '/v27.0/act_1234567/promote_pages'), 'consulta a conta escolhida');
});

t('google: cada MCC pode ter o proprio developer token (usado na consulta dela e mantido ao sincronizar)', function (): void {
    [$pl, , $admin, , $chamadas] = cenario_plataformas([
        'grant_type=authorization_code' => ['status' => 200, 'json' => ['access_token' => 'a', 'refresh_token' => 'R1']],
        'grant_type=refresh_token' => ['status' => 200, 'json' => ['access_token' => 'AC']],
        'listAccessibleCustomers' => ['status' => 200, 'json' => ['resourceNames' => ['customers/1111111111', 'customers/2222222222']]],
        'FROM customer_client' => ['status' => 200, 'json' => ['results' => []]],
        '/customers/1111111111/' => ['status' => 200, 'json' => ['results' => [['customer' => ['descriptiveName' => 'MCC 01', 'manager' => true]]]]],
        '/customers/2222222222/' => ['status' => 200, 'json' => ['results' => [['customer' => ['descriptiveName' => 'MCC 02', 'manager' => true]]]]],
    ]);
    $pl->salvarGoogleApp($admin, '1-abc.apps.googleusercontent.com', 'GOCSPX-x');
    $pl->concluirAutorizacao($admin, 'C', 'https://r/retorno');
    $pl->sincronizarMccs($admin, 'TOKEN_GERAL_123');
    $pl->salvarMcc($admin, '222-222-2222', 'TOKEN_DA_MCC_02', 'MCC 02');
    $mccs = array_column($pl->estado()['google']['mccs'], 'token_proprio', 'id');
    eq(['111-111-1111' => false, '222-222-2222' => true], $mccs);
    $chamadas->exchangeArray([]);
    $pl->sincronizarMccs($admin);
    $usados = [];
    foreach ($chamadas->getArrayCopy() as [$m, $url, $cab]) {
        if (str_contains($url, 'FROM') || str_contains($url, 'googleAds:search')) {
            foreach ($cab as $h) { if (str_starts_with($h, 'developer-token: ') && preg_match('#customers/(\d+)/googleAds#', $url, $mm)) { $usados[$mm[1]][] = substr($h, 17); } }
        }
    }
    ok(in_array('TOKEN_DA_MCC_02', $usados['2222222222'] ?? [], true), 'a MCC 02 consulta com o token dela');
    eq(true, array_column($pl->estado()['google']['mccs'], 'token_proprio', 'id')['222-222-2222'], 'o token proprio continua depois de sincronizar');
});
