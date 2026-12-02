<?php

declare(strict_types=1);

// Esteira de Social Media (aba Designer), mapa do dono 02/12/2026.

t('esteira de Social Media: onboarding de cliente com Social Media entra em Re-Branding com o designer e o dia mais vazio; aprovado tira o Re-Branding e volta toda semana', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $dsg = $n->auth->buscar($n->auth->criar('Dani Design', 'dani@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $dsg['id'], ['designer']);
    eq(['Dani Design'], array_column($n->esteira->pessoas('social'), 'nome'), 'so quem tem a aba Designer');
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $c = $n->clientes->criar($ana, ['nome' => 'Loja Social', 'status' => 'novo', 'entregaveis' => $ids['Tráfego e Social Media']]);
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-02 09:00'));
    $cartoes = $n->esteira->cartoes($admin, 'social');
    eq(1, count($cartoes));
    eq(['rebranding', true, (int) $dsg['id'], 'segunda'], [$cartoes[0]['coluna'], $cartoes[0]['rebranding'], $cartoes[0]['responsavel_id'], $cartoes[0]['dia']]);
    // o designer so ve/mexe nos dele; outro gestor nao mexe
    eq(1, count($n->esteira->cartoes($dsg, 'social')));
    $id = $cartoes[0]['id'];
    $n->esteira->mover($dsg, $id, 'feito');
    lanca(fn () => $n->esteira->mover($dsg, $id, 'nao_existe'), 'Coluna');
    $n->esteira->mover($dsg, $id, 'aprovado');
    $e = $n->esteira->cartoes($admin, 'social')[0];
    eq(['aprovado', false], [$e['coluna'], $e['rebranding']], 'Re-Branding some apos a primeira aprovacao');
    // novo ciclo: na proxima segunda (dia do cliente) volta para "A fazer"
    $n->pdo->exec("UPDATE esteira SET aprovado_em = '2026-12-02T10:00:00-03:00'");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-03 06:00')), 'quarta nao e o dia dele');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-07 06:00')));
    eq('a_fazer', $n->esteira->cartoes($admin, 'social')[0]['coluna']);
    // editar: dia, link
    $n->esteira->editar($dsg, $id, ['dia' => 'quarta', 'link' => 'https://exemplo.com/artes']);
    eq(['quarta', 'https://exemplo.com/artes'], [$n->esteira->cartoes($admin, 'social')[0]['dia'], $n->esteira->cartoes($admin, 'social')[0]['link']]);
    lanca(fn () => $n->esteira->editar($dsg, $id, ['link' => 'ftp://x']), 'http');
    // puxar pelos entregaveis: clientes antigos com Social Media entram em "A fazer"
    $velho = $n->clientes->criar($ana, ['nome' => 'Cliente Antigo', 'entregaveis' => $ids['Completo']]);
    $n->clientes->criar($ana, ['nome' => 'Só Tráfego', 'entregaveis' => $ids['Tráfego']]);
    eq(['Cliente Antigo'], array_column($n->esteira->faltando('social'), 'nome'));
    lanca(fn () => $n->esteira->puxarPelosEntregaveis($ana, 'social'), 'administrador');
    eq(1, $n->esteira->puxarPelosEntregaveis($admin, 'social'));
    $velhoCartao = array_column($n->esteira->cartoes($admin, 'social'), null, 'cliente_id')[$velho];
    eq(['a_fazer', false], [$velhoCartao['coluna'], $velhoCartao['rebranding']]);
});
