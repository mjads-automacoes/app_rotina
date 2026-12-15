<?php

declare(strict_types=1);

// Perfil da Empresa no Google (15/12/2026): todo cliente com onboarding feito recebe a otimização do perfil (esteira tipo 'google').

function pg_cliente(Nucleo $n, array $gestor, string $nome, string $entregavel = 'Tráfego', string $status = 'novo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids[$entregavel]]);
}

/** Cartão do cliente, já com a proposta gravada e em "Proposta pronta". */
function pg_com_proposta(Nucleo $n, array $admin, array $gestor, string $nome): int
{
    $c = pg_cliente($n, $gestor, $nome);
    $n->onboarding->concluir($gestor, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = array_column($n->perfilGoogle->cartoes($admin), 'id', 'cliente_nome')[$nome];
    $n->perfilGoogle->proposta($id, [
        ['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Oficina mecânica em Birigui.', 'modo' => 'api'],
        ['id' => 'nome', 'titulo' => 'Nome do negócio', 'texto' => 'Manter o nome real.', 'modo' => 'manual'],
    ]);
    $n->perfilGoogle->moverEscritorio($id, 'proposta', 'proposta pronta');

    return $id;
}

t('perfil google: onboarding feito cria cartão em Na fila com prazo de 3 dias úteis e a tarefa OTIMIZAR PERFIL GOOGLE', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Oficina Sexta', 'Tráfego');
    $criadas = $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00')); // sexta
    eq(true, in_array('OTIMIZAR PERFIL GOOGLE - OFICINA SEXTA', $criadas, true), 'tarefa criada');
    $g = $n->perfilGoogle->cartoes($admin);
    eq(1, count($g));
    eq(['na_fila', '2026-12-16', 'Ana'], [$g[0]['coluna'], $g[0]['prazo'], $g[0]['gestor_nome']]);
    $t = $n->pdo->query("SELECT responsavel_id FROM tarefas WHERE titulo = 'OTIMIZAR PERFIL GOOGLE - OFICINA SEXTA'")->fetchColumn();
    eq((int) $ana['id'], (int) $t, 'tarefa do gestor do cliente');
    eq(1, count($n->perfilGoogle->cartoes($admin)), 'não duplica ao chamar adicionar de novo');
    $n->perfilGoogle->adicionar($c);
    eq(1, count($n->perfilGoogle->cartoes($admin)));
});

t('perfil google: cliente antigo não entra sozinho; por_na_esteira só para admin', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Antigo', 'Tráfego + LP', 'ativo');
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-15 10:00'));
    eq([], $n->perfilGoogle->cartoes($admin), 'sincronizar não adiciona antigos');
    lanca(fn () => $n->perfilGoogle->porNaEsteira($ana, $c, new DateTimeImmutable('2026-12-15 10:00')), 'administrador');
    eq(['Antigo'], array_column($n->perfilGoogle->foraDaEsteira($admin), 'nome'));
    eq([], $n->perfilGoogle->foraDaEsteira($ana), 'gestor não recebe a lista');
    $n->perfilGoogle->porNaEsteira($admin, $c, new DateTimeImmutable('2026-12-15 10:00'));
    eq([], $n->perfilGoogle->foraDaEsteira($admin), 'quem entrou sai da lista');
    $g = $n->perfilGoogle->cartoes($admin);
    eq(['na_fila', '2026-12-18'], [$g[0]['coluna'], $g[0]['prazo']]);
});

t('perfil google: gestor vê só os seus; desligado vai para Não fazer; otimizado não volta', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $a = pg_cliente($n, $ana, 'Da Ana');
    $b = pg_cliente($n, $beto, 'Do Beto');
    $n->onboarding->concluir($ana, $a, new DateTimeImmutable('2026-12-11 10:00'));
    $n->onboarding->concluir($beto, $b, new DateTimeImmutable('2026-12-11 10:00'));
    eq(['Da Ana'], array_column($n->perfilGoogle->cartoes($ana), 'cliente_nome'));
    eq(['Da Ana', 'Do Beto'], array_column($n->perfilGoogle->cartoes($admin), 'cliente_nome'));
    $n->clientes->atualizar($ana, $a, ['status' => 'inativo']);
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-12 10:00'));
    $g = array_column($n->perfilGoogle->cartoes($admin, true), null, 'cliente_nome');
    eq('nao_fazer', $g['Da Ana']['coluna']);
    eq(true, str_contains(end($g['Da Ana']['extra']['linha'])['texto'], 'desligado'), 'motivo na linha do tempo');
    $n->pdo->exec("UPDATE esteira SET coluna = 'otimizado' WHERE tipo = 'google' AND cliente_id = $b");
    $n->clientes->atualizar($beto, $b, ['status' => 'inativo']);
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-12 11:00'));
    eq('otimizado', array_column($n->perfilGoogle->cartoes($admin, true), 'coluna', 'cliente_nome')['Do Beto']);
    lanca(fn () => $n->perfilGoogle->acaoGestor($beto, $g['Da Ana']['id'], 'nao_fazer', 'x'), 'não encontrado');
    eq(0, count(array_filter($n->perfilGoogle->cartoes($admin), static fn (array $x): bool => $x['coluna'] === 'nao_fazer')), 'Não fazer escondido sem $todos');
});

