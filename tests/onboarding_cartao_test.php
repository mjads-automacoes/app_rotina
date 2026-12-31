<?php

declare(strict_types=1);

// Onboarding com as informações do cliente (16/12/2026): cartão na aba Onboarding, leitura do escritório e ficha.

function ocart_marcar(Nucleo $n, int $id): void
{
    $n->pdo->prepare('UPDATE clientes SET em_onboarding = 1 WHERE id = ?')->execute([$id]);
}

function ocart_mcp(Nucleo $n, string $agente, string $ferramenta, array $args = []): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => ['name' => $ferramenta, 'arguments' => $args]], $agente)['result'];
}

t('v47: cliente em onboarding não aparece em Clientes; aparece com comOnboarding', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'PADARIA TESTE', 'dias' => ['segunda'], 'turno' => 'manha']);
    ocart_marcar($n, $id);
    eq([], array_column($n->clientes->listar($ana), 'id'), 'fora da lista padrão');
    eq([$id], array_column($n->clientes->listar($ana, null, true), 'id'), 'aparece com comOnboarding');
    eq(1, $n->clientes->buscar($ana, $id)['em_onboarding']);
    eq([], $n->clientes->buscar($ana, $id)['onboarding'], 'JSON vazio vira []');
    eq('', $n->clientes->buscar($ana, $id)['slug']);
});

t('v47: migração não marca clientes que já existem', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'ANTIGO', 'dias' => ['segunda'], 'turno' => 'manha']);
    $n->pdo->exec('PRAGMA user_version = 46');
    Db::migrate($n->pdo);
    eq(0, $n->clientes->buscar($ana, $id)['em_onboarding']);
});

t('v47: em onboarding (mesmo ativo) fica fora da Minha semana, da carteira das Metas e das ferramentas', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    ocart_marcar($n, $ids['bill']);
    $semana = $n->semana->semana($ana);
    $naSemana = array_merge(array_column($semana['sem_dia'], 'id'), ...array_map(fn ($d) => array_column($d, 'id'), array_values($semana['dias'])));
    ok(!in_array($ids['bill'], $naSemana, true), 'fora da Minha semana');
    ok(in_array($ids['lav'], $naSemana, true), 'os outros continuam');
    eq([], array_values(array_filter(array_column($n->semana->candidatos($ana, 'sexta'), 'id'), fn ($i) => $i === $ids['bill'])), 'fora dos candidatos');

    $n->metas->sincronizar(new DateTimeImmutable('2026-12-14 10:00:00'));
    $carteira = array_map('intval', $n->pdo->query("SELECT cliente_id FROM metas_carteira WHERE data = '2026-12-14'")->fetchAll(PDO::FETCH_COLUMN));
    ok(!in_array($ids['bill'], $carteira, true), 'fora da carteira das Metas');

    $lista = ocart_mcp($n, 'gestor_trafego', 'listar_clientes')['structuredContent'];
    ok(!in_array($ids['bill'], array_column($lista['clientes'], 'id'), true), 'fora do listar_clientes');
    $busca = ocart_mcp($n, Mcp::ESCRITORIO, 'buscar_cliente', ['nome' => 'BILL'])['structuredContent'];
    eq([], array_column(is_array($busca['clientes'] ?? null) ? $busca['clientes'] : $busca, 'id'), 'fora do buscar_cliente');
});

function ocart_plano(Nucleo $n, string $nome = 'Tráfego + LP'): string
{
    return (string) array_column($n->clientes->entregaveis(), 'id', 'nome')[$nome];
}

t('novo cartão: obrigatórios; gestor cria só para si; admin escolhe o gestor', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $plano = ocart_plano($n);
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => 'Padaria', 'entregaveis' => $plano]), 'orçamento');
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => 'Padaria', 'orcamento' => '1500']), 'plano');
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => ' ', 'entregaveis' => $plano, 'orcamento' => '1500']), 'nome');
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => 'Padaria', 'entregaveis' => $plano, 'orcamento' => 'a combinar']), 'orçamento');
    $r = $n->onboarding->novoCartao($ana, ['nome' => 'Padaria do Zé', 'entregaveis' => $plano, 'orcamento' => 'R$ 1.500', 'gestor_id' => $beto['id'], 'notas' => 'Reunião: pão francês']);
    eq(false, $r['reaproveitado']);
    $c = $n->clientes->buscar($admin, $r['id']);
    eq([(int) $ana['id'], 1, 'novo', $plano], [$c['gestor_id'], $c['em_onboarding'], $c['status'], $c['entregaveis']], 'gestor vira ela mesma');
    eq('Reunião: pão francês', $c['onboarding']['notas']);
    lanca(fn () => $n->onboarding->novoCartao($admin, ['nome' => 'Sem gestor', 'entregaveis' => $plano, 'orcamento' => '900']), 'gestor');
    $r2 = $n->onboarding->novoCartao($admin, ['nome' => 'Oficina Beto', 'entregaveis' => $plano, 'orcamento' => '900', 'gestor_id' => $beto['id']]);
    eq((int) $beto['id'], $n->clientes->buscar($admin, $r2['id'])['gestor_id'], 'admin escolhe');
    eq([], array_column($n->clientes->listar($ana), 'id'), 'fora de Clientes');
    eq(['Padaria do Zé'], array_column($n->onboarding->quadro($ana, new DateTimeImmutable('2026-12-16 09:00'))['agendar'], 'nome'), 'na aba Onboarding');
});

