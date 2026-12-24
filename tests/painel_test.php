<?php

declare(strict_types=1);

// Painel da operação na Visão geral (24/12/2026): números, atenção, agentes, criativos, social e pendências.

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
    $n->tarefas->criar($ana, ['titulo' => 'Outra', 'prazo' => '2026-12-22', 'responsavel_id' => $ana['id']]);
    $g = pn_grupo($n->painel->pendencias(null, pn_agora()), 'gestores');
    eq([5, 4], [$g['total'], count($g['itens'])], 'as tarefas contam uma a uma, mas ficam numa linha por pessoa');
    $tar = array_values(array_filter($g['itens'], static fn (array $i): bool => $i['aba'] === 'rotina'))[0];
    eq(['2 tarefas atrasadas', 2, 4], [$tar['texto'], $tar['qtd'], $tar['dias']], 'dias = da mais antiga');
    $n->pdo->exec("DELETE FROM tarefas WHERE titulo = 'Outra'");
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

t('painel: novos e churns do mes com nome; motivo e observacao so quando pedidos', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    pn_ins($n->pdo, 'meta', ['chave' => 'onboarding:' . $ids['novo'], 'valor' => '{"feito_em":"2026-12-10T10:00:00-03:00"}']);
    pn_ins($n->pdo, 'metas_churn', ['cliente_id' => $ids['bill'], 'gestor_id' => $ana['id'], 'mes' => '2026-12', 'desde' => '2026-12-15', 'estado' => 'comercial', 'observacao' => 'segredo']);
    $m = $n->painel->movimento('2026-12', null, false);
    eq([['NOVO', 'Ana', '2026-12-10']], array_map(fn ($x) => [$x['nome'], $x['gestor'], $x['dia']], $m['novos']));
    eq([['BILL BORRACHA', '', '']], array_map(fn ($x) => [$x['nome'], $x['motivo'], $x['observacao']], $m['churns']));
    $adm = $n->painel->movimento('2026-12', null, true)['churns'][0];
    eq(['Comercial', 'segredo'], [$adm['motivo'], $adm['observacao']]);
    eq([], $n->painel->movimento('2026-11', null, true)['churns']);
});

t('grafico: colunas com uma marca por valor, zeros sem erro e texto escapado', function (): void {
    $svg = Grafico::colunas(['dez', 'jan'], [['nome' => 'Novos', 'classe' => 's1', 'valores' => [4, 0]], ['nome' => 'A<b>', 'classe' => 's2', 'valores' => [2, 1]]]);
    eq(3, substr_count($svg, 'data-dica='));
    ok(str_contains($svg, 'aria-label="dez: Novos 4, A&lt;b&gt; 2; jan: Novos 0, A&lt;b&gt; 1"'), $svg);
    ok(!str_contains($svg, '<b>') && !str_contains($svg, 'style='), 'escapado e sem estilo embutido');
    eq(0, substr_count(Grafico::colunas(['dez'], [['nome' => 'Novos', 'classe' => 's1', 'valores' => [0]]]), 'data-dica='));
    ok(str_contains(Grafico::colunas([], []), '<svg'), 'vazio nao quebra');
    ok(str_contains(Grafico::barras([['nome' => 'X & Y', 'valor' => 0]]), 'X &amp; Y'), 'barras com zero');
    eq(2, substr_count(Grafico::faixa([['nome' => 'Vermelho', 'classe' => 'vermelho', 'valor' => 1], ['nome' => 'Verde', 'classe' => 'verde', 'valor' => 3], ['nome' => 'Amarelo', 'classe' => 'amarelo', 'valor' => 0]]), 'data-dica='));
});

t('painel: cliente que voltou para o onboarding nao conta como ativo nem em atencao', function (): void {
    [$n, , , , $ids] = cenario_auto();
    $n->pdo->exec("UPDATE clientes SET em_onboarding = 1, status = 'alerta' WHERE id = " . $ids['bill']);
    eq(2, $n->painel->clientes('2026-12', null, pn_agora())['ativos']);
    $a = $n->painel->atencao(null, pn_agora());
    eq([0, 2], [$a['total'], array_sum($a['semaforo'])]);
});

t('painel: churn guarda o gestor da epoca e o link usa o gestor de hoje', function (): void {
    [$n, , $ana, $beto, $ids] = cenario_auto();
    pn_ins($n->pdo, 'metas_churn', ['cliente_id' => $ids['bill'], 'gestor_id' => $ana['id'], 'mes' => '2026-12', 'desde' => '2026-12-15', 'estado' => 'comercial']);
    $n->pdo->exec('UPDATE clientes SET gestor_id = ' . (int) $beto['id'] . ' WHERE id = ' . $ids['bill']);
    $c = $n->painel->movimento('2026-12', (int) $ana['id'], false)['churns'][0];
    eq(['Ana', (int) $beto['id']], [$c['gestor'], $c['gestor_id']]);
});

t('painel: primeiro mes com dado vem da entrega, do onboarding ou da carteira', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    eq(null, $n->painel->primeiroMes());
    pn_ins($n->pdo, 'metas_carteira', ['data' => '2026-12-14', 'cliente_id' => $ids['bill'], 'gestor_id' => $ana['id']]);
    eq('2026-12', $n->painel->primeiroMes());
    pn_entrega($n->pdo, pn_pedido($n->pdo, 'criativos', 'concluido', $ids['bill']), '2026-11-28T10:00:00-03:00');
    eq('2026-11', $n->painel->primeiroMes());
    pn_ins($n->pdo, 'meta', ['chave' => 'onboarding:' . $ids['novo'], 'valor' => '{"feito_em":"2026-10-10T10:00:00-03:00"}']);
    pn_ins($n->pdo, 'meta', ['chave' => 'onboarding:' . $ids['db'], 'valor' => '{"feito_em":"0 lixo"}']);
    eq('2026-10', $n->painel->primeiroMes());
});

t('painel: cartao parado conta desde que entrou na etapa, nao desde a ultima mexida', function (): void {
    [$n, , , , $ids] = cenario_auto();
    $extra = json_encode(['linha' => [['t' => '2026-12-14T09:00:00-03:00', 'quem' => 'Ana', 'texto' => '→ Prévia'], ['t' => '2026-12-22T09:00:00-03:00', 'quem' => 'Ana', 'texto' => 'Salvou o briefing do gestor']]]);
    pn_cartao($n->pdo, 'site', $ids['db'], 'previa', ['prazo' => '2026-12-30', 'extra' => $extra]);
    pn_cartao($n->pdo, 'google', $ids['db'], 'proposta', ['prazo' => '2026-12-30', 'extra' => $extra]);
    eq([10, 10], array_column(pn_grupo($n->painel->pendencias(null, pn_agora()), 'gestores')['itens'], 'dias'));
});
