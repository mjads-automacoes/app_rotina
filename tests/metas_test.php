<?php

declare(strict_types=1);

// Metas dos gestores: banco v44 e regras (14/12/2026).

t('metas: regras padrão quando nada foi salvo', function (): void {
    [$n] = nucleo_teste();
    $r = $n->metas->regras();
    eq(160, $r['degraus']['ouro']);
    eq(false, $r['ligado']);
});

t('metas: admin salva regras e fica no log', function (): void {
    [$n, $admin] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    $n->metas->salvarRegras($admin, ['xp' => ['pedido_criativo' => 40]], $agora);
    $r = $n->metas->regras();
    eq(40, $r['xp']['pedido_criativo']);
    eq(100, $r['xp']['semana_100']);
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_regras_log')->fetchColumn());
});

t('metas: gestor não salva regras', function (): void {
    [$n, , $ana] = nucleo_teste();
    lanca(fn() => $n->metas->salvarRegras($ana, ['ligado' => true], new DateTimeImmutable('2026-12-14 10:00:00')));
});

t('metas: regras inválidas recusadas', function (): void {
    [$n, $admin] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    foreach ([
        ['degraus' => ['prata' => 60]],
        ['degraus' => ['bronze' => 0]],
        ['base_minima_pct' => 101],
        ['base_minima_pct' => -1],
        ['tetos' => ['pedido_criativo_semana' => -1]],
        ['xp' => ['churn_operacao' => 500]],
        ['inicio' => '01/01/2027'],
    ] as $ruim) {
        $classe = '';

        try {
            $n->metas->salvarRegras($admin, $ruim, $agora);
        } catch (Throwable $e) {
            $classe = $e::class;
        }
        eq(InvalidArgumentException::class, $classe, json_encode($ruim));
    }
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_regras_log')->fetchColumn());
});

t('metas: participantes são gestores mais admins ligados', function (): void {
    [$n, $admin] = nucleo_teste();
    eq(['Ana', 'Beto'], array_column($n->metas->participantes(), 'nome'));
    $n->metas->salvarRegras($admin, ['admins_participantes' => [$admin['id']]], new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(['Admin', 'Ana', 'Beto'], array_column($n->metas->participantes(), 'nome'));
});

t('metas: v44 cria as tabelas e churn recusa estado inválido', function (): void {
    [$n] = nucleo_teste();
    eq(Db::VERSAO, (int) $n->pdo->query('PRAGMA user_version')->fetchColumn());
    foreach (['metas_eventos', 'metas_carteira', 'metas_situacao', 'metas_churn', 'metas_meses', 'metas_regras_log'] as $tabela) {
        eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = '" . $tabela . "'")->fetchColumn(), $tabela);
    }
    lanca(fn() => $n->pdo->exec("INSERT INTO metas_churn (cliente_id, mes, desde, estado) VALUES (1, '2026-12', '2026-12-01', 'qualquer')"));
});

// Carteira diária e churn (Task 2).

function metas_status(Nucleo $n, int $id, string $status, ?int $gestor = null): void
{
    $n->pdo->prepare('UPDATE clientes SET status = ? WHERE id = ?')->execute([$status, $id]);
    if ($gestor !== null) {
        $n->pdo->prepare('UPDATE clientes SET gestor_id = ? WHERE id = ?')->execute([$gestor, $id]);
    }
}

t('metas: carteira do dia registra só clientes da rotina de participantes', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    $n->metas->sincronizar($agora);
    $n->metas->sincronizar($agora);
    $linhas = $n->pdo->query("SELECT cliente_id, gestor_id FROM metas_carteira WHERE data = '2026-12-14' ORDER BY cliente_id")->fetchAll();
    eq(3, count($linhas));
    eq([$ids['bill'], $ids['lav'], $ids['db']], array_map(fn($l) => (int) $l['cliente_id'], $linhas));
    eq([$ana['id'], $ana['id'], $beto['id']], array_map(fn($l) => (int) $l['gestor_id'], $linhas));
});

t('metas: primeira sincronização não abre churn', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(0, count($n->metas->pendenciasChurn($admin)));
});

t('metas: cliente vai para Churn e abre pendência para o gestor de antes', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn', $beto['id']);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $p = $n->metas->pendenciasChurn($admin);
    eq(1, count($p));
    eq($ana['id'], $p[0]['gestor_id']);
    eq('BILL BORRACHA', $p[0]['cliente_nome']);
    eq('2026-12', $p[0]['mes']);
    eq('2026-12-15', $p[0]['desde']);
});

t('metas: Churn depois Inativo não abre segunda pendência', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    metas_status($n, $ids['bill'], 'inativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    eq(1, count($n->metas->pendenciasChurn($admin)));
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_churn')->fetchColumn());
});

t('metas: ativo direto para inativo ou desligado abre pendência', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'inativo');
    metas_status($n, $ids['db'], 'desligado');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    eq(2, count($n->metas->pendenciasChurn($admin)));
});

t('metas: volta para ativo cancela pendência', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    metas_status($n, $ids['bill'], 'ativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    eq(0, count($n->metas->pendenciasChurn($admin)));
    eq('cancelado', $n->pdo->query('SELECT estado FROM metas_churn')->fetchColumn());
});

t('metas: classificar operação desconta e desfazer devolve', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $id = $n->metas->pendenciasChurn($admin)[0]['id'];
    $n->metas->classificarChurn($admin, $id, 'operacao', 'sem contato', new DateTimeImmutable('2026-12-15 11:00:00'));
    $ev = $n->pdo->query("SELECT * FROM metas_eventos WHERE tipo = 'churn_operacao'")->fetchAll();
    eq(1, count($ev));
    eq(-500, (int) $ev[0]['xp']);
    eq($ana['id'], (int) $ev[0]['gestor_id']);
    eq($admin['id'], (int) $ev[0]['autor_id']);
    eq(0, count($n->metas->pendenciasChurn($admin)));
    metas_status($n, $ids['bill'], 'ativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    eq('desfeito', $n->pdo->query('SELECT estado FROM metas_churn')->fetchColumn());
    eq(500, (int) $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'churn_desfeito'")->fetchColumn());
    eq(0, (int) $n->pdo->query('SELECT SUM(xp) FROM metas_eventos')->fetchColumn());
});

t('metas: classificar comercial não mexe em XP', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $id = $n->metas->pendenciasChurn($admin)[0]['id'];
    $n->metas->classificarChurn($admin, $id, 'comercial', '', new DateTimeImmutable('2026-12-15 11:00:00'));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_eventos')->fetchColumn());
    eq('comercial', $n->pdo->query('SELECT estado FROM metas_churn')->fetchColumn());
    lanca(fn() => $n->metas->classificarChurn($admin, $id, 'operacao', '', new DateTimeImmutable('2026-12-15 12:00:00')));
});

t('metas: gestor não classifica churn', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $id = $n->metas->pendenciasChurn($admin)[0]['id'];
    lanca(fn() => $n->metas->classificarChurn($ana, $id, 'operacao', '', new DateTimeImmutable('2026-12-15 11:00:00')));
    lanca(fn() => $n->metas->pendenciasChurn($ana));
});

// Task 3: XP de pedidos de criativo e da Análise do dia, ajuste e vínculo.

function metas_pedido(Nucleo $n, array $u, int $cli, string $criadoEm): int
{
    $campos = $n->pedidos->esquema()['agents']['criativos']['forms']['imagem']['fields'];
    $valores = [];
    foreach ($campos as $c) {
        if (!empty($c['required']) && !isset($c['required_if'])) {
            $valores[$c['id']] = isset($c['allow_none_option']) ? ['nenhum' => 'x'] : ($c['type'] === 'offer' ? ['sem_oferta' => true] : 'ok');
        }
    }
    $id = $n->pedidos->criar($u, ['agente' => 'criativos', 'tipo' => 'imagem', 'cliente_id' => $cli, 'prioridade' => 'normal', 'prazo' => date('Y-m-d', strtotime('+2 days')), 'campos' => $valores]);
    $n->pdo->prepare('UPDATE pedidos SET criado_em = ? WHERE id = ?')->execute([$criadoEm, $id]);

    return $id;
}

