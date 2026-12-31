<?php

declare(strict_types=1);

// Repetir tarefas no Quadro (31/12/2026): cada gestor programa as proprias tarefas por dia da semana e hora.

function rep_em(string $quando): DateTimeImmutable
{
    return new DateTimeImmutable($quando);
}

/** Pontos de contato, segunda e sexta as 08:00, criada no domingo 08/11/2026. */
function rep_nova(Nucleo $n, array $actor, array $muda = [], string $quando = '2026-11-08 10:00:00'): int
{
    return $n->repeticoes->criar($actor, $muda + ['titulo' => 'Pontos de contato', 'dias' => ['segunda', 'sexta'], 'hora' => '08:00', 'lista_id' => 2], rep_em($quando));
}

function rep_tarefas(Nucleo $n, string $titulo = 'Pontos de contato'): array
{
    $st = $n->pdo->prepare('SELECT t.*, s.nome AS status FROM tarefas t JOIN status s ON s.id = t.status_id WHERE t.titulo = ? ORDER BY t.id');
    $st->execute([$titulo]);

    return $st->fetchAll();
}

t('repetir: segunda e sexta as 08:00 cria em "A fazer" do dono, uma vez por dia, com prazo hoje', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = rep_nova($n, $ana);
    $n->automacoes->tick(rep_em('2026-11-09 07:59:00'));
    eq(0, count(rep_tarefas($n)), 'antes da hora nada');
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    $n->automacoes->tick(rep_em('2026-11-09 08:01:00'));
    $ts = rep_tarefas($n);
    eq(1, count($ts));
    eq(['A fazer', $ana['id'], '2026-11-09', $id, null, null], [$ts[0]['status'], (int) $ts[0]['responsavel_id'], $ts[0]['prazo'], (int) $ts[0]['repeticao_id'], $ts[0]['turno'], $ts[0]['origem_chave']]);
    $n->tarefas->moverPorTipo($ana, (int) $ts[0]['id'], 'fechado');
    $n->automacoes->tick(rep_em('2026-11-09 09:00:00'));
    $n->automacoes->tick(rep_em('2026-11-10 09:00:00'));
    eq(1, count(rep_tarefas($n)), 'concluida no dia nao volta; terca nao e dia');
    $n->automacoes->tick(rep_em('2026-11-13 11:20:00'));
    eq(['2026-11-09', '2026-11-13'], array_column(rep_tarefas($n), 'prazo'), 'sexta, mesmo com o servidor atrasado');
});

t('repetir: com a anterior aberta nao cria outra igual, e concluir depois nao faz nascer no mesmo dia', function (): void {
    [$n, , $ana] = nucleo_teste();
    rep_nova($n, $ana);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    $n->automacoes->tick(rep_em('2026-11-13 08:00:00'));
    $ts = rep_tarefas($n);
    eq(1, count($ts));
    $n->tarefas->moverPorTipo($ana, (int) $ts[0]['id'], 'fechado');
    $n->automacoes->tick(rep_em('2026-11-13 10:00:00'));
    eq(1, count(rep_tarefas($n)));
    $n->automacoes->tick(rep_em('2026-11-16 08:00:00'));
    eq(2, count(rep_tarefas($n)), 'na proxima segunda nasce');
});

t('repetir: uma tarefa aberta igual criada a mao tambem segura; a de outra pessoa nao', function (): void {
    [$n, , $ana, $beto] = nucleo_teste();
    rep_nova($n, $ana);
    rep_nova($n, $beto);
    $n->tarefas->criar($ana, ['titulo' => 'pontos de CONTATO', 'lista_id' => 2]);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    eq([$beto['id']], array_map('intval', array_column(rep_tarefas($n), 'responsavel_id')));
});