t('perfil google: falta_acesso pausa o prazo (empurra em dias úteis)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Pausa');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    $n->perfilGoogle->moverEscritorio($id, 'falta_acesso', 'sem gerente', new DateTimeImmutable('2026-12-14 09:00'));
    eq('pausado', $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-15 09:00'))[0]['cor']);
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api']]);
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'otimizado'), 'Apliquei');
    $n->perfilGoogle->moverEscritorio($id, 'proposta', 'acesso ok', new DateTimeImmutable('2026-12-16 09:00'));
    $g = $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-16 09:00'))[0];
    eq(['2026-12-18', 'amarelo'], [$g['prazo'], $g['cor']]);
    eq('vermelho', $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-21 09:00'))[0]['cor']);
});

t('perfil google: apliquei só de proposta; conferi só de aplicando; marcar_item alterna feito', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pg_com_proposta($n, $admin, $ana, 'Oficina Proposta');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'conferi'), 'não vale');
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    $itens = array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id');
    eq([true, false], [$itens['descricao'], $itens['nome']]);
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    eq(false, array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id')['descricao'], 'desmarca');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'nao_existe'), 'Item');
    $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei');
    eq('aplicando', $n->perfilGoogle->obter($id)['coluna']);
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei'), 'não vale');
    $n->perfilGoogle->acaoGestor($ana, $id, 'conferi');
    eq('otimizado', $n->perfilGoogle->obter($id)['coluna']);
    eq(['apliquei', 'conferi'], array_column($n->perfilGoogle->respostas(), 'acao'), 'o escritório vê os botões');
});

t('perfil google: proposta valida itens (id conhecido, modo api ou manual; nome, categoria principal e endereço sempre manuais)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Valida');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'outro', 'titulo' => 'X', 'texto' => 'y', 'modo' => 'api']]), 'Item desconhecido');
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'nome', 'titulo' => 'Nome', 'texto' => 'y', 'modo' => 'api']]), 'manual');
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'D', 'texto' => '', 'modo' => 'api']]), 'vazio');
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'proposta'), 'Grave a proposta');
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api']]);
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao'), 'não vale');
    $n->perfilGoogle->moverEscritorio($id, 'proposta');
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api'], ['id' => 'horario', 'titulo' => 'Horário', 'texto' => 'Segunda: 08:00–18:00', 'modo' => 'api']]);
    $itens = array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id');
    eq([true, false], [$itens['descricao'], $itens['horario']], 'item com o mesmo texto mantém o "feito"');
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'aplicando'), 'gestor');
});

t('perfil google: pendência respondida pelo gestor vira resposta para o escritório', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Pendente');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    $p = $n->perfilGoogle->pendencias($id, [['texto' => 'Horário de funcionamento (dias e horas)', 'quem' => 'gestor']])['pendencias'][0];
    $n->perfilGoogle->acaoGestor($ana, $id, 'responder_pendencia', 'Seg a sex 8h às 18h', $p['id']);
    $r = $n->perfilGoogle->respostas();
    eq(['responder_pendencia', 'Seg a sex 8h às 18h'], [$r[0]['acao'], $r[0]['texto']]);
    $n->perfilGoogle->marcarTratado($id, $r[0]['id']);
    eq([], $n->perfilGoogle->respostas());
});

