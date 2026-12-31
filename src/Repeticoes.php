<?php

declare(strict_types=1);

/**
 * Tarefas que se repetem no Quadro da Rotina (31/12/2026, pedido do dono): cada gestor programa as proprias, por dia da
 * semana (segunda a sexta) e hora. Rodam junto com as automacoes (Automacoes::tick, a cada minuto).
 */
final class Repeticoes
{
    private const MAXIMO_POR_PESSOA = 50;

    public function __construct(private PDO $pdo, private Tarefas $tarefas, private Auth $auth)
    {
    }

    // ---------- cadastro ----------

    /** As repeticoes de uma pessoa: o gestor so ve as dele; o admin escolhe de quem (sem escolha = as proprias). */
    public function listar(array $actor, ?int $dono, DateTimeImmutable $agora): array
    {
        $st = $this->pdo->prepare($this->base() . ' WHERE r.dono_id = ? ORDER BY r.ativa DESC, r.hora, r.titulo COLLATE NOCASE, r.id');
        $st->execute([$actor['papel'] === 'admin' && $dono !== null && $dono > 0 ? $dono : (int) $actor['id']]);

        return array_map(fn (array $r): array => $this->formatar($r, $agora), $st->fetchAll());
    }

    /** Cria do zero ou a partir de uma tarefa (tarefa_id): titulo, cliente, prioridade, lista e dono vem dela. */
    public function criar(array $actor, array $d, DateTimeImmutable $agora): int
    {
        $admin = $actor['papel'] === 'admin';
        $dono = $admin && (int) ($d['dono_id'] ?? 0) > 0 ? (int) $d['dono_id'] : (int) $actor['id'];
        $tarefa = null;

        if (!empty($d['tarefa_id'])) {
            $tarefa = $this->tarefas->obter($actor, (int) $d['tarefa_id']);

            if ($tarefa['repeticao_id'] !== null) {
                throw new InvalidArgumentException('Essa tarefa já repete.');
            }

            $dono = $admin ? (int) ($tarefa['responsavel_id'] ?? $actor['id']) : (int) $actor['id'];
            $d = ['titulo' => $tarefa['titulo'], 'cliente_id' => $tarefa['cliente_id'], 'prioridade' => $tarefa['prioridade'], 'lista_id' => $tarefa['lista_id']] + $d;
        }

        if ((int) ($this->auth->buscar($dono)['ativo'] ?? 0) !== 1) {
            throw new InvalidArgumentException('Escolha uma pessoa ativa.');
        }

        $qtd = $this->pdo->prepare('SELECT COUNT(*) FROM repeticoes WHERE dono_id = ?');
        $qtd->execute([$dono]);

        if ((int) $qtd->fetchColumn() >= self::MAXIMO_POR_PESSOA) {
            throw new InvalidArgumentException('Limite de ' . self::MAXIMO_POR_PESSOA . ' repetições por pessoa. Exclua uma que não usa mais.');
        }

        $v = $this->validar($d, $dono);
        $this->pdo->prepare('INSERT INTO repeticoes (dono_id, titulo, cliente_id, lista_id, prioridade, dias, hora, ativa, ultima_data, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)')
            ->execute([$dono, $v['titulo'], $v['cliente_id'], $v['lista_id'], $v['prioridade'], $v['dias'], $v['hora'], $this->jaPassou($v, $agora) ? $agora->format('Y-m-d') : null, $actor['id'], date(DATE_ATOM)]);
        $id = (int) $this->pdo->lastInsertId();

        // a propria tarefa vira a da vez (e ganha o simbolo de repeticao), se for do dono
        if ($tarefa !== null && $tarefa['responsavel_id'] === $dono) {
            $this->pdo->prepare('UPDATE tarefas SET repeticao_id = ? WHERE id = ?')->execute([$id, $tarefa['id']]);
        }

        return $id;
    }

    /** Vale para as proximas; as tarefas ja criadas ficam como estao. */
    public function atualizar(array $actor, int $id, array $d, DateTimeImmutable $agora): void
    {
        $r = $this->exigir($actor, $id);
        $v = $this->validar($d + ['titulo' => $r['titulo'], 'cliente_id' => $r['cliente_id'], 'prioridade' => $r['prioridade'], 'lista_id' => $r['lista_id'],
            'dias' => explode(',', (string) $r['dias']), 'hora' => $r['hora']], (int) $r['dono_id'], $r['cliente_id'] === null ? null : (int) $r['cliente_id']);
        $this->pdo->prepare('UPDATE repeticoes SET titulo = ?, cliente_id = ?, lista_id = ?, prioridade = ?, dias = ?, hora = ? WHERE id = ?')
            ->execute([$v['titulo'], $v['cliente_id'], $v['lista_id'], $v['prioridade'], $v['dias'], $v['hora'], $id]);
        $this->pularHoje($v, $id, $agora);
    }

