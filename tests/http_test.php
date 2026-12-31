<?php

declare(strict_types=1);

// Camada web, sem servidor: App::handle(Request) -> Response. Login, CSRF, permissoes, API (tarefas, rotina, automacoes) e escape de HTML.

/** Relogio do app nos testes: 2026-11-09 (segunda) 06:30. */
function novo_app(): array
{
    $pdo = banco_teste();

    return [new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-09 06:30:00')), $pdo, new Sessao()];
}

function req(App $app, Sessao $s, string $metodo, string $caminho, array $post = [], array $query = [], array $headers = [], string $ip = '10.0.0.1'): Response
{
    return $app->handle(new Request($metodo, $caminho, $query, $post, $headers, $ip, $s));
}

/** GET numa pagina so para a sessao ganhar o token CSRF; devolve o token. */
function token(App $app, Sessao $s): string
{
    req($app, $s, 'GET', '/login');

    return (string) $s->d['csrf'];
}

function configurar_admin(App $app, Sessao $s, string $email = 'admin@exemplo.com'): void
{
    $t = token($app, $s);
    $r = req($app, $s, 'POST', '/setup', ['csrf' => $t, 'nome' => 'Admin', 'email' => $email, 'senha' => 'senhaforte1']);
    eq(302, $r->status, 'setup redireciona');
}

function logar(App $app, Sessao $s, string $email, string $senha = 'senhaforte1'): Response
{
    return req($app, $s, 'POST', '/login', ['csrf' => token($app, $s), 'email' => $email, 'senha' => $senha]);
}

/** POST da API (JSON) ja com o cabecalho CSRF da sessao. */
function api(App $app, Sessao $s, string $caminho, array $dados = []): array
{
    $r = req($app, $s, 'POST', $caminho, $dados, [], ['X-CSRF-Token' => (string) $s->d['csrf']]);

    return ['status' => $r->status] + (json_decode($r->body, true) ?: []);
}

function apiget(App $app, Sessao $s, string $caminho, array $query = []): array
{
    $r = req($app, $s, 'GET', $caminho, [], $query);

    return ['status' => $r->status] + (json_decode($r->body, true) ?: []);
}

t('sem usuarios, qualquer pagina manda para o setup; depois do setup ele fecha', function (): void {
    [$app, , $s] = novo_app();
    $r = req($app, $s, 'GET', '/');
    eq(302, $r->status);
    eq('/setup', $r->headers['Location']);
    eq(200, req($app, $s, 'GET', '/setup')->status);
    configurar_admin($app, $s);
    $outra = new Sessao();
    eq('/login', req($app, $outra, 'GET', '/setup')->headers['Location'], 'setup fecha depois do primeiro usuario');
    eq(403, req($app, $outra, 'POST', '/setup', ['csrf' => token($app, $outra), 'nome' => 'Hacker', 'email' => 'h@exemplo.com', 'senha' => 'senhaforte1'])->status, 'POST no setup fechado e recusado');
});

t('o setup cria o admin ja logado e renova o id da sessao', function (): void {
    [$app, , $s] = novo_app();
    configurar_admin($app, $s);
    eq(200, req($app, $s, 'GET', '/')->status, 'entra direto na rotina');
    ok($s->renovacoes >= 1, 'o id da sessao foi renovado ao logar');
});

t('login: errado volta com erro, certo entra e sair encerra', function (): void {
    [$app, , $adm] = novo_app();
    configurar_admin($app, $adm);
    $s = new Sessao();
    $r = logar($app, $s, 'admin@exemplo.com', 'errada1234');
    eq(200, $r->status);
    ok(str_contains($r->body, 'Login ou senha incorretos'), 'mensagem generica');
    eq(302, req($app, $s, 'GET', '/')->status, 'continua fora');
    eq('/', logar($app, $s, 'admin@exemplo.com')->headers['Location']);
    eq(200, req($app, $s, 'GET', '/')->status);
    eq('/login', req($app, $s, 'POST', '/logout', ['csrf' => (string) $s->d['csrf']])->headers['Location']);
    eq(302, req($app, $s, 'GET', '/')->status, 'saiu');
});

t('POST sem token CSRF e recusado em formularios e na API', function (): void {
    [$app, , $s] = novo_app();
    configurar_admin($app, $s);
    eq(403, req($app, $s, 'POST', '/clientes', ['nome' => 'X'])->status);
    eq(403, req($app, $s, 'POST', '/api/tarefas', ['titulo' => 'X'])->status);
    eq(403, req($app, $s, 'POST', '/logout')->status);
    $ruim = new Sessao();
    token($app, $ruim);
    eq(403, req($app, $ruim, 'POST', '/login', ['csrf' => 'adivinhado', 'email' => 'a@b.co', 'senha' => 'x'])->status);
});

t('a API exige login e responde JSON', function (): void {
    [$app, , $s] = novo_app();
    configurar_admin($app, new Sessao());
    $r = req($app, $s, 'GET', '/api/tarefas');
    eq(401, $r->status);
    eq('application/json; charset=utf-8', $r->headers['Content-Type']);
});

function cenario_http(): array
{
    [$app, $pdo, $admin] = novo_app();
    configurar_admin($app, $admin);
    $auth = new Auth($pdo);
    $auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor');
    $auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor');
    $ana = new Sessao();
    $beto = new Sessao();
    logar($app, $ana, 'ana@exemplo.com');
    logar($app, $beto, 'beto@exemplo.com');

    return [$app, $pdo, $admin, $ana, $beto];
}

t('todas as paginas abrem para o admin logado', function (): void {
    [$app, , $admin] = cenario_http();

    foreach (['/', '/clientes', '/automacoes', '/agentes', '/agentes/novo', '/integracoes', '/equipe', '/conta'] as $p) {
        $r = req($app, $admin, 'GET', $p);
        eq(200, $r->status, $p . ' => ' . $r->status);
        ok(str_contains($r->body, 'data-theme-toggle'), $p . ' tem o botao de tema');
    }
});

t('clientes: cria pela tela com a ficha completa, lista so os meus e escapa HTML', function (): void {
    [$app, $pdo, , $ana, $beto] = cenario_http();
    $csrf = (string) $ana->d['csrf'];
    $r = req($app, $ana, 'POST', '/clientes', ['csrf' => $csrf, 'nome' => 'Loja <script>alert(1)</script>', 'contato_nome' => 'Loja LTDA', 'dias_enviado' => '1', 'dias' => ['segunda'], 'plataformas_enviado' => '1', 'plataformas' => ['google'], 'turno' => 'manha']);
    eq(302, $r->status, $r->body);
    req($app, $beto, 'POST', '/clientes', ['csrf' => (string) $beto->d['csrf'], 'nome' => 'Cliente do Beto']);
    $pag = req($app, $ana, 'GET', '/clientes')->body;
    ok(str_contains($pag, 'Loja &lt;script&gt;alert(1)&lt;/script&gt;'), 'nome escapado');
    ok(!str_contains($pag, '<script>alert(1)'), 'sem script injetado');
    ok(!str_contains($pag, 'Cliente do Beto'), 'nao ve cliente de outro gestor');
    $id = (int) $pdo->query("SELECT id FROM clientes WHERE nome LIKE 'Loja%'")->fetchColumn();
    $ficha = req($app, $ana, 'GET', "/clientes/{$id}");
    eq(200, $ficha->status);
    ok(str_contains($ficha->body, 'Loja LTDA'));
    eq(404, req($app, $beto, 'GET', "/clientes/{$id}")->status, 'ficha de outro gestor');
});

t('clientes: erro de validacao volta com a mensagem uma unica vez e nao cria', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    $r = req($app, $ana, 'POST', '/clientes', ['csrf' => (string) $ana->d['csrf'], 'nome' => '']);
    eq(302, $r->status);
    ok(str_contains(req($app, $ana, 'GET', '/clientes')->body, 'Informe o nome do cliente'));
    ok(!str_contains(req($app, $ana, 'GET', '/clientes')->body, 'Informe o nome do cliente'), 'some no proximo carregamento');
    eq(0, (int) $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn());
});

t('clientes: editar, anotar e excluir so os proprios', function (): void {
    [$app, $pdo, , $ana, $beto] = cenario_http();
    req($app, $beto, 'POST', '/clientes', ['csrf' => (string) $beto->d['csrf'], 'nome' => 'Do Beto']);
    $id = (int) $pdo->query('SELECT id FROM clientes')->fetchColumn();
    eq(404, req($app, $ana, 'POST', "/clientes/{$id}", ['csrf' => (string) $ana->d['csrf'], 'nome' => 'Invadido'])->status);
    eq(404, req($app, $ana, 'POST', "/clientes/{$id}/notas", ['csrf' => (string) $ana->d['csrf'], 'texto' => 'x'])->status);
    eq(404, req($app, $ana, 'POST', "/clientes/{$id}/excluir", ['csrf' => (string) $ana->d['csrf']])->status);
    eq('Do Beto', $pdo->query('SELECT nome FROM clientes')->fetchColumn(), 'nada mudou');
    eq(302, req($app, $beto, 'POST', "/clientes/{$id}", ['csrf' => (string) $beto->d['csrf'], 'nome' => 'Renomeado', 'turno' => 'tarde'])->status);
    eq('Renomeado', $pdo->query('SELECT nome FROM clientes')->fetchColumn());
    req($app, $beto, 'POST', "/clientes/{$id}/notas", ['csrf' => (string) $beto->d['csrf'], 'texto' => 'Reunião na sexta']);
    ok(str_contains(req($app, $beto, 'GET', "/clientes/{$id}")->body, 'Reunião na sexta'));
    eq(302, req($app, $beto, 'POST', "/clientes/{$id}/excluir", ['csrf' => (string) $beto->d['csrf']])->status);
    eq(0, (int) $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn());
});

