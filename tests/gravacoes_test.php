<?php

declare(strict_types=1);

// Gravações com o videomaker (09/12/2026): pedido do gestor, confirmação do Saulo, agenda do Google e roteiro.

/** Cenário com o videomaker Saulo (gestor só com a aba Esteira · Video Maker). Relógio fixo: segunda 09/11/2026 10:00. */
function gravacoes_cenario(): array
{
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $saulo = $n->auth->buscar($n->auth->criar('Saulo', 'saulo@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $saulo['id'], ['video_maker']);
    $saulo = $n->auth->buscar((int) $saulo['id']);
    $agora = new DateTimeImmutable('2026-11-09 10:00', new DateTimeZone('America/Sao_Paulo'));

    return [$n, $admin, $ana, $beto, $saulo, $ids, $agora];
}

function gravacoes_pedido(int $clienteId, string $data = '2026-11-10', string $turno = 'manha', array $extra = []): array
{
    return array_merge(['cliente_id' => $clienteId, 'data' => $data, 'turno' => $turno, 'roteiro_link' => 'https://docs.google.com/roteiro',
        'roteiro_escritorio' => false, 'referencia_link' => null, 'local' => null, 'observacao' => null], $extra);
}

function gravacoes_ocupado(string $inicio, string $fim): array
{
    return ['inicio' => $inicio, 'fim' => $fim];
}

t('gravacoes: turnos da janela', function (): void {
    [$n, , , , , , $agora] = gravacoes_cenario();
    $r = $n->gravacoes->turnosLivres($agora);
    $t = $r['turnos'];
    eq(['data' => '2026-11-10', 'dia' => 'terca', 'turno' => 'manha'], array_intersect_key($t[0], array_flip(['data', 'dia', 'turno'])));
    eq(['data' => '2026-11-30', 'turno' => 'tarde'], array_intersect_key(end($t), array_flip(['data', 'turno'])));
    eq(true, $r['agenda_desatualizada']);
    eq(null, $r['lido_em']);

    foreach ($t as $x) {
        ok(!in_array((int) (new DateTimeImmutable($x['data']))->format('N'), [6, 7], true), 'fim de semana: ' . $x['data']);
        eq(true, $x['livre']);
    }

    eq(30, count($t), '15 dias úteis x 2 turnos');
});

t('gravacoes: evento do google ocupa só com interseção', function (): void {
    [$n, , , , , , $agora] = gravacoes_cenario();
    $achar = function (string $data, string $turno) use ($n, $agora): array {
        foreach ($n->gravacoes->turnosLivres($agora)['turnos'] as $x) {
            if ($x['data'] === $data && $x['turno'] === $turno) {
                return $x;
            }
        }
        throw new RuntimeException('turno não achado');
    };
    eq(3, $n->gravacoes->publicarAgenda([
        gravacoes_ocupado('2026-11-10T11:30:00-03:00', '2026-11-10T12:30:00-03:00'),
        gravacoes_ocupado('2026-11-11T12:00:00-03:00', '2026-11-11T13:30:00-03:00'),
        gravacoes_ocupado('2026-11-12T00:00:00-03:00', '2026-11-13T00:00:00-03:00'),
    ], $agora));
    $m = $achar('2026-11-10', 'manha');
    eq(false, $m['livre']);
    eq('agenda', $m['motivo']);
    eq(true, $achar('2026-11-10', 'tarde')['livre']);
    eq(true, $achar('2026-11-11', 'manha')['livre']);
    eq(true, $achar('2026-11-11', 'tarde')['livre']);
    eq(false, $achar('2026-11-12', 'manha')['livre']);
    eq(false, $achar('2026-11-12', 'tarde')['livre']);
    eq(true, $achar('2026-11-13', 'manha')['livre']);
    eq(false, $n->gravacoes->turnosLivres($agora)['agenda_desatualizada']);
    // publicar de novo substitui tudo
    eq(0, $n->gravacoes->publicarAgenda([], $agora));
    eq(true, $achar('2026-11-10', 'manha')['livre']);
    // inválido não grava nada: a leitura anterior continua
    $n->gravacoes->publicarAgenda([gravacoes_ocupado('2026-11-10T08:00:00-03:00', '2026-11-10T09:00:00-03:00')], $agora);
    lanca(fn () => $n->gravacoes->publicarAgenda([gravacoes_ocupado('2026-11-11T08:00:00-03:00', '2026-11-11T09:00:00-03:00'),
        gravacoes_ocupado('2026-11-11T10:00:00-03:00', '2026-11-11T10:00:00-03:00')], $agora));
    lanca(fn () => $n->gravacoes->publicarAgenda([gravacoes_ocupado('lixo', '2026-11-11T10:00:00-03:00')], $agora));
    eq(false, $achar('2026-11-10', 'manha')['livre'], 'a leitura anterior continua');
    eq(true, $achar('2026-11-11', 'manha')['livre']);
});

t('gravacoes: agenda desatualizada depois de 30 min', function (): void {
    [$n, , , , , , $agora] = gravacoes_cenario();
    $tz = new DateTimeZone('America/Sao_Paulo');
    $n->gravacoes->publicarAgenda([], new DateTimeImmutable('2026-11-09 09:31', $tz));
    eq(false, $n->gravacoes->turnosLivres($agora)['agenda_desatualizada']);
    ok($n->gravacoes->turnosLivres($agora)['lido_em'] !== null, 'lido_em');
    $n->gravacoes->publicarAgenda([], new DateTimeImmutable('2026-11-09 09:29', $tz));
    eq(true, $n->gravacoes->turnosLivres($agora)['agenda_desatualizada']);
});

t('gravacoes: pedir valida', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    $pedir = fn (array $d) => fn () => $n->gravacoes->pedir($ana, $d, 'rotina', $agora);
    lanca($pedir(gravacoes_pedido($ids['bill'], extra: ['roteiro_link' => null])), 'roteiro');
    lanca($pedir(gravacoes_pedido($ids['bill'], extra: ['roteiro_link' => '', 'roteiro_escritorio' => false])), 'roteiro');
    lanca($pedir(gravacoes_pedido($ids['bill'], extra: ['roteiro_link' => 'ftp://x'])), 'link');
    lanca($pedir(gravacoes_pedido($ids['bill'], extra: ['referencia_link' => 'ftp://x'])), 'link');
    lanca($pedir(gravacoes_pedido($ids['bill'], '2026-11-09')), 'próximos');
    lanca($pedir(gravacoes_pedido($ids['bill'], '2026-12-01')), 'próximos');
    lanca($pedir(gravacoes_pedido($ids['bill'], '2026-11-14')), 'dia útil');
    lanca($pedir(gravacoes_pedido($ids['bill'], '2026-11-10', 'noite')), 'turno');
    lanca($pedir(gravacoes_pedido($ids['db'])), 'gestor');
    lanca($pedir(gravacoes_pedido(99999)), 'Cliente');
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM gravacoes')->fetchColumn());
    // ok: só o link do roteiro; só "escritório faz"
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    eq(['aguardando', 'link'], [$g['estado'], $g['roteiro_estado']]);
    $g2 = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-10', 'tarde', ['roteiro_link' => null, 'roteiro_escritorio' => true]), 'rotina', $agora);
    eq('a_fazer', $g2['roteiro_estado']);
    eq('', $g2['roteiro_link']);
    eq('whatsapp', $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-11'), 'whatsapp', $agora)['origem']);
    lanca(fn () => $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-12'), 'telegram', $agora), 'origem');
});

t('gravacoes: pedir sem videomaker e local padrão', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $n->pdo->prepare("UPDATE clientes SET endereco = 'Rua A, 10' WHERE id = ?")->execute([$ids['bill']]);
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], extra: ['observacao' => 'Levar tripé']), 'rotina', $agora);
    eq('Rua A, 10', $g['local']);
    eq('Levar tripé', $g['observacao']);
    eq(['id' => (int) $ana['id'], 'nome' => 'Ana'], $g['pedido_por']);
    eq('BILL BORRACHA', $g['cliente_nome']);
    eq('nenhum', $g['evento_estado']);
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-11', extra: ['local' => 'Estúdio']), 'rotina', $agora);
    eq('Estúdio', $g['local']);
    $n->pdo->prepare('UPDATE usuarios SET ativo = 0 WHERE id = ?')->execute([(int) $saulo['id']]);
    lanca(fn () => $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-12'), 'rotina', $agora), 'Nenhum videomaker cadastrado na Rotina.');
});

