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
    eq(['a_produzir', true, (int) $dsg['id'], 'segunda'], [$cartoes[0]['coluna'], $cartoes[0]['rebranding'], $cartoes[0]['responsavel_id'], $cartoes[0]['dia']], 'comeca em A produzir com o selo Re-Branding');
    // o designer so ve/mexe nos dele; outro gestor nao mexe
    eq(1, count($n->esteira->cartoes($dsg, 'social')));
    $id = $cartoes[0]['id'];
    $n->esteira->mover($dsg, $id, 'em_producao');
    lanca(fn () => $n->esteira->mover($dsg, $id, 'nao_existe'), 'Coluna');
    $n->esteira->mover($dsg, $id, 'publicado');
    $n->pdo->exec("UPDATE esteira SET semana = '2026-11-30'");
    $e = $n->esteira->cartoes($admin, 'social')[0];
    eq(['publicado', false], [$e['coluna'], $e['rebranding']], 'Re-Branding some no primeiro Publicado');
    // novo ciclo: na proxima segunda (dia do cliente) volta para "A fazer"
    $n->pdo->exec("UPDATE esteira SET aprovado_em = '2026-12-02T10:00:00-03:00'");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-03 06:00')), 'quarta nao e o dia dele');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-07 06:00')));
    eq('a_produzir', $n->esteira->cartoes($admin, 'social')[0]['coluna'], 'post da semana seguinte volta para A produzir');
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
    eq(['a_produzir', false], [$velhoCartao['coluna'], $velhoCartao['rebranding']]);
});

t('esteira de Video Maker: colunas editaveis; Gravado exige link e marca a proxima em 30 dias; lembretes 15/10/5 e avisos para o OpenClaw', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $vm = $n->auth->buscar($n->auth->criar('Vini Video', 'vini@exemplo.com', 'senhaforte1', 'gestor'));
    $n->auth->definirAbas((int) $vm['id'], ['video_maker']);
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $c = $n->clientes->criar($ana, ['nome' => 'Oficina Video', 'status' => 'novo', 'entregaveis' => $ids['Completo + Video Maker']]);
    $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-02 09:00'));
    $cartao = $n->esteira->cartoes($admin, 'video')[0];
    eq(['a_agendar', (int) $vm['id']], [$cartao['coluna'], $cartao['responsavel_id']]);
    eq(1, count($n->esteira->cartoes($admin, 'social')), 'Completo tambem entra na de Social Media');
    $avisos = $n->esteira->avisos();
    ok(str_contains($avisos[0]['texto'], 'Oficina Video'), 'aviso de entrada para o grupo');
    // colunas editaveis
    lanca(fn () => $n->esteira->salvarColunas($ana, 'video', []), 'administrador');
    lanca(fn () => $n->esteira->salvarColunas($admin, 'social', [['nome' => 'x'], ['nome' => 'y']]), 'tem clientes');
    $cols = $n->esteira->colunas('video');
    $cols[2]['nome'] = 'Captado';
    $cols[] = ['id' => '', 'nome' => 'Postado', 'cor' => '#123456'];
    $salvas = $n->esteira->salvarColunas($admin, 'video', $cols);
    eq(['A agendar', 'Gravação marcada', 'Captado', 'Em edição', 'Entregue', 'Postado'], array_column($salvas, 'nome'));
    lanca(fn () => $n->esteira->salvarColunas($admin, 'video', array_slice($salvas, 1)), 'tem clientes');
    // Gravado (renomeado "Captado") exige link e marca a proxima em 30 dias
    lanca(fn () => $n->esteira->mover($vm, $cartao['id'], 'gravado'), 'link');
    $n->esteira->editar($vm, $cartao['id'], ['link' => 'https://drive.exemplo.com/video']);
    $n->esteira->mover($vm, $cartao['id'], 'gravado');
    eq((new DateTimeImmutable('today'))->modify('+30 days')->format('Y-m-d'), $n->esteira->cartoes($admin, 'video')[0]['proxima_data']);
    // lembretes: faltando 15 (volta para a primeira coluna se estava na ultima), 10 e 5, uma vez cada
    $n->esteira->editar($admin, $cartao['id'], ['proxima_data' => '2026-12-31']);
    $n->esteira->mover($admin, $cartao['id'], array_column($salvas, 'id')[5]);
    eq(1, $n->esteira->lembretes(new DateTimeImmutable('2026-12-16')));
    eq('a_agendar', $n->esteira->cartoes($admin, 'video')[0]['coluna'], 'aos 15 dias volta para agendar');
    eq(0, $n->esteira->lembretes(new DateTimeImmutable('2026-12-17')), 'nao repete');
    eq(1, $n->esteira->lembretes(new DateTimeImmutable('2026-12-21')));
    eq(1, $n->esteira->lembretes(new DateTimeImmutable('2026-12-26')));
    eq(0, $n->esteira->lembretes(new DateTimeImmutable('2026-12-31')), 'no dia nao avisa mais');
    eq(4, count($n->esteira->avisos()));
    // OpenClaw (chave geral) le e marca como enviado; agente comum nao ve
    $mcp = static fn (string $agente, string $f, array $a = []): array => (fn (array $r): array => $r['structuredContent'] ?? $r)($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $agente)['result']);
    $lidos = $mcp(Mcp::ESCRITORIO, 'listar_avisos');
    eq(4, count($lidos['avisos']));
    eq(true, $mcp(Mcp::ESCRITORIO, 'marcar_aviso_enviado', ['id' => $lidos['avisos'][0]['id']])['ok']);
    eq(3, count($mcp(Mcp::ESCRITORIO, 'listar_avisos')['avisos']));
    ok(!empty($mcp('criativos', 'listar_avisos')['isError']), 'agente comum nao tem a ferramenta');
});

