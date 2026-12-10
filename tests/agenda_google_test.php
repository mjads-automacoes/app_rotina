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
    return ['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at1', 'refresh_token' => 'rt1', 'id_token' => agenda_google_idtoken('saulo@gmail.com'), 'scope' => 'openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy'], 'uma_vez' => true]];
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

t('agenda google: sem o escopo do freeBusy não conecta, revoga e registra o erro', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr, $chamadas] = agenda_google_falso([['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at1', 'refresh_token' => 'rt1', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.events']]]]);
    $e = agenda_google_instancia($n, $tr)->conectar($saulo, 'codigo', new DateTimeImmutable('2026-11-09 10:00'));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'google_agenda_video'")->fetchColumn());
    eq('desconectado', $e['situacao']);
    eq('Você precisa marcar as permissões da agenda no Google. Conecte de novo e deixe todas marcadas.', $e['erro']);
    eq('rt1', $chamadas[1][2]['token'] ?? null, 'revogou o refresh recebido');
});

t('agenda google: falha de token que não é invalid_grant registra erro sem token', function (): void {
    [$n, , , , $saulo] = gravacoes_cenario();
    [$tr] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/token', ['status' => 503, 'json' => ['error' => 'x']]]]);
    $g = agenda_google_conectado($n, $saulo, $tr);
    lanca(fn () => $g->tokenDeAcesso());
    $e = $g->estado();
    eq('Google indisponível (status 503).', $e['erro']);
    eq('conectado', $e['situacao']);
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

// ---- Tarefa 2: sincronização pela Rotina ----

const AG_FB = 'https://www.googleapis.com/calendar/v3/freeBusy';
const AG_EV = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';
const AG_TOKEN_AT1 = ['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['access_token' => 'at1']]];

/** Cenário conectado, com uma gravação confirmada (evento_estado 'criar'). */
function agenda_google_sync_cenario(array $respostas, string $data = '2026-11-10', string $turno = 'manha'): array
{
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    [$tr, $chamadas] = agenda_google_falso(array_merge([agenda_google_ok_token()], $respostas));
    $g = agenda_google_conectado($n, $saulo, $tr);
    $grav = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], $data, $turno), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $grav['id'], 'confirmar', '', $agora);

    return [$n, $g, $chamadas, (int) $grav['id'], $agora, $ana];
}

function agenda_google_fb_ok(array $busy = []): array
{
    return [AG_FB, ['status' => 200, 'json' => ['calendars' => ['primary' => ['busy' => $busy]]]]];
}

function agenda_google_metodos(ArrayObject $chamadas, string $metodo): int
{
    return count(array_filter($chamadas->getArrayCopy(), fn ($c) => $c[0] === $metodo && str_contains($c[1], 'googleapis.com/calendar')));
}

t('agenda google: janela', function (): void {
    [$n] = gravacoes_cenario();
    [$tr] = agenda_google_falso([]);
    $g = agenda_google_instancia($n, $tr);
    eq(['de' => '2026-11-10T00:00:00-03:00', 'ate' => '2026-12-01T00:00:00-03:00'], $g->janela(new DateTimeImmutable('2026-11-09T13:00:00Z')));
    eq('2026-11-10T00:00:00-03:00', $g->janela(new DateTimeImmutable('2026-11-10T02:30:00Z'))['de']);
});

t('agenda google: montarEvento', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    [$tr] = agenda_google_falso([]);
    $gi = agenda_google_instancia($n, $tr);
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-12', 'tarde', ['roteiro_link' => null, 'roteiro_escritorio' => true]), 'rotina', $agora);
    $e = $gi->montarEvento($n->gravacoes->obter($g['id']));
    ok(str_starts_with($e['summary'], 'Gravação · '), $e['summary']);
    eq('2026-11-12T13:30:00', $e['start']['dateTime']);
    eq('2026-11-12T18:00:00', $e['end']['dateTime']);
    eq('America/Sao_Paulo', $e['start']['timeZone']);
    eq('America/Sao_Paulo', $e['end']['timeZone']);
    ok(!array_key_exists('location', $e));
    ok(str_contains($e['description'], 'em produção pelo escritório'));
    ok(str_contains($e['description'], 'Rotina: https://rotina.whatsredirect.pro/gravacoes'));
    eq((string) $g['id'], $e['extendedProperties']['private']['gravacao_id']);
    $n->pdo->prepare("UPDATE gravacoes SET local = 'Rua A, 10' WHERE id = ?")->execute([$g['id']]);
    eq('Rua A, 10', $gi->montarEvento($n->gravacoes->obter($g['id']))['location']);
});

