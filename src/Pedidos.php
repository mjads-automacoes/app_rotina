<?php

declare(strict_types=1);

/**
 * Aba Agentes (27/11/2026): pedidos da equipe aos agentes do escritorio (Gestor de Trafego, Criativos, Dev Sites,
 * Social Media). Os formularios vem de src/agentes-formularios.json (especificacao do dono). Cada pedido tem status
 * e uma linha do tempo (pedido_eventos). Quem pede tambem aprova (decisao do dono). Os agentes (OpenClaw, via MCP)
 * mudam status, perguntam e entregam pelos metodos marcados "agente".
 */
final class Pedidos
{
    /** Maior texto aceito em pedido, ajuste e resposta (23/12/2026: briefings da equipe chegam a 30 mil). */
    public const TEXTO_MAX = 60000;
    public const STATUS = [
        'a_fazer' => 'A fazer', 'fazendo' => 'Fazendo', 'falta_informacao' => 'Falta informação', 'para_aprovacao' => 'Para aprovação',
        'ajuste' => 'Ajuste', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado',
    ];
    public const PRIORIDADES = ['urgente' => 'Urgente', 'alta' => 'Alta', 'normal' => 'Normal', 'baixa' => 'Baixa'];
    private const FINAIS = ['concluido', 'cancelado'];
    /** Grupos do historico e dos numeros dos cartoes dos agentes. */
    public const GRUPOS = [
        'fila' => ['a_fazer', 'ajuste'], 'andamento' => ['fazendo', 'falta_informacao'], 'aprovar' => ['para_aprovacao'],
        'entregues' => ['concluido'], 'cancelados' => ['cancelado'],
    ];
    public const GRUPO_NOME = ['fila' => 'Na fila', 'andamento' => 'Em andamento', 'aprovar' => 'Aprovação', 'entregues' => 'Entregues', 'cancelados' => 'Cancelados'];
    private const COMUNS = ['agente', 'tipo', 'cliente_id', 'prioridade', 'prioridade_motivo', 'prazo', 'solicitante_id', 'aprovador_id'];

    private ?array $esquema = null;

    public function __construct(private PDO $pdo, private Clientes $clientes)
    {
    }

    /** Especificacao dos formularios, com os "$ref" (o formulario "Outro" compartilhado) ja resolvidos. */
    public function esquema(): array
    {
        if ($this->esquema !== null) {
            return $this->esquema;
        }

        $d = json_decode((string) file_get_contents(__DIR__ . '/agentes-formularios.json'), true, 512, JSON_THROW_ON_ERROR);

        foreach ($d['agents'] as $a => $agente) {
            foreach ($agente['forms'] as $t => $form) {
                if (isset($form['$ref'])) {
                    $partes = explode('/', ltrim(substr((string) $form['$ref'], 1), '/'));
                    $alvo = $d;

                    foreach ($partes as $p) {
                        $alvo = $alvo[$p];
                    }

                    $d['agents'][$a]['forms'][$t] = $alvo;
                }
            }
        }

        return $this->esquema = $d;
    }

