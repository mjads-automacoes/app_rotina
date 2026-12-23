<?php

declare(strict_types=1);

// Esteira de Sites (site automático, 09/12/2026): todo cliente com LP no plano recebe o site em até 7 dias.

function sites_cliente(Nucleo $n, array $gestor, string $nome, string $entregavel = 'Tráfego + LP', string $status = 'ativo'): int
{
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');

    return $n->clientes->criar($gestor, ['nome' => $nome, 'status' => $status, 'entregaveis' => $ids[$entregavel]]);
}

t('sites: onboarding de cliente com LP cria o cartão em Na fila com prazo de 7 dias', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Oficina Nova', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $s = $n->sites->cartoes($admin);
    eq(1, count($s));
    eq(['na_fila', '2026-12-16', 'Ana'], [$s[0]['coluna'], $s[0]['prazo'], $s[0]['gestor_nome']]);
    // cliente sem LP nao entra
    $d = sites_cliente($n, $ana, 'Só Tráfego', 'Tráfego', 'novo');
    $n->onboarding->concluir($ana, $d, new DateTimeImmutable('2026-12-09 10:00'));
    eq(1, count($n->sites->cartoes($admin)));
});

t('sites: clientes antigos com LP entram em Confirmar sem prazo; novo (sem onboarding), desligado e sem LP ficam fora', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    sites_cliente($n, $ana, 'Antigo LP');
    sites_cliente($n, $ana, 'Completo Antigo', 'Completo');
    sites_cliente($n, $ana, 'Só Tráfego', 'Tráfego');
    sites_cliente($n, $ana, 'Ainda Novo', 'Tráfego + LP', 'novo');
    sites_cliente($n, $ana, 'Saiu', 'Tráfego + LP', 'inativo');
    eq(2, $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00')));
    eq(0, $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:05')), 'não duplica');
    $s = $n->sites->cartoes($admin);
    eq(['Antigo LP', 'Completo Antigo'], array_column($s, 'cliente_nome'));
    eq([['confirmar', null], ['confirmar', null]], array_map(static fn (array $x): array => [$x['coluna'], $x['prazo']], $s));
});

t('sites: tirar o LP do plano ou desligar o cliente move para Não fazer com o motivo, sem apagar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Muda Plano');
    $d = sites_cliente($n, $ana, 'Vai Sair');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $n->clientes->atualizar($ana, $c, ['entregaveis' => $ids['Tráfego']]);
    $n->clientes->atualizar($ana, $d, ['status' => 'inativo']);
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 11:00'));
    $s = array_column($n->sites->cartoes($admin, true), null, 'cliente_nome');
    eq('nao_fazer', $s['Muda Plano']['coluna']);
    eq(true, str_contains(end($s['Muda Plano']['extra']['linha'])['texto'], 'sem LP'), 'motivo na linha do tempo');
    eq('nao_fazer', $s['Vai Sair']['coluna']);
    // entregue nao volta
    $n->pdo->exec("UPDATE esteira SET coluna = 'entregue' WHERE tipo = 'site'");
    $n->clientes->atualizar($ana, $d, ['status' => 'ativo']);
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 12:00'));
    eq(['entregue', 'entregue'], array_column($n->sites->cartoes($admin, true), 'coluna'));
});

