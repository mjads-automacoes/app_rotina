<?php

declare(strict_types=1);

// Painel da operação na Visão geral (24/12/2026): números, atenção, agentes, criativos, social e pendências.

/** Insere uma linha na tabela e devolve o id. */
function pn_ins(PDO $pdo, string $tabela, array $d): int
{
    $pdo->prepare("INSERT INTO $tabela (" . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));

    return (int) $pdo->lastInsertId();
}

function pn_agora(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-24T10:00:00-03:00');
}

function pn_pedido(PDO $pdo, string $agente, string $status, ?int $cliente, array $mais = []): int
{
    return pn_ins($pdo, 'pedidos', $mais + ['agente' => $agente, 'tipo' => 'criativos', 'cliente_id' => $cliente, 'prazo' => '2026-12-30', 'status' => $status,
        'criado_em' => '2026-12-20T09:00:00-03:00', 'atualizado_em' => '2026-12-22T09:00:00-03:00']);
}

function pn_entrega(PDO $pdo, int $pedido, string $quando): void
{
    pn_ins($pdo, 'pedido_eventos', ['pedido_id' => $pedido, 'tipo' => 'entrega', 'criado_em' => $quando]);
}

function pn_analise(PDO $pdo, int $cliente, string $data, string $nivel): void
{
    pn_ins($pdo, 'analises', ['data' => $data, 'cliente_id' => $cliente, 'nivel' => $nivel, 'criado_em' => $data . 'T08:00:00-03:00']);
}

function pn_cartao(PDO $pdo, string $tipo, int $cliente, string $coluna, array $mais = []): int
{
    return pn_ins($pdo, 'esteira', $mais + ['tipo' => $tipo, 'cliente_id' => $cliente, 'coluna' => $coluna, 'criado_em' => '2026-12-20T09:00:00-03:00', 'atualizado_em' => '2026-12-22T09:00:00-03:00']);
}

function pn_grupo(array $p, string $id): array
{
    return array_column($p['grupos'], null, 'id')[$id];
}

t('painel: clientes ativos, novos pelo onboarding feito e churns do mes', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    $pdo = $n->pdo;
    $c = $n->painel->clientes('2026-12', null, pn_agora());
    eq(3, $c['ativos'], 'novo nao conta');
    eq(null, $c['desde'], 'sem foto da carteira, sem historico');
    eq([], $c['meses']);
    pn_ins($pdo, 'metas_carteira', ['data' => '2026-12-14', 'cliente_id' => $ids['bill'], 'gestor_id' => $ana['id']]);
    pn_ins($pdo, 'meta', ['chave' => 'onboarding:' . $ids['novo'], 'valor' => '{"feito_em":"2026-12-10T10:00:00-03:00"}']);
    pn_ins($pdo, 'meta', ['chave' => 'onboarding:' . $ids['pausado'], 'valor' => '{"feito_em":"2027-01-01T01:30:00+00:00"}']);
    pn_ins($pdo, 'meta', ['chave' => 'onboarding:' . $ids['db'], 'valor' => '{"feito_em":"2026-11-30T10:00:00-03:00"}']);
    pn_ins($pdo, 'meta', ['chave' => 'onboarding:99999', 'valor' => '{"feito_em":"2026-12-10T10:00:00-03:00"}']); // cliente apagado
    foreach ([['pendente', $ana], ['operacao', $beto], ['cancelado', $ana], ['desfeito', $ana]] as [$estado, $g]) {
        pn_ins($pdo, 'metas_churn', ['cliente_id' => $ids['bill'], 'gestor_id' => $g['id'], 'mes' => '2026-12', 'desde' => '2026-12-15', 'estado' => $estado]);
    }
    $pdo->exec("UPDATE clientes SET status = 'churn' WHERE id = " . $ids['bill']);
    $c = $n->painel->clientes('2026-12', null, pn_agora());
    eq([2, 2, 2, 1], [$c['ativos'], $c['novos'], $c['churns'], $c['churns_sem_motivo']]);
    eq('2026-12', $c['desde']);
    eq([['mes' => '2026-12', 'novos' => 2, 'churns' => 2]], $c['meses']);
    eq(1, $n->painel->clientes('2026-11', null, pn_agora())['novos']);
    $a = $n->painel->clientes('2026-12', (int) $ana['id'], pn_agora());
    eq([1, 2, 1], [$a['ativos'], $a['novos'], $a['churns']], 'so a Ana');
    $jul = $n->painel->clientes('2027-07', null, new DateTimeImmutable('2027-07-10T10:00:00-03:00'));
    eq(['2027-02', '2027-07'], [$jul['meses'][0]['mes'], end($jul['meses'])['mes']], 'no maximo 6 meses');
});