t('novo cartão: nome repetido reaproveita quem não teve onboarding e recusa quem já teve', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $plano = ocart_plano($n);
    $velho = $n->clientes->criar($ana, ['nome' => 'Padaria São João', 'status' => 'novo']);
    $r = $n->onboarding->novoCartao($ana, ['nome' => 'padaria sao  joao', 'entregaveis' => $plano, 'orcamento' => '1500']);
    eq([$velho, true], [$r['id'], $r['reaproveitado']]);
    $c = $n->clientes->buscar($ana, $velho);
    eq([1, 'Padaria São João', $plano, '1500'], [$c['em_onboarding'], $c['nome'], $c['entregaveis'], $c['orcamento']], 'marca e completa só o vazio');
    $n->onboarding->concluir($ana, $velho, new DateTimeImmutable('2026-12-16 09:00'));
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => 'PADARIA SÃO JOÃO', 'entregaveis' => $plano, 'orcamento' => '1500']), 'Já existe o cliente');
    eq('padaria sao joao', Onboarding::chaveNome('  Padaria   SÃO João '));
});

t('salvar cartão: notas novas deixam o cartão "lendo"; correção entra em corrigidos; gestor de outro não acha', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Clínica Sol', 'entregaveis' => ocart_plano($n), 'orcamento' => '2000'])['id'];
    $c = $n->onboarding->cartao($ana, $id);
    eq([false, '', null], [$c['lendo'], $c['notas'], $c['leitura']], 'sem notas: nada a ler');
    $c = $n->onboarding->salvarCartao($ana, $id, ['notas' => 'Clínica de estética no centro', 'instagram' => '@clinicasol', 'drive' => 'https://drive.google.com/x',
        'whatsapp_comercial' => '18 99999-0000', 'meta_conta_id' => 'act_123456']);
    eq([true, '@clinicasol', 'https://drive.google.com/x', '18 99999-0000', 'act_123456'], [$c['lendo'], $c['instagram'], $c['drive'], $c['whatsapp_comercial'], $c['meta_conta_id']]);
    lanca(fn () => $n->onboarding->salvarCartao($ana, $id, ['google_ads_id' => '12']), 'Google Ads');
    $c = $n->onboarding->salvarCartao($ana, $id, ['campos' => ['oferta' => 'Limpeza de pele R$ 120']]);
    eq(['oferta'], $c['corrigidos']);
    eq('Limpeza de pele R$ 120', $c['leitura']['campos']['oferta']);
    lanca(fn () => $n->onboarding->salvarCartao($beto, $id, ['notas' => 'x']), 'não encontrado');
    lanca(fn () => $n->onboarding->cartao($beto, $id), 'não encontrado');
});

t('onboarding feito: tira a marca; exige obrigatórios só de quem tem a marca; sem SOLICITAR CRIATIVO nem SOLICITAR SITE', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 09:00');
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Pet Feliz', 'entregaveis' => ocart_plano($n), 'orcamento' => '1000'])['id'];
    $n->pdo->prepare("UPDATE clientes SET orcamento = '' WHERE id = ?")->execute([$id]);
    lanca(fn () => $n->onboarding->concluir($ana, $id, $agora), 'orçamento');
    $n->pdo->prepare("UPDATE clientes SET orcamento = '1000' WHERE id = ?")->execute([$id]);
    $criadas = $n->onboarding->concluir($ana, $id, $agora);
    eq(['RESOLVER ACESSOS - PET FELIZ', 'PREPARAR KICKOFF - PET FELIZ', 'ANALISAR CLIENTE - PET FELIZ', 'OTIMIZAR PERFIL GOOGLE - PET FELIZ', 'OTIMIZAR PERFIL INSTAGRAM - PET FELIZ'], $criadas);
    $c = $n->clientes->buscar($ana, $id);
    eq([0, 'novo'], [$c['em_onboarding'], $c['status']]);
    eq([$id], array_column($n->clientes->listar($ana), 'id'), 'agora aparece em Clientes');
    lanca(fn () => $n->onboarding->concluir($ana, $id, $agora), 'já foi');
    // cliente antigo (sem a marca) segue sem exigir orçamento
    $velho = $n->clientes->criar($ana, ['nome' => 'Velho', 'status' => 'novo']);
    eq(3, count(array_filter($n->onboarding->concluir($ana, $velho, $agora), fn ($t) => !str_starts_with($t, 'OTIMIZAR'))), 'acessos, kickoff, analisar');
});

function ocart_cartao(Nucleo $n, array $ator, string $nome, string $notas = ''): int
{
    return $n->onboarding->novoCartao($ator, ['nome' => $nome, 'entregaveis' => ocart_plano($n), 'orcamento' => '1500', 'notas' => $notas])['id'];
}

function ocart_ids(array $lista): array
{
    return array_map('intval', array_column($lista, 'id'));
}

t('leitura: cartão com notas aparece em ler; depois de gravar some; editar notas volta', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 10:00');
    $sem = ocart_cartao($n, $ana, 'Sem Notas');
    $id = ocart_cartao($n, $ana, 'Barbearia Navalha', 'Corte R$ 40, centro de Marília');
    $p = $n->onboarding->paraEscritorio();
    eq([$id], ocart_ids($p['ler']), 'só quem tem notas');
    eq(['Tráfego + LP', '1500'], [$p['ler'][0]['entregavel'], $p['ler'][0]['orcamento']]);
    $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'Corte R$ 40'], 'falta' => [['texto' => 'Horário de sábado', 'quem' => 'gestor']], 'boas_vindas' => 'Olá!'], $agora);
    eq([], ocart_ids($n->onboarding->paraEscritorio()['ler']));
    $c = $n->onboarding->cartao($ana, $id);
    eq([false, 'Corte R$ 40', 'Olá!', false], [$c['lendo'], $c['leitura']['campos']['oferta'], $c['leitura']['boas_vindas'], $c['leitura']['falta'][0]['resolvido']]);
    $n->onboarding->salvarCartao($ana, $id, ['notas' => 'Corte R$ 45 agora']);
    eq([$id], ocart_ids($n->onboarding->paraEscritorio()['ler']), 'notas novas: lê de novo');
    eq(true, $n->onboarding->cartao($ana, $id)['lendo']);
    eq([], array_intersect([$sem], ocart_ids($n->onboarding->paraEscritorio()['ler'])));
});