t('API de tarefas: meta, criar, listar, abrir, editar, mover, checklist, comentar e excluir', function (): void {
    [$app, , , $ana] = cenario_http();
    $meta = apiget($app, $ana, '/api/meta');
    eq(200, $meta['status']);
    eq(['Rotina diária', 'Geral'], array_column($meta['listas'], 'nome'));
    $c = api($app, $ana, '/api/tarefas', ['titulo' => 'Revisar campanha', 'lista_id' => 2, 'prioridade' => 2, 'prazo' => '2026-11-12', 'etiquetas' => ['meta ads']]);
    eq(200, $c['status'], json_encode($c));
    $id = $c['id'];
    $lista = apiget($app, $ana, '/api/tarefas', ['abertas' => '1', 'lista_id' => '2']);
    eq(['Revisar campanha'], array_column($lista['tarefas'], 'titulo'));
    $t = apiget($app, $ana, "/api/tarefas/{$id}");
    eq('A fazer', $t['tarefa']['status_nome']);
    eq(200, api($app, $ana, "/api/tarefas/{$id}", ['titulo' => 'Revisar campanha Meta', 'prioridade' => 1, 'etiquetas' => 'meta ads, urgente'])['status']);
    $t = apiget($app, $ana, "/api/tarefas/{$id}")['tarefa'];
    eq('Revisar campanha Meta', $t['titulo']);
    eq(['meta ads', 'urgente'], array_column($t['etiquetas'], 'nome'));
    $emAndamento = array_column($meta['listas'][1]['status'], 'id', 'nome')['Em execução'];
    eq(200, api($app, $ana, "/api/tarefas/{$id}/status", ['status_id' => $emAndamento])['status']);
    $item = api($app, $ana, "/api/tarefas/{$id}/itens", ['texto' => 'Conferir orçamento']);
    eq(200, api($app, $ana, '/api/itens/' . $item['id'], ['feito' => '1'])['status']);
    eq(200, api($app, $ana, "/api/tarefas/{$id}/comentarios", ['texto' => 'Aprovado pelo cliente'])['status']);
    $t = apiget($app, $ana, "/api/tarefas/{$id}")['tarefa'];
    eq('Em execução', $t['status_nome']);
    eq([true], array_column($t['itens'], 'feito'));
    eq('Aprovado pelo cliente', $t['atividades'][array_key_last($t['atividades'])]['texto']);
    eq(422, api($app, $ana, '/api/tarefas', ['titulo' => '', 'lista_id' => 2])['status'], 'validacao = 422');
    eq(200, api($app, $ana, "/api/tarefas/{$id}/excluir")['status']);
    eq(404, apiget($app, $ana, "/api/tarefas/{$id}")['status']);
});

t('API de tarefas: outro gestor nao ve nem mexe', function (): void {
    [$app, , , $ana, $beto] = cenario_http();
    $id = api($app, $ana, '/api/tarefas', ['titulo' => 'Da Ana', 'lista_id' => 2])['id'];
    eq(404, apiget($app, $beto, "/api/tarefas/{$id}")['status']);
    eq(404, api($app, $beto, "/api/tarefas/{$id}", ['titulo' => 'Invadida'])['status']);
    eq(404, api($app, $beto, "/api/tarefas/{$id}/excluir")['status']);
    eq([], apiget($app, $beto, '/api/tarefas', ['lista_id' => '2'])['tarefas']);
});

t('API da rotina: gera o dia, mostra, inicia, conclui com nota e reabre', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    (new Clientes($pdo))->criar((new Auth($pdo))->buscar(2), ['nome' => 'BILL BORRACHA', 'dias' => ['segunda'], 'turno' => 'manha']);
    $r = apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09']);
    eq(200, $r['status']);
    $dia = $r['semana']['2026-11-09'];
    $cliente = $dia['turnos']['manha']['clientes'][0];
    eq('❗REVISAR CLIENTE - BILL BORRACHA', $cliente['titulo'], 'a agenda (tick preguicoso) ja gerou a rotina de hoje');
    eq(4, count($dia['turnos']['manha']['checklist']));
    eq(200, api($app, $ana, '/api/rotina/iniciar', ['tarefa_id' => $cliente['id']])['status']);
    eq(200, api($app, $ana, '/api/rotina/concluir', ['tarefa_id' => $cliente['id'], 'nota' => 'Ajustei o orçamento'])['status']);
    $dia = apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09'])['semana']['2026-11-09'];
    eq('fechado', $dia['turnos']['manha']['clientes'][0]['status_tipo']);
    eq(1, $dia['feitas']);
    eq(200, api($app, $ana, '/api/rotina/reabrir', ['tarefa_id' => $cliente['id']])['status']);
    eq(0, apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09'])['semana']['2026-11-09']['feitas']);
    eq(422, apiget($app, $ana, '/api/rotina', ['data' => 'ontem'])['status']);
});

t('API de automacoes: todos leem; so o admin cria, edita, liga, executa e exclui', function (): void {
    [$app, , $admin, $ana] = cenario_http();
    $lista = apiget($app, $ana, '/api/automacoes');
    eq(200, $lista['status']);
    ok(count($lista['automacoes']) >= 4, 'padroes visiveis para o gestor');
    $nova = ['nome' => 'Comentar ao criar', 'gatilho' => 'tarefa_criada', 'condicoes' => ['lista_id' => 2], 'acoes' => [['tipo' => 'comentar', 'texto' => 'Bem-vinda']]];
    eq(403, api($app, $ana, '/api/automacoes', $nova)['status'], 'gestor nao cria');
    $c = api($app, $admin, '/api/automacoes', $nova);
    eq(200, $c['status'], json_encode($c));
    $id = $c['id'];
    eq(422, api($app, $admin, '/api/automacoes', ['nome' => 'x', 'gatilho' => 'agenda', 'acoes' => $nova['acoes']])['status'], 'agenda sem dias e recusada');
    eq(200, api($app, $admin, "/api/automacoes/{$id}/alternar", ['ativa' => '0'])['status']);
    eq(403, api($app, $ana, "/api/automacoes/{$id}/excluir")['status']);
    eq(200, api($app, $admin, "/api/automacoes/{$id}", ['nome' => 'Renomeada'] + $nova)['status']);
    $padrao = array_values(array_filter($lista['automacoes'], fn ($a) => $a['nome'] === 'Rotina diária dos clientes'))[0]['id'];
    eq(200, api($app, $admin, "/api/automacoes/{$padrao}/executar")['status']);
    ok(isset(apiget($app, $admin, "/api/automacoes/{$padrao}/execucoes")['execucoes']));
    eq(200, api($app, $admin, "/api/automacoes/{$id}/excluir")['status']);
});

t('equipe: so admin ve e cria gestores; troca de senha e ativar/desativar; admin nao se desativa', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    eq(403, req($app, $ana, 'GET', '/equipe')->status, 'gestor nao acessa');
    eq(403, req($app, $ana, 'POST', '/equipe', ['csrf' => (string) $ana->d['csrf'], 'nome' => 'X', 'email' => 'x@exemplo.com', 'senha' => 'senhaforte1'])->status);
    eq(302, req($app, $admin, 'POST', '/equipe', ['csrf' => (string) $admin->d['csrf'], 'nome' => 'Carla', 'email' => 'carla@exemplo.com', 'senha' => 'senhaforte1'])->status);
    $c = (int) $pdo->query("SELECT id FROM usuarios WHERE email='carla@exemplo.com'")->fetchColumn();
    eq('gestor', $pdo->query("SELECT papel FROM usuarios WHERE id={$c}")->fetchColumn());
    req($app, $admin, 'POST', "/equipe/{$c}/ativo", ['csrf' => (string) $admin->d['csrf'], 'ativo' => '0']);
    eq(200, logar($app, new Sessao(), 'carla@exemplo.com')->status, 'desativada nao entra');
    eq(302, req($app, $admin, 'POST', "/equipe/{$c}/senha", ['csrf' => (string) $admin->d['csrf'], 'senha' => 'novasenha99'])->status);
    $idAdmin = (int) $pdo->query("SELECT id FROM usuarios WHERE papel='admin'")->fetchColumn();
    req($app, $admin, 'POST', "/equipe/{$idAdmin}/ativo", ['csrf' => (string) $admin->d['csrf'], 'ativo' => '0']);
    eq(1, (int) $pdo->query("SELECT ativo FROM usuarios WHERE id={$idAdmin}")->fetchColumn());
});

