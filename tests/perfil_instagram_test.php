<?php

declare(strict_types=1);

// Perfil do Instagram (21/12/2026): todo cliente com onboarding feito recebe a bio, o nome e os links prontos (esteira tipo 'instagram').

function pi_cliente(Nucleo $n, array $gestor, string $nome, string $status = 'novo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids['Tráfego']]);
}

/** Cartão do cliente com a proposta (antes, bio, links) em "Proposta pronta". */
function pi_com_proposta(Nucleo $n, array $admin, array $gestor, string $nome): int
{
    $c = pi_cliente($n, $gestor, $nome);
    $n->onboarding->concluir($gestor, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = array_column($n->perfilInstagram->cartoes($admin), 'id', 'cliente_nome')[$nome];
    $n->perfilInstagram->proposta($id, [
        ['id' => 'antes', 'titulo' => 'Como está hoje', 'texto' => 'Bio: Oficina', 'modo' => 'manual'],
        ['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'Oficina mecânica em Birigui.', 'modo' => 'manual'],
        ['id' => 'links', 'titulo' => 'Links', 'texto' => 'WhatsApp: https://wa.me/5518999990000', 'modo' => 'manual'],
    ]);
    $n->perfilInstagram->moverEscritorio($id, 'proposta', 'proposta pronta');

    return $id;
}

t('perfil instagram: onboarding feito cria cartão em Na fila com prazo de 3 dias úteis e a tarefa OTIMIZAR PERFIL INSTAGRAM', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Oficina Sexta');
    $criadas = $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00')); // sexta
    eq(true, in_array('OTIMIZAR PERFIL INSTAGRAM - OFICINA SEXTA', $criadas, true), 'tarefa criada');
    $g = $n->perfilInstagram->cartoes($admin);
    eq(1, count($g));
    eq(['na_fila', '2026-12-16', 'Ana'], [$g[0]['coluna'], $g[0]['prazo'], $g[0]['gestor_nome']]);
    $t = $n->pdo->query("SELECT responsavel_id FROM tarefas WHERE titulo = 'OTIMIZAR PERFIL INSTAGRAM - OFICINA SEXTA'")->fetchColumn();
    eq((int) $ana['id'], (int) $t, 'tarefa do gestor do cliente');
    eq(1, count($n->perfilGoogle->cartoes($admin)), 'o cartão do Google continua nascendo');
    $n->perfilInstagram->adicionar($c);
    eq(1, count($n->perfilInstagram->cartoes($admin)), 'não duplica');
});

t('perfil instagram: lembrete não segura o cliente como Novo', function (): void {
    [$n, , $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Lembrete');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $meta = json_decode((string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'onboarding:$c'")->fetchColumn(), true);
    eq(false, in_array('instagram', $meta['tarefas'], true));
    eq(false, in_array('google', $meta['tarefas'], true));
});

t('perfil instagram: proposta aceita só os ids fixos e só modo manual', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Valida');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilInstagram->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilInstagram->proposta($id, [['id' => 'descricao', 'titulo' => 'D', 'texto' => 'x', 'modo' => 'manual']]), 'Item desconhecido');
    lanca(fn () => $n->perfilInstagram->proposta($id, [['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'x', 'modo' => 'api']]), 'manual');
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'proposta'), 'instagram_proposta');
    eq(['antes', 'nome_perfil', 'bio', 'links', 'categoria', 'botoes_contato', 'destaques', 'foto_perfil'], PerfilInstagram::ITENS);
});

t('perfil instagram: escritório não põe em Otimizado com item sem marcar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Oficina Marca');
    $n->perfilInstagram->acaoGestor($ana, $id, 'apliquei');
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'otimizado'), 'Faltam itens marcados: Bio, Links.');
    eq('aplicando', $n->perfilInstagram->obter($id)['coluna']);
    $c = $n->perfilInstagram->paraEscritorio('aplicando')[0];
    eq([[], ['bio', 'links']], [$c['itens_feitos'], $c['itens_faltando']]);
    $n->perfilInstagram->acaoGestor($ana, $id, 'marcar_item', '', 'bio');
    $n->perfilInstagram->acaoGestor($ana, $id, 'marcar_item', '', 'links');
    $n->perfilInstagram->moverEscritorio($id, 'otimizado', 'conferido pela API');
    eq('otimizado', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: Conferi do gestor leva para Otimizado mesmo com item sem marcar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Oficina Conferi');
    $n->perfilInstagram->acaoGestor($ana, $id, 'apliquei');
    eq(true, str_contains(end($n->perfilInstagram->obter($id)['extra']['linha'])['texto'], 'Apliquei no Instagram'), 'rótulo do botão');
    $n->perfilInstagram->acaoGestor($ana, $id, 'conferi');
    eq('otimizado', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: escritório não move para Não fazer', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Sem Insta');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilInstagram->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'nao_fazer'), 'gestor');
    $n->perfilInstagram->moverEscritorio($id, 'falta_acesso', 'cliente sem Instagram');
    $n->perfilInstagram->acaoGestor($ana, $id, 'nao_fazer', 'Cliente não tem Instagram');
    eq('nao_fazer', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: gestor só vê os próprios', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Da Ana');
    eq([], $n->perfilInstagram->cartoes($beto));
    eq(['Da Ana'], array_column($n->perfilInstagram->cartoes($ana), 'cliente_nome'));
    lanca(fn () => $n->perfilInstagram->acaoGestor($beto, $id, 'apliquei'), 'Perfil não encontrado.');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei'), 'Perfil não encontrado.');
});