t('acompanhamento do cliente (campos da Rotina do ClickUp): salva por campo; otimizacao zera na segunda e alinhamento no dia 1; textos dos avisos editaveis', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $c = $n->clientes->criar($ana, ['nome' => 'Acomp']);
    $n->clientes->salvarAcompanhamento($ana, $c, 'otimizacao', 'feita');
    $n->clientes->salvarAcompanhamento($ana, $c, 'alinhamento', 'agendada');
    lanca(fn () => $n->clientes->salvarAcompanhamento($ana, $c, 'otimizacao', 'talvez'), 'inválida');
    lanca(fn () => $n->clientes->salvarAcompanhamento($beto, $c, 'site', 'tem'));
    eq(['feita', 'agendada'], [$n->clientes->buscar($admin, $c)['acomp_otimizacao'], $n->clientes->buscar($admin, $c)['acomp_alinhamento']]);
    Clientes::resetAcompanhamento($n->pdo, new DateTimeImmutable('2026-12-02'));
    eq('feita', $n->clientes->buscar($admin, $c)['acomp_otimizacao'], 'quarta nao zera');
    Clientes::resetAcompanhamento($n->pdo, new DateTimeImmutable('2026-12-07'));
    eq('nao_feita', $n->clientes->buscar($admin, $c)['acomp_otimizacao'], 'segunda zera a otimizacao');
    $n->clientes->salvarAcompanhamento($ana, $c, 'otimizacao', 'feita');
    Clientes::resetAcompanhamento($n->pdo, new DateTimeImmutable('2026-12-07 15:00'));
    eq('feita', $n->clientes->buscar($admin, $c)['acomp_otimizacao'], 'so uma vez por semana');
    Clientes::resetAcompanhamento($n->pdo, new DateTimeImmutable('2027-01-01'));
    eq('nao_feita', $n->clientes->buscar($admin, $c)['acomp_alinhamento'], 'dia 1 zera o alinhamento');
    // textos dos avisos
    lanca(fn () => $n->esteira->salvarModelos($ana, []), 'administrador');
    $n->esteira->salvarModelos($admin, ['entrada' => 'Chegou {cliente} ({dia})!', 'lembrete' => '']);
    eq(Esteira::MODELOS_PADRAO['lembrete'], $n->esteira->modelos()['lembrete'], 'vazio volta ao padrao');
    $n->esteira->adicionar('video', $c, true);
    ok((bool) preg_match('/^Chegou Acomp \((a definir|[a-zç]+-feira)\)!$/u', $n->esteira->avisos()[0]['texto']), 'usa o texto salvo');
});

t('agente de Social Media pelo MCP: ve os posts do dia, comeca, avisa falta de dado e entrega para aprovacao; nao mexe no que esta com a equipe', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $mcp = static fn (string $agente, string $f, array $a = []): array => (fn (array $r): array => $r['structuredContent'] ?? $r)($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $agente)['result']);
    $c = $n->clientes->criar($ana, ['nome' => 'Post Cliente', 'cores' => '#ff0000']);
    $id = $n->esteira->adicionar('social', $c, true);
    $n->esteira->editar($admin, $id, ['dia' => 'quarta']);
    $lista = $mcp('social_media', 'listar_posts_do_dia', ['dia' => 'quarta'])['posts'];
    eq(['Post Cliente', 'A produzir', true, '#ff0000'], [$lista[0]['cliente'], $lista[0]['etapa'], $lista[0]['pode_trabalhar'], $lista[0]['ficha']['cores']]);
    eq('a_produzir', $lista[0]['coluna'], 'id da coluna exposto ao agente');
    eq([], $mcp('social_media', 'listar_posts_do_dia', ['dia' => 'sexta'])['posts']);
    ok(!empty($mcp('criativos', 'listar_posts_do_dia')['isError']), 'outros agentes nao tem');
    eq('Em produção', $mcp('social_media', 'comecar_post', ['id' => $id])['etapa']);
    eq('Falta dado', $mcp('social_media', 'post_falta_dado', ['id' => $id, 'o_que_falta' => 'Fotos da loja'])['etapa']);
    ok(str_contains($n->esteira->cartoes($admin, 'social')[0]['observacao'], 'Fotos da loja'));
    ok(!empty($mcp('social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'drive', 'legenda' => 'x'])['isError']), 'link precisa ser https');
    eq('Aprovação do designer', $mcp('social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'https://drive.exemplo.com/a', 'legenda' => 'Legenda pronta'])['etapa']);
    $cartao = $n->esteira->cartoes($admin, 'social')[0];
    eq(['aprovacao', 'https://drive.exemplo.com/a', 'Legenda pronta'], [$cartao['coluna'], $cartao['link'], $cartao['observacao']]);
    ok(!empty($mcp('social_media', 'comecar_post', ['id' => $id])['isError']), 'ja esta com a equipe: o agente nao mexe');
});

/** Cartao social de teste: cliente com Social Media, dia 'quinta', ja entregue na semana de 30/11 (se $entregue). */
function cartao_social_quinta(array $n, array $ana, string $nome, bool $entregue = true): int
{
    $ids = array_column($n['n']->clientes->entregaveis(), 'id', 'nome');
    $c = $n['n']->clientes->criar($ana, ['nome' => $nome, 'status' => 'novo', 'entregaveis' => $ids['Tráfego e Social Media']]);
    $n['n']->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-02 09:00'));
    $id = (int) $n['n']->esteira->cartoes($n['admin'], 'social')[0]['id'];
    $n['n']->pdo->exec("UPDATE esteira SET dia = 'quinta' WHERE id = $id");

    if ($entregue) {
        $n['n']->esteira->agente($id, 'comecar');
        $n['n']->esteira->agente($id, 'entregar', 'Legenda X', 'https://drive.google.com/a');
        $n['n']->pdo->exec("UPDATE esteira SET semana = '2026-11-30', entregue_em = '2026-12-03T09:00:00-03:00' WHERE id = $id");
    }

    return $id;
}

t('esteira social: virada arquiva o post da semana passada parado em Aprovação e começa limpo', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Virada');
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-09 08:00')), 'quarta: ainda não é o dia');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')), 'quinta: arquiva');
    $c = $n->esteira->cartoes($admin, 'social')[0];
    eq(['a_produzir', '', '', '2026-12-07'], [$c['coluna'], $c['link'], $c['observacao'], $c['semana']]);
    $h = $n->pdo->query('SELECT semana, etapa, link, legenda FROM esteira_historico')->fetchAll();
    eq([['semana' => '2026-11-30', 'etapa' => 'aprovacao', 'link' => 'https://drive.google.com/a', 'legenda' => 'Legenda X']], $h);
});

