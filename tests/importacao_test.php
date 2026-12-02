<?php

declare(strict_types=1);

// Importacao do ClickUp (somente leitura): lista as listas, traz clientes e comentarios, sem duplicar.

function ms(string $data): string
{
    return (string) ((new DateTimeImmutable($data . ' 12:00:00', new DateTimeZone('UTC')))->getTimestamp() * 1000);
}

function transporte_falso(ArrayObject $chamadas, int $statusLogin = 200): callable
{
    $tarefas = [
        ['id' => 't1', 'name' => 'BILL BORRACHA', 'description' => 'Revisar campanhas e registrar ajustes', 'markdown_description' => "# ONBOARDING - BILL\n**Revisar** campanhas e registrar ajustes\n" . str_repeat('x', 3000), 'status' => ['status' => 'CLIENTES ATIVOS'], 'due_date' => ms('2026-11-09'), 'tags' => [],
            'url' => 'https://app.clickup.com/t/t1', 'assignees' => [['username' => 'Maria']], 'custom_fields' => [['name' => 'Orçamento', 'value' => '3000']]],
        ['id' => 't2', 'name' => 'DB CAMARÕES', 'description' => '', 'status' => ['status' => 'CLIENTES ATIVOS'], 'due_date' => ms('2026-11-09'), 'tags' => [['name' => 'quinta'], ['name' => '13h']], 'url' => 'https://app.clickup.com/t/t2', 'assignees' => [], 'custom_fields' => []],
        ['id' => 't3', 'name' => 'CLIENTE NOVO', 'description' => 'Em onboarding', 'status' => ['status' => 'CLIENTE NOVO'], 'due_date' => null, 'tags' => [], 'url' => '', 'assignees' => [], 'custom_fields' => []],
    ];

    return function (string $url, string $token) use ($chamadas, $tarefas, $statusLogin): array {
        $chamadas[] = $url;

        if ($statusLogin !== 200) {
            return ['status' => $statusLogin, 'json' => ['err' => 'Token invalid']];
        }

        $caminho = (string) parse_url($url, PHP_URL_PATH);
        $json = match (true) {
            str_ends_with($caminho, '/team') => ['teams' => [['id' => '900', 'name' => 'Agência']]],
            str_ends_with($caminho, '/team/900/space') => ['spaces' => [['id' => '10', 'name' => 'TRÁFEGO']]],
            str_ends_with($caminho, '/space/10/folder') => ['folders' => [['id' => '30', 'name' => 'Tráfego', 'lists' => [['id' => '559', 'name' => 'Rotina Gestor Teste']]]]],
            str_ends_with($caminho, '/space/10/list') => ['lists' => [['id' => '700', 'name' => 'Sem pasta']]],
            str_ends_with($caminho, '/list/559/task') => ['tasks' => $tarefas, 'last_page' => true],
            str_ends_with($caminho, '/task/t1/comment') => ['comments' => [['id' => 'c1', 'comment_text' => 'Cliente pediu relatório semanal', 'user' => ['username' => 'Maria'], 'date' => ms('2026-11-05')]]],
            str_ends_with($caminho, '/comment') => ['comments' => []],
            default => null,
        };

        return $json === null ? ['status' => 404, 'json' => ['err' => 'nao existe']] : ['status' => 200, 'json' => $json];
    };
}

function cenario_import(int $statusLogin = 200): array
{
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $chamadas = new ArrayObject();
    $imp = new Importacao($n->pdo, $n->clientes, transporte_falso($chamadas, $statusLogin), 'chave-de-teste-123');

    return [$imp, $n, $admin, $ana, $beto, $chamadas];
}

t('o token fica criptografado e nunca volta para a tela', function (): void {
    [$imp, $n] = cenario_import();
    ok(!$imp->temToken());
    $imp->salvarToken('pk_segredo_123');
    ok($imp->temToken());
    $bruto = (string) $n->pdo->query("SELECT valor FROM configuracoes WHERE chave = 'clickup_token'")->fetchColumn();
    ok($bruto !== '' && !str_contains($bruto, 'pk_segredo_123'), 'nao fica em texto puro');
    $imp->removerToken();
    ok(!$imp->temToken());
    lanca(fn () => $imp->salvarToken('  '), 'token');
});

t('sem token ou com token recusado a importacao explica o problema', function (): void {
    [$imp] = cenario_import();
    lanca(fn () => $imp->listas(), 'token');
    [$ruim] = cenario_import(401);
    $ruim->salvarToken('pk_errado');
    lanca(fn () => $ruim->listas(), 'recusou');
});