t('painel: em atencao junta alerta e vermelho sem repetir; analise velha fica sem leitura', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $pdo = $n->pdo;
    $pdo->exec("UPDATE clientes SET status = 'alerta' WHERE id = " . $ids['bill']);
    foreach (['2026-12-20' => 'verde', '2026-12-22' => 'vermelho', '2026-12-23' => 'vermelho', '2026-12-24' => 'vermelho'] as $d => $nivel) {
        pn_analise($pdo, $ids['bill'], $d, $nivel);
    }
    pn_analise($pdo, $ids['lav'], '2026-12-16', 'vermelho'); // 8 dias
    pn_analise($pdo, $ids['db'], '2026-12-17', 'amarelo'); // 7 dias
    $a = $n->painel->atencao(null, pn_agora());
    eq(1, $a['total']);
    eq(['vermelho' => 1, 'amarelo' => 1, 'verde' => 0, 'sem_leitura' => 1], $a['semaforo']);
    eq(['BILL BORRACHA', 'alerta', 2, 'Ana'], [$a['lista'][0]['nome'], $a['lista'][0]['motivo'], $a['lista'][0]['dias'], $a['lista'][0]['gestor']]);
    pn_analise($pdo, $ids['db'], '2026-12-24', 'vermelho');
    $a = $n->painel->atencao(null, pn_agora());
    eq(2, $a['total']);
    eq(1, $n->painel->atencao((int) $ana['id'], pn_agora())['total']);
});

t('painel: agentes contam a primeira entrega, no mes de Sao Paulo, sem social', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    $pdo = $n->pdo;
    $p = pn_pedido($pdo, 'criativos', 'concluido', $ids['bill']);
    pn_entrega($pdo, $p, '2026-11-30T10:00:00-03:00');
    pn_entrega($pdo, $p, '2026-12-05T10:00:00-03:00');
    $v = pn_pedido($pdo, 'criativos', 'para_aprovacao', $ids['db'], ['tipo' => 'video']);
    pn_entrega($pdo, $v, '2027-01-01T01:30:00+00:00');
    pn_pedido($pdo, 'dev_sites', 'ajuste', null, ['solicitante_id' => $ana['id']]);
    pn_pedido($pdo, 'social_media', 'a_fazer', $ids['bill']);
    eq(1, $n->painel->agentes('2026-11', null)['criativos']['entregas']);
    $a = $n->painel->agentes('2026-12', null);
    eq(['criativos', 'dev_sites', 'gestor_trafego'], array_keys($a));
    eq(['entregas' => 1, 'fila' => 0, 'produzindo' => 0, 'esperando' => 1], $a['criativos']);
    eq(1, $a['dev_sites']['produzindo']);
    eq(1, $n->painel->agentes('2026-12', (int) $ana['id'])['dev_sites']['produzindo'], 'pedido sem cliente segue quem pediu');
    eq(0, $n->painel->agentes('2026-12', (int) $ana['id'])['criativos']['entregas']);
    eq(0, $n->painel->agentes('2026-12', (int) $beto['id'])['dev_sites']['produzindo']);
    $pdo->exec("UPDATE clientes SET status = 'desligado' WHERE id = " . $ids['db']);
    eq(0, $n->painel->agentes('2026-12', null)['criativos']['esperando'], 'desligado sai do agora');
});

t('painel: criativos por semana, com semana vazia em zero e sem semana futura', function (): void {
    [$n, , , , $ids] = cenario_auto();
    foreach ([['video', '2026-12-08'], ['criativos', '2026-12-08'], ['criativos', '2026-12-13'], ['criativos', '2026-12-22']] as [$tipo, $dia]) {
        pn_entrega($n->pdo, pn_pedido($n->pdo, 'criativos', 'concluido', $ids['bill'], ['tipo' => $tipo]), $dia . 'T20:00:00-03:00');
    }
    eq([
        ['semana' => '2026-12-01', 'imagem' => 0, 'video' => 0],
        ['semana' => '2026-12-07', 'imagem' => 2, 'video' => 1],
        ['semana' => '2026-12-14', 'imagem' => 0, 'video' => 0],
        ['semana' => '2026-12-21', 'imagem' => 1, 'video' => 0],
    ], $n->painel->criativos('2026-12', null, pn_agora()));
});

