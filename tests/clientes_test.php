<?php

declare(strict_types=1);

// Clientes: cada gestor ve e mexe so nos seus; admin ve todos.

function cenario_clientes(): array
{
    $pdo = banco_teste();
    $auth = new Auth($pdo);
    $admin = $auth->buscar($auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $ana = $auth->buscar($auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $beto = $auth->buscar($auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor'));

    return [new Clientes($pdo), $admin, $ana, $beto];
}

t('cria cliente do proprio gestor com dias e turno', function (): void {
    [$c, , $ana] = cenario_clientes();
    $id = $c->criar($ana, ['nome' => '  Bill Borracha ', 'descricao' => 'Revisar campanhas', 'dias' => ['segunda', 'quarta'], 'turno' => 'tarde']);
    $cli = $c->buscar($ana, $id);
    eq('Bill Borracha', $cli['nome'], 'nome sem espacos nas pontas');
    eq(['segunda', 'quarta'], $cli['dias']);
    eq('tarde', $cli['turno']);
    eq('ativo', $cli['status'], 'status padrao');
    eq($ana['id'], $cli['gestor_id']);
});

t('valida nome, dias, turno e status', function (): void {
    [$c, , $ana] = cenario_clientes();
    lanca(fn () => $c->criar($ana, ['nome' => '']), 'nome');
    lanca(fn () => $c->criar($ana, ['nome' => 'X', 'dias' => ['domingo']]), 'dia');
    lanca(fn () => $c->criar($ana, ['nome' => 'X', 'turno' => 'noite']), 'turno');
    lanca(fn () => $c->criar($ana, ['nome' => 'X', 'status' => 'ok']), 'status');
    lanca(fn () => $c->criar($ana, ['nome' => 'X', 'link' => 'javascript:alert(1)']), 'link');
});

t('dias repetidos e fora de ordem viram lista unica na ordem da semana', function (): void {
    [$c, , $ana] = cenario_clientes();
    $id = $c->criar($ana, ['nome' => 'X', 'dias' => ['sexta', 'segunda', 'sexta']]);
    eq(['segunda', 'sexta'], $c->buscar($ana, $id)['dias']);
});

t('gestor so lista e abre os proprios clientes', function (): void {
    [$c, , $ana, $beto] = cenario_clientes();
    $a = $c->criar($ana, ['nome' => 'Do Ana']);
    $b = $c->criar($beto, ['nome' => 'Do Beto']);
    eq(['Do Ana'], array_column($c->listar($ana), 'nome'));
    eq(['Do Beto'], array_column($c->listar($beto), 'nome'));
    lanca(fn () => $c->buscar($ana, $b), 'não encontrado');
    lanca(fn () => $c->atualizar($ana, $b, ['nome' => 'Invadido']), 'não encontrado');
    lanca(fn () => $c->excluir($ana, $b), 'não encontrado');
    eq('Do Beto', $c->buscar($beto, $b)['nome'], 'nada mudou');
});

t('admin ve todos, filtra por gestor e pode criar para um gestor', function (): void {
    [$c, $admin, $ana, $beto] = cenario_clientes();
    $c->criar($ana, ['nome' => 'A']);
    $c->criar($beto, ['nome' => 'B']);
    $id = $c->criar($admin, ['nome' => 'C', 'gestor_id' => $beto['id']]);
    eq(3, count($c->listar($admin)));
    eq(['B', 'C'], array_column($c->listar($admin, $beto['id']), 'nome'));
    eq($beto['id'], $c->buscar($admin, $id)['gestor_id']);
    lanca(fn () => $c->criar($admin, ['nome' => 'D', 'gestor_id' => 9999]), 'responsável');
});

t('gestor nao consegue criar cliente em nome de outro', function (): void {
    [$c, , $ana, $beto] = cenario_clientes();
    $id = $c->criar($ana, ['nome' => 'X', 'gestor_id' => $beto['id']]);
    eq($ana['id'], $c->buscar($ana, $id)['gestor_id'], 'gestor_id enviado e ignorado');
});

t('atualiza e exclui', function (): void {
    [$c, , $ana] = cenario_clientes();
    $id = $c->criar($ana, ['nome' => 'X', 'dias' => ['segunda']]);
    $c->atualizar($ana, $id, ['nome' => 'Y', 'dias' => ['terca', 'quinta'], 'status' => 'churn', 'link' => 'https://exemplo.com/cliente']);
    $cli = $c->buscar($ana, $id);
    eq('Y', $cli['nome']);
    eq(['terca', 'quinta'], $cli['dias']);
    eq('churn', $cli['status']);
    eq('https://exemplo.com/cliente', $cli['link']);
    $c->excluir($ana, $id);
    eq([], $c->listar($ana));
});

t('ficha: CNPJ (14 numeros, guardado formatado), cidade e estado', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'X', 'cnpj' => '12345678000199', 'cidade' => 'Santos', 'estado' => 'sp']);
    $c = $n->clientes->buscar($ana, $id);
    eq(['12.345.678/0001-99', 'Santos', 'SP'], [$c['cnpj'], $c['cidade'], $c['estado']]);
    $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'cnpj' => '', 'estado' => 'RJ']);
    $c = $n->clientes->buscar($ana, $id);
    eq(['', 'Santos', 'RJ'], [$c['cnpj'], $c['cidade'], $c['estado']]);
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'cnpj' => '123']), '14 números');
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'estado' => 'XX']), 'estado');
});