t('gravacoes: mesmo turno não aceita dois pedidos', function (): void {
    [$n, $admin, $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    lanca(fn () => $n->gravacoes->pedir($admin, gravacoes_pedido($ids['db']), 'rotina', $agora), 'acabou de ser pedido');
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM gravacoes')->fetchColumn());
    $n->gravacoes->responder($saulo, $g['id'], 'recusar', 'Estou viajando', $agora);
    $n->gravacoes->pedir($admin, gravacoes_pedido($ids['db']), 'rotina', $agora);
    eq(2, (int) $n->pdo->query('SELECT COUNT(*) FROM gravacoes')->fetchColumn());
});

t('gravacoes: turno ocupado por gravação aparece em turnosLivres', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $x = $n->gravacoes->turnosLivres($agora)['turnos'][0];
    eq(false, $x['livre']);
    eq('gravacao', $x['motivo']);
    eq(['id' => $g['id'], 'cliente_nome' => 'BILL BORRACHA', 'estado' => 'aguardando'], $x['gravacao']);
    eq(true, $n->gravacoes->turnosLivres($agora)['turnos'][1]['livre']);
});

t('gravacoes: pedido cria aviso para o videomaker', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $av = $n->esteira->avisos();
    eq(1, count($av));
    eq('pessoa:' . $saulo['id'] . ':Saulo', $av[0]['grupo']);
    ok(str_contains($av[0]['texto'], 'BILL BORRACHA'), $av[0]['texto']);
    ok(str_contains($av[0]['texto'], 'terça 10/11 de manhã'), $av[0]['texto']);
    ok(str_contains($av[0]['texto'], 'Pedido por Ana'), $av[0]['texto']);
    ok(str_contains($av[0]['texto'], 'https://rotina.whatsredirect.pro/gravacoes'), $av[0]['texto']);
});