function metas_sugestao(Nucleo $n, int $cli, string $data, string $tipo, string $estado, ?int $por, string $em): int
{
    $st = $n->pdo->prepare('SELECT id FROM analises WHERE data = ? AND cliente_id = ?');
    $st->execute([$data, $cli]);
    $aid = $st->fetchColumn();
    if ($aid === false) {
        $n->pdo->prepare("INSERT INTO analises (data, cliente_id, nivel, criado_em) VALUES (?, ?, 'amarelo', ?)")->execute([$data, $cli, $em]);
        $aid = $n->pdo->lastInsertId();
    }
    static $seq = 0;
    $seq++;
    $n->pdo->prepare('INSERT INTO analise_sugestoes (analise_id, codigo, tipo, texto, estado, decidido_por, decidido_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$aid, $data . ':' . $cli . ':' . $tipo . ':' . $seq, $tipo, 'x', $estado, $por, $em, $em]);

    return (int) $n->pdo->lastInsertId();
}

t('metas: pedido de criativo do gestor vale XP', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_pedido($n, $ana, $ids['bill'], '2026-12-14T09:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $ev = $n->pdo->query("SELECT * FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchAll();
    eq(1, count($ev));
    eq([30, (int) $ana['id'], '2026-12-14'], [(int) $ev[0]['xp'], (int) $ev[0]['gestor_id'], $ev[0]['dia']]);
});

t('metas: nono criativo da semana vale zero com motivo', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    for ($i = 0; $i < 9; $i++) {
        metas_pedido($n, $ana, $ids['bill'], '2026-12-1' . (4 + ($i % 3)) . 'T09:0' . $i . ':00-03:00');
    }
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 18:00:00'));
    $xps = array_map('intval', $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_criativo' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
    eq(9, count($xps));
    eq(240, array_sum($xps));
    eq(1, count(array_filter($xps, fn($x) => $x === 0)));
    ok(str_contains((string) $n->pdo->query("SELECT motivo FROM metas_eventos WHERE xp = 0")->fetchColumn(), 'teto da semana (8)'));
});

t('metas: pedido sem cliente não pontua até o admin vincular', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    $id = $n->pedidos->registrarWhatsapp(['agente' => 'criativos', 'tipo' => 'imagem', 'pedido' => 'arte nova', 'cliente' => 'Desconhecido', 'quando' => '2026-12-14'], 'Teste');
    $n->metas->sincronizar($agora);
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
    $lista = $n->metas->pedidosSemVinculo($admin, $agora);
    eq(1, count($lista));
    eq(Pedidos::codigo($id), $lista[0]['codigo']);
    lanca(fn() => $n->metas->pedidosSemVinculo($ana, $agora));
    lanca(fn() => $n->metas->vincularPedido($ana, $id, (int) $ana['id'], $ids['bill']));
    lanca(fn() => $n->metas->vincularPedido($admin, $id, (int) $ana['id'], 99999));
    lanca(fn() => $n->metas->vincularPedido($admin, $id, (int) $admin['id'], $ids['bill']));
    $n->metas->vincularPedido($admin, $id, (int) $ana['id'], $ids['bill']);
    $n->metas->sincronizar($agora);
    eq([30, (int) $ana['id']], [(int) $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn(), (int) $n->pdo->query("SELECT gestor_id FROM metas_eventos")->fetchColumn()]);
    eq(0, count($n->metas->pedidosSemVinculo($admin, $agora)));
});

t('metas: pedido do admin não pontua ninguém', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    metas_pedido($n, $admin, $ids['bill'], '2026-12-14T09:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_eventos')->fetchColumn());
});

t('metas: pedido cancelado devolve o XP', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $id = metas_pedido($n, $ana, $ids['bill'], '2026-12-14T09:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $n->pdo->prepare("UPDATE pedidos SET status = 'cancelado' WHERE id = ?")->execute([$id]);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 11:00:00'));
    eq(-30, (int) $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_cancelado'")->fetchColumn());
    eq(0, (int) $n->pdo->query('SELECT SUM(xp) FROM metas_eventos')->fetchColumn());
});

t('metas: decisão aprovada na análise vale XP e respeita teto por cliente e dia', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_sugestao($n, $ids['bill'], '2026-12-14', 'otm', 'aprovada', (int) $ana['id'], '2026-12-14 09:00:00');
    metas_sugestao($n, $ids['bill'], '2026-12-14', 'verba', 'feita', (int) $ana['id'], '2026-12-14 09:30:00');
    metas_sugestao($n, $ids['lav'], '2026-12-14', 'otm', 'pedida', (int) $ana['id'], '2026-12-14 09:40:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $r = $n->pdo->query("SELECT cliente_id, xp FROM metas_eventos WHERE tipo = 'decisao_analise' ORDER BY id")->fetchAll();
    eq([[$ids['bill'], 15], [$ids['bill'], 0], [$ids['lav'], 15]], array_map(fn($l) => [(int) $l['cliente_id'], (int) $l['xp']], $r));
    ok(str_contains((string) $n->pdo->query('SELECT motivo FROM metas_eventos WHERE xp = 0')->fetchColumn(), 'teto do dia'));
});

t('metas: sugestão ignorada não pontua', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_sugestao($n, $ids['bill'], '2026-12-14', 'otm', 'ignorada', (int) $ana['id'], '2026-12-14 09:00:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_eventos')->fetchColumn());
});

t('metas: sincronizar duas vezes não duplica', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_pedido($n, $ana, $ids['bill'], '2026-12-14T09:00:00-03:00');
    metas_sugestao($n, $ids['bill'], '2026-12-14', 'otm', 'aprovada', (int) $ana['id'], '2026-12-14 09:00:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $a = (int) $n->pdo->query('SELECT COUNT(*) FROM metas_eventos')->fetchColumn();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 11:00:00'));
    eq(2, $a);
    eq($a, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_eventos')->fetchColumn());
});

t('metas: ajuste manual exige motivo e só admin', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    lanca(fn() => $n->metas->ajustar($ana, (int) $ana['id'], 10, 'x', $agora));
    lanca(fn() => $n->metas->ajustar($admin, (int) $ana['id'], 10, '  ', $agora), 'motivo');
    $n->metas->ajustar($admin, (int) $ana['id'], -20, 'Correção', $agora);
    $e = $n->pdo->query("SELECT * FROM metas_eventos WHERE tipo = 'ajuste'")->fetch();
    eq([-20, (int) $admin['id'], (int) $ana['id']], [(int) $e['xp'], (int) $e['autor_id'], (int) $e['gestor_id']]);
});

// Task 4: base do obrigatorio (%) e bonus de semana 100%.

function metas_carteira(Nucleo $n, array $linhas): void
{
    $ins = $n->pdo->prepare('INSERT OR IGNORE INTO metas_carteira (data, cliente_id, gestor_id) VALUES (?, ?, ?)');
    foreach ($linhas as [$data, $cli, $gestor]) {
        $ins->execute([$data, $cli, $gestor]);
    }
}

function metas_concluir_cliente(Nucleo $n, array $u, string $data, int $cli): void
{
    foreach ($n->rotina->dia($u, $data)['semana'][$data]['turnos'] as $turno) {
        foreach ($turno['clientes'] as $item) {
            if ((int) $item['cliente_id'] === $cli) {
                $n->rotina->concluir($u, $item['id'], '');
            }
        }
    }
}

t('metas: base conta rotina concluída por cliente e dia', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $n->rotina->gerarDoDia(new DateTimeImmutable('2026-12-14 03:00:00'));
    metas_carteira($n, [['2026-12-14', $ids['bill'], $ana['id']], ['2026-12-14', $ids['lav'], $ana['id']]]);
    metas_concluir_cliente($n, $ana, '2026-12-14', $ids['bill']);
    $b = $n->metas->base((int) $ana['id'], '2026-12-14', '2026-12-14', new DateTimeImmutable('2026-12-14 12:00:00'));
    eq([2, 1], $b['itens']['rotina']);
});

