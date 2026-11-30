<?php

declare(strict_types=1);

// MCP dos agentes do OpenClaw: chave por agente, ferramentas (listar, ler, comecar, perguntar, entregar) e o endereco /mcp.

function pedido_de_teste(Nucleo $n, array $quem, string $agente, string $tipo, int $cliente): int
{
    $valores = [];
    foreach ($n->pedidos->esquema()['agents'][$agente]['forms'][$tipo]['fields'] as $c) {
        if (!empty($c['required']) && !isset($c['required_if'])) {
            $valores[$c['id']] = isset($c['allow_none_option']) ? ['nenhum' => 'x'] : ($c['type'] === 'offer' ? ['sem_oferta' => true] : 'ok');
        }
    }

    return $n->pedidos->criar($quem, ['agente' => $agente, 'tipo' => $tipo, 'cliente_id' => $cliente, 'prioridade' => 'normal', 'prazo' => date('Y-m-d', strtotime('+2 days')), 'campos' => $valores]);
}

function mcp_chamar(Nucleo $n, string $agente, string $ferramenta, array $args = []): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

t('mcp: chave por agente (so admin), guardada como hash, trocar e revogar cortam o acesso', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    lanca(fn () => $n->mcp->gerarChave($ana, 'criativos'), 'administrador');
    lanca(fn () => $n->mcp->gerarChave($admin, 'hacker'), 'inválido');
    $k1 = $n->mcp->gerarChave($admin, 'criativos');
    ok(preg_match('/^rtn_[a-f0-9]{48}$/', $k1) === 1, 'formato da chave');
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM agente_chaves WHERE hash = " . $n->pdo->quote($k1))->fetchColumn(), 'a chave em si nao fica no banco');
    eq('criativos', $n->mcp->autenticar('Bearer ' . $k1));
    eq(null, $n->mcp->autenticar('Bearer rtn_' . str_repeat('0', 48)));
    eq(null, $n->mcp->autenticar($k1), 'sem o Bearer');
    $k2 = $n->mcp->gerarChave($admin, 'criativos');
    eq(null, $n->mcp->autenticar('Bearer ' . $k1), 'chave antiga para de valer');
    eq('criativos', $n->mcp->autenticar('Bearer ' . $k2));
    $info = array_column($n->mcp->chaves(), null, 'agente');
    ok($info['criativos']['ativa'] && $info['criativos']['ultimo_uso'] !== null && !$info['dev_sites']['ativa'], 'situacao das chaves');
    $n->mcp->revogar($admin, 'criativos');
    eq(null, $n->mcp->autenticar('Bearer ' . $k2), 'revogada');
});

t('mcp: o agente so ve os proprios pedidos; comeca, pergunta e entrega para aprovacao', function (): void {
    [$n, , $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA', 'dominio' => 'oficina.com.br']);
    $meu = pedido_de_teste($n, $ana, 'criativos', 'imagem', $cli);
    $outro = pedido_de_teste($n, $ana, 'social_media', 'outro', $cli);
    $init = $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']], 'criativos');
    eq('2025-03-26', $init['result']['protocolVersion']);
    ok(str_contains($init['result']['instructions'], 'nunca invente'), 'regras do dono nas instrucoes');
    eq(null, $n->mcp->mensagem(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], 'criativos'), 'notificacao sem resposta');
    eq(['listar_pedidos', 'ler_pedido', 'comecar_pedido', 'perguntar', 'entregar', 'registrar_pedido_whatsapp'], array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], 'criativos')['result']['tools'], 'name'));
    eq(-32601, $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'resources/list'], 'criativos')['error']['code']);

    $lista = mcp_chamar($n, 'criativos', 'listar_pedidos')['structuredContent'];
    eq([Pedidos::codigo($meu)], array_column($lista['pedidos'], 'pedido'), 'so os pedidos dele');
    $ler = mcp_chamar($n, 'criativos', 'ler_pedido', ['pedido' => Pedidos::codigo($meu)])['structuredContent'];
    eq(['OFICINA', 'oficina.com.br'], [$ler['ficha_cliente']['nome'], $ler['ficha_cliente']['dominio']]);
    ok(mcp_chamar($n, 'criativos', 'ler_pedido', ['pedido' => Pedidos::codigo($outro)])['isError'] ?? false, 'pedido de outro agente: nao encontrado');

    eq('fazendo', mcp_chamar($n, 'criativos', 'comecar_pedido', ['pedido' => (string) $meu])['structuredContent']['status']);
    eq('falta_informacao', mcp_chamar($n, 'criativos', 'perguntar', ['pedido' => Pedidos::codigo($meu), 'pergunta' => 'Qual a cor da logo?'])['structuredContent']['status']);
    ok(mcp_chamar($n, 'criativos', 'entregar', ['pedido' => Pedidos::codigo($meu)])['isError'] ?? false, 'entrega sem resumo e recusada');
    $ent = mcp_chamar($n, 'criativos', 'entregar', ['pedido' => Pedidos::codigo($meu), 'resumo' => 'Arte pronta', 'arquivos' => [['nome' => 'Arte', 'url' => 'https://drive.google.com/x']], 'links' => ['nao-e-link']])['structuredContent'];
    eq(['para_aprovacao', 1], [$ent['status'], $ent['versao']], 'entrega vai para aprovacao (nada vai ao ar sem humano)');
    $p = $n->pedidos->obter($ana, $meu);
    $entrega = end($p['eventos']);
    eq(['Criativos', 'entrega', [['nome' => 'Arte', 'url' => 'https://drive.google.com/x']], []], [$entrega['autor'], $entrega['tipo'], $entrega['dados']['arquivos'], $entrega['dados']['links']]);
});

