<?php

declare(strict_types=1);

// Aprovar / pedir ajuste pelo gestor do cliente (pedido do dono 16/12/2026): pedidos que chegam pelo WhatsApp
// muitas vezes ficam sem aprovador (o nome de quem pediu não bate com o cadastro), e aí só o admin via os botões.

function decide_whatsapp(Nucleo $n, array $d): int
{
    $r = $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'registrar_pedido_whatsapp', 'arguments' => $d + ['agente' => 'criativos', 'pedido' => 'Arte da semana', 'status' => 'para_aprovacao']]], Mcp::ESCRITORIO)['result'];
    ok(empty($r['isError']), json_encode($r));

    return (int) substr($r['structuredContent']['pedido'], 4);
}

t('gestor decide: o gestor do cliente aprova pedido do WhatsApp que ficou sem aprovador', function (): void {
    [$n, , $ana, $beto] = nucleo_teste();
    $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $id = decide_whatsapp($n, ['cliente' => 'OFICINA', 'solicitante' => 'Fulano de Fora']);
    $p = $n->pedidos->obter($ana, $id);
    ok(Pedidos::podeDecidir($ana, $p), 'gestor do cliente pode decidir');
    ok(!Pedidos::podeDecidir($beto, $p), 'outro gestor não');
    $n->pedidos->decidir($ana, $id, 'aprovar');
    eq('concluido', $n->pedidos->obter($ana, $id)['status']);
});

t('gestor decide: o gestor do cliente pede ajuste; outro gestor não consegue', function (): void {
    [$n, , $ana, $beto] = nucleo_teste();
    $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $id = decide_whatsapp($n, ['cliente' => 'OFICINA']);
    lanca(fn () => $n->pedidos->decidir($beto, $id, 'ajuste', 'Trocar a foto'));
    $n->pedidos->decidir($ana, $id, 'ajuste', 'Trocar a foto');
    eq('ajuste', $n->pedidos->obter($ana, $id)['status']);
});

t('gestor decide: a lista do organizador já diz quem é o gestor do cliente', function (): void {
    [$n, , $ana] = nucleo_teste();
    $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $id = decide_whatsapp($n, ['cliente' => 'OFICINA']);
    $p = array_values(array_filter($n->pedidos->listar($ana), static fn (array $x): bool => $x['id'] === $id))[0];
    ok(Pedidos::podeDecidir($ana, $p), 'pelo listar também');
});

t('gestor decide: nome do WhatsApp "Gestora Victoria" acha "Victória" e ela vira quem aprova', function (): void {
    [$n, $admin] = nucleo_teste();
    $vic = $n->auth->buscar($n->auth->criar('Victória', 'vic@exemplo.com', 'senhaforte1', 'gestor'));
    $id = decide_whatsapp($n, ['solicitante' => 'Gestora Victoria']);
    $p = $n->pedidos->obter($admin, $id);
    eq((int) $vic['id'], (int) $p['aprovador_id']);
    ok(Pedidos::podeDecidir($vic, $p));
});

t('gestor decide: primeiro nome igual de duas pessoas não vincula ninguém (nunca adivinhar)', function (): void {
    [$n, $admin] = nucleo_teste();
    $n->auth->criar('Luiz Felipe', 'lf@exemplo.com', 'senhaforte1', 'gestor');
    $n->auth->criar('Luiz Souza', 'ls@exemplo.com', 'senhaforte1', 'gestor');
    $id = decide_whatsapp($n, ['solicitante' => 'Luiz']);
    eq(null, $n->pedidos->obter($admin, $id)['aprovador_id']);
    $id2 = decide_whatsapp($n, ['solicitante' => 'Luiz Felipe']);
    ok($n->pedidos->obter($admin, $id2)['aprovador_id'] !== null, 'nome inteiro vincula');
});
