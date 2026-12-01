<?php

declare(strict_types=1);

// Banco (migracao) e autenticacao: cadastro de usuarios, login, bloqueio por tentativas, papeis.

t('migracao cria as tabelas e e repetivel', function (): void {
    $pdo = banco_teste();
    Db::migrate($pdo);
    $tabelas = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

    foreach (['usuarios', 'clientes', 'cliente_notas', 'listas', 'status', 'tarefas', 'etiquetas', 'tarefa_etiquetas', 'tarefa_itens', 'tarefa_atividades', 'automacoes', 'automacao_execucoes', 'configuracoes', 'tentativas_login'] as $t) {
        ok(in_array($t, $tabelas, true), "falta a tabela {$t}");
    }

    foreach (['andamento', 'checklist_modelo', 'checklist_marcas', 'registros'] as $antiga) {
        ok(!in_array($antiga, $tabelas, true), "a tabela antiga {$antiga} foi removida");
    }

    eq(2, (int) $pdo->query('SELECT COUNT(*) FROM listas')->fetchColumn(), 'listas padrao semeadas uma unica vez');
});

t('cria usuario com senha em hash e valida os campos', function (): void {
    $auth = new Auth(banco_teste());
    $id = $auth->criar('Maria Souza', 'Maria@Exemplo.com', 'senhaforte1', 'gestor');
    $u = $auth->buscar($id);
    eq('maria@exemplo.com', $u['email'], 'e-mail em minusculas');
    eq('gestor', $u['papel']);
    ok(!isset($u['senha_hash']), 'o hash nunca sai de buscar()');
    lanca(fn () => $auth->criar('X', 'maria@exemplo.com', 'senhaforte1', 'gestor'), 'já existe');
    lanca(fn () => $auth->criar('X', 'in valido', 'senhaforte1', 'gestor'), 'e-mail');
    lanca(fn () => $auth->criar('X', 'ab', 'senhaforte1', 'gestor'), 'login');
    lanca(fn () => $auth->criar('X', 'x@exemplo.com', 'curta', 'gestor'), 'senha');
    lanca(fn () => $auth->criar('', 'y@exemplo.com', 'senhaforte1', 'gestor'), 'nome');
    lanca(fn () => $auth->criar('X', 'z@exemplo.com', 'senhaforte1', 'rei'), 'papel');
});

t('login simples (sem e-mail) tambem vale: cria, entra e nao duplica', function (): void {
    $auth = new Auth(banco_teste());
    $id = $auth->criar('Administrador', 'Admin', 'senhaforte1', 'admin');
    eq('admin', $auth->buscar($id)['email'], 'login guardado em minusculas');
    ok($auth->autenticar('ADMIN', 'senhaforte1', '1.1.1.1') !== null, 'entra com o login');
    eq(null, $auth->autenticar('admin', 'errada123', '1.1.1.1'), 'senha errada');
    lanca(fn () => $auth->criar('Outro', 'admin', 'senhaforte1', 'gestor'), 'já existe');
});

t('login certo devolve o usuario e errado devolve nulo', function (): void {
    $auth = new Auth(banco_teste());
    $auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'admin');
    $u = $auth->autenticar('ANA@exemplo.com', 'senhaforte1', '1.1.1.1');
    ok($u !== null && $u['nome'] === 'Ana', 'login certo');
    eq(null, $auth->autenticar('ana@exemplo.com', 'errada123', '1.1.1.1'), 'senha errada');
    eq(null, $auth->autenticar('naoexiste@exemplo.com', 'senhaforte1', '1.1.1.1'), 'e-mail inexistente');
});

t('usuario inativo nao entra', function (): void {
    $auth = new Auth(banco_teste());
    $id = $auth->criar('Bia', 'bia@exemplo.com', 'senhaforte1', 'gestor');
    $auth->definirAtivo($id, false);
    eq(null, $auth->autenticar('bia@exemplo.com', 'senhaforte1', '1.1.1.1'));
    $auth->definirAtivo($id, true);
    ok($auth->autenticar('bia@exemplo.com', 'senhaforte1', '1.1.1.1') !== null);
});

t('5 erros seguidos bloqueiam o login ate mesmo com a senha certa', function (): void {
    $auth = new Auth(banco_teste());
    $auth->criar('Caio', 'caio@exemplo.com', 'senhaforte1', 'gestor');

    for ($i = 0; $i < 5; $i++) {
        $auth->autenticar('caio@exemplo.com', 'errada' . $i . 'xx', '2.2.2.2');
    }

    ok($auth->bloqueado('caio@exemplo.com', '2.2.2.2'), 'ficou bloqueado');
    eq(null, $auth->autenticar('caio@exemplo.com', 'senhaforte1', '2.2.2.2'), 'bloqueado mesmo com a senha certa');
    ok(!$auth->bloqueado('caio@exemplo.com', '9.9.9.9'), 'o bloqueio vale para aquele e-mail + IP, nao para outro IP');
    ok($auth->autenticar('caio@exemplo.com', 'senhaforte1', '9.9.9.9') !== null, 'de outro IP o dono ainda entra');
});