t('perfil instagram: cliente desligado vai para Não fazer no sincronizar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Desliga');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $n->clientes->atualizar($ana, $c, ['status' => 'inativo']);
    $n->perfilInstagram->sincronizar(new DateTimeImmutable('2026-12-12 10:00'));
    eq('nao_fazer', $n->perfilInstagram->cartoes($admin, true)[0]['coluna']);
    eq('na_fila', $n->perfilGoogle->cartoes($admin, true)[0]['coluna'], 'cada esteira sincroniza a sua');
});

t('perfil instagram: v48 dá a aba instagram a quem tem rotina', function (): void {
    [$n, , $ana, $beto] = nucleo_teste();
    $n->auth->definirAbas((int) $beto['id'], ['rotina', 'sites']);
    $n->pdo->exec('PRAGMA user_version = 47');
    Db::migrate($n->pdo);
    eq(true, in_array('instagram', Auth::abasDe($n->auth->buscar((int) $beto['id'])), true), 'quem tinha a Rotina ganha a aba');
    eq(true, in_array('instagram', Auth::abasDe($ana), true), 'padrão do gestor inclui a aba');
});

t('perfil instagram http: gestor com a aba Instagram usa os botões; sem a aba recebe 403; a tela abre', function (): void {
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-14 10:00', new DateTimeZone('America/Sao_Paulo')));
    $n = Nucleo::montar($pdo);
    $admin = $n->auth->buscar($n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $beto = $n->auth->buscar($n->auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $ana['id'], ['rotina', 'instagram']);
    $n->auth->definirAbas((int) $beto['id'], ['rotina', 'google']);
    $id = pi_com_proposta($n, $admin, $ana, 'Oficina Http');
    $s = [];
    foreach (['ana' => 'ana@exemplo.com', 'beto' => 'beto@exemplo.com'] as $quem => $email) {
        $x = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $x));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $x->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $x));
        $s[$quem] = $x;
    }
    $req = static function (Sessao $x, string $metodo, string $caminho, array $dados = []) use ($app): Response {
        return $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $x->d['csrf']], '10.0.0.1', $x));
    };
    $tela = $req($s['ana'], 'GET', '/instagram');
    eq(200, $tela->status, 'a tela abre');
    ok(str_contains($tela->body, 'data-perfil-api="/api/instagram"'), 'a tela usa a API do Instagram');
    $r = $req($s['ana'], 'GET', '/api/instagram');
    eq(200, $r->status, 'Ana lê o quadro');
    eq(6, count(json_decode($r->body, true)['colunas']));
    eq(200, $req($s['ana'], 'POST', '/api/instagram/' . $id . '/marcar_item', ['alvo' => 'bio'])->status, 'Ana marca item');
    eq(200, $req($s['ana'], 'POST', '/api/instagram/' . $id . '/apliquei')->status, 'Ana aplica');
    eq(403, $req($s['beto'], 'GET', '/api/instagram')->status, 'a aba Google não dá acesso ao Instagram');
    eq(403, $req($s['ana'], 'GET', '/api/google')->status, 'a aba Instagram não dá acesso ao Google');
});