t('ficha: entregavel e uma etiqueta da lista; o admin edita a lista e quem tinha a excluida fica sem', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $lista = $n->clientes->entregaveis();
    eq(['Completo', 'Tráfego'], array_slice(array_column($lista, 'nome'), 0, 2), 'lista inicial igual ao ClickUp');
    $id = $n->clientes->criar($ana, ['nome' => 'X', 'entregaveis' => 'trafego']);
    eq('trafego', $n->clientes->buscar($ana, $id)['entregaveis']);
    $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'cidade' => 'Santos']);
    eq('trafego', $n->clientes->buscar($ana, $id)['entregaveis'], 'salvar outro campo nao apaga');
    lanca(fn () => $n->clientes->criar($ana, ['nome' => 'Y', 'entregaveis' => 'inventado']), 'da lista');
    lanca(fn () => $n->clientes->salvarEntregaveis($ana, $lista), 'administrador');
    $nova = $n->clientes->salvarEntregaveis($admin, [['id' => 'trafego', 'nome' => 'Tráfego Pago', 'cor' => '#2ecc71'], ['nome' => 'Novo 🚀', 'cor' => '#f5c400']]);
    eq(['Tráfego Pago', 'Novo 🚀'], array_column($nova, 'nome'), 'renomeia, cria e tira os demais');
    eq('trafego', $nova[0]['id'], 'mantem o id ao renomear');
    eq('trafego', $n->clientes->buscar($ana, $id)['entregaveis']);
    $n->clientes->salvarEntregaveis($admin, [$nova[1]]);
    eq('', $n->clientes->buscar($ana, $id)['entregaveis'], 'etiqueta excluida: cliente fica sem');
    lanca(fn () => $n->clientes->salvarEntregaveis($admin, [['nome' => 'X', 'cor' => '#123456']]), 'cores');
});

t('ficha: dados para os agentes (IDs Meta e Google, WhatsApp, dominio, logo...) validados e salvos', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'X', 'meta_conta_id' => 'act_123456789', 'google_ads_id' => '123-456-7890', 'whatsapp_comercial' => '(18) 99999-0000', 'dominio' => 'site.com.br', 'logo' => 'https://drive.google.com/x', 'cores' => 'preto e lima']);
    $c = $n->clientes->buscar($ana, $id);
    eq(['act_123456789', '123-456-7890', '(18) 99999-0000', 'site.com.br', 'preto e lima'], [$c['meta_conta_id'], $c['google_ads_id'], $c['whatsapp_comercial'], $c['dominio'], $c['cores']]);
    $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'cidade' => 'Santos']);
    eq('act_123456789', $n->clientes->buscar($ana, $id)['meta_conta_id'], 'salvar outro campo nao apaga');
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'google_ads_id' => '12']), 'Google Ads');
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'whatsapp_comercial' => '999']), 'DDD');
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'X', 'logo' => 'javascript:x']), 'logo');
});

t('visualizacao da aba Clientes salva por conta: Quadro/Lista, colunas e grupos da Lista recolhidos', function (): void {
    [$c, $admin, $ana, $beto] = cenario_clientes();
    eq(['vista' => 'quadro', 'recolhidas' => [], 'lista_recolhidas' => []], $c->visualizacao($ana));
    $c->salvarVisualizacao($ana, ['vista' => 'lista']);
    $c->salvarVisualizacao($ana, ['recolhidas' => ['novo', 'alerta', 'nao_existe']]);
    $c->salvarVisualizacao($ana, ['lista_recolhidas' => ['churn', 'nao_existe']]);
    eq(['vista' => 'lista', 'recolhidas' => ['novo', 'alerta'], 'lista_recolhidas' => ['churn']], $c->visualizacao($ana), 'guarda tudo e ignora coluna que nao existe');
    eq(['vista' => 'quadro', 'recolhidas' => [], 'lista_recolhidas' => []], $c->visualizacao($beto), 'cada conta tem a sua');
    $c->salvarVisualizacao($ana, ['recolhidas' => [], 'lista_recolhidas' => '']);
    eq([[], []], [$c->visualizacao($ana)['recolhidas'], $c->visualizacao($ana)['lista_recolhidas']]);
});