    public static function codigo(int $id): string
    {
        return 'PED-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    // ---------- equipe ----------

    /** Cria o pedido (status "A fazer"). Quem pede e o solicitante e tambem o aprovador. */
    public function criar(array $actor, array $d): int
    {
        $esq = $this->esquema();
        $agente = (string) ($d['agente'] ?? '');
        $tipo = (string) ($d['tipo'] ?? '');

        if (!isset($esq['agents'][$agente]['forms'][$tipo])) {
            throw new InvalidArgumentException('Escolha o agente e o tipo de pedido.');
        }

        $cliente = $this->clientes->buscar($actor, (int) ($d['cliente_id'] ?? 0)); // so um cliente, e precisa existir
        $prioridade = (string) ($d['prioridade'] ?? 'normal');

        if (!isset(self::PRIORIDADES[$prioridade])) {
            throw new InvalidArgumentException('Escolha a prioridade.');
        }

        if ($prioridade === 'urgente' && trim((string) ($d['prioridade_motivo'] ?? '')) === '') {
            throw new InvalidArgumentException('Pedido urgente precisa de um motivo curto.');
        }

        $prazo = (string) ($d['prazo'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $prazo) || $prazo < date('Y-m-d')) {
            throw new InvalidArgumentException('Informe um prazo de hoje em diante.');
        }

        $campos = (array) ($d['campos'] ?? []);
        $campos = $this->validarCampos(array_merge($esq['common_fields'], $esq['agents'][$agente]['forms'][$tipo]['fields']), $campos);
        $campos['prioridade_motivo'] = trim((string) ($d['prioridade_motivo'] ?? ''));
        $agora = date(DATE_ATOM);
        $this->pdo->prepare('INSERT INTO pedidos (agente, tipo, cliente_id, cliente_nome, prioridade, prazo, solicitante_id, aprovador_id, status, campos, criado_em, atualizado_em)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$agente, $tipo, $cliente['id'], $cliente['nome'], $prioridade, $prazo, $actor['id'], $actor['id'], 'a_fazer', json_encode($campos, JSON_UNESCAPED_UNICODE), $agora, $agora]);
        $id = (int) $this->pdo->lastInsertId();
        $this->evento($id, $actor, 'criado', 'Pedido enviado.');

        return $id;
    }

    /** Lista para a aba: admin ve tudo; o gestor ve o que pediu e os pedidos dos clientes dele. */
    public function listar(array $actor, array $f = []): array
    {
        $onde = ['1 = 1'];
        $args = [];

        if ($actor['papel'] !== 'admin') {
            $onde[] = '(p.solicitante_id = ? OR c.gestor_id = ?)';
            $args[] = $actor['id'];
            $args[] = $actor['id'];
        }

        foreach (['agente' => 'p.agente', 'status' => 'p.status', 'cliente_id' => 'p.cliente_id', 'solicitante_id' => 'p.solicitante_id'] as $chave => $coluna) {
            if (($f[$chave] ?? '') !== '') {
                $onde[] = $coluna . ' = ?';
                $args[] = $f[$chave];
            }
        }

        // historico por situacao (pedido do dono 30/11/2026): os mesmos grupos dos numeros dos cartoes
        $grupos = self::GRUPOS[(string) ($f['grupo'] ?? '')] ?? null;
        if ($grupos !== null) {
            $onde[] = 'p.status IN (' . implode(',', array_fill(0, count($grupos), '?')) . ')';
            array_push($args, ...$grupos);
        }

        if (in_array($f['origem'] ?? '', ['rotina', 'whatsapp'], true)) {
            $onde[] = 'p.origem = ?';
            $args[] = $f['origem'];
        }

        if (!empty($f['abertos'])) {
            $onde[] = "p.status NOT IN ('concluido', 'cancelado')";
        }

        $st = $this->pdo->prepare('SELECT p.*, u.nome AS solicitante_nome, c.gestor_id AS cliente_gestor_id FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id LEFT JOIN usuarios u ON u.id = p.solicitante_id
            WHERE ' . implode(' AND ', $onde) . " ORDER BY CASE p.status WHEN 'falta_informacao' THEN 0 WHEN 'para_aprovacao' THEN 1 WHEN 'ajuste' THEN 2 WHEN 'fazendo' THEN 3 WHEN 'a_fazer' THEN 4 ELSE 5 END, CASE p.prioridade WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'baixa' THEN 3 ELSE 2 END, p.prazo, p.id DESC LIMIT 500");
        $st->execute($args);

        return array_map([$this, 'formatar'], $st->fetchAll());
    }

    /**
     * Os agentes como personagens na aba (pedido do dono, 27/11/2026): avatar, cor e frase de cada um (sem nome proprio, tirado a pedido).
     */
    public const PERSONAGENS = [
        'gestor_trafego' => ['avatar' => '📈', 'cor' => '#3b82f6', 'frase' => 'Monto campanhas em rascunho e analiso contas. Quem ativa é você.'],
        'criativos' => ['avatar' => '🎨', 'cor' => '#ec4899', 'frase' => 'Vídeos e artes no estilo do cliente, sem inventar nada real.'],
        'dev_sites' => ['avatar' => '💻', 'cor' => '#14b8a6', 'frase' => 'Landing pages prontas para aprovar e subir na HostGator.'],
        'social_media' => ['avatar' => '📱', 'cor' => '#f59e0b', 'frase' => 'Posts com arte e legenda prontos para o feed do cliente.'],
    ];

    /** Colunas do organizador por setor (pedido do dono 09/12/2026): a situacao de cada pedido no quadro. */
    public const COLUNAS = [
        'fila' => ['Na fila', ['a_fazer']], 'agente' => ['Com o agente', ['fazendo', 'ajuste']],
        'falta' => ['Falta informação', ['falta_informacao']], 'aprovar' => ['Para aprovação', ['para_aprovacao']], 'entregues' => ['Entregues (30 dias)', ['concluido']],
    ];

    /**
     * Organizador de demandas por setor (pedido do dono 09/12/2026). Monta, com o que a pessoa pode ver:
     * - setores: abertos e numeros de cada agente (a tabela da aba "Todos");
     * - colunas: os pedidos do setor escolhido por situacao (entregues = concluidos nos ultimos 30 dias);
     * - resumo: precisa de voce (falta informacao + aprovacao), atrasados, com o agente, entregues em 30 dias;
     * - lista: entregues ou cancelados completos (ver=entregues|cancelados) ou o resultado da busca na aba Todos.
     * Filtros: busca (cliente, codigo ou texto), so atrasados, so urgentes, pedido por (nome).
     */
    public function organizador(array $actor, array $f, DateTimeImmutable $agora): array
    {
        $agentes = array_keys($this->esquema()['agents']);
        $setor = in_array((string) ($f['setor'] ?? ''), $agentes, true) ? (string) $f['setor'] : '';
        $hoje = $agora->format('Y-m-d');
        $limite = $agora->modify('-30 days')->format(DATE_ATOM);
        $busca = mb_strtolower(trim((string) ($f['busca'] ?? '')));
        $por = trim((string) ($f['por'] ?? ''));
        $todos = $this->listar($actor);
        $solicitantes = [];
        $setores = [];

        foreach ($agentes as $a) {
            $setores[$a] = ['abertos' => 0, 'atrasados' => 0, 'entregues' => 0] + array_fill_keys(array_keys(self::COLUNAS), 0);
        }

        $coluna = static function (array $p): ?string {
            foreach (self::COLUNAS as $k => [, $sts]) {
                if (in_array($p['status'], $sts, true)) {
                    return $k;
                }
            }

            return null;
        };

        $passa = function (array $p) use ($busca, $por, $f, $hoje): bool {
            if ($busca !== '') {
                $texto = mb_strtolower($p['codigo'] . ' ' . $p['cliente_nome'] . ' ' . ($p['campos']['descricao'] ?? '') . ' ' . $p['tipo_nome']);

                if (!str_contains($texto, $busca)) {
                    return false;
                }
            }

            if ($por !== '' && (string) ($p['solicitante_nome'] ?? '') !== $por) {
                return false;
            }

            if (!empty($f['atrasados']) && !$p['atrasado']) {
                return false;
            }

            return empty($f['urgentes']) || $p['prioridade'] === 'urgente';
        };

        $r = ['setor' => $setor, 'setores' => [], 'colunas' => array_fill_keys(array_keys(self::COLUNAS), []), 'lista' => [], 'cancelados' => 0,
            'resumo' => ['voce' => 0, 'atrasados' => 0, 'agente' => 0, 'entregues' => 0], 'solicitantes' => []];

        $midias = $this->midiasDosPedidos(array_column($todos, 'id'));
        $entregas = $this->ultimasEntregas(array_column($todos, 'id'));

        foreach ($todos as $p) {
            $p['midias'] = $midias[$p['id']] ?? [];
            $p['entregue_em'] = $entregas[$p['id']] ?? '';
            $aberto = !in_array($p['status'], self::FINAIS, true);
            $p['atrasado'] = $aberto && (string) $p['prazo'] < $hoje;
            $p['dias_atraso'] = $p['atrasado'] ? (int) (new DateTimeImmutable($hoje))->diff(new DateTimeImmutable((string) $p['prazo']))->days : 0;
            $recente = $p['status'] === 'concluido' && (string) $p['atualizado_em'] >= $limite;
            $k = $coluna($p);
            $nome = (string) ($p['solicitante_nome'] ?? '');

            if ($nome !== '') {
                $solicitantes[$nome] = true;
            }

            if (isset($setores[$p['agente']])) {
                $s = &$setores[$p['agente']];
                $s['abertos'] += $aberto ? 1 : 0;
                $s['atrasados'] += $p['atrasado'] ? 1 : 0;
                if ($k !== null && ($k !== 'entregues' || $recente)) {
                    $s[$k]++;
                }
                unset($s);
            }

            if ($setor !== '' && $p['agente'] !== $setor) {
                continue;
            }

            if (!$passa($p)) {
                continue;
            }

            $r['cancelados'] += $p['status'] === 'cancelado' ? 1 : 0;
            $r['resumo']['voce'] += in_array($k, ['falta', 'aprovar'], true) ? 1 : 0;
            $r['resumo']['atrasados'] += $p['atrasado'] ? 1 : 0;
            $r['resumo']['agente'] += in_array($k, ['fila', 'agente'], true) ? 1 : 0;
            $r['resumo']['entregues'] += $recente ? 1 : 0;

            $ver = (string) ($f['ver'] ?? '');

            if (($ver === 'entregues' && $p['status'] === 'concluido') || ($ver === 'cancelados' && $p['status'] === 'cancelado')) {
                $r['lista'][] = $p;
            } elseif ($ver === '' && $setor === '' && $this->filtrando($f) && $aberto) {
                $r['lista'][] = $p;
            }

            if ($k !== null && ($k !== 'entregues' || $recente)) {
                $r['colunas'][$k][] = $p;
            }
        }

        // para aprovação e entregues: a entrega mais recente no topo (pedido do dono 15/12/2026);
        // as outras: atrasados primeiro (mais dias de atraso no topo), depois por prazo
        $porEntrega = static fn (array $a, array $b): int => [$b['entregue_em'] ?: $b['atualizado_em'], $b['id']] <=> [$a['entregue_em'] ?: $a['atualizado_em'], $a['id']];
        foreach ($r['colunas'] as $k => &$ps) {
            usort($ps, in_array($k, ['aprovar', 'entregues'], true) ? $porEntrega
                : static fn (array $a, array $b): int => [$b['dias_atraso'], (string) $a['prazo'], $a['id']] <=> [$a['dias_atraso'], (string) $b['prazo'], $b['id']]);
        }
        unset($ps);

        if (in_array((string) ($f['ver'] ?? ''), ['entregues', 'cancelados'], true)) {
            usort($r['lista'], $porEntrega);
        }

        $r['setores'] = $setores;
        $r['solicitantes'] = array_keys($solicitantes);
        sort($r['solicitantes'], SORT_NATURAL | SORT_FLAG_CASE);

        return $r;
    }

    /** Algum filtro ligado (busca, atrasados, urgentes ou pedido por). */
    public function filtrando(array $f): bool
    {
        return trim((string) ($f['busca'] ?? '')) !== '' || !empty($f['atrasados']) || !empty($f['urgentes']) || trim((string) ($f['por'] ?? '')) !== '';
    }

    /** Numeros de cada agente para os cartoes de personagem (respeita o que o usuario pode ver). */
    public function resumoAgentes(array $actor): array
    {
        $r = [];

        foreach (array_keys($this->esquema()['agents']) as $a) {
            $r[$a] = ['fila' => 0, 'fazendo' => 0, 'aprovar' => 0, 'concluidos' => 0];
        }

        foreach ($this->listar($actor) as $p) {
            $k = match ($p['status']) {
                'a_fazer', 'ajuste' => 'fila', 'fazendo', 'falta_informacao' => 'fazendo', 'para_aprovacao' => 'aprovar', 'concluido' => 'concluidos', default => null,
            };

            if ($k !== null && isset($r[$p['agente']])) {
                $r[$p['agente']][$k]++;
            }
        }

        return $r;
    }

    public function obter(array $actor, int $id): array
    {
        $p = $this->buscar($id);

        if ($actor['papel'] !== 'admin' && (int) $p['solicitante_id'] !== (int) $actor['id']) {
            $dono = $p['cliente_id'] !== null ? $this->pdo->query('SELECT gestor_id FROM clientes WHERE id = ' . (int) $p['cliente_id'])->fetchColumn() : false;

            if ((int) $dono !== (int) $actor['id']) {
                throw new RuntimeException('Pedido não encontrado.');
            }
        }

        $st = $this->pdo->prepare('SELECT * FROM pedido_eventos WHERE pedido_id = ? ORDER BY id');
        $st->execute([$id]);
        $p['eventos'] = array_map(static function (array $e): array {
            $e['dados'] = json_decode((string) $e['dados'], true) ?: [];

            return $e;
        }, $st->fetchAll());

        return $p;
    }

    /** Resposta a uma pergunta do agente: o pedido volta para "Fazendo". */
    public function responder(array $actor, int $id, string $texto): void
    {
        $p = $this->obter($actor, $id);
        $this->exigirTexto($texto, 'Escreva a resposta.');

        if ($p['status'] !== 'falta_informacao') {
            throw new InvalidArgumentException('Este pedido não está esperando resposta.');
        }

        $this->mudar($id, 'fazendo');
        $this->evento($id, $actor, 'resposta', trim($texto));
    }

    /**
     * Quem pode aprovar ou pedir ajuste: o admin, quem aprova o pedido (quem pediu) e o gestor do cliente.
     * O gestor do cliente entrou em 16/12/2026 (pedido do dono): pedido do WhatsApp sem aprovador ficava sem botoes.
     */
    public static function podeDecidir(array $actor, array $p): bool
    {
        $eu = (int) $actor['id'];

        return $actor['papel'] === 'admin' || ($eu > 0 && ((int) ($p['aprovador_id'] ?? 0) === $eu || (int) ($p['cliente_gestor_id'] ?? 0) === $eu));
    }

    /** Aprovar, pedir ajuste ou cancelar. Quem aprova, o gestor do cliente e o admin veem e usam. */
    public function decidir(array $actor, int $id, string $acao, string $texto = ''): void
    {
        $p = $this->obter($actor, $id);
        $aprovador = self::podeDecidir($actor, $p);

        if (in_array($p['status'], self::FINAIS, true)) {
            throw new InvalidArgumentException('Este pedido já foi encerrado.');
        }

        if (!$aprovador && $acao !== 'cancelar') {
            throw new AcessoNegado('Só quem aprova este pedido pode fazer isso.');
        }

        if ($acao === 'aprovar') {
            if ($p['status'] !== 'para_aprovacao') {
                throw new InvalidArgumentException('Ainda não há entrega para aprovar.');
            }

            $this->mudar($id, 'concluido');
            $this->evento($id, $actor, 'aprovado', trim($texto) !== '' ? trim($texto) : 'Aprovado.');

            return;
        }

        if ($acao === 'ajuste') {
            if ($p['status'] !== 'para_aprovacao') {
                throw new InvalidArgumentException('Só dá para pedir ajuste depois da entrega.');
            }

            $this->exigirTexto($texto, 'Explique o ajuste que precisa.');
            $this->mudar($id, 'ajuste');
            $this->evento($id, $actor, 'ajuste', trim($texto));

            return;
        }

        if ($acao === 'cancelar') {
            if (!$aprovador && (int) $p['solicitante_id'] !== (int) $actor['id']) {
                throw new AcessoNegado('Só quem pediu ou quem aprova pode cancelar.');
            }

            $this->exigirTexto($texto, 'Escreva o motivo do cancelamento.');
            $this->mudar($id, 'cancelado');
            $this->evento($id, $actor, 'cancelado', trim($texto));

            return;
        }

        throw new InvalidArgumentException('Ação inválida.');
    }

    public function comentar(array $actor, int $id, string $texto): void
    {
        $this->obter($actor, $id);
        $this->exigirTexto($texto, 'Escreva o comentário.');
        $this->evento($id, $actor, 'comentario', trim($texto));
    }

    // ---------- agente (OpenClaw, pelo MCP) ----------

    /**
     * Pedido que chegou pelo WhatsApp (pedido do dono 30/11/2026): o OpenClaw lanca aqui para aparecer na aba Agentes
     * e contar na fila, aprovacao e entregues. Aceita pedidos antigos (status e data informados). O cliente so e
     * vinculado se o nome bater com um cadastrado; senao fica o nome como veio (nunca inventar).
     */
    public function registrarWhatsapp(array $d, string $autor): int
    {
        $esq = $this->esquema();
        $agente = (string) ($d['agente'] ?? '');

        if (!isset($esq['agents'][$agente])) {
            throw new InvalidArgumentException('Agente inválido. Use: ' . implode(', ', array_keys($esq['agents'])) . '.');
        }

        $tipo = (string) ($d['tipo'] ?? 'outro');

        if (!isset($esq['agents'][$agente]['forms'][$tipo])) {
            throw new InvalidArgumentException('Tipo inválido para este agente. Use: ' . implode(', ', array_keys($esq['agents'][$agente]['forms'])) . '.');
        }

        // O campo certo e "pedido"; "texto" e "descricao" valem como reserva (29/12/2026: o Diretor errou o nome e o pedido nao entrou)
        $descricao = '';
        foreach (['pedido', 'texto', 'descricao'] as $campo) {
            $descricao = $descricao !== '' ? $descricao : (is_string($d[$campo] ?? null) ? trim($d[$campo]) : '');
        }
        $this->exigirTexto($descricao, 'Escreva o que foi pedido no WhatsApp: mande o texto completo no campo "pedido".');
        $status = (string) ($d['status'] ?? 'a_fazer');

        if (!in_array($status, ['a_fazer', 'fazendo', 'para_aprovacao', 'concluido'], true)) {
            throw new InvalidArgumentException('Status inicial inválido (use a_fazer, fazendo, para_aprovacao ou concluido).');
        }

        $data = static fn (string $v): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $quando = trim((string) ($d['quando'] ?? ''));
        $quando = $data($quando) ? $quando . 'T12:00:00' . date('P') : date(DATE_ATOM);
        $prazo = trim((string) ($d['prazo'] ?? ''));
        $prazo = $data($prazo) ? $prazo : substr($quando, 0, 10);
        $prioridade = isset(self::PRIORIDADES[(string) ($d['prioridade'] ?? '')]) ? (string) $d['prioridade'] : 'normal';

        // cliente: so vincula se o nome bater exatamente (sem diferenca de maiusculas) com um cadastrado
        // (16/12/2026: sem diferenca de acento e pontuacao tambem; dois cadastros com o mesmo nome = nenhum)
        $nomeCliente = trim((string) ($d['cliente'] ?? ''));
        $cliente = false;
        if ($nomeCliente !== '') {
            $alvo = self::chaveNome($nomeCliente);
            $iguais = array_values(array_filter($this->pdo->query('SELECT id, nome FROM clientes')->fetchAll(), static fn (array $c): bool => self::chaveNome((string) $c['nome']) === $alvo));
            $cliente = count($iguais) === 1 ? $iguais[0] : false;
        }

        // quem pediu: se o nome for de alguem da equipe, essa pessoa e a solicitante e aprova (como na Rotina)
        $quem = trim((string) ($d['solicitante'] ?? ''));
        $usuario = $this->pessoaDoWhatsapp($quem) ?? false;

        $campos = ['descricao' => $descricao, 'whatsapp_de' => mb_substr($quem, 0, 120)];
        $this->pdo->prepare('INSERT INTO pedidos (agente, tipo, cliente_id, cliente_nome, prioridade, prazo, solicitante_id, aprovador_id, status, campos, origem, criado_em, atualizado_em)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$agente, $tipo, $cliente ? (int) $cliente['id'] : null, $cliente ? $cliente['nome'] : mb_substr($nomeCliente, 0, 120), $prioridade, $prazo,
                $usuario !== false ? (int) $usuario : null, $usuario !== false ? (int) $usuario : null, $status, json_encode($campos, JSON_UNESCAPED_UNICODE), 'whatsapp', $quando, date(DATE_ATOM)]);
        $id = (int) $this->pdo->lastInsertId();
        $this->evento($id, ['nome' => $autor], 'criado', 'Pedido recebido pelo WhatsApp' . ($quem !== '' ? ' (de ' . $quem . ')' : '') . '.');

        return $id;
    }

    /** O agente comecou (Fazendo) ou devolve o pedido para a fila. */
    public function agenteStatus(int $id, string $status, string $agente, string $texto = ''): void
    {
        $p = $this->buscar($id);

        if (!in_array($status, ['fazendo'], true) || in_array($p['status'], self::FINAIS, true)) {
            throw new InvalidArgumentException('O agente só marca "fazendo" em pedido aberto.');
        }

        $this->mudar($id, $status);
        $this->evento($id, ['nome' => $agente], 'status', trim($texto) !== '' ? trim($texto) : 'Agente começou.');
    }

    /**
     * Retorno do gestor pelo WhatsApp num pedido que já existe (o Diretor lança; 16/12/2026).
     * resposta: só em "falta informação" e volta para a fila (a_fazer, a rodada pega logo).
     * ajuste: depois da entrega (para aprovação ou concluído) e vai para "Ajuste".
     * complemento: informação a mais num pedido aberto; em "falta informação" também destrava.
     * prioridade: muda a prioridade de um pedido ainda não entregue (sobe ou desce na fila; 29/12/2026).
     * Devolve o tipo de evento gravado.
     */
    public function retornoWhatsapp(int $id, string $acao, string $texto, string $quem, ?int $usuarioId = null, string $prioridade = ''): string
    {
        $p = $this->buscar($id);
        $this->exigirTexto($texto, 'Escreva o que a pessoa mandou no WhatsApp.');
        $autor = ['nome' => (trim($quem) !== '' ? trim($quem) : 'Equipe') . ' (pelo WhatsApp)', 'id' => $usuarioId];
        $st = $p['status'];

        if ($st === 'cancelado') {
            throw new InvalidArgumentException('Pedido cancelado: para retomar, registre um pedido novo.');
        }

        if ($acao === 'resposta') {
            if ($st !== 'falta_informacao') {
                throw new InvalidArgumentException('Este pedido não está esperando resposta (situação: ' . (self::STATUS[$st] ?? $st) . '). Use complemento' . ($st === 'para_aprovacao' || $st === 'concluido' ? ' ou ajuste.' : '.'));
            }

            $this->mudar($id, 'a_fazer');
            $this->evento($id, $autor, 'resposta', trim($texto));

            return 'resposta';
        }

        if ($acao === 'ajuste') {
            if ($st !== 'para_aprovacao' && $st !== 'concluido') {
                throw new InvalidArgumentException('Ainda não houve entrega neste pedido (situação: ' . (self::STATUS[$st] ?? $st) . '). Use complemento' . ($st === 'falta_informacao' ? ' ou resposta.' : '.'));
            }

            $this->mudar($id, 'ajuste');
            $this->evento($id, $autor, 'ajuste', trim($texto));

            return 'ajuste';
        }

        if ($acao === 'complemento') {
            if ($st === 'para_aprovacao' || $st === 'concluido') {
                throw new InvalidArgumentException('O pedido já foi entregue: para mudar a entrega, use ajuste.');
            }

            if ($st === 'falta_informacao') {
                $this->mudar($id, 'a_fazer');
            } else {
                $this->pdo->prepare('UPDATE pedidos SET atualizado_em = ? WHERE id = ?')->execute([date(DATE_ATOM), $id]);
            }

            $this->evento($id, $autor, 'comentario', trim($texto));

            return 'comentario';
        }

        if ($acao === 'prioridade') {
            if (!isset(self::PRIORIDADES[$prioridade])) {
                throw new InvalidArgumentException('Prioridade inválida: use urgente, alta, normal ou baixa.');
            }
            if ($st === 'para_aprovacao' || $st === 'concluido') {
                throw new InvalidArgumentException('O pedido já foi entregue (situação: ' . self::STATUS[$st] . '): não há o que priorizar.');
            }

            $this->pdo->prepare('UPDATE pedidos SET prioridade = ?, atualizado_em = ? WHERE id = ?')->execute([$prioridade, date(DATE_ATOM), $id]);
            $antes = self::PRIORIDADES[$p['prioridade']] ?? $p['prioridade'];
            $this->evento($id, $autor, 'comentario', 'Prioridade: ' . $antes . ' → ' . self::PRIORIDADES[$prioridade] . '. ' . trim($texto));

            return 'prioridade';
        }

        throw new InvalidArgumentException('Ação inválida: use resposta, ajuste, complemento ou prioridade.');
    }

    /** Falta informacao: a pergunta aparece no pedido para o solicitante responder. */
    public function agentePerguntar(int $id, string $pergunta, string $agente): void
    {
        $p = $this->buscar($id);
        $this->exigirTexto($pergunta, 'Escreva a pergunta.');

        if (in_array($p['status'], self::FINAIS, true)) {
            throw new InvalidArgumentException('Pedido encerrado.');
        }

        $this->mudar($id, 'falta_informacao');
        $this->evento($id, ['nome' => $agente], 'pergunta', trim($pergunta));
    }

    /** Entrega (v1, v2...): resumo, arquivos, links, textos e o que conferir. Vai para "Para aprovacao". */
    public function agenteEntregar(int $id, array $entrega, string $agente): int
    {
        $p = $this->buscar($id);

        if (in_array($p['status'], self::FINAIS, true)) {
            throw new InvalidArgumentException('Pedido encerrado.');
        }

        $resumo = trim((string) ($entrega['resumo'] ?? ''));
        $this->exigirTexto($resumo, 'A entrega precisa de um resumo.');
        $limpa = ['resumo' => mb_substr($resumo, 0, 2000)];

        foreach (['arquivos', 'links'] as $k) {
            $limpa[$k] = self::limparLinks((array) ($entrega[$k] ?? []));
        }

        foreach (['textos', 'checklist'] as $k) {
            $limpa[$k] = array_values(array_filter(array_map(static fn ($x): string => mb_substr(trim(is_array($x) ? (string) (($x['titulo'] ?? '') . ': ' . ($x['texto'] ?? '')) : (string) $x), 0, 5000), (array) ($entrega[$k] ?? [])), 'strlen'));
        }

        $versao = (int) $p['versao'] + 1;
        $limpa['versao'] = $versao;
        $this->pdo->prepare('UPDATE pedidos SET versao = ? WHERE id = ?')->execute([$versao, $id]);
        $this->mudar($id, 'para_aprovacao');
        $this->evento($id, ['nome' => $agente], 'entrega', $resumo, $limpa);

        return $versao;
    }

    /**
     * Anexa arquivos (links do Drive) à entrega atual sem abrir versão nova nem mudar o status.
     * Pedido do dono (10/12/2026): imagem e vídeo feitos pelo escritório aparecem direto no cartão.
     */
    public function agenteAnexar(int $id, array $arquivos, string $agente): int
    {
        $p = $this->buscar($id);

        if ($p['status'] === 'cancelado') {
            throw new InvalidArgumentException('Pedido cancelado.');
        }

        $limpos = self::limparLinks($arquivos);

        if ($limpos === []) {
            throw new InvalidArgumentException('Mande pelo menos um arquivo com link (https://...).');
        }

        $n = count($limpos);
        $this->evento($id, ['nome' => $agente], 'anexo', $n . ' arquivo' . ($n === 1 ? '' : 's') . ' anexado' . ($n === 1 ? '' : 's') . '.', ['arquivos' => $limpos]);

        return $n;
    }

    /**
     * Arquivo do Google Drive que a Rotina sabe mostrar: miniatura no cartão, player no pedido e botão Baixar.
     * O tipo vem da extensão do nome (imagem, video ou arquivo). Pasta do Drive ou outro site: null.
     */
    public static function midia(array $arq): ?array
    {
        $url = trim((string) ($arq['url'] ?? ''));

        if (!preg_match('#^https://(?:drive|docs)\.google\.com/#i', $url)
            || !(preg_match('#/(?:file|document|presentation|spreadsheets)/d/([\w-]{10,})#', $url, $m) || preg_match('#[?&]id=([\w-]{10,})#', $url, $m))) {
            return null;
        }

        $id = $m[1];
        $nome = trim((string) ($arq['nome'] ?? '')) ?: $url;
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $tipo = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic'], true) ? 'imagem'
            : (in_array($ext, ['mp4', 'mov', 'webm', 'm4v'], true) ? 'video' : 'arquivo');

        return [
            'id' => $id, 'nome' => $nome, 'tipo' => $tipo, 'url' => $url,
            'miniatura' => 'https://drive.google.com/thumbnail?id=' . $id . '&sz=w480',
            'player' => 'https://drive.google.com/file/d/' . $id . '/preview',
            'baixar' => 'https://drive.google.com/uc?export=download&id=' . $id,
            'grande' => 'https://drive.google.com/thumbnail?id=' . $id . '&sz=w1600',
        ];
    }

    /** Atributos data-* (já escapados) que abrem a mídia na janela de visualização da Rotina (app.js). */
    public static function midiaAtributos(array $m): string
    {
        $h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return 'data-midia-tipo="' . $h($m['tipo']) . '" data-midia-src="' . $h($m['tipo'] === 'video' ? $m['player'] : $m['grande'])
            . '" data-midia-nome="' . $h($m['nome']) . '" data-midia-baixar="' . $h($m['baixar']) . '"';
    }

    /** Arquivos do Drive da entrega atual de cada pedido (a última entrega + o que foi anexado depois dela). */
    /** Data da última entrega de cada pedido ([id => criado_em]); quem nunca foi entregue fica de fora. */
    public function ultimasEntregas(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $r = [];

        foreach (array_chunk($ids, 500) as $parte) {
            $st = $this->pdo->prepare("SELECT pedido_id, MAX(criado_em) AS quando FROM pedido_eventos WHERE tipo = 'entrega' AND pedido_id IN ("
                . implode(',', array_fill(0, count($parte), '?')) . ') GROUP BY pedido_id');
            $st->execute($parte);

            foreach ($st->fetchAll() as $e) {
                $r[(int) $e['pedido_id']] = (string) $e['quando'];
            }
        }

        return $r;
    }

    public function midiasDosPedidos(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $r = [];

        foreach (array_chunk($ids, 500) as $parte) {
            $st = $this->pdo->prepare("SELECT pedido_id, tipo, dados FROM pedido_eventos WHERE tipo IN ('entrega', 'anexo') AND pedido_id IN ("
                . implode(',', array_fill(0, count($parte), '?')) . ') ORDER BY id');
            $st->execute($parte);

            foreach ($st->fetchAll() as $e) {
                $pid = (int) $e['pedido_id'];
                $d = json_decode((string) $e['dados'], true) ?: [];

                if ($e['tipo'] === 'entrega') {
                    $r[$pid] = [];
                }

                foreach ((array) ($d['arquivos'] ?? []) as $a) {
                    $m = self::midia((array) $a);

                    if ($m !== null) {
                        $r[$pid][$m['id']] = $m;
                    }
                }
            }
        }

        return array_map('array_values', $r);
    }

    /** Lista de links [{nome, url}] só com http(s), nome até 200 caracteres. */
    private static function limparLinks(array $lista): array
    {
        return array_values(array_filter(array_map(static function ($x): ?array {
            $url = trim((string) (is_array($x) ? ($x['url'] ?? '') : $x));

            return preg_match('#^https?://#i', $url) ? ['nome' => mb_substr(trim((string) (is_array($x) ? ($x['nome'] ?? $url) : $url)), 0, 200), 'url' => $url] : null;
        }, $lista)));
    }

    // ---------- apoio ----------

    private function validarCampos(array $campos, array $valores): array
    {
        $limpos = [];

        foreach ($campos as $c) {
            $id = (string) $c['id'];

            if (in_array($id, self::COMUNS, true)) {
                continue;
            }

            $v = $valores[$id] ?? null;
            $obrigatorio = !empty($c['required']) && empty($c['soft_required']);

            if (isset($c['required_if'])) {
                $obrigatorio = in_array($valores[$c['required_if']['field']] ?? null, (array) $c['required_if']['in'], true);
            }

            if ($obrigatorio && self::vazio($v)) {
                throw new InvalidArgumentException('Preencha o campo "' . $c['label'] . '".');
            }

            if (is_array($v) && ($c['type'] ?? '') === 'offer' && empty($v['sem_oferta']) && !self::vazio($v['texto'] ?? '')) {
                $validade = (string) ($v['validade'] ?? '');

                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validade) || $validade < date('Y-m-d')) {
                    throw new InvalidArgumentException('A oferta em "' . $c['label'] . '" precisa de uma validade de hoje em diante.');
                }
            }

            if (!self::vazio($v)) {
                $limpos[$id] = self::podar($v);
            }
        }

        return $limpos;
    }