t('releitura mantém campo corrigido e falta resolvida', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 10:00');
    $id = ocart_cartao($n, $ana, 'Pizzaria Forno', 'Pizza grande R$ 60');
    $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'Pizza R$ 60', 'publico' => 'Famílias'], 'falta' => [['texto' => 'Taxa de entrega', 'quem' => 'gestor']], 'boas_vindas' => 'Oi'], $agora);
    $n->onboarding->salvarCartao($ana, $id, ['campos' => ['oferta' => 'Pizza grande R$ 65'], 'falta_resolver' => [['texto' => 'taxa de entrega', 'resposta' => 'Grátis no centro']], 'notas' => 'Pizza grande R$ 65']);
    $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'Pizza R$ 60 (lida de novo)', 'publico' => 'Famílias e casais'], 'falta' => [['texto' => 'Taxa de Entrega', 'quem' => 'gestor'], ['texto' => 'Logo', 'quem' => 'gestor']], 'boas_vindas' => 'Oi de novo'], $agora->modify('+1 hour'));
    $c = $n->onboarding->cartao($ana, $id);
    eq('Pizza grande R$ 65', $c['leitura']['campos']['oferta'], 'corrigido pela equipe fica');
    eq('Famílias e casais', $c['leitura']['campos']['publico'], 'o resto vem da leitura nova');
    eq([true, 'Grátis no centro'], [$c['leitura']['falta'][0]['resolvido'], $c['leitura']['falta'][0]['resposta']]);
    eq(false, $c['leitura']['falta'][1]['resolvido']);
    eq([false, ['oferta']], [$c['lendo'], $c['corrigidos']]);
});

t('leitura com CPF ou cartão é recusada e nada é gravado', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 10:00');
    $id = ocart_cartao($n, $ana, 'Loja X', 'notas');
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'CPF do dono 123.456.789-09'], 'falta' => [], 'boas_vindas' => ''], $agora), 'dado sensível (CPF)');
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => [], 'falta' => [['texto' => 'cartão 4111 1111 1111 1111', 'quem' => 'gestor']], 'boas_vindas' => ''], $agora), 'dado sensível (cartão)');
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => [], 'falta' => [], 'boas_vindas' => 'Senha: abc123'], $agora), 'dado sensível (senha)');
    eq(null, $n->onboarding->cartao($ana, $id)['leitura']);
});

t('feito antes da leitura: vai para ler e só entra em montar_ficha depois da leitura', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable(); // feito há menos de 30 dias de verdade
    $id = ocart_cartao($n, $ana, 'Academia Força', 'Plano mensal R$ 99');
    $n->onboarding->concluir($ana, $id, $agora);
    $p = $n->onboarding->paraEscritorio();
    eq([[$id], []], [ocart_ids($p['ler']), ocart_ids($p['montar_ficha'])], 'a ficha espera a leitura');
    $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'Plano R$ 99'], 'falta' => [], 'boas_vindas' => 'Oi'], $agora);
    $p = $n->onboarding->paraEscritorio();
    eq([[], [$id]], [ocart_ids($p['ler']), ocart_ids($p['montar_ficha'])]);
    // cartão ainda em onboarding, já lido: não monta ficha
    $outro = ocart_cartao($n, $ana, 'Outro Cartão', 'x');
    $n->onboarding->gravarLeitura($outro, ['campos' => [], 'falta' => [], 'boas_vindas' => ''], $agora);
    eq([$id], ocart_ids($n->onboarding->paraEscritorio()['montar_ficha']));
});

t('marcarFicha grava slug e tira de montar_ficha; slug inválido recusado', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 10:00');
    $id = ocart_cartao($n, $ana, 'Ótica Visão', 'óculos');
    $n->onboarding->concluir($ana, $id, $agora);
    $n->onboarding->gravarLeitura($id, ['campos' => [], 'falta' => [], 'boas_vindas' => ''], $agora);
    lanca(fn () => $n->onboarding->marcarFicha($id, 'Ótica Visão', $agora), 'slug');
    $n->onboarding->marcarFicha($id, 'otica-visao', $agora);
    eq('otica-visao', $n->clientes->buscar($ana, $id)['slug']);
    eq([], ocart_ids($n->onboarding->paraEscritorio()['montar_ficha']));
});