t('repetir: criar, editar ou religar depois da hora comeca na proxima data', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = rep_nova($n, $ana, [], '2026-11-09 10:00:00');
    eq('2026-11-13', $n->repeticoes->listar($ana, null, rep_em('2026-11-09 10:00:00'))[0]['proxima']);
    $n->automacoes->tick(rep_em('2026-11-09 10:01:00'));
    eq(0, count(rep_tarefas($n)));
    $n->repeticoes->atualizar($ana, $id, ['titulo' => 'Pontos de contato', 'dias' => ['terca'], 'hora' => '09:00'], rep_em('2026-11-10 09:30:00'));
    $n->automacoes->tick(rep_em('2026-11-10 09:31:00'));
    eq(0, count(rep_tarefas($n)));
    $n->repeticoes->alternar($ana, $id, false, rep_em('2026-11-10 10:00:00'));
    eq(null, $n->repeticoes->listar($ana, null, rep_em('2026-11-10 10:00:00'))[0]['proxima']);
    $n->automacoes->tick(rep_em('2026-11-17 09:00:00'));
    eq(0, count(rep_tarefas($n)), 'pausada nao cria');
    $n->repeticoes->alternar($ana, $id, true, rep_em('2026-11-17 12:00:00'));
    $n->automacoes->tick(rep_em('2026-11-17 12:01:00'));
    eq(0, count(rep_tarefas($n)));
    $n->automacoes->tick(rep_em('2026-11-24 09:00:00'));
    eq(1, count(rep_tarefas($n)));
});

t('repetir: adiar a hora no mesmo dia em que ja rodou nao repete', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = rep_nova($n, $ana);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    $n->tarefas->moverPorTipo($ana, (int) rep_tarefas($n)[0]['id'], 'fechado');
    $n->repeticoes->atualizar($ana, $id, ['titulo' => 'Pontos de contato', 'dias' => ['segunda'], 'hora' => '15:00'], rep_em('2026-11-09 09:00:00'));
    $n->automacoes->tick(rep_em('2026-11-09 15:00:00'));
    eq(1, count(rep_tarefas($n)));
});

t('repetir: gestor so mexe nas proprias; admin ve e cria para qualquer um', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $agora = rep_em('2026-11-08 10:00:00');
    $id = rep_nova($n, $ana);
    foreach ([fn () => $n->repeticoes->atualizar($beto, $id, ['titulo' => 'X', 'dias' => ['terca'], 'hora' => '09:00'], $agora),
        fn () => $n->repeticoes->alternar($beto, $id, false, $agora), fn () => $n->repeticoes->excluir($beto, $id)] as $f) {
        lanca($f, 'não encontrada');
    }
    eq([], $n->repeticoes->listar($beto, $ana['id'], $agora), 'gestor nao ve a de outro');
    $deBeto = rep_nova($n, $beto, ['dono_id' => $ana['id']]);
    eq([$deBeto], array_column($n->repeticoes->listar($beto, null, $agora), 'id'), 'gestor sempre cria para si');
    rep_nova($n, $admin, ['dono_id' => $ana['id'], 'titulo' => 'Do admin']);
    eq(2, count($n->repeticoes->listar($admin, $ana['id'], $agora)));
});

t('repetir: a partir de uma tarefa aberta, ela ja vira a da vez (com cliente e prioridade)', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $n->pdo->exec('UPDATE automacoes SET ativa = 0');
    $tid = $n->tarefas->criar($ana, ['titulo' => 'Ligar', 'lista_id' => 2, 'prioridade' => 2, 'cliente_id' => $ids['bill']]);
    $id = $n->repeticoes->criar($ana, ['tarefa_id' => $tid, 'dias' => ['segunda'], 'hora' => '08:00'], rep_em('2026-11-08 10:00:00'));
    eq($id, $n->tarefas->obter($ana, $tid)['repeticao_id']);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    eq(1, count(rep_tarefas($n, 'Ligar')));
    $n->tarefas->moverPorTipo($ana, $tid, 'fechado');
    $n->automacoes->tick(rep_em('2026-11-16 08:00:00'));
    $nova = rep_tarefas($n, 'Ligar')[1];
    eq([$ids['bill'], 2], [(int) $nova['cliente_id'], (int) $nova['prioridade']]);
    lanca(fn () => $n->repeticoes->criar($ana, ['tarefa_id' => $tid, 'dias' => ['terca'], 'hora' => '08:00'], rep_em('2026-11-16 09:00:00')), 'já repete');
    lanca(fn () => $n->repeticoes->criar($beto, ['tarefa_id' => $tid, 'dias' => ['terca'], 'hora' => '08:00'], rep_em('2026-11-16 09:00:00')), 'não encontrada');
    // admin repete a tarefa da Ana: a repeticao e da Ana
    $t2 = $n->tarefas->criar($ana, ['titulo' => 'Outra', 'lista_id' => 2]);
    $r2 = $n->repeticoes->criar($admin, ['tarefa_id' => $t2, 'dias' => ['terca'], 'hora' => '08:00'], rep_em('2026-11-16 09:00:00'));
    ok(in_array($r2, array_column($n->repeticoes->listar($ana, null, rep_em('2026-11-16 09:00:00')), 'id'), true));
});