t('metas: novidade da semana cumprida por pedido ou decisão', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_carteira($n, [['2026-12-14', $ids['bill'], $ana['id']], ['2026-12-14', $ids['lav'], $ana['id']]]);
    $agora = new DateTimeImmutable('2026-12-16 12:00:00');
    metas_pedido($n, $ana, $ids['bill'], '2026-12-15T09:00:00-03:00');
    $b = $n->metas->base((int) $ana['id'], '2026-12-14', '2026-12-16', $agora);
    eq([2, 1], $b['itens']['novidade']);
    metas_sugestao($n, $ids['lav'], '2026-12-16', 'otm', 'feita', (int) $ana['id'], '2026-12-16 10:00:00');
    $b = $n->metas->base((int) $ana['id'], '2026-12-14', '2026-12-16', $agora);
    eq([2, 2], $b['itens']['novidade']);
    eq(100.0, $b['pct']);
});

t('metas: cliente fora da carteira no dia não é cobrado', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $n->rotina->gerarDoDia(new DateTimeImmutable('2026-12-14 03:00:00'));
    metas_carteira($n, [['2026-12-14', $ids['bill'], $ana['id']], ['2026-12-16', $ids['lav'], $ana['id']]]);
    $b = $n->metas->base((int) $ana['id'], '2026-12-14', '2026-12-14', new DateTimeImmutable('2026-12-14 12:00:00'));
    eq([1, 0], $b['itens']['rotina']);
});

t('metas: gestor sem carteira tem base 100 e nenhum devido', function (): void {
    [$n, , , $beto] = cenario_auto();
    $b = $n->metas->base((int) $beto['id'], '2026-12-01', '2026-12-31', new DateTimeImmutable('2026-12-14 12:00:00'));
    eq([0, 0, 100.0], [$b['devidos'], $b['cumpridos'], $b['pct']]);
    eq([[0, 0], [0, 0]], [$b['itens']['rotina'], $b['itens']['novidade']]);
});

t('metas: semana que atravessa o mês cobra a novidade no mês da segunda', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_carteira($n, [['2026-12-28', $ids['bill'], $ana['id']]]);
    $agora = new DateTimeImmutable('2027-01-10 12:00:00');
    $jan = $n->metas->base((int) $ana['id'], '2027-01-01', '2027-01-31', $agora);
    eq([0, 0], $jan['itens']['novidade']);
    $dez = $n->metas->base((int) $ana['id'], '2026-12-01', '2026-12-31', $agora);
    eq([1, 0], $dez['itens']['novidade']);
    eq(0.0, $dez['pct']);
});

t('metas: semana 100% gera bônus uma vez', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    $n->rotina->gerarDoDia(new DateTimeImmutable('2026-12-07 03:00:00'));
    metas_carteira($n, [['2026-12-07', $ids['bill'], $ana['id']], ['2026-12-07', $ids['lav'], $ana['id']]]);
    metas_concluir_cliente($n, $ana, '2026-12-07', $ids['bill']);
    metas_concluir_cliente($n, $ana, '2026-12-07', $ids['lav']);
    metas_pedido($n, $ana, $ids['bill'], '2026-12-08T09:00:00-03:00');
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    $n->metas->sincronizar($agora); // LAV sem novidade: semana incompleta
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'semana_100'")->fetchColumn());
    metas_pedido($n, $ana, $ids['lav'], '2026-12-09T09:00:00-03:00');
    $n->metas->sincronizar($agora);
    $n->metas->sincronizar($agora);
    $ev = $n->pdo->query("SELECT * FROM metas_eventos WHERE tipo = 'semana_100'")->fetchAll();
    eq(1, count($ev));
    eq([100, (int) $ana['id'], '2026-12-13', 'semana:' . $ana['id'] . ':2026-12-07'], [(int) $ev[0]['xp'], (int) $ev[0]['gestor_id'], $ev[0]['dia'], $ev[0]['ref']]);
    eq('Semana com 100% do obrigatório', $ev[0]['motivo']);
});

// Task 5: resumo, degraus, fechamento do mês e bônus sem churn.

function metas_xp(Nucleo $n, int $gestor, int $xp, string $dia, string $ref = ''): void
{
    static $seq = 0;
    $seq++;
    $n->pdo->prepare("INSERT INTO metas_eventos (gestor_id, tipo, ref, xp, motivo, dia, criado_em) VALUES (?, 'ajuste', ?, ?, 'teste', ?, ?)")
        ->execute([$gestor, $ref !== '' ? $ref : 'x' . $seq, $xp, $dia, $dia . ' 10:00:00']);
}

/** Carteira de N clientes no dia (ids ficticios) para o gestor. */
function metas_carteira_n(Nucleo $n, int $gestor, int $qtd, string $dia, int $primeiro = 900): void
{
    $linhas = [];
    for ($i = 0; $i < $qtd; $i++) {
        $linhas[] = [$dia, $primeiro + $i, $gestor];
    }
    metas_carteira($n, $linhas);
}

t('metas: degrau proporcional à carteira', function (): void {
    [$n, $admin, $ana] = cenario_auto();
    $n->metas->salvarRegras($admin, ['base_minima_pct' => 0], new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_carteira_n($n, (int) $ana['id'], 10, '2026-12-10');
    metas_xp($n, (int) $ana['id'], 1600, '2026-12-11');
    $r = $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq(10.0, $r['carteira']);
    eq(1600, $r['xp']);
    eq('ouro', $r['degrau']);
    eq(['diamante', 600], [$r['proximo']['id'], $r['proximo']['falta']]);
    eq([true, true, true, false], array_column($r['degraus'], 'atingido'));
    eq([600, 1100, 1600, 2200], array_column($r['degraus'], 'xp'));
    eq(['Bronze', 'Prata', 'Ouro', 'Diamante'], array_column($r['degraus'], 'nome'));
});

t('metas: degrau travado pela base', function (): void {
    [$n, , $ana] = cenario_auto();
    metas_carteira_n($n, (int) $ana['id'], 10, '2026-12-10'); // 10 clientes sem novidade: base 0%
    metas_xp($n, (int) $ana['id'], 1600, '2026-12-11');
    $r = $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq(true, $r['base_mes'] < $r['base_minima']);
    eq('', $r['degrau']);
    eq(true, $r['aguardando_base']);
    eq(true, $r['degraus'][2]['atingido']);
});

t('metas: carteira média com cliente que entrou no meio do mês', function (): void {
    [$n, , $ana] = cenario_auto();
    for ($d = 1; $d <= 10; $d++) {
        $dia = sprintf('2026-12-%02d', $d);
        metas_carteira_n($n, (int) $ana['id'], 2, $dia, 900);
        if ($d > 5) {
            metas_carteira_n($n, (int) $ana['id'], 1, $dia, 950);
        }
    }
    $r = $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq(2.5, $r['carteira']);
});

t('metas: gestor sem carteira não quebra', function (): void {
    [$n, , $ana, $beto] = cenario_auto();
    metas_carteira_n($n, (int) $ana['id'], 3, '2026-12-10');
    metas_xp($n, (int) $beto['id'], 500, '2026-12-11');
    $r = $n->metas->resumo($beto, null, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq(0.0, $r['carteira']);
    eq(true, $r['sem_carteira']);
    eq('', $r['degrau']);
    eq(null, $r['proximo']);
    eq(false, $r['aguardando_base']);
    eq(500, $r['xp']);
    $vazio = new DateTimeImmutable('2026-12-14 12:00:00');
    [$n2, , , $beto2] = cenario_auto();
    eq(true, $n2->metas->resumo($beto2, null, $vazio)['sem_carteira']);
});

t('metas: fechamento do mês dá bônus sem churn e congela', function (): void {
    [$n, , $ana] = cenario_auto();
    $g = (int) $ana['id'];
    metas_carteira_n($n, $g, 10, '2026-12-10');
    metas_xp($n, $g, 1000, '2026-12-11');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-31 22:00:00'));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_meses')->fetchColumn());
    // a semana de 28/12 (última segunda de dezembro) vai até 03/01: dezembro só fecha no dia 04
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-03 23:00:00'));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_meses')->fetchColumn());
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:00:00'));
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:01:00'));
    $b = $n->pdo->query("SELECT * FROM metas_eventos WHERE tipo = 'mes_sem_churn'")->fetchAll();
    eq(1, count($b));
    eq([100, '2026-12-31', 'semchurn:' . $g . ':2026-12', 'Mês sem churn de operação (+10%)'], [(int) $b[0]['xp'], $b[0]['dia'], $b[0]['ref'], $b[0]['motivo']]);
    $m = $n->pdo->query("SELECT * FROM metas_meses WHERE gestor_id = $g")->fetchAll();
    eq(1, count($m));
    eq(['2026-12', 1100, 6.0, 1], [$m[0]['mes'], (int) $m[0]['xp'], (float) $m[0]['carteira'], (int) $m[0]['teste']]);
    // base congelada (nenhuma novidade feita: 0%) e, por isso, sem degrau mesmo com XP de Bronze (6 x 60 = 360)
    eq([0.0, ''], [(float) $m[0]['base_pct'], $m[0]['degrau']]);
    metas_xp($n, $g, 500, '2026-12-20');
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-05 09:00:00'));
    eq(1100, (int) $n->pdo->query("SELECT xp FROM metas_meses WHERE gestor_id = $g")->fetchColumn());
    $h = $n->metas->historico($ana, null);
    eq(['2026-12', 1100], [$h[0]['mes'], $h[0]['xp']]);
});

