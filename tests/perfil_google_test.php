<?php

declare(strict_types=1);

// Perfil da Empresa no Google (15/12/2026): todo cliente com onboarding feito recebe a otimização do perfil (esteira tipo 'google').

function pg_cliente(Nucleo $n, array $gestor, string $nome, string $entregavel = 'Tráfego', string $status = 'novo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids[$entregavel]]);
}

/** Cartão do cliente, já com a proposta gravada e em "Proposta pronta". */
function pg_com_proposta(Nucleo $n, array $admin, array $gestor, string $nome): int
{
    $c = pg_cliente($n, $gestor, $nome);
    $n->onboarding->concluir($gestor, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = array_column($n->perfilGoogle->cartoes($admin), 'id', 'cliente_nome')[$nome];
    $n->perfilGoogle->proposta($id, [
        ['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Oficina mecânica em Birigui.', 'modo' => 'api'],
        ['id' => 'nome', 'titulo' => 'Nome do negócio', 'texto' => 'Manter o nome real.', 'modo' => 'manual'],
    ]);
    $n->perfilGoogle->moverEscritorio($id, 'proposta', 'proposta pronta');

    return $id;
}

t('perfil google: onboarding feito cria cartão em Na fila com prazo de 3 dias úteis e a tarefa OTIMIZAR PERFIL GOOGLE', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Oficina Sexta', 'Tráfego');
    $criadas = $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00')); // sexta
    eq(true, in_array('OTIMIZAR PERFIL GOOGLE - OFICINA SEXTA', $criadas, true), 'tarefa criada');
    $g = $n->perfilGoogle->cartoes($admin);
    eq(1, count($g));
    eq(['na_fila', '2026-12-16', 'Ana'], [$g[0]['coluna'], $g[0]['prazo'], $g[0]['gestor_nome']]);
    $t = $n->pdo->query("SELECT responsavel_id FROM tarefas WHERE titulo = 'OTIMIZAR PERFIL GOOGLE - OFICINA SEXTA'")->fetchColumn();
    eq((int) $ana['id'], (int) $t, 'tarefa do gestor do cliente');
    eq(1, count($n->perfilGoogle->cartoes($admin)), 'não duplica ao chamar adicionar de novo');
    $n->perfilGoogle->adicionar($c);
    eq(1, count($n->perfilGoogle->cartoes($admin)));
});

t('perfil google: cliente antigo não entra sozinho; por_na_esteira só para admin', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Antigo', 'Tráfego + LP', 'ativo');
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-15 10:00'));
    eq([], $n->perfilGoogle->cartoes($admin), 'sincronizar não adiciona antigos');
    lanca(fn () => $n->perfilGoogle->porNaEsteira($ana, $c, new DateTimeImmutable('2026-12-15 10:00')), 'administrador');
    $n->perfilGoogle->porNaEsteira($admin, $c, new DateTimeImmutable('2026-12-15 10:00'));
    $g = $n->perfilGoogle->cartoes($admin);
    eq(['na_fila', '2026-12-18'], [$g[0]['coluna'], $g[0]['prazo']]);
});

t('perfil google: gestor vê só os seus; desligado vai para Não fazer; otimizado não volta', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $a = pg_cliente($n, $ana, 'Da Ana');
    $b = pg_cliente($n, $beto, 'Do Beto');
    $n->onboarding->concluir($ana, $a, new DateTimeImmutable('2026-12-11 10:00'));
    $n->onboarding->concluir($beto, $b, new DateTimeImmutable('2026-12-11 10:00'));
    eq(['Da Ana'], array_column($n->perfilGoogle->cartoes($ana), 'cliente_nome'));
    eq(['Da Ana', 'Do Beto'], array_column($n->perfilGoogle->cartoes($admin), 'cliente_nome'));
    $n->clientes->atualizar($ana, $a, ['status' => 'inativo']);
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-12 10:00'));
    $g = array_column($n->perfilGoogle->cartoes($admin, true), null, 'cliente_nome');
    eq('nao_fazer', $g['Da Ana']['coluna']);
    eq(true, str_contains(end($g['Da Ana']['extra']['linha'])['texto'], 'desligado'), 'motivo na linha do tempo');
    $n->pdo->exec("UPDATE esteira SET coluna = 'otimizado' WHERE tipo = 'google' AND cliente_id = $b");
    $n->clientes->atualizar($beto, $b, ['status' => 'inativo']);
    $n->perfilGoogle->sincronizar(new DateTimeImmutable('2026-12-12 11:00'));
    eq('otimizado', array_column($n->perfilGoogle->cartoes($admin, true), 'coluna', 'cliente_nome')['Do Beto']);
    lanca(fn () => $n->perfilGoogle->acaoGestor($beto, $g['Da Ana']['id'], 'nao_fazer', 'x'), 'não encontrado');
    eq(0, count(array_filter($n->perfilGoogle->cartoes($admin), static fn (array $x): bool => $x['coluna'] === 'nao_fazer')), 'Não fazer escondido sem $todos');
});