t('repetir: dono desativado, cliente parado ou que mudou de gestor nao geram tarefa', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $n->pdo->exec('UPDATE automacoes SET ativa = 0');
    rep_nova($n, $ana, ['titulo' => 'A', 'cliente_id' => $ids['bill']]);
    rep_nova($n, $ana, ['titulo' => 'B', 'cliente_id' => $ids['lav']]);
    rep_nova($n, $beto, ['titulo' => 'C']);
    $n->pdo->prepare('UPDATE clientes SET gestor_id = ? WHERE id = ?')->execute([$beto['id'], $ids['bill']]);
    $n->pdo->prepare("UPDATE clientes SET status = 'inativo' WHERE id = ?")->execute([$ids['lav']]);
    $n->auth->definirAtivo($beto['id'], false);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    foreach (['A', 'B', 'C'] as $x) {
        eq(0, count(rep_tarefas($n, $x)), $x);
    }
    foreach ($n->repeticoes->listar($ana, null, rep_em('2026-11-09 08:00:00')) as $r) {
        ok($r['aviso'] !== '', 'a lista diz por que parou');
    }
});

t('repetir: validacoes e excluir sem apagar as tarefas', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    lanca(fn () => rep_nova($n, $ana, ['titulo' => ' ']), 'título');
    lanca(fn () => rep_nova($n, $ana, ['dias' => []]), 'dia da semana');
    lanca(fn () => rep_nova($n, $ana, ['dias' => ['sabado']]), 'dia da semana');
    lanca(fn () => rep_nova($n, $ana, ['hora' => '25:00']), 'HH:MM');
    lanca(fn () => rep_nova($n, $ana, ['cliente_id' => $ids['db']]), 'cliente');
    lanca(fn () => rep_nova($n, $ana, ['prioridade' => 9]), 'prioridade');
    $id = rep_nova($n, $ana);
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    $n->repeticoes->excluir($ana, $id);
    $ts = rep_tarefas($n);
    eq([1, null], [count($ts), $ts[0]['repeticao_id']]);
});

t('repetir: uma com defeito nao para as outras', function (): void {
    [$n, , $ana] = nucleo_teste();
    $ruim = rep_nova($n, $ana, ['titulo' => 'Ruim']);
    rep_nova($n, $ana);
    $n->pdo->exec("UPDATE repeticoes SET titulo = '' WHERE id = $ruim");
    $n->automacoes->tick(rep_em('2026-11-09 08:00:00'));
    eq(1, count(rep_tarefas($n)));
    $n->pdo->exec("UPDATE repeticoes SET titulo = 'Ruim' WHERE id = $ruim");
    $n->automacoes->tick(rep_em('2026-11-09 08:05:00'));
    eq(1, count(rep_tarefas($n, 'Ruim')), 'tenta de novo no mesmo dia');
});

t('repetir: o banco da versao 49 ganha a tabela sem perder tarefas', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = $n->tarefas->criar($ana, ['titulo' => 'Fica', 'lista_id' => 2]);
    $n->pdo->exec('PRAGMA foreign_keys = OFF; DROP TABLE repeticoes; ALTER TABLE tarefas DROP COLUMN repeticao_id; PRAGMA user_version = 49; PRAGMA foreign_keys = ON');
    Db::migrate($n->pdo);
    eq('Fica', $n->tarefas->obter($ana, $id)['titulo']);
    ok(rep_nova($n, $ana) > 0);
});