t('equipe: criar pessoa junto com um nivel de acesso novo; o nivel fica salvo e pode ser trocado no Editar', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $csrf = (string) $admin->d['csrf'];
    eq(302, req($app, $admin, 'POST', '/equipe', ['csrf' => $csrf, 'nome' => 'Dani', 'email' => 'dani@exemplo.com', 'senha' => 'senhaforte1', 'papel' => 'novo', 'nivel_nome' => 'Designer', 'nivel_abas' => ['rotina', 'designer']])->status);
    $d = $pdo->query("SELECT * FROM usuarios WHERE email='dani@exemplo.com'")->fetch();
    ok($d !== false, 'pessoa criada');
    eq('gestor', $d['papel']);
    $niveis = json_decode((string) $pdo->query("SELECT valor FROM meta WHERE chave='niveis'")->fetchColumn(), true);
    eq('Designer', $niveis[0]['nome']);
    eq($niveis[0]['id'], $d['nivel']);
    eq(['rotina', 'designer'], Auth::abasDe($d));
    $tela = req($app, $admin, 'GET', '/equipe')->body;
    ok(str_contains($tela, '>Designer</span>'), 'cartao mostra o nome do nivel');
    ok(str_contains($tela, 'value="n:' . $niveis[0]['id'] . '"'), 'nivel aparece nas opcoes');
    // nome repetido e recusado e a pessoa nao e criada
    req($app, $admin, 'POST', '/equipe', ['csrf' => $csrf, 'nome' => 'Edu', 'email' => 'edu@exemplo.com', 'senha' => 'senhaforte1', 'papel' => 'novo', 'nivel_nome' => 'designer', 'nivel_abas' => ['rotina']]);
    eq(false, $pdo->query("SELECT id FROM usuarios WHERE email='edu@exemplo.com'")->fetchColumn(), 'nome de nivel repetido');
    // nivel existente na criacao e no Editar
    req($app, $admin, 'POST', '/equipe', ['csrf' => $csrf, 'nome' => 'Edu', 'email' => 'edu@exemplo.com', 'senha' => 'senhaforte1', 'papel' => 'n:' . $niveis[0]['id']]);
    eq($niveis[0]['id'], $pdo->query("SELECT nivel FROM usuarios WHERE email='edu@exemplo.com'")->fetchColumn());
    $anaId = (int) $pdo->query("SELECT id FROM usuarios WHERE email='ana@exemplo.com'")->fetchColumn();
    req($app, $admin, 'POST', "/equipe/{$anaId}/editar", ['csrf' => $csrf, 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'papel' => 'n:' . $niveis[0]['id']]);
    eq($niveis[0]['id'], $pdo->query("SELECT nivel FROM usuarios WHERE id={$anaId}")->fetchColumn());
    req($app, $admin, 'POST', "/equipe/{$anaId}/editar", ['csrf' => $csrf, 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'papel' => 'admin']);
    $ana2 = $pdo->query("SELECT papel, nivel FROM usuarios WHERE id={$anaId}")->fetch();
    eq(['admin', null], [$ana2['papel'], $ana2['nivel']], 'voltar para Administrador tira o nivel');
});

t('equipe: renomear e apagar um nivel criado; quem estava nele vira Gestor com as mesmas abas', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $csrf = (string) $admin->d['csrf'];
    req($app, $admin, 'POST', '/equipe', ['csrf' => $csrf, 'nome' => 'Dani', 'email' => 'dani@exemplo.com', 'senha' => 'senhaforte1', 'papel' => 'novo', 'nivel_nome' => 'Designer', 'nivel_abas' => ['rotina', 'designer']]);
    $id = json_decode((string) $pdo->query("SELECT valor FROM meta WHERE chave='niveis'")->fetchColumn(), true)[0]['id'];
    eq(403, req($app, $ana, 'POST', "/equipe/niveis/{$id}", ['csrf' => (string) $ana->d['csrf'], 'nome' => 'X'])->status, 'gestor nao mexe');
    req($app, $admin, 'POST', "/equipe/niveis/{$id}", ['csrf' => $csrf, 'nome' => 'Arte']);
    eq('Arte', json_decode((string) $pdo->query("SELECT valor FROM meta WHERE chave='niveis'")->fetchColumn(), true)[0]['nome']);
    ok(str_contains(req($app, $admin, 'GET', '/equipe')->body, '>Arte</span>'), 'cartao com o nome novo');
    req($app, $admin, 'POST', "/equipe/niveis/{$id}", ['csrf' => $csrf, 'nome' => 'gestor']);
    eq('Arte', json_decode((string) $pdo->query("SELECT valor FROM meta WHERE chave='niveis'")->fetchColumn(), true)[0]['nome'], 'nome reservado recusado');
    req($app, $admin, 'POST', "/equipe/niveis/{$id}", ['csrf' => $csrf, 'acao' => 'excluir']);
    eq([], json_decode((string) $pdo->query("SELECT valor FROM meta WHERE chave='niveis'")->fetchColumn(), true));
    $d = $pdo->query("SELECT * FROM usuarios WHERE email='dani@exemplo.com'")->fetch();
    eq([null, 'gestor'], [$d['nivel'], $d['papel']]);
    eq(['rotina', 'designer'], Auth::abasDe($d), 'continua com as abas');
});

t('conta: trocar a propria senha exige a senha atual', function (): void {
    [$app, , , $ana] = cenario_http();
    eq(302, req($app, $ana, 'POST', '/conta/senha', ['csrf' => (string) $ana->d['csrf'], 'atual' => 'errada123', 'nova' => 'outrasenha22'])->status);
    ok(logar($app, new Sessao(), 'ana@exemplo.com', 'outrasenha22')->status === 200, 'senha nao mudou com a atual errada');
    req($app, $ana, 'POST', '/conta/senha', ['csrf' => (string) $ana->d['csrf'], 'atual' => 'senhaforte1', 'nova' => 'outrasenha22']);
    eq(302, logar($app, new Sessao(), 'ana@exemplo.com', 'outrasenha22')->status, 'senha mudou');
});