t('criar_onboarding pela ferramenta: gestor por nome; nome ambíguo dá erro; chave de agente recusada', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $r = ocart_mcp($n, Mcp::ESCRITORIO, 'criar_onboarding', ['nome' => 'Doceria Mel', 'gestor_nome' => 'beto', 'quem_nome' => 'Ana', 'entregavel' => 'trafego + lp', 'orcamento' => 'R$ 2.000', 'notas' => 'bolos']);
    ok(!($r['isError'] ?? false), json_encode($r));
    $id = (int) $r['structuredContent']['id'];
    eq(['/onboarding?cartao=' . $id, false], [$r['structuredContent']['link'], $r['structuredContent']['reaproveitado']]);
    $c = $n->clientes->buscar($admin, $id);
    eq([(int) $beto['id'], 1], [$c['gestor_id'], $c['em_onboarding']]);
    // sem gestor_nome: quem mandou, se for gestor
    $r = ocart_mcp($n, Mcp::ESCRITORIO, 'criar_onboarding', ['nome' => 'Doceria Dois', 'quem_nome' => 'Ana', 'entregavel' => 'Tráfego + LP', 'orcamento' => '900']);
    eq((int) $ana['id'], $n->clientes->buscar($admin, (int) $r['structuredContent']['id'])['gestor_id']);
    $n->auth->criar('Ana Paula', 'anap@exemplo.com', 'senhaforte1', 'gestor');
    $n->pdo->exec("UPDATE usuarios SET nome = 'Ana Clara' WHERE nome = 'Ana'");
    $e = ocart_mcp($n, Mcp::ESCRITORIO, 'criar_onboarding', ['nome' => 'Doceria Três', 'gestor_nome' => 'Ana', 'quem_nome' => 'Beto', 'entregavel' => 'Tráfego + LP', 'orcamento' => '900']);
    ok(($e['isError'] ?? false) && str_contains($e['content'][0]['text'], 'nome ambíguo na Rotina: Ana ('), json_encode($e));
    $e = ocart_mcp($n, Mcp::ESCRITORIO, 'criar_onboarding', ['nome' => 'Doceria Quatro', 'gestor_nome' => 'Beto', 'quem_nome' => 'Beto', 'entregavel' => 'Plano Inexistente', 'orcamento' => '900']);
    ok(($e['isError'] ?? false) && str_contains($e['content'][0]['text'], 'plano'), json_encode($e));
    $e = ocart_mcp($n, 'dev_sites', 'criar_onboarding', ['nome' => 'X', 'gestor_nome' => 'Beto', 'quem_nome' => 'Beto', 'entregavel' => 'Tráfego + LP', 'orcamento' => '900']);
    ok(($e['isError'] ?? false), 'chave de agente recusada');
    $l = ocart_mcp($n, Mcp::ESCRITORIO, 'listar_onboarding');
    eq([$id], ocart_ids($l['structuredContent']['ler']), 'só a Doceria Mel tem notas');
    $g = ocart_mcp($n, Mcp::ESCRITORIO, 'onboarding_leitura', ['id' => $id, 'campos' => ['oferta' => 'Bolo R$ 80'], 'falta' => [], 'boas_vindas' => 'Oi', 'notas_em' => $l['structuredContent']['ler'][0]['notas_em']]);
    ok(!($g['isError'] ?? false), json_encode($g));
    $n->onboarding->concluir($admin, $id, new DateTimeImmutable('2026-12-16 10:00'));
    $f = ocart_mcp($n, Mcp::ESCRITORIO, 'onboarding_ficha', ['id' => $id, 'slug' => 'doceria-mel']);
    ok(!($f['isError'] ?? false), json_encode($f));
    eq('doceria-mel', $n->clientes->buscar($admin, $id)['slug']);
});

t('cartão http: gestor cria, aparece em /onboarding e não em /clientes; outro gestor não abre; salvar notas fica "lendo"', function (): void {
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-16 10:00', new DateTimeZone('America/Sao_Paulo')));
    $n = Nucleo::montar($pdo);
    $n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin');
    $n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor');
    $n->auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor');
    $s = [];
    foreach (['ana' => 'ana@exemplo.com', 'beto' => 'beto@exemplo.com'] as $quem => $email) {
        $x = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $x));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $x->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $x));
        $s[$quem] = $x;
    }
    $req = static fn (Sessao $x, string $metodo, string $caminho, array $dados = []): Response =>
        $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $x->d['csrf']], '10.0.0.1', $x));
    $r = $req($s['ana'], 'POST', '/api/onboarding/novo', ['nome' => 'Clínica Riso', 'entregaveis' => ocart_plano($n), 'orcamento' => '1200']);
    eq(200, $r->status, $r->body);
    $id = (int) json_decode($r->body, true)['id'];
    ok(str_contains($req($s['ana'], 'GET', '/onboarding')->body, 'Clínica Riso'), 'na aba Onboarding');
    ok(!str_contains($req($s['ana'], 'GET', '/clientes')->body, 'Clínica Riso'), 'fora de Clientes');
    eq(422, $req($s['ana'], 'POST', '/api/onboarding/novo', ['nome' => 'Sem orçamento', 'entregaveis' => ocart_plano($n)])->status);
    eq(404, $req($s['beto'], 'GET', '/api/onboarding/' . $id)->status, 'Beto não abre o cartão da Ana');
    eq(404, $req($s['beto'], 'POST', '/api/onboarding/' . $id . '/salvar', ['notas' => 'x'])->status);
    $r = $req($s['ana'], 'POST', '/api/onboarding/' . $id . '/salvar', ['notas' => 'Clareamento R$ 500', 'instagram' => '@riso']);
    eq([200, true], [$r->status, json_decode($r->body, true)['cartao']['lendo'] ?? null], $r->body);
    $g = json_decode($req($s['ana'], 'GET', '/api/onboarding/' . $id)->body, true);
    eq(['Clareamento R$ 500', '@riso'], [$g['cartao']['notas'], $g['cartao']['instagram']]);
    ok(str_contains($req($s['ana'], 'GET', '/onboarding', ['cartao' => (string) $id])->body, 'data-abrir="' . $id . '"'), 'link direto abre o cartão');
    eq(200, $req($s['ana'], 'POST', '/api/onboarding/' . $id . '/feito')->status);
    $corpo = $req($s['ana'], 'GET', '/onboarding')->body;
    ok(preg_match('#data-coluna="feito".*?data-onb="abrir"#s', substr($corpo, strpos($corpo, 'data-coluna="feito"'))) === 1, 'revisão 4: cartão feito ainda abre');
});

t('revisão 1: nome de cliente já na rotina é recusado; cliente do social sem dias é reaproveitado e aparece em Agendar', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $ativo = $n->clientes->criar($ana, ['nome' => 'Padaria Ativa', 'status' => 'ativo', 'dias' => ['segunda'], 'turno' => 'manha']);
    lanca(fn () => $n->onboarding->novoCartao($ana, ['nome' => 'padaria ativa', 'entregaveis' => ocart_plano($n), 'orcamento' => '900']), 'Já existe o cliente Padaria Ativa');
    eq(0, $n->clientes->buscar($ana, $ativo)['em_onboarding'], 'continua em Clientes');
    $social = $n->clientes->criarSemGestor(['nome' => 'Loja Social', 'status' => 'ativo']);
    $r = $n->onboarding->novoCartao($ana, ['nome' => 'Loja Social', 'entregaveis' => ocart_plano($n), 'orcamento' => '900']);
    eq([$social, true], [$r['id'], $r['reaproveitado']]);
    eq(['Loja Social'], array_column($n->onboarding->quadro($ana, new DateTimeImmutable('2026-12-16 09:00'))['agendar'], 'nome'), 'cartão aparece mesmo com status ativo');
});