t('login certo zera as tentativas e troca de senha funciona', function (): void {
    $auth = new Auth(banco_teste());
    $id = $auth->criar('Dani', 'dani@exemplo.com', 'senhaforte1', 'gestor');
    $auth->autenticar('dani@exemplo.com', 'errada111', '3.3.3.3');
    ok($auth->autenticar('dani@exemplo.com', 'senhaforte1', '3.3.3.3') !== null);
    ok(!$auth->bloqueado('dani@exemplo.com', '3.3.3.3'));
    $auth->trocarSenha($id, 'outrasenha22');
    eq(null, $auth->autenticar('dani@exemplo.com', 'senhaforte1', '3.3.3.3'), 'senha antiga nao vale mais');
    ok($auth->autenticar('dani@exemplo.com', 'outrasenha22', '3.3.3.3') !== null);
    lanca(fn () => $auth->trocarSenha($id, 'curta'), 'senha');
});

t('listar traz todos sem o hash e conta usuarios', function (): void {
    $auth = new Auth(banco_teste());
    eq(0, $auth->total());
    $auth->criar('A', 'a@exemplo.com', 'senhaforte1', 'admin');
    $auth->criar('B', 'b@exemplo.com', 'senhaforte1', 'gestor');
    eq(2, $auth->total());
    $lista = $auth->listar();
    eq(2, count($lista));
    ok(!isset($lista[0]['senha_hash']));
});

t('migracao v4: kanban de clientes (pausado vira alerta) sem apagar notas nem tarefas', function (): void {
    $pdo = Db::open(':memory:');
    $passo = static function (string $v) use ($pdo): void { $m = new ReflectionMethod(Db::class, $v); $m->setAccessible(true); $m->invoke(null, $pdo); };
    $pdo->beginTransaction();
    $passo('v1'); $passo('v2'); $passo('v3');
    $pdo->exec('PRAGMA user_version = 3');
    $pdo->commit();
    $agora = date(DATE_ATOM);
    $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES ('A', 'a@x.com', 'x', 'admin', 1, ?)")->execute([$agora]);
    $pdo->prepare("INSERT INTO clientes (gestor_id, nome, status, criado_em, atualizado_em) VALUES (1, 'P', 'pausado', ?, ?)")->execute([$agora, $agora]);
    $pdo->prepare("INSERT INTO cliente_notas (cliente_id, texto, criado_em) VALUES (1, 'nota', ?)")->execute([$agora]);
    Db::migrate($pdo);
    eq(Db::VERSAO, (int) $pdo->query('PRAGMA user_version')->fetchColumn());
    eq('ativo', $pdo->query('SELECT status FROM clientes WHERE id = 1')->fetchColumn(), 'pausado vira alerta (v4) e alerta vira ativo (v20)');
    eq(1, (int) $pdo->query('SELECT COUNT(*) FROM cliente_notas')->fetchColumn(), 'nota continua');
    eq(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(), 'chaves estrangeiras ligadas de novo');
    $pdo->exec("UPDATE clientes SET status = 'churn'");
    $pdo->exec("UPDATE clientes SET status = 'inativo'"); // v11 (desde a v12 a regra fica no codigo: Clientes::situacoes)
    $pdo->exec('DELETE FROM clientes');
    eq(0, (int) $pdo->query('SELECT COUNT(*) FROM cliente_notas')->fetchColumn(), 'cascata continua valendo');
});

t('equipe: editar nome e login (unico) e escolher o nivel de acesso, sem ficar sem administrador', function (): void {
    $auth = new Auth(banco_teste());
    $adm = $auth->criar('Dono', 'admin', 'senhaforte1', 'admin');
    $ana = $auth->criar('Ana', 'ana', 'senhaforte1', 'gestor');
    $auth->editar($ana, ' Ana Souza ', 'Ana.Souza');
    eq(['Ana Souza', 'ana.souza'], [$auth->buscar($ana)['nome'], $auth->buscar($ana)['email']]);
    lanca(fn () => $auth->editar($ana, 'Ana', 'admin'), 'outra pessoa');
    lanca(fn () => $auth->editar($ana, '', 'ana2'), 'nome');
    lanca(fn () => $auth->definirPapel($adm, 'gestor'), 'pelo menos um administrador');
    $auth->definirPapel($ana, 'admin');
    eq('admin', $auth->buscar($ana)['papel']);
    $auth->definirPapel($adm, 'gestor');
    eq('gestor', $auth->buscar($adm)['papel'], 'com outro admin ativo, pode virar gestor');
    lanca(fn () => $auth->definirPapel($ana, 'chefe'), 'inválido');
});

