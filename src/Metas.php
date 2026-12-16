<?php

declare(strict_types=1);

/** Metas dos gestores (14/12/2026): XP, degraus e regras editaveis pelo admin. */
final class Metas
{
    public const REGRAS_PADRAO = [
        'ligado' => false,
        'inicio' => '2027-01-01',
        'xp' => ['pedido_criativo' => 30, 'decisao_analise' => 15, 'semana_100' => 100, 'churn_operacao' => -500],
        'tetos' => ['pedido_criativo_semana' => 8, 'decisao_analise_cliente_dia' => 1],
        'bonus_sem_churn_pct' => 10,
        'base_minima_pct' => 90,
        'degraus' => ['bronze' => 60, 'prata' => 110, 'ouro' => 160, 'diamante' => 220], // XP por cliente no mes
        'admins_participantes' => [],
    ];

    public function __construct(private PDO $pdo, private Rotina $rotina, private Clientes $clientes)
    {
    }

    /** Regras em vigor: as salvas (JSON) mescladas sobre o padrao. */
    public function regras(): array
    {
        $st = $this->pdo->prepare("SELECT valor FROM configuracoes WHERE chave = 'metas_regras'");
        $st->execute();
        $salvas = json_decode((string) $st->fetchColumn(), true);

        return self::mesclar(self::REGRAS_PADRAO, is_array($salvas) ? $salvas : []);
    }