t('cabecalhos da Rotina: cada usuario muda nome e cor dos seus; valores invalidos sao recusados', function (): void {
    [$app, , , $ana, $beto] = cenario_http();
    $c = apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09'])['cabecalhos'];
    eq(['nome' => 'Checklist do dia', 'cor' => 'turquesa'], $c['checklist']);
    eq('Clientes do dia', $c['clientes']['nome']);
    eq('turquesa', $c['foco']['cor']);
    api($app, $ana, '/api/rotina/cabecalho', ['bloco' => 'foco', 'cor' => 'laranja']);
    eq('laranja', apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09'])['cabecalhos']['foco']['cor'], 'cor do bloco Em foco');
    api($app, $ana, '/api/rotina/cabecalho', ['bloco' => 'clientes', 'nome' => 'Meus clientes 🚀', 'cor' => 'rosa']);
    eq(['nome' => 'Meus clientes 🚀', 'cor' => 'rosa'], apiget($app, $ana, '/api/rotina', ['data' => '2026-11-09'])['cabecalhos']['clientes']);
    eq('Clientes do dia', apiget($app, $beto, '/api/rotina', ['data' => '2026-11-09'])['cabecalhos']['clientes']['nome'], 'outro usuario nao muda');
    eq(422, api($app, $ana, '/api/rotina/cabecalho', ['bloco' => 'clientes', 'cor' => 'preto'])['status'], 'cor fora da lista');
    eq(422, api($app, $ana, '/api/rotina/cabecalho', ['bloco' => 'clientes', 'nome' => ''])['status'], 'nome vazio');
    eq(422, api($app, $ana, '/api/rotina/cabecalho', ['bloco' => 'outro', 'nome' => 'x'])['status'], 'bloco invalido');
});

t('historico foi apagado de vez (pedido do dono): o endereco nao existe mais', function (): void {
    [$app, , , $ana] = cenario_http();
    eq(404, req($app, $ana, 'GET', '/historico')->status);
});

t('importar: so o admin guarda o token; a tela nunca mostra o token', function (): void {
    [$app, , $admin, $ana] = cenario_http();
    eq(403, req($app, $ana, 'POST', '/importar/token', ['csrf' => (string) $ana->d['csrf'], 'token' => 'pk_x'])->status);
    eq(302, req($app, $admin, 'POST', '/importar/token', ['csrf' => (string) $admin->d['csrf'], 'token' => 'pk_segredo_xyz'])->status);
    $pag = req($app, $admin, 'GET', '/integracoes')->body;
    ok(!str_contains($pag, 'pk_segredo_xyz'), 'token nao aparece');
    ok(str_contains($pag, 'Conectado'));
    eq(302, req($app, $admin, 'POST', '/integracoes/remover', ['csrf' => (string) $admin->d['csrf']])->status, 'endereco novo');
    eq('/integracoes', req($app, $admin, 'GET', '/importar')->headers['Location'], 'endereco antigo leva para Integracoes');
    $menu = req($app, $admin, 'GET', '/')->body;
    ok(str_contains($menu, 'href="/integracoes"') && str_contains($menu, 'Integrações') && !str_contains($menu, 'href="/historico"') && !str_contains($menu, 'href="/importar"'), 'menu: Integracoes no lugar de Importar, sem Historico');
    // gestor nao ve nem abre Integracoes (pedido do dono 30/11/2026)
    ok(!str_contains(req($app, $ana, 'GET', '/')->body, 'href="/integracoes"'), 'gestor: sem Integracoes no menu');
    eq(403, req($app, $ana, 'GET', '/integracoes')->status, 'gestor: Integracoes bloqueada');
});

t('cabecalhos de seguranca, tema claro/escuro e nome do produto vem da configuracao', function (): void {
    [$app, , $s] = novo_app();
    $r = req($app, $s, 'GET', '/setup');
    eq('nosniff', $r->headers['X-Content-Type-Options']);
    eq('SAMEORIGIN', $r->headers['X-Frame-Options']);
    ok(str_contains($r->headers['Content-Security-Policy'], "default-src 'self'"));
    ok(str_contains($r->body, e((string) rotina_config('app_name'))), 'o nome vem de rotina_config("app_name")');
    ok(str_contains($r->body, '/assets/theme.js'), 'tema aplicado antes de pintar (sem piscar)');
    ok((bool) preg_match('#/assets/app\.css\?v=[0-9a-f]{10}"#', $r->body), 'css com marca de versao (Cloudflare e navegador nao usam copia velha)');
    eq('/assets/app.js?v=' . substr((string) md5_file(dirname(__DIR__) . '/public/assets/app.js'), 0, 10), asset('app.js'), 'a marca muda quando o arquivo muda');
    configurar_admin($app, $s);
    eq(404, req($app, $s, 'GET', '/nao-existe')->status, 'rota inexistente (logado)');
});

t('ficha: adicionar e excluir tarefa do cliente, so nos proprios clientes', function (): void {
    [$app, $pdo, , $ana, $beto] = cenario_http();
    req($app, $beto, 'POST', '/clientes', ['csrf' => (string) $beto->d['csrf'], 'nome' => 'Do Beto']);
    $id = (int) $pdo->query('SELECT id FROM clientes')->fetchColumn();
    $csrf = (string) $beto->d['csrf'];
    $doCliente = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM tarefas WHERE cliente_id = ' . $id)->fetchColumn();

    eq(302, req($app, $beto, 'POST', "/clientes/{$id}/tarefas", ['csrf' => $csrf, 'titulo' => 'Revisar criativos', 'prazo' => '2026-11-20'])->status);
    $t = $pdo->query("SELECT id, cliente_id, lista_id, prazo, titulo FROM tarefas WHERE titulo = 'Revisar criativos'")->fetch();
    eq([$id, 2, '2026-11-20', 'Revisar criativos'], [(int) $t['cliente_id'], (int) $t['lista_id'], $t['prazo'], $t['titulo']]);
    $ficha = req($app, $beto, 'GET', "/clientes/{$id}")->body;
    ok(str_contains($ficha, 'Revisar criativos'), 'aparece na ficha');
    ok(str_contains($ficha, "/clientes/{$id}/tarefas/{$t['id']}/excluir"), 'com o botao de excluir');

    ok(str_contains($ficha, 'data-calendario data-min="2026-11-09"'), 'calendario proprio comeca em hoje');
    // prazo em dia que ja passou: recusado, nada criado
    eq(302, req($app, $beto, 'POST', "/clientes/{$id}/tarefas", ['csrf' => $csrf, 'titulo' => 'No passado', 'prazo' => '2026-11-08'])->status);
    eq(0, (int) $pdo->query("SELECT COUNT(*) FROM tarefas WHERE titulo = 'No passado'")->fetchColumn(), 'prazo no passado nao cria');
    // sem titulo: aviso, nada criado
    eq(302, req($app, $beto, 'POST', "/clientes/{$id}/tarefas", ['csrf' => $csrf, 'titulo' => ''])->status);
    eq(1, $doCliente());

    // outro gestor nao cria nem exclui
    eq(404, req($app, $ana, 'POST', "/clientes/{$id}/tarefas", ['csrf' => (string) $ana->d['csrf'], 'titulo' => 'Invasao'])->status);
    eq(404, req($app, $ana, 'POST', "/clientes/{$id}/tarefas/{$t['id']}/excluir", ['csrf' => (string) $ana->d['csrf']])->status);
    eq(1, $doCliente());

    // tarefa de outro cliente nao e excluida por esta ficha
    req($app, $beto, 'POST', '/clientes', ['csrf' => $csrf, 'nome' => 'Outro do Beto']);
    $outro = (int) $pdo->query("SELECT id FROM clientes WHERE nome = 'Outro do Beto'")->fetchColumn();
    eq(404, req($app, $beto, 'POST', "/clientes/{$outro}/tarefas/{$t['id']}/excluir", ['csrf' => $csrf])->status);
    eq(1, $doCliente());

    // sem CSRF nao exclui
    ok(req($app, $beto, 'POST', "/clientes/{$id}/tarefas/{$t['id']}/excluir", [])->status >= 400, 'exige CSRF');

    eq(302, req($app, $beto, 'POST', "/clientes/{$id}/tarefas/{$t['id']}/excluir", ['csrf' => $csrf])->status);
    eq(0, $doCliente());
});

t('ficha: campo "Subtitulo na Rotina" removido (pedido do dono); salvar a ficha nao apaga o que estava guardado', function (): void {
    [$app, $pdo, , , $beto] = cenario_http();
    $csrf = (string) $beto->d['csrf'];
    req($app, $beto, 'POST', '/clientes', ['csrf' => $csrf, 'nome' => 'Do Beto']);
    $id = (int) $pdo->query('SELECT id FROM clientes')->fetchColumn();
    $pdo->exec("UPDATE clientes SET descricao = 'Antigo'");
    $ficha = req($app, $beto, 'GET', "/clientes/{$id}")->body;
    ok(!str_contains($ficha, 'name="descricao"') && !str_contains($ficha, 'Subtítulo na Rotina'), 'campo fora da ficha');
    eq(200, req($app, $beto, 'POST', "/api/clientes/{$id}", ['nome' => 'Do Beto', 'observacoes' => 'x'], [], ['X-CSRF-Token' => $csrf])->status, 'salvou');
    eq('Antigo', $pdo->query('SELECT descricao FROM clientes')->fetchColumn(), 'salvar sem o campo nao apaga');
});

t('ficha salva sozinha pela API e exclui pela lixeira, so nos proprios clientes', function (): void {
    [$app, $pdo, , $ana, $beto] = cenario_http();
    $csrf = (string) $beto->d['csrf'];
    req($app, $beto, 'POST', '/clientes', ['csrf' => $csrf, 'nome' => 'Do Beto', 'dias_enviado' => '1', 'dias' => ['segunda']]);
    $id = (int) $pdo->query('SELECT id FROM clientes')->fetchColumn();
    $h = ['X-CSRF-Token' => $csrf];

    $r = req($app, $beto, 'POST', "/api/clientes/{$id}", ['nome' => 'Do Beto LTDA', 'contato_nome' => 'Beto', 'dias_enviado' => '1', 'plataformas_enviado' => '1', 'plataformas' => ['meta'], 'turno' => 'tarde'], [], $h);
    eq(200, $r->status, $r->body);
    eq('Do Beto LTDA', json_decode($r->body, true)['cliente']['nome']);
    $c = $pdo->query('SELECT nome, contato_nome, dias, plataformas, turno FROM clientes')->fetch();
    eq(['Do Beto LTDA', 'Beto', '', 'meta', 'tarde'], [$c['nome'], $c['contato_nome'], $c['dias'], $c['plataformas'], $c['turno']], 'dias desmarcados e plataforma salvos');

    eq(422, req($app, $beto, 'POST', "/api/clientes/{$id}", ['nome' => ''], [], $h)->status, 'nome vazio nao salva');
    eq('Do Beto LTDA', $pdo->query('SELECT nome FROM clientes')->fetchColumn());
    ok(req($app, $beto, 'POST', "/api/clientes/{$id}", ['nome' => 'Sem token'])->status >= 400, 'exige CSRF');
    eq(404, req($app, $ana, 'POST', "/api/clientes/{$id}", ['nome' => 'Invasao'], [], ['X-CSRF-Token' => (string) $ana->d['csrf']])->status, 'outro gestor nao salva');
    eq(404, req($app, $ana, 'POST', "/api/clientes/{$id}/excluir", [], [], ['X-CSRF-Token' => (string) $ana->d['csrf']])->status, 'outro gestor nao exclui');

    $ficha = req($app, $beto, 'GET', "/clientes/{$id}")->body;
    ok(!str_contains($ficha, '>Salvar<'), 'sem botao Salvar');
    ok(str_contains($ficha, 'data-autosalvar="/api/clientes/' . $id . '"'), 'formulario salva sozinho');
    ok(str_contains($ficha, 'aria-label="Excluir cliente"'), 'lixeira ao lado do nome');

    eq(200, req($app, $beto, 'POST', "/api/clientes/{$id}/excluir", [], [], $h)->status);
    eq(0, (int) $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn());
});

t('mcp por http: sem chave 401; com a chave do agente responde sem sessao nem CSRF; GET 405', function (): void {
    [$app, $pdo, $s] = novo_app();
    configurar_admin($app, $s);
    $chave = Nucleo::montar($pdo)->mcp->gerarChave(['id' => 1, 'papel' => 'admin'], 'dev_sites');
    $sem = req($app, new Sessao(), 'POST', '/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);
    eq(401, $sem->status);
    ok(str_contains($sem->headers['WWW-Authenticate'] ?? '', 'Bearer'), 'pede Bearer');
    $auth = ['Authorization' => 'Bearer ' . $chave];
    $r = req($app, new Sessao(), 'POST', '/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']], [], $auth);
    eq(200, $r->status);
    eq('rotina', json_decode($r->body, true)['result']['serverInfo']['name']);
    eq(202, req($app, new Sessao(), 'POST', '/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], [], $auth)->status);
    $lote = json_decode(req($app, new Sessao(), 'POST', '/mcp', [['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'ping'], ['jsonrpc' => '2.0', 'id' => 'b', 'method' => 'tools/list']], [], $auth)->body, true);
    eq(['a', 'b'], array_column($lote, 'id'), 'lote de mensagens');
    eq(405, req($app, new Sessao(), 'GET', '/mcp', [], [], $auth)->status);
});

t('abas por pessoa: aba escondida sai do menu e o endereco fica bloqueado; admin ve tudo', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $idAna = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'ana@exemplo.com'")->fetchColumn();
    eq(302, req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => (string) $admin->d['csrf'], 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['clientes']])->status);
    eq('/clientes', req($app, $ana, 'GET', '/')->headers['Location'] ?? '', 'sem Rotina: vai para a primeira aba liberada');
    $menu = req($app, $ana, 'GET', '/clientes')->body;
    ok(str_contains($menu, 'href="/clientes"') && !str_contains($menu, 'href="/agentes"') && !str_contains($menu, 'href="/automacoes"'), 'menu so com Clientes');
    eq(403, req($app, $ana, 'GET', '/agentes')->status);
    eq(403, req($app, $ana, 'GET', '/api/rotina', [], ['data' => '2026-11-09'])->status, 'API da aba escondida tambem bloqueada');
    eq(200, req($app, $ana, 'GET', '/api/tarefas')->status, 'tarefas continuam (usadas pela ficha do cliente)');
    eq(200, req($app, $admin, 'GET', '/agentes')->status, 'admin ve tudo');
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => (string) $admin->d['csrf'], 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1']);
    eq(403, req($app, $ana, 'GET', '/clientes')->status, 'nenhuma aba: acesso restrito');
});

t('abas editaveis para todos (inclusive as proprias) e aba Visao geral (padrao: so admin)', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $idAna = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'ana@exemplo.com'")->fetchColumn();
    $csrf = (string) $admin->d['csrf'];
    // gestor: sem Visao geral por padrao; Integracoes e Equipe nunca
    ok(!str_contains(req($app, $ana, 'GET', '/clientes')->body, 'href="/visao-geral"'), 'gestor sem Visao geral no menu');
    eq(403, req($app, $ana, 'GET', '/visao-geral')->status);
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => $csrf, 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['visao_geral', 'rotina', 'equipe']]);
    eq(200, req($app, $ana, 'GET', '/visao-geral')->status, 'liberada pelo admin');
    eq(200, req($app, $ana, 'GET', '/equipe')->status, 'qualquer aba pode ser liberada para gestor');
    eq(403, req($app, $ana, 'GET', '/integracoes')->status, 'so a que foi marcada');
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => $csrf, 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['integracoes']]);
    ok(str_contains(req($app, $ana, 'GET', '/integracoes')->body, 'ClickUp'), 'gestor com Integracoes usa a aba inteira');
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => $csrf, 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['visao_geral', 'rotina', 'equipe']]);
    // admin ve a Visao geral com o resumo de cada pessoa
    $vg = req($app, $admin, 'GET', '/visao-geral');
    eq(200, $vg->status);
    ok(str_contains($vg->body, 'Visão geral') && str_contains($vg->body, 'Feito hoje') && str_contains($vg->body, 'Ana'), 'resumo com as pessoas');
    // outro administrador com abas escolhidas: sem Integracoes
    $idBia = Nucleo::montar($pdo)->auth->criar('Bia', 'bia@exemplo.com', 'senhaforte1', 'admin');
    $bia = new Sessao();
    logar($app, $bia, 'bia@exemplo.com');
    ok(str_contains(req($app, $bia, 'GET', '/clientes')->body, 'href="/integracoes"'), 'admin novo ve tudo por padrao');
    req($app, $admin, 'POST', '/equipe/' . $idBia . '/editar', ['csrf' => $csrf, 'nome' => 'Bia', 'email' => 'bia@exemplo.com', 'papel' => 'admin', 'abas_enviado' => '1', 'abas' => ['clientes', 'equipe']]);
    eq(403, req($app, $bia, 'GET', '/integracoes')->status, 'aba de admin escondida');
    eq(200, req($app, $bia, 'GET', '/equipe')->status);
    // as proprias abas nao mudam (evita se trancar para fora)
    $idAdmin = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin@exemplo.com'")->fetchColumn();
    req($app, $admin, 'POST', '/equipe/' . $idAdmin . '/editar', ['csrf' => $csrf, 'nome' => 'Admin', 'email' => 'admin@exemplo.com', 'abas_enviado' => '1', 'abas' => ['clientes']]);
    eq(200, req($app, $admin, 'GET', '/equipe')->status, 'nas proprias abas a Equipe fica sempre');
    eq(403, req($app, $admin, 'GET', '/agentes')->status, 'as proprias abas mudam');
    // mudou o nivel: abas voltam ao padrao do novo nivel
    req($app, $admin, 'POST', '/equipe/' . $idBia . '/editar', ['csrf' => $csrf, 'nome' => 'Bia', 'email' => 'bia@exemplo.com', 'papel' => 'gestor']);
    eq(null, $pdo->query('SELECT abas FROM usuarios WHERE id = ' . $idBia)->fetchColumn() ?: null);
});

