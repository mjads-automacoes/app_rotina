<?php

declare(strict_types=1);

/**
 * Painel da operacao na Visao geral (pedido do dono 24/12/2026). So leitura: conta o que ja esta gravado, sem tabela nova.
 * $gestorId null = todos. "Agora" = situacao atual, sem cliente desligado. Social sai so da esteira (os pedidos de social repetem os posts).
 */
final class Painel
{
    /** Agentes do quadro "Operacao dos agentes" (social tem o quadro proprio). */
    public const AGENTES = ['criativos' => 'Criativos', 'dev_sites' => 'Sites', 'gestor_trafego' => 'Tráfego'];
    private const LISTA_MAX = 30;
    private const LEITURA_DIAS = 7;
    /** Gestor do pedido: o do cliente; pedido sem cliente vale para quem pediu. */
    private const GESTOR_PEDIDO = '(CASE WHEN p.cliente_id IS NULL THEN p.solicitante_id ELSE c.gestor_id END)';

    public function __construct(private PDO $pdo, private Esteira $esteira, private Sites $sites, private PerfilGoogle $google, private PerfilInstagram $instagram)
    {
    }

    public function clientes(string $mes, ?int $gestorId, DateTimeImmutable $agora): array
    {
        $novos = [];
        $st = $this->pdo->query("SELECT m.valor, c.gestor_id FROM meta m JOIN clientes c ON c.id = CAST(substr(m.chave, 12) AS INTEGER) WHERE m.chave LIKE 'onboarding:%'");
        foreach ($st->fetchAll() as $l) {
            $feito = (string) (json_decode((string) $l['valor'], true)['feito_em'] ?? '');
            if ($feito !== '' && self::vale($gestorId, $l['gestor_id'])) {
                $m = substr(self::diaSp($feito), 0, 7);
                $novos[$m] = ($novos[$m] ?? 0) + 1;
            }
        }

        $churns = $semMotivo = [];
        foreach ($this->linhas("SELECT mes, estado, COUNT(*) AS n FROM metas_churn WHERE cliente_id IN (SELECT id FROM clientes) AND estado IN ('pendente', 'comercial', 'operacao')", 'gestor_id', $gestorId, 'GROUP BY mes, estado') as $l) {
            $churns[$l['mes']] = ($churns[$l['mes']] ?? 0) + (int) $l['n'];
            if ($l['estado'] === 'pendente') {
                $semMotivo[$l['mes']] = (int) $l['n'];
            }
        }

        // o churn so e registrado desde a primeira foto da carteira: antes disso nao ha dado (e nao zero)
        $desde = (string) $this->pdo->query('SELECT MIN(data) FROM metas_carteira')->fetchColumn();
        $desde = $desde === '' ? null : substr($desde, 0, 7);
        $meses = [];
        $m = $agora->modify('first day of this month')->modify('-5 months');
        for ($i = 0; $desde !== null && $i < 6; $i++, $m = $m->modify('+1 month')) {
            $k = $m->format('Y-m');
            if ($k >= $desde) {
                $meses[] = ['mes' => $k, 'novos' => $novos[$k] ?? 0, 'churns' => $churns[$k] ?? 0];
            }
        }

        return ['ativos' => count($this->ativos($gestorId)), 'novos' => $novos[$mes] ?? 0, 'churns' => $churns[$mes] ?? 0,
            'churns_sem_motivo' => $semMotivo[$mes] ?? 0, 'meses' => $meses, 'desde' => $desde];
    }