t('lista as listas do ClickUp com o caminho completo', function (): void {
    [$imp] = cenario_import();
    $imp->salvarToken('pk_x');
    $l = $imp->listas();
    eq(['559', '700'], array_column($l, 'id'));
    eq('TRÁFEGO / Tráfego / Rotina Gestor Teste', $l[0]['caminho']);
    eq('TRÁFEGO / Sem pasta', $l[1]['caminho']);
});

t('importa os clientes: status, dia (etiqueta ou vencimento), turno e dados do ClickUp', function (): void {
    [$imp, $n, , $ana] = cenario_import();
    $imp->salvarToken('pk_x');
    $r = $imp->importar($ana, '559');
    eq(['criados' => 3, 'atualizados' => 0, 'notas' => 1, 'preenchidos' => 0], $r);
    $por = array_column($n->clientes->listar($ana), null, 'nome');
    eq('ativo', $por['BILL BORRACHA']['status']);
    eq(['segunda'], $por['BILL BORRACHA']['dias'], 'dia vem do vencimento (segunda)');
    eq('manha', $por['BILL BORRACHA']['turno']);
    eq(['quinta'], $por['DB CAMARÕES']['dias'], 'etiqueta de dia tem prioridade');
    eq('tarde', $por['DB CAMARÕES']['turno'], 'etiqueta 13h = tarde');
    eq('novo', $por['CLIENTE NOVO']['status'], 'CLIENTE NOVO nao entra na rotina');
    eq('', $por['BILL BORRACHA']['descricao'], 'subtitulo da Rotina nao recebe a descricao do ClickUp: e preenchido na ficha');
    ok(str_starts_with($por['BILL BORRACHA']['observacoes'], "# ONBOARDING - BILL\n**Revisar**"), 'observacoes = descricao do ClickUp com a formatacao');
    ok(mb_strlen($por['BILL BORRACHA']['observacoes']) > 3000, 'descricao inteira, sem cortar em 2000');
    ok(!str_contains($por['BILL BORRACHA']['observacoes'], 'Orçamento: 3000'), 'campos ficam em Dados do ClickUp, nao nas observacoes');
    eq('Em onboarding', $por['CLIENTE NOVO']['observacoes'], 'sem markdown, usa a descricao simples');
    eq('t1', $por['BILL BORRACHA']['clickup_id']);
    $dados = json_decode((string) $por['BILL BORRACHA']['clickup_dados'], true);
    eq('https://app.clickup.com/t/t1', $dados['url']);
    eq('CLIENTES ATIVOS', $dados['status']);
    eq(['Cliente pediu relatório semanal'], array_column($n->clientes->notas($ana, $por['BILL BORRACHA']['id']), 'texto'));
});

t('importar de novo atualiza sem duplicar clientes nem comentarios', function (): void {
    [$imp, $n, , $ana] = cenario_import();
    $imp->salvarToken('pk_x');
    $imp->importar($ana, '559');
    $r = $imp->importar($ana, '559');
    eq(['criados' => 0, 'atualizados' => 3, 'notas' => 0, 'preenchidos' => 0], $r);
    eq(3, count($n->clientes->listar($ana)));
    $id = array_column($n->clientes->listar($ana), 'id', 'nome')['BILL BORRACHA'];
    eq(1, count($n->clientes->notas($ana, $id)));
});

t('cada gestor importa para si; admin importa e designa o gestor depois, e reimportar nao duplica', function (): void {
    [$imp, $n, $admin, $ana, $beto] = cenario_import();
    $imp->salvarToken('pk_x');
    $imp->importar($ana, '559');
    eq(0, count($n->clientes->listar($beto)));
    eq(['criados' => 0, 'atualizados' => 3, 'notas' => 0, 'preenchidos' => 0], $imp->importar($admin, '559'), 'admin atualiza os que ja existem, de qualquer gestor');
    $id = array_column($n->clientes->listar($ana), 'id', 'nome')['BILL BORRACHA'];
    $n->clientes->atualizar($admin, $id, ['gestor_id' => $beto['id']] + $n->clientes->buscar($admin, $id));
    eq(['criados' => 0, 'atualizados' => 3, 'notas' => 0, 'preenchidos' => 0], $imp->importar($admin, '559'), 'gestor trocado: reimportar nao duplica');
    eq((int) $beto['id'], (int) $n->clientes->buscar($admin, $id)['gestor_id'], 'e nao desfaz o gestor designado');
});

