<?php

declare(strict_types=1);

/** Minha semana (11/12/2026): o gestor monta a carteira de clientes por dia da semana. */
final class Semana
{
    public const TURNOS = ['manha', 'tarde'];
    private const MOTIVO_MAX = 200;

    public function __construct(private PDO $pdo, private Clientes $clientes)
    {
    }

    public function semana(array $actor, ?int $gestorId = null): array
    {
        $alvo = $this->gestorAlvo($actor, $gestorId);
        $st = $this->pdo->prepare('SELECT id, nome FROM usuarios WHERE id = ?');
        $st->execute([$alvo]);
        $g = $st->fetch();

        if ($g === false) {
            throw new RuntimeException('Pessoa não encontrada.');
        }

        $dias = array_fill_keys(Rotina::DIAS, []);
        $semDia = [];

        foreach ($this->clientesDoGestor($alvo, Clientes::situacoesNaRotina($this->pdo)) as $c) {
            $card = $this->card($c);

            if ($card['dias'] === []) {
                $semDia[] = $card;
                continue;
            }

            foreach ($card['dias'] as $d) {
                $dias[$d][] = $card;
            }
        }

        return ['gestor' => ['id' => (int) $g['id'], 'nome' => (string) $g['nome']], 'dias' => $dias, 'sem_dia' => $semDia];
    }

    public function candidatos(array $actor, string $dia, ?int $gestorId = null): array
    {
        $this->validarDia($dia);
        $alvo = $this->gestorAlvo($actor, $gestorId);
        $todos = array_column(Clientes::situacoesDe($this->pdo), 'id');
        $r = [];

        foreach ($this->clientesDoGestor($alvo, array_values(array_diff($todos, ['desligado']))) as $c) {
            if (in_array($dia, $this->diasDe($c), true)) {
                continue;
            }

            $r[] = ['id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'empresa' => (string) $c['empresa'], 'status' => (string) $c['status'], 'turno' => (string) $c['turno']];
        }

        return $r;
    }

    public function adicionar(array $actor, int $clienteId, string $dia, string $turno): array
    {
        $this->validarDia($dia);
        $this->validarTurno($turno);

        return $this->agir($actor, $clienteId, function (array $c) use ($actor, $clienteId, $dia, $turno): void {
            $dias = $this->diasDe($c);

            if (in_array($dia, $dias, true)) {
                throw new InvalidArgumentException('O cliente já está na ' . $dia . '.');
            }

            $dias[] = $dia;
            $this->gravar($clienteId, $dias, $turno, in_array($c['status'], ['novo', 'inativo'], true) ? 'ativo' : (string) $c['status']);
            $this->evento($clienteId, 'entrou_semana', $dia, '', $actor);
        });
    }

    public function trocar(array $actor, int $clienteId, string $deDia, string $paraDia, string $turno): array
    {
        $this->validarDia($deDia);
        $this->validarDia($paraDia);
        $this->validarTurno($turno);

        return $this->agir($actor, $clienteId, function (array $c) use ($actor, $clienteId, $deDia, $paraDia, $turno): void {
            $dias = $this->diasDe($c);

            if (!in_array($deDia, $dias, true)) {
                throw new InvalidArgumentException('O cliente não está na ' . $deDia . '.');
            }

            if (in_array($paraDia, $dias, true)) {
                throw new InvalidArgumentException('O cliente já está na ' . $paraDia . '.');
            }

            $dias = array_values(array_diff($dias, [$deDia]));
            $dias[] = $paraDia;
            $this->gravar($clienteId, $dias, $turno, (string) $c['status']);
            $this->evento($clienteId, 'trocou_dia', $paraDia, '', $actor);
        });
    }

    /** Só o turno, mantendo os dias (o turno é do cliente e vale para todos os dias dele). Evento trocou_dia sem dia. */
    public function turno(array $actor, int $clienteId, string $turno): array
    {
        $this->validarTurno($turno);

        return $this->agir($actor, $clienteId, function (array $c) use ($actor, $clienteId, $turno): void {
            $nomes = ['manha' => 'manhã', 'tarde' => 'tarde'];

            if ((string) $c['turno'] === $turno) {
                throw new InvalidArgumentException('O cliente já está no turno da ' . $nomes[$turno] . '.');
            }

            $this->gravar($clienteId, $this->diasDe($c), $turno, (string) $c['status']);
            $this->evento($clienteId, 'trocou_dia', '', 'turno: ' . ($nomes[(string) $c['turno']] ?? 'sem turno') . ' → ' . $nomes[$turno], $actor);
        });
    }

    public function tirar(array $actor, int $clienteId, string $dia): void
    {
        $this->validarDia($dia);

        $this->agir($actor, $clienteId, function (array $c) use ($actor, $clienteId, $dia): void {
            $dias = $this->diasDe($c);

            if (!in_array($dia, $dias, true)) {
                throw new InvalidArgumentException('O cliente não está na ' . $dia . '.');
            }

            $this->gravar($clienteId, array_values(array_diff($dias, [$dia])), (string) $c['turno'], (string) $c['status']);
            $this->evento($clienteId, 'tirou_dia', $dia, '', $actor);
        });
    }

    public function saiu(array $actor, int $clienteId, string $motivo): void
    {
        $motivo = trim($motivo);

        if ($motivo === '' || mb_strlen($motivo) > self::MOTIVO_MAX) {
            throw new InvalidArgumentException('Informe o motivo da saída (até ' . self::MOTIVO_MAX . ' caracteres).');
        }

        $this->agir($actor, $clienteId, function (array $c) use ($actor, $clienteId, $motivo): void {
            $this->pdo->prepare("UPDATE clientes SET status = 'inativo', dias = '' WHERE id = ?")->execute([$clienteId]);
            $this->pdo->prepare("DELETE FROM tarefas WHERE cliente_id = ? AND origem_chave IS NOT NULL AND status_id IN (SELECT id FROM status WHERE tipo != 'fechado')")->execute([$clienteId]);
            $this->evento($clienteId, 'saiu', '', $motivo, $actor);
            $this->clientes->notaAdicionar($actor, $clienteId, 'Saiu da carteira em ' . $this->agora()->format('d/m') . ': ' . $motivo . ' · ' . (string) ($actor['nome'] ?? ''));
        });
    }

    /** Saídas desde a data (AAAA-MM-DD, horário de Brasília), mais recentes primeiro. */
    public function saidas(string $desde): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            throw new InvalidArgumentException('Data inválida.');
        }