t('aba Esteira: as duas esteiras numa aba so; quem tem so uma ve so ela; enderecos antigos redirecionam', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $idAna = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'ana@exemplo.com'")->fetchColumn();
    $tudo = req($app, $admin, 'GET', '/esteira')->body;
    ok(str_contains($tudo, 'href="/esteira?tipo=video"') && str_contains($tudo, 'Social Media'), 'admin ve as duas sub-abas');
    ok(str_contains(req($app, $admin, 'GET', '/clientes')->body, 'href="/esteira"'), 'menu com Esteira');
    eq(403, req($app, $ana, 'GET', '/esteira')->status, 'gestor sem as abas de esteira');
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => (string) $admin->d['csrf'], 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['video_maker']]);
    $so = req($app, $ana, 'GET', '/esteira', [], ['tipo' => 'social']);
    eq(200, $so->status);
    ok(str_contains($so->body, 'data-tipo="video"') && !str_contains($so->body, 'href="/esteira?tipo=social"'), 'so a esteira dela');
    eq('/esteira?tipo=video', req($app, $ana, 'GET', '/video-maker')->headers['Location'] ?? '');
    eq('/esteira?tipo=video', req($app, $ana, 'GET', '/')->headers['Location'] ?? '', 'sem Rotina: vai para a esteira');
});

t('Integracoes > OpenClaw: admin copia a chave de cada agente; gestor nao', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $n = Nucleo::montar($pdo);
    $chave = $n->mcp->gerarChave(['id' => 1, 'papel' => 'admin'], 'criativos');
    $r = req($app, $admin, 'GET', '/integracoes/agentes/criativos/ver');
    eq([200, $chave], [$r->status, json_decode($r->body, true)['chave'] ?? null]);
    eq(404, req($app, $admin, 'GET', '/integracoes/agentes/dev_sites/ver')->status, 'sem chave');
    ok(req($app, $ana, 'GET', '/integracoes/agentes/criativos/ver')->status >= 400, 'gestor nao ve');
    ok(str_contains(req($app, $admin, 'GET', '/integracoes')->body, 'data-ver-chave="criativos"'), 'botao Copiar chave');
});

t('filtro de pessoas da Rotina: so quem tem a aba Rotina vem marcado', function (): void {
    [$app, $pdo, $admin, $ana, $beto] = cenario_http();
    $betoId = (int) $pdo->query("SELECT id FROM usuarios WHERE email='beto@exemplo.com'")->fetchColumn();
    (new Auth($pdo))->definirAbas($betoId, ['clientes']);
    $u = array_column(apiget($app, $admin, '/api/meta')['usuarios'], 'rotina', 'nome');
    eq(false, $u['Beto']);
    eq(true, $u['Ana']);
    ok(!str_contains(req($app, $admin, 'GET', '/')->body, '>Beto</option>'), 'fora do seletor do topo');
});