t('a importacao so faz leituras em enderecos do ClickUp e recusa id de lista suspeito', function (): void {
    [$imp, , , $ana, , $chamadas] = cenario_import();
    $imp->salvarToken('pk_x');
    $imp->importar($ana, '559');
    ok(count($chamadas) > 0);

    foreach ($chamadas as $url) {
        ok(str_starts_with($url, 'https://api.clickup.com/api/v2/'), 'endereco inesperado: ' . $url);
    }

    lanca(fn () => $imp->importar($ana, '../../etc'), 'lista');
});

/** ClickUp de mentira para comentarios: guarda o que foi publicado e devolve os comentarios da tarefa. */
function clickup_comentarios(ArrayObject $log, array $comentarios, int $statusPost = 200): callable
{
    return function (string $url, string $token, string $metodo = 'GET', ?array $corpo = null) use ($log, $comentarios, $statusPost): array {
        $log[] = [$metodo, (string) parse_url($url, PHP_URL_PATH), $corpo];

        if ($metodo === 'POST') {
            return $statusPost === 200 ? ['status' => 200, 'json' => ['id' => '9001', 'date' => '1']] : ['status' => $statusPost, 'json' => ['err' => 'x']];
        }

        return ['status' => 200, 'json' => ['comments' => $comentarios]];
    };
}

function cenario_comentarios(array $comentarios = [], int $statusPost = 200): array
{
    [$n, $admin, $ana] = nucleo_teste();
    $log = new ArrayObject();
    $imp = new Importacao($n->pdo, $n->clientes, clickup_comentarios($log, $comentarios, $statusPost), 'chave-de-teste-123');
    $imp->salvarToken('pk_x');
    $ligado = $n->clientes->criar($ana, ['nome' => 'GABRIEL VISAGISTA']);
    $n->pdo->prepare("UPDATE clientes SET clickup_id = 'tk1' WHERE id = ?")->execute([$ligado]);
    $solto = $n->clientes->criar($ana, ['nome' => 'SEM CLICKUP']);

    return [$imp, $n, $ana, $ligado, $solto, $log];
}

t('nota de cliente ligado ao ClickUp vira comentario la e nao duplica ao puxar', function (): void {
    [$imp, $n, $ana, $ligado, , $log] = cenario_comentarios();
    eq(['clickup' => true, 'erro' => null], $imp->enviarNota($ana, $ligado, 'Subi 3 criativos novos'));
    eq(['POST', '/api/v2/task/tk1/comment', ['comment_text' => 'Subi 3 criativos novos', 'notify_all' => false]], $log[0]);
    $notas = $n->clientes->notas($ana, $ligado);
    eq([['Ana', 'Subi 3 criativos novos', 'clickup']], array_map(fn ($x) => [$x['autor'], $x['texto'], $x['origem']], $notas));

    // ao puxar, o mesmo comentario (id 9001) volta do ClickUp e nao vira uma segunda nota
    $imp2 = new Importacao($n->pdo, $n->clientes, clickup_comentarios(new ArrayObject(), [['id' => '9001', 'comment_text' => 'Subi 3 criativos novos', 'user' => ['username' => 'mateus'], 'date' => ms('2026-11-16')]]), 'chave-de-teste-123');
    eq(0, $imp2->sincronizarComentarios($ligado, 'tk1'));
    eq(1, count($n->clientes->notas($ana, $ligado)));
});

t('nota de cliente sem ClickUp fica so aqui; se o ClickUp falhar, a nota nao se perde', function (): void {
    [$imp, $n, $ana, $ligado, $solto, $log] = cenario_comentarios([], 500);
    eq(['clickup' => false, 'erro' => null], $imp->enviarNota($ana, $solto, 'Só aqui'));
    eq(0, count($log), 'cliente sem ClickUp nao chama o ClickUp');
    $r = $imp->enviarNota($ana, $ligado, 'Tentei enviar');
    eq(false, $r['clickup']);
    ok(str_contains((string) $r['erro'], '500'), 'motivo do erro volta');
    eq(['Tentei enviar'], array_column($n->clientes->notas($ana, $ligado), 'texto'), 'salva aqui mesmo assim');
    lanca(fn () => $imp->enviarNota($ana, $ligado, '   '), 'Escreva a nota');
});

