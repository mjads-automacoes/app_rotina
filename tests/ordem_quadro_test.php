<?php

declare(strict_types=1);

/** Ana com tarefas A, B, C, D em "A fazer" (lista 2), prazos crescentes. */
function quadro_ana(): array
{
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $ids = [];
    foreach (['A' => '2027-01-01', 'B' => '2027-01-02', 'C' => '2027-01-03', 'D' => '2027-01-04'] as $t => $prazo) {
        $ids[$t] = $n->tarefas->criar($ana, ['titulo' => $t, 'lista_id' => 2, 'prazo' => $prazo]);
    }
    $ver = static fn (): string => implode('', array_column($n->tarefas->listar($ana, ['ordem' => 'quadro', 'abertas' => 1]), 'titulo'));

    return [$n, $admin, $ana, $beto, $ids, $ver];
}

t('ordem do quadro: sem posicao segue o prazo; antes_de e depois_de posicionam', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    eq('ABCD', $ver());
    eq(true, $n->tarefas->ordenarQuadro($ana, $i['C'], $i['A'], null));
    eq('CABD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['C'], null, $i['B']);
    eq('ABCD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['A'], null, null);
    eq('BCDA', $ver(), 'sem vizinho vai para o fim');
});

t('ordem do quadro: abaixo do ultimo posicionado continua automatico; nova entra depois; urgente no topo', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $n->tarefas->ordenarQuadro($ana, $i['C'], $i['A'], null);
    $n->tarefas->atualizar($ana, $i['D'], ['prazo' => '2026-12-31']);
    eq('CDAB', $ver());
    $n->tarefas->criar($ana, ['titulo' => 'N', 'lista_id' => 2, 'prazo' => '2026-12-30']);
    eq('CNDAB', $ver());
    $n->tarefas->criar($ana, ['titulo' => 'U', 'lista_id' => 2, 'prioridade' => 1]);
    eq('UCNDAB', $ver());
});

t('ordem do quadro: listas diferentes com o mesmo status ordenam juntas; escondidas mantem a ordem', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $x = $n->tarefas->criar($ana, ['titulo' => 'X', 'lista_id' => 1, 'prazo' => '2027-01-05']);
    $n->tarefas->ordenarQuadro($ana, $x, $i['B'], null);
    eq('AXBCD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['D'], $x, null); // na tela filtrada so aparecem X e D
    eq('ADXBC', $ver());
});

t('ordem do quadro: vizinho que saiu da coluna nao da erro', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $n->tarefas->moverPorTipo($ana, $i['B'], 'fechado');
    eq(true, $n->tarefas->ordenarQuadro($ana, $i['A'], $i['B'], null));
    eq('CDA', $ver());
});

t('ordem do quadro: trocar de coluna solta na posicao; por outro caminho zera', function (): void {
    [$n, , $ana, , $i] = quadro_ana();
    $exec = array_values(array_filter($n->listas->obter(2)['status'], static fn (array $s): bool => $s['nome'] === 'Em execução'))[0]['id'];
    $n->tarefas->mover($ana, $i['A'], $exec);
    $n->tarefas->ordenarQuadro($ana, $i['D'], $i['A'], null, $exec);
    $nomes = array_column($n->tarefas->listar($ana, ['ordem' => 'quadro', 'status_id' => $exec]), 'titulo');
    eq(['D', 'A'], $nomes);
    $n->tarefas->moverPorTipo($ana, $i['D'], 'aberto');
    eq(null, $n->tarefas->obter($ana, $i['D'])['ordem_quadro']);
});

t('ordem do quadro: so o responsavel e o admin; trocar o responsavel zera a posicao', function (): void {
    [$n, $admin, $ana, $beto, $i] = quadro_ana();
    eq(true, $n->tarefas->ordenarQuadro($admin, $i['C'], $i['A'], null));
    $n->tarefas->atualizar($admin, $i['C'], ['responsavel_id' => $beto['id']]);
    eq(null, $n->tarefas->obter($admin, $i['C'])['ordem_quadro']);
    // Ana criou a tarefa, entao ainda a ve, mas o quadro agora e do Beto
    lanca(fn () => $n->tarefas->ordenarQuadro($ana, $i['C'], null, null), 'Só o responsável');
    $exec = array_values(array_filter($n->listas->obter(2)['status'], static fn (array $s): bool => $s['nome'] === 'Em execução'))[0]['id'];
    eq(false, $n->tarefas->ordenarQuadro($ana, $i['C'], null, null, $exec), 'a coluna muda, a ordem nao');
    eq($exec, $n->tarefas->obter($ana, $i['C'])['status_id']);
});

t('ordem do quadro: mover para cima ou para o meio de urgentes sem posicao', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $u = $n->tarefas->criar($ana, ['titulo' => 'U', 'lista_id' => 2, 'prioridade' => 1, 'prazo' => '2027-01-08']);
    $v = $n->tarefas->criar($ana, ['titulo' => 'V', 'lista_id' => 2, 'prioridade' => 1, 'prazo' => '2027-01-09']);
    eq('UVABCD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['C'], $v, null);
    eq('UCVABD', $ver(), 'entre duas urgentes');
    $n->tarefas->ordenarQuadro($ana, $i['D'], $u, null);
    eq('DUCVAB', $ver(), 'topo');
});
