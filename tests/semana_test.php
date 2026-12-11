<?php

declare(strict_types=1);

// Minha semana: carteira do gestor por dia (11/12/2026).

function semana_cenario(): array
{
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $ids = [
        'bill' => $n->clientes->criar($ana, ['nome' => 'BILL', 'dias' => ['segunda', 'quarta'], 'turno' => 'manha', 'meta_conta_id' => '1234567890']),
        'lav' => $n->clientes->criar($ana, ['nome' => 'LAVANDERIA', 'dias' => ['sexta'], 'turno' => 'tarde']),
        'sem' => $n->clientes->criar($ana, ['nome' => 'SEM DIA', 'dias' => [], 'status' => 'ativo']),
        'novo' => $n->clientes->criar($ana, ['nome' => 'NOVO', 'dias' => [], 'status' => 'novo']),
        'inat' => $n->clientes->criar($ana, ['nome' => 'INATIVO', 'dias' => ['terca'], 'status' => 'inativo']),
        'desl' => $n->clientes->criar($ana, ['nome' => 'DESLIGADO', 'dias' => [], 'status' => 'desligado']),
        'db' => $n->clientes->criar($beto, ['nome' => 'DB', 'dias' => ['terca'], 'turno' => 'manha']),
    ];

    return [$n, $admin, $ana, $beto, $ids];
}

function semana_dias(Nucleo $n, int $id): string
{
    $st = $n->pdo->prepare('SELECT dias FROM clientes WHERE id = ?');
    $st->execute([$id]);

    return (string) $st->fetchColumn();
}

function semana_status(Nucleo $n, int $id): string
{
    $st = $n->pdo->prepare('SELECT status FROM clientes WHERE id = ?');
    $st->execute([$id]);

    return (string) $st->fetchColumn();
}

function semana_eventos(Nucleo $n, int $id): array
{
    $st = $n->pdo->prepare('SELECT tipo, dia, motivo, autor_id FROM cliente_eventos WHERE cliente_id = ? ORDER BY id');
    $st->execute([$id]);

    return $st->fetchAll();
}

t('semana mostra só os clientes do gestor, por dia, e os sem dia', function (): void {
    [$n, , $ana, , $ids] = semana_cenario();
    $s = $n->semana->semana($ana);
    eq(['id' => $ana['id'], 'nome' => 'Ana'], $s['gestor']);
    eq(['segunda', 'terca', 'quarta', 'quinta', 'sexta'], array_keys($s['dias']));
    eq(['BILL'], array_column($s['dias']['segunda'], 'nome'));
    eq(['BILL'], array_column($s['dias']['quarta'], 'nome'));
    eq([], $s['dias']['terca'], 'inativo não aparece');
    eq(['LAVANDERIA'], array_column($s['dias']['sexta'], 'nome'));
    eq(['SEM DIA'], array_column($s['sem_dia'], 'nome'));
    $bill = $s['dias']['segunda'][0];
    eq(['segunda', 'quarta'], $bill['dias']);
    eq('manha', $bill['turno']);
    eq(true, $bill['pronto']);
    eq(false, $s['dias']['sexta'][0]['pronto']);
});

t('semana: admin escolhe o gestor', function (): void {
    [$n, $admin, , $beto] = semana_cenario();
    $s = $n->semana->semana($admin, (int) $beto['id']);
    eq('Beto', $s['gestor']['nome']);
    eq(['DB'], array_column($s['dias']['terca'], 'nome'));
});

t('candidatos: só do gestor, sem desligado, sem quem já tem o dia', function (): void {
    [$n, , $ana] = semana_cenario();
    eq(['INATIVO', 'LAVANDERIA', 'NOVO', 'SEM DIA'], array_column($n->semana->candidatos($ana, 'segunda'), 'nome'));
    eq(['BILL', 'INATIVO', 'LAVANDERIA', 'NOVO', 'SEM DIA'], array_column($n->semana->candidatos($ana, 'quinta'), 'nome'));
    lanca(fn () => $n->semana->candidatos($ana, 'sabado'), 'dia');
});