t('revisão 2: feito sem anotações também entra em montar_ficha', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = ocart_cartao($n, $ana, 'Sem Notas Ltda');
    $n->onboarding->concluir($ana, $id, new DateTimeImmutable());
    $p = $n->onboarding->paraEscritorio();
    eq([[], [$id]], [ocart_ids($p['ler']), ocart_ids($p['montar_ficha'])]);
    // cliente antigo sem cartão nenhum: nada
    $velho = $n->clientes->criar($ana, ['nome' => 'Velho', 'status' => 'novo']);
    $n->onboarding->concluir($ana, $velho, new DateTimeImmutable());
    eq([$id], ocart_ids($n->onboarding->paraEscritorio()['montar_ficha']));
});

t('revisão 3: cliente Novo antigo (sem a marca) com anotações é lido', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $velho = $n->clientes->criar($ana, ['nome' => 'Novo Antigo', 'status' => 'novo']);
    $n->onboarding->salvarCartao($ana, $velho, ['notas' => 'reunião feita']);
    eq([$velho], ocart_ids($n->onboarding->paraEscritorio()['ler']));
});

t('revisão 5: telefone e ID longo passam; CPF com espaço e cartão válidos são recusados', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $agora = new DateTimeImmutable('2026-12-16 10:00');
    $id = ocart_cartao($n, $ana, 'Fone Teste', 'x');
    foreach (['WhatsApp 18996260570', 'WhatsApp +55 18 99626-0570', 'Conta 1234567890123456', 'Ligue 0800 123 4567 890'] as $txt) {
        $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => $txt], 'falta' => [], 'boas_vindas' => ''], $agora);
        eq($txt, $n->onboarding->cartao($ana, $id)['leitura']['campos']['oferta'], 'passa: ' . $txt);
    }
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'CPF 123 456 789 09'], 'falta' => [], 'boas_vindas' => ''], $agora), 'CPF');
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'cartão 4111-1111-1111-1111'], 'falta' => [], 'boas_vindas' => ''], $agora), 'cartão');
    lanca(fn () => $n->onboarding->gravarLeitura($id, ['campos' => [], 'falta' => [], 'boas_vindas' => 'a senha é abc123'], $agora), 'senha');
});

t('revisão 6: onboarding_leitura pela ferramenta exige notas_em', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = ocart_cartao($n, $ana, 'Versao Teste', 'v1');
    $e = ocart_mcp($n, Mcp::ESCRITORIO, 'onboarding_leitura', ['id' => $id, 'campos' => [], 'falta' => [], 'boas_vindas' => '']);
    ok(($e['isError'] ?? false) && str_contains($e['content'][0]['text'], 'notas_em'), json_encode($e));
    $v1 = $n->onboarding->paraEscritorio()['ler'][0]['notas_em'];
    $n->onboarding->salvarCartao($ana, $id, ['notas' => 'v2']);
    $g = ocart_mcp($n, Mcp::ESCRITORIO, 'onboarding_leitura', ['id' => $id, 'campos' => [], 'falta' => [], 'boas_vindas' => '', 'notas_em' => $v1]);
    ok(!($g['isError'] ?? false), json_encode($g));
    eq(true, $n->onboarding->cartao($ana, $id)['lendo'], 'leu a v1: a v2 ainda espera');
});

t('listar_clientes traz slug e ficha_pendente (cartão feito sem ficha montada)', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = ocart_cartao($n, $ana, 'Cliente Sync');
    $n->onboarding->concluir($ana, $id, new DateTimeImmutable());
    $n->pdo->prepare("UPDATE clientes SET status = 'ativo', dias = 'segunda' WHERE id = ?")->execute([$id]);
    $velho = $n->clientes->criar($ana, ['nome' => 'Velho Sync', 'status' => 'ativo', 'dias' => ['terca'], 'turno' => 'manha']);
    $por = array_column($n->analise->clientes(), null, 'id');
    eq([true, ''], [$por[$id]['ficha_pendente'], $por[$id]['slug']]);
    eq(false, $por[$velho]['ficha_pendente'], 'cliente antigo não espera ficha do cartão');
    $n->onboarding->marcarFicha($id, 'cliente-sync', new DateTimeImmutable());
    $por = array_column($n->analise->clientes(), null, 'id');
    eq([false, 'cliente-sync'], [$por[$id]['ficha_pendente'], $por[$id]['slug']]);
});