t('esteira social: virada é idempotente e não toca post desta semana', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Idempotente');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')));
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 15:00')), 'de novo no mesmo dia');
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM esteira_historico')->fetchColumn());
    $n->esteira->agente($id, 'comecar');
    $n->esteira->agente($id, 'entregar', 'Legenda nova', 'https://drive.google.com/b');
    $n->pdo->exec("UPDATE esteira SET semana = '2026-12-07' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-11 10:00')), 'sexta: o post é desta semana');
    eq('aprovacao', $n->esteira->cartoes($admin, 'social')[0]['coluna']);
});

t('esteira social: virada pega dia perdido e não roda no fim de semana', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Perdida', false);
    $n->pdo->exec("UPDATE esteira SET coluna = 'agendado', semana = '2026-11-30' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-12 10:00')), 'sábado nunca vira');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-11 10:00')), 'sexta pega a quinta perdida');
});

t('esteira social: virada ignora cartão sem dia e cartão sem post', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Sem Dia');
    $n->pdo->exec("UPDATE esteira SET dia = '' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')));
    eq(['aprovacao', '2026-11-30'], [$n->esteira->cartoes($admin, 'social')[0]['coluna'], $n->esteira->cartoes($admin, 'social')[0]['semana']], 'sem dia: igual');
    $n->pdo->exec("UPDATE esteira SET dia = 'quinta', coluna = 'a_produzir', link = '', semana = NULL WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')));
    eq('2026-12-07', $n->esteira->cartoes($admin, 'social')[0]['semana'], 'sem post: só ganha a semana');
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM esteira_historico')->fetchColumn());
});

t('esteira video: novoCiclo não mexe na esteira de Video Maker', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $c = $n->clientes->criar($ana, ['nome' => 'Oficina Video 2', 'entregaveis' => $ids['Completo + Video Maker']]);
    $id = $n->esteira->adicionar('video', $c);
    $n->pdo->exec("UPDATE esteira SET dia = 'quinta', coluna = 'entregue' WHERE id = $id");
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    eq('entregue', $n->esteira->obter($id)['coluna']);
});

t('esteira social: post da semana atual sem semana (link posto à mão) não é arquivado; entregue na semana passada sem semana é', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Sem Semana', false);
    $n->esteira->editar($admin, $id, ['link' => 'https://drive.google.com/mao']);
    ok($n->esteira->cartoes($admin, 'social')[0]['semana'] !== null, 'editar grava a semana');
    $n->pdo->exec("UPDATE esteira SET semana = NULL, atualizado_em = '2026-12-10T05:00:00-03:00' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')), 'post desta semana: não arquiva');
    $c = $n->esteira->cartoes($admin, 'social')[0];
    eq(['https://drive.google.com/mao', '2026-12-07'], [$c['link'], $c['semana']]);
    $n->pdo->exec("UPDATE esteira SET semana = NULL, entregue_em = '2026-12-03T09:00:00-03:00' WHERE id = $id");
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')), 'entregue na semana passada: arquiva');
    eq('2026-11-30', $n->pdo->query('SELECT semana FROM esteira_historico')->fetchColumn());
});

const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

