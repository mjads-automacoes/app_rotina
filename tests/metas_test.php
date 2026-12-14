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