t('painel: social por etapa sem cancelado e media da pesquisa', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $s = $n->painel->social('2026-12', null);
    eq([null, 0], [$s['nota'], $s['respostas']]);
    pn_cartao($n->pdo, 'social', $ids['bill'], 'aprovacao');
    pn_cartao($n->pdo, 'social', $ids['db'], 'aprovacao');
    pn_cartao($n->pdo, 'social', $ids['lav'], 'cancelado');
    foreach ([['bill', 10], ['db', 8], ['lav', null]] as [$c, $nota]) {
        pn_ins($n->pdo, 'pesquisas_social', ['cliente_id' => $ids[$c], 'mes' => '2026-12', 'token' => $c, 'criada_em' => 'x', 'nota' => $nota, 'respondida_em' => $nota === null ? null : 'x']);
    }
    $s = $n->painel->social('2026-12', null);
    $e = array_column($s['etapas'], 'total', 'id');
    eq(2, $e['aprovacao']);
    ok(!isset($e['cancelado']), 'sem cancelado');
    eq([9.0, 2], [$s['nota'], $s['respostas']]);
    eq(1, array_column($n->painel->social('2026-12', (int) $ana['id'])['etapas'], 'total', 'id')['aprovacao']);
});

t('painel: pendencias por quem resolve', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $pdo = $n->pdo;
    eq(0, $n->painel->pendencias(null, pn_agora())['total']);
    pn_pedido($pdo, 'criativos', 'para_aprovacao', $ids['bill']);
    pn_pedido($pdo, 'social_media', 'para_aprovacao', $ids['bill'], ['prazo' => '2026-12-01']);
    pn_pedido($pdo, 'criativos', 'a_fazer', $ids['lav'], ['prazo' => '2026-12-23']);
    pn_pedido($pdo, 'criativos', 'a_fazer', $ids['lav'], ['prazo' => '2026-12-24']);
    pn_pedido($pdo, 'dev_sites', 'para_aprovacao', $ids['db']);
    pn_cartao($pdo, 'site', $ids['db'], 'previa', ['prazo' => '2026-12-30']);
    pn_cartao($pdo, 'site', $ids['bill'], 'em_producao', ['prazo' => '2026-12-30']);
    pn_cartao($pdo, 'google', $ids['bill'], 'proposta', ['prazo' => '2026-12-20']);
    pn_cartao($pdo, 'social', $ids['bill'], 'aprovacao', ['semana' => '2026-12-21']);
    pn_cartao($pdo, 'social', $ids['db'], 'falta_dado', ['semana' => '2026-12-14']);
    pn_ins($pdo, 'metas_churn', ['cliente_id' => $ids['novo'], 'gestor_id' => $ana['id'], 'mes' => '2026-12', 'desde' => '2026-12-20', 'estado' => 'pendente', 'observacao' => 'segredo']);
    $n->tarefas->criar($ana, ['titulo' => 'Ligar', 'prazo' => '2026-12-20', 'responsavel_id' => $ana['id']]);
    $n->tarefas->criar($admin, ['titulo' => 'Do dono', 'prazo' => '2026-12-20', 'responsavel_id' => $admin['id']]);
    $p = $n->painel->pendencias(null, pn_agora());
    eq(['gestores', 'social', 'escritorio', 'diretoria'], array_column($p['grupos'], 'id'));
    $g = pn_grupo($p, 'gestores');
    eq(4, $g['total'], 'criativo, site, google e a tarefa da Ana: ' . json_encode(array_column($g['itens'], 'texto')));
    eq(2, $g['vencidas']);
    ok($g['itens'][0]['vencida'] && $g['itens'][1]['vencida'] && !$g['itens'][2]['vencida'], 'vencidas primeiro');
    eq([2, 1], [pn_grupo($p, 'social')['total'], pn_grupo($p, 'social')['vencidas']]);
    eq(1, pn_grupo($p, 'escritorio')['total']);
    eq(1, pn_grupo($p, 'escritorio')['itens'][0]['dias']);
    eq(1, pn_grupo($p, 'diretoria')['total']);
    ok(!str_contains((string) json_encode($p), 'segredo'), 'a observacao do churn nao sai daqui');
    eq([8, 4], [$p['total'], $p['vencidas']]);
    $b = $n->painel->pendencias((int) $beto['id'], pn_agora());
    eq([1, 1, 0, 0], array_column($b['grupos'], 'total'));
    $pdo->exec("UPDATE clientes SET status = 'desligado' WHERE id = " . $ids['db']);
    eq(0, $n->painel->pendencias((int) $beto['id'], pn_agora())['total'], 'desligado fica fora');
});

t('painel: a lista de pendencias mostra 30 e o total certo', function (): void {
    [$n, , , , $ids] = cenario_auto();
    for ($i = 0; $i < 35; $i++) {
        pn_pedido($n->pdo, 'criativos', 'para_aprovacao', $ids['bill']);
    }
    $g = pn_grupo($n->painel->pendencias(null, pn_agora()), 'gestores');
    eq([35, 30], [$g['total'], count($g['itens'])]);
});