t('adicionar: põe o dia, ajusta turno e reativa novo/inativo', function (): void {
    [$n, , $ana, , $ids] = semana_cenario();
    $c = $n->semana->adicionar($ana, $ids['novo'], 'quinta', 'tarde');
    eq('ativo', semana_status($n, $ids['novo']));
    eq('quinta', semana_dias($n, $ids['novo']));
    eq('tarde', $c['turno']);
    eq(['quinta'], $c['dias']);
    eq('ativo', $c['status']);
    eq([['tipo' => 'entrou_semana', 'dia' => 'quinta', 'motivo' => '', 'autor_id' => (int) $ana['id']]], semana_eventos($n, $ids['novo']));
    $n->semana->adicionar($ana, $ids['inat'], 'segunda', 'manha');
    eq('ativo', semana_status($n, $ids['inat']));
    eq('segunda,terca', semana_dias($n, $ids['inat']), 'ordem da semana');
});

t('adicionar dia repetido ou dia inválido recusa', function (): void {
    [$n, , $ana, , $ids] = semana_cenario();
    lanca(fn () => $n->semana->adicionar($ana, $ids['bill'], 'segunda', 'manha'), 'já está');
    lanca(fn () => $n->semana->adicionar($ana, $ids['bill'], 'sabado', 'manha'), 'dia');
    lanca(fn () => $n->semana->adicionar($ana, $ids['bill'], 'terca', 'fechamento'), 'urno');
    eq('segunda,quarta', semana_dias($n, $ids['bill']));
});

t('trocar e tirar mexem só no dia pedido', function (): void {
    [$n, , $ana, , $ids] = semana_cenario();
    $n->semana->trocar($ana, $ids['bill'], 'segunda', 'sexta', 'manha');
    eq('quarta,sexta', semana_dias($n, $ids['bill']));
    $n->semana->tirar($ana, $ids['bill'], 'quarta');
    eq('sexta', semana_dias($n, $ids['bill']));
    lanca(fn () => $n->semana->tirar($ana, $ids['bill'], 'terca'), 'não está');
    lanca(fn () => $n->semana->trocar($ana, $ids['bill'], 'terca', 'quinta', 'manha'), 'não está');
    lanca(fn () => $n->semana->trocar($ana, $ids['bill'], 'sexta', 'sexta', 'manha'), 'já está');
    eq([['tipo' => 'trocou_dia', 'dia' => 'sexta', 'motivo' => '', 'autor_id' => (int) $ana['id']], ['tipo' => 'tirou_dia', 'dia' => 'quarta', 'motivo' => '', 'autor_id' => (int) $ana['id']]], semana_eventos($n, $ids['bill']));
});

t('turno: troca só o turno (vale para todos os dias), mesmo com o cliente nos 5 dias; recusa turno igual ou inválido', function (): void {
    [$n, , $ana, $beto, $ids] = semana_cenario();
    foreach (['terca', 'quinta', 'sexta'] as $d) {
        $n->semana->adicionar($ana, $ids['bill'], $d, 'manha');
    }
    $n->pdo->exec('DELETE FROM cliente_eventos');
    $c = $n->semana->turno($ana, $ids['bill'], 'tarde');
    eq('tarde', $c['turno']);
    eq(['segunda', 'terca', 'quarta', 'quinta', 'sexta'], $c['dias'], 'dias não mudam');
    eq([['tipo' => 'trocou_dia', 'dia' => '', 'motivo' => 'turno: manhã → tarde', 'autor_id' => (int) $ana['id']]], semana_eventos($n, $ids['bill']));
    lanca(fn () => $n->semana->turno($ana, $ids['bill'], 'tarde'), 'já está');
    lanca(fn () => $n->semana->turno($ana, $ids['bill'], 'noite'), 'urno');
    lanca(fn () => $n->semana->turno($beto, $ids['bill'], 'manha'), 'outro gestor');
    eq('tarde', (string) $n->pdo->query('SELECT turno FROM clientes WHERE id = ' . $ids['bill'])->fetchColumn(), 'recusas não mexem');
    eq(1, count(semana_eventos($n, $ids['bill'])));
});