t('metas: mês com churn de operação não ganha bônus', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $g = (int) $ana['id'];
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-10 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $n->metas->classificarChurn($admin, (int) $n->metas->pendenciasChurn($admin)[0]['id'], 'operacao', '', new DateTimeImmutable('2026-12-16 10:00:00'));
    metas_xp($n, $g, 1000, '2026-12-11');
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:00:00'));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'mes_sem_churn'")->fetchColumn());
    eq(500, (int) $n->pdo->query("SELECT xp FROM metas_meses WHERE gestor_id = $g AND mes = '2026-12'")->fetchColumn());
    eq(1, $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-20 10:00:00'))['contadores']['churn']);
});

t('metas: dezembro de 2026 é temporada de teste', function (): void {
    [$n, , $ana] = cenario_auto();
    eq(true, $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-15 10:00:00'))['teste']);
    eq(false, $n->metas->resumo($ana, null, new DateTimeImmutable('2027-01-05 10:00:00'))['teste']);
});

t('metas: gestor só vê o próprio resumo', function (): void {
    [$n, $admin, $ana, $beto] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    eq($ana['id'], $n->metas->resumo($ana, (int) $beto['id'], $agora)['gestor']['id']);
    metas_xp($n, (int) $beto['id'], 77, '2026-12-05');
    metas_xp($n, (int) $ana['id'], 11, '2026-12-05');
    $n->pdo->prepare("INSERT INTO metas_meses (mes, gestor_id, xp, base_pct, carteira, degrau, teste, fechado_em) VALUES ('2026-11', ?, 999, 100, 1, '', 1, '2026-12-01 00:00:00')")->execute([(int) $beto['id']]);
    eq([11], array_column($n->metas->extrato($ana, (int) $beto['id'], '2026-12'), 'xp'));
    eq([], $n->metas->historico($ana, (int) $beto['id']));
    eq(11, $n->metas->resumo($ana, (int) $beto['id'], $agora)['xp']);
    lanca(fn() => $n->metas->resumo($admin, null, $agora));
    eq($beto['id'], $n->metas->resumo($admin, (int) $beto['id'], $agora)['gestor']['id']);
    lanca(fn() => $n->metas->equipe($ana, $agora));
});

t('metas: novos eventos desde o último visto', function (): void {
    [$n, , $ana] = cenario_auto();
    $g = (int) $ana['id'];
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    for ($i = 0; $i < 7; $i++) {
        metas_xp($n, $g, 10 + $i, '2026-12-12');
    }
    $r = $n->metas->resumo($ana, null, $agora);
    eq([], $r['novos']);
    $ultimo = $r['ultimo_evento_id'];
    eq(true, $ultimo > 0);
    $r = $n->metas->resumo($ana, null, $agora, $ultimo - 2);
    eq(2, count($r['novos']));
    eq([$ultimo - 1, $ultimo], array_column($r['novos'], 'id'));
    eq(5, count($n->metas->resumo($ana, null, $agora, 1)['novos']));
    eq([], $n->metas->resumo($ana, null, $agora, $ultimo)['novos']);
});

t('metas: extrato do mês e equipe', function (): void {
    [$n, $admin, $ana, $beto] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    metas_xp($n, (int) $ana['id'], 10, '2026-12-05');
    metas_xp($n, (int) $ana['id'], 20, '2026-11-30');
    $ex = $n->metas->extrato($ana, null, '2026-12');
    eq(1, count($ex));
    eq([10, '2026-12-05', 'teste'], [$ex[0]['xp'], $ex[0]['dia'], $ex[0]['motivo']]);
    // Beto ainda não tem carteira nem eventos no mês: fica fora da Equipe
    eq(['Ana'], array_column($n->metas->equipe($admin, $agora), 'nome'));
    metas_xp($n, (int) $beto['id'], 5, '2026-12-06');
    $eq = $n->metas->equipe($admin, $agora);
    eq(['Ana', 'Beto'], array_column($eq, 'nome'));
    eq([10, 0, false], [$eq[0]['xp'], $eq[0]['pendencias_churn'], $eq[0]['aguardando_base']]);
});

// ---- HTTP: rotas e aba (Task 6) ----

function metas_id(PDO $pdo, string $email): int
{
    return (int) $pdo->query("SELECT id FROM usuarios WHERE email = '" . $email . "'")->fetchColumn();
}

/** Minhas metas só abre para gestor com cliente: dá 1 cliente a cada e-mail. */
function metas_com_cliente(PDO $pdo, string ...$emails): void
{
    foreach ($emails as $email) {
        $pdo->prepare("INSERT INTO clientes (nome, gestor_id, status, criado_em, atualizado_em) VALUES (?, ?, 'ativo', '2026-11-01 00:00:00', '2026-11-01 00:00:00')")
            ->execute(['Cliente de ' . $email, metas_id($pdo, $email)]);
    }
}

t('metas http: gestor recebe o próprio resumo e não vê o de outro', function (): void {
    [$app, $pdo, $admin, $ana, $beto] = cenario_http();
    metas_com_cliente($pdo, 'ana@exemplo.com', 'beto@exemplo.com');
    api($app, $admin, '/api/metas/regras', ['ligado' => true]);
    $r = apiget($app, $ana, '/api/metas/resumo');
    eq(200, $r['status']);
    eq(true, $r['ligado']);
    eq(metas_id($pdo, 'ana@exemplo.com'), $r['gestor']['id']);
    $r = apiget($app, $ana, '/api/metas/resumo', ['gestor' => (string) metas_id($pdo, 'beto@exemplo.com')]);
    eq(403, $r['status']);
    eq(403, apiget($app, $ana, '/api/metas/extrato', ['gestor' => (string) metas_id($pdo, 'beto@exemplo.com'), 'mes' => '2026-11'])['status']);
    $r = apiget($app, $admin, '/api/metas/resumo', ['gestor' => (string) metas_id($pdo, 'beto@exemplo.com')]);
    eq(200, $r['status']);
    eq(422, apiget($app, $admin, '/api/metas/resumo')['status']);
    $e = apiget($app, $beto, '/api/metas/extrato', ['mes' => '2026-11']);
    eq(200, $e['status']);
    ok(is_array($e['eventos']) && is_array($e['historico']));
});

t('metas http: desligado o gestor recebe só ligado=false', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    metas_com_cliente($pdo, 'ana@exemplo.com');
    $r = apiget($app, $ana, '/api/metas/resumo');
    eq(200, $r['status']);
    eq(false, $r['ligado']);
    ok(!isset($r['xp']));
    $e = apiget($app, $ana, '/api/metas/extrato', ['mes' => '2026-11']);
    eq(false, $e['ligado']);
    ok(!isset($e['eventos']));
    eq(302, req($app, $ana, 'GET', '/metas')->status);
    eq('/', req($app, $ana, 'GET', '/metas')->headers['Location']);
    ok(!str_contains(req($app, $ana, 'GET', '/')->body, 'Minhas metas'));
    // admin sempre vê
    eq(200, req($app, $admin, 'GET', '/metas')->status);
    ok(str_contains(req($app, $admin, 'GET', '/metas')->body, 'Minhas metas'));
    // ligado: o gestor passa a ver
    api($app, $admin, '/api/metas/regras', ['ligado' => true]);
    eq(200, req($app, $ana, 'GET', '/metas')->status);
    ok(str_contains(req($app, $ana, 'GET', '/metas')->body, 'Minhas metas'));
});

