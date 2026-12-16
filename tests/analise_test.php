<?php

declare(strict_types=1);

// Análise do dia (03/12/2026): o escritório publica a análise de cada cliente e o gestor decide as sugestões.

/** Análise padrão de um cliente, com as sugestões pedidas (tipo => texto). */
function analise_item(int $clienteId, array $sugestoes = [], string $nivel = 'amarelo'): array
{
    $lista = [];

    foreach ($sugestoes as $tipo => $texto) {
        $lista[] = ['tipo' => $tipo, 'texto' => $texto, 'dados' => ['origem' => 'teste']];
    }

    return ['cliente_id' => $clienteId, 'nivel' => $nivel, 'campanha_ativa' => true, 'dados' => ['verba' => 410], 'sugestoes' => $lista];
}

/** Sugestão de um tipo na análise do dia de um cliente, como a tela recebe. */
function analise_sugestao(Nucleo $n, array $u, string $data, int $clienteId, string $tipo): array
{
    foreach ($n->analise->doDia($u, $data, null)['analises'] as $a) {
        if ($a['cliente_id'] !== $clienteId) {
            continue;
        }

        foreach ($a['sugestoes'] as $s) {
            if ($s['tipo'] === $tipo) {
                return $s;
            }
        }
    }

    throw new RuntimeException('sugestão ' . $tipo . ' não encontrada');
}

t('analise: clientes do dia pelo dia da semana', function (): void {
    [$n, , $ana] = cenario_auto();
    $nomes = fn (string $data): array => array_column($n->analise->clientesDoDia($data), 'nome');
    eq(['BILL BORRACHA', 'LAVANDERIA'], $nomes('2026-11-09'), 'segunda');
    eq(['BILL BORRACHA'], $nomes('2026-11-12'), 'quinta');
    eq([], $nomes('2026-11-14'), 'sábado');
    eq(['DB CAMARÕES'], $nomes('2026-11-10'), 'terça');
    // cliente com dois dias: aparece nos dois e em nenhum outro
    $n->clientes->criar($ana, ['nome' => 'DOIS DIAS', 'dias' => ['segunda', 'sexta']]);
    ok(in_array('DOIS DIAS', $nomes('2026-11-09'), true), 'segunda');
    ok(in_array('DOIS DIAS', $nomes('2026-11-13'), true), 'sexta');
    eq([], $nomes('2026-11-15'), 'domingo');
    $c = $n->analise->clientesDoDia('2026-11-09')[0];
    eq(['id', 'nome', 'empresa', 'gestor_id', 'gestor_nome', 'dias', 'turno', 'orcamento', 'status', 'meta_conta_id', 'google_ads_id', 'slug', 'ficha_pendente'], array_keys($c));
    eq(['segunda', 'quinta'], $c['dias']);
    eq('Ana', $c['gestor_nome']);
    eq(4, count($n->analise->clientes()), 'só os ativos');
    lanca(fn () => $n->analise->clientesDoDia('09/11/2026'), 'data');
});

t('analise: clientes do dia incluem alerta e churn, não inativo nem novo', function (): void {
    [$n, , $ana] = cenario_auto();
    $n->clientes->criar($ana, ['nome' => 'EM ALERTA', 'dias' => ['segunda'], 'status' => 'alerta']);
    $n->clientes->criar($ana, ['nome' => 'EM CHURN', 'dias' => ['segunda'], 'status' => 'churn']);
    $n->clientes->criar($ana, ['nome' => 'SAIU', 'dias' => ['segunda'], 'status' => 'inativo']);
    $nomes = array_column($n->analise->clientesDoDia('2026-11-09'), 'nome');
    sort($nomes);
    eq(['BILL BORRACHA', 'EM ALERTA', 'EM CHURN', 'LAVANDERIA'], $nomes);
});

t('analise: clientes trazem status e IDs das contas', function (): void {
    [$n, , $ana] = cenario_auto();
    $id = $n->clientes->criar($ana, ['nome' => 'COM IDS', 'dias' => ['sexta'], 'status' => 'alerta', 'meta_conta_id' => 'act_1234567890', 'google_ads_id' => '123-456-7890']);
    $c = array_values(array_filter($n->analise->clientes(), static fn (array $c): bool => $c['id'] === $id))[0];
    eq(['alerta', 'act_1234567890', '123-456-7890'], [$c['status'], $c['meta_conta_id'], $c['google_ads_id']]);
    $sem = array_values(array_filter($n->analise->clientes(), static fn (array $c): bool => $c['nome'] === 'BILL BORRACHA'))[0];
    eq(['ativo', '', ''], [$sem['status'], $sem['meta_conta_id'], $sem['google_ads_id']]);
});

