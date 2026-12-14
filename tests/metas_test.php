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
    eq(44, (int) $n->pdo->query('PRAGMA user_version')->fetchColumn());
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