t('cliente sem responsavel: admin escolhe "Sem responsavel" na ficha; fica fora da lista dos gestores; volta a ter gestor quando escolhido', function (): void {
    [$c, $admin, $ana] = cenario_clientes();
    $id = $c->criar($ana, ['nome' => 'OFICINA', 'dias' => ['segunda']]);
    $c->atualizar($admin, $id, ['nome' => 'OFICINA', 'gestor_id' => '']);
    eq(0, $c->buscar($admin, $id)['gestor_id']);
    eq([], array_column($c->listar($ana), 'id'), 'a Ana nao ve mais');
    $c->atualizar($admin, $id, ['nome' => 'OFICINA DO ZE']);
    eq(0, $c->buscar($admin, $id)['gestor_id'], 'salvar sem mexer no responsavel continua sem responsavel');
    $c->atualizar($admin, $id, ['nome' => 'OFICINA', 'gestor_id' => (string) $ana['id']]);
    eq((int) $ana['id'], $c->buscar($admin, $id)['gestor_id']);
});

t('colunas: admin edita nome e cor de coluna fixa ou criada; nome repetido e cor invalida sao recusados', function (): void {
    [$c, $admin, $ana] = cenario_clientes();
    lanca(fn () => $c->editarSituacao($ana, 'ativo', ['nome' => 'X']), 'administrador');
    $l = array_column($c->editarSituacao($admin, 'ativo', ['nome' => 'Em dia', 'cor' => '#00FF88']), null, 'id');
    eq(['Em dia', '#00ff88'], [$l['ativo']['nome'], $l['ativo']['cor']]);
    lanca(fn () => $c->editarSituacao($admin, 'churn', ['nome' => 'em dia']), 'Já existe');
    lanca(fn () => $c->editarSituacao($admin, 'churn', ['cor' => 'vermelho']), 'cor');
    lanca(fn () => $c->editarSituacao($admin, 'nao_existe', ['nome' => 'Y']), 'não encontrada');
    $criada = end($c->criarSituacao($admin, 'Onboarding'))['id'] ?? '';
    $l = $c->criarSituacao($admin, 'Extra');
    $id = $l[count($l) - 2]['id'];
    eq('Recuperação', array_column($c->editarSituacao($admin, $id, ['nome' => 'Recuperação']), 'nome', 'id')[$id]);
});

t('clientes sem dia vao para os dias mais vazios do gestor deles; sem responsavel e quem ja tem dia ficam como estao', function (): void {
    [$c, $admin, $ana, $beto] = cenario_clientes();
    $c->criar($ana, ['nome' => 'A1', 'dias' => ['segunda', 'terca']]);
    $c->criar($ana, ['nome' => 'A2', 'dias' => ['segunda', 'quarta', 'quinta']]);
    $x = $c->criar($ana, ['nome' => 'X sem dia']);
    $y = $c->criar($ana, ['nome' => 'Y sem dia']);
    $z = $c->criar($ana, ['nome' => 'Z sem dia']);
    $novo = $c->criar($ana, ['nome' => 'Novo sem dia', 'status' => 'novo']);
    $b = $c->criar($beto, ['nome' => 'B sem dia']);
    $sem = $c->criar($admin, ['nome' => 'Sem resp']);
    $c->atualizar($admin, $sem, ['gestor_id' => '']);
    $p = $c->previaDiasQueFaltam();
    eq(4, $p['total']);
    eq(1, $p['sem_responsavel']);
    eq(['X sem dia' => 'sexta', 'Y sem dia' => 'terca', 'Z sem dia' => 'quarta'], array_column($p['gestores'][(int) $ana['id']]['novos'], 'dia', 'nome'), 'o dia mais vazio primeiro');
    lanca(fn () => $c->distribuirDiasQueFaltam($ana), 'administrador');
    eq(4, $c->distribuirDiasQueFaltam($admin));
    eq(['sexta'], $c->buscar($admin, $x)['dias']);
    eq(['segunda'], $c->buscar($admin, $b)['dias']);
    eq([], $c->buscar($admin, $novo)['dias'], 'Novo nao entra na rotina');
    eq([], $c->buscar($admin, $sem)['dias']);
    eq(0, $c->previaDiasQueFaltam()['total']);
});

t('ficha aceita o jeito que a pessoa escreve (31/12/2026): ACT_ e espaços na conta Meta, Google Ads sem traço, logo sem https', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'Postel', 'meta_conta_id' => ' ACT_123 456 789 ', 'google_ads_id' => '123 456 7890', 'logo' => 'drive.google.com/pasta/x']);
    $c = $n->clientes->buscar($ana, $id);
    eq(['act_123456789', '123-456-7890', 'https://drive.google.com/pasta/x'], [$c['meta_conta_id'], $c['google_ads_id'], $c['logo']]);
    lanca(fn () => $n->clientes->atualizar($ana, $id, ['nome' => 'Postel', 'logo' => 'javascript:alert(1)']), 'logo');
});
