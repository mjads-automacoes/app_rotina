<?php

declare(strict_types=1);

// Perfil do Instagram (21/12/2026): todo cliente com onboarding feito recebe a bio, o nome e os links prontos (esteira tipo 'instagram').

function pi_cliente(Nucleo $n, array $gestor, string $nome, string $status = 'novo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids['Tráfego']]);
}

/** Cartão do cliente com a proposta (antes, bio, links) em "Proposta pronta". */
function pi_com_proposta(Nucleo $n, array $admin, array $gestor, string $nome): int
{
    $c = pi_cliente($n, $gestor, $nome);
    $n->onboarding->concluir($gestor, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = array_column($n->perfilInstagram->cartoes($admin), 'id', 'cliente_nome')[$nome];
    $n->perfilInstagram->proposta($id, [
        ['id' => 'antes', 'titulo' => 'Como está hoje', 'texto' => 'Bio: Oficina', 'modo' => 'manual'],
        ['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'Oficina mecânica em Birigui.', 'modo' => 'manual'],
        ['id' => 'links', 'titulo' => 'Links', 'texto' => 'WhatsApp: https://wa.me/5518999990000', 'modo' => 'manual'],
    ]);
    $n->perfilInstagram->moverEscritorio($id, 'proposta', 'proposta pronta');

    return $id;
}

t('perfil instagram: onboarding feito cria cartão em Na fila com prazo de 3 dias úteis e a tarefa OTIMIZAR PERFIL INSTAGRAM', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Oficina Sexta');
    $criadas = $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00')); // sexta
    eq(true, in_array('OTIMIZAR PERFIL INSTAGRAM - OFICINA SEXTA', $criadas, true), 'tarefa criada');
    $g = $n->perfilInstagram->cartoes($admin);
    eq(1, count($g));
    eq(['na_fila', '2026-12-16', 'Ana'], [$g[0]['coluna'], $g[0]['prazo'], $g[0]['gestor_nome']]);
    $t = $n->pdo->query("SELECT responsavel_id FROM tarefas WHERE titulo = 'OTIMIZAR PERFIL INSTAGRAM - OFICINA SEXTA'")->fetchColumn();
    eq((int) $ana['id'], (int) $t, 'tarefa do gestor do cliente');
    eq(1, count($n->perfilGoogle->cartoes($admin)), 'o cartão do Google continua nascendo');
    $n->perfilInstagram->adicionar($c);
    eq(1, count($n->perfilInstagram->cartoes($admin)), 'não duplica');
});

t('perfil instagram: lembrete não segura o cliente como Novo', function (): void {
    [$n, , $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Lembrete');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $meta = json_decode((string) $n->pdo->query("SELECT valor FROM meta WHERE chave = 'onboarding:$c'")->fetchColumn(), true);
    eq(false, in_array('instagram', $meta['tarefas'], true));
    eq(false, in_array('google', $meta['tarefas'], true));
});

t('perfil instagram: proposta aceita só os ids fixos e só modo manual', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Valida');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilInstagram->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilInstagram->proposta($id, [['id' => 'descricao', 'titulo' => 'D', 'texto' => 'x', 'modo' => 'manual']]), 'Item desconhecido');
    lanca(fn () => $n->perfilInstagram->proposta($id, [['id' => 'bio', 'titulo' => 'Bio', 'texto' => 'x', 'modo' => 'api']]), 'manual');
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'proposta'), 'instagram_proposta');
    eq(['antes', 'nome_perfil', 'bio', 'links', 'categoria', 'botoes_contato', 'destaques', 'foto_perfil'], PerfilInstagram::ITENS);
});

t('perfil instagram: escritório não põe em Otimizado com item sem marcar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Oficina Marca');
    $n->perfilInstagram->acaoGestor($ana, $id, 'apliquei');
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'otimizado'), 'Faltam itens marcados: Bio, Links.');
    eq('aplicando', $n->perfilInstagram->obter($id)['coluna']);
    $c = $n->perfilInstagram->paraEscritorio('aplicando')[0];
    eq([[], ['bio', 'links']], [$c['itens_feitos'], $c['itens_faltando']]);
    $n->perfilInstagram->acaoGestor($ana, $id, 'marcar_item', '', 'bio');
    $n->perfilInstagram->acaoGestor($ana, $id, 'marcar_item', '', 'links');
    $n->perfilInstagram->moverEscritorio($id, 'otimizado', 'conferido pela API');
    eq('otimizado', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: Conferi do gestor leva para Otimizado mesmo com item sem marcar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Oficina Conferi');
    $n->perfilInstagram->acaoGestor($ana, $id, 'apliquei');
    eq(true, str_contains(end($n->perfilInstagram->obter($id)['extra']['linha'])['texto'], 'Apliquei no Instagram'), 'rótulo do botão');
    $n->perfilInstagram->acaoGestor($ana, $id, 'conferi');
    eq('otimizado', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: escritório não move para Não fazer', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Sem Insta');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $id = $n->perfilInstagram->cartoes($admin)[0]['id'];
    lanca(fn () => $n->perfilInstagram->moverEscritorio($id, 'nao_fazer'), 'gestor');
    $n->perfilInstagram->moverEscritorio($id, 'falta_acesso', 'cliente sem Instagram');
    $n->perfilInstagram->acaoGestor($ana, $id, 'nao_fazer', 'Cliente não tem Instagram');
    eq('nao_fazer', $n->perfilInstagram->obter($id)['coluna']);
});

t('perfil instagram: gestor só vê os próprios', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = pi_com_proposta($n, $admin, $ana, 'Da Ana');
    eq([], $n->perfilInstagram->cartoes($beto));
    eq(['Da Ana'], array_column($n->perfilInstagram->cartoes($ana), 'cliente_nome'));
    lanca(fn () => $n->perfilInstagram->acaoGestor($beto, $id, 'apliquei'), 'Perfil não encontrado.');
    lanca(fn () => $n->perfilGoogle->acaoGestor($ana, $id, 'apliquei'), 'Perfil não encontrado.');
});

t('perfil instagram: cliente desligado vai para Não fazer no sincronizar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = pi_cliente($n, $ana, 'Desliga');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 10:00'));
    $n->clientes->atualizar($ana, $c, ['status' => 'inativo']);
    $n->perfilInstagram->sincronizar(new DateTimeImmutable('2026-12-12 10:00'));
    eq('nao_fazer', $n->perfilInstagram->cartoes($admin, true)[0]['coluna']);
    eq('na_fila', $n->perfilGoogle->cartoes($admin, true)[0]['coluna'], 'cada esteira sincroniza a sua');
});

t('perfil instagram: v48 dá a aba instagram a quem tem rotina', function (): void {
    [$n, , $ana, $beto] = nucleo_teste();
    $n->auth->definirAbas((int) $beto['id'], ['rotina', 'sites']);
    $n->pdo->exec('PRAGMA user_version = 47');
    Db::migrate($n->pdo);
    eq(true, in_array('instagram', Auth::abasDe($n->auth->buscar((int) $beto['id'])), true), 'quem tinha a Rotina ganha a aba');
    eq(true, in_array('instagram', Auth::abasDe($ana), true), 'padrão do gestor inclui a aba');
});
