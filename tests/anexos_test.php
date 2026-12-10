<?php

declare(strict_types=1);

// Arquivos do Drive no cartão da aba Agentes (pedido do dono 10/12/2026): miniatura no cartão, player e Baixar no pedido.

function anexos_pedido(Nucleo $n, array $ana): int
{
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $valores = [];
    foreach ($n->pedidos->esquema()['agents']['criativos']['forms']['outro']['fields'] as $c) {
        if (!empty($c['required']) && !isset($c['required_if'])) {
            $valores[$c['id']] = isset($c['allow_none_option']) ? ['nenhum' => 'x'] : 'ok';
        }
    }

    return $n->pedidos->criar($ana, ['agente' => 'criativos', 'tipo' => 'outro', 'cliente_id' => $cli, 'prazo' => date('Y-m-d', strtotime('+1 day')), 'campos' => $valores]);
}

t('anexos: midia reconhece arquivo do Drive pelo link e o tipo pela extensão', function (): void {
    $v = Pedidos::midia(['nome' => 'reels-01.mp4', 'url' => 'https://drive.google.com/file/d/1z_vxfXC5LUdf4qlG6nJ7BiLLfNZeplCr/view?usp=drivesdk']);
    eq(['1z_vxfXC5LUdf4qlG6nJ7BiLLfNZeplCr', 'video'], [$v['id'], $v['tipo']]);
    eq('https://drive.google.com/file/d/1z_vxfXC5LUdf4qlG6nJ7BiLLfNZeplCr/preview', $v['player']);
    eq('https://drive.google.com/uc?export=download&id=1z_vxfXC5LUdf4qlG6nJ7BiLLfNZeplCr', $v['baixar']);
    eq('imagem', Pedidos::midia(['nome' => 'Arte 01.PNG', 'url' => 'https://drive.google.com/open?id=1YG90bCcNR9zYwCR5pEsIXGT8yNxXcUk7'])['tipo']);
    eq('arquivo', Pedidos::midia(['nome' => 'legendas.md', 'url' => 'https://docs.google.com/document/d/1J_kQHdf5qrpIvg1WKuWLxUCgL8UdfA5I/edit'])['tipo']);
    eq(null, Pedidos::midia(['nome' => 'pasta', 'url' => 'https://drive.google.com/drive/folders/12wJxf9JT7fPY1YSrNe-n9zBxkFGN1dqz']), 'pasta não vira miniatura');
    eq(null, Pedidos::midia(['nome' => 'a.png', 'url' => 'https://x.com/file/d/1YG90bCcNR9zYwCR5pEsIXGT8yNxXcUk7']), 'só Google Drive');
    eq(null, Pedidos::midia(['nome' => 'a.png', 'url' => 'https://drive.google.com/file/d/abc"onerror=x/view']), 'id estranho');
});

t('anexos: anexar soma à entrega atual sem mudar versão nem status; nova entrega recomeça a lista', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = anexos_pedido($n, $ana);
    $img = ['nome' => 'arte.png', 'url' => 'https://drive.google.com/file/d/AAAAAAAAAAAA1/view'];
    $vid = ['nome' => 'reels.mp4', 'url' => 'https://drive.google.com/file/d/BBBBBBBBBBBB2/view'];
    $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto', 'arquivos' => [$img]], 'Agente Criativos');
    eq(1, $n->pedidos->agenteAnexar($id, [$vid, 'javascript:alert(1)'], 'Agente Criativos'));
    $p = $n->pedidos->obter($ana, $id);
    eq(['para_aprovacao', 1], [$p['status'], (int) $p['versao']]);
    eq(['AAAAAAAAAAAA1', 'BBBBBBBBBBBB2'], array_column($n->pedidos->midiasDosPedidos([$id])[$id], 'id'));
    lanca(fn () => $n->pedidos->agenteAnexar($id, ['nada'], 'Agente Criativos'), 'pelo menos um arquivo');
    $n->pedidos->agenteEntregar($id, ['resumo' => 'v2', 'arquivos' => [['nome' => 'arte-v2.png', 'url' => 'https://drive.google.com/file/d/CCCCCCCCCCCC3/view']]], 'Agente Criativos');
    eq(['CCCCCCCCCCCC3'], array_column($n->pedidos->midiasDosPedidos([$id])[$id], 'id'), 'a v2 substitui a v1 no cartão');
    eq([], $n->pedidos->midiasDosPedidos([]));
});

t('anexos: o organizador leva as mídias e o MCP tem anexar_arquivos (dono do pedido ou chave geral)', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = anexos_pedido($n, $ana);
    $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto'], 'Agente Criativos');
    $chama = fn (string $agente, array $a): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'anexar_arquivos', 'arguments' => $a]], $agente)['result'];
    $r = $chama('escritorio', ['pedido' => 'PED-' . $id, 'arquivos' => [['nome' => 'reels.mp4', 'url' => 'https://drive.google.com/file/d/BBBBBBBBBBBB2/view']]]);
    eq(false, !empty($r['isError']), json_encode($r));
    eq(true, !empty($chama('social_media', ['pedido' => (string) $id, 'arquivos' => [['url' => 'https://drive.google.com/file/d/BBBBBBBBBBBB2/view']]])['isError']), 'outro agente não anexa');
    $org = $n->pedidos->organizador($ana, ['setor' => 'criativos'], new DateTimeImmutable());
    eq(['video'], array_column($org['colunas']['aprovar'][0]['midias'], 'tipo'));
    $lista = array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'criativos')['result']['tools'], 'name');
    ok(in_array('anexar_arquivos', $lista, true), 'aparece para o agente');
});

t('anexos: o cartão mostra a miniatura e o pedido mostra o player e o Baixar; a CSP libera só o Drive', function (): void {
    [$app, $n, $u, $s] = analise_http();
    $id = anexos_pedido($n, $u['ana']);
    $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto', 'arquivos' => [
        ['nome' => 'reels.mp4', 'url' => 'https://drive.google.com/file/d/BBBBBBBBBBBB2/view'],
        ['nome' => 'pasta', 'url' => 'https://drive.google.com/drive/folders/FFFFFFFFFFFF9'],
    ]], 'Agente Criativos');
    $ver = static fn (string $c, array $q = []) => $app->handle(new Request('GET', $c, $q, [], [], '10.0.0.1', $s['ana']));
    $quadro = $ver('/agentes', ['setor' => 'criativos']);
    ok(str_contains($quadro->body, 'data-midia-src="https://drive.google.com/file/d/BBBBBBBBBBBB2/preview"') && str_contains($quadro->body, 'class="org-midia is-video"') && str_contains($quadro->body, 'https://drive.google.com/thumbnail?id=BBBBBBBBBBBB2&amp;sz=w480'), 'miniatura no cartão');
    $csp = (string) ($quadro->headers['Content-Security-Policy'] ?? '');
    ok(str_contains($csp, "frame-src 'self' https://drive.google.com") && str_contains($csp, 'img-src \'self\' data: https://drive.google.com'), $csp);
    $pag = $ver('/agentes/' . $id)->body;
    ok(str_contains($pag, 'src="https://drive.google.com/file/d/BBBBBBBBBBBB2/preview"'), 'player do vídeo');
    ok(str_contains($pag, 'href="https://drive.google.com/uc?export=download&amp;id=BBBBBBBBBBBB2"'), 'botão Baixar');
    ok(str_contains($pag, 'drive/folders/FFFFFFFFFFFF9'), 'link de pasta continua na lista');
});