t('esteira social: arte salva, substitui na mesma semana e vai para o histórico na virada', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Arte');
    $a1 = $n->esteira->salvarArte($id, '2026-11-30', PNG_1X1);
    eq($a1, $n->esteira->salvarArte($id, '2026-11-30', PNG_1X1), 'mesma semana mantém o id');
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM esteira_artes')->fetchColumn());
    lanca(fn () => $n->esteira->salvarArte($id, '2026-11-30', base64_encode('não é imagem')), 'Arte inválida');
    lanca(fn () => $n->esteira->salvarArte($id, '2026-11-30', '@@@não-base64@@@'), 'Arte inválida');
    lanca(fn () => $n->esteira->salvarArte($id, '2026-11-30', base64_encode(str_repeat('x', Esteira::ARTE_MAX + 1))), 'Arte inválida');
    eq('image/png', $n->esteira->arte($admin, $a1)['mime']);
    eq(base64_decode(PNG_1X1), $n->esteira->arte($admin, $a1)['dados']);
    eq($a1, $n->esteira->cartoes($admin, 'social')[0]['arte_id'] ?? null, 'cartão da semana 2026-11-30 aponta a arte');
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    $h = $n->esteira->historico($admin, $id);
    eq(1, count($h));
    eq([$a1, '2026-11-30', 'aprovacao', 'https://drive.google.com/a', 'Legenda X'], [$h[0]['arte_id'], $h[0]['semana'], $h[0]['etapa'], $h[0]['link'], $h[0]['legenda']]);
    ok($h[0]['etapa_nome'] !== '', 'nome da etapa');
    eq(null, $n->esteira->cartoes($admin, 'social')[0]['arte_id'], 'cartão novo sem arte');
});

t('esteira social: artes com mais de 12 semanas são apagadas na virada', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Velha');
    $velha = $n->esteira->salvarArte($id, '2026-08-31', PNG_1X1);
    $recente = $n->esteira->salvarArte($id, '2026-09-21', PNG_1X1);
    $n->pdo->prepare("INSERT INTO esteira_historico (esteira_id, semana, etapa, link, legenda, entregue_em, arquivado_em, arte_id) VALUES (?, '2026-08-31', 'entregue', '', '', NULL, '2026-09-03T06:00:00-03:00', ?)")->execute([$id, $velha]);
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    eq(null, $n->esteira->arte($admin, $velha), 'mais de 84 dias: apagada');
    ok($n->esteira->arte($admin, $recente) !== null, 'dentro de 12 semanas: fica');
    $h = array_column($n->esteira->historico($admin, $id), 'arte_id', 'semana');
    eq(null, $h['2026-08-31'], 'histórico dela fica sem arte');
});

t('esteira social: arte e histórico só para quem vê o cartão', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Acesso');
    $a = $n->esteira->salvarArte($id, '2026-11-30', PNG_1X1);
    $n->pdo->exec('UPDATE usuarios SET abas = \'rotina\' WHERE id = ' . (int) $beto['id']);
    $beto = $n->auth->buscar((int) $beto['id']);
    lanca(fn () => $n->esteira->arte($beto, $a), 'outra pessoa');
    lanca(fn () => $n->esteira->historico($beto, $id), 'outra pessoa');
    $n->pdo->exec('UPDATE esteira SET responsavel_id = ' . (int) $beto['id'] . ' WHERE id = ' . $id);
    ok($n->esteira->arte($beto, $a) !== null, 'responsável vê');
    eq(null, $n->esteira->arte($admin, 999999));
});

function mcp_social(Nucleo $n, string $agente, string $f, array $a = []): array
{
    return (fn (array $r): array => $r['structuredContent'] ?? $r)($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $agente)['result']);
}

t('esteira social MCP: post_etapa leva o post da semana para agendado e publicado', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Etapa');
    $r = mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-11-30', 'etapa' => 'agendado']);
    eq([true, 'cartao', '2026-11-30'], [$r['ok'], $r['onde'], $r['semana']]);
    eq('agendado', $n->esteira->cartoes($admin, 'social')[0]['coluna']);
    $n->pdo->exec("UPDATE esteira SET rebranding = 1 WHERE id = $id");
    mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-11-30', 'etapa' => 'publicado']);
    $c = $n->esteira->cartoes($admin, 'social')[0];
    eq(['publicado', false], [$c['coluna'], $c['rebranding']]);
    ok($c['aprovado_em'] !== null && $c['etapa_em'] !== null, 'grava aprovado_em e etapa_em');
});

t('esteira social MCP: post_etapa recusa post não entregue, etapa inválida e agente sem permissão', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Etapa 2', false);
    $n->esteira->agente($id, 'comecar');
    $r = mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-12-07', 'etapa' => 'a_produzir']);
    ok(!empty($r['isError']) && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Etapa inválida'), 'etapa inválida');
    $r = mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-12-07', 'etapa' => 'agendado']);
    ok(!empty($r['isError']) && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'ainda não foi entregue'), 'em produção');
    eq('em_producao', $n->esteira->cartoes($admin, 'social')[0]['coluna']);
    $r = mcp_social($n, 'criativos', 'post_etapa', ['id' => $id, 'semana' => '2026-12-07', 'etapa' => 'agendado']);
    ok(!empty($r['isError']) && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Ferramenta só do agente de Social Media'), 'permissão');
});

t('esteira social MCP: post_etapa de semana arquivada vai para o histórico', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Etapa 3');
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    $r = mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-11-30', 'etapa' => 'publicado']);
    eq('historico', $r['onde']);
    eq('publicado', $n->esteira->historico($admin, $id)[0]['etapa']);
    eq('a_produzir', $n->esteira->cartoes($admin, 'social')[0]['coluna'], 'cartão novo intacto');
    $r = mcp_social($n, 'social_media', 'post_etapa', ['id' => $id, 'semana' => '2026-10-05', 'etapa' => 'publicado']);
    ok(!empty($r['isError']) && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Post dessa semana não encontrado'), 'semana sem post');
});