    public function alternar(array $actor, int $id, bool $ativa, DateTimeImmutable $agora): void
    {
        $r = $this->exigir($actor, $id);

        if ($ativa) {
            $this->pularHoje($r, $id, $agora); // antes de ligar: religar depois da hora nao cria a de hoje
        }

        $this->pdo->prepare('UPDATE repeticoes SET ativa = ? WHERE id = ?')->execute([$ativa ? 1 : 0, $id]);
    }

    /** As tarefas ja criadas ficam (so perdem o vinculo). */
    public function excluir(array $actor, int $id): void
    {
        $this->exigir($actor, $id);
        $this->pdo->prepare('DELETE FROM repeticoes WHERE id = ?')->execute([$id]);
    }

    // ---------- execucao ----------

    /** Cria as tarefas da hora; devolve quantas criou. */
    public function tick(DateTimeImmutable $agora): int
    {
        $hoje = $agora->format('Y-m-d');
        $st = $this->pdo->prepare($this->base() . ' WHERE r.ativa = 1 AND r.hora <= ? AND (r.ultima_data IS NULL OR r.ultima_data < ?) ORDER BY r.id');
        $st->execute([$agora->format('H:i'), $hoje]);
        $criadas = 0;

        foreach ($st->fetchAll() as $r) {
            if (!in_array(self::diaDaSemana($agora), explode(',', (string) $r['dias']), true) || $this->aviso($r) !== '') {
                continue;
            }

            // reserva o dia antes de criar: duas rodadas ao mesmo tempo nao fazem duas tarefas
            $reserva = $this->pdo->prepare('UPDATE repeticoes SET ultima_data = ? WHERE id = ? AND ativa = 1 AND (ultima_data IS NULL OR ultima_data < ?)');
            $reserva->execute([$hoje, $r['id'], $hoje]);

            if ($reserva->rowCount() !== 1 || $this->temAberta($r)) {
                continue;
            }

            try {
                $this->tarefas->criar(Nucleo::sistema(), ['titulo' => $r['titulo'], 'cliente_id' => $r['cliente_id'], 'lista_id' => (int) $r['lista_id'], 'prioridade' => (int) $r['prioridade'],
                    'responsavel_id' => (int) $r['dono_id'], 'prazo' => $hoje, 'origem' => 'repeticao', 'repeticao_id' => (int) $r['id']]);
                $criadas++;
            } catch (Throwable $e) {
                $this->pdo->prepare('UPDATE repeticoes SET ultima_data = ? WHERE id = ?')->execute([$r['ultima_data'], $r['id']]);
                error_log('[rotina] repetição #' . $r['id'] . ' falhou: ' . $e->getMessage());
            }
        }

        return $criadas;
    }

    // ---------- apoio ----------

    private function base(): string
    {
        return 'SELECT r.*, c.nome AS cliente_nome, c.status AS cliente_status, c.gestor_id AS cliente_gestor, u.ativo AS dono_ativo, u.papel AS dono_papel
            FROM repeticoes r JOIN usuarios u ON u.id = r.dono_id LEFT JOIN clientes c ON c.id = r.cliente_id';
    }

    /** Por que ela nao cria tarefa agora (vazio = tudo certo). */
    private function aviso(array $r): string
    {
        return match (true) {
            (int) $r['dono_ativo'] !== 1 => 'Parada: a pessoa está desativada.',
            $r['cliente_id'] === null => '',
            in_array($r['cliente_status'], ['inativo', 'desligado'], true) => 'Parada: o cliente não está ativo.',
            $r['dono_papel'] !== 'admin' && (int) $r['cliente_gestor'] !== (int) $r['dono_id'] => 'Parada: o cliente agora é de outro gestor.',
            default => '',
        };
    }