t('metas http: rotas de admin recusam gestor', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    eq(403, apiget($app, $ana, '/api/metas/admin')['status']);
    eq(403, api($app, $ana, '/api/metas/regras', ['ligado' => true])['status']);
    eq(403, api($app, $ana, '/api/metas/churn/1', ['motivo' => 'operacao'])['status']);
    eq(403, api($app, $ana, '/api/metas/ajuste', ['gestor_id' => metas_id($pdo, 'ana@exemplo.com'), 'xp' => 10, 'motivo' => 'x'])['status']);
    eq(403, api($app, $ana, '/api/metas/vincular/1', ['gestor_id' => 1, 'cliente_id' => 1])['status']);
    eq(0, (int) $pdo->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'metas_regras'")->fetchColumn());
});

t('metas http: admin salva regras e classifica churn pela API', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $anaId = metas_id($pdo, 'ana@exemplo.com');
    $r = api($app, $admin, '/api/metas/regras', ['xp' => ['pedido_criativo' => 40]]);
    eq(200, $r['status']);
    eq(40, $r['regras']['xp']['pedido_criativo']);
    eq(422, api($app, $admin, '/api/metas/regras', ['base_minima_pct' => 500])['status']);
    $pdo->exec("INSERT INTO clientes (nome, gestor_id, status, criado_em, atualizado_em) VALUES ('Cliente Churn', $anaId, 'churn', '2026-11-01 00:00:00', '2026-11-01 00:00:00')");
    $cid = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES ($cid, $anaId, '2026-11', '2026-11-05', 'pendente')");
    $chid = (int) $pdo->lastInsertId();
    $a = apiget($app, $admin, '/api/metas/admin');
    eq(200, $a['status']);
    eq(40, $a['regras']['xp']['pedido_criativo']);
    eq(1, count($a['pendencias']));
    ok(isset($a['equipe'], $a['sem_vinculo'], $a['participantes_possiveis']));
    ok(!array_key_exists('xp', $a['equipe'][0] ?? []), 'equipe do admin é só id e nome (o placar traz o resto)');
    eq(422, api($app, $admin, '/api/metas/churn/' . $chid, ['motivo' => 'outro'])['status']);
    $rc = api($app, $admin, '/api/metas/churn/' . $chid, ['motivo' => 'operacao', 'observacao' => 'foi a operação']); eq(200, $rc['status'], json_encode($rc));
    eq('operacao', $pdo->query("SELECT estado FROM metas_churn WHERE id = $chid")->fetchColumn());
    eq(200, api($app, $admin, '/api/metas/ajuste', ['gestor_id' => $anaId, 'xp' => 15, 'motivo' => 'bônus'])['status']);
    eq(1, (int) $pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE gestor_id = $anaId AND xp = 15")->fetchColumn());
});

t('metas http: painel do admin recebe a lista de clientes para vincular pedidos', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $anaId = metas_id($pdo, 'ana@exemplo.com');
    $pdo->exec("INSERT INTO clientes (nome, gestor_id, status, criado_em, atualizado_em) VALUES ('Cliente Vínculo', $anaId, 'ativo', '2026-11-01 00:00:00', '2026-11-01 00:00:00')");
    $a = apiget($app, $admin, '/api/metas/admin');
    eq(200, $a['status']);
    $achado = array_values(array_filter($a['clientes'] ?? [], static fn (array $c): bool => $c['nome'] === 'Cliente Vínculo'));
    eq(1, count($achado));
    eq($anaId, $achado[0]['gestor_id']);
    eq(['id', 'nome', 'gestor_id'], array_keys($achado[0]));
});

t('metas http: selo de churn pendente no menu em todas as páginas do admin; gestor nunca vê', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    $anaId = metas_id($pdo, 'ana@exemplo.com');
    api($app, $admin, '/api/metas/regras', ['ligado' => true]);
    ok(!str_contains(req($app, $admin, 'GET', '/')->body, 'metas-menu-selo'), 'sem pendência, sem selo');
    foreach (['Churn A', 'Churn B'] as $nome) {
        $pdo->exec("INSERT INTO clientes (nome, gestor_id, status, criado_em, atualizado_em) VALUES ('$nome', $anaId, 'inativo', '2026-11-01 00:00:00', '2026-11-01 00:00:00')");
        $pdo->exec('INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (' . (int) $pdo->lastInsertId() . ", $anaId, '2026-12', '2026-12-10', 'pendente')");
    }
    $pdo->exec("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (1, $anaId, '2026-12', '2026-12-10', 'comercial')");
    eq(2, Nucleo::montar($pdo)->metas->contarPendenciasChurn());
    foreach (['/', '/clientes', '/metas'] as $pagina) {
        $html = req($app, $admin, 'GET', $pagina)->body;
        ok((bool) preg_match('#<a href="/metas"[^>]*>.*?<span class="metas-menu-selo"[^>]*>2</span></a>#s', $html), 'selo 2 no item Minhas metas em ' . $pagina);
    }
    $html = req($app, $ana, 'GET', '/')->body;
    ok(str_contains($html, 'href="/metas"'), 'gestora vê a aba');
    ok(!str_contains($html, 'metas-menu-selo'), 'gestora nunca vê o selo');
});

t('metas http: gestor com abas personalizadas recebe Minhas metas quando ligado', function (): void {
    [$app, $pdo, $admin, $ana] = cenario_http();
    metas_com_cliente($pdo, 'ana@exemplo.com');
    $pdo->exec("UPDATE usuarios SET abas = 'rotina' WHERE email = 'ana@exemplo.com'");
    eq(302, req($app, $ana, 'GET', '/metas')->status);
    api($app, $admin, '/api/metas/regras', ['ligado' => true]);
    eq(200, req($app, $ana, 'GET', '/metas')->status);
    ok(str_contains(req($app, $ana, 'GET', '/metas')->body, 'Minhas metas'));
    api($app, $admin, '/api/metas/regras', ['ligado' => false]);
    eq(302, req($app, $ana, 'GET', '/metas')->status);
    ok(!str_contains(req($app, $ana, 'GET', '/')->body, 'Minhas metas'));
});

// ---- Onda de correções da revisão final (14/12/2026) ----

t('metas: sincronização no máximo 1 vez por minuto (achado 1)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    eq(true, $n->metas->sincronizarSeNecessario(new DateTimeImmutable('2026-12-14 10:00:00')));
    metas_pedido($n, $ana, $ids['bill'], '2026-12-14T10:00:10-03:00');
    eq(false, $n->metas->sincronizarSeNecessario(new DateTimeImmutable('2026-12-14 10:00:59')));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
    eq(true, $n->metas->sincronizarSeNecessario(new DateTimeImmutable('2026-12-14 10:01:00')));
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
    // relógio que volta (troca de servidor, teste) não trava a sincronização
    eq(true, $n->metas->sincronizarSeNecessario(new DateTimeImmutable('2026-12-14 09:00:00')));
});

t('metas: sincronizar sem nenhuma mudança não grava nada no banco (achado 1)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_pedido($n, $ana, $ids['bill'], '2026-12-14T09:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:01:00'));
    $antes = (int) $n->pdo->query('SELECT total_changes()')->fetchColumn();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:02:00'));
    eq($antes, (int) $n->pdo->query('SELECT total_changes()')->fetchColumn());
    metas_status($n, $ids['bill'], 'novo');
    $antes = (int) $n->pdo->query('SELECT total_changes()')->fetchColumn();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:03:00'));
    eq($antes + 1, (int) $n->pdo->query('SELECT total_changes()')->fetchColumn(), 'só a linha do cliente que mudou');
});