t('agentes: organizador por setor (tabela em Todos, quadro no setor) e aprovar/pedir ajuste no cartao voltando para a tela', function (): void {
    [$app, $pdo, $admin] = cenario_http();
    $n = Nucleo::montar($pdo);
    $hoje = new DateTimeImmutable();
    $mk = function (string $agente, string $estado, string $prazo, string $prio = 'normal') use ($n): int {
        $id = $n->pedidos->registrarWhatsapp(['agente' => $agente, 'pedido' => 'Teste ' . $estado, 'solicitante' => 'Fulano', 'prioridade' => $prio, 'prazo' => $prazo], 'Escritório');
        if ($estado !== 'fila') { $n->pedidos->agenteStatus($id, 'fazendo', $agente); }
        if ($estado === 'aprovar') { $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto'], $agente); }
        if ($estado === 'falta') { $n->pedidos->agentePerguntar($id, 'Qual a cor?', $agente); }
        return $id;
    };
    $a1 = $mk('criativos', 'aprovar', $hoje->modify('-3 days')->format('Y-m-d'), 'urgente');
    $a2 = $mk('criativos', 'aprovar', $hoje->modify('+2 days')->format('Y-m-d'));
    $mk('criativos', 'falta', $hoje->modify('+1 day')->format('Y-m-d'));
    $mk('social_media', 'fila', $hoje->modify('+1 day')->format('Y-m-d'));
    $adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE papel='admin'")->fetchColumn());
    $org = $n->pedidos->organizador($adm, [], $hoje);
    eq(['abertos' => 3, 'atrasados' => 1, 'fila' => 0, 'falta' => 1, 'aprovar' => 2], array_intersect_key($org['setores']['criativos'], array_flip(['abertos', 'atrasados', 'aprovar', 'falta', 'fila'])));
    eq(1, $org['setores']['social_media']['fila']);
    $c = $n->pedidos->organizador($adm, ['setor' => 'criativos'], $hoje);
    eq([$a2, $a1], array_column($c['colunas']['aprovar'], 'id'), 'entrega mais recente primeiro (pedido do dono 15/12/2026)');
    eq(['voce' => 3, 'atrasados' => 1, 'agente' => 0, 'entregues' => 0], $c['resumo']);
    eq([$a1], array_column($n->pedidos->organizador($adm, ['setor' => 'criativos', 'urgentes' => '1'], $hoje)['colunas']['aprovar'], 'id'), 'so urgentes');
    $todos = req($app, $admin, 'GET', '/agentes')->body;
    ok(str_contains($todos, 'class="org-tabela"'), 'Todos mostra a tabela por setor');
    $setor = req($app, $admin, 'GET', '/agentes', [], ['setor' => 'criativos'])->body;
    ok(str_contains($setor, 'id="col-aprovar"') && str_contains($setor, '✓ Aprovar'), 'quadro do setor com aprovar');
    $csrf = (string) $admin->d['csrf'];
    $r = req($app, $admin, 'POST', "/agentes/{$a1}/aprovar", ['csrf' => $csrf, 'volta' => '/agentes?setor=criativos']);
    eq('/agentes?setor=criativos', $r->headers['Location']);
    eq('concluido', $pdo->query("SELECT status FROM pedidos WHERE id={$a1}")->fetchColumn());
    $r = req($app, $admin, 'POST', "/agentes/{$a2}/ajuste", ['csrf' => $csrf, 'texto' => 'Trocar a cor', 'volta' => 'https://outro.site/x']);
    eq("/agentes/{$a2}", $r->headers['Location'], 'volta para fora do site e ignorada');
    eq('ajuste', $pdo->query("SELECT status FROM pedidos WHERE id={$a2}")->fetchColumn());
    $c = $n->pedidos->organizador($adm, ['setor' => 'criativos'], $hoje);
    eq([1, 1], [count($c['colunas']['entregues']), count($c['colunas']['agente'])], 'aprovado vai para entregues; ajuste volta para o agente');
});

// Pesquisa de satisfacao do social (09/12/2026): pagina publica por link, sem login e sem CSRF de sessao.
function pesquisa_publica_cenario(): array
{
    [$app, $pdo] = novo_app();
    $n = Nucleo::montar($pdo);
    $admin = $n->auth->buscar($n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $n->clientes->criar($admin, ['nome' => 'Studio Aurora', 'entregaveis' => 'trafego_social', 'status' => 'ativo']);
    $token = $n->pesquisas->gerarDoMes('2026-12')[0]['token'];

    return [$app, $n, $token];
}

t('pesquisa página: GET com token válido mostra nome do cliente e os 11 botões', function (): void {
    [$app, , $token] = pesquisa_publica_cenario();
    $r = req($app, new Sessao(), 'GET', "/pesquisa/{$token}");
    eq(200, $r->status);
    ok(str_contains($r->body, 'Como está o seu Instagram com a MJ ADS?'));
    ok(str_contains($r->body, 'Studio Aurora · pesquisa de dezembro de 2026'));
    eq(11, preg_match_all('/<input type="radio" name="nota" value="\d+"/', $r->body));
    ok(str_contains($r->body, 'maxlength="1000"') && str_contains($r->body, 'O que falta para ser 10?') && str_contains($r->body, 'Obrigatório se a nota for menor que 10.'));
    eq('noindex', $r->headers['X-Robots-Tag']);
    eq('no-referrer', $r->headers['Referrer-Policy']);
});

t('pesquisa página: POST válido grava e mostra o agradecimento; GET depois mostra o agradecimento', function (): void {
    [$app, $n, $token] = pesquisa_publica_cenario();
    $r = req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '8', 'falta' => 'Mais fotos reais']);
    eq(200, $r->status);
    ok(str_contains($r->body, 'Obrigado! Sua resposta já chegou para a equipe.'));
    eq(true, $n->pesquisas->porToken($token)['respondida']);
    $g = req($app, new Sessao(), 'GET', "/pesquisa/{$token}");
    ok(str_contains($g->body, 'Obrigado! Sua resposta já chegou para a equipe.') && !str_contains($g->body, 'type="radio"'));
    $de_novo = req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '2', 'falta' => 'x']);
    ok(str_contains($de_novo->body, 'Obrigado!'), 'segundo envio não regrava');
});

t('pesquisa página: POST com nota 6 sem texto volta com erro e mantém a nota marcada', function (): void {
    [$app, $n, $token] = pesquisa_publica_cenario();
    $r = req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '6', 'falta' => '  ']);
    eq(422, $r->status);
    ok(str_contains($r->body, 'Conte o que falta para chegar ao 10.'));
    ok(str_contains($r->body, 'value="6" checked'));
    eq(false, $n->pesquisas->porToken($token)['respondida']);
    $r = req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '', 'falta' => 'texto <b>x</b>']);
    ok(str_contains($r->body, 'Escolha uma nota de 0 a 10.') && str_contains($r->body, 'texto &lt;b&gt;x&lt;/b&gt;'), 'sem nota: erro e texto escapado de volta');
});

t('pesquisa página: token inválido e token de outro formato → 404 sem nome de cliente no corpo', function (): void {
    [$app, , $token] = pesquisa_publica_cenario();

    foreach ([str_repeat('a', 32), 'abc', strtoupper($token), $token . 'a', "{$token}/x"] as $ruim) {
        $r = req($app, new Sessao(), 'GET', "/pesquisa/{$ruim}");
        eq(404, $r->status, $ruim);
        ok(str_contains($r->body, 'Este link não é válido. Peça um novo para a equipe da MJ ADS.') && !str_contains($r->body, 'Studio Aurora'));
        eq('noindex', $r->headers['X-Robots-Tag']);
    }

    eq(404, req($app, new Sessao(), 'POST', '/pesquisa/' . str_repeat('b', 32), ['nota' => '10'])->status);
});

t('pesquisa página: funciona sem sessão e sem cookie de CSRF', function (): void {
    [$app, $n, $token] = pesquisa_publica_cenario();
    $s = new Sessao();
    $s->d = [];
    $r = req($app, $s, 'POST', "/pesquisa/{$token}", ['nota' => '10', 'falta' => '']);
    eq(200, $r->status);
    eq(true, $n->pesquisas->porToken($token)['respondida']);
});

t('pesquisa página: nenhuma tela mostra "Rotina" nem link para /login (o cliente não vê a ferramenta interna)', function (): void {
    [$app, , $token] = pesquisa_publica_cenario();
    $telas = [
        'formulário' => req($app, new Sessao(), 'GET', "/pesquisa/{$token}"),
        'erro de validação' => req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '3', 'falta' => '']),
        'agradecimento' => req($app, new Sessao(), 'POST', "/pesquisa/{$token}", ['nota' => '10']),
        'link inválido' => req($app, new Sessao(), 'GET', '/pesquisa/' . str_repeat('c', 32)),
    ];

    foreach ($telas as $nome => $r) {
        ok(!str_contains($r->body, '/login') && stripos($r->body, 'Rotina') === false, "{$nome}: sem Rotina nem /login");
        ok(str_contains($r->body, '<title>MJ ADS</title>') && !str_contains($r->body, 'data-theme-toggle'), "{$nome}: título MJ ADS e sem botão de tema");
    }
});