t('migracao v16: clientes que ja existiam ficam com Meta Ads marcado, sem tirar o Google', function (): void {
    $pdo = Db::open(':memory:');
    $passo = static function (string $v) use ($pdo): void { $m = new ReflectionMethod(Db::class, $v); $m->setAccessible(true); $m->invoke(null, $pdo); };
    Db::migrate($pdo);
    $agora = date(DATE_ATOM);
    $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES ('A', 'a@x.com', 'x', 'admin', 1, ?)")->execute([$agora]);
    foreach (['', 'google', 'meta', 'google,tiktok'] as $i => $pl) {
        $pdo->prepare('INSERT INTO clientes (gestor_id, nome, plataformas, criado_em, atualizado_em) VALUES (1, ?, ?, ?, ?)')->execute(['C' . $i, $pl, $agora, $agora]);
    }
    $passo('v16');
    eq(['meta', 'google,meta', 'meta', 'google,tiktok,meta'], $pdo->query('SELECT plataformas FROM clientes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    $passo('v16');
    eq('google,meta', $pdo->query('SELECT plataformas FROM clientes WHERE id = 2')->fetchColumn(), 'rodar de novo nao duplica');
});

t('migracao v19: clientes do Brender Kennidy ficam sem responsavel; os outros nao mudam', function (): void {
    $pdo = Db::open(':memory:');
    Db::migrate($pdo);
    $agora = date(DATE_ATOM);
    foreach (['Brender Kennidy', 'Yasmim'] as $i => $nome) {
        $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES (?, ?, 'x', 'admin', 1, ?)")->execute([$nome, 'u' . $i . '@x.com', $agora]);
    }
    $pdo->prepare('INSERT INTO clientes (gestor_id, nome, criado_em, atualizado_em) VALUES (1, ?, ?, ?), (2, ?, ?, ?)')->execute(['A', $agora, $agora, 'B', $agora, $agora]);
    $m = new ReflectionMethod(Db::class, 'v19');
    $m->setAccessible(true);
    $m->invoke(null, $pdo);
    eq([null, 2], array_map(static fn ($v) => $v === null ? null : (int) $v, $pdo->query('SELECT gestor_id FROM clientes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
});

t('migracao v20: clientes em Alerta passam para Ativo; os outros nao mudam', function (): void {
    $pdo = Db::open(':memory:');
    Db::migrate($pdo);
    $agora = date(DATE_ATOM);
    $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES ('A', 'a@x.com', 'x', 'admin', 1, ?)")->execute([$agora]);
    foreach (['alerta', 'churn', 'novo', 'alerta'] as $st) {
        $pdo->prepare('INSERT INTO clientes (gestor_id, nome, status, criado_em, atualizado_em) VALUES (1, ?, ?, ?, ?)')->execute([$st, $st, $agora, $agora]);
    }
    $m = new ReflectionMethod(Db::class, 'v20');
    $m->setAccessible(true);
    $m->invoke(null, $pdo);
    eq(['ativo', 'churn', 'novo', 'ativo'], $pdo->query('SELECT status FROM clientes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
});

t('migracao v21: automacoes viram uma copia por pessoa ativa (com o historico); a de pessoa fixa fica so com ela', function (): void {
    $pdo = Db::open(':memory:');
    Db::migrate($pdo);
    $agora = date(DATE_ATOM);
    foreach (['A', 'B'] as $i => $nome) {
        $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES (?, ?, 'x', 'admin', 1, ?)")->execute([$nome, 'u' . $i . '@x.com', $agora]);
    }
    $total = (int) $pdo->query('SELECT COUNT(*) FROM automacoes WHERE dono_id IS NULL')->fetchColumn();
    $pdo->prepare("INSERT INTO automacoes (nome, gatilho, gatilho_config, acoes, criado_em) VALUES ('Fixa', 'agenda', '{}', ?, ?)")
        ->execute([json_encode([['tipo' => 'criar_tarefa', 'lista_id' => 1, 'titulo' => 'x', 'por' => 'unica', 'responsavel' => 2]]), $agora]);
    $primeira = (int) $pdo->query('SELECT MIN(id) FROM automacoes')->fetchColumn();
    $pdo->prepare("INSERT INTO automacao_execucoes (automacao_id, chave, criado_em) VALUES (?, 'agenda:2026-12-01', ?)")->execute([$primeira, $agora]);
    $m = new ReflectionMethod(Db::class, 'v21');
    $m->setAccessible(true);
    $m->invoke(null, $pdo);
    eq(0, (int) $pdo->query('SELECT COUNT(*) FROM automacoes WHERE dono_id IS NULL')->fetchColumn());
    eq($total, (int) $pdo->query('SELECT COUNT(*) FROM automacoes WHERE dono_id = 1')->fetchColumn());
    eq($total + 1, (int) $pdo->query('SELECT COUNT(*) FROM automacoes WHERE dono_id = 2')->fetchColumn(), 'B tem as gerais e a fixa');
    eq(2, (int) $pdo->query("SELECT COUNT(*) FROM automacao_execucoes WHERE chave = 'agenda:2026-12-01'")->fetchColumn(), 'historico copiado: nao roda de novo hoje');
});