t('metas http: falha nas metas não impede o reset do acompanhamento (achado 2)', function (): void {
    [$app, $pdo, $admin] = cenario_http();
    $pdo->exec("INSERT INTO configuracoes (chave, valor) VALUES ('metas_regras', '{\"xp\":\"quebrado\"}') ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor");
    $pdo->exec("DELETE FROM meta WHERE chave IN ('reset_otimizacao', 'metas_ultimo_sync')");
    $log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    $r = req($app, $admin, 'GET', '/');
    ini_set('error_log', (string) $log);
    eq(200, $r->status);
    eq('2026-46', $pdo->query("SELECT valor FROM meta WHERE chave = 'reset_otimizacao'")->fetchColumn(), 'segunda-feira: o reset semanal rodou');
});

t('metas: o mês só fecha depois da semana da última segunda (achado 3)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_carteira($n, [['2027-03-29', $ids['bill'], $ana['id']]]);
    metas_pedido($n, $ana, $ids['bill'], '2027-04-01T09:00:00-03:00'); // novidade da semana de 29/03, feita em abril
    $n->metas->sincronizar(new DateTimeImmutable('2027-04-04 22:00:00'));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_meses WHERE mes = '2027-03'")->fetchColumn());
    $n->metas->sincronizar(new DateTimeImmutable('2027-04-05 08:00:00'));
    eq(100.0, (float) $n->pdo->query("SELECT base_pct FROM metas_meses WHERE mes = '2027-03' AND gestor_id = " . (int) $ana['id'])->fetchColumn());
});

t('metas: Ativo, depois coluna sem rotina, depois Inativo ainda abre churn (achado 4)', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'novo');
    metas_status($n, $ids['pausado'], 'inativo'); // nunca esteve na carteira: não é churn
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    eq(0, count($n->metas->pendenciasChurn($admin)));
    metas_status($n, $ids['bill'], 'inativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    $p = $n->metas->pendenciasChurn($admin);
    eq(1, count($p));
    eq([$ids['bill'], $ana['id']], [$p[0]['cliente_id'], $p[0]['gestor_id']]);
});

t('metas: desfazer churn devolve o XP tirado, não o da regra nova (achado 5)', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $n->metas->classificarChurn($admin, $n->metas->pendenciasChurn($admin)[0]['id'], 'operacao', '', new DateTimeImmutable('2026-12-15 11:00:00'));
    $n->metas->salvarRegras($admin, ['xp' => ['churn_operacao' => -300]], new DateTimeImmutable('2026-12-15 12:00:00'));
    metas_status($n, $ids['bill'], 'ativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    eq(500, (int) $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'churn_desfeito'")->fetchColumn());
    eq(0, (int) $n->pdo->query('SELECT SUM(xp) FROM metas_eventos')->fetchColumn());
});

t('metas: pedido de criativo só pontua para o gestor do cliente no dia (achado 6)', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00')); // carteira de 14/12: BILL é da Ana
    // o Beto pede para um cliente da Ana (pelo WhatsApp ou vínculo do admin o solicitante pode ser outro)
    $doBeto = metas_pedido($n, $ana, $ids['bill'], '2026-12-14T11:00:00-03:00');
    $n->pdo->prepare('UPDATE pedidos SET solicitante_id = ? WHERE id = ?')->execute([(int) $beto['id'], $doBeto]);
    $daAna = metas_pedido($n, $ana, $ids['bill'], '2026-12-14T12:00:00-03:00');
    metas_status($n, $ids['bill'], 'ativo', (int) $beto['id']); // depois a BILL passa para o Beto (pontua na sync de 15/12)
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00')); // carteira de 15/12: BILL é do Beto
    $betoDia15 = metas_pedido($n, $beto, $ids['bill'], '2026-12-15T11:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 12:00:00'));
    $ev = fn(int $id): array => $n->pdo->query("SELECT xp, motivo, gestor_id FROM metas_eventos WHERE ref = 'pedido:$id'")->fetch();
    eq(0, (int) $ev($doBeto)['xp']);
    ok(str_contains($ev($doBeto)['motivo'], 'cliente de outro gestor'), $ev($doBeto)['motivo']);
    eq([30, (int) $ana['id']], [(int) $ev($daAna)['xp'], (int) $ev($daAna)['gestor_id']]);
    eq(30, (int) $ev($betoDia15)['xp']);
    // antes da primeira foto vale o gestor atual do cliente
    [$n2, , $ana2, $beto2, $ids2] = cenario_auto();
    $p2 = metas_pedido($n2, $ana2, $ids2['lav'], '2026-12-10T09:00:00-03:00');
    $n2->pdo->prepare('UPDATE pedidos SET solicitante_id = ? WHERE id = ?')->execute([(int) $beto2['id'], $p2]);
    $n2->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(0, (int) $n2->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
});

t('metas: aba Minhas metas só para gestor com cliente (achado 7)', function (): void {
    eq(false, in_array('metas', Auth::abasEfetivas(['papel' => 'gestor', 'abas' => null]), true));
    eq(false, in_array('metas', Auth::abasEfetivas(['papel' => 'gestor', 'abas' => 'rotina,metas', 'tem_clientes' => false]), true));
    eq(true, in_array('metas', Auth::abasEfetivas(['papel' => 'gestor', 'abas' => 'rotina', 'tem_clientes' => true]), true));
    eq(true, in_array('metas', Auth::abasEfetivas(['papel' => 'admin', 'abas' => null]), true));
});

t('metas http: gestor sem cliente não vê Minhas metas; o seletor do admin lista só quem tem carteira ou eventos (achado 7)', function (): void {
    [$app, $pdo, $admin, $ana, $beto] = cenario_http();
    metas_com_cliente($pdo, 'ana@exemplo.com');
    api($app, $admin, '/api/metas/regras', ['ligado' => true]);
    eq(200, req($app, $ana, 'GET', '/metas')->status);
    ok(str_contains(req($app, $ana, 'GET', '/')->body, 'href="/metas"'));
    ok(!str_contains(req($app, $beto, 'GET', '/')->body, 'href="/metas"'), 'Beto (sem cliente) sem a aba');
    eq(403, apiget($app, $beto, '/api/metas/resumo')['status']);
    $anaId = metas_id($pdo, 'ana@exemplo.com');
    $betoId = metas_id($pdo, 'beto@exemplo.com');
    // a sincronização já tirou a foto da carteira de hoje: Ana tem carteira, Beto não
    $html = req($app, $admin, 'GET', '/metas')->body;
    ok(str_contains($html, '<option value="' . $anaId . '"'), 'Ana no seletor');
    ok(!str_contains($html, '<option value="' . $betoId . '"'), 'Beto fora do seletor');
    eq([$anaId], array_column(apiget($app, $admin, '/api/metas/admin')['equipe'], 'id'));
    eq([$anaId], array_column(apiget($app, $admin, '/api/metas/placar')['linhas'], 'id'));
});

t('metas http: na Equipe, Minhas metas aparece marcada e travada para gestor (T6c)', function (): void {
    [$app, $pdo, $admin] = cenario_http();
    metas_com_cliente($pdo, 'ana@exemplo.com');
    $html = req($app, $admin, 'GET', '/equipe')->body;
    ok((bool) preg_match('#<input type="checkbox" name="abas\[\]" value="metas" checked disabled>[^<]*Minhas metas#', $html), 'caixa marcada e travada');
    ok(str_contains($html, 'automática para gestores com clientes'));
});

t('metas: decisão e semana 100% atrasadas não entram em mês já fechado (achado 8 e T3a)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_carteira($n, [['2026-12-21', $ids['bill'], $ana['id']]]);
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:00:00'));
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_meses WHERE mes = '2026-12' AND gestor_id = " . (int) $ana['id'])->fetchColumn());
    $xpDez = (int) $n->pdo->query("SELECT xp FROM metas_meses WHERE mes = '2026-12'")->fetchColumn();
    // chegam depois do fechamento: uma decisão de 30/12, um pedido de 22/12 e, com ele, a semana de 21/12 fica 100%
    metas_sugestao($n, $ids['lav'], '2026-12-30', 'otm', 'aprovada', (int) $ana['id'], '2026-12-30 10:00:00');
    metas_pedido($n, $ana, $ids['bill'], '2026-12-22T09:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-05 09:00:00'));
    $dias = $n->pdo->query("SELECT tipo, dia FROM metas_eventos WHERE tipo IN ('decisao_analise', 'pedido_criativo', 'semana_100') ORDER BY tipo")->fetchAll(PDO::FETCH_KEY_PAIR);
    eq(['decisao_analise' => '2027-01-01', 'pedido_criativo' => '2027-01-01', 'semana_100' => '2027-01-01'], $dias);
    $soma = (int) $n->pdo->query("SELECT COALESCE(SUM(xp), 0) FROM metas_eventos WHERE gestor_id = " . (int) $ana['id'] . " AND dia BETWEEN '2026-12-01' AND '2026-12-31'")->fetchColumn();
    eq($xpDez, $soma, 'extrato de dezembro igual ao histórico');
});