t('perfil google (MCP): o escritório lista, grava proposta e pendências, move e trata respostas; outros agentes não veem', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Via MCP');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $chamar = fn (string $ag, string $f, array $a = []): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $ag)['result'];
    $json = fn (array $r): array => json_decode($r['content'][0]['text'], true);
    $nomes = array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'escritorio')['result']['tools'], 'name');
    foreach (['listar_google', 'google_mover', 'google_proposta', 'google_pendencias', 'google_respostas', 'google_marcar_tratado'] as $f) {
        ok(in_array($f, $nomes, true), "escritório vê $f");
    }
    ok(!in_array('listar_google', array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'dev_sites')['result']['tools'], 'name'), true), 'dev_sites não vê');
    ok($chamar('social_media', 'listar_google')['isError'] ?? false, 'social_media não usa');
    $l = $json($chamar('escritorio', 'listar_google'))['perfis'];
    eq(['Via MCP', 'na_fila'], [$l[0]['cliente_nome'], $l[0]['coluna']]);
    $id = $l[0]['id'];
    ok($chamar('escritorio', 'google_mover', ['id' => $id, 'coluna' => 'aplicando'])['isError'] ?? false, 'coluna do gestor recusada');
    ok($chamar('escritorio', 'google_proposta', ['id' => $id, 'itens' => [['id' => 'nome', 'titulo' => 'Nome', 'texto' => 'x', 'modo' => 'api']]])['isError'] ?? false, 'nome pela API recusado');
    eq(2, $json($chamar('escritorio', 'google_proposta', ['id' => $id, 'itens' => [
        ['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Oficina em Birigui.', 'modo' => 'api'],
        ['id' => 'fotos', 'titulo' => 'Fotos para subir', 'texto' => 'Fachada (Drive/fachada.jpg)', 'modo' => 'manual'],
    ]]))['itens']);
    $chamar('escritorio', 'google_pendencias', ['id' => $id, 'pendencias' => [['texto' => 'Horário de funcionamento (dias e horas)', 'quem' => 'gestor']]]);
    eq('proposta', $json($chamar('escritorio', 'google_mover', ['id' => $id, 'coluna' => 'proposta', 'nota' => 'proposta pronta']))['coluna']);
    $card = $json($chamar('escritorio', 'listar_google', ['coluna' => 'proposta']))['perfis'][0];
    eq([2, 1], [count($card['extra']['proposta']), count($card['extra']['pendencias'])]);
    $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei');
    $r = $json($chamar('escritorio', 'google_respostas'))['respostas'];
    eq('apliquei', $r[0]['acao']);
    $chamar('escritorio', 'google_marcar_tratado', ['id' => $id, 'item' => $r[0]['id']]);
    eq([], $json($chamar('escritorio', 'google_respostas'))['respostas']);
});

t('perfil google (aba): v46 libera a aba Google para quem já tem a Rotina; API do gestor só nos clientes dele', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $n->auth->definirAbas((int) $beto['id'], ['rotina', 'sites']);
    $n->pdo->exec('PRAGMA user_version = 45');
    Db::migrate($n->pdo);
    eq(true, in_array('google', Auth::abasDe($n->auth->buscar((int) $beto['id'])), true), 'quem tinha a Rotina ganha a aba');
    eq(true, in_array('google', Auth::abasDe($ana), true), 'padrão do gestor inclui a aba');
});

t('perfil google http: gestor com a aba Google usa os botões; a aba Gravações não abre o Google', function (): void {
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-14 10:00', new DateTimeZone('America/Sao_Paulo')));
    $n = Nucleo::montar($pdo);
    $admin = $n->auth->buscar($n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $beto = $n->auth->buscar($n->auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $ana['id'], ['rotina', 'google']);
    $n->auth->definirAbas((int) $beto['id'], ['rotina', 'gravacoes']);
    $id = pg_com_proposta($n, $admin, $ana, 'Oficina Http');
    $s = [];
    foreach (['ana' => 'ana@exemplo.com', 'beto' => 'beto@exemplo.com'] as $quem => $email) {
        $x = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $x));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $x->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $x));
        $s[$quem] = $x;
    }
    $req = static function (Sessao $x, string $metodo, string $caminho, array $dados = []) use ($app): int {
        return $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $x->d['csrf']], '10.0.0.1', $x))->status;
    };
    eq(200, $req($s['ana'], 'GET', '/api/google'), 'Ana lê o quadro');
    eq(200, $req($s['ana'], 'POST', '/api/google/' . $id . '/marcar_item', ['alvo' => 'descricao']), 'Ana marca item');
    eq(200, $req($s['ana'], 'POST', '/api/google/' . $id . '/apliquei'), 'Ana aplica');
    eq(403, $req($s['beto'], 'POST', '/api/google/' . $id . '/conferi'), 'Gravações não dá acesso ao Google');
    eq(403, $req($s['ana'], 'POST', '/api/google/desconectar'), 'desconectar Google Agenda continua da aba Gravações');
});

t('perfil google: pausa de sexta a segunda conta 1 dia útil; dias restantes em dias úteis', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Fim de semana');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00')); // sexta, prazo qua 16/12
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    $g = $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-11 10:00'))[0];
    eq([3, 'verde'], [$g['dias_restantes'], $g['cor']], 'sexta -> quarta = 3 dias úteis');
    $n->perfilGoogle->moverEscritorio($id, 'falta_acesso', 'sem gerente', new DateTimeImmutable('2026-12-11 15:00'));
    eq('2026-12-17', $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-14 09:00'))[0]['prazo_atual'], 'pausado de sexta a segunda: +1 dia útil');
    $n->perfilGoogle->moverEscritorio($id, 'na_fila', 'acesso ok', new DateTimeImmutable('2026-12-14 09:00'));
    $g = $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-14 09:00'))[0];
    eq(['2026-12-17', 3], [$g['prazo'], $g['dias_restantes']]);
});