t('comentarios do ClickUp chegam com a formatacao (titulo, negrito, lista) e no maximo 1 vez por minuto', function (): void {
    $rico = ['id' => 'c7', 'user' => ['username' => 'Vitória'], 'date' => ms('2026-11-13'), 'comment_text' => 'PLANO DE AÇÃO INICIAL ...', 'comment' => [
        ['text' => 'PLANO DE AÇÃO INICIAL'], ['text' => "\n", 'attributes' => ['header' => 2]],
        ['text' => 'Posicionar '], ['text' => 'Gabriel Visagista', 'attributes' => ['bold' => true]], ['text' => ' como marca.'], ['text' => "\n", 'attributes' => ['list' => ['list' => 'bullet']]],
        ['text' => 'Priorizar '], ['text' => 'consultorias ', 'attributes' => ['bold' => true]], ['text' => 'e '], ['text' => 'site', 'attributes' => ['link' => 'https://exemplo.com']], ['text' => "\n", 'attributes' => ['list' => ['list' => 'bullet']]],
        ['text' => "Validar orçamento semanal.\n"],
    ]];
    [$imp, $n, $ana, $ligado, , $log] = cenario_comentarios([$rico]);
    $imp->sincronizarSeNecessario($n->clientes->buscar($ana, $ligado));
    $nota = $n->clientes->notas($ana, $ligado)[0];
    eq('Vitória', $nota['autor']);
    eq("## PLANO DE AÇÃO INICIAL\n- Posicionar **Gabriel Visagista** como marca.\n- Priorizar **consultorias** e [site](https://exemplo.com)\nValidar orçamento semanal.", $nota['texto']);
    ok(str_contains(texto_rico($nota['texto']), '<li>Posicionar <strong>Gabriel Visagista</strong> como marca.</li>'));
    $imp->sincronizarSeNecessario($n->clientes->buscar($ana, $ligado));
    eq(1, count($log), 'segunda abertura no mesmo minuto nao chama o ClickUp de novo');
    $imp->sincronizarSeNecessario($n->clientes->buscar($ana, $n->clientes->criar($ana, ['nome' => 'Solto'])));
    eq(1, count($log), 'cliente sem ClickUp nao sincroniza');
});

t('limpar clientes de teste: so admin, so depois de importar; apaga o exemplo e os sem ClickUp, e o exemplo nao volta', function (): void {
    [$imp, $n, $admin, $ana] = cenario_import();
    Demo::carregar($n, $admin);
    $manual = $n->clientes->criar($ana, ['nome' => 'CLIENTE DE TESTE']);
    $imp->salvarToken('pk_x');
    lanca(fn () => $imp->limparClientesDeTeste($admin, $n), 'Importe');
    $n->pdo->exec("UPDATE clientes SET clickup_id = 'velho' WHERE nome = 'BILL BORRACHA' AND clickup_id IS NULL"); // um do exemplo ligado ao ClickUp
    $imp->importar($ana, '559');
    lanca(fn () => $imp->limparClientesDeTeste($ana, $n), 'administrador');
    ok(count($imp->clientesForaDoClickup()) > 1 && in_array('CLIENTE DE TESTE', array_column($imp->clientesForaDoClickup(), 'nome'), true));
    ok($imp->limparClientesDeTeste($admin, $n) > 1);
    eq([], $imp->clientesForaDoClickup());
    eq(4, count($n->clientes->listar($admin)), 'ficaram so os do ClickUp (3 importados + 1 do exemplo ligado ao ClickUp)');
    eq(false, Demo::carregar($n, $admin), 'o exemplo nao e recarregado');
    eq(4, count($n->clientes->listar($admin)));
});

t('gestor pelo status do ClickUp: nome, login ou grafia parecida; previa, aplicar e importar ja distribui', function (): void {
    [$imp, $n, $admin, $ana] = cenario_import();
    $vic = $n->auth->criar('Victória Lima', 'victoria', 'senhaforte1', 'gestor');
    $erick = $n->auth->criar('Erick Donadone', 'erik', 'senhaforte1', 'gestor');
    $gaby = $n->auth->criar('Gabrielly', 'gaby', 'senhaforte1', 'gestor');
    eq($vic, $imp->gestorDoStatus('VICTÓRIA'));
    eq($vic, $imp->gestorDoStatus('VITORIA'), 'grafia parecida');
    eq($erick, $imp->gestorDoStatus('ERIK'), 'pelo login');
    eq($gaby, $imp->gestorDoStatus('GABRIELE'));
    eq(null, $imp->gestorDoStatus('ATIVO'));
    eq(null, $imp->gestorDoStatus('CHURN'));
    $imp->salvarToken('pk_x');
    $imp->importar($admin, '559');
    $id = array_column($n->clientes->listar($admin), 'id', 'nome')['BILL BORRACHA'];
    $n->pdo->prepare("UPDATE clientes SET clickup_dados = json_set(clickup_dados, '$.status', 'VICTÓRIA') WHERE id = ?")->execute([$id]);
    $p = $imp->previaDistribuicao();
    eq([1, 'Victória Lima'], [$p['mudam'], $p['gestores'][$vic]['nome']]);
    ok(isset($p['sem_gestor']['CLIENTES ATIVOS']), 'status sem gestor aparece na previa');
    lanca(fn () => $imp->distribuirPorStatus($ana), 'administrador');
    eq(1, $imp->distribuirPorStatus($admin));
    eq($vic, (int) $n->clientes->buscar($admin, $id)['gestor_id']);
    eq(0, $imp->previaDistribuicao()['mudam']);
});

