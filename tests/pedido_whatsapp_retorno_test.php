<?php

declare(strict_types=1);

// Retorno do gestor pelo WhatsApp num pedido que já existe (16/12/2026): resposta, ajuste e complemento
// chegam ao pedido pela ferramenta atualizar_pedido_whatsapp (chave geral, usada pelo Diretor).

function retorno_mcp(Nucleo $n, string $agente, string $ferramenta, array $args = []): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

function retorno_pedido(Nucleo $n, string $status): string
{
    $r = retorno_mcp($n, Mcp::ESCRITORIO, 'registrar_pedido_whatsapp', ['agente' => 'criativos', 'pedido' => 'Arte da semana', 'solicitante' => 'Ana', 'status' => $status === 'falta_informacao' ? 'fazendo' : $status]);
    $cod = $r['structuredContent']['pedido'];
    if ($status === 'falta_informacao') {
        $n->pedidos->agentePerguntar((int) substr($cod, 4), 'Qual é o WhatsApp dos botões?', 'Criativos');
    }

    return $cod;
}

function retorno_ultimo_evento(Nucleo $n, array $admin, string $cod): array
{
    $p = $n->pedidos->obter($admin, (int) substr($cod, 4));
    $ev = $p['eventos'] ?? $p['linha_do_tempo'] ?? [];

    return [$p['status'], end($ev)];
}

t('retorno whatsapp: resposta tira o pedido de "falta informação" e volta para a fila, com o nome de quem respondeu', function (): void {
    [$n, $admin] = nucleo_teste();
    $cod = retorno_pedido($n, 'falta_informacao');
    $r = retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', ['pedido' => $cod, 'acao' => 'resposta', 'texto' => 'É o (18) 99999-0000', 'quem' => 'Ana']);
    ok(empty($r['isError']), json_encode($r));
    eq(['a_fazer', 'resposta'], [$r['structuredContent']['status'], $r['structuredContent']['registrado']]);
    [$status, $ev] = retorno_ultimo_evento($n, $admin, $cod);
    eq(['a_fazer', 'resposta', 'É o (18) 99999-0000'], [$status, $ev['tipo'], $ev['texto']]);
    ok(str_contains($ev['autor'], 'Ana') && str_contains($ev['autor'], 'WhatsApp'), 'autor: ' . $ev['autor']);
});

t('retorno whatsapp: ajuste depois da entrega (ou de concluído) volta o pedido para "Ajuste"', function (): void {
    [$n, $admin] = nucleo_teste();
    foreach (['para_aprovacao', 'concluido'] as $st) {
        $cod = retorno_pedido($n, $st);
        $r = retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', ['pedido' => $cod, 'acao' => 'ajuste', 'texto' => 'Faltou a legenda', 'quem' => 'Ana']);
        ok(empty($r['isError']), json_encode($r));
        [$status, $ev] = retorno_ultimo_evento($n, $admin, $cod);
        eq(['ajuste', 'ajuste', 'Faltou a legenda'], [$status, $ev['tipo'], $ev['texto']], $st);
    }
});

t('retorno whatsapp: complemento entra na linha do tempo; em "falta informação" também destrava', function (): void {
    [$n, $admin] = nucleo_teste();
    $cod = retorno_pedido($n, 'a_fazer');
    retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', ['pedido' => $cod, 'acao' => 'complemento', 'texto' => 'Link do Drive: https://drive.google.com/x', 'quem' => 'Ana']);
    [$status, $ev] = retorno_ultimo_evento($n, $admin, $cod);
    eq(['a_fazer', 'comentario'], [$status, $ev['tipo']]);
    $cod2 = retorno_pedido($n, 'falta_informacao');
    retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', ['pedido' => $cod2, 'acao' => 'complemento', 'texto' => 'Fotos no Drive', 'quem' => 'Ana']);
    eq('a_fazer', retorno_ultimo_evento($n, $admin, $cod2)[0]);
});

t('retorno whatsapp: recusas claras (resposta sem pergunta, ajuste antes da entrega, complemento na aprovação, sem texto, agente)', function (): void {
    [$n] = nucleo_teste();
    $aFazer = retorno_pedido($n, 'a_fazer');
    $erro = fn (array $a): string => (string) (retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', $a + ['quem' => 'Ana'])['content'][0]['text'] ?? '');
    ok(str_contains($erro(['pedido' => $aFazer, 'acao' => 'resposta', 'texto' => 'x']), 'não está esperando resposta'));
    ok(str_contains($erro(['pedido' => retorno_pedido($n, 'fazendo'), 'acao' => 'ajuste', 'texto' => 'x']), 'complemento'));
    ok(str_contains($erro(['pedido' => retorno_pedido($n, 'para_aprovacao'), 'acao' => 'complemento', 'texto' => 'x']), 'ajuste'));
    ok(str_contains($erro(['pedido' => retorno_pedido($n, 'a_fazer'), 'acao' => 'complemento', 'texto' => ' ']), 'Escreva'));
    ok(str_contains($erro(['pedido' => 'PED-999999', 'acao' => 'resposta', 'texto' => 'x']), 'não encontrado'));
    ok(retorno_mcp($n, 'criativos', 'atualizar_pedido_whatsapp', ['pedido' => $aFazer, 'acao' => 'resposta', 'texto' => 'x', 'quem' => 'Ana'])['isError'] ?? false, 'só a chave geral');
});

t('retorno whatsapp: prioridade muda no pedido, sobe na fila e fica na linha do tempo (29/12/2026)', function (): void {
    [$n, $admin] = nucleo_teste();
    $a = retorno_pedido($n, 'a_fazer');
    $b = retorno_pedido($n, 'a_fazer');
    $muda = fn (string $cod, array $x = []): array => retorno_mcp($n, Mcp::ESCRITORIO, 'atualizar_pedido_whatsapp', $x + ['pedido' => $cod, 'acao' => 'prioridade', 'prioridade' => 'urgente', 'texto' => 'Prioridade máxima', 'quem' => 'Ana']);
    $r = $muda($a);
    ok(empty($r['isError']), json_encode($r));
    eq(['a_fazer', 'prioridade'], [$r['structuredContent']['status'], $r['structuredContent']['registrado']]);
    [, $ev] = retorno_ultimo_evento($n, $admin, $a);
    ok(str_contains($ev['texto'], 'Normal') && str_contains($ev['texto'], 'Urgente') && str_contains($ev['autor'], 'Ana'), $ev['texto']);
    $lista = $n->pedidos->listar($admin, ['abertos' => 1]);
    eq([(int) substr($a, 4), 'urgente'], [(int) $lista[0]['id'], $lista[0]['prioridade']], 'o urgente vem antes do ' . $b);

    ok(!empty($muda($b, ['prioridade' => 'máxima'])['isError']), 'prioridade fora da lista é recusada');
    $entregue = retorno_pedido($n, 'para_aprovacao');
    ok(str_contains((string) $muda($entregue)['content'][0]['text'], 'já foi entregue'));
});