t('sites: Falta dado e Com o cliente pausam o prazo; prazoSite pinta verde, amarelo e vermelho', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Pausa', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->moverEscritorio($id, 'falta_dado', 'falta logo', new DateTimeImmutable('2026-12-10 09:00'));
    $meio = $n->sites->prazoSite($n->sites->obter($id), new DateTimeImmutable('2026-12-11 09:00'));
    eq(['2026-12-17', 'pausado'], [$meio['prazo'], $meio['cor']], 'enquanto pausado o prazo anda junto');
    $n->sites->moverEscritorio($id, 'em_producao', 'logo chegou', new DateTimeImmutable('2026-12-12 09:00'));
    $e = $n->sites->obter($id);
    eq(['2026-12-18', 2], [$e['prazo'], $e['dias_pausados']]);
    eq('verde', $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-15 09:00'))['cor']);
    $p16 = $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-16 09:00'));
    eq(['amarelo', 2], [$p16['cor'], $p16['dias_restantes']]);
    eq('amarelo', $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-18 20:00'))['cor'], 'no dia do prazo ainda é amarelo');
    eq(['vermelho', -1], [$n->sites->prazoSite($e, new DateTimeImmutable('2026-12-19 09:00'))['cor'], $n->sites->prazoSite($e, new DateTimeImmutable('2026-12-19 09:00'))['dias_restantes']]);
    $n->pdo->exec("UPDATE esteira SET coluna = 'publicado' WHERE id = $id");
    $n->sites->dados($id, ['rastreamento' => 'verde']);
    $n->sites->moverEscritorio($id, 'entregue', 'ok', new DateTimeImmutable('2026-12-19 09:00'));
    eq('', $n->sites->prazoSite($n->sites->obter($id), new DateTimeImmutable('2026-12-30 09:00'))['cor'], 'entregue não tem cor de prazo');
});

t('sites: botões do gestor levam à coluna certa, fora de hora são recusados e gestor de outro cliente não mexe', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Botões');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    lanca(fn () => $n->sites->acaoGestor($beto, $id, 'fazer'), 'não encontrado');
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'publiquei'), 'agora não');
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'voar'), 'inválida');
    $n->sites->acaoGestor($ana, $id, 'fazer', '', null, new DateTimeImmutable('2026-12-09 11:00'));
    eq(['na_fila', '2026-12-16'], [$n->sites->obter($id)['coluna'], $n->sites->obter($id)['prazo']], 'Fazer o site: entra na fila com prazo');
    $n->sites->moverEscritorio($id, 'em_producao');
    $n->sites->moverEscritorio($id, 'previa');
    $n->sites->acaoGestor($ana, $id, 'mandei_cliente');
    eq('com_cliente', $n->sites->obter($id)['coluna']);
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'pedir_ajuste'), 'ajuste');
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'pedir_ajuste', str_repeat('a', 60001)), 'longo demais');
    $n->sites->acaoGestor($ana, $id, 'pedir_ajuste', 'Trocar a foto do topo. ' . str_repeat('detalhe ', 900));
    eq('ajuste', $n->sites->obter($id)['coluna']);
    $n->sites->moverEscritorio($id, 'previa');
    $n->sites->acaoGestor($ana, $id, 'aprovado');
    $n->sites->acaoGestor($admin, $id, 'publiquei');
    eq('publicado', $n->sites->obter($id)['coluna'], 'admin também pode');
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'nao_fazer'), 'motivo');
    $acoes = array_column($n->sites->respostas(), 'acao');
    eq(['fazer', 'mandei_cliente', 'pedir_ajuste', 'aprovado', 'publiquei'], $acoes, 'o escritório vê tudo o que o gestor fez');
    eq(true, mb_strlen($n->sites->respostas()[2]['texto']) > 7000, 'ajuste longo guardado inteiro');
});