t('cliente saiu: inativo, sem dias, nota e evento; tarefa automática aberta sai, manual fica', function (): void {
    [$n, , $ana, , $ids] = semana_cenario();
    $lista = (int) $n->pdo->query('SELECT id FROM listas ORDER BY id LIMIT 1')->fetchColumn();
    $aberto = (int) $n->pdo->query("SELECT id FROM status WHERE tipo != 'fechado' ORDER BY id LIMIT 1")->fetchColumn();
    $fechado = (int) $n->pdo->query("SELECT id FROM status WHERE tipo = 'fechado' ORDER BY id LIMIT 1")->fetchColumn();
    $ins = $n->pdo->prepare("INSERT INTO tarefas (lista_id, status_id, titulo, cliente_id, origem_chave, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $ins->execute([$lista, $aberto, 'auto', $ids['bill'], 'auto:x', date(DATE_ATOM), date(DATE_ATOM)]);
    $ins->execute([$lista, $aberto, 'manual', $ids['bill'], null, date(DATE_ATOM), date(DATE_ATOM)]);
    $ins->execute([$lista, $fechado, 'auto feita', $ids['bill'], 'auto:y', date(DATE_ATOM), date(DATE_ATOM)]);
    lanca(fn () => $n->semana->saiu($ana, $ids['bill'], '  '), 'motivo');
    lanca(fn () => $n->semana->saiu($ana, $ids['bill'], str_repeat('x', 201)), 'motivo');
    eq('ativo', semana_status($n, $ids['bill']), 'recusa não mexe');
    $n->semana->saiu($ana, $ids['bill'], 'Cancelou o contrato');
    eq('inativo', semana_status($n, $ids['bill']));
    eq('', semana_dias($n, $ids['bill']));
    $titulos = $n->pdo->query('SELECT titulo FROM tarefas WHERE cliente_id = ' . $ids['bill'] . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    eq(['manual', 'auto feita'], $titulos);
    $notas = $n->clientes->notas($ana, $ids['bill']);
    ok(str_contains($notas[0]['texto'], 'Saiu da carteira em ') && str_contains($notas[0]['texto'], 'Cancelou o contrato · Ana'), 'nota: ' . $notas[0]['texto']);
    eq([['tipo' => 'saiu', 'dia' => '', 'motivo' => 'Cancelou o contrato', 'autor_id' => (int) $ana['id']]], semana_eventos($n, $ids['bill']));
});

t('gestor não mexe em cliente de outro gestor; admin mexe e fica como autor', function (): void {
    [$n, $admin, $ana, $beto, $ids] = semana_cenario();
    lanca(fn () => $n->semana->adicionar($beto, $ids['sem'], 'segunda', 'manha'), 'outro gestor');
    lanca(fn () => $n->semana->trocar($beto, $ids['bill'], 'segunda', 'sexta', 'manha'));
    lanca(fn () => $n->semana->tirar($beto, $ids['bill'], 'segunda'));
    lanca(fn () => $n->semana->saiu($beto, $ids['bill'], 'x'));
    $s = $n->semana->semana($beto, (int) $ana['id']);
    eq('Beto', $s['gestor']['nome'], 'gestor sempre ele mesmo');
    eq('segunda,quarta', semana_dias($n, $ids['bill']));
    try {
        $n->semana->adicionar($beto, $ids['sem'], 'segunda', 'manha');
    } catch (Throwable $e) {
        ok($e instanceof AcessoNegado, 'tipo da exceção');
    }
    $n->semana->saiu($admin, $ids['bill'], 'Pediu para sair');
    $saidas = $n->semana->saidas('2000-01-01');
    eq(1, count($saidas));
    eq('Admin', $saidas[0]['autor']);
    eq('BILL', $saidas[0]['nome']);
    eq('Pediu para sair', $saidas[0]['motivo']);
    eq([], $n->semana->saidas('2999-01-01'));
});