t('mcp: listar_saidas devolve quem saiu desde a data', function (): void {
    [$n, $admin, $ana, , $ids] = cenario_auto();
    $chama = fn (string $agente, string $f, array $a = []): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $agente)['result'];
    $n->semana->saiu($ana, $ids['lav'], 'Cancelou o contrato');
    $r = $chama('gestor_trafego', 'listar_saidas', ['desde' => '2020-01-01']);
    ok(!($r['isError'] ?? false), 'sem erro');
    eq(['LAVANDERIA', 'Cancelou o contrato'], [$r['structuredContent']['saidas'][0]['nome'], $r['structuredContent']['saidas'][0]['motivo']]);
    eq([], $chama('gestor_trafego', 'listar_saidas', ['desde' => '2999-01-01'])['structuredContent']['saidas']);
    ok($chama('criativos', 'listar_saidas', ['desde' => '2020-01-01'])['isError'] ?? false, 'só gestor_trafego');
});

t('mcp: listar_saidas com desde inválido recusa', function (): void {
    [$n] = cenario_auto();
    $chama = fn (array $a): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'listar_saidas', 'arguments' => $a]], 'gestor_trafego')['result'];
    foreach ([[], ['desde' => 'ontem'], ['desde' => '2026-13-45'], ['desde' => '09/11/2026']] as $a) {
        ok($chama($a)['isError'] ?? false, 'recusa ' . json_encode($a));
    }
});

t('analise: publicar grava e republicar mantém decisões', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $d = '2026-11-09';
    $r = $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'OTM-031: 4 negativas', 'verba' => 'B 30→24'])]);
    eq(1, $r['gravadas']);
    eq([], $r['clientes_inexistentes']);
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    eq($d . ':' . $ids['bill'] . ':otm', $otm['codigo']);
    eq('pendente', $otm['estado']);
    eq(['origem' => 'teste'], $otm['dados']);
    $s = $n->analise->decidir($ana, $otm['id'], 'aprovar');
    eq(['aprovada', 'Ana'], [$s['estado'], $s['decidido_por_nome']]);
    $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'OTM-031: texto novo', 'verba' => 'B 30→20'], 'vermelho')]);
    $otm2 = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    eq(['aprovada', 'OTM-031: 4 negativas', $otm['id']], [$otm2['estado'], $otm2['texto'], $otm2['id']], 'decisão fica como estava');
    $verba = analise_sugestao($n, $ana, $d, $ids['bill'], 'verba');
    eq(['pendente', 'B 30→20'], [$verba['estado'], $verba['texto']], 'pendente ganha o texto novo');
    $st = $n->pdo->prepare('SELECT COUNT(*) FROM analises WHERE cliente_id = ? AND data = ?');
    $st->execute([$ids['bill'], $d]);
    eq(1, (int) $st->fetchColumn(), 'sem duplicar');
    eq('vermelho', $n->analise->doDia($ana, $d)['analises'][0]['nivel']);
    // sugestão pendente que não veio na nova publicação sai; decidida fica
    $n->analise->publicar($d, [analise_item($ids['bill'], ['criativo' => 'barulho na suspensão'])]);
    eq(['otm', 'criativo'], array_column($n->analise->doDia($ana, $d)['analises'][0]['sugestoes'], 'tipo'));
    eq((int) $ana['id'], $n->analise->doDia($ana, $d)['analises'][0]['gestor_id'], 'gestor vem do cliente');
});

t('analise: valida lote', function (): void {
    [$n, , , , $ids] = cenario_auto();
    $d = '2026-11-09';
    $quatro = analise_item($ids['bill'], ['otm' => 'a', 'criativo' => 'b', 'verba' => 'c', 'manual' => 'd']);
    lanca(fn () => $n->analise->publicar($d, [$quatro]), '3 sugestões');
    $iguais = analise_item($ids['bill']);
    $iguais['sugestoes'] = [['tipo' => 'otm', 'texto' => 'a', 'dados' => []], ['tipo' => 'otm', 'texto' => 'b', 'dados' => []]];
    lanca(fn () => $n->analise->publicar($d, [$iguais]), 'tipo');
    lanca(fn () => $n->analise->publicar($d, [analise_item($ids['bill'], ['outro' => 'x'])]), 'tipo');
    lanca(fn () => $n->analise->publicar('09/11/2026', [analise_item($ids['bill'])]), 'data');
    lanca(fn () => $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => str_repeat('a', 301)])]), '300');
    lanca(fn () => $n->analise->publicar($d, [analise_item($ids['bill'], [], 'roxo')]), 'nível');
    $grande = analise_item($ids['bill']);
    $grande['dados'] = ['x' => str_repeat('a', 21000)];
    lanca(fn () => $n->analise->publicar($d, [$grande]), '20 KB');
    eq(0, (int) $n->pdo->query('SELECT COUNT(*) FROM analises')->fetchColumn(), 'nada gravado quando o lote é recusado');
    $r = $n->analise->publicar($d, [analise_item($ids['bill']), analise_item(99999)]);
    eq(['gravadas' => 1, 'clientes_inexistentes' => [99999]], $r);
});