t('webhook do ClickUp (22/12/2026): só admin vê/troca o link; POST cria cartão em Agendar com gestor do responsável e notas; repetido não duplica; token errado 404', function (): void {
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-22 10:00', new DateTimeZone('America/Sao_Paulo')));
    $n = Nucleo::montar($pdo);
    $n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin');
    $anaId = $n->auth->criar('Ana Souza', 'ana@exemplo.com', 'senhaforte1', 'gestor');
    $s = [];
    foreach (['admin' => 'admin@exemplo.com', 'ana' => 'ana@exemplo.com'] as $quem => $email) {
        $x = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $x));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $x->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $x));
        $s[$quem] = $x;
    }
    $req = static fn (Sessao $x, string $metodo, string $caminho, array $dados = []): Response =>
        $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $x->d['csrf']], '10.0.0.1', $x));
    eq(403, $req($s['ana'], 'GET', '/api/onboarding/webhook')->status, 'gestor não vê o link');
    ok(!str_contains($req($s['ana'], 'GET', '/onboarding')->body, 'data-onb="webhook"'), 'gestor não vê o botão');
    ok(str_contains($req($s['admin'], 'GET', '/onboarding')->body, 'data-onb="webhook"'), 'admin vê o botão');
    $caminho = json_decode($req($s['admin'], 'GET', '/api/onboarding/webhook')->body, true)['caminho'];
    ok(preg_match('#^/webhook/clickup/[0-9a-f]{32}$#', $caminho) === 1, $caminho);
    eq($caminho, json_decode($req($s['admin'], 'GET', '/api/onboarding/webhook')->body, true)['caminho'], 'o mesmo link');

    $fora = static fn (string $c, array $corpo): Response => $app->handle(new Request('POST', $c, [], $corpo, ['Content-Type' => 'application/json'], '10.0.0.9', new Sessao()));
    $corpo = ['auto_id' => 'a1', 'payload' => ['id' => '86abc', 'name' => 'Oficina Teste Webhook', 'status' => ['status' => 'novo cliente'], 'text_content' => 'Cliente quer leads de troca de óleo.',
        'assignees' => [['username' => 'Ana Souza']], 'custom_fields' => [['name' => 'Cidade', 'type' => 'short_text', 'value' => 'Fortaleza']]]];
    $r = $fora($caminho, $corpo);
    eq(200, $r->status, $r->body);
    $j = json_decode($r->body, true);
    eq('criado', $j['situacao']);
    $c = $n->clientes->buscar(Nucleo::sistema(), (int) $j['id']);
    eq([$anaId, 'novo', 1, '86abc'], [(int) $c['gestor_id'], $c['status'], (int) $c['em_onboarding'], $c['clickup_id']]);
    ok(str_contains((string) $c['onboarding']['notas'], 'troca de óleo') && str_contains((string) $c['onboarding']['notas'], 'Cidade: Fortaleza'), 'descrição e campos nas anotações');
    $q = $n->onboarding->quadro($n->auth->buscar($anaId), new DateTimeImmutable('2026-12-22'));
    eq(['Oficina Teste Webhook'], array_column($q['agendar'], 'nome'), 'em Agendar Onboarding da Ana');
    eq('atualizado', json_decode($fora($caminho, $corpo)->body, true)['situacao'], 'mesma tarefa de novo');
    eq(1, (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE clickup_id = '86abc'")->fetchColumn(), 'sem duplicar');
    eq(400, $fora($caminho, ['payload' => ['id' => '1']])->status, 'sem nome');
    eq(404, $fora('/webhook/clickup/' . str_repeat('0', 32), $corpo)->status, 'token errado');
    $novo = json_decode($req($s['admin'], 'POST', '/api/onboarding/webhook', ['novo' => 1])->body, true)['caminho'];
    ok($novo !== $caminho, 'link novo');
    eq(404, $fora($caminho, $corpo)->status, 'o antigo para de funcionar');
    $semGestor = json_decode($fora($novo, ['payload' => ['id' => '86xyz', 'name' => 'Loja Sem Dono']])->body, true);
    eq(0, (int) $n->clientes->buscar(Nucleo::sistema(), (int) $semGestor['id'])['gestor_id'], 'sem responsável quando não bate');
});

t('menu ⋮ do cartão (22/12/2026): editar muda nome/plano/orçamento; excluir apaga o "novo" e só tira do Onboarding quem já existia; feito não muda', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $plano = ocart_plano($n);
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Padaria Editar', 'entregaveis' => $plano, 'orcamento' => '900'])['id'];
    $c = $n->onboarding->editarCartao($ana, $id, ['nome' => 'Padaria Editada', 'entregaveis' => $plano, 'orcamento' => 'R$ 1.200']);
    eq(['Padaria Editada', 'R$ 1.200', $plano], [$c['nome'], $c['orcamento'], $c['entregaveis']]);
    lanca(fn () => $n->onboarding->editarCartao($ana, $id, ['nome' => '', 'entregaveis' => $plano, 'orcamento' => '900']), 'nome');
    lanca(fn () => $n->onboarding->excluirCartao($beto, $id), '');
    eq('excluido', $n->onboarding->excluirCartao($ana, $id));
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM clientes WHERE id = ' . (int) $id)->fetchColumn(), 'apagado');
    $social = $n->clientes->criarSemGestor(['nome' => 'Loja do Social', 'status' => 'ativo']);
    $id2 = $n->onboarding->novoCartao($ana, ['nome' => 'loja do social', 'entregaveis' => $plano, 'orcamento' => '700'])['id'];
    eq($social, $id2);
    $n->onboarding->agendar($ana, $id2, '2026-12-23T10:00');
    eq('fora_do_onboarding', $n->onboarding->excluirCartao($ana, $id2));
    eq([0, null], [(int) $n->clientes->buscar($admin, $id2)['em_onboarding'], $n->onboarding->agenda($id2)], 'continua em Clientes, sem data');
    $id3 = $n->onboarding->novoCartao($ana, ['nome' => 'Feito Ja', 'entregaveis' => $plano, 'orcamento' => '700'])['id'];
    $n->onboarding->concluir($ana, $id3, new DateTimeImmutable('2026-12-22 10:00'));
    lanca(fn () => $n->onboarding->excluirCartao($ana, $id3), 'já feito');
    lanca(fn () => $n->onboarding->editarCartao($ana, $id3, ['nome' => 'X', 'entregaveis' => $plano, 'orcamento' => '700']), 'já feito');
});