t('agenda google: sincronizar publica ocupados e cria evento', function (): void {
    [$n, $gi, $chamadas, $id, $agora] = agenda_google_sync_cenario([
        agenda_google_fb_ok([['start' => '2026-11-10T09:00:00-03:00', 'end' => '2026-11-10T10:00:00-03:00']]),
        [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => []]]],
        [AG_EV, ['status' => 200, 'json' => ['id' => 'ev1']]],
        AG_TOKEN_AT1,
    ]);
    $r = $gi->sincronizar($agora);
    eq(['ocupados' => 1, 'criados' => 1, 'apagados' => 0, 'erros' => []], $r);
    $t = array_values(array_filter($n->gravacoes->turnosLivres($agora)['turnos'], fn ($x) => $x['data'] === '2026-11-10' && $x['turno'] === 'manha'));
    eq(false, $t[0]['livre']);
    $g = $n->gravacoes->obter($id);
    eq(['criado', 'ev1'], [$g['evento_estado'], $g['evento_id']]);
    $fb = array_values(array_filter($chamadas->getArrayCopy(), fn ($c) => $c[1] === AG_FB))[0];
    eq('at1', $fb[4]);
    eq('primary', $fb[3]['items'][0]['id']);
    eq('2026-11-10T00:00:00-03:00', $fb[3]['timeMin']);
    $e = $gi->estado();
    ok($e['sincronizado_em'] !== null);
    ok(in_array($e['erro'], [null, ''], true));
    ok(!str_contains(json_encode($e), 'at1'));
});

t('agenda google: evento já existente não duplica', function (): void {
    [$n, $gi, $chamadas, $id, $agora] = agenda_google_sync_cenario([
        agenda_google_fb_ok(),
        [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => [['id' => 'ev9']]]]],
        AG_TOKEN_AT1,
    ]);
    $r = $gi->sincronizar($agora);
    eq(1, $r['criados']);
    eq(1, agenda_google_metodos($chamadas, 'POST'), 'só o freeBusy usa POST');
    eq('ev9', $n->gravacoes->obter($id)['evento_id']);
    $get = array_values(array_filter($chamadas->getArrayCopy(), fn ($c) => $c[0] === 'GET'))[0];
    ok(str_contains($get[1], 'privateExtendedProperty=gravacao_id%3D' . $id), $get[1]);
});

t('agenda google: apagar', function (): void {
    foreach ([200, 404, 410] as $status) {
        [$n, $gi, $chamadas, $id, $agora, $ana] = agenda_google_sync_cenario([agenda_google_fb_ok(), [AG_EV . '/ev1', ['status' => $status, 'json' => null]], AG_TOKEN_AT1]);
        $n->gravacoes->marcarEvento($id, 'criado', 'ev1');
        $n->gravacoes->cancelar($ana, $id, 'mudou', $agora);
        eq('apagar', $n->gravacoes->obter($id)['evento_estado']);
        $r = $gi->sincronizar($agora);
        eq(1, $r['apagados']);
        eq([], $r['erros']);
        eq('apagado', $n->gravacoes->obter($id)['evento_estado']);
        eq(1, agenda_google_metodos($chamadas, 'DELETE'));
    }

    [$n, $gi, $chamadas, $id, $agora] = agenda_google_sync_cenario([agenda_google_fb_ok(), [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => []]]], AG_TOKEN_AT1]);
    $n->pdo->prepare("UPDATE gravacoes SET estado = 'cancelada', evento_estado = 'apagar', evento_id = '' WHERE id = ?")->execute([$id]);
    eq(1, $gi->sincronizar($agora)['apagados']);
    eq('apagado', $n->gravacoes->obter($id)['evento_estado']);
    eq(0, agenda_google_metodos($chamadas, 'DELETE'));

    [$n, $gi, $chamadas, $id, $agora] = agenda_google_sync_cenario([agenda_google_fb_ok(), [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => [['id' => 'ev7']]]]], [AG_EV . '/ev7', ['status' => 204, 'json' => null]], AG_TOKEN_AT1]);
    $n->pdo->prepare("UPDATE gravacoes SET estado = 'cancelada', evento_estado = 'apagar', evento_id = '' WHERE id = ?")->execute([$id]);
    eq(1, $gi->sincronizar($agora)['apagados']);
    eq(1, agenda_google_metodos($chamadas, 'DELETE'));
});

