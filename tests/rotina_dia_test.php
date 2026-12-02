<?php

declare(strict_types=1);

// Rotina do dia: tarefas com turno e prazo, agrupadas por dia/turno (checklist x clientes), concluir e historico.

function cenario_dia(): array
{
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $n->automacoes->tick(new DateTimeImmutable(SEGUNDA_6H));

    return [$n, $admin, $ana, $beto, $ids];
}

t('a rotina da semana separa checklist (sem cliente) e clientes por turno', function (): void {
    [$n, , $ana] = cenario_dia();
    $d = $n->rotina->dia($ana, '2026-11-09');
    eq(['2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13'], array_keys($d['semana']));
    $seg = $d['semana']['2026-11-09'];
    eq('segunda', $seg['dia']);
    eq(['manha', 'tarde', 'fechamento'], array_keys($seg['turnos']));
    eq(['❗REVISAR CLIENTE - BILL BORRACHA'], array_column($seg['turnos']['manha']['clientes'], 'titulo'));
    eq(['❗REVISAR CLIENTE - LAVANDERIA'], array_column($seg['turnos']['tarde']['clientes'], 'titulo'));
    eq(4, count($seg['turnos']['manha']['checklist']));
    eq(2, count($seg['turnos']['fechamento']['checklist']));
    eq(2 + 9, $seg['total'], '2 clientes + 9 itens de checklist');
    eq(0, $seg['feitas']);
    eq([], $d['semana']['2026-11-10']['turnos']['manha']['clientes'], 'terca ainda nao foi gerada');
});

t('o item de cliente traz a descricao e o link do cadastro do cliente', function (): void {
    [$n, , $ana, , $ids] = cenario_dia();
    $n->clientes->atualizar($ana, $ids['bill'], ['descricao' => 'Revisar campanhas', 'link' => 'https://exemplo.com/bill']);
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    eq('Revisar campanhas', $item['cliente_descricao']);
    eq('https://exemplo.com/bill', $item['cliente_link']);
    eq('BILL BORRACHA', $item['cliente_nome']);
    eq('aberto', $item['status_tipo']);
});

t('gestor so ve a propria rotina; admin escolhe o gestor', function (): void {
    [$n, $admin, $ana, $beto] = cenario_dia();
    $titulos = static fn (array $d): array => array_column($d['semana']['2026-11-09']['turnos']['manha']['clientes'], 'titulo');
    eq(['❗REVISAR CLIENTE - BILL BORRACHA'], $titulos($n->rotina->dia($ana, '2026-11-09')));
    eq([], $titulos($n->rotina->dia($beto, '2026-11-09')), 'Beto nao tem cliente na segunda');
    eq(['❗REVISAR CLIENTE - BILL BORRACHA'], $titulos($n->rotina->dia($ana, '2026-11-09', $beto['id'])), 'gestor ignora o gestor pedido: continua vendo a propria');
    eq(['❗REVISAR CLIENTE - BILL BORRACHA'], $titulos($n->rotina->dia($admin, '2026-11-09', $ana['id'])));
});

t('iniciar e concluir andam o status, contam no progresso e a nota vira comentario', function (): void {
    [$n, , $ana] = cenario_dia();
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    $n->rotina->iniciar($ana, $item['id']);
    eq('andamento', $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0]['status_tipo']);
    $n->rotina->concluir($ana, $item['id'], 'Ajustei o orçamento');
    $d = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09'];
    eq('fechado', $d['turnos']['manha']['clientes'][0]['status_tipo']);
    eq(1, $d['feitas']);
    $t = $n->tarefas->obter($ana, $item['id']);
    eq('Ajustei o orçamento', $t['atividades'][array_key_last($t['atividades'])]['texto']);
    $n->rotina->reabrir($ana, $item['id']);
    eq(0, $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['feitas']);
});

t('outro gestor nao conclui a tarefa alheia', function (): void {
    [$n, , $ana, $beto] = cenario_dia();
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    lanca(fn () => $n->rotina->concluir($beto, $item['id'], ''), 'não encontrada');
});