t('gravacoes: só o videomaker responde', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    lanca(fn () => $n->gravacoes->responder($ana, $g['id'], 'confirmar', '', $agora), 'videomaker');
    lanca(fn () => $n->gravacoes->responder($saulo, $g['id'], 'recusar', '', $agora), 'motivo');
    lanca(fn () => $n->gravacoes->responder($saulo, $g['id'], 'adiar', '', $agora));
    $r = $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', $agora);
    eq('confirmada', $r['estado']);
    eq('criar', $r['evento_estado']);
    ok($r['respondido_em'] !== null, 'respondido_em');
    $card = $n->pdo->query("SELECT coluna, proxima_data FROM esteira WHERE tipo = 'video' AND cliente_id = " . $ids['bill'])->fetch();
    eq(['coluna' => 'marcada', 'proxima_data' => '2026-11-10'], $card);
    $av = array_values(array_filter($n->esteira->avisos(), fn (array $a): bool => $a['grupo'] === 'pessoa:' . $ana['id'] . ':Ana'));
    eq(1, count($av));
    ok(str_starts_with($av[0]['texto'], '✅ Saulo confirmou a gravação de BILL BORRACHA'), $av[0]['texto']);
    lanca(fn () => $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', $agora), 'aguardando');
});

t('gravacoes: recusa libera o turno e avisa o gestor', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $r = $n->gravacoes->responder($saulo, $g['id'], 'recusar', 'Sem diária', $agora);
    eq(['recusada', 'Sem diária', 'nenhum'], [$r['estado'], $r['motivo'], $r['evento_estado']]);
    $av = array_values(array_filter($n->esteira->avisos(), fn (array $a): bool => str_starts_with($a['texto'], '❌')));
    eq(1, count($av));
    eq('❌ Gravação de BILL BORRACHA recusada: Sem diária. Escolha outro turno em https://rotina.whatsredirect.pro/gravacoes', $av[0]['texto']);
    eq(true, $n->gravacoes->turnosLivres($agora)['turnos'][0]['livre']);
});

