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
        $this->pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('metas_regras', ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor")
            ->execute([$json]);
        $this->pdo->prepare('INSERT INTO metas_regras_log (autor_id, antes, depois, criado_em) VALUES (?, ?, ?, ?)')
            ->execute([(int) $actor['id'], json_encode($antes, JSON_UNESCAPED_UNICODE), $json, $agora->format('Y-m-d H:i:s')]);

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

    /** Passos diarios: foto da carteira, churn. (Tasks seguintes acrescentam passos aqui.) */
    public function sincronizar(DateTimeImmutable $agora): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->passoCarteira($agora);
            $this->passoChurn($agora);
            $this->passoPedidos($agora);
            $this->passoDecisoes($agora);
            $this->passoSemana100($agora);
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
        $st = $this->pdo->prepare('SELECT ch.*, c.nome AS cliente_nome, c.gestor_id AS gestor_atual FROM metas_churn ch JOIN clientes c ON c.id = ch.cliente_id WHERE ch.id = ?');
        $st->execute([$churnId]);
        $ch = $st->fetch();
        if (!$ch) {
            throw new InvalidArgumentException('Churn não encontrado.');
        }
        if ($ch['estado'] !== 'pendente') {
            throw new InvalidArgumentException('Esse churn já foi classificado.');
        }
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('UPDATE metas_churn SET estado = ?, observacao = ?, classificado_por = ?, classificado_em = ? WHERE id = ?')
                ->execute([$motivo, trim($observacao), (int) $actor['id'], $agora->format('Y-m-d H:i:s'), $churnId]);
            $gestor = $ch['gestor_id'] ?? $ch['gestor_atual'];
            if ($motivo === 'operacao' && $gestor !== null) {
                $this->evento((int) $gestor, (int) $ch['cliente_id'], 'churn_operacao', 'churn:' . $churnId,
                    (int) $this->regras()['xp']['churn_operacao'], 'Churn de operação: ' . $ch['cliente_nome'], $agora, (int) $actor['id']);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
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
        $hoje = $agora->format('Y-m-d');
        $inicio = new DateTimeImmutable($agora->modify('first day of last month')->format('Y-m-d'));
        $segunda = $inicio->format('N') === '1' ? $inicio : $inicio->modify('next monday');
        $xp = (int) $this->regras()['xp']['semana_100'];
        foreach (array_column($this->participantes(), 'id') as $gestor) {
            for ($seg = $segunda; $seg->modify('+6 days')->format('Y-m-d') < $hoje; $seg = $seg->modify('+7 days')) {
                $s = $seg->format('Y-m-d');
                $dom = $seg->modify('+6 days')->format('Y-m-d');
                $ref = 'semana:' . $gestor . ':' . $s;
                if ($this->existeEvento('semana_100', $ref)) {
                    continue;
                }
                $b = $this->base((int) $gestor, $s, $dom, $agora);
                if ($b['devidos'] > 0 && $b['pct'] === 100.0) {
                    $this->evento((int) $gestor, null, 'semana_100', $ref, $xp, 'Semana com 100% do obrigatório', $agora, null, $dom);
                }
            }
        }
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
        $st = $this->pdo->prepare("SELECT id, cliente_id, cliente_nome, solicitante_id, status, criado_em FROM pedidos
            WHERE agente = 'criativos' AND solicitante_id IS NOT NULL AND cliente_id IS NOT NULL AND criado_em >= ?");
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
                $st = $this->pdo->prepare("SELECT xp FROM metas_eventos WHERE tipo = 'pedido_criativo' AND ref = ?");
                $st->execute([$ref]);
                $xp = (int) $st->fetchColumn();
                if ($xp > 0) {
                    $this->evento($gestor, (int) $p['cliente_id'], 'pedido_cancelado', $ref, -$xp, 'Pedido cancelado · ' . $p['cliente_nome'], $agora, null);
                }
                continue;
            }
            if ($this->existeEvento('pedido_criativo', $ref)) {
                continue;
            }
            $dia = $p['dia'];
            if ($this->mesFechado(substr($dia, 0, 7))) {
                $dia = $agora->format('Y-m-01');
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
            if ($this->contarPositivos($gestor, 'decisao_analise', $s['dia'], $s['dia'], $cliente) >= $teto) {
                $this->evento($gestor, $cliente, 'decisao_analise', $ref, 0, $motivo . ' · teto do dia (' . $teto . ')', $agora, null, $s['dia']);
            } else {
                $this->evento($gestor, $cliente, 'decisao_analise', $ref, (int) $regras['xp']['decisao_analise'], $motivo, $agora, null, $s['dia']);
            }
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
        $st = $this->pdo->prepare('SELECT id, gestor_id FROM clientes WHERE status IN (' . implode(',', array_fill(0, count($status), '?')) . ')');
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
            FROM clientes c JOIN metas_situacao s ON s.cliente_id = c.id')->fetchAll();

        foreach ($linhas as $c) {
            $id = (int) $c['id'];
            $agoraRotina = in_array($c['status'], $comRotina, true);
            $antesRotina = in_array($c['antes'], $comRotina, true);
            $saida = $c['status'] === 'churn' || in_array($c['status'], ['inativo', 'desligado'], true);

            if ($antesRotina && $c['antes'] !== 'churn' && $saida) {
                $st = $this->pdo->prepare("SELECT COUNT(*) FROM metas_churn WHERE cliente_id = ? AND estado = 'pendente'");
                $st->execute([$id]);
                if ((int) $st->fetchColumn() === 0) {
                    $this->pdo->prepare("INSERT INTO metas_churn (cliente_id, gestor_id, mes, desde, estado) VALUES (?, ?, ?, ?, 'pendente')")
                        ->execute([$id, $c['gestor_antes'], $mes, $hoje]);
                }
            } elseif ($agoraRotina && $c['status'] !== 'churn') {
                $this->pdo->prepare("UPDATE metas_churn SET estado = 'cancelado' WHERE cliente_id = ? AND estado = 'pendente'")->execute([$id]);
                $st = $this->pdo->prepare('SELECT id, gestor_id, estado, mes FROM metas_churn WHERE cliente_id = ? ORDER BY id DESC LIMIT 1');
                $st->execute([$id]);
                $ultimo = $st->fetch();
                if ($ultimo && $ultimo['estado'] === 'operacao' && in_array($ultimo['mes'], [$mes, $mesAnterior], true) && $ultimo['gestor_id'] !== null) {
                    $this->pdo->prepare("UPDATE metas_churn SET estado = 'desfeito' WHERE id = ?")->execute([(int) $ultimo['id']]);
                    $this->evento((int) $ultimo['gestor_id'], $id, 'churn_desfeito', 'churn:' . $ultimo['id'],
                        -(int) $this->regras()['xp']['churn_operacao'], 'Churn desfeito: ' . $c['nome'], $agora, null);
                }
            }
        }
    }

    private function passoFotoSituacao(): void
    {
        $this->pdo->exec('INSERT INTO metas_situacao (cliente_id, status, gestor_id) SELECT id, status, gestor_id FROM clientes WHERE true
            ON CONFLICT (cliente_id) DO UPDATE SET status = excluded.status, gestor_id = excluded.gestor_id');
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
        if (!is_bool($r['ligado'])) {
            throw new InvalidArgumentException('"Ligado" deve ser sim ou não.');
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $r['inicio']);
        if (!$d || $d->format('Y-m-d') !== $r['inicio']) {
            throw new InvalidArgumentException('A data de início deve estar no formato AAAA-MM-DD.');
        }
        foreach (['pedido_criativo', 'decisao_analise', 'semana_100'] as $k) {
            if (!is_int($r['xp'][$k]) || $r['xp'][$k] < 0) {
                throw new InvalidArgumentException('O XP de "' . $k . '" deve ser um número inteiro, zero ou mais.');
            }
        }
        if (!is_int($r['xp']['churn_operacao']) || $r['xp']['churn_operacao'] > 0) {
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