    /** A anterior ainda aberta, ou outra aberta igual (titulo, cliente e responsavel), segura a nova. */
    private function temAberta(array $r): bool
    {
        $st = $this->pdo->prepare("SELECT t.titulo, t.repeticao_id, t.cliente_id FROM tarefas t JOIN status s ON s.id = t.status_id
            WHERE s.tipo != 'fechado' AND (t.repeticao_id = ? OR (t.responsavel_id = ? AND t.cliente_id IS ?))");
        $st->execute([$r['id'], $r['dono_id'], $r['cliente_id']]);

        foreach ($st->fetchAll() as $t) {
            if ((int) $t['repeticao_id'] === (int) $r['id'] || mb_strtolower(trim((string) $t['titulo'])) === mb_strtolower(trim((string) $r['titulo']))) {
                return true;
            }
        }

        return false;
    }

    private function exigir(array $actor, int $id): array
    {
        $st = $this->pdo->prepare('SELECT * FROM repeticoes WHERE id = ?' . ($actor['papel'] === 'admin' ? '' : ' AND dono_id = ' . (int) $actor['id']));
        $st->execute([$id]);
        $r = $st->fetch();

        if ($r === false) {
            throw new RuntimeException('Repetição não encontrada.');
        }

        return $r;
    }

    private static function diaDaSemana(DateTimeImmutable $d): string
    {
        return Rotina::DIAS[(int) $d->format('N') - 1] ?? '';
    }

    private function jaPassou(array $v, DateTimeImmutable $agora): bool
    {
        return in_array(self::diaDaSemana($agora), explode(',', (string) $v['dias']), true) && $agora->format('H:i') >= $v['hora'];
    }

    private function pularHoje(array $v, int $id, DateTimeImmutable $agora): void
    {
        if ($this->jaPassou($v, $agora)) {
            $this->pdo->prepare('UPDATE repeticoes SET ultima_data = ? WHERE id = ?')->execute([$agora->format('Y-m-d'), $id]);
        }
    }

    private function formatar(array $r, DateTimeImmutable $agora): array
    {
        $dias = explode(',', (string) $r['dias']);
        $aviso = $this->aviso($r);
        $proxima = null;

        for ($i = 0; $i <= 7 && $proxima === null && (int) $r['ativa'] === 1 && $aviso === ''; $i++) {
            $d = $agora->modify('+' . $i . ' days');

            if (in_array(self::diaDaSemana($d), $dias, true) && $d->format('Y-m-d') > (string) $r['ultima_data']) {
                $proxima = $d->format('Y-m-d');
            }
        }

        return ['id' => (int) $r['id'], 'dono_id' => (int) $r['dono_id'], 'titulo' => $r['titulo'], 'cliente_id' => $r['cliente_id'] === null ? null : (int) $r['cliente_id'],
            'cliente_nome' => $r['cliente_nome'], 'lista_id' => (int) $r['lista_id'], 'prioridade' => (int) $r['prioridade'], 'dias' => $dias, 'hora' => $r['hora'],
            'ativa' => (int) $r['ativa'] === 1, 'aviso' => $aviso, 'proxima' => $proxima];
    }

    private function validar(array $d, int $dono, ?int $clienteAtual = null): array
    {
        $titulo = trim((string) ($d['titulo'] ?? ''));

        if ($titulo === '' || mb_strlen($titulo) > 200) {
            throw new InvalidArgumentException('Informe o título da tarefa (até 200 caracteres).');
        }

        $pedidos = (array) ($d['dias'] ?? []);
        $dias = array_values(array_intersect(Rotina::DIAS, $pedidos));

        if ($dias === [] || array_diff($pedidos, Rotina::DIAS) !== []) {
            throw new InvalidArgumentException('Escolha pelo menos um dia da semana, de segunda a sexta.');
        }

        $hora = (string) ($d['hora'] ?? '');

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $hora)) {
            throw new InvalidArgumentException('Informe a hora no formato HH:MM.');
        }

        $prioridade = (int) ($d['prioridade'] ?? 3);

        if (!isset(Tarefas::PRIORIDADES[$prioridade])) {
            throw new InvalidArgumentException('Escolha uma prioridade válida (1 a 4).');
        }

        $lista = $this->pdo->prepare('SELECT 1 FROM listas WHERE id = ?');
        $lista->execute([(int) ($d['lista_id'] ?? 0)]);

        if (!$lista->fetchColumn()) {
            throw new InvalidArgumentException('Escolha uma lista válida.');
        }

        $cliente = empty($d['cliente_id']) ? null : (int) $d['cliente_id'];

        if ($cliente !== null && $cliente !== $clienteAtual && ($this->auth->buscar($dono)['papel'] ?? '') !== 'admin') {
            $c = $this->pdo->prepare('SELECT 1 FROM clientes WHERE id = ? AND gestor_id = ?');
            $c->execute([$cliente, $dono]);

            if (!$c->fetchColumn()) {
                throw new InvalidArgumentException('Esse cliente não é de quem vai receber a tarefa.');
            }
        }

        return ['titulo' => $titulo, 'cliente_id' => $cliente, 'lista_id' => (int) $d['lista_id'], 'prioridade' => $prioridade, 'dias' => implode(',', $dias), 'hora' => $hora];
    }
}