t('analise: gestor só vê e decide os próprios clientes', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $d = '2026-11-09';
    $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'x']), analise_item($ids['lav'], ['manual' => 'y'])]);
    $dia = $n->analise->doDia($beto, $d, (int) $ana['id']);
    eq([], $dia['analises'], 'Beto não vê os da Ana mesmo pedindo');
    eq(['id' => (int) $beto['id'], 'nome' => 'Beto'], $dia['gestor']);
    eq(['BILL BORRACHA', 'LAVANDERIA'], array_column($n->analise->doDia($ana, $d)['analises'], 'cliente_nome'));
    eq(2, count($n->analise->doDia($admin, $d, (int) $ana['id'])['analises']), 'admin escolhe o gestor');
    eq([], $n->analise->doDia($admin, $d)['analises'], 'admin sem gestor: os dele');
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    lanca(fn () => $n->analise->decidir($beto, $otm['id'], 'aprovar'));
    try {
        $n->analise->decidir($beto, $otm['id'], 'aprovar');
    } catch (AcessoNegado) {
    }
    eq('pendente', analise_sugestao($n, $ana, $d, $ids['bill'], 'otm')['estado']);
    eq('aprovada', $n->analise->decidir($admin, $otm['id'], 'aprovar')['estado'], 'admin decide');
    $tipo = null;
    try {
        $n->analise->decidir($beto, $otm['id'], 'ignorar');
    } catch (Throwable $e) {
        $tipo = $e::class;
    }
    eq('AcessoNegado', $tipo);
});

t('analise: ações por tipo e desfazer', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $d = '2026-11-09';
    $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'x', 'verba' => 'y', 'criativo' => 'z'])]);
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    $verba = analise_sugestao($n, $ana, $d, $ids['bill'], 'verba');
    $cri = analise_sugestao($n, $ana, $d, $ids['bill'], 'criativo');
    $tipo = null;
    try {
        $n->analise->decidir($ana, $otm['id'], 'pedir');
    } catch (Throwable $e) {
        $tipo = $e::class;
    }
    eq('InvalidArgumentException', $tipo);
    lanca(fn () => $n->analise->decidir($ana, $verba['id'], 'aprovar'));
    eq('pedida', $n->analise->decidir($ana, $cri['id'], 'pedir')['estado']);
    $s = $n->analise->decidir($ana, $verba['id'], 'feito');
    eq('feita', $s['estado']);
    ok($s['decidido_em'] !== null);
    $s = $n->analise->decidir($ana, $verba['id'], 'desfazer');
    eq(['pendente', null, null], [$s['estado'], $s['decidido_por_nome'], $s['decidido_em']]);
    $n->analise->decidir($ana, $verba['id'], 'feito');
    $n->analise->marcar($verba['codigo'], 'registrada');
    lanca(fn () => $n->analise->decidir($ana, $verba['id'], 'desfazer'), 'escritório');
    lanca(fn () => $n->analise->decidir($ana, 99999, 'ignorar'), 'não encontrada');
});