t('esteira social: post_etapa só anda para frente no cartão (com o cliente, ajuste, agendado, publicado; cancelado é final)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Frente');
    $vai = fn (string $etapa): array => $n->esteira->etapaDoEscritorio($id, '2026-11-30', $etapa);
    $col = fn (): string => $n->esteira->obter($id)['coluna'];
    $r = $vai('com_cliente');
    eq([true, 'cartao', true, 'com_cliente'], [$r['ok'], $r['onde'], $r['mudou'], $col()]);
    eq(false, $vai('com_cliente')['mudou'], 'mesma etapa: nada muda');
    eq(true, $vai('ajuste')['mudou'], 'com o cliente -> ajuste');
    eq('ajuste', $col());
    eq(true, $vai('com_cliente')['mudou'], 'ajuste -> com o cliente (mesmo nível)');
    eq(true, $vai('agendado')['mudou']);
    $r = $vai('com_cliente');
    eq([true, false, 'agendado'], [$r['ok'], $r['mudou'], $col()], 'voltar para com o cliente é ignorado');
    eq(true, $vai('publicado')['mudou']);
    eq([false, 'publicado'], [$vai('agendado')['mudou'], $col()], 'publicado é final');
    eq([false, 'publicado'], [$vai('cancelado')['mudou'], $col()], 'publicado não vira cancelado');
    lanca(fn () => $n->esteira->etapaDoEscritorio($id, '30/11/2026', 'agendado'), 'Semana inválida');
    lanca(fn () => $n->esteira->etapaDoEscritorio($id, '', 'agendado'), 'Semana inválida');
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Cancela');
    eq(true, $n->esteira->etapaDoEscritorio($id, '2026-11-30', 'cancelado')['mudou'], 'aprovação -> cancelado');
    eq(false, $n->esteira->etapaDoEscritorio($id, '2026-11-30', 'publicado')['mudou'], 'cancelado é final');
    eq('cancelado', $n->esteira->obter($id)['coluna']);
});

t('esteira social: post_etapa só anda para frente no histórico', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Frente Hist');
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    $vai = fn (string $etapa): array => $n->esteira->etapaDoEscritorio($id, '2026-11-30', $etapa);
    $etapa = fn (): string => $n->esteira->historico($admin, $id)[0]['etapa'];
    eq([true, 'historico', 'agendado'], [$vai('agendado')['mudou'], 'historico', $etapa()]);
    $r = $vai('com_cliente');
    eq([true, 'historico', false, 'agendado'], [$r['ok'], $r['onde'], $r['mudou'], $etapa()], 'voltar é ignorado');
    eq([true, 'cancelado'], [$vai('cancelado')['mudou'], $etapa()]);
    eq([false, 'cancelado'], [$vai('publicado')['mudou'], $etapa()], 'cancelado é final');
    eq('a_produzir', $n->esteira->obter($id)['coluna'], 'cartão novo intacto');
});

t('esteira social: virada não grava nada quando não há o que virar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Sem Escrita');
    $mudancas = fn (): int => (int) $n->pdo->query('SELECT total_changes()')->fetchColumn();
    $n->pdo->exec("UPDATE esteira SET dia = 'sexta' WHERE id = $id");
    $antes = $mudancas();
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')), 'quinta: o dia dele é sexta');
    eq($antes, $mudancas(), 'nada gravado (nem a limpeza de artes)');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-11 06:00')));
    $antes = $mudancas();
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-11 09:00')), 'segunda chamada no dia');
    eq($antes, $mudancas(), 'segunda chamada não grava');
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM esteira_historico')->fetchColumn());
});