t('agenda google: freeBusy com erro não publica', function (): void {
    [$n, $gi, , , $agora] = agenda_google_sync_cenario([
        [AG_FB, ['status' => 200, 'json' => ['calendars' => ['primary' => ['errors' => [['domain' => 'global', 'reason' => 'notFound']], 'busy' => []]]]]],
        AG_TOKEN_AT1,
    ]);
    $r = $gi->sincronizar($agora);
    eq(null, $n->gravacoes->turnosLivres($agora)['lido_em']);
    ok(count(array_filter($r['erros'], fn ($e) => str_contains($e, 'notFound'))) === 1, json_encode($r));
    ok(!str_contains(json_encode($r), 'at1'));
    eq(null, $gi->estado()['sincronizado_em']);
    ok(str_contains((string) $gi->estado()['erro'], 'notFound'));

    [$n, $gi, , , $agora] = agenda_google_sync_cenario([[AG_FB, ['status' => 500, 'json' => ['error' => ['message' => 'segredo-at1', 'errors' => [['reason' => 'backendError']]]]]], AG_TOKEN_AT1]);
    $r = $gi->sincronizar($agora);
    eq(null, $n->gravacoes->turnosLivres($agora)['lido_em']);
    ok(str_contains($r['erros'][0], '500') && !str_contains(json_encode($r), 'segredo') && !str_contains(json_encode($r), 'at1'), json_encode($r));
});

t('agenda google: ritmo', function (): void {
    $cenario = fn () => agenda_google_sync_cenario([agenda_google_fb_ok(), [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => []]]], [AG_EV, ['status' => 200, 'json' => ['id' => 'evN']]], AG_TOKEN_AT1]);
    $sp = new DateTimeZone('America/Sao_Paulo');

    [, $gi] = $cenario();
    ok($gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp)) !== null, '10:00 roda');
    eq(null, $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:03', $sp)), '10:03 não roda');
    ok($gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:05', $sp)) !== null, '10:05 roda');

    [$n, $gi, , $id] = $cenario();
    $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp));
    eq(null, $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:02', $sp)));
    $n->pdo->prepare("UPDATE gravacoes SET evento_estado = 'criar', evento_id = '' WHERE id = ?")->execute([$id]);
    $r = $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:03', $sp));
    eq(1, $r['criados']);
    eq('criado', $n->gravacoes->obter($id)['evento_estado']);

    [$n] = gravacoes_cenario();
    [$tr, $chamadas] = agenda_google_falso([]);
    eq(null, agenda_google_instancia($n, $tr)->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp)));
    eq(null, agenda_google_instancia($n, $tr, '')->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp)));
    eq(0, count($chamadas));
});

t('agenda google: falha no freeBusy não repete a cada minuto', function (): void {
    $sp = new DateTimeZone('America/Sao_Paulo');
    [$n, $gi, $chamadas, $id] = agenda_google_sync_cenario([[AG_FB, ['status' => 500, 'json' => null]], AG_TOKEN_AT1]);
    $n->gravacoes->marcarEvento($id, 'criado', 'ev1');
    $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp));
    $antes = count($chamadas);
    eq(null, $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:01', $sp)));
    eq($antes, count($chamadas));
});

t('agenda google: expirada no meio não quebra', function (): void {
    $sp = new DateTimeZone('America/Sao_Paulo');
    [, $gi] = agenda_google_sync_cenario([['https://oauth2.googleapis.com/token', ['status' => 400, 'json' => ['error' => 'invalid_grant']]]]);
    $r = $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp));
    eq(['Google Agenda desconectada.'], $r['erros']);
    eq('expirada', $gi->estado()['situacao']);
    eq(null, $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:10', $sp)));
});

t('agenda google: evento que falha não trava o freeBusy', function (): void {
    $sp = new DateTimeZone('America/Sao_Paulo');
    [$n, $gi, $chamadas, $id] = agenda_google_sync_cenario([
        agenda_google_fb_ok(),
        [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => []]]],
        [AG_EV, ['status' => 500, 'json' => ['error' => ['errors' => [['reason' => 'backendError']]]]]],
        AG_TOKEN_AT1,
    ]);
    $fbs = fn () => count(array_filter($chamadas->getArrayCopy(), fn ($c) => $c[1] === AG_FB));
    $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp));
    eq(1, $fbs());
    $s0 = $gi->estado()['sincronizado_em'];
    ok($s0 !== null);

    foreach (['10:01', '10:02', '10:03', '10:04'] as $h) {
        $r = $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 ' . $h, $sp));
        ok($r !== null && $r['criados'] === 0 && count($r['erros']) === 1, 'evento tentado de novo às ' . $h);
        eq(1, $fbs(), 'freeBusy não roda às ' . $h);
    }

    eq('criar', $n->gravacoes->obter($id)['evento_estado']);
    $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:05', $sp));
    eq(2, $fbs(), 'freeBusy volta às 10:05');
    ok($gi->estado()['sincronizado_em'] !== $s0);
});