    private static function vazio(mixed $v): bool
    {
        if (is_array($v)) {
            if (!empty($v['nenhum']) || !empty($v['sem_oferta'])) {
                return false; // "nao se aplica", "sem oferta": resposta intencional
            }

            foreach ($v as $x) {
                if (!self::vazio($x)) {
                    return false;
                }
            }

            return true;
        }

        if ($v === null) {
            return true;
        }

        return !is_bool($v) && !is_int($v) && !is_float($v) && trim((string) $v) === '';
    }

    /** Limita o que vem do formulario: listas e niveis sao podados; texto longo demais avisa. */
    private static function podar(mixed $v, int $nivel = 0): mixed
    {
        if (is_array($v)) {
            return $nivel > 4 ? [] : array_map(static fn ($x) => self::podar($x, $nivel + 1), array_slice($v, 0, 50, true));
        }

        if (is_string($v)) {
            self::exigirTamanho($v);

            return $v;
        }

        return is_bool($v) || is_int($v) || is_float($v) ? $v : null;
    }

    private function buscar(int $id): array
    {
        $st = $this->pdo->prepare('SELECT p.*, u.nome AS solicitante_nome, c.gestor_id AS cliente_gestor_id FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id LEFT JOIN usuarios u ON u.id = p.solicitante_id WHERE p.id = ?');
        $st->execute([$id]);
        $p = $st->fetch();

        if ($p === false) {
            throw new RuntimeException('Pedido não encontrado.');
        }

        return $this->formatar($p);
    }

