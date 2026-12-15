<?php

declare(strict_types=1);

// Coluna "Para aprovação" da aba Agentes (pedido do dono 15/12/2026): a entrega mais recente fica no topo,
// para o gestor achar logo o que acabou de sair (antes era por atraso, e o mais antigo ficava em cima).

t('ordem: Para aprovação começa pela entrega mais recente (a mais antiga e atrasada vai para baixo)', function (): void {
    $pdo = banco_teste();
    $n = Nucleo::montar($pdo);
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $valores = [];
    foreach ($n->pedidos->esquema()['agents']['criativos']['forms']['outro']['fields'] as $c) {
        if (!empty($c['required']) && !isset($c['required_if'])) {
            $valores[$c['id']] = isset($c['allow_none_option']) ? ['nenhum' => 'x'] : 'ok';
        }
    }
    $novo = fn (string $prazo): int => $n->pedidos->criar($ana, ['agente' => 'criativos', 'tipo' => 'outro', 'cliente_id' => $cli, 'prazo' => $prazo, 'campos' => $valores]);
    $antigo = $novo(date('Y-m-d', strtotime('+1 day')));   // vira atrasado e foi entregue primeiro
    $pdo->prepare('UPDATE pedidos SET prazo = ? WHERE id = ?')->execute([date('Y-m-d', strtotime('-5 days')), $antigo]);
    $recente = $novo(date('Y-m-d', strtotime('+3 days')));
    $meio = $novo(date('Y-m-d', strtotime('+1 day')));
    foreach ([$antigo => '2026-12-10T09:00:00-03:00', $recente => '2026-12-14T16:00:00-03:00', $meio => '2026-12-12T11:00:00-03:00'] as $id => $quando) {
        $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto'], 'Agente Criativos');
        $pdo->prepare("UPDATE pedido_eventos SET criado_em = ? WHERE pedido_id = ? AND tipo = 'entrega'")->execute([$quando, $id]);
    }

    $org = $n->pedidos->organizador($ana, ['setor' => 'criativos'], new DateTimeImmutable());
    eq([$recente, $meio, $antigo], array_map('intval', array_column($org['colunas']['aprovar'], 'id')));
    eq('2026-12-14T16:00:00-03:00', $org['colunas']['aprovar'][0]['entregue_em']);

    // uma nova entrega (depois de ajuste) leva o pedido de volta ao topo
    $n->pedidos->agenteEntregar($antigo, ['resumo' => 'v2'], 'Agente Criativos');
    $org = $n->pedidos->organizador($ana, ['setor' => 'criativos'], new DateTimeImmutable());
    eq($antigo, (int) $org['colunas']['aprovar'][0]['id'], 'a v2 sobe para o topo');
});

t('ordem: Entregues também começa pela entrega mais recente, mesmo se a aprovação foi em outra ordem', function (): void {
    $pdo = banco_teste();
    $n = Nucleo::montar($pdo);
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $valores = [];
    foreach ($n->pedidos->esquema()['agents']['criativos']['forms']['outro']['fields'] as $c) {
        if (!empty($c['required']) && !isset($c['required_if'])) {
            $valores[$c['id']] = isset($c['allow_none_option']) ? ['nenhum' => 'x'] : 'ok';
        }
    }
    $ids = [];
    // entregue em [10/12, 14/12, 12/12], mas aprovado em [15/12 16h, 15/12 9h, 15/12 12h]
    foreach ([['2026-12-10T09:00:00-03:00', '2026-12-15T16:00:00-03:00'], ['2026-12-14T16:00:00-03:00', '2026-12-15T09:00:00-03:00'], ['2026-12-12T11:00:00-03:00', '2026-12-15T12:00:00-03:00']] as [$entrega, $aprovado]) {
        $id = $n->pedidos->criar($ana, ['agente' => 'criativos', 'tipo' => 'outro', 'cliente_id' => $cli, 'prazo' => date('Y-m-d', strtotime('+1 day')), 'campos' => $valores]);
        $n->pedidos->agenteEntregar($id, ['resumo' => 'Pronto'], 'Agente Criativos');
        $pdo->prepare("UPDATE pedido_eventos SET criado_em = ? WHERE pedido_id = ? AND tipo = 'entrega'")->execute([$entrega, $id]);
        $pdo->prepare("UPDATE pedidos SET status = 'concluido', atualizado_em = ? WHERE id = ?")->execute([$aprovado, $id]);
        $ids[] = $id;
    }
    $agora = new DateTimeImmutable('2026-12-15T18:00:00-03:00');
    $esperado = [$ids[1], $ids[2], $ids[0]];
    eq($esperado, array_map('intval', array_column($n->pedidos->organizador($ana, ['setor' => 'criativos'], $agora)['colunas']['entregues'], 'id')), 'coluna');
    eq($esperado, array_map('intval', array_column($n->pedidos->organizador($ana, ['setor' => 'criativos', 'ver' => 'entregues'], $agora)['lista'], 'id')), 'lista completa');
});