t('analise: decisões pendentes e marcar', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $d = '2026-11-09';
    $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'x', 'verba' => 'y'])]);
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    $verba = analise_sugestao($n, $ana, $d, $ids['bill'], 'verba');
    eq([], $n->analise->decisoesPendentes(), 'pendente não entra');
    $n->analise->decidir($ana, $otm['id'], 'aprovar');
    $n->analise->decidir($ana, $verba['id'], 'ignorar');
    $p = $n->analise->decisoesPendentes();
    eq(2, count($p));
    eq(['Ana', 'Ana'], array_column(array_column($p, 'decidido_por'), 'nome'));
    eq(['codigo', 'tipo', 'estado', 'texto', 'dados', 'cliente_id', 'cliente_nome', 'data', 'decidido_por', 'decidido_em'], array_keys($p[0]));
    eq([$ids['bill'], 'BILL BORRACHA', $d], [$p[0]['cliente_id'], $p[0]['cliente_nome'], $p[0]['data']]);
    $n->analise->marcar($otm['codigo'], 'executada', '4 negativas');
    $s = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    eq(['executada', 'executada: 4 negativas'], [$s['estado'], $s['resultado']]);
    ok($s['tratada_em'] !== null);
    eq([$verba['codigo']], array_column($n->analise->decisoesPendentes(), 'codigo'));
    $n->analise->marcar($verba['codigo'], 'registrada');
    eq('ignorada', analise_sugestao($n, $ana, $d, $ids['bill'], 'verba')['estado']);
    eq([], $n->analise->decisoesPendentes());
    lanca(fn () => $n->analise->marcar($otm['codigo'], 'talvez'), 'resultado');
    lanca(fn () => $n->analise->marcar('2026-11-09:1:nada', 'executada'), 'não encontrada');
    // OTM aprovada que falhou
    $n->analise->publicar('2026-11-12', [analise_item($ids['bill'], ['otm' => 'z'])]);
    $o = analise_sugestao($n, $ana, '2026-11-12', $ids['bill'], 'otm');
    $n->analise->decidir($ana, $o['id'], 'aprovar');
    $n->analise->marcar($o['codigo'], 'falhou', 'gestor da ficha é outro');
    eq(['falhou', 'falhou: gestor da ficha é outro'], [analise_sugestao($n, $ana, '2026-11-12', $ids['bill'], 'otm')['estado'], analise_sugestao($n, $ana, '2026-11-12', $ids['bill'], 'otm')['resultado']]);
});

t('analise: orçamento confirmado', function (): void {
    [$n, $admin, $ana, $beto, $ids] = cenario_auto();
    $id = $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 40, 'unidade' => 'dia', 'meta' => 30, 'google' => 10, 'meta_custo' => 8.5]);
    ok($id > 0);
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes', 'meta' => 300, 'google' => 200]), 'somar');
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 30, 'unidade' => 'mes']), '50');
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 60000, 'unidade' => 'mes']), '50');
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 0, 'unidade' => 'mes']));
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 100, 'unidade' => 'ano']), 'unidade');
    $tipo = null;
    try {
        $n->analise->confirmarOrcamento($beto, $ids['bill'], ['valor' => 600, 'unidade' => 'mes']);
    } catch (Throwable $e) {
        $tipo = $e::class;
    }
    eq('AcessoNegado', $tipo, 'Beto não confirma cliente da Ana');
    $l = $n->analise->orcamentosNaoLidos();
    eq(1, count($l));
    eq([$id, $ids['bill'], 'BILL BORRACHA', 40.0, 'dia', 1216.0, 30.0, 10.0, 8.5, 'Ana'],
        [$l[0]['id'], $l[0]['cliente_id'], $l[0]['cliente_nome'], $l[0]['valor'], $l[0]['unidade'], $l[0]['mensal'], $l[0]['meta'], $l[0]['google'], $l[0]['meta_custo'], $l[0]['confirmado_por']['nome']]);
    $n->analise->confirmarOrcamento($admin, $ids['db'], ['valor' => 150, 'unidade' => 'semana']);
    eq(649.5, $n->analise->orcamentosNaoLidos()[1]['mensal'], 'semana x 4,33');
    $n->analise->marcarOrcamentoLido($id);
    eq(1, count($n->analise->orcamentosNaoLidos()));
    lanca(fn () => $n->analise->marcarOrcamentoLido(99999), 'não encontrad');
});

t('analise: ordem por nível', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $d = '2026-11-09';
    $c = $n->clientes->criar($ana, ['nome' => 'AAA PRIMEIRO', 'dias' => ['segunda']]);
    $n->analise->publicar($d, [analise_item($ids['bill'], [], 'verde'), analise_item($ids['lav'], [], 'vermelho'), analise_item($c, [], 'cinza')]);
    $a = $n->analise->doDia($ana, $d)['analises'];
    eq(['LAVANDERIA', 'BILL BORRACHA', 'AAA PRIMEIRO'], array_column($a, 'cliente_nome'));
    eq(['vermelho', 'verde', 'cinza'], array_column($a, 'nivel'));
    eq(true, $a[0]['campanha_ativa']);
    eq(['verba' => 410], $a[0]['dados']);
    // mesmo nível: pelo nome
    $n->analise->publicar($d, [analise_item($c, [], 'verde')]);
    eq(['LAVANDERIA', 'AAA PRIMEIRO', 'BILL BORRACHA'], array_column($n->analise->doDia($ana, $d)['analises'], 'cliente_nome'));
});