t('sites: responder pendência guarda a resposta sem fechar; nova lista mantém a resposta; escritório marca como tratado', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Pendências', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->pendencias($id, [['texto' => 'Número de WhatsApp com DDD', 'quem' => 'gestor'], ['texto' => 'Logo em boa qualidade']]);
    $n->sites->moverEscritorio($id, 'falta_dado', 'faltam 2 dados');
    $p = $n->sites->obter($id)['extra']['pendencias'];
    eq(2, count($p));
    lanca(fn () => $n->sites->acaoGestor($ana, $id, 'responder_pendencia', 'x', 'naoexiste'), 'Pendência');
    $n->sites->acaoGestor($ana, $id, 'responder_pendencia', '(18) 99999-0000', $p[0]['id']);
    eq(['(18) 99999-0000', 'falta_dado'], [$n->sites->obter($id)['extra']['pendencias'][0]['resposta'], $n->sites->obter($id)['coluna']], 'resposta não fecha nem move');
    // o escritório manda a lista nova (só a logo continua): a do WhatsApp sai; repetir a da logo mantém o id
    $n->sites->pendencias($id, [['texto' => 'Logo em boa qualidade']]);
    $q = $n->sites->obter($id)['extra']['pendencias'];
    eq([$p[1]['id']], array_column($q, 'id'));
    $r = $n->sites->respostas();
    eq([['responder_pendencia', 'Número de WhatsApp com DDD']], array_map(static fn (array $x): array => [$x['acao'], $x['pendencia']], $r));
    $n->sites->marcarTratado($id, $r[0]['id']);
    eq([], $n->sites->respostas());
    lanca(fn () => $n->sites->marcarTratado($id, 'zzz'), 'não encontrado');
    // escritório não põe em coluna do gestor nem mexe em "Confirmar"
    lanca(fn () => $n->sites->moverEscritorio($id, 'aprovado'), 'gestor');
    lanca(fn () => $n->sites->dados($id, ['previa' => 'ftp://x']), 'https');
    lanca(fn () => $n->sites->dados($id, ['gtm' => 'abc']), 'GTM-');
    $n->sites->dados($id, ['previa' => 'https://pendencias.vercel.app', 'gtm' => 'GTM-AB12CD3', 'rastreamento' => 'amarelo']);
    eq(['https://pendencias.vercel.app', 'GTM-AB12CD3', 'amarelo'], array_values(array_intersect_key($n->sites->obter($id)['extra'], ['previa' => 1, 'gtm' => 1, 'rastreamento' => 1])));
});

t('sites: cliente sem gestor aparece para o admin e não quebra', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Sem Gestor');
    $n->pdo->exec('UPDATE clientes SET gestor_id = NULL');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $s = $n->sites->cartoes($admin);
    eq([['Sem Gestor', null]], array_map(static fn (array $x): array => [$x['cliente_nome'], $x['gestor_nome']], $s));
    eq([], $n->sites->cartoes($ana));
});

t('sites (MCP): escritório e dev_sites listam, movem, gravam dados e pendências; social_media não; respostas chegam uma vez', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Via MCP', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    sites_cliente($n, $ana, 'Antigo Confirmar');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $chamar = fn (string $ag, string $f, array $a = []): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $ag)['result'];
    $json = fn (array $r): array => json_decode($r['content'][0]['text'], true);
    $nomes = array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'dev_sites')['result']['tools'], 'name');
    ok(in_array('listar_sites', $nomes, true) && in_array('site_respostas', $nomes, true), 'dev_sites vê as ferramentas');
    ok(!in_array('listar_sites', array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], 'social_media')['result']['tools'], 'name'), true), 'social_media não vê');
    ok($chamar('social_media', 'listar_sites')['isError'] ?? false, 'social_media não usa');
    $l = $json($chamar('escritorio', 'listar_sites'));
    eq(['Via MCP'], array_column($l['sites'], 'cliente_nome'), 'Confirmar não aparece para o escritório');
    $id = $l['sites'][0]['id'];
    ok($chamar('dev_sites', 'site_mover', ['id' => $id, 'coluna' => 'aprovado'])['isError'] ?? false, 'coluna do gestor recusada');
    $chamar('dev_sites', 'site_pendencias', ['id' => $id, 'pendencias' => [['texto' => 'Logo em boa qualidade', 'quem' => 'gestor']]]);
    eq('falta_dado', $json($chamar('dev_sites', 'site_mover', ['id' => $id, 'coluna' => 'falta_dado', 'nota' => 'falta logo']))['coluna']);
    $pid = $n->sites->obter($id)['extra']['pendencias'][0]['id'];
    $n->sites->acaoGestor($ana, $id, 'responder_pendencia', 'https://drive.google.com/logo', $pid);
    $r = $json($chamar('escritorio', 'site_respostas'));
    eq([['Via MCP', 'https://drive.google.com/logo']], array_map(static fn (array $x): array => [$x['cliente'], $x['texto']], $r['respostas']));
    $chamar('escritorio', 'site_marcar_tratado', ['id' => $id, 'item' => $r['respostas'][0]['id']]);
    eq([], $json($chamar('escritorio', 'site_respostas'))['respostas']);
    $d = $json($chamar('dev_sites', 'site_dados', ['id' => $id, 'previa' => 'https://via-mcp.vercel.app', 'gtm' => 'GTM-XY12AB3']));
    eq(['previa', 'gtm'], $d['gravado']);
    ok($chamar('dev_sites', 'site_dados', ['id' => $id, 'rastreamento' => 'azul'])['isError'] ?? false, 'rastreamento inválido');
    eq('2026-12-16', $json($chamar('dev_sites', 'listar_sites', ['coluna' => 'falta_dado']))['sites'][0]['prazo']);
});