t('esteira social: cartão parado em A produzir de semana antiga perde a observação; sem semana mantém', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Obs', false);
    $n->pdo->exec("UPDATE esteira SET coluna = 'a_produzir', link = '', semana = '2026-11-30', observacao = 'nota da semana passada' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')));
    eq(['2026-12-07', ''], [$n->esteira->obter($id)['semana'], $n->esteira->obter($id)['observacao']]);
    $n->pdo->exec("UPDATE esteira SET semana = NULL, observacao = 'nota do cartão novo' WHERE id = $id");
    eq(0, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 07:00')));
    eq(['2026-12-07', 'nota do cartão novo'], [$n->esteira->obter($id)['semana'], $n->esteira->obter($id)['observacao']]);
});

t('esteira social: migração v41 preenche a semana dos cartões que já existiam e a virada respeita', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $casos = [
        'Loja V41 Nova' => ['aprovacao', 'https://drive.google.com/nova', '2026-12-07T09:00:00-03:00'],
        'Loja V41 Velha' => ['aprovacao', 'https://drive.google.com/velha', '2026-12-03T09:00:00-03:00'],
        'Loja V41 Vazia' => ['a_produzir', '', '2026-12-01T09:00:00-03:00'],
    ];
    $id = [];
    foreach ($casos as $nome => [$coluna, $link, $quando]) {
        $c = $n->clientes->criar($ana, ['nome' => $nome, 'status' => 'novo', 'entregaveis' => $ids['Tráfego e Social Media']]);
        $n->onboarding->concluir($ana, $c, new DateTimeImmutable('2026-12-02 09:00'));
        $id[$nome] = (int) $n->pdo->query("SELECT id FROM esteira WHERE tipo = 'social' AND cliente_id = $c")->fetchColumn();
        // estado de antes da v41: sem semana, sem etapa_em, sem entregue_em
        $n->pdo->prepare("UPDATE esteira SET dia = 'quinta', coluna = ?, link = ?, atualizado_em = ?, semana = NULL, etapa_em = NULL, entregue_em = NULL WHERE id = ?")
            ->execute([$coluna, $link, $quando, $id[$nome]]);
    }
    (new ReflectionMethod('Db', 'v41'))->invoke(null, $n->pdo);
    $e = fn (string $nome): array => $n->esteira->obter($id[$nome]);
    eq(['2026-12-07', '2026-12-07T09:00:00-03:00', '2026-12-07T09:00:00-03:00'], [$e('Loja V41 Nova')['semana'], $e('Loja V41 Nova')['entregue_em'], $e('Loja V41 Nova')['etapa_em']], 'link de segunda 07/12');
    eq(['2026-11-30', '2026-12-03T09:00:00-03:00', '2026-12-03T09:00:00-03:00'], [$e('Loja V41 Velha')['semana'], $e('Loja V41 Velha')['entregue_em'], $e('Loja V41 Velha')['etapa_em']], 'link de quinta 03/12');
    eq([null, null, '2026-12-01T09:00:00-03:00'], [$e('Loja V41 Vazia')['semana'], $e('Loja V41 Vazia')['entregue_em'], $e('Loja V41 Vazia')['etapa_em']], 'sem post: sem semana');
    eq(1, $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00')), 'quinta 10/12: só a de 03/12 arquiva');
    eq([$id['Loja V41 Velha']], array_map('intval', $n->pdo->query('SELECT esteira_id FROM esteira_historico')->fetchAll(PDO::FETCH_COLUMN)));
    eq(['aprovacao', 'https://drive.google.com/nova'], [$e('Loja V41 Nova')['coluna'], $e('Loja V41 Nova')['link']], 'a de 07/12 fica');
    eq('a_produzir', $e('Loja V41 Velha')['coluna']);
});

t('esteira social MCP: entregar_post com arte_base64 salva a arte; arte inválida não muda a etapa; trocar a arte muda arte_v', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Entrega Arte', false);
    $n->esteira->agente($id, 'comecar');
    $r = mcp_social($n, 'social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'https://drive.exemplo.com/a', 'legenda' => 'L', 'arte_base64' => '@@@']);
    ok(!empty($r['isError']) && str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'Arte inválida'), 'arte inválida falha');
    $c = $n->esteira->cartoes($admin, 'social')[0];
    eq(['em_producao', null], [$c['coluna'], $c['arte_id']], 'nada mudou');
    $r = mcp_social($n, 'social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'https://drive.exemplo.com/a', 'legenda' => 'L', 'arte_base64' => PNG_1X1]);
    eq((new DateTimeImmutable('monday this week'))->format('Y-m-d'), $r['semana'] ?? null, 'semana atual (o teste não depende mais da data em que roda)');
    $c = $n->esteira->cartoes($admin, 'social')[0];
    eq('aprovacao', $c['coluna']);
    ok($c['arte_id'] !== null && $c['arte_v'] !== null, 'arte_id e arte_v');
    $n->pdo->exec("UPDATE esteira_artes SET criado_em = '2020-01-01T00:00:00-03:00'");
    $v = $n->esteira->cartoes($admin, 'social')[0]['arte_v'];
    eq('2020-01-01T00:00:00-03:00', $v);
    mcp_social($n, 'social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'https://drive.exemplo.com/a', 'legenda' => 'L']);
    $n->pdo->exec("UPDATE esteira SET coluna = 'em_producao' WHERE id = $id");
    mcp_social($n, 'social_media', 'entregar_post', ['id' => $id, 'link_arte' => 'https://drive.exemplo.com/a', 'legenda' => 'L', 'arte_base64' => PNG_1X1]);
    ok($n->esteira->cartoes($admin, 'social')[0]['arte_v'] !== $v, 'arte trocada muda arte_v');
    eq($c['arte_id'], $n->esteira->cartoes($admin, 'social')[0]['arte_id'], 'mesmo id');
});

t('esteira social: quem tem a aba Esteira · Social Media vê todos os cartões, arte, histórico e o aviso; só mexe no que é dele', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = cartao_social_quinta(compact('n', 'admin'), $ana, 'Loja Pablo');
    $a = $n->esteira->salvarArte($id, '2026-11-30', PNG_1X1);
    $n->pdo->exec('UPDATE usuarios SET abas = \'designer\' WHERE id = ' . (int) $beto['id']);
    $pablo = $n->auth->buscar((int) $beto['id']);
    ok(in_array('designer', Auth::abasDe($pablo), true), 'aba Designer ligada');
    $lista = $n->esteira->cartoes($pablo, 'social');
    eq(['Loja Pablo'], array_column($lista, 'cliente_nome'), 'vê o cartão de outra pessoa');
    eq(false, $lista[0]['pode_editar']);
    eq(true, $n->esteira->cartoes($admin, 'social')[0]['pode_editar']);
    ok($n->esteira->arte($pablo, $a) !== null, 'vê a arte');
    $n->esteira->novoCiclo(new DateTimeImmutable('2026-12-10 06:00'));
    eq(1, count($n->esteira->historico($pablo, $id)), 'vê o histórico');
    eq(['Loja Pablo'], array_column($n->esteira->pendentesDaSemanaPassada($pablo, new DateTimeImmutable('2026-12-10 08:00')), 'cliente_nome'), 'vê o aviso da semana passada');
    lanca(fn () => $n->esteira->mover($pablo, $id, 'em_producao'), 'outra pessoa');
    // Video Maker continua: só os dele
    $n->pdo->exec('UPDATE usuarios SET abas = \'video_maker\' WHERE id = ' . (int) $beto['id']);
    $vm = $n->auth->buscar((int) $beto['id']);
    $cv = $n->clientes->criar($ana, ['nome' => 'Loja Video', 'status' => 'ativo']);
    $n->pdo->exec('UPDATE esteira SET responsavel_id = ' . (int) $admin['id'] . ' WHERE id = ' . $n->esteira->adicionar('video', $cv));
    eq([], $n->esteira->cartoes($vm, 'video'), 'video maker não vê cartão de outra pessoa');
});

t('esteira social: Pablo (aba Designer) busca e adiciona cliente; cadastra cliente novo; recusas e permissões', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $n->pdo->exec('UPDATE usuarios SET abas = \'designer\' WHERE id = ' . (int) $beto['id']);
    $pablo = $n->auth->buscar((int) $beto['id']);
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $pet = $n->clientes->criar($ana, ['nome' => 'Pet Food', 'status' => 'ativo']);
    $n->clientes->criar($ana, ['nome' => 'Pet Desligado', 'status' => 'desligado']);
    ok($n->esteira->podeAdicionar($pablo, 'social') && $n->esteira->podeAdicionar($admin, 'social'), 'Pablo e admin adicionam');
    ok(!$n->esteira->podeAdicionar($pablo, 'video') && !$n->esteira->podeAdicionar($ana, 'social'), 'vídeo e gestor sem a aba não');
    eq([['id' => $pet, 'nome' => 'Pet Food', 'entregavel_nome' => '']], $n->esteira->buscarParaAdicionar($pablo, 'social', 'pet'), 'acha Pet Food, não o desligado');
    eq([$pet], array_column($n->esteira->buscarParaAdicionar($pablo, 'social', 'PÉT f'), 'id'), 'sem acento e sem caixa');
    $id = $n->esteira->adicionarPelaTela($pablo, 'social', $pet, 'quarta');
    $c = array_column($n->esteira->cartoes($admin, 'social'), null, 'id')[$id];
    eq(['a_produzir', true, 'quarta'], [$c['coluna'], $c['rebranding'], $c['dia']], 'A produzir, Re-Branding e quarta');
    eq([], $n->esteira->buscarParaAdicionar($pablo, 'social', 'pet'), 'já na esteira: some da busca');
    // cadastro de cliente novo
    $cid = $n->esteira->cadastrarClienteSocial($pablo, ['nome' => 'Studio Nova', 'entregavel' => $ids['Tráfego e Social Media'], 'dia' => 'sexta', 'instagram' => '@studionova', 'drive' => 'https://drive.google.com/x']);
    $novo = $n->pdo->query('SELECT c.* FROM clientes c JOIN esteira e ON e.cliente_id = c.id WHERE e.id = ' . $cid)->fetch();
    eq(['Studio Nova', null, 'ativo', $ids['Tráfego e Social Media'], 'https://drive.google.com/x'], [$novo['nome'], $novo['gestor_id'], $novo['status'], $novo['entregaveis'], $novo['link']]);
    ok(str_contains((string) $novo['observacoes'], 'Instagram: @studionova'), 'Instagram nas observações');
    eq(['sexta', true], [$n->esteira->obter($cid)['dia'], (int) $n->esteira->obter($cid)['rebranding'] === 1], 'cartão em sexta com Re-Branding');
    lanca(fn () => $n->esteira->cadastrarClienteSocial($pablo, ['nome' => 'studio nová', 'entregavel' => $ids['Tráfego e Social Media']]), 'Já existe');
    lanca(fn () => $n->esteira->cadastrarClienteSocial($pablo, ['nome' => 'Outro', 'entregavel' => $ids['Tráfego']]), 'Escolha um plano com Social Media');
    lanca(fn () => $n->esteira->cadastrarClienteSocial($pablo, ['nome' => 'Outro', 'entregavel' => $ids['Tráfego e Social Media'], 'drive' => 'ftp://x']), 'https://');
    lanca(fn () => $n->esteira->cadastrarClienteSocial($pablo, ['nome' => '', 'entregavel' => $ids['Tráfego e Social Media']]), '120');
    // sem a aba Designer: AcessoNegado nos três
    foreach ([fn () => $n->esteira->buscarParaAdicionar($ana, 'social', 'pet'), fn () => $n->esteira->adicionarPelaTela($ana, 'social', $pet),
        fn () => $n->esteira->cadastrarClienteSocial($ana, ['nome' => 'X', 'entregavel' => $ids['Tráfego e Social Media']])] as $f) {
        try {
            $f();
            throw new RuntimeException('era esperado AcessoNegado');
        } catch (AcessoNegado $e) {
            ok(str_contains($e->getMessage(), 'Só quem cuida da esteira adiciona.'));
        }
    }
});