t('agenda google: rodada só de eventos não apaga o erro do freeBusy', function (): void {
    $sp = new DateTimeZone('America/Sao_Paulo');
    [$n, $gi, , $id] = agenda_google_sync_cenario([
        [AG_FB, ['status' => 500, 'json' => ['error' => ['errors' => [['reason' => 'backendError']]]]]],
        [AG_EV . '?privateExtendedProperty', ['status' => 200, 'json' => ['items' => [['id' => 'evX']]]]],
        AG_TOKEN_AT1,
    ]);
    $n->gravacoes->marcarEvento($id, 'criado', 'ev1');
    $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:00', $sp));
    ok(str_contains((string) $gi->estado()['erro'], 'backendError'), 'erro do freeBusy registrado');
    eq(null, $gi->estado()['sincronizado_em']);

    $n->pdo->prepare("UPDATE gravacoes SET evento_estado = 'criar', evento_id = '' WHERE id = ?")->execute([$id]);
    $r = $gi->sincronizarSeNaHora(new DateTimeImmutable('2026-11-09 10:01', $sp));
    eq(1, $r['criados']);
    ok(str_contains((string) $gi->estado()['erro'], 'backendError'), 'rodada de evento limpou o erro do freeBusy: ' . json_encode($gi->estado()['erro']));
    ok(!str_contains(json_encode($gi->estado()), 'at1'));
});

// ---- Botão Conectar e rotas OAuth (Tarefa 3)
const AG_CFG = ['client_id' => 'cid', 'client_secret' => 'seg', 'url_publica' => 'https://rotina.whatsredirect.pro'];

function agenda_google_http_get(App $app, Sessao $s, string $caminho, array $query = []): Response
{
    return $app->handle(new Request('GET', $caminho, $query, [], [], '10.0.0.1', $s));
}

t('agenda google http: /google/conectar só para o videomaker; guarda o state e vai para o Google', function (): void {
    [$tr] = agenda_google_falso([]);
    [$app, , $s] = gravacoes_http($tr, AG_CFG);
    eq(403, agenda_google_http_get($app, $s['ana'], '/google/conectar')->status, 'gestor');
    eq(403, agenda_google_http_get($app, $s['admin'], '/google/conectar')->status, 'admin que não é videomaker');
    $r = agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    eq(302, $r->status);
    ok(str_starts_with($r->headers['Location'], 'https://accounts.google.com/'), 'vai ao Google');
    $state = (string) ($s['saulo']->d['google_state'] ?? '');
    ok(strlen($state) === 32, 'state guardado na sessão');
    parse_str((string) parse_url($r->headers['Location'], PHP_URL_QUERY), $q);
    eq($state, $q['state'] ?? null, 'state na URL é o da sessão');
});

t('agenda google http: /google/conectar sem configuração volta para a aba com erro', function (): void {
    [$tr] = agenda_google_falso([]);
    [$app, , $s] = gravacoes_http($tr, ['client_id' => '', 'client_secret' => '', 'url_publica' => '']);
    $r = agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    eq([302, '/gravacoes?google=erro'], [$r->status, $r->headers['Location'] ?? null]);
    ok(!isset($s['saulo']->d['google_state']));
});

t('agenda google http: retorno com state ausente ou errado dá 400 e não grava nada', function (): void {
    [$tr] = agenda_google_falso([agenda_google_ok_token()]);
    [$app, $n, $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc']);
    eq(400, $r->status);
    ok(str_contains($r->body, 'Pedido de conexão inválido. Volte para Gravações e tente de novo.'));
    eq(400, agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => 'errado'])->status);
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'google_agenda_video'")->fetchColumn(), 'nada gravado');
});

t('agenda google http: state, code ou error em array não quebra', function (): void {
    [$tr] = agenda_google_falso([agenda_google_ok_token()]);
    [$app, , $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    eq(400, agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['state' => ['x'], 'code' => 'abc'])->status);
    $state = (string) $s['saulo']->d['google_state'];
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['state' => $state, 'code' => ['x']]);
    eq(302, $r->status, 'code em array vira vazio, sem 500');
});