t('sites: escritório põe cliente novo de Confirmar na fila (com prazo); de Não fazer, nunca', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Novo Pelo WhatsApp');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-10 09:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    lanca(fn () => $n->sites->moverEscritorio($id, 'em_producao'), 'gestor');
    $n->sites->moverEscritorio($id, 'na_fila', 'cliente novo (ficha em Novos com LP)', new DateTimeImmutable('2026-12-10 10:00'));
    eq(['na_fila', '2026-12-17'], [$n->sites->obter($id)['coluna'], $n->sites->obter($id)['prazo']]);
    $n->sites->acaoGestor($ana, $id, 'nao_fazer', 'cliente já tem site');
    lanca(fn () => $n->sites->moverEscritorio($id, 'na_fila'), 'gestor');
});

t('sites: revisão final — Fazer o site depois de Não fazer ganha prazo novo de 7 dias', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Volta Depois', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-01 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->acaoGestor($ana, $id, 'nao_fazer', 'depois', null, new DateTimeImmutable('2026-12-02 10:00'));
    $n->sites->acaoGestor($ana, $id, 'fazer', '', null, new DateTimeImmutable('2027-01-10 10:00'));
    $e = $n->sites->obter($id);
    eq(['na_fila', '2027-01-17', 0], [$e['coluna'], $e['prazo'], (int) $e['dias_pausados']]);
});

t('sites: revisão final — pendência reaberta apaga a resposta para o gestor responder de novo', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Reabre', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->pendencias($id, [['texto' => 'Logo do cliente']], new DateTimeImmutable('2026-12-09 11:00'));
    $pid = $n->sites->obter($id)['extra']['pendencias'][0]['id'];
    $n->sites->acaoGestor($ana, $id, 'responder_pendencia', 'mando amanhã', $pid);
    $n->sites->pendencias($id, [['texto' => 'Logo do cliente']], new DateTimeImmutable('2026-12-10 11:00'));
    eq('mando amanhã', $n->sites->obter($id)['extra']['pendencias'][0]['resposta'], 'sem reabrir, mantém');
    $n->sites->pendencias($id, [['texto' => 'Logo do cliente', 'reabrir' => true]], new DateTimeImmutable('2026-12-10 12:00'));
    $p = $n->sites->obter($id)['extra']['pendencias'][0];
    eq([$pid, '', null, '2026-12-10T12:00:00'], [$p['id'], $p['resposta'], $p['respondido_em'], substr((string) $p['desde'], 0, 19)]);
});

t('sites: revisão final — escritório não pula o gestor: sem Publicado, Entregue só de Publicado com verde, nada sai de Entregue', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Pula Etapa', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->moverEscritorio($id, 'previa');
    lanca(fn () => $n->sites->moverEscritorio($id, 'publicado'), 'gestor');
    lanca(fn () => $n->sites->moverEscritorio($id, 'entregue'), 'Publicado');
    $n->sites->acaoGestor($ana, $id, 'aprovado');
    $n->sites->acaoGestor($ana, $id, 'publiquei');
    lanca(fn () => $n->sites->moverEscritorio($id, 'entregue'), 'verde');
    $n->sites->dados($id, ['rastreamento' => 'verde']);
    $n->sites->moverEscritorio($id, 'entregue');
    lanca(fn () => $n->sites->moverEscritorio($id, 'ajuste'), 'Entregue');
});