t('perfil instagram (MCP): escritório lista e grava proposta do instagram; Otimizado com item sem marcar devolve o erro; outros agentes não veem', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Via MCP');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $chamar = fn (string $ag, string $f, array $a = []): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $ag)['result'];
    $json = fn (array $r): array => json_decode($r['content'][0]['text'], true);
    $nomes = array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'escritorio')['result']['tools'], 'name');
    foreach (['listar_instagram', 'instagram_mover', 'instagram_proposta', 'instagram_pendencias', 'instagram_respostas', 'instagram_marcar_tratado'] as $f) {
        ok(in_array($f, $nomes, true), "escritório vê $f");
    }
    ok(!in_array('listar_instagram', array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'dev_sites')['result']['tools'], 'name'), true), 'dev_sites não vê');
    ok($chamar('social_media', 'listar_instagram')['isError'] ?? false, 'social_media não usa');
    $l = $json($chamar('escritorio', 'listar_instagram'))['perfis'];
    eq(['Via MCP', 'na_fila'], [$l[0]['cliente_nome'], $l[0]['coluna']]);
    $id = $l[0]['id'];
    ok($chamar('escritorio', 'instagram_mover', ['id' => $id, 'coluna' => 'nao_fazer'])['isError'] ?? false, 'Não fazer é do gestor');
    ok($chamar('escritorio', 'instagram_proposta', ['id' => $id, 'itens' => [['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'x', 'modo' => 'api']]])['isError'] ?? false, 'modo api recusado');
    eq(2, $json($chamar('escritorio', 'instagram_proposta', ['id' => $id, 'itens' => [
        ['id' => 'antes', 'titulo' => 'Como está hoje', 'texto' => 'Bio: Oficina', 'modo' => 'manual'],
        ['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'Oficina em Birigui.', 'modo' => 'manual'],
    ]]))['itens']);
    $chamar('escritorio', 'instagram_pendencias', ['id' => $id, 'pendencias' => [['texto' => 'WhatsApp comercial do cliente', 'quem' => 'gestor']]]);
    eq('proposta', $json($chamar('escritorio', 'instagram_mover', ['id' => $id, 'coluna' => 'proposta', 'nota' => 'proposta pronta']))['coluna']);
    $n->perfilInstagram->acaoGestor($ana, $id, 'apliquei');
    $r = $chamar('escritorio', 'instagram_mover', ['id' => $id, 'coluna' => 'otimizado', 'nota' => 'conferido pela API']);
    ok($r['isError'] ?? false, 'Otimizado com item sem marcar recusado');
    ok(str_contains($r['content'][0]['text'], 'Faltam itens marcados: Bio.'), 'diz o que falta');
    eq(['bio'], $json($chamar('escritorio', 'listar_instagram', ['coluna' => 'aplicando']))['perfis'][0]['itens_faltando']);
    $resp = $json($chamar('escritorio', 'instagram_respostas'))['respostas'];
    eq('apliquei', $resp[0]['acao']);
    $chamar('escritorio', 'instagram_marcar_tratado', ['id' => $id, 'item' => $resp[0]['id']]);
    eq([], $json($chamar('escritorio', 'instagram_respostas'))['respostas']);
    eq([], $json($chamar('escritorio', 'google_respostas'))['respostas'], 'as respostas do Google ficam separadas');
});