t('esteira social: adicionarPelaTela recusa cliente que já está na esteira (não mexe no dia do cartão)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $pet = $n->clientes->criar($ana, ['nome' => 'Pet Repetido', 'status' => 'ativo']);
    $id = $n->esteira->adicionarPelaTela($admin, 'social', $pet, 'quarta');
    lanca(fn () => $n->esteira->adicionarPelaTela($admin, 'social', $pet, 'sexta'), 'já está na esteira');
    eq('quarta', $n->esteira->obter($id)['dia'], 'dia intacto');
});

t('esteira social MCP: adicionar_cliente_social acha pelo nome, cria, não duplica e só o Social/Escritório usa', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $ids = array_column($n->clientes->entregaveis(), 'id', 'nome');
    $pet = $n->clientes->criar($ana, ['nome' => 'Pet Food', 'status' => 'ativo']);
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'PET FOOD']);
    eq([$pet, false, false], [$r['cliente_id'], $r['cliente_criado'], $r['ja_estava']]);
    $c = $n->esteira->obter($r['cartao_id']);
    eq([1, 'a_produzir'], [(int) $c['rebranding'], $c['coluna']], 'Re-Branding');
    eq($n->esteira->obter($r['cartao_id'])['dia'], $r['dia'], 'dia do cartão');
    $r2 = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Pet Food']);
    eq([true, $r['cartao_id']], [$r2['ja_estava'], $r2['cartao_id']]);
    eq(1, (int) $n->pdo->query("SELECT COUNT(*) FROM esteira WHERE tipo = 'social' AND cliente_id = $pet")->fetchColumn());
    // cliente novo com clickup_id e plano
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Loja Nova', 'clickup_id' => 'abc', 'plano' => 'tráfego e social media']);
    eq(true, $r['cliente_criado']);
    $cl = $n->pdo->query('SELECT * FROM clientes WHERE id = ' . (int) $r['cliente_id'])->fetch();
    eq(['abc', $ids['Tráfego e Social Media'], null, 'ativo'], [$cl['clickup_id'], $cl['entregaveis'], $cl['gestor_id'], $cl['status']]);
    $r3 = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Outro Nome Qualquer', 'clickup_id' => 'abc']);
    eq([$r['cliente_id'], false, true], [$r3['cliente_id'], $r3['cliente_criado'], $r3['ja_estava']]);
    // plano sem par: entregável vazio; cliente achado pelo nome NÃO ganha o clickup_id informado (revisão final, M2)
    $r4 = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Sem Plano', 'plano' => 'xyz']);
    eq('', (string) $n->pdo->query('SELECT entregaveis FROM clientes WHERE id = ' . (int) $r4['cliente_id'])->fetchColumn());
    $r5 = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'sem plano', 'clickup_id' => 'zzz']);
    eq([$r4['cliente_id'], true], [$r5['cliente_id'], $r5['ja_estava']]);
    eq('', (string) $n->pdo->query('SELECT clickup_id FROM clientes WHERE id = ' . (int) $r4['cliente_id'])->fetchColumn());
    $r = mcp_social($n, 'criativos', 'adicionar_cliente_social', ['nome' => 'Pet Food']);
    ok(!empty($r['isError']), 'outros agentes não');
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => ' ']);
    ok(!empty($r['isError']), 'nome obrigatório');
});