t('agenda google http: erro da conexão aparece no google do admin', function (): void {
    [$tr] = agenda_google_falso([['https://oauth2.googleapis.com/token', ['status' => 200, 'json' => ['refresh_token' => 'rt1', 'scope' => 'openid']]]]);
    [$app, , $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => (string) $s['saulo']->d['google_state']]);
    eq('/gravacoes?google=erro', $r->headers['Location'] ?? null);
    $t = gravacoes_req($app, $s['admin'], 'GET', '/api/gravacoes/turnos');
    ok(str_contains((string) ($t['google']['erro'] ?? ''), 'permissões da agenda'), 'erro presente');
});

t('agenda google http: retorno certo conecta; repetir o state dá 400', function (): void {
    [$tr] = agenda_google_falso([agenda_google_ok_token()]);
    [$app, $n, $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    $state = (string) $s['saulo']->d['google_state'];
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => $state]);
    eq([302, '/gravacoes?google=conectado'], [$r->status, $r->headers['Location'] ?? null]);
    eq('conectado', $n->agendaGoogle->estado()['situacao']);
    eq(400, agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => $state])->status, 'replay');
});

t('agenda google http: retorno com falha do Google vai para erro e consome o state', function (): void {
    [$tr] = agenda_google_falso([['https://oauth2.googleapis.com/token', ['status' => 400, 'json' => ['error' => 'invalid_grant']]]]);
    [$app, , $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    $state = (string) $s['saulo']->d['google_state'];
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => $state]);
    eq([302, '/gravacoes?google=erro'], [$r->status, $r->headers['Location'] ?? null]);
    eq(400, agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => $state])->status, 'state já consumido');
});

t('agenda google http: retorno com error=access_denied vai para cancelado', function (): void {
    [$tr] = agenda_google_falso([]);
    [$app, $n, $s] = gravacoes_http($tr, AG_CFG);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    $r = agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['error' => 'access_denied', 'state' => (string) $s['saulo']->d['google_state']]);
    eq([302, '/gravacoes?google=cancelado'], [$r->status, $r->headers['Location'] ?? null]);
    eq('desconectado', $n->agendaGoogle->estado()['situacao']);
});

t('agenda google http: turnos trazem google só para o videomaker e o admin, sem token', function (): void {
    [$tr] = agenda_google_falso([agenda_google_ok_token()]);
    [$app, $n, $s, , $u] = gravacoes_http($tr, AG_CFG);
    $n->auth->definirAbas((int) $u['ana']['id'], ['gravacoes']);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => (string) $s['saulo']->d['google_state']]);
    $ana = gravacoes_req($app, $s['ana'], 'GET', '/api/gravacoes/turnos');
    eq(200, $ana['status']);
    ok(array_key_exists('google', $ana) && $ana['google'] === null, 'gestor: google null');
    foreach (['admin', 'saulo'] as $quem) {
        $t = gravacoes_req($app, $s[$quem], 'GET', '/api/gravacoes/turnos');
        eq('saulo@gmail.com', $t['google']['email'] ?? null, $quem);
        eq('conectado', $t['google']['situacao'] ?? null);
        eq(true, $t['google']['configurado'] ?? null);
        ok(!str_contains($t['body'], 'rt1') && !str_contains($t['body'], 'at1'), 'sem token no corpo');
    }
});

t('agenda google http: desconectar exige CSRF e papel (videomaker ou admin)', function (): void {
    [$tr] = agenda_google_falso([agenda_google_ok_token(), ['https://oauth2.googleapis.com/revoke', ['status' => 200, 'json' => []]]]);
    [$app, $n, $s, , $u] = gravacoes_http($tr, AG_CFG);
    $n->auth->definirAbas((int) $u['ana']['id'], ['gravacoes']);
    agenda_google_http_get($app, $s['saulo'], '/google/conectar');
    agenda_google_http_get($app, $s['saulo'], '/google/retorno', ['code' => 'abc', 'state' => (string) $s['saulo']->d['google_state']]);
    $semCsrf = $app->handle(new Request('POST', '/api/google/desconectar', [], [], [], '10.0.0.1', $s['admin']));
    eq(403, $semCsrf->status, 'sem CSRF');
    eq(403, gravacoes_req($app, $s['ana'], 'POST', '/api/google/desconectar')['status'], 'gestor');
    eq('conectado', $n->agendaGoogle->estado()['situacao']);
    eq(200, gravacoes_req($app, $s['admin'], 'POST', '/api/google/desconectar')['status'], 'admin');
    eq('desconectado', $n->agendaGoogle->estado()['situacao']);
});