t('mcp: chave geral do Escritorio ve os pedidos de todos e le, gera, troca e revoga as chaves dos agentes', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $arte = pedido_de_teste($n, $ana, 'criativos', 'imagem', $cli);
    $post = pedido_de_teste($n, $ana, 'social_media', 'outro', $cli);
    $geral = $n->mcp->gerarChave($admin, Mcp::ESCRITORIO);
    eq(Mcp::ESCRITORIO, $n->mcp->autenticar('Bearer ' . $geral));
    eq(Mcp::ESCRITORIO, $n->mcp->chaves()[0]['agente'], 'Escritorio aparece primeiro na tela');
    eq([true, true, true, true, true], array_column($n->mcp->chaves(), 'ativa'), 'a chave geral cria e vincula as dos agentes sozinha');
    $nomes = array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], Mcp::ESCRITORIO)['result']['tools'], 'name');
    ok(in_array('listar_chaves', $nomes, true) && in_array('gerar_chave', $nomes, true) && in_array('revogar_chave', $nomes, true), 'ferramentas de chave');
    ok(!in_array('listar_chaves', array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'criativos')['result']['tools'], 'name'), true), 'agente comum nao ve as de chave');
    ok(mcp_chamar($n, 'criativos', 'listar_chaves')['isError'] ?? false, 'agente comum nao lista chaves');

    eq(2, mcp_chamar($n, Mcp::ESCRITORIO, 'listar_pedidos')['structuredContent']['total'], 've os pedidos de todos');
    eq([Pedidos::codigo($post)], array_column(mcp_chamar($n, Mcp::ESCRITORIO, 'listar_pedidos', ['agente' => 'social_media'])['structuredContent']['pedidos'], 'pedido'));
    mcp_chamar($n, Mcp::ESCRITORIO, 'comecar_pedido', ['pedido' => Pedidos::codigo($arte)]);
    $p = $n->pedidos->obter($ana, $arte);
    eq(['fazendo', 'Criativos (pelo Escritório)'], [$p['status'], end($p['eventos'])['autor']]);

    $nova = mcp_chamar($n, Mcp::ESCRITORIO, 'gerar_chave', ['agente' => 'dev_sites'])['structuredContent']['chave'];
    eq('dev_sites', $n->mcp->autenticar('Bearer ' . $nova));
    $lista = array_column(mcp_chamar($n, Mcp::ESCRITORIO, 'listar_chaves')['structuredContent']['chaves'], null, 'agente');
    eq($nova, $lista['dev_sites']['chave'], 'le a chave ativa por extenso');
    eq('criativos', $n->mcp->autenticar('Bearer ' . $lista['criativos']['chave']), 'a chave criada sozinha funciona');
    ok(!isset($lista[Mcp::ESCRITORIO]), 'a chave geral nao aparece na lista');
    ok(mcp_chamar($n, Mcp::ESCRITORIO, 'gerar_chave', ['agente' => Mcp::ESCRITORIO])['isError'] ?? false, 'nao troca a propria chave geral pelo MCP');
    mcp_chamar($n, Mcp::ESCRITORIO, 'revogar_chave', ['agente' => 'dev_sites']);
    eq(null, $n->mcp->autenticar('Bearer ' . $nova), 'revogada pelo Escritorio');
});