t('ficha preenchida com os campos DADOS, ONBOARDING e Entregaveis do ClickUp (so campos vazios, valores conferidos)', function (): void {
    [$imp, $n, $admin] = cenario_import();
    $dados = "📑 FORMULÁRIO DE FORMALIZAÇÃO DE CONTRATO\n\nNome da empresa: OFICINA EXEMPLO Mecânica \n\nSeu nome completo: João Exemplo da Silva\n\nCNPJ: 11.222.333.0001.81\n\n"
        . "Seu WhatsApp (com DDD):(11)91111-2222 João\n\nTel/Cel da empresa (com DDD):(11)93333-4444 Maria \n\nEndereço da empresa (Rua, bairro, número, cidade e CEP): Rua das Flores 100 Centro \nCep :01000-000 Campinas\n\n"
        . "Endereço residencial (Rua, bairro, número, cidade e CEP): mesmo da oficina \n\nE-mail da empresa:contato@oficinaexemplo.com.br\n\nE-mail pessoal:joao@exemplo.com\n";
    $onb = "ONBOARDING - EXEMPLO\n\n4 - QUAL A REGIÃO DE ATENDIMENTO? (RAIO)\nA oficina está localizada em Campinas/SP, no bairro Centro.\n\n8 - QUAL O HORÁRIO DE FUNCIONAMENTO?\nO horário habitual é das 08h às 17h30.\nAtualmente não abre aos sábados.\n\n"
        . "13 - QUAL SERÁ O INVESTIMENTO EM ANÚNCIOS? (PIX OU CARTÃO)\nFicou alinhado iniciar com R$ 250,00 por semana, com recarga via Pix.\n\n14 - QUAL WHATSAPP COMERCIAL SERÁ UTILIZADO PARA O ATENDIMENTO DOS LEADS?\nSerá utilizado o WhatsApp comercial da esposa de João: (11) 93333-4444.\n";
    $campos = [['nome' => 'DADOS', 'valor' => $dados], ['nome' => '💬 ONBOARDING', 'valor' => $onb], ['nome' => 'Entregáveis', 'valor' => 'Completo']];
    $x = $imp->extrairFicha($campos);
    eq('João Exemplo da Silva', $x['contato_nome']);
    eq('OFICINA EXEMPLO Mecânica', $x['empresa']);
    eq('(11) 91111-2222', $x['contato_telefone']);
    eq('11.222.333/0001-81', $x['cnpj']);
    eq('contato@oficinaexemplo.com.br', $x['contato_email'], 'e-mail da empresa primeiro');
    eq('Rua das Flores 100 Centro · Cep :01000-000 Campinas', $x['endereco']);
    eq(['Campinas', 'SP'], [$x['cidade'], $x['estado']]);
    eq('(11) 93333-4444', $x['whatsapp_comercial'], 'do onboarding (pergunta do WhatsApp comercial)');
    eq('R$ 250,00 por semana', $x['orcamento']);
    eq('O horário habitual é das 08h às 17h30.', $x['horario']);
    eq('completo', $x['entregaveis']);
    ok(!isset($x['logo']), 'sem link do Drive, sem logo');
    // campo de valor do ClickUp tem prioridade no orcamento
    eq('R$ 600,00', $imp->extrairFicha([...$campos, ['nome' => 'Investimento mensal', 'valor' => 'R$ 600,00']])['orcamento']);
    // so preenche o que esta vazio
    $id = $n->clientes->criar($admin, ['nome' => 'OFICINA EXEMPLO', 'contato_nome' => 'Já digitado']);
    eq(11, $imp->preencherFicha($id, $x));
    $c = $n->clientes->buscar($admin, $id);
    eq(['Já digitado', '11.222.333/0001-81', 'Campinas', 'completo', '(11) 93333-4444'], [$c['contato_nome'], $c['cnpj'], $c['cidade'], $c['entregaveis'], $c['whatsapp_comercial']]);
    eq(0, $imp->preencherFicha($id, $x), 'nada mais a preencher');
});