t('voltar para Agendar (22/12/2026): só admin; apaga tarefas abertas do início e as esteiras criadas pelo feito; Feito de novo recria', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $plano = ocart_plano($n);
    $antes = $n->clientes->criarSemGestor(['nome' => 'Loja Antiga', 'status' => 'novo']);
    $n->pdo->prepare("INSERT INTO esteira (tipo, cliente_id, coluna, criado_em, atualizado_em) VALUES ('social', ?, 'a_produzir', '2026-01-01T00:00:00-03:00', '2026-01-01T00:00:00-03:00')")->execute([$antes]);
    $id = $n->onboarding->novoCartao($admin, ['nome' => 'loja antiga', 'gestor_id' => $ana['id'], 'entregaveis' => $plano, 'orcamento' => '800'])['id'];
    eq($antes, $id);
    $criadas = $n->onboarding->concluir($admin, $id, new DateTimeImmutable('2026-12-22 10:00'));
    ok(count($criadas) >= 3, 'tarefas criadas');
    $esteiras = (int) $n->pdo->query('SELECT COUNT(*) FROM esteira WHERE cliente_id = ' . $id)->fetchColumn();
    lanca(fn () => $n->onboarding->voltarParaAgendar($ana, $id), 'administrador');
    $n->onboarding->voltarParaAgendar($admin, $id);
    eq(null, $n->onboarding->estado($id));
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM tarefas WHERE cliente_id = $id AND origem_chave LIKE 'onb:%'")->fetchColumn(), 'tarefas abertas apagadas');
    eq(1, (int) $n->pdo->query('SELECT COUNT(*) FROM esteira WHERE cliente_id = ' . $id)->fetchColumn(), 'só a esteira antiga ficou');
    ok($esteiras >= 1, 'tinha esteiras');
    $q = $n->onboarding->quadro($admin, new DateTimeImmutable('2026-12-22'));
    eq([$id], array_column($q['agendar'], 'id'), 'de volta em Agendar');
    ok(count($n->onboarding->concluir($admin, $id, new DateTimeImmutable('2026-12-23 10:00'))) >= 3, 'Feito de novo recria as tarefas');
    lanca(fn () => $n->onboarding->voltarParaAgendar($admin, $n->onboarding->novoCartao($admin, ['nome' => 'Nunca Feito', 'gestor_id' => $ana['id'], 'entregaveis' => $plano, 'orcamento' => '800'])['id']), 'ainda não foi feito');
});

t('ficha no Feito (22/12/2026): leitura do escritório + "Rótulo: valor" das anotações preenchem só o vazio; leitura depois do Feito também preenche', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $plano = ocart_plano($n);
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Oficina Ficha', 'entregaveis' => $plano, 'orcamento' => '900',
        'notas' => "Reunião com o dono.\nNome da empresa: Oficina Ficha LTDA\nE-mail: contato@oficinaficha.com.br\nTelefone: (85) 99999-1234"])['id'];
    $n->onboarding->salvarCartao($ana, $id, ['whatsapp_comercial' => '(85) 98888-7777']);
    $notasEm = $n->clientes->buscar($ana, $id)['onboarding']['notas_em'];
    $n->onboarding->gravarLeitura($id, ['campos' => ['oferta' => 'Troca de óleo R$ 99', 'publico' => 'Motoristas do bairro', 'cidade' => 'Fortaleza', 'estado' => 'Ceará',
        'site' => 'oficinaficha.com.br', 'plataformas' => 'Google Ads e Meta Ads', 'contato_email' => 'errado', 'whatsapp_comercial' => '(85) 90000-0000', 'cnpj' => '11.222.333/0001-81'],
        'falta' => [], 'boas_vindas' => 'Oi', 'notas_em' => $notasEm], new DateTimeImmutable('2026-12-22 10:00'));
    $n->onboarding->concluir($ana, $id, new DateTimeImmutable('2026-12-22 11:00'));
    $c = $n->clientes->buscar($ana, $id);
    eq(['Oficina Ficha LTDA', 'contato@oficinaficha.com.br', 'Fortaleza', 'CE', 'https://oficinaficha.com.br', ['google', 'meta'], '(85) 98888-7777', '11.222.333/0001-81'],
        [$c['empresa'], $c['contato_email'], $c['cidade'], $c['estado'], $c['link'], $c['plataformas'], $c['whatsapp_comercial'], $c['cnpj']]);
    ok(str_contains($c['contato_telefone'], '99999'), 'telefone das anotações: ' . $c['contato_telefone']);
    ok(str_contains($c['descricao'], 'Oferta: Troca de óleo') && str_contains($c['descricao'], 'Público: Motoristas'), 'descrição: ' . $c['descricao']);
    ok(str_contains($c['observacoes'], 'Reunião com o dono'), 'observações = anotações');

    $id2 = $n->onboarding->novoCartao($ana, ['nome' => 'Leitura Depois', 'entregaveis' => $plano, 'orcamento' => '900', 'notas' => 'Cliente de Recife.'])['id'];
    $n->onboarding->concluir($ana, $id2, new DateTimeImmutable('2026-12-22 11:00'));
    eq('', $n->clientes->buscar($ana, $id2)['cidade']);
    $n->onboarding->gravarLeitura($id2, ['campos' => ['cidade' => 'Recife', 'estado' => 'PE'], 'falta' => [], 'boas_vindas' => '', 'notas_em' => $n->clientes->buscar($ana, $id2)['onboarding']['notas_em']], new DateTimeImmutable('2026-12-22 12:00'));
    eq(['Recife', 'PE'], [$n->clientes->buscar($ana, $id2)['cidade'], $n->clientes->buscar($ana, $id2)['estado']], 'leitura depois do feito');
});

