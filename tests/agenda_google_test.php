<?php

declare(strict_types=1);

// Os helpers de cenário do videomaker vivem em gravacoes_test.php (carregado uma vez só: run.php usa require_once).
require_once __DIR__ . '/gravacoes_test.php';

/**
 * Transporte falso do Google. $respostas é uma lista de [prefixoDaUrl, resposta] consumida na ordem:
 * cada chamada usa a PRIMEIRA entrada cujo prefixo casa com a URL (a entrada fica; só sai se tiver
 * 'uma_vez' => true). Resposta = ['status' => int, 'json' => ?array, 'uma_vez' => bool] ou um Throwable (é lançado).
 * Devolve [callable $transporte, ArrayObject $chamadas]; cada chamada grava [metodo, url, form, json, bearer].
 */
function agenda_google_falso(array $respostas): array
{
    $chamadas = new ArrayObject();
    $transporte = function (string $metodo, string $url, ?array $form, ?array $json, string $bearer = '') use (&$respostas, $chamadas): array {
        $chamadas[] = [$metodo, $url, $form, $json, $bearer];

        foreach ($respostas as $i => [$prefixo, $resp]) {
            if (!str_starts_with($url, $prefixo)) {
                continue;
            }

            if (is_array($resp) && !empty($resp['uma_vez'])) {
                unset($respostas[$i]);
            }

            if ($resp instanceof Throwable) {
                throw $resp;
            }

            return ['status' => (int) $resp['status'], 'json' => $resp['json'] ?? null];
        }

        return ['status' => 404, 'json' => null];
    };

    return [$transporte, $chamadas];
}

function agenda_google_idtoken(string $email): string
{
    return 'cab.' . rtrim(strtr(base64_encode((string) json_encode(['email' => $email])), '+/', '-_'), '=') . '.x';
}

function agenda_google_instancia(Nucleo $n, callable $transporte, string $clientId = 'cid'): AgendaGoogle
{
    return new AgendaGoogle($n->pdo, $n->importacao, $n->gravacoes, ['client_id' => $clientId, 'client_secret' => $clientId === '' ? '' : 'seg', 'url_publica' => 'https://rotina.whatsredirect.pro'], $transporte);
}

/** AgendaGoogle com o transporte falso, já conectada pelo videomaker. */
function agenda_google_conectado(Nucleo $n, array $saulo, callable $transporte): AgendaGoogle
{
    $g = agenda_google_instancia($n, $transporte);
    $g->conectar($saulo, 'codigo', new DateTimeImmutable('2026-11-09 10:00', new DateTimeZone('America/Sao_Paulo')));

    return $g;
}

/** Entrada pronta do falso: o /token devolve access e refresh tokens e o e-mail do Saulo. */
function agenda_google_ok_token(): array
{
    return ['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at1', 'refresh_token' => 'rt1', 'id_token' => agenda_google_idtoken('saulo@gmail.com')], 'uma_vez' => true]];
}

t('agenda google: sem client id não está configurado', function (): void {
    [$n] = gravacoes_cenario();
    [$tr] = agenda_google_falso([]);
    $g = agenda_google_instancia($n, $tr, '');
    eq(false, $g->configurado());
    eq(false, $g->estado()['configurado']);
    eq('desconectado', $g->estado()['situacao']);
});

t('agenda google: url de autorização', function (): void {
    [$n] = gravacoes_cenario();
    [$tr] = agenda_google_falso([]);
    $url = agenda_google_instancia($n, $tr)->urlAutorizacao('abc');
    eq('https://accounts.google.com/o/oauth2/v2/auth', strtok($url, '?'));
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    eq('cid', $q['client_id']);
    eq('https://rotina.whatsredirect.pro/google/retorno', $q['redirect_uri']);
    eq('code', $q['response_type']);
    eq('openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy', $q['scope']);
    eq('offline', $q['access_type']);
    eq('consent', $q['prompt']);
    eq('true', $q['include_granted_scopes']);
    eq('abc', $q['state']);
});