t('metas: dia do pedido no fuso de Brasília (T3a)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_pedido($n, $ana, $ids['bill'], '2026-12-15T01:30:00+00:00'); // 22h30 de 14/12 em Brasília
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    eq('2026-12-14', $n->pdo->query("SELECT dia FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
});

t('metas: decisão desfeita na Análise devolve o XP uma vez (achado 9)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $sid = metas_sugestao($n, $ids['bill'], '2026-12-14', 'otm', 'aprovada', (int) $ana['id'], '2026-12-14 09:00:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $n->pdo->prepare("UPDATE analise_sugestoes SET estado = 'pendente', decidido_por = NULL, decidido_em = NULL WHERE id = ?")->execute([$sid]);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 11:00:00'));
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 12:00:00'));
    $d = $n->pdo->query("SELECT xp, dia, gestor_id FROM metas_eventos WHERE tipo = 'decisao_desfeita'")->fetchAll();
    eq(1, count($d));
    eq([-15, '2026-12-14', (int) $ana['id']], [(int) $d[0]['xp'], $d[0]['dia'], (int) $d[0]['gestor_id']]);
    eq(0, (int) $n->pdo->query('SELECT SUM(xp) FROM metas_eventos')->fetchColumn());
});

t('metas: cancelamento devolve no mês do pedido se ainda aberto, senão no mês atual (achado 10)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $a = metas_pedido($n, $ana, $ids['bill'], '2026-12-30T09:00:00-03:00');
    $b = metas_pedido($n, $ana, $ids['lav'], '2026-12-30T10:00:00-03:00');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-30 12:00:00'));
    $n->pdo->prepare("UPDATE pedidos SET status = 'cancelado' WHERE id = ?")->execute([$a]);
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-02 09:00:00')); // dezembro ainda aberto
    eq('2026-12-30', $n->pdo->query("SELECT dia FROM metas_eventos WHERE tipo = 'pedido_cancelado' AND ref = 'pedido:$a'")->fetchColumn());
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:00:00')); // fecha dezembro
    $n->pdo->prepare("UPDATE pedidos SET status = 'cancelado' WHERE id = ?")->execute([$b]);
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-05 09:00:00'));
    eq('2027-01-01', $n->pdo->query("SELECT dia FROM metas_eventos WHERE tipo = 'pedido_cancelado' AND ref = 'pedido:$b'")->fetchColumn());
});

t('metas: mês sem carteira não fecha e só os últimos 3 meses são olhados (achado 11, T5d)', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    metas_pedido($n, $ana, $ids['bill'], '2026-11-20T09:00:00-03:00');
    metas_carteira($n, [['2026-08-10', $ids['bill'], $ana['id']]]);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    eq(30, (int) $n->pdo->query("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_criativo'")->fetchColumn());
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM metas_meses')->fetchColumn());
});

t('metas: churn de cliente de quem não participa não abre pendência; operação sem gestor é recusada (achado 12, T2b)', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'ativo', (int) $admin['id']);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->pdo->prepare('UPDATE clientes SET gestor_id = NULL WHERE id = ?')->execute([$ids['lav']]);
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    metas_status($n, $ids['lav'], 'inativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-17 10:00:00'));
    eq(0, count($n->metas->pendenciasChurn($admin)));
    $n->pdo->prepare("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (?, NULL, '2026-12', '2026-12-17', 'pendente')")->execute([$ids['lav']]);
    $id = (int) $n->pdo->lastInsertId();
    lanca(fn() => $n->metas->classificarChurn($admin, $id, 'operacao', '', new DateTimeImmutable('2026-12-17 11:00:00')), 'comercial');
    eq('pendente', $n->pdo->query("SELECT estado FROM metas_churn WHERE id = $id")->fetchColumn());
    $n->metas->classificarChurn($admin, $id, 'comercial', '', new DateTimeImmutable('2026-12-17 11:00:00'));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'churn_operacao'")->fetchColumn());
});

t('metas: regras com grupos malformados e falha no log não mudam nada (T1a, T1c)', function (): void {
    [$n, $admin] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-14 10:00:00');
    foreach ([['xp' => 'abc'], ['tetos' => 5], ['degraus' => 'x'], ['xp' => [1, 2]]] as $ruim) {
        $classe = '';

        try {
            $n->metas->salvarRegras($admin, $ruim, $agora);
        } catch (Throwable $e) {
            $classe = $e::class;
        }
        eq(InvalidArgumentException::class, $classe, json_encode($ruim));
    }
    $n->pdo->exec('DROP TABLE metas_regras_log');
    lanca(fn() => $n->metas->salvarRegras($admin, ['xp' => ['pedido_criativo' => 99]], $agora));
    eq(30, $n->metas->regras()['xp']['pedido_criativo']);
});

t('metas: classificar duas vezes é recusado sem lançar XP de novo (T2a)', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    $id = $n->metas->pendenciasChurn($admin)[0]['id'];
    $n->metas->classificarChurn($admin, $id, 'operacao', '', new DateTimeImmutable('2026-12-15 11:00:00'));
    lanca(fn() => $n->metas->classificarChurn($admin, $id, 'comercial', '', new DateTimeImmutable('2026-12-15 11:01:00')), 'já foi classificado');
    eq('operacao', $n->pdo->query("SELECT estado FROM metas_churn WHERE id = $id")->fetchColumn());
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_eventos WHERE tipo = 'churn_operacao'")->fetchColumn());
});