t('campos do ClickUp: lista suspensa (numero ou id da opcao), etiquetas e moeda viram texto legivel', function (): void {
    $m = new ReflectionMethod(Importacao::class, 'valorCampo');
    $m->setAccessible(true);
    $opcoes = ['options' => [['id' => 'a1', 'name' => 'Completo', 'orderindex' => 0], ['id' => 'b2', 'name' => 'Tráfego', 'orderindex' => 1]]];
    eq('Tráfego', $m->invoke(null, ['type' => 'drop_down', 'value' => 1, 'type_config' => $opcoes]));
    eq('Completo', $m->invoke(null, ['type' => 'drop_down', 'value' => 'a1', 'type_config' => $opcoes]));
    eq('Completo, Tráfego', $m->invoke(null, ['type' => 'labels', 'value' => ['a1', 'b2'], 'type_config' => $opcoes]));
    eq('R$ 1.200,00', $m->invoke(null, ['type' => 'currency', 'value' => '1200']));
    eq('', $m->invoke(null, ['type' => 'drop_down', 'value' => null, 'type_config' => $opcoes]));
});

t('ficha: telefone sem pontuacao, cidade e UF em linhas do endereco, CNPJ incompleto fica de fora; preencher com o que ja esta guardado', function (): void {
    [$imp, $n, $admin] = cenario_import();
    $dados = "Nome da empresa: Motors Exemplo Ltda \n\nSeu nome completo: Ana Exemplo\n\nCNPJ:66.603/0001-26\n\nSeu WhatsApp (com DDD): 31988887777\n\nTel/Cel da empresa (com DDD): 31 35550000\n\n"
        . "Endereço da empresa (Rua, bairro, número, cidade e CEP): rua das Palmeiras 376 \nJardim Exemplo \nNova Lima \nMg 34000000\n\nEndereço residencial (Rua, bairro, número, cidade e CEP)::\nRua X 1\n\nE-mail da empresa: contato@motorsexemplo.com\n";
    $onb = "14 - QUAL WHATSAPP COMERCIAL SERÁ UTILIZADO PARA O ATENDIMENTO DOS LEADS?\nSerá utilizado o WhatsApp fixo da empresa, com DDD 31 e final 0000. O número completo não ficou claro.\n";
    $x = $imp->extrairFicha([['nome' => 'DADOS', 'valor' => $dados], ['nome' => '💬 ONBOARDING', 'valor' => $onb], ['nome' => 'Entregáveis', 'valor' => 'Tráfego e Social Media']]);
    eq('(31) 98888-7777', $x['contato_telefone']);
    eq('(31) 3555-0000', $x['whatsapp_comercial'], 'onboarding sem numero completo: usa o telefone da empresa');
    ok(!isset($x['cnpj']), 'CNPJ incompleto nao e inventado');
    eq(['Nova Lima', 'MG'], [$x['cidade'], $x['estado']]);
    eq('rua das Palmeiras 376 · Jardim Exemplo · Nova Lima · Mg 34000000', $x['endereco']);
    eq('trafego_social', $x['entregaveis']);
    // cliente importado antes: preenche com o que esta guardado, sem importar de novo
    $id = $n->clientes->criar($admin, ['nome' => 'MOTORS EXEMPLO']);
    $n->pdo->prepare('UPDATE clientes SET clickup_dados = ? WHERE id = ?')->execute([json_encode(['status' => 'x', 'campos' => [['nome' => 'DADOS', 'valor' => $dados]]]), $id]);
    ok($imp->preencherGuardados() >= 6);
    eq('Ana Exemplo', $n->clientes->buscar($admin, $id)['contato_nome']);
});