t('sites: revisão final — texto com UTF-8 inválido não apaga os dados do cartão', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Bytes', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    $n->sites->dados($id, ['previa' => 'https://bytes.vercel.app']);
    $n->sites->moverEscritorio($id, 'previa');
    $n->sites->acaoGestor($ana, $id, 'pedir_ajuste', "troca a cor \xC3\x28");
    eq('https://bytes.vercel.app', $n->sites->obter($id)['extra']['previa']);
});

t('sites: briefing do gestor grava, troca a ação pendente e valida', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Briefing', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    lanca(fn () => $n->sites->briefing($beto, $id, ['o_que' => 'x']), 'não encontrado');
    lanca(fn () => $n->sites->briefing($ana, $id, ['o_que' => '  ']), 'Preencha');
    lanca(fn () => $n->sites->briefing($ana, $id, ['gtm' => 'GTM-12']), 'GTM');
    lanca(fn () => $n->sites->briefing($ana, $id, ['o_que' => str_repeat('a', 5001)]), 'longo');
    $n->sites->briefing($ana, $id, ['o_que' => 'Destaque troca de óleo', 'gtm' => ' gtm-ab12cd3 '], new DateTimeImmutable('2026-12-09 11:00'));
    eq('GTM-AB12CD3', $n->sites->obter($id)['extra']['briefing']['gtm'], 'GTM em minúsculas e com espaço é normalizado');
    $n->sites->briefing($ana, $id, ['o_que' => 'Destaque freios', 'topo' => 'Foto da fachada', 'gtm' => 'GTM-AB12CD3', 'intruso' => 'x'], new DateTimeImmutable('2026-12-09 12:00'));
    $b = $n->sites->obter($id)['extra']['briefing'];
    eq(['Destaque freios', 'Foto da fachada', 'GTM-AB12CD3', '', 'Ana'], [$b['o_que'], $b['topo'], $b['gtm'], $b['referencias'], $b['quem']]);
    ok(!isset($b['intruso']), 'campo fora da lista é ignorado');
    $pend = array_values(array_filter($n->sites->respostas(), static fn (array $a): bool => $a['acao'] === 'briefing'));
    eq(1, count($pend), 'só o último briefing fica pendente');
    eq('Destaque freios', $pend[0]['briefing']['o_que']);
    eq('na_fila', $n->sites->obter($id)['coluna'], 'briefing não move o cartão');
    $n->pdo->exec("UPDATE esteira SET coluna = 'previa' WHERE id = $id");
    lanca(fn () => $n->sites->briefing($ana, $id, ['o_que' => 'tarde']), 'Pedir ajuste');
});