t('esteira social: rota da arte devolve a imagem com o mime certo e 403/404', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $n = Nucleo::montar($pdo);
    $adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin@exemplo.com'")->fetchColumn());
    $c = $n->clientes->criar($adm, ['nome' => 'Loja Rota Arte']);
    $e = $n->esteira->adicionar('social', $c);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $a = $n->esteira->salvarArte($e, '2026-11-02', base64_encode($png));
    $r = req($app, $admin, 'GET', '/api/esteira/social/arte/' . $a);
    eq(200, $r->status);
    eq('image/png', $r->headers['Content-Type'] ?? '');
    eq('private, max-age=86400', $r->headers['Cache-Control'] ?? '');
    eq('nosniff', $r->headers['X-Content-Type-Options'] ?? '');
    eq($png, $r->body);
    eq(404, req($app, $admin, 'GET', '/api/esteira/social/arte/999999')->status, 'inexistente');
    eq(403, req($app, $ana, 'GET', '/api/esteira/social/arte/' . $a)->status, 'gestor sem a aba');
    $h = json_decode(req($app, $admin, 'GET', '/api/esteira/social/' . $e . '/historico')->body, true);
    eq([], $h['historico'] ?? null);
});

t('esteira social: GET devolve a semana e os posts da semana passada que nao foram publicados', function (): void {
    [$app, $pdo, $admin] = cenario_http();
    $n = Nucleo::montar($pdo);
    $adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin@exemplo.com'")->fetchColumn());
    $parado = $n->esteira->adicionar('social', $n->clientes->criar($adm, ['nome' => 'Loja Parada']));
    $feito = $n->esteira->adicionar('social', $n->clientes->criar($adm, ['nome' => 'Loja Publicada']));
    $up = $pdo->prepare("UPDATE esteira SET dia = 'segunda', coluna = ?, link = 'https://drive/x', semana = '2026-11-02' WHERE id = ?");
    $up->execute(['em_producao', $parado]);
    $up->execute(['publicado', $feito]);
    $r = apiget($app, $admin, '/api/esteira/social');
    eq(200, $r['status']);
    eq('2026-11-09', $r['semana'] ?? null, 'segunda desta semana');
    eq([['cliente_nome' => 'Loja Parada', 'dia' => 'segunda', 'etapa_nome' => 'Em produção', 'esteira_id' => $parado]], $r['passada'] ?? null, 'só o post parado');
});

t('esteira social: buscar, adicionar e cadastrar pela tela para quem tem a aba Designer; vídeo continua só admin', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $n = Nucleo::montar($pdo);
    $adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin@exemplo.com'")->fetchColumn());
    $pet = $n->clientes->criar($adm, ['nome' => 'Pet Food', 'status' => 'ativo']);
    eq(403, req($app, $ana, 'GET', '/api/esteira/social/buscar', [], ['q' => 'pet'])->status, 'sem a aba');
    $pdo->exec("UPDATE usuarios SET abas = 'designer' WHERE email = 'ana@exemplo.com'");
    $r = apiget($app, $ana, '/api/esteira/social/buscar', ['q' => 'pet']);
    eq(200, $r['status']);
    eq(['Pet Food'], array_column($r['clientes'] ?? [], 'nome'));
    ok(str_contains(req($app, $ana, 'GET', '/esteira', [], ['tipo' => 'social'])->body, 'id="esteiraAdicionar"'), 'botão Adicionar cliente para quem tem a aba');
    $l = apiget($app, $ana, '/api/esteira/social');
    ok(in_array('Tráfego e Social Media', array_column($l['planos_social'] ?? [], 'nome'), true) && !in_array('Tráfego', array_column($l['planos_social'] ?? [], 'nome'), true), 'planos com social');
    $a = api($app, $ana, '/api/esteira/social/adicionar', ['cliente_id' => $pet, 'dia' => 'quarta']);
    eq(200, $a['status']);
    eq('quarta', $n->esteira->obter((int) $a['id'])['dia']);
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $c = api($app, $ana, '/api/esteira/social/cadastrar', ['nome' => 'Studio Nova', 'entregavel' => $ids['Tráfego e Social Media'], 'dia' => 'sexta']);
    eq(200, $c['status']);
    eq(['sexta', 'social'], [$n->esteira->obter((int) $c['id'])['dia'], $n->esteira->obter((int) $c['id'])['tipo']]);
    eq(422, api($app, $ana, '/api/esteira/social/cadastrar', ['nome' => 'Studio Nova', 'entregavel' => $ids['Tráfego e Social Media']])['status'], 'nome repetido');
    $pdo->exec("UPDATE usuarios SET abas = 'video_maker' WHERE email = 'ana@exemplo.com'");
    eq(403, api($app, $ana, '/api/esteira/video/adicionar', ['cliente_id' => $pet])['status'], 'vídeo: só admin');
});

// ---- Minha semana (11/12/2026): tela /semana + API /api/semana
t('GET /api/semana do gestor: só os clientes dele, por dia, e a página abre na aba Rotina', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $cl = new Clientes($pdo);
    $auth = new Auth($pdo);
    $a1 = $cl->criar($auth->buscar(2), ['nome' => 'Loja Seg', 'dias' => ['segunda'], 'turno' => 'manha']);
    $a2 = $cl->criar($auth->buscar(2), ['nome' => 'Loja Sem Dia']);
    $b1 = $cl->criar($auth->buscar(3), ['nome' => 'Loja do Beto', 'dias' => ['segunda'], 'turno' => 'tarde']);
    $pdo->prepare("UPDATE clientes SET status = 'ativo' WHERE id IN (?, ?, ?)")->execute([$a1, $a2, $b1]);
    $r = apiget($app, $ana, '/api/semana');
    eq(200, $r['status']);
    eq('Ana', $r['gestor']['nome'] ?? null);
    eq([$a1], array_column($r['dias']['segunda'], 'id'), 'só o cliente da Ana na segunda');
    eq([$a2], array_column($r['sem_dia'], 'id'), 'faixa Sem dia');
    eq('2026-11-09', $r['hoje'] ?? null);
    eq(403, apiget($app, $ana, '/api/semana', ['gestor' => '3'])['status'], 'gestor não abre a semana de outro');
    eq([$b1], array_column(apiget($app, $admin, '/api/semana', ['gestor' => '3'])['dias']['segunda'], 'id'), 'admin escolhe o gestor');
    $c = apiget($app, $ana, '/api/semana/candidatos', ['dia' => 'terca']);
    eq(200, $c['status']);
    eq([$a1, $a2], array_column($c['clientes'], 'id'), 'candidatos da terça (por nome)');
    eq(422, apiget($app, $ana, '/api/semana/candidatos', ['dia' => 'sabado'])['status'], 'dia inválido');
    $p = req($app, $ana, 'GET', '/semana');
    eq(200, $p->status);
    ok(str_contains($p->body, 'id="semana"') && str_contains($p->body, 'semana.js'), 'página com o script');
    ok(str_contains(req($app, $ana, 'GET', '/')->body, 'href="/semana"'), 'botão Minha semana na Rotina');
});

t('POST /api/semana/adicionar sem CSRF recusa; com CSRF adiciona, troca, tira e o cliente sai', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    $id = (new Clientes($pdo))->criar((new Auth($pdo))->buscar(2), ['nome' => 'Loja Nova']);
    $pdo->prepare("UPDATE clientes SET status = 'inativo' WHERE id = ?")->execute([$id]);
    eq(403, req($app, $ana, 'POST', '/api/semana/adicionar', ['cliente_id' => $id, 'dia' => 'terca', 'turno' => 'manha'])->status, 'sem CSRF');
    eq('', (string) $pdo->query("SELECT dias FROM clientes WHERE id = $id")->fetchColumn(), 'nada mudou');
    $r = api($app, $ana, '/api/semana/adicionar', ['cliente_id' => $id, 'dia' => 'terca', 'turno' => 'tarde']);
    eq(200, $r['status']);
    eq(['terca'], $r['cliente']['dias']);
    eq('ativo', $r['cliente']['status'], 'inativo vira ativo');
    $dup = api($app, $ana, '/api/semana/adicionar', ['cliente_id' => $id, 'dia' => 'terca', 'turno' => 'tarde']);
    eq(422, $dup['status']);
    ok(str_contains($dup['message'] ?? '', 'já está'), 'mensagem do servidor');
    eq(['quinta'], api($app, $ana, '/api/semana/trocar', ['cliente_id' => $id, 'de_dia' => 'terca', 'para_dia' => 'quinta', 'turno' => 'manha'])['cliente']['dias']);
    eq(200, api($app, $ana, '/api/semana/tirar', ['cliente_id' => $id, 'dia' => 'quinta'])['status']);
    eq(422, api($app, $ana, '/api/semana/saiu', ['cliente_id' => $id, 'motivo' => '   '])['status'], 'motivo obrigatório');
    eq(200, api($app, $ana, '/api/semana/saiu', ['cliente_id' => $id, 'motivo' => 'Fechou a loja'])['status']);
    eq('inativo', (string) $pdo->query("SELECT status FROM clientes WHERE id = $id")->fetchColumn());
});

t('POST /api/semana/saiu de cliente de outro gestor dá 403 e nada muda', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    $id = (new Clientes($pdo))->criar((new Auth($pdo))->buscar(3), ['nome' => 'Loja do Beto', 'dias' => ['segunda'], 'turno' => 'manha']);
    $pdo->prepare("UPDATE clientes SET status = 'ativo' WHERE id = ?")->execute([$id]);
    eq(403, api($app, $ana, '/api/semana/saiu', ['cliente_id' => $id, 'motivo' => 'Invasão'])['status']);
    eq(403, api($app, $ana, '/api/semana/adicionar', ['cliente_id' => $id, 'dia' => 'terca', 'turno' => 'manha'])['status']);
    eq('ativo|segunda', implode('|', $pdo->query("SELECT status, dias FROM clientes WHERE id = $id")->fetch(PDO::FETCH_NUM)));
});

