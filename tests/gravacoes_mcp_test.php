<?php

declare(strict_types=1);

// Gravações com o videomaker (09/12/2026): ferramentas MCP da chave geral (Diretor).

const GRAVACOES_FERRAMENTAS = ['turnos_livres_video', 'pedir_gravacao', 'listar_gravacoes', 'responder_gravacao', 'cancelar_gravacao',
    'publicar_agenda_video', 'pendencias_gravacao', 'marcar_evento_gravacao', 'anexar_roteiro_gravacao', 'buscar_cliente'];

function gmcp_cenario(): array
{
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $saulo = $n->auth->buscar($n->auth->criar('Saulo', 'saulo@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $saulo['id'], ['video_maker']);

    return [$n, $admin, $ana, $beto, $n->auth->buscar((int) $saulo['id']), $ids];
}

/** Dia útil futuro dentro da janela (hoje + 7 dias, pulando fim de semana), + $mais dias úteis. */
function gmcp_dia(int $mais = 0): string
{
    $d = new DateTimeImmutable('+7 days', new DateTimeZone('America/Sao_Paulo'));

    for ($i = 0; $i <= $mais || (int) $d->format('N') > 5; $d = $d->modify('+1 day')) {
        if ((int) $d->format('N') <= 5) {
            $i++;
        }
    }

    return $d->format('Y-m-d');
}

function gmcp_chamar(Nucleo $n, string $agente, string $ferramenta, array $args = []): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

function gravacoes_mcp_nomes(Nucleo $n, string $agente): array
{
    return array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $agente)['result']['tools'], 'name');
}

t('gravacoes mcp: so a chave geral lista e chama as 10 ferramentas', function (): void {
    [$n, , , , , $ids] = gmcp_cenario();
    $geral = gravacoes_mcp_nomes($n, Mcp::ESCRITORIO);

    foreach (GRAVACOES_FERRAMENTAS as $f) {
        ok(in_array($f, $geral, true), "geral lista $f");
        ok(!in_array($f, gravacoes_mcp_nomes($n, 'criativos'), true), "criativos nao lista $f");
    }

    ok(gmcp_chamar($n, 'criativos', 'turnos_livres_video')['isError'] ?? false, 'criativos nao chama');
    ok(gmcp_chamar($n, 'criativos', 'buscar_cliente', ['nome' => 'bill'])['isError'] ?? false, 'criativos nao busca cliente');
});

t('gravacoes mcp: pedir_gravacao por nome, origem whatsapp, nome errado e erro', function (): void {
    [$n, , $ana, , , $ids] = gmcp_cenario();
    $r = gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(), 'turno' => 'manha', 'roteiro_link' => 'https://docs.google.com/r', 'pedido_por_nome' => ' ANA ']);
    ok(!($r['isError'] ?? false), 'pediu: ' . json_encode($r));
    $g = $n->gravacoes->obter((int) $r['structuredContent']['id']);
    eq('whatsapp', $g['origem']);
    eq('aguardando', $g['estado']);
    eq((int) $ana['id'], (int) $g['pedido_por']['id']);
    $e = gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(1), 'turno' => 'manha', 'pedido_por_nome' => 'Zé']);
    ok($e['isError'] ?? false, 'nome inexistente');
    ok(str_contains($e['content'][0]['text'], 'pessoa não encontrada na Rotina: Zé'), $e['content'][0]['text']);
});

t('gravacoes mcp: responder so o videomaker; listar ve tudo; cancelar', function (): void {
    [$n, , $ana, , $saulo, $ids] = gmcp_cenario();
    $r = gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(), 'turno' => 'tarde', 'roteiro_link' => 'https://docs.google.com/r', 'pedido_por_nome' => 'Ana']);
    $id = (int) $r['structuredContent']['id'];
    ok(gmcp_chamar($n, Mcp::ESCRITORIO, 'responder_gravacao', ['id' => $id, 'acao' => 'confirmar', 'quem_nome' => 'Ana'])['isError'] ?? false, 'Ana nao e videomaker');
    $l = gmcp_chamar($n, Mcp::ESCRITORIO, 'listar_gravacoes', ['estado' => 'aguardando'])['structuredContent'];
    eq([$id], array_column($l['gravacoes'], 'id'));
    eq('https://docs.google.com/r', $l['gravacoes'][0]['roteiro_link'], 'admin virtual ve tudo');
    $c = gmcp_chamar($n, Mcp::ESCRITORIO, 'cancelar_gravacao', ['id' => $id, 'motivo' => 'cliente desistiu', 'quem_nome' => 'Ana']);
    ok(!($c['isError'] ?? false), json_encode($c));
    eq('cancelada', $n->gravacoes->obter($id)['estado']);
});

t('gravacoes mcp: buscar_cliente sem acento e sem caixa', function (): void {
    [$n] = gmcp_cenario();
    $r = gmcp_chamar($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => 'camaro'])['structuredContent'];
    eq(['DB CAMARÕES'], array_column($r['clientes'], 'nome'));
    ok(array_key_exists('gestor_nome', $r['clientes'][0]), 'gestor_nome');
    ok(gmcp_chamar($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => '  '])['isError'] ?? false, 'nome vazio');
    foreach (['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7'] as $x) {
        $n->clientes->criar($n->auth->buscar(2), ['nome' => 'LIMITE ' . $x]);
    }
    eq(5, count(gmcp_chamar($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => 'limite'])['structuredContent']['clientes']), 'limite 5');
    eq(['DB CAMARÕES'], array_column(gmcp_chamar($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => "camaro\u{0301}"])['structuredContent']['clientes'], 'nome'), 'acento decomposto');
});