        $st = $this->pdo->prepare("SELECT e.cliente_id, c.nome, e.motivo, COALESCE(u.nome, '') AS autor, e.criado_em
            FROM cliente_eventos e JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = e.autor_id
            WHERE e.tipo = 'saiu' AND e.criado_em >= ? ORDER BY e.criado_em DESC, e.id DESC");
        $st->execute([$desde]);

        return array_map(static fn (array $r): array => ['cliente_id' => (int) $r['cliente_id']] + $r, $st->fetchAll());
    }

    // ---------- apoio ----------

    private function agir(array $actor, int $clienteId, callable $fn): array
    {
        $c = $this->doGestor($actor, $clienteId);
        $this->pdo->beginTransaction();

        try {
            $fn($c);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->card($this->doGestor($actor, $clienteId));
    }

    private function doGestor(array $actor, int $clienteId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $c = $st->fetch();

        if ($c === false) {
            throw new RuntimeException('Cliente não encontrado.');
        }

        if (($actor['papel'] ?? '') !== 'admin' && (int) $c['gestor_id'] !== (int) $actor['id']) {
            throw new AcessoNegado('Esse cliente é de outro gestor.');
        }

        return $c;
    }

    private function gestorAlvo(array $actor, ?int $gestorId): int
    {
        return ($actor['papel'] ?? '') === 'admin' && $gestorId !== null ? $gestorId : (int) $actor['id'];
    }

    private function clientesDoGestor(int $gestorId, array $situacoes): array
    {
        if ($situacoes === []) {
            return [];
        }

        $st = $this->pdo->prepare('SELECT * FROM clientes WHERE gestor_id = ? AND em_onboarding = 0 AND status IN (' . implode(',', array_fill(0, count($situacoes), '?')) . ') ORDER BY nome COLLATE NOCASE, id');
        $st->execute([$gestorId, ...$situacoes]);

        return $st->fetchAll();
    }

    private function diasDe(array $c): array
    {
        return array_values(array_filter(explode(',', (string) $c['dias']), 'strlen'));
    }

    private function card(array $c): array
    {
        return [
            'id' => (int) $c['id'],
            'nome' => (string) $c['nome'],
            'empresa' => (string) $c['empresa'],
            'turno' => (string) $c['turno'],
            'status' => (string) $c['status'],
            'dias' => $this->diasDe($c),
            'pronto' => trim((string) $c['meta_conta_id']) !== '' || trim((string) $c['google_ads_id']) !== '',
        ];
    }

    private function gravar(int $id, array $dias, string $turno, string $status): void
    {
        $ordenados = array_values(array_filter(Rotina::DIAS, static fn (string $d): bool => in_array($d, $dias, true)));
        $this->pdo->prepare('UPDATE clientes SET dias = ?, turno = ?, status = ? WHERE id = ?')->execute([implode(',', $ordenados), $turno, $status, $id]);
    }

    private function evento(int $clienteId, string $tipo, string $dia, string $motivo, array $actor): void
    {
        $this->pdo->prepare('INSERT INTO cliente_eventos (cliente_id, tipo, dia, motivo, autor_id, criado_em) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$clienteId, $tipo, $dia, $motivo, isset($actor['id']) ? (int) $actor['id'] : null, $this->agora()->format(DATE_ATOM)]);
    }

    private function agora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    private function validarDia(string $dia): void
    {
        if (!in_array($dia, Rotina::DIAS, true)) {
            throw new InvalidArgumentException('O dia "' . $dia . '" não é válido (use segunda a sexta).');
        }
    }

    private function validarTurno(string $turno): void
    {
        if (!in_array($turno, self::TURNOS, true)) {
            throw new InvalidArgumentException('Turno inválido (use manhã ou tarde).');
        }
    }
}