t('gravacoes: cancelar e evento', function (): void {
    [$n, , $ana, $beto, $saulo, $ids, $agora] = gravacoes_cenario();
    $a = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $a['id'], 'confirmar', '', $agora);
    $n->gravacoes->marcarEvento($a['id'], 'criado', 'ev1');
    lanca(fn () => $n->gravacoes->cancelar($beto, $a['id'], 'x', $agora), 'quem pediu');
    lanca(fn () => $n->gravacoes->cancelar($ana, $a['id'], '', $agora), 'motivo');
    $c = $n->gravacoes->cancelar($ana, $a['id'], 'Cliente viajou', $agora);
    eq(['cancelada', 'apagar', 'ev1'], [$c['estado'], $c['evento_estado'], $c['evento_id']]);
    $b = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-11'), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $b['id'], 'confirmar', '', $agora);
    eq('apagar', $n->gravacoes->cancelar($ana, $b['id'], 'Mudou', $agora)['evento_estado']);
    $av = array_values(array_filter($n->esteira->avisos(), fn (array $x): bool => str_starts_with($x['texto'], '🚫')));
    eq(2, count($av));
    eq('pessoa:' . $saulo['id'] . ':Saulo', $av[0]['grupo']);
    ok(str_contains($av[0]['texto'], 'Motivo: '), $av[0]['texto']);
    lanca(fn () => $n->gravacoes->cancelar($ana, $b['id'], 'de novo', $agora), 'aguardando');
});

t('gravacoes: cancelar só antes da data', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $depois = new DateTimeImmutable('2026-11-11 08:00', new DateTimeZone('America/Sao_Paulo'));
    lanca(fn () => $n->gravacoes->cancelar($ana, $g['id'], 'tarde demais', $depois), 'data');
    eq('cancelada', $n->gravacoes->cancelar($ana, $g['id'], 'no dia', new DateTimeImmutable('2026-11-10 07:00', new DateTimeZone('America/Sao_Paulo')))['estado']);
});

t('gravacoes: pendências do escritório e roteiro', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], extra: ['roteiro_link' => null, 'roteiro_escritorio' => true]), 'rotina', $agora);
    eq([$g['id']], array_column($n->gravacoes->pendenciasEscritorio($agora)['roteiros'], 'id'));
    lanca(fn () => $n->gravacoes->anexarRoteiro($g['id'], 'ftp://x'), 'link');
    $r = $n->gravacoes->anexarRoteiro($g['id'], 'https://docs.google.com/x');
    eq(['feito', 'https://docs.google.com/x'], [$r['roteiro_estado'], $r['roteiro_link']]);
    eq([], $n->gravacoes->pendenciasEscritorio($agora)['roteiros']);
    lanca(fn () => $n->gravacoes->anexarRoteiro($g['id'], 'https://docs.google.com/y'), 'roteiro');
    eq([], $n->gravacoes->pendenciasEscritorio()['eventos']);
    $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', $agora);
    eq([$g['id']], array_column($n->gravacoes->pendenciasEscritorio()['eventos'], 'id'));
    lanca(fn () => $n->gravacoes->marcarEvento($g['id'], 'criado'), 'evento');
    $n->gravacoes->marcarEvento($g['id'], 'criado', 'ev2');
    eq([], $n->gravacoes->pendenciasEscritorio()['eventos']);
    eq('criado', $n->gravacoes->obter($g['id'])['evento_estado']);
    lanca(fn () => $n->gravacoes->marcarEvento($g['id'], 'outro'));
});