t('mcp: pedido do WhatsApp entra na aba Agentes e conta na fila, aprovacao e entregues', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $r = mcp_chamar($n, 'criativos', 'registrar_pedido_whatsapp', ['pedido' => 'Arte do Black Friday', 'cliente' => 'oficina', 'solicitante' => 'Ana']);
    $p = $n->pedidos->obter($admin, (int) substr($r['structuredContent']['pedido'], 4));
    eq(['whatsapp', 'criativos', 'a_fazer', 'OFICINA', (int) $ana['id'], (int) $ana['id']], [$p['origem'], $p['agente'], $p['status'], $p['cliente_nome'], (int) $p['solicitante_id'], (int) $p['aprovador_id']], 'cliente e quem pediu vinculados pelo nome');
    eq('Arte do Black Friday', $p['campos']['descricao']);
    // antigo, ja entregue, por alguem de fora; cliente que nao existe fica so com o nome (nunca inventar)
    $r2 = mcp_chamar($n, Mcp::ESCRITORIO, 'registrar_pedido_whatsapp', ['agente' => 'criativos', 'pedido' => 'Post de natal', 'cliente' => 'Loja Nova', 'solicitante' => 'João (cliente)', 'status' => 'concluido', 'quando' => '2026-11-10']);
    $p2 = $n->pedidos->obter($admin, (int) substr($r2['structuredContent']['pedido'], 4));
    eq([null, 'Loja Nova', 'João (cliente)', 'concluido', '2026-11-10'], [$p2['cliente_id'], $p2['cliente_nome'], $p2['solicitante_nome'], $p2['status'], substr($p2['criado_em'], 0, 10)]);
    ok(mcp_chamar($n, Mcp::ESCRITORIO, 'registrar_pedido_whatsapp', ['pedido' => 'x'])['isError'] ?? false, 'Escritorio precisa dizer o agente');
    ok(mcp_chamar($n, 'criativos', 'registrar_pedido_whatsapp', ['pedido' => ''])['isError'] ?? false, 'sem descricao e recusado');
    mcp_chamar($n, 'criativos', 'registrar_pedido_whatsapp', ['pedido' => 'Story', 'status' => 'para_aprovacao']);
    eq(['fila' => 1, 'fazendo' => 0, 'aprovar' => 1, 'concluidos' => 1], $n->pedidos->resumoAgentes($admin)['criativos'], 'numeros do cartao contam o WhatsApp');
});

t('historico: filtra por situacao (fila, aprovacao, entregues) e por origem (Rotina ou WhatsApp)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    pedido_de_teste($n, $ana, 'criativos', 'imagem', $cli);
    mcp_chamar($n, 'criativos', 'registrar_pedido_whatsapp', ['pedido' => 'Story', 'status' => 'concluido']);
    mcp_chamar($n, 'criativos', 'registrar_pedido_whatsapp', ['pedido' => 'Arte', 'status' => 'para_aprovacao']);
    eq(1, count($n->pedidos->listar($admin, ['grupo' => 'fila'])));
    eq(1, count($n->pedidos->listar($admin, ['grupo' => 'aprovar'])));
    eq(1, count($n->pedidos->listar($admin, ['grupo' => 'entregues'])));
    eq(2, count($n->pedidos->listar($admin, ['origem' => 'whatsapp'])));
    eq(1, count($n->pedidos->listar($admin, ['origem' => 'rotina'])));
    eq(1, count($n->pedidos->listar($admin, ['origem' => 'whatsapp', 'grupo' => 'entregues'])));
    eq(3, count($n->pedidos->listar($admin, ['grupo' => 'qualquer'])), 'grupo desconhecido nao filtra');
});