t('POST /api/semana/turno troca só o turno; sem CSRF 403; turno igual 422; cliente de outro gestor 403', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    $cl = new Clientes($pdo);
    $auth = new Auth($pdo);
    $id = $cl->criar($auth->buscar(2), ['nome' => 'Loja Toda Semana', 'dias' => ['segunda', 'terca', 'quarta', 'quinta', 'sexta'], 'turno' => 'manha']);
    $beto = $cl->criar($auth->buscar(3), ['nome' => 'Loja do Beto', 'dias' => ['segunda'], 'turno' => 'manha']);
    eq(403, req($app, $ana, 'POST', '/api/semana/turno', ['cliente_id' => $id, 'turno' => 'tarde'])->status, 'sem CSRF');
    $r = api($app, $ana, '/api/semana/turno', ['cliente_id' => $id, 'turno' => 'tarde']);
    eq(200, $r['status']);
    eq('tarde', $r['cliente']['turno']);
    eq(['segunda', 'terca', 'quarta', 'quinta', 'sexta'], $r['cliente']['dias']);
    eq(422, api($app, $ana, '/api/semana/turno', ['cliente_id' => $id, 'turno' => 'tarde'])['status'], 'turno igual');
    eq(403, api($app, $ana, '/api/semana/turno', ['cliente_id' => $beto, 'turno' => 'tarde'])['status'], 'outro gestor');
    eq('manha', (string) $pdo->query("SELECT turno FROM clientes WHERE id = $beto")->fetchColumn(), 'nada muda no do Beto');
});

t('API do quadro: ordem das tarefas (responsavel muda; quem so ve a tarefa recebe 403)', function (): void {
    [$app, $pdo, , $ana] = cenario_http();
    $a = api($app, $ana, '/api/tarefas', ['titulo' => 'Remodelar', 'lista_id' => 2, 'prazo' => '2027-01-01'])['id'];
    $b = api($app, $ana, '/api/tarefas', ['titulo' => 'Ponto de contato', 'lista_id' => 2, 'prazo' => '2027-01-02'])['id'];
    $r = api($app, $ana, '/api/tarefas/ordem', ['tarefa_id' => $b, 'antes_de' => $a]);
    eq([200, true], [$r['status'], $r['ordenada']]);
    eq(['Ponto de contato', 'Remodelar'], array_column(apiget($app, $ana, '/api/tarefas', ['ordem' => 'quadro', 'lista_id' => '2'])['tarefas'], 'titulo'));
    eq(['Remodelar', 'Ponto de contato'], array_column(apiget($app, $ana, '/api/tarefas', ['lista_id' => '2'])['tarefas'], 'titulo'), 'sem o filtro, segue por prazo');
    $pdo->exec("UPDATE tarefas SET responsavel_id = (SELECT id FROM usuarios WHERE email = 'beto@exemplo.com') WHERE id = " . (int) $a);
    eq(403, api($app, $ana, '/api/tarefas/ordem', ['tarefa_id' => $a, 'antes_de' => $b])['status']);
});

t('visao geral: painel com numeros, quadros, filtros e links so do que a pessoa abre', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $n = Nucleo::montar($pdo);
    $idAna = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'ana@exemplo.com'")->fetchColumn();
    $idBeto = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'beto@exemplo.com'")->fetchColumn();
    $mes = '2026-11'; // o relogio do teste
    $c = $n->clientes->criar(['id' => $idAna, 'papel' => 'gestor', 'nome' => 'Ana'], ['nome' => 'A<b>&C', 'dias' => ['segunda'], 'turno' => 'manha']);
    $b = $n->clientes->criar(['id' => $idBeto, 'papel' => 'gestor', 'nome' => 'Beto'], ['nome' => 'DO BETO', 'dias' => ['segunda'], 'turno' => 'manha', 'status' => 'alerta']);
    pn_ins($pdo, 'metas_carteira', ['data' => $mes . '-01', 'cliente_id' => $c, 'gestor_id' => $idAna]);
    pn_ins($pdo, 'metas_churn', ['cliente_id' => $c, 'gestor_id' => $idAna, 'mes' => $mes, 'desde' => $mes . '-01', 'estado' => 'pendente', 'observacao' => 'segredo do dono']);
    pn_ins($pdo, 'metas_churn', ['cliente_id' => $b, 'gestor_id' => $idBeto, 'mes' => $mes, 'desde' => $mes . '-01', 'estado' => 'operacao']);
    $ped = pn_pedido($pdo, 'criativos', 'para_aprovacao', $b);
    $h = req($app, $admin, 'GET', '/visao-geral')->body;
    foreach (['Clientes ativos', 'Clientes novos', 'Churns', 'Em atenção', 'Pendências', 'Entraram e saíram', 'Clientes em atenção', 'Operação dos agentes', 'Criativos feitos por semana', 'Social media da semana', 'Pendências, por quem resolve', 'Equipe hoje', 'Feito hoje'] as $texto) {
        ok(str_contains($h, $texto), 'falta: ' . $texto);
    }
    ok(str_contains($h, 'A&lt;b&gt;&amp;C') && !str_contains($h, 'A<b>'), 'nome escapado');
    ok(!preg_match('/<[^>]*\sstyle=/', $h), 'sem estilo embutido');
    ok(str_contains($h, 'segredo do dono') && str_contains($h, '/agentes/' . $ped), 'admin ve a observacao e o link');
    ok(str_contains($h, '· Operação'), 'admin ve a categoria do churn');
    $r = req($app, $admin, 'GET', '/visao-geral', [], ['mes' => 'xx', 'gestor' => '999']);
    eq(200, $r->status);
    ok(str_contains($r->body, 'value="' . $mes . '" selected'), 'volta para o mes atual');
    eq(200, req($app, $admin, 'GET', '/visao-geral', [], ['mes' => ['a'], 'gestor' => ['b']])->status, 'lista no endereco nao quebra');
    $soAna = req($app, $admin, 'GET', '/visao-geral', [], ['gestor' => (string) $idAna])->body;
    ok(!str_contains($soAna, 'DO BETO') && str_contains($soAna, 'A&lt;b&gt;'), 'filtro por gestor');
    req($app, $admin, 'POST', '/equipe/' . $idAna . '/editar', ['csrf' => (string) $admin->d['csrf'], 'nome' => 'Ana', 'email' => 'ana@exemplo.com', 'abas_enviado' => '1', 'abas' => ['visao_geral', 'agentes']]);
    $da = req($app, $ana, 'GET', '/visao-geral')->body;
    ok(str_contains($da, 'DO BETO'), 'quem tem a aba ve a operacao toda');
    ok(!str_contains($da, 'segredo do dono'), 'sem a observacao do churn');
    ok(!str_contains($da, '· Operação') && !str_contains($da, '· Sem motivo'), 'sem a categoria do churn');
    ok(!str_contains($da, '/agentes/' . $ped) && !str_contains($da, 'href="/metas"') && !str_contains($da, 'href="/clientes/'), 'sem link que ela nao abre');
});

t('API das repeticoes: gestor cria e ve so as dele; sem CSRF 403; de outro gestor nao muda; admin escolhe a pessoa', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $nova = ['titulo' => 'Pontos de contato', 'dias' => ['segunda', 'sexta'], 'hora' => '08:00', 'lista_id' => 2];
    eq(403, req($app, $ana, 'POST', '/api/repeticoes', $nova)->status, 'sem CSRF');
    eq(422, api($app, $ana, '/api/repeticoes', ['dias' => []] + $nova)['status']);
    $id = api($app, $ana, '/api/repeticoes', $nova + ['dono_id' => 3])['id'];
    eq([$id, 2, '2026-11-09'], array_values(array_intersect_key(apiget($app, $ana, '/api/repeticoes', ['dono' => '3'])['repeticoes'][0], ['id' => 1, 'dono_id' => 1, 'proxima' => 1])));
    $doBeto = api($app, $admin, '/api/repeticoes', $nova + ['dono_id' => 3])['id'];
    foreach (['', '/alternar', '/excluir'] as $rota) {
        ok(api($app, $ana, '/api/repeticoes/' . $doBeto . $rota, $nova)['status'] >= 400, 'outro gestor' . $rota);
    }
    eq([$doBeto], array_column(apiget($app, $admin, '/api/repeticoes', ['dono' => '3'])['repeticoes'], 'id'));
    eq(200, api($app, $ana, '/api/repeticoes/' . $id . '/alternar', ['ativa' => false])['status']);
    eq(0, (int) $pdo->query("SELECT ativa FROM repeticoes WHERE id = $id")->fetchColumn());
    eq(200, api($app, $ana, '/api/repeticoes/' . $id . '/excluir')['status']);
    eq(1, (int) $pdo->query('SELECT COUNT(*) FROM repeticoes')->fetchColumn());
});