/** PDO que deixa o teste agir "no meio" de decidir: roda um gancho antes do UPDATE da sugestão (corrida com o escritório). */
class PdoCorrida extends PDO
{
    public ?Closure $antes = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->antes !== null && str_starts_with(ltrim($query), 'UPDATE analise_sugestoes SET estado')) {
            $f = $this->antes;
            $this->antes = null;
            $f();
        }

        return parent::prepare($query, $options);
    }
}

t('analise: decidir não passa por cima de sugestão que o escritório tratou no meio', function (): void {
    $pdo = new PdoCorrida('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    Db::migrate($pdo);
    $n = Nucleo::montar($pdo);
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $cli = $n->clientes->criar($ana, ['nome' => 'BILL', 'dias' => ['segunda']]);
    $d = '2026-11-09';
    $n->analise->publicar($d, [analise_item($cli, ['otm' => 'x', 'verba' => 'y'])]);
    $otm = analise_sugestao($n, $ana, $d, $cli, 'otm');
    $verba = analise_sugestao($n, $ana, $d, $cli, 'verba');
    $trata = static fn (string $codigo): Closure => static function () use ($pdo, $codigo): void {
        $pdo->exec("UPDATE analise_sugestoes SET tratada_em = '2026-11-09T09:00:00-03:00', resultado = 'registrada' WHERE codigo = " . $pdo->quote($codigo));
    };
    $pdo->antes = $trata($otm['codigo']);
    lanca(fn () => $n->analise->decidir($ana, $otm['id'], 'aprovar'), 'já tratada pelo escritório');
    eq('pendente', analise_sugestao($n, $ana, $d, $cli, 'otm')['estado'], 'a decisão atrasada não grava');
    $n->analise->decidir($ana, $verba['id'], 'feito');
    $pdo->antes = $trata($verba['codigo']);
    lanca(fn () => $n->analise->decidir($ana, $verba['id'], 'desfazer'), 'já tratada pelo escritório');
    eq('feita', analise_sugestao($n, $ana, $d, $cli, 'verba')['estado'], 'desfazer atrasado não grava');
});

t('analise: marcar recusa sugestão que o gestor ainda não decidiu', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $d = '2026-11-09';
    $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => 'x'])]);
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    lanca(fn () => $n->analise->marcar($otm['codigo'], 'executada'), 'ainda não decidiu');
    $s = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    eq(['pendente', null], [$s['estado'], $s['tratada_em']], 'nada muda');
    $n->analise->decidir($ana, $otm['id'], 'aprovar');
    $n->analise->marcar($otm['codigo'], 'executada');
    eq('executada', analise_sugestao($n, $ana, $d, $ids['bill'], 'otm')['estado']);
});

t('analise: orçamento com só Meta ou só Google não passa do valor', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes', 'meta' => 900]), 'valor total');
    lanca(fn () => $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes', 'google' => 600.5]), 'valor total');
    eq(0, count($n->analise->orcamentosNaoLidos()), 'nada gravado');
    $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes', 'meta' => 600]);
    $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes', 'google' => 250]);
    eq(2, count($n->analise->orcamentosNaoLidos()));
});

t('analise: texto ou dados com UTF-8 inválido ou dados em lista viram erro de validação', function (): void {
    [$n, , , , $ids] = cenario_auto();
    $d = '2026-11-09';
    $ruim = analise_item($ids['bill']);
    $ruim['dados'] = ['x' => "\xB1\x31"];
    $tipo = null;
    try {
        $n->analise->publicar($d, [$ruim]);
    } catch (Throwable $e) {
        $tipo = $e::class;
    }
    eq('InvalidArgumentException', $tipo, 'UTF-8 inválido nos dados');
    $sug = analise_item($ids['bill'], ['otm' => 'ok']);
    $sug['sugestoes'][0]['dados'] = ['x' => "\xB1\x31"];
    $tipo = null;
    try {
        $n->analise->publicar($d, [$sug]);
    } catch (Throwable $e) {
        $tipo = $e::class;
    }
    eq('InvalidArgumentException', $tipo, 'UTF-8 inválido nos dados da sugestão');
    lanca(fn () => $n->analise->publicar($d, [analise_item($ids['bill'], ['otm' => "texto \xB1\x31"])]), 'UTF-8');
    $lista = analise_item($ids['bill']);
    $lista['dados'] = [1, 2];
    lanca(fn () => $n->analise->publicar($d, [$lista]), 'objeto');
    $listaSug = analise_item($ids['bill'], ['otm' => 'ok']);
    $listaSug['sugestoes'][0]['dados'] = ['a', 'b'];
    lanca(fn () => $n->analise->publicar($d, [$listaSug]), 'objeto');
    $vazio = analise_item($ids['bill']);
    $vazio['dados'] = [];
    eq(1, $n->analise->publicar($d, [$vazio])['gravadas'], 'dados vazio continua valendo');
});