t('esteira social MCP: adicionar_cliente_social não revive cliente desligado (nome ou clickup_id)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $saiu = $n->clientes->criar($ana, ['nome' => 'Clínica Saiu', 'status' => 'desligado']);
    $n->pdo->prepare('UPDATE clientes SET clickup_id = ? WHERE id = ?')->execute(['cu-saiu', $saiu]);
    $total = static fn (): array => [(int) $n->pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn(), (int) $n->pdo->query("SELECT COUNT(*) FROM esteira WHERE tipo = 'social'")->fetchColumn()];
    $antes = $total();
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'CLINICA SAIU']);
    eq([true, true, $saiu, 'Clínica Saiu'], [$r['ok'] ?? null, $r['desligado'] ?? null, $r['cliente_id'] ?? null, $r['cliente_nome'] ?? null], 'pelo nome');
    ok(!isset($r['cartao_id']), 'sem cartão');
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Nome Diferente', 'clickup_id' => 'cu-saiu']);
    eq([true, $saiu], [$r['desligado'] ?? null, $r['cliente_id'] ?? null], 'pelo clickup_id');
    eq($antes, $total(), 'não criou cliente nem cartão');
    eq('desligado', (string) $n->pdo->query('SELECT status FROM clientes WHERE id = ' . $saiu)->fetchColumn());
    // com um ativo de mesmo nome, vale o ativo
    $ativo = $n->clientes->criar($ana, ['nome' => 'Clinica  Saiu ', 'status' => 'ativo']);
    $r = mcp_social($n, 'social_media', 'adicionar_cliente_social', ['nome' => 'Clínica Saiu']);
    eq([$ativo, false], [$r['cliente_id'], $r['desligado'] ?? false]);
});

t('esteira social MCP: listar_posts_do_dia traz cliente_id e o link do Drive na ficha', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $c = $n->clientes->criar($ana, ['nome' => 'Loja Ficha', 'status' => 'ativo', 'link' => 'https://drive.google.com/ficha']);
    $id = $n->esteira->adicionar('social', $c, true);
    $dia = $n->esteira->obter($id)['dia'];
    $r = mcp_social($n, 'social_media', 'listar_posts_do_dia', ['dia' => $dia]);
    $p = array_values(array_filter($r['posts'] ?? $r, static fn ($x) => is_array($x) && ($x['id'] ?? 0) === $id))[0] ?? null;
    ok($p !== null, 'post achado');
    eq([$c, 'https://drive.google.com/ficha'], [$p['cliente_id'], $p['ficha']['link']]);
});