t('metas: Churn, volta para Ativo, Churn de novo abre nova pendência (T2d)', function (): void {
    [$n, $admin, , , $ids] = cenario_auto();
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-15 10:00:00'));
    metas_status($n, $ids['bill'], 'ativo');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-16 10:00:00'));
    metas_status($n, $ids['bill'], 'churn');
    $n->metas->sincronizar(new DateTimeImmutable('2026-12-17 10:00:00'));
    eq(['cancelado', 'pendente'], $n->pdo->query('SELECT estado FROM metas_churn ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    eq('2026-12-17', $n->metas->pendenciasChurn($admin)[0]['desde']);
});

t('metas: base exatamente na mínima (90%) libera o degrau; abaixo trava (T5a)', function (): void {
    [$n, , $ana] = cenario_auto();
    $clis = [];
    for ($i = 0; $i < 10; $i++) {
        $clis[] = $n->clientes->criar($ana, ['nome' => 'CLIENTE ' . $i, 'dias' => ['sexta'], 'turno' => 'manha']);
    }
    metas_carteira($n, array_map(fn($c) => ['2026-12-07', $c, $ana['id']], $clis));
    $sug = [];
    for ($i = 0; $i < 9; $i++) {
        $sug[] = metas_sugestao($n, $clis[$i], '2026-12-08', 'otm', 'aprovada', (int) $ana['id'], '2026-12-08 10:00:00');
    }
    metas_xp($n, (int) $ana['id'], 600, '2026-12-08'); // Bronze com 10 clientes
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    $r = $n->metas->resumo($ana, null, $agora);
    eq([90.0, 'bronze', false], [$r['base_mes'], $r['degrau'], $r['aguardando_base']]);
    $n->pdo->prepare("UPDATE analise_sugestoes SET estado = 'ignorada' WHERE id = ?")->execute([$sug[0]]);
    $r = $n->metas->resumo($ana, null, $agora);
    eq([80.0, '', true], [$r['base_mes'], $r['degrau'], $r['aguardando_base']]);
});

t('metas: limiar do degrau usa a carteira sem arredondar (T5b)', function (): void {
    [$n, $admin, $ana] = cenario_auto();
    $n->metas->salvarRegras($admin, ['base_minima_pct' => 0], new DateTimeImmutable('2026-12-14 10:00:00'));
    metas_carteira_n($n, (int) $ana['id'], 4, '2026-12-08');
    metas_carteira_n($n, (int) $ana['id'], 3, '2026-12-09');
    metas_carteira_n($n, (int) $ana['id'], 3, '2026-12-10'); // 10/3 = 3,333… (mostrada 3,33)
    metas_xp($n, (int) $ana['id'], 533, '2026-12-11'); // 160 x 3,33 = 532,8 → 533, mas 160 x 3,333… = 533,3 → 534
    $r = $n->metas->resumo($ana, null, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq(3.33, $r['carteira']);
    eq(534, $r['degraus'][2]['xp']);
    eq('prata', $r['degrau']);
});

t('metas: mês de gestor desativado também fecha (T5e) e a equipe diz aguardando a base (T9a)', function (): void {
    [$n, $admin, , $beto] = cenario_auto();
    metas_carteira_n($n, (int) $beto['id'], 2, '2026-12-10');
    metas_xp($n, (int) $beto['id'], 300, '2026-12-11');
    $eq = $n->metas->equipe($admin, new DateTimeImmutable('2026-12-14 12:00:00'));
    eq([true, ''], [$eq[array_search('Beto', array_column($eq, 'nome'), true)]['aguardando_base'], $eq[array_search('Beto', array_column($eq, 'nome'), true)]['degrau']]);
    $n->pdo->prepare('UPDATE usuarios SET ativo = 0 WHERE id = ?')->execute([(int) $beto['id']]);
    $n->metas->sincronizar(new DateTimeImmutable('2027-01-04 09:00:00'));
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM metas_meses WHERE mes = '2026-12' AND gestor_id = " . (int) $beto['id'])->fetchColumn());
});

// ---- Placar (admin) ----

t('placar: só admin; ordem por XP por cliente; sem carteira no fim', function (): void {
    [$n, $admin, $ana, $beto] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    metas_carteira_n($n, (int) $ana['id'], 2, '2026-12-10', 900);
    metas_carteira_n($n, (int) $beto['id'], 4, '2026-12-10', 950);
    metas_xp($n, (int) $ana['id'], 100, '2026-12-11');
    metas_xp($n, (int) $beto['id'], 120, '2026-12-11');
    $n->pdo->prepare("INSERT INTO usuarios (nome, email, papel, ativo, senha_hash, criado_em) VALUES ('Zeca', 'zeca@exemplo.com', 'gestor', 1, 'x', '2026-11-01 00:00:00')")->execute();
    $zeca = metas_id($n->pdo, 'zeca@exemplo.com');
    metas_xp($n, $zeca, 500, '2026-12-11');
    $p = $n->metas->placar($admin, $agora);
    eq(['Ana', 'Beto', 'Zeca'], array_column($p['linhas'], 'nome'));
    eq(1, $p['linhas'][0]['posicao']);
    eq(50.0, $p['linhas'][0]['xp_por_cliente']);
    eq(30.0, $p['linhas'][1]['xp_por_cliente']);
    eq(null, $p['linhas'][2]['xp_por_cliente']);
    eq(true, $p['atual']);
    eq('2026-12', $p['mes']);
    $falhou = '';

    try {
        $n->metas->placar($ana, $agora);
    } catch (Throwable $e) {
        $falhou = $e::class;
    }
    eq(AcessoNegado::class, $falhou);
});

t('placar http: gestor recebe 403 e admin 200', function (): void {
    [$app, , $admin, $ana] = cenario_http();
    eq(403, apiget($app, $ana, '/api/metas/placar')['status']);
    $r = apiget($app, $admin, '/api/metas/placar');
    eq(200, $r['status']);
    eq(true, $r['ok']);
});

t('placar: empate desempata por XP total e nome', function (): void {
    [$n, $admin, $ana, $beto] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    metas_xp($n, (int) $beto['id'], 0, '2026-12-11');
    metas_xp($n, (int) $ana['id'], 0, '2026-12-11');
    eq(['Ana', 'Beto'], array_column($n->metas->placar($admin, $agora)['linhas'], 'nome'));
    // mesma razao (50/cliente), XP total maior vence
    metas_carteira_n($n, (int) $ana['id'], 1, '2026-12-10', 900);
    metas_carteira_n($n, (int) $beto['id'], 2, '2026-12-10', 950);
    metas_xp($n, (int) $ana['id'], 50, '2026-12-12');
    metas_xp($n, (int) $beto['id'], 100, '2026-12-12');
    eq(['Beto', 'Ana'], array_column($n->metas->placar($admin, $agora)['linhas'], 'nome'));
});

t('placar: ganho dos últimos 7 dias', function (): void {
    [$n, $admin, $ana] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    metas_xp($n, (int) $ana['id'], 30, '2026-12-11');
    metas_xp($n, (int) $ana['id'], 15, '2026-12-04');
    $l = $n->metas->placar($admin, $agora)['linhas'][0];
    eq(30, $l['ganho_7d']);
    eq(45, $l['xp']);
});

t('placar: mês fechado vem de metas_meses', function (): void {
    [$n, $admin, $ana] = cenario_auto();
    $agora = new DateTimeImmutable('2026-12-14 12:00:00');
    $n->pdo->prepare("INSERT INTO usuarios (nome, email, papel, ativo, senha_hash, criado_em) VALUES ('Inativo', 'inativo@exemplo.com', 'gestor', 0, 'x', '2026-01-01 00:00:00')")->execute();
    $ini = metas_id($n->pdo, 'inativo@exemplo.com');
    $ins = $n->pdo->prepare("INSERT INTO metas_meses (mes, gestor_id, xp, base_pct, carteira, degrau, teste, fechado_em) VALUES ('2026-11', ?, ?, ?, ?, ?, 1, '2026-12-01 08:00:00')");
    $ins->execute([$ini, 900, 80.0, 6.0, 'prata']);
    $ins->execute([(int) $ana['id'], 300, 90.0, 3.0, 'bronze']);
    // contadores do mês fechado: 2 pedidos de criativo com XP positivo e 1 sem (teto), 1 churn de operação do mês; o pendente é de agora
    $ev = $n->pdo->prepare("INSERT INTO metas_eventos (gestor_id, tipo, ref, xp, motivo, dia, criado_em) VALUES (?, 'pedido_criativo', ?, ?, 'teste', '2026-11-10', '2026-11-10 10:00:00')");
    $ev->execute([(int) $ana['id'], 'c1', 30]); $ev->execute([(int) $ana['id'], 'c2', 30]); $ev->execute([(int) $ana['id'], 'c3', 0]);
    $n->pdo->exec("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (1, " . (int) $ana['id'] . ", '2026-11', '2026-11-05', 'operacao')");
    $n->pdo->exec("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (2, " . (int) $ana['id'] . ", '2026-12', '2026-12-10', 'pendente')");
    $p = $n->metas->placar($admin, $agora, '2026-11');
    eq(false, $p['atual']);
    eq(['2026-12', '2026-11'], $p['meses']);
    eq(['Inativo', 'Ana'], array_column($p['linhas'], 'nome'));
    eq([900, 150.0, 'prata', 80.0], [$p['linhas'][0]['xp'], $p['linhas'][0]['xp_por_cliente'], $p['linhas'][0]['degrau'], $p['linhas'][0]['base_mes']]);
    eq(null, $p['linhas'][0]['ganho_7d']);
    eq(null, $p['linhas'][0]['base_semana']);
    eq([], $p['linhas'][0]['degraus']);
    eq(true, $p['teste']);
    eq(['criativos' => 2, 'decisoes' => 0, 'churn' => 1], $p['linhas'][1]['contadores']);
    eq(1, $p['linhas'][1]['pendencias_churn']);
});

t('placar http: mês inválido ou futuro dá 422', function (): void {
    [$app, , $admin] = cenario_http();
    eq(422, apiget($app, $admin, '/api/metas/placar', ['mes' => '2026-13'])['status']);
    eq(422, apiget($app, $admin, '/api/metas/placar', ['mes' => '2099-01'])['status']);
});