t('responsável no cartão (22/12/2026): só admin troca; com o feito, as tarefas do início em aberto vão para o novo gestor', function (): void {
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Troca Gestor', 'entregaveis' => ocart_plano($n), 'orcamento' => '900'])['id'];
    lanca(fn () => $n->onboarding->trocarResponsavel($ana, $id, (int) $beto['id']), 'administrador');
    eq((int) $beto['id'], $n->onboarding->trocarResponsavel($admin, $id, (int) $beto['id'])['gestor_id']);
    $n->onboarding->concluir($admin, $id, new DateTimeImmutable('2026-12-22 10:00'));
    $n->pdo->exec("UPDATE tarefas SET ordem_quadro = 1 WHERE cliente_id = $id");
    $n->onboarding->trocarResponsavel($admin, $id, (int) $ana['id']);
    eq([(int) $ana['id']], array_values(array_unique(array_map('intval', $n->pdo->query("SELECT responsavel_id FROM tarefas WHERE cliente_id = $id AND origem_chave LIKE 'onb:%'")->fetchAll(PDO::FETCH_COLUMN)))), 'tarefas com a Ana');
    eq(0, (int) $n->pdo->query("SELECT COUNT(*) FROM tarefas WHERE cliente_id = $id AND ordem_quadro IS NOT NULL")->fetchColumn(), 'sem a posicao do quadro antigo');
    lanca(fn () => $n->onboarding->trocarResponsavel($admin, $id, 0), 'responsável');
});

t('só anotações (30/12/2026): no Feito, os dados do formulário colados nas anotações preenchem a ficha inteira, sem leitura do escritório', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $notas = "DADOS: DADOS DO FORMULÁRIO (vendedor)\nValor do projeto: R$ 1.500,00\nNome da empresa: Oficina Exemplo\nSeu nome completo: Maria Teste\nCNPJ: 11.222.333/0001-81\n"
        . "Seu WhatsApp: (68) 99999-0000\nTel/Cel da empresa: (68) 3322-1100\nEndereço da empresa: Estrada Exemplo, 100, Centro - Cruzeiro do Sul/Ac - 69980-000\n"
        . "E-mail da empresa: contato@oficinaexemplo.com.br\nInstagram: @oficina.exemplo\nSite: www.oficinaexemplo.com.br\nCores: azul e laranja\n"
        . "Horário de funcionamento: seg a sex 8h às 18h\nSegmento: mecânica automotiva\nVamos rodar Google Ads e Meta Ads. Conta google 123-456-7890, act_1234567890";
    $id = $n->onboarding->novoCartao($ana, ['nome' => 'Oficina Exemplo', 'entregaveis' => ocart_plano($n), 'orcamento' => '900', 'notas' => $notas])['id'];
    $n->onboarding->concluir($ana, $id, new DateTimeImmutable('2026-12-30 11:00'));
    ok($n->onboarding->fichaPreenchida >= 15, 'campos preenchidos: ' . $n->onboarding->fichaPreenchida);
    $c = $n->clientes->buscar($ana, $id);
    eq(['Oficina Exemplo', 'Maria Teste', '11.222.333/0001-81', 'contato@oficinaexemplo.com.br', 'Cruzeiro do Sul', 'AC', '@oficina.exemplo', 'oficinaexemplo.com.br',
        'https://www.oficinaexemplo.com.br', 'act_1234567890', '123-456-7890', 'azul e laranja', 'seg a sex 8h às 18h', 'mecânica automotiva', ['google', 'meta']],
        [$c['empresa'], $c['contato_nome'], $c['cnpj'], $c['contato_email'], $c['cidade'], $c['estado'], $c['meta_paginas'], $c['dominio'], $c['link'], $c['meta_conta_id'],
            $c['google_ads_id'], $c['cores'], $c['horario'], $c['descricao'], $c['plataformas']]);
    ok(str_contains($c['contato_telefone'], '99999') && str_contains($c['whatsapp_comercial'], '3322'), 'telefones: ' . $c['contato_telefone'] . ' / ' . $c['whatsapp_comercial']);
    ok(str_contains($c['endereco'], 'Estrada Exemplo'), 'endereço: ' . $c['endereco']);
    eq('900', $c['orcamento'], '"Valor do projeto" não vira orçamento');
    ok(str_contains($c['observacoes'], 'Valor do projeto'), 'observações = anotações');
});

t('lerNotas não confunde e-mail com Instagram nem rede social com site', function (): void {
    $r = Onboarding::lerNotas("E-mail: joao@empresa.com.br\nhttps://instagram.com/perfil_teste\nhttps://drive.google.com/x");
    eq(['@perfil_teste', null], [$r['meta_paginas'] ?? null, $r['dominio'] ?? null]);
});

t('Feito sem orçamento (31/12/2026): usa o das anotações, ou o valor informado no clique; sem nenhum, continua pedindo', function (): void {
    [$n, , $ana] = nucleo_teste();
    $sem = function (string $nome, string $notas) use ($n, $ana): int {
        $id = $n->onboarding->novoCartao($ana, ['nome' => $nome, 'entregaveis' => ocart_plano($n), 'orcamento' => '900', 'notas' => $notas])['id'];
        $n->pdo->prepare("UPDATE clientes SET orcamento = '' WHERE id = ?")->execute([$id]);

        return $id;
    };
    $a = $sem('Orc Notas', "Valor do projeto: R$ 2.000,00\n7 - QUANTO PRETENDE INVESTIR EM ANÚNCIOS?\nVai investir R$ 50 por dia.");
    $n->onboarding->concluir($ana, $a, new DateTimeImmutable('2026-12-31 10:00'));
    eq('R$ 50 por dia', $n->clientes->buscar($ana, $a)['orcamento']);
    $b = $sem('Orc Clique', 'Nada de valor aqui.');
    lanca(fn () => $n->onboarding->concluir($ana, $b, new DateTimeImmutable('2026-12-31 10:00')), 'orçamento');
    $n->onboarding->concluir($ana, $b, new DateTimeImmutable('2026-12-31 10:00'), 'R$ 1.500/mês');
    eq('R$ 1.500/mês', $n->clientes->buscar($ana, $b)['orcamento']);
});