t('mcp: ferramentas da análise só para gestor_trafego', function (): void {
    [$n, , $ana, , $ids] = cenario_auto();
    $chama = fn (string $agente, string $f, array $a = []): array => $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $f, 'arguments' => $a]], $agente)['result'];
    $lista = fn (string $agente): array => array_column($n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $agente)['result']['tools'], 'name');
    $seis = ['listar_clientes', 'listar_clientes_do_dia', 'publicar_analises', 'listar_decisoes', 'marcar_decisao', 'marcar_orcamento_lido'];
    $d = '2026-11-09';

    foreach ($seis as $f) {
        ok(in_array($f, $lista('gestor_trafego'), true), 'gestor_trafego tem ' . $f);
        ok(!in_array($f, $lista('criativos'), true) && !in_array($f, $lista('escritorio'), true) && !in_array($f, $lista('social_media'), true), 'só o gestor_trafego tem ' . $f);
        ok($chama('criativos', $f)['isError'] ?? false, 'criativos não chama ' . $f);
    }

    $r = $chama('gestor_trafego', 'listar_clientes')['structuredContent'];
    eq(3, count($r['clientes']), 'clientes ativos');
    $r = $chama('gestor_trafego', 'listar_clientes_do_dia', ['data' => $d])['structuredContent'];
    eq([$d, ['BILL BORRACHA', 'LAVANDERIA']], [$r['data'], array_column($r['clientes'], 'nome')]);
    ok(preg_match('/^\d{4}-\d{2}-\d{2}$/', $chama('gestor_trafego', 'listar_clientes_do_dia')['structuredContent']['data']) === 1, 'padrão é hoje');
    ok($chama('gestor_trafego', 'listar_clientes_do_dia', ['data' => 'ontem'])['isError'] ?? false, 'data inválida');

    $pub = $chama('gestor_trafego', 'publicar_analises', ['data' => $d, 'analises' => [analise_item($ids['bill'], ['otm' => 'OTM-031: x', 'verba' => 'y'])]]);
    eq(['gravadas' => 1, 'clientes_inexistentes' => []], $pub['structuredContent']);
    ok($chama('gestor_trafego', 'publicar_analises', ['data' => $d, 'analises' => [analise_item($ids['bill'], [], 'roxo')]])['isError'] ?? false, 'lote inválido vira erro');
    ok($chama('gestor_trafego', 'publicar_analises', ['data' => $d])['isError'] ?? false, 'sem analises');
    eq(1, count($n->analise->doDia($ana, $d)['analises']));

    eq(['decisoes' => [], 'orcamentos' => []], $chama('gestor_trafego', 'listar_decisoes')['structuredContent'], 'nada decidido ainda');
    $otm = analise_sugestao($n, $ana, $d, $ids['bill'], 'otm');
    $n->analise->decidir($ana, $otm['id'], 'aprovar');
    $n->analise->confirmarOrcamento($ana, $ids['bill'], ['valor' => 600, 'unidade' => 'mes']);
    $ld = $chama('gestor_trafego', 'listar_decisoes')['structuredContent'];
    eq([$otm['codigo']], array_column($ld['decisoes'], 'codigo'));
    eq(1, count($ld['orcamentos']));

    ok($chama('gestor_trafego', 'marcar_decisao', ['codigo' => $otm['codigo'], 'resultado' => 'talvez'])['isError'] ?? false, 'resultado inválido');
    ok($chama('gestor_trafego', 'marcar_decisao', ['codigo' => 'nao-existe', 'resultado' => 'executada'])['isError'] ?? false, 'código inexistente');
    eq(['ok' => true], $chama('gestor_trafego', 'marcar_decisao', ['codigo' => $otm['codigo'], 'resultado' => 'executada', 'texto' => '4 negativas'])['structuredContent']);
    eq(['executada', 'executada: 4 negativas'], [analise_sugestao($n, $ana, $d, $ids['bill'], 'otm')['estado'], analise_sugestao($n, $ana, $d, $ids['bill'], 'otm')['resultado']]);
    eq([], $chama('gestor_trafego', 'listar_decisoes')['structuredContent']['decisoes'], 'tratada sai da lista');

    eq(['ok' => true], $chama('gestor_trafego', 'marcar_orcamento_lido', ['id' => $ld['orcamentos'][0]['id']])['structuredContent']);
    eq([], $chama('gestor_trafego', 'listar_decisoes')['structuredContent']['orcamentos']);
    ok($chama('gestor_trafego', 'marcar_orcamento_lido', ['id' => 99999])['isError'] ?? false, 'id inexistente');
});