t('CNPJ / CPF: CNPJ completo; sem ele, o CPF do formulario ou dos campos do ClickUp; entregavel guardado como numero vira a etiqueta', function (): void {
    [$imp, $n, $admin] = cenario_import();
    $semCnpj = "CNPJ:66.603/0001-26\n\nCPF: 123.456.789-09\n";
    eq('123.456.789-09', $imp->extrairFicha([['nome' => 'DADOS', 'valor' => $semCnpj]])['cnpj'], 'CNPJ incompleto: usa o CPF');
    eq('11.222.333/0001-81', $imp->extrairFicha([['nome' => 'DADOS', 'valor' => "CNPJ: 11222333000181\nCPF: 12345678909\n"]])['cnpj'], 'com CNPJ completo, o CNPJ');
    eq('98.765.432/0001-10', $imp->extrairFicha([['nome' => 'DADOS', 'valor' => 'CNPJ: (não informado)'], ['nome' => 'CNPJ CLIENTE', 'valor' => '98765432000110']])['cnpj'], 'campo CNPJ CLIENTE');
    eq('987.654.321-00', $imp->extrairFicha([['nome' => 'Qual seu CPF?', 'valor' => '98765432100']])['cnpj'], 'campo Qual seu CPF?');
    ok(!isset($imp->extrairFicha([['nome' => 'DADOS', 'valor' => $semCnpj . "\n"], ['nome' => 'x', 'valor' => 'y']])['nada']));
    // numeros antigos (posicao da opcao no ClickUp) viram a etiqueta da Rotina
    eq('trafego_social', $imp->extrairFicha([['nome' => 'Entregáveis', 'valor' => '3']])['entregaveis']);
    eq('completo_video', $imp->extrairFicha([['nome' => 'Entregáveis', 'valor' => '8']])['entregaveis']);
    eq('R$ 600,00', $imp->extrairFicha([['nome' => 'Investimento Anúncio Mensal', 'valor' => '600']])['orcamento']);
    // a ficha aceita CPF no campo e recusa tamanho errado
    $id = $n->clientes->criar($admin, ['nome' => 'X', 'cnpj' => '12345678909']);
    eq('123.456.789-09', $n->clientes->buscar($admin, $id)['cnpj']);
    lanca(fn () => $n->clientes->atualizar($admin, $id, ['nome' => 'X', 'cnpj' => '6660300012']), 'CPF');
});

t('dias da rotina: tarefas "❗REVISAR CLIENTE - Nome" da ultima semana nas listas "Rotina X" viram os dias do cliente', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $seg = (new DateTimeImmutable('2026-11-23 10:00', new DateTimeZone('America/Sao_Paulo')))->getTimestamp() * 1000;
    $qui = $seg + 3 * 86400000;
    $tarefas = [
        ['name' => '❗REVISAR CLIENTE - Oficina do Zé', 'due_date' => (string) $seg],
        ['name' => '❗REVISAR CLIENTE - Oficina do Zé', 'due_date' => (string) $qui],
        ['name' => '❗REVISAR CLIENTE - Bill Borracha', 'due_date' => (string) $qui],
        ['name' => '❗REVISAR CLIENTE - Ninguem Cadastrado', 'due_date' => (string) $seg],
        ['name' => 'BILL - subir campanha', 'due_date' => (string) $seg],
    ];
    $http = static function (string $url) use ($tarefas): array {
        $c = (string) parse_url($url, PHP_URL_PATH);
        $j = match (true) {
            str_ends_with($c, '/team') => ['teams' => [['id' => '1']]],
            str_ends_with($c, '/team/1/space') => ['spaces' => [['id' => '2', 'name' => 'TRÁFEGO']]],
            str_ends_with($c, '/space/2/folder') => ['folders' => [['name' => 'Tráfego', 'lists' => [['id' => '801', 'name' => 'Rotina Ana'], ['id' => '802', 'name' => 'Comercial']]]]],
            str_ends_with($c, '/space/2/list') => ['lists' => []],
            str_ends_with($c, '/list/801/task') => ['tasks' => $tarefas, 'last_page' => true],
            default => null,
        };
        return ['status' => $j === null ? 404 : 200, 'json' => $j];
    };
    $imp = new Importacao($n->pdo, $n->clientes, $http, 'chave-de-teste-123');
    $imp->salvarToken('pk_x');
    $ze = $n->clientes->criar($ana, ['nome' => 'OFICINA DO ZE LTDA', 'dias' => ['sexta']]);
    $bill = $n->clientes->criar($beto, ['nome' => 'BILL BORRACHA', 'dias' => ['quinta']]);
    $fora = $n->clientes->criar($beto, ['nome' => 'CENTRAL FRIOS', 'dias' => ['terca']]);
    $r = $imp->diasDasRotinas(new DateTimeImmutable('2026-11-30 09:00', new DateTimeZone('America/Sao_Paulo')));
    eq(['23/11', '29/11'], $r['periodo']);
    eq(1, count($r['listas']), 'so as listas "Rotina ..."');
    eq([(int) $ana['id'], 4], [$r['listas'][0]['gestor_id'], $r['listas'][0]['total']], 'gestor pelo nome da lista; tarefas que nao sao "Revisar Cliente" ficam de fora');
    eq(['segunda', 'quinta'], $r['clientes'][$ze], 'nome sem acento e sem LTDA');
    eq(['quinta'], $r['clientes'][$bill]);
    ok(isset($r['sem_cliente']['Ninguem Cadastrado']));
    eq(2, $r['mudam']);
    lanca(fn () => $imp->aplicarDiasDasRotinas($ana, new DateTimeImmutable('2026-11-30')), 'administrador');
    eq(2, $imp->aplicarDiasDasRotinas($admin, new DateTimeImmutable('2026-11-30 09:00', new DateTimeZone('America/Sao_Paulo'))));
    eq(['segunda', 'quinta'], $n->clientes->buscar($admin, $ze)['dias']);
    eq((int) $ana['id'], (int) $n->clientes->buscar($admin, $bill)['gestor_id'], 'mesmo dia, mas vai para o gestor da Rotina do ClickUp');
    eq([(int) $beto['id'], ['terca']], [(int) $n->clientes->buscar($admin, $fora)['gestor_id'], $n->clientes->buscar($admin, $fora)['dias']], 'quem nao esta no ClickUp fica como esta');
});

