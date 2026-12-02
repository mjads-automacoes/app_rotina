<?php

declare(strict_types=1);

/**
 * Esteiras (mapa do dono, 02/12/2026). "social" = Esteira de Social Media (aba Designer); "video" = Esteira de Video Maker.
 * Cada cliente tem um cartao por esteira, numa coluna, com o responsavel (designer / video maker) e um dia da semana
 * na rotina dele. Social Media: Re-Branding -> A fazer -> Feito -> Alteracao -> Aprovado; o Re-Branding vale so ate a
 * primeira aprovacao. Toda semana, no dia do cliente, o cartao aprovado volta para "A fazer" (novo ciclo).
 */
final class Esteira
{
    public const TIPOS = ['social' => 'Esteira de Social Media', 'video' => 'Esteira de Video Maker'];
    /** aba que libera cada esteira (a pessoa responsavel precisa ter a aba). */
    public const ABA = ['social' => 'designer', 'video' => 'video_maker'];
    private const COLUNAS_PADRAO = [
        'social' => [
            ['id' => 'rebranding', 'nome' => 'Re-Branding', 'cor' => '#9b59b6'],
            ['id' => 'a_fazer', 'nome' => 'A fazer', 'cor' => '#8f99a3'],
            ['id' => 'feito', 'nome' => 'Feito', 'cor' => '#3b82f6'],
            ['id' => 'alteracao', 'nome' => 'Alteração', 'cor' => '#f5a524'],
            ['id' => 'aprovado', 'nome' => 'Aprovado', 'cor' => '#2ecc71'],
        ],
        'video' => [
            ['id' => 'a_agendar', 'nome' => 'A agendar', 'cor' => '#8f99a3'],
            ['id' => 'marcada', 'nome' => 'Gravação marcada', 'cor' => '#3b82f6'],
            ['id' => 'gravado', 'nome' => 'Gravado', 'cor' => '#9b59b6'],
            ['id' => 'edicao', 'nome' => 'Em edição', 'cor' => '#f5a524'],
            ['id' => 'entregue', 'nome' => 'Entregue', 'cor' => '#2ecc71'],
        ],
    ];

    public function __construct(private PDO $pdo, private Clientes $clientes)
    {
    }

    private static function tipo(string $tipo): string
    {
        if (!isset(self::TIPOS[$tipo])) {
            throw new InvalidArgumentException('Esteira inválida.');
        }

        return $tipo;
    }