t('gravacoes: links escondidos para quem não pode ver', function (): void {
    [$n, $admin, $ana, $beto, $saulo, $ids, $agora] = gravacoes_cenario();
    $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], extra: ['referencia_link' => 'https://instagram.com/p/1', 'observacao' => 'segredo', 'local' => 'Rua X']), 'rotina', $agora);
    $ver = fn (array $u): array => $n->gravacoes->listar($u)[0];
    $b = $ver($beto);
    eq(['', '', '', ''], [$b['roteiro_link'], $b['referencia_link'], $b['observacao'], $b['local']]);
    eq('BILL BORRACHA', $b['cliente_nome']);

    foreach ([$saulo, $ana, $admin] as $u) {
        eq('https://docs.google.com/roteiro', $ver($u)['roteiro_link']);
        eq('Rua X', $ver($u)['local']);
    }
});

t('gravacoes: listar filtra e ordena', function (): void {
    [$n, $admin, $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $a = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-11', 'tarde'), 'rotina', $agora);
    $b = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-11', 'manha'), 'rotina', $agora);
    $c = $n->gravacoes->pedir($admin, gravacoes_pedido($ids['db'], '2026-11-10', 'tarde'), 'rotina', $agora);
    eq([$c['id'], $b['id'], $a['id']], array_column($n->gravacoes->listar($admin), 'id'));
    $n->gravacoes->responder($saulo, $b['id'], 'confirmar', '', $agora);
    eq([$b['id']], array_column($n->gravacoes->listar($admin, ['estado' => 'confirmada']), 'id'));
    eq([$c['id']], array_column($n->gravacoes->listar($admin, ['cliente_id' => $ids['db']]), 'id'));
    eq([$b['id'], $a['id']], array_column($n->gravacoes->listar($admin, ['de' => '2026-11-11']), 'id'));
    eq([$c['id']], array_column($n->gravacoes->listar($admin, ['ate' => '2026-11-10']), 'id'));
    eq(null, $n->gravacoes->obter(9999));
});

t('gravacoes: agenda só aceita ISO-8601 e normaliza o fuso', function (): void {
    [$n, , , , , , $agora] = gravacoes_cenario();
    lanca(fn () => $n->gravacoes->publicarAgenda([gravacoes_ocupado('', '2026-11-10T10:00:00-03:00')], $agora));
    lanca(fn () => $n->gravacoes->publicarAgenda([gravacoes_ocupado('2026-11-10T09:00:00-03:00', 'tomorrow')], $agora));
    eq(null, $n->gravacoes->turnosLivres($agora)['lido_em'], 'nada gravado');
    $n->gravacoes->publicarAgenda([gravacoes_ocupado('2026-11-10T14:30:00Z', '2026-11-10T15:00:00Z')], $agora);
    $x = $n->gravacoes->turnosLivres($agora)['turnos'];
    eq([false, 'agenda'], [$x[0]['livre'], $x[0]['motivo']]);
    eq(true, $x[1]['livre']);
    $salvo = json_decode((string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'agenda_video_ocupado'")->fetchColumn(), true);
    eq('2026-11-10T11:30:00-03:00', $salvo['ocupados'][0]['inicio']);
});

t('gravacoes: evento criado de gravação cancelada vira apagar', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', $agora);
    $n->gravacoes->cancelar($ana, $g['id'], 'Mudou', $agora);
    eq('apagar', $n->gravacoes->obter($g['id'])['evento_estado']);
    $n->gravacoes->marcarEvento($g['id'], 'criado', 'evX');
    $o = $n->gravacoes->obter($g['id']);
    eq(['apagar', 'evX'], [$o['evento_estado'], $o['evento_id']]);
});

t('gravacoes: não confirma data que já passou; id inválido não é gestor', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    $depois = new DateTimeImmutable('2026-11-11 08:00', new DateTimeZone('America/Sao_Paulo'));
    lanca(fn () => $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', $depois), 'Essa data já passou.');
    eq('aguardando', $n->gravacoes->obter($g['id'])['estado']);
    lanca(fn () => $n->gravacoes->pedir(['id' => 0, 'papel' => 'gestor', 'nome' => 'X'], gravacoes_pedido($ids['bill'], '2026-11-12'), 'rotina', $agora), 'gestor');
});

t('gravacoes: relógio em UTC usa o dia de São Paulo; data ISO estrita', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora);
    // 11/11 01:00 UTC = 10/11 22:00 em São Paulo: a gravação de 10/11 ainda não passou
    eq('confirmada', $n->gravacoes->responder($saulo, $g['id'], 'confirmar', '', new DateTimeImmutable('2026-11-11T01:00:00Z'))['estado']);
    $utc = new DateTimeImmutable('2026-11-11T01:00:00Z');
    eq('cancelada', $n->gravacoes->cancelar($ana, $g['id'], 'Mudou', $utc)['estado']);
    foreach (['2026-11-10T14:30 tomorrow', '2026-11-10T14:30:00 +1 day'] as $ruim) {
        lanca(fn () => $n->gravacoes->publicarAgenda([gravacoes_ocupado($ruim, '2026-11-10T15:00:00Z')], $agora), 'ISO-8601');
    }
});