t('vasculhar o ClickUp: le todas as listas em etapas, liga a tarefa ao cliente pelo nome e completa so os campos vazios', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $desc = "📑 FORMULÁRIO DE FORMALIZAÇÃO DE CONTRATO\n\nNome da empresa: **A & R comércio e serviços LTDA**\n\nSeu nome completo: Ana Exemplo\n\nCNPJ: 11.222.333.0001-81\n\nE-mail da empresa: contato@aerexemplo.com\n";
    $listas = ['801' => [['name' => 'A & R Comércio e Serviços', 'markdown_description' => $desc, 'custom_fields' => [['name' => 'Contato Cliente', 'type' => 'phone', 'value' => '+55 11 94040 1234']]],
                         ['name' => 'SOLICITAR CRIATIVO - A & R COMÉRCIO E SERVIÇOS', 'markdown_description' => 'CNPJ: 99.999.999/0001-99']],
               '802' => [['name' => 'Cliente Que Nao Existe', 'markdown_description' => $desc]],
               '803' => [['name' => 'A & R COMERCIO E SERVICOS', 'custom_fields' => [['name' => 'Investimento Anúncio Mensal', 'type' => 'currency', 'value' => '800']]]]];
    $http = static function (string $url) use ($listas): array {
        $c = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('#/list/(\d+)/task$#', $c, $m)) {
            return ['status' => 200, 'json' => ['tasks' => $listas[$m[1]] ?? [], 'last_page' => true]];
        }
        $j = match (true) {
            str_ends_with($c, '/team') => ['teams' => [['id' => '1']]],
            str_ends_with($c, '/team/1/space') => ['spaces' => [['id' => '2', 'name' => 'MATEUS']]],
            str_ends_with($c, '/space/2/folder') => ['folders' => [['name' => 'x', 'lists' => [['id' => '801', 'name' => 'Clientes ativos'], ['id' => '802', 'name' => 'Comercial']]]]],
            str_ends_with($c, '/space/2/list') => ['lists' => [['id' => '803', 'name' => 'Churn']]],
            default => null,
        };
        return ['status' => $j === null ? 404 : 200, 'json' => $j];
    };
    $imp = new Importacao($n->pdo, $n->clientes, $http, 'chave-de-teste-123');
    $imp->salvarToken('pk_x');
    $id = $n->clientes->criar($admin, ['nome' => 'A & R COMÉRCIO E SERVIÇOS LTDA', 'contato_nome' => 'Já tinha']);
    lanca(fn () => $imp->vasculhar($ana, true), 'administrador');
    $e = $imp->vasculhar($admin, true, 0); // etapa curta: so a primeira lista
    eq([0, null], [$e['feitas'], $e['fim']], 'etapa sem tempo nao le nada e continua depois');
    do { $e = $imp->vasculhar($admin); } while (empty($e['fim']));
    $c = $n->clientes->buscar($admin, $id);
    eq(['Já tinha', '11.222.333/0001-81', 'contato@aerexemplo.com', '(11) 94040-1234', 'R$ 800,00'], [$c['contato_nome'], $c['cnpj'], $c['contato_email'], $c['contato_telefone'], $c['orcamento']], 'campos vazios completados de duas listas; o que existia fica');
    eq(3, count($e['listas']));
    ok($e['preenchidos'] >= 4 && isset($e['clientes'][(string) $id]));
    eq($e, $imp->vasculhar($admin), 'terminada: nao roda de novo sem recomecar');
});