    /** So admin. Mescla o parcial sobre as regras atuais, valida, grava e registra no log. */
    public function salvarRegras(array $actor, array $novas, DateTimeImmutable $agora): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin muda as regras das metas.');
        }
        $antes = $this->regras();
        $depois = self::mesclar($antes, $novas);
        self::validar($depois);
        $json = json_encode($depois, JSON_UNESCAPED_UNICODE);
        $this->pdo->beginTransaction(); // regra e log juntos: ou os dois ficam, ou nenhum

        try {
            $this->pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('metas_regras', ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor")
                ->execute([$json]);
            $this->pdo->prepare('INSERT INTO metas_regras_log (autor_id, antes, depois, criado_em) VALUES (?, ?, ?, ?)')
                ->execute([(int) $actor['id'], json_encode($antes, JSON_UNESCAPED_UNICODE), $json, $agora->format('Y-m-d H:i:s')]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $depois;
    }

    /** Quem participa: gestores ativos mais os admins ligados nas regras. */
    public function participantes(): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->regras()['admins_participantes'])));
        $marcas = $ids === [] ? '' : ' OR id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $st = $this->pdo->prepare("SELECT id, nome, papel FROM usuarios WHERE ativo = 1 AND (papel = 'gestor'" . $marcas . ') ORDER BY nome, id');
        $st->execute($ids);

        return array_map(fn(array $u): array => ['id' => (int) $u['id'], 'nome' => $u['nome'], 'papel' => $u['papel']], $st->fetchAll());
    }

    /**
     * Quem aparece para o admin na Equipe e no seletor da aba: participantes com carteira ou eventos no mes
     * (quem tem papel gestor mas nao tem clientes, como social e videomaker, fica de fora).
     */
    public function participantesDoMes(DateTimeImmutable $agora): array
    {
        $de = $agora->format('Y-m-01');
        $fim = $agora->modify('last day of this month')->format('Y-m-d');
        $st = $this->pdo->prepare('SELECT gestor_id FROM metas_carteira WHERE data BETWEEN ? AND ? UNION SELECT gestor_id FROM metas_eventos WHERE dia BETWEEN ? AND ?');
        $st->execute([$de, $fim, $de, $fim]);
        $com = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));

        return array_values(array_filter($this->participantes(), fn(array $p): bool => isset($com[$p['id']])));
    }

    /** Roda a sincronizacao no maximo 1 vez por minuto (chamada a cada requisicao, como as automacoes). */
    public function sincronizarSeNecessario(DateTimeImmutable $agora): bool
    {
        $ultimo = (int) ($this->pdo->query("SELECT valor FROM meta WHERE chave = 'metas_ultimo_sync'")->fetchColumn() ?: 0);
        $passou = $agora->getTimestamp() - $ultimo;
        if ($passou >= 0 && $passou < 60) {
            return false;
        }
        $this->pdo->prepare("INSERT INTO meta (chave, valor) VALUES ('metas_ultimo_sync', ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor")
            ->execute([(string) $agora->getTimestamp()]);
        $this->sincronizar($agora);

        return true;
    }

    /** Passos diarios: foto da carteira, churn, pedidos, decisoes, semana 100%, fechamento do mes e foto da situacao. */
    public function sincronizar(DateTimeImmutable $agora): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->passoCarteira($agora);
            $this->passoChurn($agora);
            $this->passoPedidos($agora);
            $this->passoDecisoes($agora);
            $this->passoSemana100($agora);
            $this->passoFechamento($agora);
            $this->passoFotoSituacao();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** So admin. Fecha uma pendencia de churn como comercial (sem XP) ou de operacao (desconta XP do gestor). */
    public function classificarChurn(array $actor, int $churnId, string $motivo, string $observacao, DateTimeImmutable $agora): void
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin classifica o churn.');
        }
        if (!in_array($motivo, ['comercial', 'operacao'], true)) {
            throw new InvalidArgumentException('O motivo do churn é "comercial" ou "operação".');
        }
        $st = $this->pdo->prepare('SELECT ch.*, c.nome AS cliente_nome FROM metas_churn ch JOIN clientes c ON c.id = ch.cliente_id WHERE ch.id = ?');
        $st->execute([$churnId]);
        $ch = $st->fetch();
        if (!$ch) {
            throw new InvalidArgumentException('Churn não encontrado.');
        }
        if ($motivo === 'operacao' && $ch['gestor_id'] === null) {
            throw new InvalidArgumentException('Esse churn não tem gestor: classifique como comercial.');
        }
        $this->pdo->beginTransaction();

        try {
            // so classifica se ainda estiver pendente (dois admins ao mesmo tempo: o segundo recebe o erro)
            $up = $this->pdo->prepare("UPDATE metas_churn SET estado = ?, observacao = ?, classificado_por = ?, classificado_em = ? WHERE id = ? AND estado = 'pendente'");
            $up->execute([$motivo, trim($observacao), (int) $actor['id'], $agora->format('Y-m-d H:i:s'), $churnId]);
            if ($up->rowCount() !== 1) {
                throw new InvalidArgumentException('Esse churn já foi classificado.');
            }
            if ($motivo === 'operacao') {
                $this->evento((int) $ch['gestor_id'], (int) $ch['cliente_id'], 'churn_operacao', 'churn:' . $churnId,
                    (int) $this->regras()['xp']['churn_operacao'], 'Churn de operação: ' . $ch['cliente_nome'], $agora, (int) $actor['id']);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Quantos churns aguardam classificacao (selo do menu do admin em todas as paginas). */
    public function contarPendenciasChurn(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM metas_churn WHERE estado = 'pendente'")->fetchColumn();
    }

    /** Admin: churns aguardando classificacao. */
    public function pendenciasChurn(array $actor): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin vê as pendências de churn.');
        }
        $linhas = $this->pdo->query("SELECT ch.id, ch.cliente_id, c.nome AS cliente_nome, ch.gestor_id, u.nome AS gestor_nome, ch.desde, ch.mes
            FROM metas_churn ch JOIN clientes c ON c.id = ch.cliente_id LEFT JOIN usuarios u ON u.id = ch.gestor_id
            WHERE ch.estado = 'pendente' ORDER BY ch.desde, ch.id")->fetchAll();

        return array_map(fn(array $l): array => [
            'id' => (int) $l['id'], 'cliente_id' => (int) $l['cliente_id'], 'cliente_nome' => $l['cliente_nome'],
            'gestor_id' => $l['gestor_id'] === null ? null : (int) $l['gestor_id'], 'gestor_nome' => $l['gestor_nome'],
            'desde' => $l['desde'], 'mes' => $l['mes'],
        ], $linhas);
    }

    /** So admin. XP manual (positivo ou negativo) para um gestor, sempre com motivo. */
    public function ajustar(array $actor, int $gestorId, int $xp, string $motivo, DateTimeImmutable $agora): void
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin ajusta o XP.');
        }
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new InvalidArgumentException('Escreva o motivo do ajuste.');
        }
        if (!in_array($gestorId, array_column($this->participantes(), 'id'), true)) {
            throw new InvalidArgumentException('Esse gestor não participa das metas.');
        }
        $this->evento($gestorId, null, 'ajuste', 'ajuste:' . bin2hex(random_bytes(6)), $xp, $motivo, $agora, (int) $actor['id']);
    }

    /** Admin: pedidos de criativo recentes sem gestor ou sem cliente (nao pontuam ate vincular). */
    public function pedidosSemVinculo(array $actor, DateTimeImmutable $agora): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin vê os pedidos sem vínculo.');
        }
        $desde = $agora->modify('first day of last month')->modify('-1 day')->format('Y-m-d');
        $st = $this->pdo->prepare("SELECT id, cliente_nome, criado_em, tipo, campos FROM pedidos
            WHERE agente = 'criativos' AND status <> 'cancelado' AND (solicitante_id IS NULL OR cliente_id IS NULL) AND criado_em >= ? ORDER BY criado_em, id");
        $st->execute([$desde]);
        $out = [];
        foreach ($st->fetchAll() as $p) {
            if (!in_array(substr(self::diaSp((string) $p['criado_em']), 0, 7), [$agora->format('Y-m'), $agora->modify('first day of last month')->format('Y-m')], true)) {
                continue;
            }
            $campos = json_decode((string) $p['campos'], true);
            $resumo = '';
            foreach (is_array($campos) ? $campos : [] as $v) {
                if (is_string($v) && trim($v) !== '') {
                    $resumo = mb_substr(trim($v), 0, 120);
                    break;
                }
            }
            $out[] = ['id' => (int) $p['id'], 'codigo' => Pedidos::codigo((int) $p['id']), 'cliente_nome' => $p['cliente_nome'],
                'criado_em' => $p['criado_em'], 'tipo' => $p['tipo'], 'campos_resumo' => $resumo];
        }

        return $out;
    }

    /** So admin. Liga um pedido a um gestor e a um cliente, para ele passar a pontuar. */
    public function vincularPedido(array $actor, int $pedidoId, int $gestorId, int $clienteId): void
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin vincula pedidos.');
        }
        $st = $this->pdo->prepare("SELECT id FROM pedidos WHERE id = ? AND agente = 'criativos'");
        $st->execute([$pedidoId]);
        if (!$st->fetch()) {
            throw new InvalidArgumentException('Pedido de criativo não encontrado.');
        }
        $st = $this->pdo->prepare('SELECT nome FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $cliente = $st->fetch();
        if (!$cliente) {
            throw new InvalidArgumentException('Cliente não encontrado.');
        }
        if (!in_array($gestorId, array_column($this->participantes(), 'id'), true)) {
            throw new InvalidArgumentException('Esse gestor não participa das metas.');
        }
        $this->pdo->prepare('UPDATE pedidos SET solicitante_id = ?, cliente_id = ?, cliente_nome = ? WHERE id = ?')
            ->execute([$gestorId, $clienteId, $cliente['nome'], $pedidoId]);
    }

    /**
     * Base do obrigatorio de um gestor no intervalo (so datas ate hoje): rotina por cliente e dia
     * + novidade por cliente e semana (a semana pertence ao mes da segunda).
     */
    public function base(int $gestorId, string $de, string $ate, DateTimeImmutable $agora): array
    {
        $hoje = $agora->format('Y-m-d');
        $ate = min($ate, $hoje);
        $vazio = ['devidos' => 0, 'cumpridos' => 0, 'pct' => 100.0, 'itens' => ['rotina' => [0, 0], 'novidade' => [0, 0]]];
        $st = $this->pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
        $st->execute([$gestorId]);
        $gestor = $st->fetch();
        if ($de > $ate || !$gestor) {
            return $vazio;
        }
        $st = $this->pdo->prepare('SELECT data, cliente_id FROM metas_carteira WHERE gestor_id = ? AND data BETWEEN ? AND ?');
        $janelaDe = (new DateTimeImmutable($de))->modify('monday this week')->format('Y-m-d');
        $st->execute([$gestorId, $janelaDe, $ate]);
        $carteira = [];
        foreach ($st->fetchAll() as $l) {
            $carteira[$l['data']][(int) $l['cliente_id']] = true;
        }

        $rotina = [0, 0];
        $novidade = [0, 0];
        $segunda = new DateTimeImmutable($janelaDe);
        while ($segunda->format('Y-m-d') <= $ate) {
            $seg = $segunda->format('Y-m-d');
            $dom = $segunda->modify('sunday this week')->format('Y-m-d');
            $semana = null;
            for ($d = $segunda; $d->format('Y-m-d') <= $dom && $d->format('Y-m-d') <= $ate; $d = $d->modify('+1 day')) {
                $dia = $d->format('Y-m-d');
                if ($dia < $de || empty($carteira[$dia])) {
                    continue;
                }
                // Limitacao conhecida (revisao final, item 13): Rotina::dia deixa de fora quem esta desligado AGORA, mesmo
                // em dias passados. Depois que um cliente e desligado, a base das semanas antigas muda um pouco (afeta a
                // reavaliacao da semana 100% e o fechamento do mes). Impacto baixo; fica documentado.
                $semana ??= $this->rotina->dia($gestor, $seg)['semana'];
                $itens = [];
                foreach ($semana[$dia]['turnos'] ?? [] as $turno) {
                    foreach ($turno['clientes'] as $item) {
                        $cli = (int) $item['cliente_id'];
                        if (isset($carteira[$dia][$cli])) {
                            $itens[$cli] = ($itens[$cli] ?? true) && $item['status_tipo'] === 'fechado';
                        }
                    }
                }
                $rotina[0] += count($itens);
                $rotina[1] += count(array_filter($itens));
            }
            if ($seg >= $de) {
                $clientes = [];
                for ($d = $segunda; $d->format('Y-m-d') <= $dom && $d->format('Y-m-d') <= $ate; $d = $d->modify('+1 day')) {
                    foreach (array_keys($carteira[$d->format('Y-m-d')] ?? []) as $cli) {
                        $clientes[$cli] = true;
                    }
                }
                if ($clientes !== []) {
                    $feitos = $this->clientesComNovidade($gestorId, $seg, $dom);
                    $novidade[0] += count($clientes);
                    $novidade[1] += count(array_intersect_key($clientes, $feitos));
                }
            }
            $segunda = $segunda->modify('+7 days');
        }
        $devidos = $rotina[0] + $novidade[0];
        $cumpridos = $rotina[1] + $novidade[1];

        return ['devidos' => $devidos, 'cumpridos' => $cumpridos,
            'pct' => $devidos === 0 ? 100.0 : round($cumpridos * 100 / $devidos, 1),
            'itens' => ['rotina' => $rotina, 'novidade' => $novidade]];
    }

    /** Clientes (chaves) em que o gestor fez pedido ou decisao na Analise entre as datas. */
    private function clientesComNovidade(int $gestorId, string $de, string $ate): array
    {
        $folga = [(new DateTimeImmutable($de))->modify('-1 day')->format('Y-m-d'), (new DateTimeImmutable($ate))->modify('+2 days')->format('Y-m-d')];
        $feitos = [];
        $st = $this->pdo->prepare("SELECT cliente_id, criado_em FROM pedidos WHERE solicitante_id = ? AND cliente_id IS NOT NULL AND status <> 'cancelado' AND criado_em >= ? AND criado_em < ?");
        $st->execute([$gestorId, $folga[0], $folga[1]]);
        foreach ($st->fetchAll() as $p) {
            $dia = self::diaSp((string) $p['criado_em']);
            if ($dia >= $de && $dia <= $ate) {
                $feitos[(int) $p['cliente_id']] = true;
            }
        }
        $st = $this->pdo->prepare("SELECT a.cliente_id, s.decidido_em FROM analise_sugestoes s JOIN analises a ON a.id = s.analise_id
            WHERE s.decidido_por = ? AND s.estado IN ('aprovada','pedida','feita') AND s.decidido_em >= ? AND s.decidido_em < ?");
        $st->execute([$gestorId, $folga[0], $folga[1]]);
        foreach ($st->fetchAll() as $s) {
            $dia = self::diaSp((string) $s['decidido_em']);
            if ($dia >= $de && $dia <= $ate) {
                $feitos[(int) $s['cliente_id']] = true;
            }
        }

        return $feitos;
    }

    private function passoSemana100(DateTimeImmutable $agora): void
    {
        // Roda todo minuto: so as 2 ultimas semanas fechadas (a que acabou no domingo e a anterior).
        $ultima = (new DateTimeImmutable($agora->format('Y-m-d')))->modify('monday this week')->modify('-7 days');
        $xp = (int) $this->regras()['xp']['semana_100'];
        foreach (array_column($this->participantes(), 'id') as $gestor) {
            foreach ([$ultima->modify('-7 days'), $ultima] as $seg) {
                $s = $seg->format('Y-m-d');
                $dom = $seg->modify('+6 days')->format('Y-m-d');
                $ref = 'semana:' . $gestor . ':' . $s;
                if ($this->existeEvento('semana_100', $ref)) {
                    continue;
                }
                $b = $this->base((int) $gestor, $s, $dom, $agora);
                if ($b['devidos'] > 0 && $b['pct'] === 100.0) {
                    $this->evento((int) $gestor, null, 'semana_100', $ref, $xp, 'Semana com 100% do obrigatório', $agora, null, $this->diaAberto($dom, $agora));
                }
            }
        }
    }

    private const NOMES_DEGRAUS = ['bronze' => 'Bronze', 'prata' => 'Prata', 'ouro' => 'Ouro', 'diamante' => 'Diamante'];

    /** Numeros do mes de um gestor: XP, carteira media, base do mes, degrau (com a trava da base). */
    private function situacaoMes(int $gestorId, string $mes, DateTimeImmutable $agora, array $regras): array
    {
        $de = $mes . '-01';
        $fim = (new DateTimeImmutable($de))->modify('last day of this month')->format('Y-m-d');
        $st = $this->pdo->prepare('SELECT COALESCE(SUM(xp), 0) FROM metas_eventos WHERE gestor_id = ? AND dia BETWEEN ? AND ?');
        $st->execute([$gestorId, $de, $fim]);
        $xp = (int) $st->fetchColumn();
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM metas_carteira WHERE gestor_id = ? AND data BETWEEN ? AND ?');
        $st->execute([$gestorId, $de, $fim]);
        $linhas = (int) $st->fetchColumn();
        $st = $this->pdo->prepare('SELECT COUNT(DISTINCT data) FROM metas_carteira WHERE data BETWEEN ? AND ?');
        $st->execute([$de, $fim]);
        $dias = (int) $st->fetchColumn();
        $bruta = $dias === 0 ? 0.0 : $linhas / $dias; // sem arredondar para os limiares (1 XP nao vira degrau por causa do arredondamento)
        $carteira = round($bruta, 2); // so para mostrar e guardar
        $base = $this->base($gestorId, $de, min($fim, $agora->format('Y-m-d')), $agora);
        $minima = (int) $regras['base_minima_pct'];

        $degraus = [];
        $atingidos = 0;
        foreach (self::NOMES_DEGRAUS as $id => $nome) {
            $limiar = (int) ceil(round((float) $regras['degraus'][$id] * $bruta, 6));
            $ok = $bruta > 0 && $xp >= $limiar;
            $atingidos += $ok ? 1 : 0;
            $degraus[] = ['id' => $id, 'nome' => $nome, 'xp' => $limiar, 'atingido' => $ok];
        }
        $baseOk = $base['pct'] >= $minima;
        $degrau = $atingidos > 0 && $baseOk ? $degraus[$atingidos - 1]['id'] : '';
        $proximo = null;
        if ($bruta > 0 && $atingidos < 4) {
            $p = $degraus[$atingidos];
            $proximo = ['id' => $p['id'], 'nome' => $p['nome'], 'falta' => $p['xp'] - $xp];
        }

        return ['xp' => $xp, 'carteira' => $carteira, 'sem_carteira' => $bruta <= 0, 'degraus' => $degraus, 'degrau' => $degrau,
            'proximo' => $proximo, 'aguardando_base' => $atingidos > 0 && !$baseOk, 'base_mes' => (float) $base['pct'], 'fim' => $fim, 'de' => $de];
    }

    private function teveChurnOperacao(int $gestorId, string $mes): bool
    {
        $de = $mes . '-01';
        $fim = (new DateTimeImmutable($de))->modify('last day of this month')->format('Y-m-d');
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE estado = 'operacao' AND gestor_id = ? AND mes = ?");
        $st->execute([$gestorId, $mes]);
        if ((int) $st->fetchColumn() > 0) {
            return true;
        }
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM metas_eventos e JOIN metas_churn ch ON e.ref = 'churn:' || ch.id
            WHERE e.tipo = 'churn_operacao' AND ch.estado = 'operacao' AND e.gestor_id = ? AND e.dia BETWEEN ? AND ?");
        $st->execute([$gestorId, $de, $fim]);

        return (int) $st->fetchColumn() > 0;
    }

    /**
     * Fecha cada mes anterior ainda aberto: bonus sem churn e foto congelada em metas_meses.
     * O mes M so fecha depois do domingo da semana que tem a ultima segunda de M (a novidade dessa semana conta em M
     * e ainda pode ser feita ate o domingo). Olha so os ultimos 3 meses; mes sem nenhuma carteira nao fecha
     * (ex.: novembro de 2026, antes da primeira foto). Quem fecha sao os gestores com carteira ou eventos no mes,
     * mesmo que ja tenham sido desativados.
     */
    private function passoFechamento(DateTimeImmutable $agora): void
    {
        $hoje = $agora->format('Y-m-d');
        $atual = $agora->format('Y-m');
        $desde = (new DateTimeImmutable($agora->format('Y-m-01')))->modify('-3 months')->format('Y-m');
        $st = $this->pdo->prepare("SELECT DISTINCT substr(data, 1, 7) AS m FROM metas_carteira WHERE data >= ? ORDER BY 1");
        $st->execute([$desde . '-01']);
        $meses = $st->fetchAll(PDO::FETCH_COLUMN);
        $regras = $this->regras();
        $inicioTeste = substr((string) $regras['inicio'], 0, 7);
        foreach ($meses as $mes) {
            if ($mes >= $atual || $hoje <= self::fimDaUltimaSemana($mes)) {
                continue;
            }
            $de = $mes . '-01';
            $fim = (new DateTimeImmutable($de))->modify('last day of this month')->format('Y-m-d');
            $st = $this->pdo->prepare('SELECT gestor_id FROM metas_carteira WHERE data BETWEEN ? AND ? UNION SELECT gestor_id FROM metas_eventos WHERE dia BETWEEN ? AND ?');
            $st->execute([$de, $fim, $de, $fim]);
            foreach (array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) as $g) {
                $st = $this->pdo->prepare('SELECT COUNT(*) FROM metas_meses WHERE mes = ? AND gestor_id = ?');
                $st->execute([$mes, $g]);
                if ((int) $st->fetchColumn() > 0) {
                    continue;
                }
                $sit = $this->situacaoMes($g, $mes, $agora, $regras);
                if ($sit['xp'] > 0 && !$this->teveChurnOperacao($g, $mes)) {
                    $bonus = (int) round($sit['xp'] * (float) $regras['bonus_sem_churn_pct'] / 100);
                    if ($bonus > 0) {
                        $this->evento($g, null, 'mes_sem_churn', 'semchurn:' . $g . ':' . $mes, $bonus,
                            'Mês sem churn de operação (+' . rtrim(rtrim(number_format((float) $regras['bonus_sem_churn_pct'], 2, '.', ''), '0'), '.') . '%)', $agora, null, $fim);
                        $sit = $this->situacaoMes($g, $mes, $agora, $regras);
                    }
                }
                $this->pdo->prepare('INSERT OR IGNORE INTO metas_meses (mes, gestor_id, xp, base_pct, carteira, degrau, teste, fechado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$mes, $g, $sit['xp'], $sit['base_mes'], $sit['carteira'], $sit['degrau'], $mes < $inicioTeste ? 1 : 0, $agora->format('Y-m-d H:i:s')]);
            }
        }
    }

    /** Domingo da semana que tem a ultima segunda-feira do mes (YYYY-MM). */
    private static function fimDaUltimaSemana(string $mes): string
    {
        return (new DateTimeImmutable($mes . '-01'))->modify('last day of this month')->modify('monday this week')->modify('+6 days')->format('Y-m-d');
    }

    /** Dia do evento, ou o 1o dia do mes atual se o mes desse dia ja foi fechado (o historico nao muda depois de fechado). */
    private function diaAberto(string $dia, DateTimeImmutable $agora): string
    {
        return $this->mesFechado(substr($dia, 0, 7)) ? $agora->format('Y-m-01') : $dia;
    }

    /** Gestor: sempre o proprio. Admin: o escolhido (obrigatorio). */
    private function alvo(array $actor, ?int $gestorId): array
    {
        $papel = $actor['papel'] ?? '';
        if ($papel === 'admin') {
            if ($gestorId === null) {
                throw new InvalidArgumentException('Escolha o gestor.');
            }
            $id = $gestorId;
        } elseif ($papel === 'gestor') {
            $id = (int) $actor['id'];
        } else {
            throw new AcessoNegado('Sem acesso às metas.');
        }
        $st = $this->pdo->prepare('SELECT id, nome FROM usuarios WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();
        if (!$u) {
            throw new InvalidArgumentException('Gestor não encontrado.');
        }

        return ['id' => (int) $u['id'], 'nome' => $u['nome']];
    }

    public function resumo(array $actor, ?int $gestorId, DateTimeImmutable $agora, int $desde = 0): array
    {
        $g = $this->alvo($actor, $gestorId);
        $regras = $this->regras();
        $mes = $agora->format('Y-m');
        $sit = $this->situacaoMes($g['id'], $mes, $agora, $regras);
        $hoje = $agora->format('Y-m-d');
        $segunda = (new DateTimeImmutable($hoje))->modify('monday this week')->format('Y-m-d');
        $semana = $this->base($g['id'], $segunda, $hoje, $agora);

        $contar = fn(string $tipo): int => $this->contarPositivos($g['id'], $tipo, $sit['de'], $sit['fim']);
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE estado = 'operacao' AND gestor_id = ? AND mes = ?");
        $st->execute([$g['id'], $mes]);
        $churns = (int) $st->fetchColumn();

        $st = $this->pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM metas_eventos WHERE gestor_id = ?');
        $st->execute([$g['id']]);
        $ultimo = (int) $st->fetchColumn();
        $novos = [];
        if ($desde > 0) {
            $st = $this->pdo->prepare('SELECT id, xp, motivo FROM metas_eventos WHERE gestor_id = ? AND id > ? ORDER BY id LIMIT 5');
            $st->execute([$g['id'], $desde]);
            $novos = array_map(fn(array $e): array => ['id' => (int) $e['id'], 'xp' => (int) $e['xp'], 'motivo' => $e['motivo']], $st->fetchAll());
        }

        return [
            'ligado' => (bool) $regras['ligado'], 'teste' => $mes < substr((string) $regras['inicio'], 0, 7), 'mes' => $mes,
            'gestor' => $g, 'xp' => $sit['xp'], 'carteira' => $sit['carteira'], 'sem_carteira' => $sit['sem_carteira'],
            'degraus' => $sit['degraus'], 'degrau' => $sit['degrau'], 'proximo' => $sit['proximo'],
            'aguardando_base' => $sit['aguardando_base'], 'base_semana' => (float) $semana['pct'], 'base_mes' => $sit['base_mes'],
            'base_minima' => (int) $regras['base_minima_pct'],
            'contadores' => ['criativos' => $contar('pedido_criativo'), 'decisoes' => $contar('decisao_analise'), 'churn' => $churns],
            'ultimo_evento_id' => $ultimo, 'novos' => $novos,
        ];
    }

    /** Eventos do mes (YYYY-MM), do mais novo para o mais antigo. */
    public function extrato(array $actor, ?int $gestorId, string $mes): array
    {
        $g = $this->alvo($actor, $gestorId);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            throw new InvalidArgumentException('Mês inválido.');
        }
        $fim = (new DateTimeImmutable($mes . '-01'))->modify('last day of this month')->format('Y-m-d');
        $st = $this->pdo->prepare('SELECT e.id, e.dia, c.nome AS cliente_nome, e.tipo, e.xp, e.motivo, u.nome AS autor_nome
            FROM metas_eventos e LEFT JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = e.autor_id
            WHERE e.gestor_id = ? AND e.dia BETWEEN ? AND ? ORDER BY e.dia DESC, e.id DESC');
        $st->execute([$g['id'], $mes . '-01', $fim]);

        return array_map(fn(array $e): array => ['id' => (int) $e['id'], 'dia' => $e['dia'], 'cliente_nome' => $e['cliente_nome'],
            'tipo' => $e['tipo'], 'xp' => (int) $e['xp'], 'motivo' => $e['motivo'], 'autor_nome' => $e['autor_nome']], $st->fetchAll());
    }

    /** Meses fechados do gestor, do mais recente para o mais antigo. */
    public function historico(array $actor, ?int $gestorId): array
    {
        $g = $this->alvo($actor, $gestorId);
        $st = $this->pdo->prepare('SELECT mes, xp, base_pct, carteira, degrau, teste, fechado_em FROM metas_meses WHERE gestor_id = ? ORDER BY mes DESC');
        $st->execute([$g['id']]);

        return array_map(fn(array $m): array => ['mes' => $m['mes'], 'xp' => (int) $m['xp'], 'base_pct' => (float) $m['base_pct'],
            'carteira' => (float) $m['carteira'], 'degrau' => $m['degrau'], 'teste' => (bool) $m['teste'], 'fechado_em' => $m['fechado_em']], $st->fetchAll());
    }

    /** So admin: um resumo enxuto por participante com carteira ou eventos no mes. */
    public function equipe(array $actor, DateTimeImmutable $agora): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin vê a equipe.');
        }
        $saida = [];
        foreach ($this->participantesDoMes($agora) as $p) {
            $r = $this->resumo($actor, $p['id'], $agora);
            $st = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE estado = 'pendente' AND gestor_id = ?");
            $st->execute([$p['id']]);
            $saida[] = ['id' => $p['id'], 'nome' => $p['nome'], 'xp' => $r['xp'], 'degrau' => $r['degrau'], 'base_mes' => $r['base_mes'],
                'aguardando_base' => $r['aguardando_base'], 'carteira' => $r['carteira'], 'pendencias_churn' => (int) $st->fetchColumn()];
        }

        return $saida;
    }

    /**
     * So admin: placar da equipe no mes (atual ou fechado), ordenado por XP por cliente.
     * Mes fechado vem de metas_meses (inclusive de quem hoje nao participa mais).
     */
    public function placar(array $actor, DateTimeImmutable $agora, ?string $mes = null): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new AcessoNegado('Só o admin vê o placar.');
        }
        $atual = $agora->format('Y-m');
        $fechados = $this->pdo->query('SELECT DISTINCT mes FROM metas_meses ORDER BY mes DESC')->fetchAll(PDO::FETCH_COLUMN);
        $meses = array_values(array_unique(array_merge([$atual], array_map('strval', $fechados))));
        $mes = $mes === null || $mes === '' ? $atual : $mes;
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || !in_array($mes, $meses, true)) {
            throw new InvalidArgumentException('Mês inválido.');
        }
        $ehAtual = $mes === $atual;
        $de = $mes . '-01';
        $fim = (new DateTimeImmutable($de))->modify('last day of this month')->format('Y-m-d');
        $pend = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE estado = 'pendente' AND gestor_id = ?");
        $linhas = [];
        $teste = false;

        if ($ehAtual) {
            $teste = $agora->format('Y-m') < substr((string) $this->regras()['inicio'], 0, 7);
            $d7 = $agora->modify('-6 days')->format('Y-m-d');
            $hoje = $agora->format('Y-m-d');
            $ganho = $this->pdo->prepare('SELECT COALESCE(SUM(xp), 0) FROM metas_eventos WHERE gestor_id = ? AND dia BETWEEN ? AND ?');
            foreach ($this->participantesDoMes($agora) as $p) {
                $r = $this->resumo($actor, $p['id'], $agora);
                $teste = (bool) $r['teste'];
                $ganho->execute([$p['id'], $d7, $hoje]);
                $pend->execute([$p['id']]);
                $linhas[] = ['id' => $p['id'], 'nome' => $p['nome'], 'xp' => $r['xp'], 'carteira' => (float) $r['carteira'], 'degrau' => (string) $r['degrau'],
                    'degraus' => $r['degraus'], 'proximo' => $r['proximo'], 'base_semana' => (float) $r['base_semana'], 'base_mes' => (float) $r['base_mes'],
                    'ganho_7d' => (int) $ganho->fetchColumn(), 'contadores' => $r['contadores'], 'pendencias_churn' => (int) $pend->fetchColumn()];
            }
        } else {
            $st = $this->pdo->prepare('SELECT m.gestor_id, u.nome, m.xp, m.base_pct, m.carteira, m.degrau, m.teste
                FROM metas_meses m JOIN usuarios u ON u.id = m.gestor_id WHERE m.mes = ?');
            $st->execute([$mes]);
            $churn = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE estado = 'operacao' AND gestor_id = ? AND mes = ?");
            foreach ($st->fetchAll() as $m) {
                $id = (int) $m['gestor_id'];
                $churn->execute([$id, $mes]);
                $pend->execute([$id]);
                $teste = $teste || (bool) $m['teste'];
                $linhas[] = ['id' => $id, 'nome' => $m['nome'], 'xp' => (int) $m['xp'], 'carteira' => (float) $m['carteira'], 'degrau' => (string) $m['degrau'],
                    'degraus' => [], 'proximo' => null, 'base_semana' => null, 'base_mes' => (float) $m['base_pct'], 'ganho_7d' => null,
                    'contadores' => ['criativos' => $this->contarPositivos($id, 'pedido_criativo', $de, $fim), 'decisoes' => $this->contarPositivos($id, 'decisao_analise', $de, $fim),
                        'churn' => (int) $churn->fetchColumn()], 'pendencias_churn' => (int) $pend->fetchColumn()];
            }
        }

        foreach ($linhas as &$l) {
            $l['xp_por_cliente'] = $l['carteira'] > 0 ? round($l['xp'] / $l['carteira'], 1) : null;
        }
        unset($l);
        usort($linhas, static function (array $a, array $b): int {
            return [$b['xp_por_cliente'] !== null, $b['xp_por_cliente'] ?? 0, $b['xp']] <=> [$a['xp_por_cliente'] !== null, $a['xp_por_cliente'] ?? 0, $a['xp']]
                ?: strcmp($a['nome'], $b['nome']);
        });
        $saida = [];
        foreach ($linhas as $i => $l) {
            $saida[] = ['posicao' => $i + 1] + $l;
        }

        return ['mes' => $mes, 'atual' => $ehAtual, 'teste' => $teste, 'meses' => $meses, 'linhas' => $saida];
    }

    private static function diaSp(string $quando): string
    {
        try {
            return (new DateTimeImmutable($quando))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');
        } catch (Throwable) {
            return substr($quando, 0, 10);
        }
    }

    private function mesFechado(string $mes): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM metas_meses WHERE mes = ?');
        $st->execute([$mes]);

        return (int) $st->fetchColumn() > 0;
    }

    private function contarPositivos(int $gestorId, string $tipo, string $de, string $ate, ?int $clienteId = null): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM metas_eventos WHERE gestor_id = ? AND tipo = ? AND xp > 0 AND dia BETWEEN ? AND ?' . ($clienteId !== null ? ' AND cliente_id = ?' : ''));
        $st->execute($clienteId !== null ? [$gestorId, $tipo, $de, $ate, $clienteId] : [$gestorId, $tipo, $de, $ate]);

        return (int) $st->fetchColumn();
    }

    private function existeEvento(string $tipo, string $ref): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM metas_eventos WHERE tipo = ? AND ref = ?');
        $st->execute([$tipo, $ref]);

        return (int) $st->fetchColumn() > 0;
    }

    private function passoPedidos(DateTimeImmutable $agora): void
    {
        $ids = array_column($this->participantes(), 'id');
        if ($ids === []) {
            return;
        }
        $regras = $this->regras();
        $meses = [$agora->format('Y-m'), $agora->modify('first day of last month')->format('Y-m')];
        $desde = $agora->modify('first day of last month')->modify('-1 day')->format('Y-m-d');
        $st = $this->pdo->prepare("SELECT p.id, p.cliente_id, p.cliente_nome, p.solicitante_id, p.status, p.criado_em, c.gestor_id AS gestor_cliente
            FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id
            WHERE p.agente = 'criativos' AND p.solicitante_id IS NOT NULL AND p.cliente_id IS NOT NULL AND p.criado_em >= ?");
        $st->execute([$desde]);
        $pedidos = [];
        foreach ($st->fetchAll() as $p) {
            $p['dia'] = self::diaSp((string) $p['criado_em']);
            if (in_array((int) $p['solicitante_id'], $ids, true) && in_array(substr($p['dia'], 0, 7), $meses, true)) {
                $pedidos[] = $p;
            }
        }
        usort($pedidos, fn(array $a, array $b): int => [$a['dia'], (int) $a['id']] <=> [$b['dia'], (int) $b['id']]);

        foreach ($pedidos as $p) {
            $gestor = (int) $p['solicitante_id'];
            $ref = 'pedido:' . $p['id'];
            if ($p['status'] === 'cancelado') {
                $st = $this->pdo->prepare("SELECT xp, dia FROM metas_eventos WHERE tipo = 'pedido_criativo' AND ref = ?");
                $st->execute([$ref]);
                $orig = $st->fetch();
                // a devolucao fica no mes do pedido se ele ainda estiver aberto; senao, no mes atual. Limitacao: so pedidos
                // criados no mes atual ou no anterior sao olhados (cancelar um pedido mais antigo nao devolve nada).
                if ($orig && (int) $orig['xp'] > 0) {
                    $this->evento($gestor, (int) $p['cliente_id'], 'pedido_cancelado', $ref, -(int) $orig['xp'], 'Pedido cancelado · ' . $p['cliente_nome'], $agora, null,
                        $this->diaAberto(min((string) $orig['dia'], $agora->format('Y-m-d')), $agora));
                }
                continue;
            }
            if ($this->existeEvento('pedido_criativo', $ref)) {
                continue;
            }
            $dia = $this->diaAberto($p['dia'], $agora);
            // so o gestor do cliente naquele dia pontua (carteira do dia; antes da primeira foto, o gestor atual do cliente)
            if ($this->gestorDoCliente((int) $p['cliente_id'], $p['dia'], $p['gestor_cliente']) !== $gestor) {
                $this->evento($gestor, (int) $p['cliente_id'], 'pedido_criativo', $ref, 0, 'Pedido de criativo · ' . $p['cliente_nome'] . ' · cliente de outro gestor', $agora, null, $dia);
                continue;
            }
            $dt = new DateTimeImmutable($dia);
            $seg = $dt->modify('monday this week')->format('Y-m-d');
            $dom = $dt->modify('sunday this week')->format('Y-m-d');
            $teto = (int) $regras['tetos']['pedido_criativo_semana'];
            if ($this->contarPositivos($gestor, 'pedido_criativo', $seg, $dom) >= $teto) {
                $this->evento($gestor, (int) $p['cliente_id'], 'pedido_criativo', $ref, 0, 'Pedido de criativo · ' . $p['cliente_nome'] . ' · teto da semana (' . $teto . ')', $agora, null, $dia);
            } else {
                $this->evento($gestor, (int) $p['cliente_id'], 'pedido_criativo', $ref, (int) $regras['xp']['pedido_criativo'], 'Pedido de criativo · ' . $p['cliente_nome'], $agora, null, $dia);
            }
        }
    }

    /** Gestor do cliente no dia: o da carteira daquele dia; sem foto do cliente no dia, o gestor atual dele. */
    private function gestorDoCliente(int $clienteId, string $dia, mixed $atual): ?int
    {
        $st = $this->pdo->prepare('SELECT gestor_id FROM metas_carteira WHERE data = ? AND cliente_id = ?');
        $st->execute([$dia, $clienteId]);
        $g = $st->fetchColumn();
        if ($g === false) {
            $g = $atual;
        }

        return $g === null ? null : (int) $g;
    }

    private function passoDecisoes(DateTimeImmutable $agora): void
    {
        $ids = array_column($this->participantes(), 'id');
        if ($ids === []) {
            return;
        }
        $regras = $this->regras();
        $meses = [$agora->format('Y-m'), $agora->modify('first day of last month')->format('Y-m')];
        $desde = $agora->modify('first day of last month')->modify('-1 day')->format('Y-m-d');
        $st = $this->pdo->prepare("SELECT s.id, s.decidido_por, s.decidido_em, a.cliente_id, c.nome AS cliente_nome
            FROM analise_sugestoes s JOIN analises a ON a.id = s.analise_id JOIN clientes c ON c.id = a.cliente_id
            WHERE s.estado IN ('aprovada','pedida','feita') AND s.decidido_por IS NOT NULL AND s.decidido_em >= ?");
        $st->execute([$desde]);
        $linhas = [];
        foreach ($st->fetchAll() as $s) {
            $s['dia'] = self::diaSp((string) $s['decidido_em']);
            if (in_array((int) $s['decidido_por'], $ids, true) && in_array(substr($s['dia'], 0, 7), $meses, true)) {
                $linhas[] = $s;
            }
        }
        usort($linhas, fn(array $a, array $b): int => [$a['decidido_em'], (int) $a['id']] <=> [$b['decidido_em'], (int) $b['id']]);

        foreach ($linhas as $s) {
            $ref = 'sugestao:' . $s['id'];
            if ($this->existeEvento('decisao_analise', $ref)) {
                continue;
            }
            $gestor = (int) $s['decidido_por'];
            $cliente = (int) $s['cliente_id'];
            $teto = (int) $regras['tetos']['decisao_analise_cliente_dia'];
            $motivo = 'Decisão na Análise do dia · ' . $s['cliente_nome'];
            $dia = $this->diaAberto($s['dia'], $agora);
            if ($this->contarPositivos($gestor, 'decisao_analise', $dia, $dia, $cliente) >= $teto) {
                $this->evento($gestor, $cliente, 'decisao_analise', $ref, 0, $motivo . ' · teto do dia (' . $teto . ')', $agora, null, $dia);
            } else {
                $this->evento($gestor, $cliente, 'decisao_analise', $ref, (int) $regras['xp']['decisao_analise'], $motivo, $agora, null, $dia);
            }
        }

        // decisao desfeita (ou trocada por "ignorar") na Analise do dia: devolve o XP gravado, uma vez por sugestao.
        // Refazer a decisao depois nao pontua de novo (o evento da sugestao ja existe), como no pedido cancelado.
        $st = $this->pdo->prepare("SELECT e.ref, e.xp, e.dia, e.gestor_id, e.cliente_id, s.estado, c.nome AS cliente_nome
            FROM metas_eventos e LEFT JOIN analise_sugestoes s ON 'sugestao:' || s.id = e.ref LEFT JOIN clientes c ON c.id = e.cliente_id
            WHERE e.tipo = 'decisao_analise' AND e.xp > 0 AND e.dia >= ?
              AND NOT EXISTS (SELECT 1 FROM metas_eventos d WHERE d.tipo = 'decisao_desfeita' AND d.ref = e.ref)");
        $st->execute([$agora->modify('first day of last month')->format('Y-m-d')]);
        foreach ($st->fetchAll() as $e) {
            if (in_array($e['estado'], ['aprovada', 'pedida', 'feita'], true)) {
                continue;
            }
            $this->evento((int) $e['gestor_id'], $e['cliente_id'] === null ? null : (int) $e['cliente_id'], 'decisao_desfeita', (string) $e['ref'], -(int) $e['xp'],
                'Decisão desfeita na Análise do dia · ' . ($e['cliente_nome'] ?? ''), $agora, null, $this->diaAberto(min((string) $e['dia'], $agora->format('Y-m-d')), $agora));
        }
    }

    private function idsComRotina(): array
    {
        return array_values(array_map(fn(array $s): string => $s['id'], array_filter($this->clientes->situacoes(), fn(array $s): bool => !empty($s['rotina']))));
    }

    private function passoCarteira(DateTimeImmutable $agora): void
    {
        $ids = array_column($this->participantes(), 'id');
        $status = $this->idsComRotina();
        if ($ids === [] || $status === []) {
            return;
        }
        $st = $this->pdo->prepare('SELECT id, gestor_id FROM clientes WHERE em_onboarding = 0 AND status IN (' . implode(',', array_fill(0, count($status), '?')) . ')');
        $st->execute($status);
        $ins = $this->pdo->prepare('INSERT OR IGNORE INTO metas_carteira (data, cliente_id, gestor_id) VALUES (?, ?, ?)');
        foreach ($st->fetchAll() as $c) {
            if ($c['gestor_id'] !== null && in_array((int) $c['gestor_id'], $ids, true)) {
                $ins->execute([$agora->format('Y-m-d'), (int) $c['id'], (int) $c['gestor_id']]);
            }
        }
    }

    private function passoChurn(DateTimeImmutable $agora): void
    {
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM metas_situacao')->fetchColumn() === 0) {
            return; // primeira vez: so tira a foto
        }
        $comRotina = $this->idsComRotina();
        $hoje = $agora->format('Y-m-d');
        $mes = $agora->format('Y-m');
        $mesAnterior = $agora->modify('first day of last month')->format('Y-m');
        $linhas = $this->pdo->query('SELECT c.id, c.nome, c.status, c.gestor_id, s.status AS antes, s.gestor_id AS gestor_antes
            FROM clientes c JOIN metas_situacao s ON s.cliente_id = c.id
            WHERE c.status IS NOT s.status OR c.gestor_id IS NOT s.gestor_id')->fetchAll(); // so quem mudou desde a ultima foto
        $participantes = array_column($this->participantes(), 'id');
        $saidas = ['churn', 'inativo', 'desligado'];
        $carteiraDe = $agora->modify('first day of last month')->format('Y-m-d');

        foreach ($linhas as $c) {
            $id = (int) $c['id'];
            $agoraRotina = in_array($c['status'], $comRotina, true);

            // saida (churn, inativo ou desligado) vinda de qualquer coluna que nao seja saida, inclusive sem rotina
            // (Ativo -> Novo -> Inativo nao escapa): abre pendencia se o cliente esteve na carteira de alguem no mes
            // atual ou no anterior e o gestor de antes (o da ultima foto) participa das metas.
            if (in_array($c['status'], $saidas, true) && !in_array($c['antes'], $saidas, true)
                && $c['gestor_antes'] !== null && in_array((int) $c['gestor_antes'], $participantes, true)) {
                $st = $this->pdo->prepare("SELECT (SELECT COUNT(*) FROM metas_carteira WHERE cliente_id = ? AND data >= ?),
                    (SELECT COUNT(*) FROM metas_churn WHERE cliente_id = ? AND estado = 'pendente')");
                $st->execute([$id, $carteiraDe, $id]);
                [$naCarteira, $pendentes] = array_map('intval', $st->fetch(PDO::FETCH_NUM));
                if ($naCarteira > 0 && $pendentes === 0) {
                    $this->pdo->prepare("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (?, ?, ?, ?, 'pendente')")
                        ->execute([$id, (int) $c['gestor_antes'], $mes, $hoje]);
                }
            } elseif ($agoraRotina && $c['status'] !== 'churn') {
                $this->pdo->prepare("UPDATE metas_churn SET estado = 'cancelado' WHERE cliente_id = ? AND estado = 'pendente'")->execute([$id]);
                $st = $this->pdo->prepare('SELECT id, gestor_id, estado, mes FROM metas_churn WHERE cliente_id = ? ORDER BY id DESC LIMIT 1');
                $st->execute([$id]);
                $ultimo = $st->fetch();
                if ($ultimo && $ultimo['estado'] === 'operacao' && in_array($ultimo['mes'], [$mes, $mesAnterior], true) && $ultimo['gestor_id'] !== null) {
                    $this->pdo->prepare("UPDATE metas_churn SET estado = 'desfeito' WHERE id = ?")->execute([(int) $ultimo['id']]);
                    // devolve o XP que foi tirado (gravado no evento), nunca o valor da regra de hoje
                    $st = $this->pdo->prepare("SELECT xp FROM metas_eventos WHERE tipo = 'churn_operacao' AND ref = ?");
                    $st->execute(['churn:' . $ultimo['id']]);
                    $tirado = (int) $st->fetchColumn();
                    if ($tirado !== 0) {
                        $this->evento((int) $ultimo['gestor_id'], $id, 'churn_desfeito', 'churn:' . $ultimo['id'], -$tirado, 'Churn desfeito: ' . $c['nome'], $agora, null);
                    }
                }
            }
        }
    }

    private function passoFotoSituacao(): void
    {
        $this->pdo->exec('INSERT INTO metas_situacao (cliente_id, status, gestor_id) SELECT id, status, gestor_id FROM clientes WHERE true
            ON CONFLICT (cliente_id) DO UPDATE SET status = excluded.status, gestor_id = excluded.gestor_id
            WHERE metas_situacao.status IS NOT excluded.status OR metas_situacao.gestor_id IS NOT excluded.gestor_id'); // so grava o que mudou
    }

    private function evento(int $gestorId, ?int $clienteId, string $tipo, string $ref, int $xp, string $motivo, DateTimeImmutable $agora, ?int $autorId, ?string $dia = null): void
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO metas_eventos (gestor_id, cliente_id, tipo, ref, xp, motivo, dia, autor_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$gestorId, $clienteId, $tipo, $ref, $xp, $motivo, $dia ?? $agora->format('Y-m-d'), $autorId, $agora->format('Y-m-d H:i:s')]);
    }

    private static function mesclar(array $base, array $novas): array
    {
        foreach ($novas as $chave => $valor) {
            if (!array_key_exists($chave, $base)) {
                continue;
            }
            $base[$chave] = is_array($valor) && $valor !== [] && !array_is_list($valor) && is_array($base[$chave])
                ? self::mesclar($base[$chave], $valor)
                : $valor;
        }

        return $base;
    }

    private static function validar(array $r): void
    {
        foreach (['xp' => 'XP', 'tetos' => 'tetos', 'degraus' => 'degraus'] as $grupo => $nome) {
            if (!is_array($r[$grupo])) {
                throw new InvalidArgumentException('Os valores de ' . $nome . ' são inválidos.');
            }
        }
        if (!is_bool($r['ligado'])) {
            throw new InvalidArgumentException('"Ligado" deve ser sim ou não.');
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $r['inicio']);
        if (!$d || $d->format('Y-m-d') !== $r['inicio']) {
            throw new InvalidArgumentException('A data de início deve estar no formato AAAA-MM-DD.');
        }
        foreach (['pedido_criativo', 'decisao_analise', 'semana_100'] as $k) {
            if (!is_int($r['xp'][$k] ?? null) || $r['xp'][$k] < 0) {
                throw new InvalidArgumentException('O XP de "' . $k . '" deve ser um número inteiro, zero ou mais.');
            }
        }
        if (!is_int($r['xp']['churn_operacao'] ?? null) || $r['xp']['churn_operacao'] > 0) {
            throw new InvalidArgumentException('O XP de churn por operação deve ser zero ou negativo.');
        }
        foreach ($r['tetos'] as $k => $v) {
            if (!is_int($v) || $v < 0) {
                throw new InvalidArgumentException('O teto "' . $k . '" deve ser um número inteiro, zero ou mais.');
            }
        }
        if (!is_numeric($r['bonus_sem_churn_pct']) || $r['bonus_sem_churn_pct'] < 0) {
            throw new InvalidArgumentException('O bônus sem churn deve ser zero ou mais.');
        }
        if (!is_numeric($r['base_minima_pct']) || $r['base_minima_pct'] < 0 || $r['base_minima_pct'] > 100) {
            throw new InvalidArgumentException('A base mínima deve ficar entre 0 e 100.');
        }
        $anterior = 0;
        foreach (['bronze', 'prata', 'ouro', 'diamante'] as $nome) {
            $v = $r['degraus'][$nome] ?? null;
            if (!is_numeric($v) || $v <= $anterior) {
                throw new InvalidArgumentException('Os degraus devem ser positivos e crescentes: bronze, prata, ouro, diamante.');
            }
            $anterior = $v;
        }
        if (!is_array($r['admins_participantes'])) {
            throw new InvalidArgumentException('A lista de admins participantes é inválida.');
        }
    }
}