// ---- aba Gravações (tela + API), 09/12/2026
/** App com o relógio em segunda 09/11/2026 10:00 (São Paulo) e sessões de admin, Ana, Beto e Saulo (videomaker, aba gravacoes liberada). */
function gravacoes_http(?callable $transporteGoogle = null, ?array $cfgGoogle = null): array
{
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-09 10:00', new DateTimeZone('America/Sao_Paulo')), $transporteGoogle, $cfgGoogle);
    $n = Nucleo::montar($pdo);
    $admin = $n->auth->buscar($n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $beto = $n->auth->buscar($n->auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor'));
    $saulo = $n->auth->buscar($n->auth->criar('Saulo', 'saulo@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $saulo['id'], ['video_maker', 'gravacoes']);
    $ids = [
        'bill' => $n->clientes->criar($ana, ['nome' => 'BILL BORRACHA', 'dias' => ['segunda'], 'turno' => 'manha', 'endereco' => 'Rua das Flores, 10']),
        'db' => $n->clientes->criar($beto, ['nome' => 'DB CAMARÕES', 'dias' => ['terca'], 'turno' => 'manha']),
        'fora' => $n->clientes->criar($ana, ['nome' => 'CLIENTE PERDIDO', 'dias' => ['terca'], 'turno' => 'manha', 'status' => 'churn']),
    ];
    $sessoes = [];

    foreach (['admin' => 'admin@exemplo.com', 'ana' => 'ana@exemplo.com', 'beto' => 'beto@exemplo.com', 'saulo' => 'saulo@exemplo.com'] as $quem => $email) {
        $s = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $s));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $s->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $s));
        $sessoes[$quem] = $s;
    }

    return [$app, $n, $sessoes, $ids, ['ana' => $ana, 'beto' => $beto]];
}

function gravacoes_req(App $app, Sessao $s, string $metodo, string $caminho, array $dados = []): array
{
    $r = $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $s->d['csrf']], '10.0.0.1', $s));

    return ['status' => $r->status, 'body' => $r->body] + (json_decode($r->body, true) ?: []);
}