// ---- Análise do dia na tela (Tarefa 5): página /analise e API /api/analise*

/** App com relógio fixo (segunda 09/11/2026 06:30), admin, Ana e Beto logados e um cliente de cada gestor. */
function analise_http(): array
{
    $pdo = banco_teste();
    $app = new App($pdo, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-09 06:30:00'));
    $n = Nucleo::montar($pdo);
    $admin = $n->auth->buscar($n->auth->criar('Admin', 'admin@exemplo.com', 'senhaforte1', 'admin'));
    $ana = $n->auth->buscar($n->auth->criar('Ana', 'ana@exemplo.com', 'senhaforte1', 'gestor'));
    $beto = $n->auth->buscar($n->auth->criar('Beto', 'beto@exemplo.com', 'senhaforte1', 'gestor'));
    $ids = [
        'bill' => $n->clientes->criar($ana, ['nome' => 'BILL BORRACHA', 'dias' => ['segunda'], 'turno' => 'manha']),
        'db' => $n->clientes->criar($beto, ['nome' => 'DB CAMARÕES', 'dias' => ['segunda'], 'turno' => 'manha']),
    ];
    $sessoes = [];

    foreach (['admin' => 'admin@exemplo.com', 'ana' => 'ana@exemplo.com', 'beto' => 'beto@exemplo.com'] as $quem => $email) {
        $s = new Sessao();
        $app->handle(new Request('GET', '/login', [], [], [], '10.0.0.1', $s));
        $app->handle(new Request('POST', '/login', [], ['csrf' => (string) $s->d['csrf'], 'email' => $email, 'senha' => 'senhaforte1'], [], '10.0.0.1', $s));
        $sessoes[$quem] = $s;
    }

    return [$app, $n, ['admin' => $admin, 'ana' => $ana, 'beto' => $beto], $sessoes, $ids];
}

/** GET ou POST (com o cabeçalho CSRF) e a resposta já decodificada, com o status e o corpo. */
function analise_req(App $app, Sessao $s, string $metodo, string $caminho, array $dados = []): array
{
    $r = $app->handle(new Request($metodo, $caminho, $metodo === 'GET' ? $dados : [], $metodo === 'POST' ? $dados : [], ['X-CSRF-Token' => (string) $s->d['csrf']], '10.0.0.1', $s));

    return ['status' => $r->status, 'body' => $r->body] + (json_decode($r->body, true) ?: []);
}

t('analise http: a aba é só do admin por padrão (gestor recebe 403 na página e na API)', function (): void {
    [$app, , , $s] = analise_http();
    $adm = analise_req($app, $s['admin'], 'GET', '/analise');
    eq(200, $adm['status'], 'admin abre a aba');
    ok(str_contains($adm['body'], 'id="analise"') && str_contains($adm['body'], 'analise.js'), 'tela com o script da aba');
    ok(str_contains($adm['body'], 'href="/analise"'), 'aba no menu do admin');
    eq(403, analise_req($app, $s['ana'], 'GET', '/analise')['status'], 'gestor sem a aba');
    eq(403, analise_req($app, $s['ana'], 'GET', '/api/analise', ['data' => '2026-11-09'])['status'], 'API da aba também bloqueada');
    eq(403, analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/1/aprovar')['status']);
    ok(!str_contains(analise_req($app, $s['ana'], 'GET', '/clientes')['body'], 'href="/analise"'), 'fora do menu do gestor');
    ok(in_array('analise', Auth::abasPossiveis(['papel' => 'gestor']), true), 'pode ser liberada na Equipe');
});

t('analise http: API do dia, decidir e desfazer; gestor de outro cliente recebe 403', function (): void {
    [$app, $n, $u, $s, $ids] = analise_http();
    $n->auth->definirAbas((int) $u['ana']['id'], ['rotina', 'analise']);
    $n->auth->definirAbas((int) $u['beto']['id'], ['rotina', 'analise']);
    $n->analise->publicar('2026-11-09', [analise_item($ids['bill'], ['otm' => 'OTM-031: 4 negativas', 'criativo' => 'barulho na suspensão'], 'vermelho'), analise_item($ids['db'], ['manual' => 'ligar'])]);
    eq(200, analise_req($app, $s['ana'], 'GET', '/analise')['status'], 'liberada pelo admin');
    $dia = analise_req($app, $s['ana'], 'GET', '/api/analise', ['data' => '2026-11-09']);
    eq(200, $dia['status']);
    eq(['BILL BORRACHA'], array_column($dia['analises'], 'cliente_nome'), 'Ana vê só os dela');
    ok(isset($dia['agora']) && ($dia['hoje'] ?? '') === '2026-11-09', 'hora do servidor (para o aguardando o escritório)');
    eq('2026-11-09', analise_req($app, $s['ana'], 'GET', '/api/analise')['data'], 'sem data: hoje');
    eq(403, analise_req($app, $s['ana'], 'GET', '/api/analise', ['data' => '2026-11-09', 'gestor' => (string) $u['beto']['id']])['status'], 'gestor não abre a análise de outro gestor');
    eq(403, analise_req($app, $s['ana'], 'GET', '/analise', ['gestor' => (string) $u['beto']['id']])['status'], 'nem pela página');
    eq(['BILL BORRACHA'], array_column(analise_req($app, $s['admin'], 'GET', '/api/analise', ['data' => '2026-11-09', 'gestor' => (string) $u['ana']['id']])['analises'], 'cliente_nome'), 'admin escolhe o gestor');
    $otm = $dia['analises'][0]['sugestoes'][0];
    eq('otm', $otm['tipo']);
    $r = analise_req($app, $s['beto'], 'POST', '/api/analise/sugestoes/' . $otm['id'] . '/aprovar');
    eq(403, $r['status'], 'gestor de outro cliente');
    ok($r['ok'] === false && $r['message'] !== '', 'com mensagem');
    $r = analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/' . $otm['id'] . '/aprovar');
    eq([200, 'aprovada', 'Ana'], [$r['status'], $r['sugestao']['estado'] ?? null, $r['sugestao']['decidido_por_nome'] ?? null]);
    eq('pendente', analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/' . $otm['id'] . '/desfazer')['sugestao']['estado'] ?? null);
    eq(422, analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/' . $otm['id'] . '/pedir')['status'], 'ação que não é do tipo');
    eq(404, analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/99999/aprovar')['status']);
    eq(404, analise_req($app, $s['ana'], 'POST', '/api/analise/sugestoes/' . $otm['id'] . '/apagar')['status'], 'ação desconhecida');
    eq(422, analise_req($app, $s['ana'], 'GET', '/api/analise', ['data' => '09/11/2026'])['status'], 'data inválida');
    $semCsrf = $app->handle(new Request('POST', '/api/analise/sugestoes/' . $otm['id'] . '/aprovar', [], [], [], '10.0.0.1', $s['ana']));
    eq(403, $semCsrf->status, 'POST sem CSRF');
});

t('analise http: confirmar orçamento; inválido volta com a mensagem', function (): void {
    [$app, $n, $u, $s, $ids] = analise_http();
    $n->auth->definirAbas((int) $u['ana']['id'], ['analise']);
    $n->auth->definirAbas((int) $u['beto']['id'], ['analise']);
    $n->analise->publicar('2026-11-09', [analise_item($ids['bill'])]);
    $r = analise_req($app, $s['ana'], 'POST', '/api/analise/orcamento/' . $ids['bill'], ['valor' => '10', 'unidade' => 'mes']);
    eq(422, $r['status'], 'fora da faixa');
    ok(str_contains((string) ($r['message'] ?? ''), 'R$ 50'), 'mensagem da faixa');
    $r = analise_req($app, $s['ana'], 'POST', '/api/analise/orcamento/' . $ids['bill'], ['valor' => '800', 'unidade' => 'mes', 'meta' => '500', 'google' => '200']);
    eq([422, 'Meta + Google precisa somar o valor total.'], [$r['status'], $r['message'] ?? null]);
    eq(403, analise_req($app, $s['beto'], 'POST', '/api/analise/orcamento/' . $ids['bill'], ['valor' => '800', 'unidade' => 'mes'])['status'], 'gestor de outro cliente');
    $r = analise_req($app, $s['ana'], 'POST', '/api/analise/orcamento/' . $ids['bill'], ['valor' => '800', 'unidade' => 'mes', 'meta' => '600', 'google' => '200', 'meta_custo' => '12.5']);
    eq(200, $r['status']);
    ok(($r['id'] ?? 0) > 0, 'id da confirmação');
    $dia = analise_req($app, $s['ana'], 'GET', '/api/analise', ['data' => '2026-11-09']);
    eq(800.0, (float) ($dia['orcamentos'][(string) $ids['bill']]['mensal'] ?? 0), 'confirmação ainda não lida aparece na tela');
    eq('Ana', $dia['orcamentos'][(string) $ids['bill']]['confirmado_por']['nome'] ?? null);
    eq([], analise_req($app, $s['beto'], 'GET', '/api/analise', ['data' => '2026-11-09'])['orcamentos'] ?? null, 'Beto não vê a confirmação do cliente da Ana');
});
