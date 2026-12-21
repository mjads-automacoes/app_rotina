<?php

declare(strict_types=1);

// "Onboarding feito" (mapa do dono, 02/12/2026): tarefas do inicio a depender do entregavel; ao concluir todas, o cliente entra na rotina.

t('onboarding feito: cria as tarefas do inicio para o gestor; LP pede site; ao concluir todas, o cliente ganha dia e vira Ativo', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-02 09:00');
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $c = $n->clientes->criar($ana, ['nome' => 'Oficina Teste', 'status' => 'novo', 'entregaveis' => $ids['Tráfego + LP'], 'turno' => 'tarde']);
    eq(['lp' => true, 'social' => false, 'video' => false], Onboarding::caminhos('Tráfego + LP'));
    eq(['lp' => true, 'social' => true, 'video' => true], Onboarding::caminhos('Completo + Video Maker'));
    eq(['lp' => false, 'social' => true, 'video' => true], Onboarding::caminhos('Tráfego + Videomaker + Social Media'));
    lanca(fn () => $n->onboarding->concluir($beto, $c, $agora));
    $criadas = $n->onboarding->concluir($ana, $c, $agora);
    eq(['RESOLVER ACESSOS - OFICINA TESTE', 'PREPARAR KICKOFF - OFICINA TESTE', 'ANALISAR CLIENTE - OFICINA TESTE', 'OTIMIZAR PERFIL GOOGLE - OFICINA TESTE', 'OTIMIZAR PERFIL INSTAGRAM - OFICINA TESTE'], $criadas);
    lanca(fn () => $n->onboarding->concluir($ana, $c, $agora), 'já foi');
    $tarefas = $n->tarefas->listar($admin, ['cliente_id' => $c], 50);
    eq(5, count($tarefas), 'sem SOLICITAR CRIATIVO e SOLICITAR SITE (16/12/2026); com os lembretes do Perfil Google e do Perfil Instagram');
    $google = array_values(array_filter($tarefas, static fn (array $t): bool => str_starts_with((string) $t['titulo'], 'OTIMIZAR PERFIL GOOGLE')));
    eq(1, count($google), 'lembrete do Perfil Google');
    $tarefas = array_values(array_filter($tarefas, static fn (array $t): bool => !str_starts_with((string) $t['titulo'], 'OTIMIZAR PERFIL ')));
    eq([(int) $ana['id'], '2026-12-02', 'tarde'], [(int) $tarefas[0]['responsavel_id'], $tarefas[0]['prazo'], $tarefas[0]['turno']], 'para o gestor, hoje, no turno do cliente');
    ok(empty($n->onboarding->estado($c)['concluido_em']));
    // conclui todas: o cliente entra na rotina
    foreach ($tarefas as $i => $t) {
        $n->tarefas->moverPorTipo($ana, (int) $t['id'], 'fechado');
        if ($i < 2) {
            eq([], $n->clientes->buscar($admin, $c)['dias'], 'so depois da ultima');
        }
    }
    $cli = $n->clientes->buscar($admin, $c);
    eq(['segunda'], $cli['dias'], 'dia mais vazio do gestor');
    eq('ativo', $cli['status']);
    ok(!empty($n->onboarding->estado($c)['concluido_em']));
    // sem responsavel nao da
    $sem = $n->clientes->criar($admin, ['nome' => 'Sem gestor']);
    $n->clientes->atualizar($admin, $sem, ['gestor_id' => '']);
    lanca(fn () => $n->onboarding->concluir($admin, $sem, $agora), 'responsável');
});

t('aba Onboarding: Agendar (novos sem data) -> Agendado (com data) -> Feito (cria as tarefas); gestor ve so os dele', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-02 09:00');
    $a = $n->clientes->criar($ana, ['nome' => 'Novo A', 'status' => 'novo']);
    $b = $n->clientes->criar($ana, ['nome' => 'Novo B', 'status' => 'novo']);
    $n->clientes->criar($ana, ['nome' => 'Ativo C', 'status' => 'ativo']);
    $n->clientes->criar($beto, ['nome' => 'Novo do Beto', 'status' => 'novo']);
    $q = $n->onboarding->quadro($ana, $agora);
    eq(['Novo A', 'Novo B'], array_column($q['agendar'], 'nome'), 'so os novos dela');
    lanca(fn () => $n->onboarding->agendar($ana, $a, 'amanha'), 'data');
    $n->onboarding->agendar($ana, $a, '2026-12-04T14:00');
    $q = $n->onboarding->quadro($ana, $agora);
    eq([['Novo A'], ['Novo B']], [array_column($q['agendado'], 'nome'), array_column($q['agendar'], 'nome')]);
    eq('2026-12-04T14:00', $q['agendado'][0]['data']);
    $n->onboarding->concluir($ana, $a, $agora);
    $q = $n->onboarding->quadro($ana, $agora);
    eq(['Novo A'], array_column($q['feito'], 'nome'));
    eq([3, 0, false], [$q['feito'][0]['tarefas'], $q['feito'][0]['feitas'], $q['feito'][0]['concluido']]);
    eq([], $n->onboarding->quadro($ana, $agora->modify('+31 days'))['feito'], 'Feito mostra so os ultimos 30 dias');
    $n->onboarding->agendar($ana, $b, '2026-12-05');
    $n->onboarding->agendar($ana, $b, '');
    eq(['Novo B'], array_column($n->onboarding->quadro($ana, $agora)['agendar'], 'nome'), 'tirar a data volta para Agendar');
    eq(3, count($n->onboarding->quadro($admin, $agora)['agendar']) + count($n->onboarding->quadro($admin, $agora)['feito']), 'admin ve todos');
});