    public function colunas(string $tipo): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['esteira_colunas:' . self::tipo($tipo)]);
        $salvo = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return is_array($salvo) && $salvo !== [] ? $salvo : self::COLUNAS_PADRAO[$tipo];
    }

    /** Quem pode ser responsavel: pessoas ativas com a aba da esteira liberada. */
    public function pessoas(string $tipo): array
    {
        $aba = self::ABA[self::tipo($tipo)];

        return array_values(array_filter($this->pdo->query('SELECT id, nome, papel, abas FROM usuarios WHERE ativo = 1 ORDER BY nome')->fetchAll(),
            static fn (array $u): bool => in_array($aba, Auth::abasDe($u), true) && ($u['papel'] !== 'admin' || $u['abas'] !== null)));
    }

    /** Cartoes da esteira (com nome do cliente e do responsavel). Responsavel nao-admin ve so os dele. */
    public function cartoes(array $actor, string $tipo, ?int $responsavel = null): array
    {
        $sql = 'SELECT e.*, c.nome AS cliente_nome, c.status AS cliente_status, u.nome AS responsavel_nome FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            LEFT JOIN usuarios u ON u.id = e.responsavel_id WHERE e.tipo = ? AND c.status != \'desligado\'';
        $args = [self::tipo($tipo)];

        if ($actor['papel'] !== 'admin' && !in_array('clientes', Auth::abasDe($actor), true)) {
            $sql .= ' AND e.responsavel_id = ?';
            $args[] = (int) $actor['id'];
        } elseif ($responsavel !== null) {
            $sql .= ' AND e.responsavel_id = ?';
            $args[] = $responsavel;
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY c.nome COLLATE NOCASE');
        $st->execute($args);

        return array_map(static fn (array $e): array => ['id' => (int) $e['id'], 'tipo' => $e['tipo'], 'cliente_id' => (int) $e['cliente_id'], 'cliente_nome' => $e['cliente_nome'],
            'coluna' => $e['coluna'], 'responsavel_id' => $e['responsavel_id'] === null ? null : (int) $e['responsavel_id'], 'responsavel_nome' => $e['responsavel_nome'],
            'dia' => (string) $e['dia'], 'rebranding' => (int) $e['rebranding'] === 1, 'link' => (string) $e['link'], 'observacao' => (string) $e['observacao'],
            'proxima_data' => $e['proxima_data'], 'aprovado_em' => $e['aprovado_em'], 'atualizado_em' => $e['atualizado_em']], $st->fetchAll());
    }

    public function obter(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM esteira WHERE id = ?');
        $st->execute([$id]);
        $e = $st->fetch();

        return $e === false ? null : $e;
    }

    /**
     * Coloca o cliente na esteira (se ainda nao estiver). Cliente novo (onboarding) comeca em Re-Branding na de Social Media.
     * Responsavel: o escolhido ou a pessoa da esteira com menos clientes; dia: o mais vazio dessa pessoa.
     */
    public function adicionar(string $tipo, int $clienteId, bool $novo = false, ?int $responsavel = null): int
    {
        $tipo = self::tipo($tipo);
        $ja = $this->pdo->prepare('SELECT id FROM esteira WHERE tipo = ? AND cliente_id = ?');
        $ja->execute([$tipo, $clienteId]);

        if (($id = $ja->fetchColumn()) !== false) {
            return (int) $id;
        }

        $responsavel ??= $this->menosOcupado($tipo);
        $coluna = $tipo === 'social' ? ($novo ? 'rebranding' : 'a_fazer') : $this->colunas($tipo)[0]['id'];
        $agora = date(DATE_ATOM);
        $this->pdo->prepare('INSERT INTO esteira (tipo, cliente_id, coluna, responsavel_id, dia, rebranding, link, observacao, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, \'\', \'\', ?, ?)')
            ->execute([$tipo, $clienteId, $coluna, $responsavel, $responsavel !== null ? $this->diaMaisVazio($tipo, $responsavel) : '', $tipo === 'social' && $novo ? 1 : 0, $agora, $agora]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Clientes com o entregavel da esteira que ainda nao estao nela (Social Media: "Completo" ou com "Social"; Video: com "Video Maker"). */
    public function faltando(string $tipo): array
    {
        $tipo = self::tipo($tipo);
        $nomes = array_column($this->clientes->entregaveis(), 'nome', 'id');
        $st = $this->pdo->prepare("SELECT c.id, c.nome, c.entregaveis FROM clientes c WHERE c.status NOT IN ('desligado', 'inativo')
            AND NOT EXISTS (SELECT 1 FROM esteira e WHERE e.tipo = ? AND e.cliente_id = c.id) ORDER BY c.nome COLLATE NOCASE");
        $st->execute([$tipo]);

        return array_values(array_filter($st->fetchAll(), static fn (array $c): bool => Onboarding::caminhos((string) ($nomes[$c['entregaveis']] ?? ''))[$tipo] ?? false));
    }

    /** Puxa para a esteira todos os clientes que tem o entregavel (clientes que ja existem entram em "A fazer"). */
    public function puxarPelosEntregaveis(array $actor, string $tipo): int
    {
        self::exigirAdmin($actor);
        $n = 0;

        foreach ($this->faltando($tipo) as $c) {
            $this->adicionar($tipo, (int) $c['id']);
            $n++;
        }

        return $n;
    }

    /** Muda de coluna. Aprovado (Social Media) tira o Re-Branding e guarda a data. Quem pode: admin ou o responsavel. */
    public function mover(array $actor, int $id, string $coluna): void
    {
        $e = $this->podeMexer($actor, $id);

        if (!in_array($coluna, array_column($this->colunas($e['tipo']), 'id'), true)) {
            throw new InvalidArgumentException('Coluna inválida.');
        }

        $aprovado = $e['tipo'] === 'social' && $coluna === 'aprovado';
        $this->pdo->prepare('UPDATE esteira SET coluna = ?, rebranding = CASE WHEN ? THEN 0 ELSE rebranding END, aprovado_em = CASE WHEN ? THEN ? ELSE aprovado_em END, atualizado_em = ? WHERE id = ?')
            ->execute([$coluna, $aprovado ? 1 : 0, $aprovado ? 1 : 0, date(DATE_ATOM), date(DATE_ATOM), $id]);
    }

    /** Edita responsavel, dia, link e observacao. Trocar o responsavel sem escolher dia leva ao dia mais vazio dele. */
    public function editar(array $actor, int $id, array $d): void
    {
        $e = $this->podeMexer($actor, $id);
        $responsavel = $e['responsavel_id'] === null ? null : (int) $e['responsavel_id'];
        $dia = (string) $e['dia'];

        if (array_key_exists('responsavel_id', $d) && $actor['papel'] === 'admin') {
            $novo = (int) $d['responsavel_id'] > 0 ? (int) $d['responsavel_id'] : null;

            if ($novo !== null && !in_array($novo, array_map('intval', array_column($this->pessoas($e['tipo']), 'id')), true)) {
                throw new InvalidArgumentException('Essa pessoa não tem a aba desta esteira liberada.');
            }

            if ($novo !== $responsavel) {
                $responsavel = $novo;
                $dia = $novo !== null && !isset($d['dia']) ? $this->diaMaisVazio($e['tipo'], $novo) : $dia;
            }
        }

        if (isset($d['dia'])) {
            $dia = in_array($d['dia'], Rotina::DIAS, true) ? (string) $d['dia'] : '';
        }

        $link = array_key_exists('link', $d) ? trim((string) $d['link']) : (string) $e['link'];

        if ($link !== '' && !preg_match('#^https?://#i', $link)) {
            throw new InvalidArgumentException('O link precisa começar com http:// ou https://');
        }

        $obs = array_key_exists('observacao', $d) ? mb_substr(trim((string) $d['observacao']), 0, 2000) : (string) $e['observacao'];
        $this->pdo->prepare('UPDATE esteira SET responsavel_id = ?, dia = ?, link = ?, observacao = ?, atualizado_em = ? WHERE id = ?')
            ->execute([$responsavel, $dia, mb_substr($link, 0, 500), $obs, date(DATE_ATOM), $id]);
    }

    public function remover(array $actor, int $id): void
    {
        self::exigirAdmin($actor);
        $this->pdo->prepare('DELETE FROM esteira WHERE id = ?')->execute([$id]);
    }

    /** Novo ciclo semanal (Social Media): no dia do cliente, o cartao aprovado antes de hoje volta para "A fazer". */
    public function novoCiclo(DateTimeImmutable $agora): int
    {
        $n = (int) $agora->format('N');

        if ($n > 5) {
            return 0;
        }

        $st = $this->pdo->prepare("UPDATE esteira SET coluna = 'a_fazer', atualizado_em = ? WHERE tipo = 'social' AND coluna = 'aprovado' AND dia = ? AND (aprovado_em IS NULL OR substr(aprovado_em, 1, 10) < ?)");
        $st->execute([date(DATE_ATOM), Rotina::DIAS[$n - 1], $agora->format('Y-m-d')]);

        return $st->rowCount();
    }

    private function podeMexer(array $actor, int $id): array
    {
        $e = $this->obter($id);

        if ($e === null) {
            throw new RuntimeException('Cartão não encontrado.');
        }

        if ($actor['papel'] !== 'admin' && (int) $e['responsavel_id'] !== (int) $actor['id'] && !in_array('clientes', Auth::abasDe($actor), true)) {
            throw new AcessoNegado('Este cliente é de outra pessoa da esteira.');
        }

        return $e;
    }

    private function menosOcupado(string $tipo): ?int
    {
        $pessoas = array_map('intval', array_column($this->pessoas($tipo), 'id'));

        if ($pessoas === []) {
            return null;
        }

        $st = $this->pdo->prepare('SELECT responsavel_id, COUNT(*) FROM esteira WHERE tipo = ? AND responsavel_id IS NOT NULL GROUP BY responsavel_id');
        $st->execute([$tipo]);
        $conta = array_fill_keys($pessoas, 0);

        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$p, $q]) {
            if (isset($conta[(int) $p])) {
                $conta[(int) $p] = (int) $q;
            }
        }

        return (int) array_keys($conta, min($conta), true)[0];
    }

    private function diaMaisVazio(string $tipo, int $responsavel): string
    {
        $st = $this->pdo->prepare('SELECT dia, COUNT(*) FROM esteira WHERE tipo = ? AND responsavel_id = ? AND dia != \'\' GROUP BY dia');
        $st->execute([$tipo, $responsavel]);
        $conta = array_fill_keys(Rotina::DIAS, 0);

        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$d, $q]) {
            if (isset($conta[$d])) {
                $conta[$d] = (int) $q;
            }
        }

        return (string) array_keys($conta, min($conta), true)[0];
    }

    private static function exigirAdmin(array $actor): void
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador faz isso.');
        }
    }
}