    /**
     * Pessoa da equipe pelo nome que veio do WhatsApp (16/12/2026): sem acento, sem "Gestor(a)" na frente.
     * Nome inteiro unico vence; senao o primeiro nome precisa ser unico. Na duvida, ninguem (nunca adivinhar).
     */
    private function pessoaDoWhatsapp(string $nome): ?int
    {
        $limpa = [self::class, 'chaveNome'];
        $alvo = (string) preg_replace('/^(gestora?|designer|social media) /', '', $limpa($nome));

        if ($alvo === '') {
            return null;
        }

        $inteiros = [];
        $primeiros = [];

        foreach ($this->pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1')->fetchAll() as $u) {
            $completo = $limpa((string) $u['nome']);

            if ($completo === $alvo) {
                $inteiros[] = (int) $u['id'];
            } elseif (explode(' ', $completo)[0] === $alvo || explode(' ', $alvo)[0] === $completo) {
                $primeiros[] = (int) $u['id'];
            }
        }

        if (count($inteiros) === 1) {
            return $inteiros[0];
        }

        return $inteiros === [] && count($primeiros) === 1 ? $primeiros[0] : null;
    }

    /** Nome para comparar: minusculo, sem acento, so letras e numeros (o "&" vira espaco). */
    private static function chaveNome(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9 ]/', ' ', $s)));
    }

    /**
     * Liga o pedido ao cliente certo do cadastro (16/12/2026): pedido do WhatsApp com nome de cliente que nao bateu.
     * Pedido que ja tem OUTRO cliente so troca com $substituir. Fica na linha do tempo.
     */
    public function vincularCliente(int $id, int $clienteId, bool $substituir = false): array
    {
        $p = $this->buscar($id);
        $st = $this->pdo->prepare('SELECT id, nome FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $c = $st->fetch();

        if ($c === false) {
            throw new InvalidArgumentException('Cliente não encontrado na Rotina: ' . $clienteId . '.');
        }

        $antes = $p['cliente_id'] !== null ? (int) $p['cliente_id'] : null;

        if ($antes === (int) $c['id']) {
            return ['antes' => $p['cliente_nome'], 'depois' => $c['nome'], 'mudou' => false];
        }

        if ($antes !== null && !$substituir) {
            throw new InvalidArgumentException('O pedido já está ligado a outro cliente (' . $p['cliente_nome'] . '). Para trocar, use substituir: true.');
        }

        $this->pdo->prepare('UPDATE pedidos SET cliente_id = ?, cliente_nome = ? WHERE id = ?')->execute([(int) $c['id'], $c['nome'], $id]);
        $this->evento($id, ['nome' => 'Escritório'], 'comentario', 'Cliente ligado ao cadastro: ' . $c['nome'] . ($p['cliente_nome'] !== '' ? ' (veio como "' . $p['cliente_nome'] . '")' : '') . '.');

        return ['antes' => $p['cliente_nome'], 'depois' => $c['nome'], 'mudou' => true];
    }

    private function formatar(array $p): array
    {
        $p['id'] = (int) $p['id'];
        $p['codigo'] = self::codigo($p['id']);
        $p['campos'] = json_decode((string) $p['campos'], true) ?: [];
        $p['status_nome'] = self::STATUS[$p['status']] ?? $p['status'];
        $p['origem'] = (string) ($p['origem'] ?? 'rotina');
        // pedido do WhatsApp sem alguem da equipe vinculado: mostra o nome de quem pediu la
        if ($p['origem'] === 'whatsapp' && ($p['solicitante_nome'] ?? null) === null) {
            $p['solicitante_nome'] = (string) ($p['campos']['whatsapp_de'] ?? '');
        }
        $esq = $this->esquema();
        $p['agente_nome'] = $esq['agents'][$p['agente']]['label'] ?? $p['agente'];
        $p['tipo_nome'] = $esq['agents'][$p['agente']]['forms'][$p['tipo']]['label'] ?? $p['tipo'];

        return $p;
    }

    private function mudar(int $id, string $status): void
    {
        $this->pdo->prepare('UPDATE pedidos SET status = ?, atualizado_em = ? WHERE id = ?')->execute([$status, date(DATE_ATOM), $id]);
    }

    private function evento(int $id, array $autor, string $tipo, string $texto, array $dados = []): void
    {
        $this->pdo->prepare('INSERT INTO pedido_eventos (pedido_id, autor, usuario_id, tipo, texto, dados, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, (string) ($autor['nome'] ?? ''), $autor['id'] ?? null, $tipo, mb_substr($texto, 0, self::TEXTO_MAX + 1000), json_encode($dados, JSON_UNESCAPED_UNICODE), date(DATE_ATOM)]);
    }

    private function exigirTexto(string $texto, string $mensagem): void
    {
        if (trim($texto) === '') {
            throw new InvalidArgumentException($mensagem);
        }
        self::exigirTamanho($texto);
    }

    /** Texto acima do limite avisa a pessoa; nunca e cortado sem ela saber. */
    private static function exigirTamanho(string $texto): void
    {
        $tamanho = mb_strlen($texto);
        if ($tamanho > self::TEXTO_MAX) {
            throw new InvalidArgumentException(sprintf(
                'Texto longo demais: %s caracteres (o máximo é %s). Resuma ou mande o detalhe num link.',
                number_format($tamanho, 0, ',', '.'),
                number_format(self::TEXTO_MAX, 0, ',', '.')
            ));
        }
    }
}