t('perfil google: falta_acesso pausa o prazo (empurra em dias úteis)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Pausa');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    $n->perfilGoogle->moverEscritorio($id, 'falta_acesso', 'sem gerente', new DateTimeImmutable('2026-12-14 09:00'));
    eq('pausado', $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-15 09:00'))[0]['cor']);
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api']]);
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'otimizado'), 'Apliquei');
    $n->perfilGoogle->moverEscritorio($id, 'proposta', 'acesso ok', new DateTimeImmutable('2026-12-16 09:00'));
    $g = $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-16 09:00'))[0];
    eq(['2026-12-18', 'amarelo'], [$g['prazo'], $g['cor']]);
    eq('vermelho', $n->perfilGoogle->cartoes($admin, false, new DateTimeImmutable('2026-12-21 09:00'))[0]['cor']);
});

t('perfil google: apliquei só de proposta; conferi só de aplicando; marcar_item alterna feito', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pg_com_proposta($n, $admin, $ana, 'Oficina Proposta');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'conferi'), 'não vale');
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    $itens = array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id');
    eq([true, false], [$itens['descricao'], $itens['nome']]);
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    eq(false, array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id')['descricao'], 'desmarca');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'nao_existe'), 'Item');
    $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei');
    eq('aplicando', $n->perfilGoogle->obter($id)['coluna']);
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei'), 'não vale');
    $n->perfilGoogle->acaoGestor($ana, $id, 'conferi');
    eq('otimizado', $n->perfilGoogle->obter($id)['coluna']);
    eq(['apliquei', 'conferi'], array_column($n->perfilGoogle->respostas(), 'acao'), 'o escritório vê os botões');
});

t('perfil google: proposta valida itens (id conhecido, modo api ou manual; nome, categoria principal e endereço sempre manuais)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Valida');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'outro', 'titulo' => 'X', 'texto' => 'y', 'modo' => 'api']]), 'Item desconhecido');
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'nome', 'titulo' => 'Nome', 'texto' => 'y', 'modo' => 'api']]), 'manual');
    lanca(fn () => $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'D', 'texto' => '', 'modo' => 'api']]), 'vazio');
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'proposta'), 'Grave a proposta');
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api']]);
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao'), 'não vale');
    $n->perfilGoogle->moverEscritorio($id, 'proposta');
    $n->perfilGoogle->acaoGestor($ana, $id, 'marcar_item', '', 'descricao');
    $n->perfilGoogle->proposta($id, [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Texto', 'modo' => 'api'], ['id' => 'horario', 'titulo' => 'Horário', 'texto' => 'Segunda: 08:00–18:00', 'modo' => 'api']]);
    $itens = array_column($n->perfilGoogle->obter($id)['extra']['proposta'], 'feito', 'id');
    eq([true, false], [$itens['descricao'], $itens['horario']], 'item com o mesmo texto mantém o "feito"');
    lanca(fn () => $n->perfilGoogle->moverEscritorio($id, 'aplicando'), 'gestor');
});

t('perfil google: pendência respondida pelo gestor vira resposta para o escritório', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pg_cliente($n, $ana, 'Pendente');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilGoogle->cartoes($admin)[0]['id'];
    $p = $n->perfilGoogle->pendencias($id, [['texto' => 'Horário de funcionamento (dias e horas)', 'quem' => 'gestor']])['pendencias'][0];
    $n->perfilGoogle->acaoGestor($ana, $id, 'responder_pendencia', 'Seg a sex 8h às 18h', $p['id']);
    $r = $n->perfilGoogle->respostas();
    eq(['responder_pendencia', 'Seg a sex 8h às 18h'], [$r[0]['acao'], $r[0]['texto']]);
    $n->perfilGoogle->marcarTratado($id, $r[0]['id']);
    eq([], $n->perfilGoogle->respostas());
});
