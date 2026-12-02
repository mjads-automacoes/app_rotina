<?php

declare(strict_types=1);

final class Listas
{
    public const TIPOS = ['aberto', 'andamento', 'fechado'];

    public function __construct(private PDO $pdo)
    {
    }

    /** Todas as listas, cada uma com seus status em ordem. */
    public function listar(): array
    {
        $listas = $this->pdo->query('SELECT id, nome, cor FROM listas ORDER BY id')->fetchAll();
        $status = $this->pdo->query('SELECT * FROM status ORDER BY lista_id, ordem')->fetchAll();

        foreach ($listas as &$l) {
            $l['id'] = (int) $l['id'];
            $l['status'] = [];

            foreach ($status as $s) {
                if ((int) $s['lista_id'] === $l['id']) {
                    $l['status'][] = ['id' => (int) $s['id'], 'nome' => $s['nome'], 'cor' => $s['cor'], 'tipo' => $s['tipo'], 'ordem' => (int) $s['ordem'], 'so_com_tarefas' => (int) ($s['so_com_tarefas'] ?? 0) === 1];
                }
            }
        }

        return $listas;
    }

    /**
     * Colunas da Rotina iguais as da lista "Rotina" no ClickUp (pedido do dono 02/12/2026), na mesma ordem. So "A fazer" e
     * do tipo aberto (e onde a tarefa nova nasce) e so "Concluido" e fechado; as outras sao fases (andamento).
     */
    public const PIPELINE_CLICKUP = [
        ['Cliente novo', '#1090e0', 'andamento'], ['Clientes ativos', '#30a46c', 'andamento'], ['Clientes sem resposta', '#4466ff', 'andamento'],
        ['Clientes em churn', '#e5484d', 'andamento'], ['Kickoff pendente', '#ffc53d', 'andamento'], ['Resolver acessos', '#ffc53d', 'andamento'],
        ['Alinhamento mensal', '#ffc53d', 'andamento'], ['Rotina gestor', '#30a46c', 'andamento'], ['A fazer', '#e5484d', 'aberto'],
        ['Em execução', '#ab4aba', 'andamento'], ['Gravações', '#ffc53d', 'andamento'], ['Solicitar criativo', '#e5484d', 'andamento'],
        ['Alteração criativo', '#e16b16', 'andamento'], ['Rever task - criativo', '#656f7d', 'andamento'], ['Criativos prontos', '#30a46c', 'andamento'],
        ['Aguardando cliente', '#e16b16', 'andamento'], ['Cliente encerrado', '#ff0000', 'andamento'], ['Concluído', '#008844', 'fechado'],
    ];

