<?php

declare(strict_types=1);

// Vincular um pedido ao cliente certo (16/12/2026): pedidos do WhatsApp cujo nome do cliente não bateu com o
// cadastro ficavam sem cliente e sem gestor para aprovar.

function vinc_mcp(Nucleo $n, string $ferramenta, array $args, string $agente = Mcp::ESCRITORIO): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

t('vincular cliente: pedido sem cliente passa a ter o cliente e o gestor dele decide', function (): void {
    [$n, , $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'R&R AUTO MECANICA']);
    $cod = vinc_mcp($n, 'registrar_pedido_whatsapp', ['agente' => 'criativos', 'pedido' => 'Arte', 'cliente' => 'R&R Auto Mecânica Ltda', 'status' => 'para_aprovacao'])['structuredContent']['pedido'];
    $r = vinc_mcp($n, 'vincular_cliente_pedido', ['pedido' => $cod, 'cliente_id' => $cli]);
    ok(empty($r['isError']), json_encode($r));
    $p = $n->pedidos->obter($ana, (int) substr($cod, 4));
    eq([$cli, 'R&R AUTO MECANICA'], [(int) $p['cliente_id'], $p['cliente_nome']]);
    ok(Pedidos::podeDecidir($ana, $p));
    $ev = end($p['eventos']);
    ok(str_contains($ev['texto'], 'R&R AUTO MECANICA'), 'fica na linha do tempo: ' . $ev['texto']);
});

t('vincular cliente: pedido que já tem OUTRO cliente não troca sem substituir; cliente inexistente dá erro', function (): void {
    [$n, , $ana] = nucleo_teste();
    $a = $n->clientes->criar($ana, ['nome' => 'OFICINA A']);
    $b = $n->clientes->criar($ana, ['nome' => 'OFICINA B']);
    $cod = vinc_mcp($n, 'registrar_pedido_whatsapp', ['agente' => 'criativos', 'pedido' => 'Arte', 'cliente' => 'OFICINA A'])['structuredContent']['pedido'];
    $r = vinc_mcp($n, 'vincular_cliente_pedido', ['pedido' => $cod, 'cliente_id' => $b]);
    ok(!empty($r['isError']) && str_contains($r['content'][0]['text'], 'substituir'), json_encode($r));
    ok(empty(vinc_mcp($n, 'vincular_cliente_pedido', ['pedido' => $cod, 'cliente_id' => $b, 'substituir' => true])['isError']));
    ok(!empty(vinc_mcp($n, 'vincular_cliente_pedido', ['pedido' => $cod, 'cliente_id' => 99999])['isError']));
    eq($b, (int) $n->pedidos->obter($ana, (int) substr($cod, 4))['cliente_id']);
    unset($a);
});

t('vincular cliente: só a chave geral do escritório tem a ferramenta', function (): void {
    [$n] = nucleo_teste();
    $r = vinc_mcp($n, 'vincular_cliente_pedido', ['pedido' => 'PED-000001', 'cliente_id' => 1], 'criativos');
    ok(!empty($r['isError']) || isset($r['error']), json_encode($r));
});

t('vincular cliente: no registro do WhatsApp, nome sem acento ou com caixa diferente já vincula', function (): void {
    [$n, , $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'LLEGO MECANICA AUTOMOTIVA']);
    $cod = vinc_mcp($n, 'registrar_pedido_whatsapp', ['agente' => 'criativos', 'pedido' => 'Arte', 'cliente' => 'LLEGO Mecânica Automotiva'])['structuredContent']['pedido'];
    eq($cli, (int) $n->pedidos->obter($ana, (int) substr($cod, 4))['cliente_id']);
});