    /** Primeiro mes que da para escolher no filtro: o da primeira foto da carteira, onboarding feito ou entrega. */
    public function primeiroMes(): ?string
    {
        $dias = [(string) $this->pdo->query('SELECT MIN(data) FROM metas_carteira')->fetchColumn(),
            self::diaSp((string) $this->pdo->query("SELECT MIN(criado_em) FROM pedido_eventos WHERE tipo = 'entrega'")->fetchColumn())];
        foreach ($this->pdo->query("SELECT valor FROM meta WHERE chave LIKE 'onboarding:%'")->fetchAll(PDO::FETCH_COLUMN) as $v) {
            $dias[] = self::diaSp((string) (json_decode((string) $v, true)['feito_em'] ?? ''));
        }
        $meses = array_map(static fn (string $d): string => substr($d, 0, 7), array_filter($dias, static fn (string $d): bool => preg_match('/^20\d\d-\d\d-\d\d/', $d) === 1));

        return $meses === [] ? null : min($meses);
    }

    /** Quem entrou e quem saiu no mes, com nome. O motivo do churn (categoria e observacao) so vem quando pedido (tela: so administrador). */
    public function movimento(string $mes, ?int $gestorId, bool $comMotivo): array
    {
        $novos = [];
        $st = $this->pdo->query("SELECT m.valor, c.id, c.nome, c.gestor_id, u.nome AS gestor FROM meta m JOIN clientes c ON c.id = CAST(substr(m.chave, 12) AS INTEGER)
            LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE m.chave LIKE 'onboarding:%'");
        foreach ($st->fetchAll() as $l) {
            $feito = (string) (json_decode((string) $l['valor'], true)['feito_em'] ?? '');
            if ($feito !== '' && self::vale($gestorId, $l['gestor_id']) && str_starts_with(self::diaSp($feito), $mes)) {
                $novos[] = ['cliente_id' => (int) $l['id'], 'nome' => (string) $l['nome'], 'gestor_id' => $l['gestor_id'] === null ? null : (int) $l['gestor_id'], 'gestor' => (string) $l['gestor'], 'dia' => self::diaSp($feito)];
            }
        }
        usort($novos, static fn (array $a, array $b): int => [$b['dia'], $a['nome']] <=> [$a['dia'], $b['nome']]);
        $motivos = ['pendente' => 'Sem motivo', 'comercial' => 'Comercial', 'operacao' => 'Operação'];
        $churns = array_map(static fn (array $h): array => ['cliente_id' => (int) $h['cliente_id'], 'nome' => (string) $h['nome'], 'gestor_id' => $h['gestor_atual'] === null ? null : (int) $h['gestor_atual'], // o link segue o gestor de hoje; o nome, o da epoca
            'gestor' => (string) $h['gestor'], 'dia' => (string) $h['desde'], 'motivo' => $comMotivo ? $motivos[$h['estado']] : '', 'observacao' => $comMotivo ? (string) $h['observacao'] : ''],
            $this->linhas("SELECT h.*, c.nome, c.gestor_id AS gestor_atual, u.nome AS gestor FROM metas_churn h JOIN clientes c ON c.id = h.cliente_id LEFT JOIN usuarios u ON u.id = h.gestor_id
                WHERE h.estado IN ('pendente', 'comercial', 'operacao') AND h.mes = " . $this->pdo->quote($mes), 'h.gestor_id', $gestorId, 'ORDER BY h.desde DESC, c.nome'));

        return ['novos' => $novos, 'churns' => $churns];
    }

    public function atencao(?int $gestorId, DateTimeImmutable $agora): array
    {
        $hoje = $agora->format('Y-m-d');
        $limite = $agora->modify('-' . self::LEITURA_DIAS . ' days')->format('Y-m-d');
        $st = $this->pdo->prepare('SELECT cliente_id, data, nivel FROM analises WHERE data >= ? AND data <= ? ORDER BY data DESC, id DESC');
        $st->execute([$agora->modify('-90 days')->format('Y-m-d'), $hoje]);
        $analises = [];
        foreach ($st->fetchAll() as $a) {
            $analises[(int) $a['cliente_id']][] = $a;
        }

        $cores = ['vermelho' => 0, 'amarelo' => 0, 'verde' => 0, 'sem_leitura' => 0];
        $lista = [];
        foreach ($this->ativos($gestorId) as $c) {
            $dele = $analises[(int) $c['id']] ?? [];
            $nivel = $dele !== [] && $dele[0]['data'] >= $limite && $dele[0]['nivel'] !== 'cinza' ? $dele[0]['nivel'] : 'sem_leitura';
            $cores[$nivel]++;
            $dias = null;
            if ($nivel === 'vermelho') {
                $desde = $hoje;
                foreach ($dele as $a) { // da mais nova para a mais velha, enquanto for vermelha
                    if ($a['nivel'] !== 'vermelho') {
                        break;
                    }
                    $desde = $a['data'];
                }
                $dias = self::dias($desde, $hoje);
            }
            if ($c['status'] === 'alerta' || $nivel === 'vermelho') {
                $lista[] = ['cliente_id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'gestor_id' => $c['gestor_id'] === null ? null : (int) $c['gestor_id'],
                    'gestor' => (string) ($c['gestor'] ?? ''), 'motivo' => $c['status'] === 'alerta' ? 'alerta' : 'vermelho', 'dias' => $dias];
            }
        }
        usort($lista, static fn (array $a, array $b): int => [$a['motivo'], -($a['dias'] ?? -1), $a['nome']] <=> [$b['motivo'], -($b['dias'] ?? -1), $b['nome']]);

        return ['total' => count($lista), 'semaforo' => $cores, 'lista' => $lista];
    }

    public function agentes(string $mes, ?int $gestorId): array
    {
        $r = array_fill_keys(array_keys(self::AGENTES), ['entregas' => 0, 'fila' => 0, 'produzindo' => 0, 'esperando' => 0]);
        foreach ($this->primeirasEntregas($gestorId) as $e) {
            if (isset($r[$e['agente']]) && str_starts_with($e['dia'], $mes)) {
                $r[$e['agente']]['entregas']++;
            }
        }
        $grupo = ['a_fazer' => 'fila', 'fazendo' => 'produzindo', 'ajuste' => 'produzindo', 'falta_informacao' => 'esperando', 'para_aprovacao' => 'esperando'];
        foreach ($this->pedidosAbertos($gestorId) as $p) {
            if (isset($r[$p['agente']])) {
                $r[$p['agente']][$grupo[$p['status']]]++;
            }
        }

        return $r;
    }

    /** Pedidos de criativos entregues por semana do mes (a primeira e a ultima podem ser parciais; semana que ainda nao comecou fica de fora). */
    public function criativos(string $mes, ?int $gestorId, DateTimeImmutable $agora): array
    {
        $semanas = [];
        $ate = min((new DateTimeImmutable($mes . '-01'))->format('Y-m-t'), $agora->format('Y-m-d'));
        for ($d = new DateTimeImmutable($mes . '-01'); $d->format('Y-m-d') <= $ate; $d = $d->modify('next monday')) {
            $semanas[] = ['semana' => $d->format('Y-m-d'), 'imagem' => 0, 'video' => 0];
        }
        foreach ($this->primeirasEntregas($gestorId) as $e) {
            if ($e['agente'] !== 'criativos' || !str_starts_with($e['dia'], $mes)) {
                continue;
            }
            for ($i = count($semanas) - 1; $i >= 0; $i--) {
                if ($e['dia'] >= $semanas[$i]['semana']) {
                    $semanas[$i][$e['tipo'] === 'video' ? 'video' : 'imagem']++;
                    break;
                }
            }
        }

        return $semanas;
    }

    public function social(string $mes, ?int $gestorId): array
    {
        $totais = [];
        foreach ($this->cartoesSociais($gestorId) as $c) {
            $totais[$c['coluna']] = ($totais[$c['coluna']] ?? 0) + 1;
        }
        $etapas = [];
        foreach ($this->esteira->colunas('social') as $c) {
            if ($c['id'] !== 'cancelado') {
                $etapas[] = ['id' => $c['id'], 'nome' => $c['nome'], 'total' => $totais[$c['id']] ?? 0];
            }
        }
        $l = $this->linhas('SELECT AVG(p.nota) AS media, COUNT(p.nota) AS n FROM pesquisas_social p JOIN clientes c ON c.id = p.cliente_id
            WHERE p.respondida_em IS NOT NULL AND p.nota IS NOT NULL AND p.mes = ' . $this->pdo->quote($mes), 'c.gestor_id', $gestorId)[0];

        return ['etapas' => $etapas, 'nota' => (int) $l['n'] > 0 ? round((float) $l['media'], 1) : null, 'respostas' => (int) $l['n']];
    }

    /** O que esta parado, por quem resolve. O texto do motivo do churn nunca sai daqui. */
    public function pendencias(?int $gestorId, DateTimeImmutable $agora): array
    {
        $hoje = $agora->format('Y-m-d');
        $g = ['gestores' => [], 'social' => [], 'escritorio' => [], 'diretoria' => []];
        $item = static function (string $texto, string $cliente, mixed $idGestor, ?string $gestor, ?string $prazo, string $parado, string $aba, string $link, int $qtd = 1) use ($hoje): array {
            $vencida = $prazo !== null && $prazo !== '' && substr($prazo, 0, 10) < $hoje;

            return ['texto' => $texto, 'cliente' => $cliente, 'gestor_id' => $idGestor === null ? null : (int) $idGestor, 'gestor' => (string) $gestor,
                'dias' => self::dias($vencida ? substr((string) $prazo, 0, 10) : self::diaSp($parado), $hoje), 'vencida' => $vencida, 'aba' => $aba, 'link' => $link, 'qtd' => $qtd];
        };

        $desligados = array_flip($this->pdo->query("SELECT id FROM clientes WHERE status = 'desligado'")->fetchAll(PDO::FETCH_COLUMN));
        $comSite = [];
        foreach ([['sites', 'Site', $this->sites, ['confirmar', 'falta_dado', 'previa', 'aprovado']],
            ['google', 'Perfil Google', $this->google, ['falta_acesso', 'proposta']], ['instagram', 'Perfil Instagram', $this->instagram, ['falta_acesso', 'proposta']]] as [$aba, $nome, $esteira, $colunas]) {
            foreach ($esteira->cartoes(['papel' => 'admin'], false, $agora) as $c) {
                if (!in_array($c['coluna'], $colunas, true) || isset($desligados[$c['cliente_id']]) || !self::vale($gestorId, $c['gestor_id'])) {
                    continue;
                }
                if ($aba === 'sites') {
                    $comSite[$c['cliente_id']] = true;
                }
                $g['gestores'][] = $item($nome . ': ' . $c['etapa'], (string) $c['cliente_nome'], $c['gestor_id'], $c['gestor_nome'], $c['prazo_atual'], self::entrouNaEtapa($c), $aba, '/' . $aba);
            }
        }

        $nomes = ['falta_informacao' => 'falta informação', 'para_aprovacao' => 'para aprovação', 'a_fazer' => 'na fila', 'fazendo' => 'produzindo', 'ajuste' => 'em ajuste'];
        foreach ($this->pedidosAbertos($gestorId) as $p) {
            $esperando = in_array($p['status'], ['falta_informacao', 'para_aprovacao'], true);
            if ($p['agente'] === 'social_media' || ($p['agente'] === 'dev_sites' && isset($comSite[(int) $p['cliente_id']])) || (!$esperando && substr((string) $p['prazo'], 0, 10) >= $hoje)) {
                continue;
            }
            $g[$esperando ? 'gestores' : 'escritorio'][] = $item(sprintf('PED-%06d', $p['id']) . ' · ' . (self::AGENTES[$p['agente']] ?? $p['agente']) . ': ' . $nomes[$p['status']],
                (string) $p['cliente'], $p['gestor_id'], $p['gestor'], (string) $p['prazo'], (string) $p['atualizado_em'], 'agentes', '/agentes/' . $p['id']);
        }

        // uma linha por pessoa: as tarefas ja aparecem uma a uma em "Equipe hoje" e tomariam a lista toda
        $sql = "SELECT COUNT(*) AS n, MIN(t.prazo) AS prazo, t.responsavel_id, u.nome AS gestor FROM tarefas t JOIN status s ON s.id = t.status_id
            JOIN usuarios u ON u.id = t.responsavel_id LEFT JOIN clientes c ON c.id = t.cliente_id
            WHERE s.tipo != 'fechado' AND u.ativo = 1 AND u.papel != 'admin' AND (c.status IS NULL OR c.status != 'desligado') AND t.prazo < " . $this->pdo->quote($hoje);
        foreach ($this->linhas($sql, 't.responsavel_id', $gestorId, 'GROUP BY t.responsavel_id') as $t) {
            $g['gestores'][] = $item($t['n'] . ((int) $t['n'] === 1 ? ' tarefa atrasada' : ' tarefas atrasadas'), '', $t['responsavel_id'], $t['gestor'], (string) $t['prazo'], (string) $t['prazo'], 'rotina', '/?gestor=' . (int) $t['responsavel_id'], (int) $t['n']);
        }

        // post de semana passada ainda parado = vencido
        $segunda = Esteira::semanaDe($agora);
        $etapas = array_column($this->esteira->colunas('social'), 'nome', 'id');
        foreach ($this->cartoesSociais($gestorId) as $c) {
            if (in_array($c['coluna'], ['aprovacao', 'falta_dado'], true)) {
                $semana = (string) ($c['semana'] ?? '');
                $fim = $semana !== '' && $semana < $segunda ? (new DateTimeImmutable($semana))->modify('+6 days')->format('Y-m-d') : null;
                $g['social'][] = $item('Post: ' . ($etapas[$c['coluna']] ?? $c['coluna']), (string) $c['nome'], $c['gestor_id'], $c['gestor'], $fim, (string) ($c['etapa_em'] ?? $c['atualizado_em']), 'designer', '/esteira?tipo=social');
            }
        }

        foreach ($this->linhas("SELECT h.desde, h.gestor_id, u.nome AS gestor, c.nome AS cliente FROM metas_churn h JOIN clientes c ON c.id = h.cliente_id
            LEFT JOIN usuarios u ON u.id = h.gestor_id WHERE h.estado = 'pendente'", 'h.gestor_id', $gestorId) as $h) {
            $g['diretoria'][] = $item('Churn sem motivo', (string) $h['cliente'], $h['gestor_id'], $h['gestor'], null, (string) $h['desde'], 'metas', '/metas');
        }

        $nomesGrupo = ['gestores' => 'Gestores', 'social' => 'Social (Pablo)', 'escritorio' => 'Escritório', 'diretoria' => 'Diretoria'];
        $r = ['total' => 0, 'vencidas' => 0, 'grupos' => []];
        foreach ($g as $id => $itens) {
            usort($itens, static fn (array $a, array $b): int => [$b['vencida'], $b['dias'], $a['cliente'], $a['texto']] <=> [$a['vencida'], $a['dias'], $b['cliente'], $b['texto']]);
            $total = array_sum(array_column($itens, 'qtd'));
            $vencidas = array_sum(array_column(array_filter($itens, static fn (array $i): bool => $i['vencida']), 'qtd'));
            $r['total'] += $total;
            $r['vencidas'] += $vencidas;
            $r['grupos'][] = ['id' => $id, 'nome' => $nomesGrupo[$id], 'total' => $total, 'vencidas' => $vencidas, 'itens' => array_slice($itens, 0, self::LISTA_MAX)];
        }

        return $r;
    }

    /** Gestores para o filtro: ativos, nao administradores, com pelo menos um cliente. */
    public function gestores(): array
    {
        return $this->pdo->query("SELECT u.id, u.nome FROM usuarios u WHERE u.ativo = 1 AND u.papel != 'admin' AND EXISTS (SELECT 1 FROM clientes c WHERE c.gestor_id = u.id) ORDER BY u.nome COLLATE NOCASE")->fetchAll();
    }

    /** Clientes em situacao que entra na rotina, menos churn e quem ainda esta (ou voltou) no onboarding. */
    private function ativos(?int $gestorId): array
    {
        $sit = array_values(array_diff(Clientes::situacoesNaRotina($this->pdo), ['churn'])) ?: ['-'];

        return $this->linhas('SELECT c.id, c.nome, c.status, c.gestor_id, u.nome AS gestor FROM clientes c LEFT JOIN usuarios u ON u.id = c.gestor_id
            WHERE c.em_onboarding = 0 AND c.status IN (' . implode(', ', array_map(fn (string $s): string => $this->pdo->quote($s), $sit)) . ')', 'c.gestor_id', $gestorId);
    }

    private function pedidosAbertos(?int $gestorId): array
    {
        return $this->linhas('SELECT p.id, p.agente, p.status, p.prazo, p.cliente_id, p.atualizado_em, COALESCE(c.nome, p.cliente_nome) AS cliente, u.nome AS gestor, ' . self::GESTOR_PEDIDO . ' AS gestor_id
            FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id LEFT JOIN usuarios u ON u.id = ' . self::GESTOR_PEDIDO . "
            WHERE p.status NOT IN ('concluido', 'cancelado') AND (c.status IS NULL OR c.status != 'desligado')", self::GESTOR_PEDIDO, $gestorId);
    }

    /** Uma linha por pedido entregue, com o dia (em Sao Paulo) da primeira entrega. */
    private function primeirasEntregas(?int $gestorId): array
    {
        $l = $this->linhas("SELECT p.agente, p.tipo, e.criado_em FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id
            JOIN pedido_eventos e ON e.id = (SELECT MIN(id) FROM pedido_eventos WHERE pedido_id = p.id AND tipo = 'entrega') WHERE 1 = 1", self::GESTOR_PEDIDO, $gestorId);

        return array_map(static fn (array $e): array => ['agente' => $e['agente'], 'tipo' => $e['tipo'], 'dia' => self::diaSp((string) $e['criado_em'])], $l);
    }

    private function cartoesSociais(?int $gestorId): array
    {
        return $this->linhas("SELECT e.coluna, e.semana, e.etapa_em, e.atualizado_em, c.nome, c.gestor_id, u.nome AS gestor FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE e.tipo = 'social' AND c.status != 'desligado'", 'c.gestor_id', $gestorId);
    }

    /** Roda a consulta (que ja tem WHERE) so com as linhas do gestor, quando houver filtro. */
    private function linhas(string $sql, string $campoGestor, ?int $gestorId, string $fim = ''): array
    {
        // o id entra como numero: num CASE o SQLite nao converte o texto do parametro
        return $this->pdo->query($sql . ($gestorId === null ? '' : " AND $campoGestor = " . $gestorId) . ' ' . $fim)->fetchAll();
    }

    private static function vale(?int $gestorId, mixed $dono): bool
    {
        return $gestorId === null || ($dono !== null && (int) $dono === $gestorId);
    }

    private static function dias(string $de, string $ate): int
    {
        return max(0, (int) (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->format('%r%a'));
    }

    /** Quando o cartao entrou na etapa atual: atualizado_em muda ate quando so se salva o briefing. */
    private static function entrouNaEtapa(array $cartao): string
    {
        foreach (array_reverse($cartao['extra']['linha']) as $l) {
            if (str_starts_with((string) ($l['texto'] ?? ''), '→') && ($l['t'] ?? '') !== '') {
                return (string) $l['t'];
            }
        }

        return (string) $cartao['atualizado_em'];
    }

    private static function diaSp(string $quando): string
    {
        if ($quando === '') {
            return ''; // vazio nao e hoje
        }
        try {
            return (new DateTimeImmutable($quando))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');
        } catch (Throwable) {
            return substr($quando, 0, 10);
        }
    }
}