    /**
     * Salva as colunas (nome, cor, tipo, ordem) em TODAS as listas de uma vez, para o quadro juntar sem repetir.
     * Cada item: nome_antigo (vazio = nova), nome, cor, tipo. Coluna que sai so pode sair se nao tiver tarefa.
     */
    public function salvarPipeline(array $actor, array $colunas): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador edita as colunas.');
        }

        $limpas = [];
        $vistos = [];

        foreach (array_slice($colunas, 0, 40) as $c) {
            $nome = trim((string) ($c['nome'] ?? ''));
            $tipo = (string) ($c['tipo'] ?? 'andamento');
            $cor = strtolower(trim((string) ($c['cor'] ?? '#94a3b8')));

            if ($nome === '' || mb_strlen($nome) > 40 || !in_array($tipo, self::TIPOS, true)) {
                throw new InvalidArgumentException('Cada coluna precisa de nome (até 40 letras) e tipo.');
            }

            if (isset($vistos[mb_strtolower($nome)])) {
                throw new InvalidArgumentException('Há duas colunas chamadas "' . $nome . '".');
            }

            $vistos[mb_strtolower($nome)] = true;
            $limpas[] = ['antigo' => mb_strtolower(trim((string) ($c['nome_antigo'] ?? ''))), 'nome' => $nome, 'tipo' => $tipo, 'cor' => preg_match('/^#[0-9a-f]{6}$/', $cor) ? $cor : '#94a3b8',
                'so_com_tarefas' => !empty($c['so_com_tarefas']) && $c['so_com_tarefas'] !== '0' ? 1 : 0];
        }

        $tipos = array_column($limpas, 'tipo');

        if (!in_array('aberto', $tipos, true) || !in_array('fechado', $tipos, true)) {
            throw new InvalidArgumentException('Precisa de pelo menos uma coluna do tipo "a fazer" e uma do tipo "concluído".');
        }

        $this->pdo->beginTransaction();

        try {
            foreach ($this->listar() as $l) {
                self::aplicarPipeline($this->pdo, (int) $l['id'], $limpas);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->listar();
    }

    /** Aplica as colunas numa lista: renomeia/recolore as que existem (pelo nome antigo ou atual), cria as novas, tira as que sairam. */
    public static function aplicarPipeline(PDO $pdo, int $listaId, array $colunas): void
    {
        $st = $pdo->prepare('SELECT id, nome FROM status WHERE lista_id = ?');
        $st->execute([$listaId]);
        $existentes = [];

        foreach ($st->fetchAll() as $s) {
            $existentes[mb_strtolower((string) $s['nome'])] = (int) $s['id'];
        }

        $usados = [];

        foreach ($colunas as $i => $c) {
            $id = $existentes[$c['antigo'] ?? ''] ?? $existentes[mb_strtolower($c['nome'])] ?? null;

            if ($id !== null && !in_array($id, $usados, true)) {
                $pdo->prepare('UPDATE status SET nome = ?, cor = ?, tipo = ?, ordem = ? WHERE id = ?')->execute([$c['nome'], $c['cor'], $c['tipo'], $i + 1, $id]);
            } else {
                $pdo->prepare('INSERT INTO status (lista_id, nome, cor, tipo, ordem) VALUES (?, ?, ?, ?, ?)')->execute([$listaId, $c['nome'], $c['cor'], $c['tipo'], $i + 1]);
                $id = (int) $pdo->lastInsertId();
            }

            // "so aparece com tarefas" (v28): so quando vem na edicao (a v27 roda antes da coluna existir)
            if (array_key_exists('so_com_tarefas', $c)) {
                $pdo->prepare('UPDATE status SET so_com_tarefas = ? WHERE id = ?')->execute([$c['so_com_tarefas'], $id]);
            }

            $usados[] = $id;
        }

        foreach (array_diff(array_values($existentes), $usados) as $sai) {
            $n = $pdo->prepare('SELECT COUNT(*) FROM tarefas WHERE status_id = ?');
            $n->execute([$sai]);

            if ((int) $n->fetchColumn() > 0) {
                $nome = $pdo->query('SELECT nome FROM status WHERE id = ' . (int) $sai)->fetchColumn();
                throw new InvalidArgumentException('A coluna "' . $nome . '" tem tarefas: mova-as antes de tirar a coluna.');
            }

            $pdo->prepare('DELETE FROM status WHERE id = ?')->execute([$sai]);
        }
    }

    public function obter(int $id): ?array
    {
        foreach ($this->listar() as $l) {
            if ($l['id'] === $id) {
                return $l;
            }
        }

        return null;
    }

    /** @param array<int, array{nome:string,tipo:string,cor?:string}> $status */
    public function criar(array $actor, string $nome, array $status): int
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador gerencia as listas.');
        }

        $nome = trim($nome);

        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new InvalidArgumentException('Informe o nome da lista (até 80 caracteres).');
        }

        $nomes = [];

        foreach ($status as $s) {
            if (trim((string) ($s['nome'] ?? '')) === '' || !in_array($s['tipo'] ?? '', self::TIPOS, true)) {
                throw new InvalidArgumentException('Cada status precisa de nome e tipo (aberto, andamento ou fechado).');
            }

            $nomes[] = $s['tipo'];
        }

        if (!in_array('fechado', $nomes, true) || !in_array('aberto', $nomes, true)) {
            throw new InvalidArgumentException('A lista precisa ter ao menos um status do tipo aberto e um do tipo fechado.');
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('INSERT INTO listas (nome, cor, criado_em) VALUES (?, ?, ?)')->execute([$nome, '#7c5cff', date(DATE_ATOM)]);
            $id = (int) $this->pdo->lastInsertId();
            $ins = $this->pdo->prepare('INSERT INTO status (lista_id, nome, cor, tipo, ordem) VALUES (?, ?, ?, ?, ?)');
            $cores = ['aberto' => '#94a3b8', 'andamento' => '#3b82f6', 'fechado' => '#22c55e'];

            foreach (array_values($status) as $i => $s) {
                $cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($s['cor'] ?? '')) ? $s['cor'] : $cores[$s['tipo']];
                $ins->execute([$id, trim((string) $s['nome']), $cor, $s['tipo'], $i + 1]);
            }

            $this->pdo->commit();

            return $id;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