t('gerar do dia cria a rotina sob demanda e e idempotente', function (): void {
    [$n, , $ana] = cenario_auto();
    $r = $n->rotina->gerarDoDia(new DateTimeImmutable('2026-11-09 03:00:00'));
    ok($r['tarefas_criadas'] > 0);
    eq(0, $n->rotina->gerarDoDia(new DateTimeImmutable('2026-11-09 03:05:00'))['tarefas_criadas']);
    eq(1, count($n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes']));
});


t('sabado mostra a semana seguinte', function (): void {
    [$n, , $ana] = cenario_dia();
    eq('2026-11-16', array_key_first($n->rotina->dia($ana, '2026-11-14')['semana']));
});

t('cliente so conta como concluido quando todas as tarefas dele do dia terminam', function (): void {
    [$n, , $ana] = cenario_dia();
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    $extra = $n->tarefas->criar($ana, ['titulo' => 'Revisar criativos', 'lista_id' => 2, 'cliente_id' => $item['cliente_id'], 'prazo' => '2026-11-09']);
    $n->rotina->concluir($ana, $item['id']);
    $d = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09'];
    $c = $d['turnos']['manha']['clientes'][0];
    eq(['andamento', true], [$c['status_tipo'], $c['analise_feita']], 'analise feita, mas ainda ha tarefa aberta');
    eq(0, $d['feitas'], 'nao conta como concluido');
    $n->rotina->concluir($ana, $extra);
    $d = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09'];
    eq(['fechado', false], [$d['turnos']['manha']['clientes'][0]['status_tipo'], $d['turnos']['manha']['clientes'][0]['analise_feita']]);
    eq(1, $d['feitas']);
});

t('tempo de execucao do cliente: do Iniciar ate a ultima tarefa do dia concluida', function (): void {
    [$n, , $ana] = cenario_dia();
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    eq(null, $item['tempo_seg'], 'sem iniciar, sem tempo');
    $n->rotina->iniciar($ana, $item['id']);
    $n->pdo->prepare("UPDATE tarefas SET iniciada_em = '2026-11-09T08:00:00-03:00' WHERE id = ?")->execute([$item['id']]);
    $n->rotina->concluir($ana, $item['id']);
    $n->pdo->prepare("UPDATE tarefas SET concluida_em = '2026-11-09T08:42:00-03:00' WHERE id = ?")->execute([$item['id']]);
    $c = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    eq(['fechado', 42 * 60], [$c['status_tipo'], $c['tempo_seg']]);
    $n->rotina->reabrir($ana, $item['id']);
    eq(null, $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0]['tempo_seg'], 'reabrir zera');
});

t('arrastar pelos 6 pontinhos muda a ordem e o periodo do cliente', function (): void {
    [$n, , $ana] = cenario_dia();
    $seg = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos'];
    $bill = $seg['manha']['clientes'][0]['id'];
    $lav = $seg['tarde']['clientes'][0]['id'];
    $n->rotina->ordenar($ana, 'tarde', [$bill, $lav]);
    $seg = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos'];
    eq([], $seg['manha']['clientes']);
    eq(['❗REVISAR CLIENTE - BILL BORRACHA', '❗REVISAR CLIENTE - LAVANDERIA'], array_column($seg['tarde']['clientes'], 'titulo'));
    $n->rotina->ordenar($ana, 'tarde', [$lav, $bill]);
    eq(['❗REVISAR CLIENTE - LAVANDERIA', '❗REVISAR CLIENTE - BILL BORRACHA'], array_column($n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['tarde']['clientes'], 'titulo'));
    lanca(fn () => $n->rotina->ordenar($ana, 'madrugada', [$lav]));
});

t('visao geral: por pessoa, clientes do dia feitos/em andamento/nao comecados, checklist, atrasadas e situacao', function (): void {
    [$n, , $ana] = cenario_dia();
    $item = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'][0];
    $n->rotina->iniciar($ana, $item['id']);
    $vg = $n->rotina->visaoGeral(new DateTimeImmutable('2026-11-09T10:00:00-03:00'));
    $porNome = array_column($vg['pessoas'], null, 'nome');
    $a = $porNome['Ana'];
    eq(['total' => 2, 'feitos' => 0, 'andamento' => 1, 'parados' => 1], $a['clientes']);
    eq(9, $a['checklist']['total']);
    eq(0, $a['atrasadas']);
    eq('andamento', $a['situacao']);
    ok(!in_array('admin', array_column($vg['pessoas'], 'papel'), true), 'administradores ficam de fora');
    eq(['LAVANDERIA'], array_column($a['pendencias'], 'texto'), 'o cliente nao comecado aparece no que esta faltando');
    // no dia seguinte, o que ficou aberto vira atrasado
    $vg = $n->rotina->visaoGeral(new DateTimeImmutable('2026-11-10T10:00:00-03:00'));
    $a = array_column($vg['pessoas'], null, 'nome')['Ana'];
    eq(11, $a['atrasadas']);
    eq('atrasado', $a['situacao']);
    eq('atrasado', $vg['pessoas'][0]['situacao'], 'quem precisa de atencao vem primeiro');
    eq(11, $vg['resumo']['atrasadas'] - array_sum(array_column(array_filter($vg['pessoas'], static fn ($p) => $p['nome'] !== 'Ana'), 'atrasadas')));
});

t('cliente "Desligado da operacao": coluna oculta, sai da rotina e das automacoes; a importacao nao o tira de la', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_dia();
    ok(!empty(array_column($n->clientes->situacoes(), null, 'id')['desligado']['oculta']), 'existe e e oculta');
    ok(!in_array('desligado', Clientes::situacoesNaRotina($n->pdo), true));
    $antes = array_column($n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'], 'cliente_nome');
    ok(in_array('BILL BORRACHA', $antes, true));
    $n->clientes->atualizar($admin, $ids['bill'], ['status' => 'desligado']);
    $depois = array_column($n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09']['turnos']['manha']['clientes'], 'cliente_nome');
    ok(!in_array('BILL BORRACHA', $depois, true), 'some da rotina na hora');
    $vg = array_column($n->rotina->visaoGeral(new DateTimeImmutable('2026-11-09T10:00:00-03:00'))['pessoas'], null, 'nome')['Ana'];
    eq(1, $vg['clientes']['total'], 'nem na visao geral');
    // gatilho de evento nao age em tarefa de cliente desligado
    $n->automacoes->criar($admin, ['dono_id' => 0, 'nome' => 'Comenta', 'gatilho' => 'tarefa_criada', 'acoes' => [['tipo' => 'comentar', 'texto' => 'Oi']]]);
    $t = $n->tarefas->criar($admin, ['titulo' => 'x', 'cliente_id' => $ids['bill'], 'responsavel_id' => $ana['id']]);
    eq([], array_column(array_filter($n->tarefas->obter($admin, $t)['atividades'], fn ($a) => $a['tipo'] === 'comentario'), 'texto'));
});

t('migracao v22: clientes sem responsavel vao para "Desligado da operacao"', function (): void {
    $pdo = Db::open(':memory:');
    Db::migrate($pdo);
    $agora = date(DATE_ATOM);
    $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES ('A', 'a@x.com', 'x', 'admin', 1, ?)")->execute([$agora]);
    $pdo->prepare("INSERT INTO clientes (gestor_id, nome, status, criado_em, atualizado_em) VALUES (1, 'Com', 'ativo', ?, ?), (NULL, 'Sem', 'ativo', ?, ?)")->execute([$agora, $agora, $agora, $agora]);
    $m = new ReflectionMethod(Db::class, 'v22');
    $m->setAccessible(true);
    $m->invoke(null, $pdo);
    eq(['ativo', 'desligado'], $pdo->query('SELECT status FROM clientes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
});

t('clientes do dia: o cliente aparece uma vez por turno; a "Revisar Cliente" e a principal e as outras viram "+N"', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_dia();
    foreach (['RESOLVER ACESSOS - BILL', 'PREPARAR KICKOFF - BILL'] as $tit) {
        $n->tarefas->criar($admin, ['lista_id' => 1, 'titulo' => $tit, 'cliente_id' => $ids['bill'], 'responsavel_id' => $ana['id'], 'prazo' => '2026-11-09', 'turno' => 'manha']);
    }
    $d = $n->rotina->dia($ana, '2026-11-09')['semana']['2026-11-09'];
    $manha = $d['turnos']['manha']['clientes'];
    eq(['❗REVISAR CLIENTE - BILL BORRACHA'], array_column($manha, 'titulo'), 'uma linha so, a Revisar');
    eq(2, $manha[0]['outras']);
    eq(2 + 9 + 2, $d['total'], 'o progresso conta todas as tarefas');
});
