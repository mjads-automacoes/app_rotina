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

    private function evento(int $gestorId, ?int $clienteId, string $tipo, string $ref, int $xp, string $motivo, DateTimeImmutable $agora, ?int $autorId): void
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO metas_eventos (gestor_id, cliente_id, tipo, ref, xp, motivo, dia, autor_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$gestorId, $clienteId, $tipo, $ref, $xp, $motivo, $agora->format('Y-m-d'), $autorId, $agora->format('Y-m-d H:i:s')]);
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