t('agenda google: conectar guarda cifrado e estado sem token', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr, $chamadas] = agenda_google_falso([agenda_google_ok_token()]);
    $g = agenda_google_conectado($n, $saulo, $tr);
    $e = $g->estado();
    eq('conectado', $e['situacao']);
    eq('saulo@gmail.com', $e['email']);
    eq('authorization_code', $chamadas[0][2]['grant_type']);
    $guardado = (string) $n->pdo->query("SELECT valor FROM configuracoes WHERE chave = 'google_agenda_video'")->fetchColumn();
    ok($guardado !== '' && !str_contains($guardado, 'rt1'), 'refresh token guardado em claro');
    $dec = json_decode((string) $n->importacao->decifrar($guardado), true);
    eq('rt1', $dec['refresh_token']);
    eq((int) $saulo['id'], $dec['usuario_id']);
    $tudo = json_encode($e) . (string) $n->pdo->query("SELECT valor FROM configuracoes WHERE chave = 'google_agenda_estado'")->fetchColumn();
    ok(!str_contains($tudo, 'rt1') && !str_contains($tudo, 'at1'), 'token vazou no estado');
});

t('agenda google: sem refresh_token não conecta', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr] = agenda_google_falso([['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at1']]]]);
    $e = agenda_google_instancia($n, $tr)->conectar($saulo, 'codigo', new DateTimeImmutable('2026-11-09 10:00'));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'google_agenda_video'")->fetchColumn());
    eq('O Google não devolveu a autorização permanente. Conecte de novo e aceite todas as permissões.', $e['erro']);
    eq('desconectado', $e['situacao']);
    ok(!str_contains(json_encode($e), 'at1'), 'token vazou');
});

t('agenda google: só o videomaker conecta', function (): void {
    [$n, $admin, , $beto] = gravacoes_cenario();
    [$tr] = agenda_google_falso([agenda_google_ok_token()]);
    $g = agenda_google_instancia($n, $tr);
    $agora = new DateTimeImmutable('2026-11-09 10:00');
    lanca(fn () => $g->conectar($admin, 'c', $agora), 'Só o videomaker conecta a agenda.');
    lanca(fn () => $g->conectar($beto, 'c', $agora), 'Só o videomaker conecta a agenda.');
    eq('desconectado', $g->estado()['situacao']);
});

t('agenda google: invalid_grant expira e avisa uma vez', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/token', ['status' => 400, 'json' => ['error' => 'invalid_grant']]]]);
    $g = agenda_google_conectado($n, $saulo, $tr);
    lanca(fn () => $g->tokenDeAcesso(), 'Google Agenda desconectada.');
    lanca(fn () => $g->tokenDeAcesso(), 'Google Agenda desconectada.');
    eq('expirada', $g->estado()['situacao']);
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM avisos WHERE chave LIKE 'google-expirou-%'")->fetchColumn());
    $a = $n->pdo->query("SELECT grupo, texto FROM avisos WHERE chave LIKE 'google-expirou-%'")->fetch();
    ok(str_contains($a['texto'], 'https://rotina.whatsredirect.pro/gravacoes'));
    eq('pessoa:' . $saulo['id'] . ':Saulo', $a['grupo']);
    ok(!str_contains($a['texto'] . json_encode($g->estado()), 'rt1'), 'token vazou');
});

t('agenda google: renova o token de acesso', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr, $chamadas] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at2']]]]);
    $g = agenda_google_conectado($n, $saulo, $tr);
    eq('at2', $g->tokenDeAcesso());
    eq('refresh_token', $chamadas[1][2]['grant_type']);
    eq('rt1', $chamadas[1][2]['refresh_token']);
});

t('agenda google: desconectar revoga e apaga', function (): void {
    foreach ([200, 500] as $statusRevoke) {
        [$n, , , , $saulo] = gravacoes_cenario();
        [$tr, $chamadas] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/revoke', ['status' => $statusRevoke, 'json' => null]]]);
        $g = agenda_google_conectado($n, $saulo, $tr);
        $e = $g->desconectar($saulo);
        eq('POST', $chamadas[1][0]);
        eq('https://oauth2.googleapis.com/revoke', $chamadas[1][1]);
        eq('rt1', $chamadas[1][2]['token']);
        eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'google_agenda_video'")->fetchColumn());
        eq('desconectado', $e['situacao']);
    }

    [$n, $admin, , $beto, $saulo] = gravacoes_cenario();
    [$tr] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/revoke', ['status' => 200, 'json' => null]]]);
    $g = agenda_google_conectado($n, $saulo, $tr);
    lanca(fn () => $g->desconectar($beto));
    eq('conectado', $g->estado()['situacao']);
    eq('desconectado', $g->desconectar($admin)['situacao']);
});

t('agenda google: transporte recusa outro host', function (): void {
    lanca(fn () => AgendaGoogle::transporteReal('GET', 'https://example.com/x', null, null), 'Endereço não permitido.');
    lanca(fn () => AgendaGoogle::transporteReal('GET', 'https://oauth2.googleapis.com.evil.com/token', null, null), 'Endereço não permitido.');
});