t('sites: espera de 1 dia útil pelo briefing antes de Em produção', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = sites_cliente($n, $ana, 'Espera', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-11 15:00:00-03:00')); // sexta
    $id = $n->sites->cartoes($admin)[0]['id'];
    $card = $n->sites->cartoes($admin, false, new DateTimeImmutable('2026-12-12 10:00:00-03:00'))[0];
    eq([true, '2026-12-14T15:00'], [$card['aguardando_briefing'], $card['aguardar_briefing_ate']], 'sexta 15h espera até segunda 15h');
    lanca(fn () => $n->sites->moverEscritorio($id, 'em_producao', '', new DateTimeImmutable('2026-12-14 14:00:00-03:00')), 'briefing');
    $n->sites->moverEscritorio($id, 'falta_dado', 'falta logo', new DateTimeImmutable('2026-12-14 14:00:00-03:00'));
    $n->sites->moverEscritorio($id, 'na_fila', 'logo chegou', new DateTimeImmutable('2026-12-14 14:10:00-03:00'));
    lanca(fn () => $n->sites->moverEscritorio($id, 'em_producao', '', new DateTimeImmutable('2026-12-14 14:20:00-03:00')), 'briefing');
    $n->sites->moverEscritorio($id, 'falta_dado', 'falta foto', new DateTimeImmutable('2026-12-14 14:30:00-03:00'));
    lanca(fn () => $n->sites->moverEscritorio($id, 'em_producao', '', new DateTimeImmutable('2026-12-14 14:40:00-03:00')), 'briefing');
    lanca(fn () => $n->sites->moverEscritorio($id, 'previa', '', new DateTimeImmutable('2026-12-14 14:50:00-03:00')), 'briefing');
    lanca(fn () => $n->sites->moverEscritorio($id, 'ajuste', '', new DateTimeImmutable('2026-12-14 14:50:00-03:00')), 'briefing');
    $n->sites->moverEscritorio($id, 'em_producao', '', new DateTimeImmutable('2026-12-14 15:01:00-03:00'));
    eq('em_producao', $n->sites->obter($id)['coluna'], 'passou o dia útil: segue sem briefing');
    $depois = $n->sites->cartoes($admin, false, new DateTimeImmutable('2026-12-14 15:02:00-03:00'))[0];
    eq([false, null], [$depois['aguardando_briefing'], $depois['aguardar_briefing_ate']], 'em produção não mostra espera');
    // briefing libera na hora
    $d = sites_cliente($n, $ana, 'Libera', 'Tráfego + LP', 'novo');
    $n->onboarding->concluir($ana, $d, new DateTimeImmutable('2026-12-15 09:00:00-03:00'));
    $id2 = $n->sites->cartoes($admin)[1]['id'];
    $n->sites->briefing($ana, $id2, ['topo' => 'Foto do dono'], new DateTimeImmutable('2026-12-15 09:30:00-03:00'));
    eq(false, $n->sites->cartoes($admin, false, new DateTimeImmutable('2026-12-15 09:31:00-03:00'))[1]['aguardando_briefing']);
    $n->sites->moverEscritorio($id2, 'em_producao', '', new DateTimeImmutable('2026-12-15 09:31:00-03:00'));
    eq('em_producao', $n->sites->obter($id2)['coluna']);
    eq(null, Sites::aguardaBriefingAte(['coluna' => 'na_fila', 'extra' => ['briefing' => null, 'na_fila_em' => null]]), 'cartão antigo: sem espera');
    eq('2026-12-14T10:00', Sites::aguardaBriefingAte(['coluna' => 'na_fila', 'extra' => ['briefing' => null, 'na_fila_em' => '2026-12-12T10:00:00-03:00']])->format('Y-m-d\TH:i'), 'sábado → segunda');
    eq('2026-12-15T23:30', Sites::aguardaBriefingAte(['coluna' => 'na_fila', 'extra' => ['briefing' => null, 'na_fila_em' => '2026-12-15T02:30:00+00:00']])->format('Y-m-d\TH:i'), 'hora em UTC vira São Paulo antes de contar');
});

t('sites: Fazer o site (de Confirmar ou de Não fazer) começa a espera; Falta dado → Na fila não reinicia', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    sites_cliente($n, $ana, 'Antigo');
    $n->sites->sincronizar(new DateTimeImmutable('2026-12-09 10:00'));
    $id = $n->sites->cartoes($admin)[0]['id'];
    eq(null, $n->sites->obter($id)['extra']['na_fila_em'], 'Confirmar não espera');
    $n->sites->acaoGestor($ana, $id, 'fazer', '', null, new DateTimeImmutable('2026-12-09 11:00:00-03:00'));
    eq('2026-12-09T11:00:00-03:00', $n->sites->obter($id)['extra']['na_fila_em']);
    $n->sites->acaoGestor($ana, $id, 'nao_fazer', 'depois', null, new DateTimeImmutable('2026-12-10 11:00:00-03:00'));
    $n->sites->acaoGestor($ana, $id, 'fazer', '', null, new DateTimeImmutable('2026-12-16 08:00:00-03:00'));
    eq('2026-12-16T08:00:00-03:00', $n->sites->obter($id)['extra']['na_fila_em'], 'voltar de Não fazer recomeça a espera');
    $n->sites->moverEscritorio($id, 'falta_dado', 'x', new DateTimeImmutable('2026-12-16 09:00:00-03:00'));
    $n->sites->moverEscritorio($id, 'na_fila', 'y', new DateTimeImmutable('2026-12-16 10:00:00-03:00'));
    eq('2026-12-16T08:00:00-03:00', $n->sites->obter($id)['extra']['na_fila_em']);
});