t('gravacoes mcp: publicar_agenda_video valida e nao muda a agenda em erro', function (): void {
    [$n] = gmcp_cenario();
    $ok = gmcp_chamar($n, Mcp::ESCRITORIO, 'publicar_agenda_video', ['ocupados' => [['inicio' => gmcp_dia() . 'T08:00:00-03:00', 'fim' => gmcp_dia() . 'T09:00:00-03:00']], 'lido_em' => '2099-01-01T10:00:00-03:00']);
    ok(!($ok['isError'] ?? false), json_encode($ok));
    $antes = (string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'agenda_video_ocupado'")->fetchColumn();
    $e = gmcp_chamar($n, Mcp::ESCRITORIO, 'publicar_agenda_video', ['ocupados' => [['inicio' => gmcp_dia() . 'T10:00:00-03:00', 'fim' => gmcp_dia() . 'T09:00:00-03:00']], 'lido_em' => '2099-01-01T10:00:00-03:00']);
    ok($e['isError'] ?? false, 'fim < inicio');
    eq($antes, (string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'agenda_video_ocupado'")->fetchColumn(), 'agenda intacta');
    ok(gmcp_chamar($n, Mcp::ESCRITORIO, 'publicar_agenda_video', ['ocupados' => [], 'lido_em' => 'lixo'])['isError'] ?? false, 'lido_em invalido');
    $depois = (string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'agenda_video_ocupado'")->fetchColumn();

    foreach (['tomorrow', 'now'] as $rel) {
        ok(gmcp_chamar($n, Mcp::ESCRITORIO, 'publicar_agenda_video', ['ocupados' => [], 'lido_em' => $rel])['isError'] ?? false, "lido_em $rel");
    }

    eq($depois, (string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'agenda_video_ocupado'")->fetchColumn(), 'agenda intacta');
});

t('gravacoes mcp: pendencias, marcar evento e anexar roteiro', function (): void {
    [$n, , , , , $ids] = gmcp_cenario();
    $id = (int) gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(), 'turno' => 'manha', 'roteiro_escritorio' => true, 'pedido_por_nome' => 'Ana'])['structuredContent']['id'];
    $p = gmcp_chamar($n, Mcp::ESCRITORIO, 'pendencias_gravacao');
    ok(!($p['isError'] ?? false), json_encode($p));
    $a = gmcp_chamar($n, Mcp::ESCRITORIO, 'anexar_roteiro_gravacao', ['id' => $id, 'link' => 'https://docs.google.com/novo']);
    ok(!($a['isError'] ?? false), json_encode($a));
    $m = gmcp_chamar($n, Mcp::ESCRITORIO, 'marcar_evento_gravacao', ['id' => $id, 'estado' => 'criado', 'evento_id' => 'ev1']);
    ok(!($m['isError'] ?? false), json_encode($m));
    eq('criado', $n->gravacoes->obter($id)['evento_estado'] ?? null);
});

t('gravacoes mcp: nomes ambiguos, inteiro vence, acento decomposto', function (): void {
    [$n, , , , , $ids] = gmcp_cenario();
    $n->auth->criar('Ana Paula', 'anap@exemplo.com', 'senhaforte1', 'gestor');
    $n->auth->criar('Vitória', 'vit@exemplo.com', 'senhaforte1', 'gestor');
    $pedido = fn (string $quem): array => gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(), 'turno' => 'tarde', 'roteiro_link' => 'https://docs.google.com/r', 'pedido_por_nome' => $quem]);
    $r = $pedido('Ana');
    ok(!($r['isError'] ?? false), json_encode($r));
    eq('Ana', $n->gravacoes->obter((int) $r['structuredContent']['id'])['pedido_por']['nome']);
    $e = $pedido('ana paula');
    ok(!str_contains($e['content'][0]['text'] ?? '', 'não encontrada') && !str_contains($e['content'][0]['text'] ?? '', 'ambíguo'), 'ana paula resolve: ' . ($e['content'][0]['text'] ?? ''));
    $e = $pedido("Vito\u{0301}ria");
    ok(!str_contains($e['content'][0]['text'] ?? '', 'pessoa não encontrada'), 'vitória decomposta achou');
    $n->pdo->exec("UPDATE usuarios SET nome = 'Ana Clara' WHERE nome = 'Ana'");
    $e = $pedido('Ana');
    ok($e['isError'] ?? false, 'ambiguo');
    ok(str_contains($e['content'][0]['text'], 'nome ambíguo na Rotina: Ana (') && str_contains($e['content'][0]['text'], 'Ana Paula') && str_contains($e['content'][0]['text'], 'Ana Clara'), $e['content'][0]['text']);
});

t('gravacoes mcp: Saulo confirma e a pendencia de evento aparece', function (): void {
    [$n, , , , , $ids] = gmcp_cenario();
    $id = (int) gmcp_chamar($n, Mcp::ESCRITORIO, 'pedir_gravacao', ['cliente_id' => $ids['bill'], 'data' => gmcp_dia(), 'turno' => 'manha', 'roteiro_link' => 'https://docs.google.com/r', 'pedido_por_nome' => 'Ana'])['structuredContent']['id'];
    $r = gmcp_chamar($n, Mcp::ESCRITORIO, 'responder_gravacao', ['id' => $id, 'acao' => 'confirmar', 'quem_nome' => 'Saulo']);
    ok(!($r['isError'] ?? false), json_encode($r));
    eq('confirmada', $n->gravacoes->obter($id)['estado']);
    eq([$id], array_column(gmcp_chamar($n, Mcp::ESCRITORIO, 'pendencias_gravacao')['structuredContent']['eventos'], 'id'));
});
