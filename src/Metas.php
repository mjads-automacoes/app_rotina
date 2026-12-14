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
