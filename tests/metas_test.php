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