t('gravacoes http: a aba só abre para quem tem; confirmar por quem não é o videomaker dá 403', function (): void {
    [$app, $n, $s, $ids, $u] = gravacoes_http();
    eq(403, gravacoes_req($app, $s['ana'], 'GET', '/gravacoes')['status'], 'gestor sem a aba');
    eq(403, gravacoes_req($app, $s['ana'], 'GET', '/api/gravacoes/turnos')['status'], 'API também bloqueada');
    eq(403, gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill']))['status']);
    $n->auth->definirAbas((int) $u['ana']['id'], ['rotina', 'gravacoes']);
    $ana = gravacoes_req($app, $s['ana'], 'GET', '/gravacoes');
    eq(200, $ana['status'], 'com a aba liberada');
    ok(str_contains($ana['body'], 'id="gravacoes"') && str_contains($ana['body'], 'gravacoes.js') && str_contains($ana['body'], 'href="/gravacoes"'), 'tela, script e menu');
    eq(200, gravacoes_req($app, $s['admin'], 'GET', '/gravacoes')['status'], 'admin abre a aba');
    $g = gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill']));
    eq([200, 'aguardando'], [$g['status'], $g['gravacao']['estado'] ?? null], 'Ana pede');
    eq(403, gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes/' . $g['gravacao']['id'] . '/confirmar')['status'], 'Ana não é o videomaker');
    eq(200, gravacoes_req($app, $s['saulo'], 'GET', '/gravacoes')['status'], 'Saulo tem a aba');
    $r = gravacoes_req($app, $s['saulo'], 'POST', '/api/gravacoes/' . $g['gravacao']['id'] . '/confirmar');
    eq([200, 'confirmada'], [$r['status'], $r['gravacao']['estado'] ?? null]);
});

t('gravacoes http: API de turnos, clientes por papel, pedir, recusar com motivo e cancelar', function (): void {
    [$app, $n, $s, $ids, $u] = gravacoes_http();
    $n->auth->definirAbas((int) $u['ana']['id'], ['gravacoes']);
    $n->auth->definirAbas((int) $u['beto']['id'], ['gravacoes']);
    $t = gravacoes_req($app, $s['ana'], 'GET', '/api/gravacoes/turnos');
    eq(200, $t['status']);
    eq(30, count($t['turnos']), 'janela de 3 semanas');
    eq(true, $t['agenda_desatualizada']);
    eq(['BILL BORRACHA'], array_column($t['clientes'], 'nome'), 'gestor: só os dele, sem churn');
    eq('Rua das Flores, 10', $t['clientes'][0]['endereco'], 'endereço para preencher o local');
    eq(false, $t['sou_videomaker']);
    eq(true, gravacoes_req($app, $s['saulo'], 'GET', '/api/gravacoes/turnos')['sou_videomaker']);
    eq(['BILL BORRACHA', 'DB CAMARÕES'], array_column(gravacoes_req($app, $s['admin'], 'GET', '/api/gravacoes/turnos')['clientes'], 'nome'), 'admin: todos os ativos');
    eq(403, gravacoes_req($app, $s['beto'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill']))['status'], 'cliente de outro gestor');
    $r = gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill'], '2026-11-10', 'manha', ['roteiro_link' => '', 'roteiro_escritorio' => '1']));
    eq([200, 'a_fazer'], [$r['status'], $r['gravacao']['roteiro_estado'] ?? null], 'escritório faz o roteiro');
    $id = $r['gravacao']['id'];
    eq(422, gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill']))['status'], 'turno já pedido');
    eq(422, gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill'], '2026-11-11', 'tarde', ['roteiro_link' => '']))['status'], 'sem roteiro');
    $lista = gravacoes_req($app, $s['ana'], 'GET', '/api/gravacoes', ['estado' => 'aguardando', 'cliente_id' => (string) $ids['bill']]);
    eq([200, [$id]], [$lista['status'], array_column($lista['gravacoes'], 'id')]);
    eq(422, gravacoes_req($app, $s['saulo'], 'POST', '/api/gravacoes/' . $id . '/recusar')['status'], 'recusar exige motivo');
    eq('recusada', gravacoes_req($app, $s['saulo'], 'POST', '/api/gravacoes/' . $id . '/recusar', ['motivo' => 'Viagem'])['gravacao']['estado']);
    $outra = gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes', gravacoes_pedido($ids['bill'], '2026-11-12'))['gravacao']['id'];
    eq(403, gravacoes_req($app, $s['beto'], 'POST', '/api/gravacoes/' . $outra . '/cancelar', ['motivo' => 'x'])['status'], 'só quem pediu cancela');
    eq(422, gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes/' . $outra . '/cancelar')['status'], 'cancelar exige motivo');
    eq('cancelada', gravacoes_req($app, $s['ana'], 'POST', '/api/gravacoes/' . $outra . '/cancelar', ['motivo' => 'Mudou'])['gravacao']['estado']);
    eq(404, gravacoes_req($app, $s['saulo'], 'POST', '/api/gravacoes/99999/confirmar')['status']);
    eq(403, $app->handle(new Request('POST', '/api/gravacoes', [], gravacoes_pedido($ids['bill'], '2026-11-13'), [], '10.0.0.1', $s['ana']))->status, 'POST sem CSRF');
});

t('gravacoes: roteiros pendentes só de hoje em diante', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    $g = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], extra: ['roteiro_link' => null, 'roteiro_escritorio' => true]), 'rotina', $agora);
    eq([$g['id']], array_column($n->gravacoes->pendenciasEscritorio($agora)['roteiros'], 'id'));
    $depois = new DateTimeImmutable('2026-11-11 08:00', new DateTimeZone('America/Sao_Paulo'));
    eq([], $n->gravacoes->pendenciasEscritorio($depois)['roteiros']);
});

t('gravacoes: cancelar libera o cartão da Esteira', function (): void {
    [$n, , $ana, , $saulo, $ids, $agora] = gravacoes_cenario();
    $cartao = fn (): array => $n->pdo->query("SELECT coluna, proxima_data FROM esteira WHERE tipo = 'video' AND cliente_id = " . (int) $ids['bill'])->fetch();
    $a = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-10'), 'rotina', $agora);
    $b = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-12'), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $b['id'], 'confirmar', '', $agora);
    eq(['marcada', '2026-11-12'], array_values($cartao()));
    $n->gravacoes->cancelar($ana, $b['id'], 'Mudou', $agora);
    // sem outra confirmada: data some e o cartão volta para a primeira coluna
    $c = $cartao();
    eq([null, $n->esteira->colunas('video')[0]['id']], [$c['proxima_data'], $c['coluna']]);
    // com outra confirmada futura: a data passa para ela e o cartão segue marcado
    $n->gravacoes->responder($saulo, $a['id'], 'confirmar', '', $agora);
    $d = $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill'], '2026-11-13'), 'rotina', $agora);
    $n->gravacoes->responder($saulo, $d['id'], 'confirmar', '', $agora);
    $n->pdo->prepare("UPDATE esteira SET coluna = 'marcada', proxima_data = '2026-11-13' WHERE tipo = 'video' AND cliente_id = ?")->execute([$ids['bill']]);
    $n->gravacoes->cancelar($ana, $d['id'], 'Mudou', $agora);
    eq(['marcada', '2026-11-10'], array_values($cartao()));
});

t('gravacoes: cliente inativo fora da lista e do pedido', function (): void {
    [$n, , $ana, , , $ids, $agora] = gravacoes_cenario();
    ok(in_array($ids['bill'], array_column($n->gravacoes->clientesDoUsuario($ana), 'id'), true));
    $n->pdo->prepare("UPDATE clientes SET status = 'inativo' WHERE id = ?")->execute([$ids['bill']]);
    ok(!in_array($ids['bill'], array_column($n->gravacoes->clientesDoUsuario($ana), 'id'), true));
    lanca(fn () => $n->gravacoes->pedir($ana, gravacoes_pedido($ids['bill']), 'rotina', $agora), 'desligado ou inativo');
});
