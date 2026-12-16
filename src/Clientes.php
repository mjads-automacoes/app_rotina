<?php

declare(strict_types=1);

final class Clientes
{
    public const PLATAFORMAS = ['google', 'meta', 'tiktok', 'linkedin', 'outros'];
    /** Observacoes guardam a descricao inteira do ClickUp (documento de onboarding), por isso o limite e alto. */
    public const OBSERVACOES_MAX = 20000;
    /** Colunas padrao do kanban de clientes (pedido do dono, 24/11/2026). Ativo, Alerta e Churn entram na rotina automatica; Novo e Inativo ficam de fora. */
    public const SITUACOES = ['novo', 'ativo', 'alerta', 'churn', 'inativo'];
    /** Cores das colunas padrao; as criadas pelo admin pegam uma cor livre de CORES_ENTREGAVEL. */
    private const SITUACOES_PADRAO = [
        ['id' => 'novo', 'nome' => 'Novo', 'cor' => '#8f99a3', 'rotina' => false],
        ['id' => 'ativo', 'nome' => 'Ativo', 'cor' => '#2ecc71', 'rotina' => true],
        ['id' => 'alerta', 'nome' => 'Alerta', 'cor' => '#f5a524', 'rotina' => true],
        ['id' => 'churn', 'nome' => 'Churn', 'cor' => '#f0545a', 'rotina' => true],
        ['id' => 'inativo', 'nome' => 'Inativo', 'cor' => '#5f6670', 'rotina' => false],
        self::DESLIGADO,
    ];
    /**
     * Desligado da operacao (pedido do dono 01/12/2026): coluna oculta. Cliente aqui some do Quadro e da Lista (aparece so em
     * "Ver desligados"), nao entra em rotina nem em automacao nenhuma e a importacao do ClickUp nao o tira daqui.
     */
    public const DESLIGADO = ['id' => 'desligado', 'nome' => 'Desligado da operação', 'cor' => '#4b5260', 'rotina' => false, 'oculta' => true];

    /** Colunas do quadro de clientes, na ordem escolhida (arrastar pelos 6 pontinhos; o admin cria novas). Pedido do dono, 30/11/2026. */
    public function situacoes(): array
    {
        return self::situacoesDe($this->pdo);
    }

    public static function situacoesDe(PDO $pdo): array
    {
        $st = $pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['situacoes']);
        $salvo = json_decode((string) ($st->fetchColumn() ?: ''), true);

        $lista = is_array($salvo) && $salvo !== [] ? $salvo : self::SITUACOES_PADRAO;

        // a coluna oculta sempre existe (fica no fim, mesmo quando a lista foi salva antes dela)
        if (!in_array('desligado', array_column($lista, 'id'), true)) {
            $lista[] = self::DESLIGADO;
        }

        $lista = array_map(static fn (array $s): array => $s['id'] === 'desligado' ? ['rotina' => false, 'oculta' => true] + $s : $s, $lista);

        return [...array_values(array_filter($lista, static fn (array $s): bool => empty($s['oculta']))), ...array_values(array_filter($lista, static fn (array $s): bool => !empty($s['oculta'])))];
    }

    /** Ids das situacoes cujos clientes entram na rotina automatica. */
    public static function situacoesNaRotina(PDO $pdo): array
    {
        return array_values(array_map(static fn (array $s): string => $s['id'], array_filter(self::situacoesDe($pdo), static fn (array $s): bool => !empty($s['rotina']))));
    }

    /**
     * Dias para quem ficou "sem dia" (pedido do dono 01/12/2026): os clientes de cada gestor que entram na rotina e nao tem dia
     * vao, um a um, para o dia da semana em que esse gestor tem menos clientes (empate: o mais cedo), seguindo a distribuicao
     * que ja existe. Clientes sem responsavel ficam de fora (so contados).
     */
    public function previaDiasQueFaltam(): array
    {
        $naRotina = self::situacoesNaRotina($this->pdo) ?: ['-'];
        $marcas = implode(',', array_fill(0, count($naRotina), '?'));
        $st = $this->pdo->prepare("SELECT c.id, c.nome, c.gestor_id, c.dias, u.nome AS gestor FROM clientes c LEFT JOIN usuarios u ON u.id = c.gestor_id
            WHERE c.status IN ($marcas) ORDER BY c.nome COLLATE NOCASE, c.id");
        $st->execute($naRotina);
        $r = ['gestores' => [], 'total' => 0, 'sem_responsavel' => 0];

        foreach ($st->fetchAll() as $c) {
            if ($c['gestor_id'] === null) {
                $r['sem_responsavel'] += (string) $c['dias'] === '' ? 1 : 0;
                continue;
            }

            $g = (int) $c['gestor_id'];
            $r['gestores'][$g] ??= ['nome' => (string) $c['gestor'], 'antes' => array_fill_keys(Rotina::DIAS, 0), 'depois' => [], 'novos' => []];

            foreach (array_filter(explode(',', (string) $c['dias'])) as $d) {
                if (isset($r['gestores'][$g]['antes'][$d])) {
                    $r['gestores'][$g]['antes'][$d]++;
                }
            }

            if ((string) $c['dias'] === '') {
                $r['gestores'][$g]['novos'][] = ['id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'dia' => ''];
            }
        }

        foreach ($r['gestores'] as $g => &$x) {
            $conta = $x['antes'];

            foreach ($x['novos'] as &$n) {
                $dia = array_keys($conta, min($conta), true)[0];
                $n['dia'] = $dia;
                $conta[$dia]++;
            }
            unset($n);

            $x['depois'] = $conta;
            $r['total'] += count($x['novos']);

            if ($x['novos'] === []) {
                unset($r['gestores'][$g]);
            }
        }
        unset($x);

        return $r;
    }

    /** O dia da semana em que o gestor tem menos clientes na rotina (empate: o mais cedo). */
    public static function diaMaisVazio(PDO $pdo, int $gestorId): string
    {
        $naRotina = self::situacoesNaRotina($pdo) ?: ['-'];
        $st = $pdo->prepare('SELECT dias FROM clientes WHERE gestor_id = ? AND status IN (' . implode(',', array_fill(0, count($naRotina), '?')) . ')');
        $st->execute([$gestorId, ...$naRotina]);
        $conta = array_fill_keys(Rotina::DIAS, 0);

        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $dias) {
            foreach (array_filter(explode(',', (string) $dias)) as $d) {
                if (isset($conta[$d])) {
                    $conta[$d]++;
                }
            }
        }

        return (string) array_keys($conta, min($conta), true)[0];
    }

    /** Aplica a previa acima (so admin). Devolve quantos clientes ganharam dia. */
    public function distribuirDiasQueFaltam(array $actor): int
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador distribui os dias.');
        }

        $up = $this->pdo->prepare("UPDATE clientes SET dias = ?, atualizado_em = ? WHERE id = ? AND dias = ''");
        $n = 0;

        foreach ($this->previaDiasQueFaltam()['gestores'] as $x) {
            foreach ($x['novos'] as $c) {
                $up->execute([$c['dia'], date(DATE_ATOM), $c['id']]);
                $n += $up->rowCount();
            }
        }

        return $n;
    }

    /** Ultima visualizacao da aba Clientes de cada pessoa (Quadro/Lista e colunas recolhidas), pedido do dono 30/11/2026. */
    public function visualizacao(array $actor): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['clientes_vista:' . (int) $actor['id']]);
        $v = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return ['vista' => ($v['vista'] ?? '') === 'lista' ? 'lista' : 'quadro', 'recolhidas' => array_values(array_map('strval', (array) ($v['recolhidas'] ?? []))),
            'lista_recolhidas' => array_values(array_map('strval', (array) ($v['lista_recolhidas'] ?? [])))];
    }

    public function salvarVisualizacao(array $actor, array $d): array
    {
        $atual = $this->visualizacao($actor);
        $ids = array_column($this->situacoes(), 'id');

        if (isset($d['vista'])) {
            $atual['vista'] = $d['vista'] === 'lista' ? 'lista' : 'quadro';
        }

        if (isset($d['recolhidas'])) {
            $atual['recolhidas'] = array_values(array_intersect(array_map('strval', (array) $d['recolhidas']), $ids));
        }

        // grupos recolhidos na Lista (pedido do dono 01/12/2026); [] chega como "vazio"
        if (array_key_exists('lista_recolhidas', $d)) {
            $atual['lista_recolhidas'] = array_values(array_intersect(array_map('strval', (array) $d['lista_recolhidas']), $ids));
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['clientes_vista:' . (int) $actor['id'], json_encode($atual)]);

        return $atual;
    }

    /** Nova ordem das colunas (so o admin: vale para todos). */
    public function ordenarSituacoes(array $actor, array $ids): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador muda a ordem das colunas.');
        }

        $atuais = array_column($this->situacoes(), null, 'id');
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $ordenados = $ids;
        sort($ordenados);
        $chaves = array_keys($atuais);
        sort($chaves);

        // colunas ocultas nao aparecem no quadro: ficam no fim
        $ocultas = array_keys(array_filter($atuais, static fn (array $s): bool => !empty($s['oculta']) && !in_array($s['id'], $ids, true)));
        $ids = [...$ids, ...$ocultas];
        $ordenados = $ids;
        sort($ordenados);

        if ($ordenados !== $chaves) {
            throw new InvalidArgumentException('A lista de colunas mudou. Atualize a página.');
        }

        return $this->gravarSituacoes(array_map(static fn (string $id): array => $atuais[$id], $ids));
    }

    /** Muda o nome e/ou a cor de uma coluna, fixa ou criada (so o admin), pedido do dono 01/12/2026. */
    public function editarSituacao(array $actor, string $id, array $d): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador edita as colunas.');
        }

        $lista = $this->situacoes();
        $pos = array_search($id, array_column($lista, 'id'), true);

        if ($pos === false) {
            throw new RuntimeException('Coluna não encontrada.');
        }

        if (array_key_exists('nome', $d)) {
            $nome = trim((string) $d['nome']);

            if ($nome === '' || mb_strlen($nome) > 30) {
                throw new InvalidArgumentException('Escreva o nome da coluna (até 30 caracteres).');
            }

            foreach ($lista as $i => $s) {
                if ($i !== $pos && mb_strtolower($s['nome']) === mb_strtolower($nome)) {
                    throw new InvalidArgumentException('Já existe uma coluna com esse nome.');
                }
            }

            $lista[$pos]['nome'] = $nome;
        }

        if (array_key_exists('cor', $d)) {
            $cor = strtolower(trim((string) $d['cor']));

            if (!preg_match('/^#[0-9a-f]{6}$/', $cor)) {
                throw new InvalidArgumentException('Escolha uma cor.');
            }

            $lista[$pos]['cor'] = $cor;
        }

        return $this->gravarSituacoes($lista);
    }

    /** Cria uma coluna nova no fim do quadro (so o admin). Clientes nela entram na rotina, como Ativo/Alerta/Churn. */
    public function criarSituacao(array $actor, string $nome): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador cria colunas.');
        }

        $nome = trim($nome);

        if ($nome === '' || mb_strlen($nome) > 30) {
            throw new InvalidArgumentException('Escreva o nome da coluna (até 30 caracteres).');
        }

        $lista = $this->situacoes();

        if (count($lista) >= 15) {
            throw new InvalidArgumentException('Máximo de 15 colunas.');
        }

        foreach ($lista as $s) {
            if (mb_strtolower($s['nome']) === mb_strtolower($nome)) {
                throw new InvalidArgumentException('Já existe uma coluna com esse nome.');
            }
        }

        $usadas = array_column($lista, 'cor');
        $livres = array_values(array_diff(self::CORES_ENTREGAVEL, $usadas));
        $lista[] = ['id' => 's' . bin2hex(random_bytes(4)), 'nome' => $nome, 'cor' => $livres[0] ?? self::CORES_ENTREGAVEL[count($lista) % count(self::CORES_ENTREGAVEL)], 'rotina' => true];

        return $this->gravarSituacoes($lista);
    }

    private function gravarSituacoes(array $lista): array
    {
        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['situacoes', json_encode($lista, JSON_UNESCAPED_UNICODE)]);

        return self::situacoesDe($this->pdo);
    }
    /**
     * Entregavel do cliente: uma etiqueta colorida escolhida numa lista que o dono edita (nome, cor, ordem), como no ClickUp.
     * A lista fica na tabela meta (chave "entregaveis"); o cliente guarda o id da etiqueta. Pedido do dono, 24/11/2026.
     */
    public const CORES_ENTREGAVEL = ['#8b1a1a', '#e03131', '#e8590c', '#f5c400', '#2ecc71', '#14b8a6', '#7aa7f7', '#2f6fe0', '#1f3a8a', '#9b59b6', '#4b2bbd', '#f0386b', '#6b7785', '#3a3f46'];
    private const ENTREGAVEIS_PADRAO = [
        ['id' => 'completo', 'nome' => 'Completo', 'cor' => '#8b1a1a'],
        ['id' => 'trafego', 'nome' => 'Tráfego', 'cor' => '#2ecc71'],
        ['id' => 'trafego_lp_crm', 'nome' => 'Tráfego, LP e CRM', 'cor' => '#7aa7f7'],
        ['id' => 'trafego_social', 'nome' => 'Tráfego e Social Media', 'cor' => '#f0386b'],
        ['id' => 'trafego_social_lp', 'nome' => 'Tráfego, Social Media e LP', 'cor' => '#9b59b6'],
        ['id' => 'trafego_social_crm', 'nome' => 'Tráfego, Social Media e CRM', 'cor' => '#e8590c'],
        ['id' => 'trafego_crm', 'nome' => 'Tráfego e CRM', 'cor' => '#6b7785'],
        ['id' => 'trafego_rebranding_crm', 'nome' => 'Tráfego, Rebranding e CRM', 'cor' => '#f5c400'],
        ['id' => 'completo_video', 'nome' => 'Completo + Video Maker', 'cor' => '#4b2bbd'],
        ['id' => 'trafego_lp', 'nome' => 'Tráfego + LP', 'cor' => '#1f3a8a'],
        ['id' => 'trafego_video_social', 'nome' => 'Tráfego + Videomaker + Social Media', 'cor' => '#3a3f46'],
        ['id' => 'bot_disparos', 'nome' => 'Bot-Disparos', 'cor' => '#2f6fe0'],
    ];

    /** Etiquetas de entregavel, na ordem escolhida. */
    public function entregaveis(): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['entregaveis']);
        $salvo = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return is_array($salvo) ? $salvo : self::ENTREGAVEIS_PADRAO;
    }

    /** Troca a lista inteira (renomear, mudar cor, reordenar, criar, excluir). Cliente com etiqueta excluida fica sem entregavel. */
    public function salvarEntregaveis(array $actor, array $lista): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador edita a lista de entregáveis.');
        }

        if (count($lista) > 60) {
            throw new InvalidArgumentException('Muitos entregáveis (máximo 60).');
        }

        $existentes = array_column($this->entregaveis(), 'id');
        $nova = [];
        $usados = [];

        foreach ($lista as $item) {
            $nome = trim((string) ($item['nome'] ?? ''));
            $cor = strtolower((string) ($item['cor'] ?? ''));
            $id = (string) ($item['id'] ?? '');

            if ($nome === '' || mb_strlen($nome) > 60) {
                throw new InvalidArgumentException('Escreva o nome do entregável (até 60 caracteres).');
            }

            if (!in_array($cor, self::CORES_ENTREGAVEL, true)) {
                throw new InvalidArgumentException('Escolha uma das cores da lista.');
            }

            if ($id === '' || !in_array($id, $existentes, true) || isset($usados[$id])) {
                $id = 'e' . bin2hex(random_bytes(4));
            }

            $usados[$id] = true;
            $nova[] = ['id' => $id, 'nome' => $nome, 'cor' => $cor];
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['entregaveis', json_encode($nova, JSON_UNESCAPED_UNICODE)]);
            $removidos = array_diff($existentes, array_keys($usados));

            if ($removidos !== []) {
                $st = $this->pdo->prepare("UPDATE clientes SET entregaveis = '' WHERE entregaveis = ?");

                foreach ($removidos as $id) {
                    $st->execute([$id]);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $nova;
    }

    /** Estados do Brasil para o campo "Estado" da ficha. */
    public const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
    /** Notas espelham os comentarios do ClickUp, que podem ser longos (planos de acao). */
    public const NOTA_MAX = 20000;

    public function __construct(private PDO $pdo)
    {
    }

    /** Clientes que o usuario pode ver: gestor = so os dele; admin = todos (ou de um gestor). */
    /** Clientes que a pessoa ve. Quem esta "em onboarding" (cartao da aba Onboarding, 16/12/2026) so entra com $comOnboarding. */
    public function listar(array $actor, ?int $gestorId = null, bool $comOnboarding = false): array
    {
        $sql = 'SELECT * FROM clientes WHERE ' . ($comOnboarding ? '1' : 'em_onboarding = 0');
        $args = [];

        if ($actor['papel'] !== 'admin') {
            $sql .= ' AND gestor_id = ?';
            $args[] = $actor['id'];
        } elseif ($gestorId !== null) {
            $sql .= ' AND gestor_id = ?';
            $args[] = $gestorId;
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY nome COLLATE NOCASE, id');
        $st->execute($args);

        return array_map([$this, 'formatar'], $st->fetchAll());
    }

    public function buscar(array $actor, int $id): array
    {
        $st = $this->pdo->prepare('SELECT * FROM clientes WHERE id = ?');
        $st->execute([$id]);
        $c = $st->fetch();

        if ($c === false || ($actor['papel'] !== 'admin' && (int) $c['gestor_id'] !== (int) $actor['id'])) {
            throw new RuntimeException('Cliente não encontrado.');
        }

        return $this->formatar($c);
    }

    /** Cliente ja importado do ClickUp. Sem gestor (importacao do admin): procura em todos, porque o gestor e trocado depois. */
    public function buscarPorClickup(?int $gestorId, string $clickupId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM clientes WHERE clickup_id = ?' . ($gestorId !== null ? ' AND gestor_id = ?' : '') . ' ORDER BY id LIMIT 1');
        $st->execute($gestorId !== null ? [$clickupId, $gestorId] : [$clickupId]);
        $c = $st->fetch();

        return $c === false ? null : $this->formatar($c);
    }

    public function criar(array $actor, array $dados): int
    {
        $gestorId = (int) $actor['id'];

        if ($actor['papel'] === 'admin' && isset($dados['gestor_id']) && (int) $dados['gestor_id'] > 0) {
            $gestorId = $this->responsavelValido((int) $dados['gestor_id']);
        }

        return $this->inserir($gestorId, $dados);
    }

    /** Cliente sem gestor (gestor_id NULL): cadastro pela esteira de Social Media, onde quem cadastra (o designer) nao e o gestor. */
    public function criarSemGestor(array $dados): int
    {
        return $this->inserir(null, $dados);
    }

    private function inserir(?int $gestorId, array $dados): int
    {
        $v = $this->validar($dados);
        $agora = date(DATE_ATOM);
        $this->pdo->prepare('INSERT INTO clientes (gestor_id, nome, empresa, descricao, link, dias, turno, status, contato_nome, contato_telefone, contato_email, plataformas, orcamento, observacoes, clickup_id, clickup_dados, criado_em, atualizado_em, cnpj, cidade, estado, entregaveis)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$gestorId, $v['nome'], $v['empresa'], $v['descricao'], $v['link'], implode(',', $v['dias']), $v['turno'], $v['status'], $v['contato_nome'], $v['contato_telefone'],
                $v['contato_email'], implode(',', $v['plataformas']), $v['orcamento'], $v['observacoes'], $dados['clickup_id'] ?? null, $dados['clickup_dados'] ?? null, $agora, $agora, $v['cnpj'], $v['cidade'], $v['estado'], $v['entregaveis']]);

        $novoId = (int) $this->pdo->lastInsertId();
        $this->salvarExtras($novoId, $v);

        return $novoId;
    }

    public function atualizar(array $actor, int $id, array $dados): void
    {
        $atual = $this->buscar($actor, $id);
        $v = $this->validar($dados + $atual);
        $gestorId = (int) $atual['gestor_id'] > 0 ? (int) $atual['gestor_id'] : null;

        // admin: escolher alguem ou "Sem responsavel" (vazio), pedido do dono 01/12/2026
        if ($actor['papel'] === 'admin' && array_key_exists('gestor_id', $dados)) {
            $gestorId = (int) $dados['gestor_id'] > 0 ? $this->responsavelValido((int) $dados['gestor_id']) : null;
        }

        $this->pdo->prepare('UPDATE clientes SET gestor_id = ?, nome = ?, empresa = ?, descricao = ?, link = ?, dias = ?, turno = ?, status = ?, contato_nome = ?, contato_telefone = ?, contato_email = ?,
            plataformas = ?, orcamento = ?, observacoes = ?, clickup_dados = ?, atualizado_em = ?, cnpj = ?, cidade = ?, estado = ?, entregaveis = ? WHERE id = ?')
            ->execute([$gestorId, $v['nome'], $v['empresa'], $v['descricao'], $v['link'], implode(',', $v['dias']), $v['turno'], $v['status'], $v['contato_nome'], $v['contato_telefone'], $v['contato_email'],
                implode(',', $v['plataformas']), $v['orcamento'], $v['observacoes'], array_key_exists('clickup_dados', $dados) ? $dados['clickup_dados'] : $atual['clickup_dados'], date(DATE_ATOM), $v['cnpj'], $v['cidade'], $v['estado'], $v['entregaveis'], $id]);
        $this->salvarExtras($id, $v);
    }

    /** O responsavel do cliente precisa ser um usuario ativo da equipe. */
    private function responsavelValido(int $id): int
    {
        $existe = $this->pdo->prepare("SELECT 1 FROM usuarios WHERE id = ? AND papel IN ('gestor','admin')");
        $existe->execute([$id]);

        if (!$existe->fetchColumn()) {
            throw new InvalidArgumentException('Escolha um responsável válido.');
        }

        return $id;
    }

    public function excluir(array $actor, int $id): void
    {
        $this->buscar($actor, $id);
        // pedido do dono (17/11/2026): as tarefas em aberto do cliente vao junto; as concluidas ficam, sem cliente, para o historico
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare("DELETE FROM tarefas WHERE cliente_id = ? AND status_id IN (SELECT id FROM status WHERE tipo != 'fechado')")->execute([$id]);
            $this->pdo->prepare('DELETE FROM clientes WHERE id = ?')->execute([$id]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ---------- notas ----------

    /** Mais recente primeiro. */
    public function notas(array $actor, int $id): array
    {
        $this->buscar($actor, $id);
        $st = $this->pdo->prepare('SELECT id, autor, texto, origem, criado_em FROM cliente_notas WHERE cliente_id = ? AND excluida = 0 ORDER BY id DESC');
        $st->execute([$id]);
        $notas = $st->fetchAll();

        foreach ($notas as &$n) {
            $n['minha'] = $this->podeMexerNaNota($actor, $n);
        }

        return $notas;
    }

    /** Quem escreveu a nota (ou o administrador) pode editar e excluir. Pedido do dono, 24/11/2026. */
    private function podeMexerNaNota(array $actor, array $nota): bool
    {
        return $actor['papel'] === 'admin' || ((string) $nota['autor'] !== '' && (string) $nota['autor'] === (string) ($actor['nome'] ?? ''));
    }

    private function notaDoCliente(array $actor, int $clienteId, int $notaId): array
    {
        $this->buscar($actor, $clienteId);
        $st = $this->pdo->prepare('SELECT id, autor, texto, origem FROM cliente_notas WHERE id = ? AND cliente_id = ? AND excluida = 0');
        $st->execute([$notaId, $clienteId]);
        $nota = $st->fetch();

        if ($nota === false) {
            throw new RuntimeException('Nota não encontrada.');
        }

        if (!$this->podeMexerNaNota($actor, $nota)) {
            throw new AcessoNegado('Só quem escreveu a nota pode mudar ou excluir.');
        }

        return $nota;
    }

    public function notaEditar(array $actor, int $clienteId, int $notaId, string $texto): void
    {
        $this->notaDoCliente($actor, $clienteId, $notaId);
        $texto = trim($texto);

        if ($texto === '' || mb_strlen($texto) > self::NOTA_MAX) {
            throw new InvalidArgumentException('Escreva a nota (até ' . self::NOTA_MAX . ' caracteres).');
        }

        $this->pdo->prepare('UPDATE cliente_notas SET texto = ? WHERE id = ?')->execute([$texto, $notaId]);
    }

    public function notaExcluir(array $actor, int $clienteId, int $notaId): void
    {
        $this->notaDoCliente($actor, $clienteId, $notaId);
        $this->pdo->prepare('UPDATE cliente_notas SET excluida = 1 WHERE id = ?')->execute([$notaId]);
    }

    public function notaAdicionar(array $actor, int $id, string $texto): void
    {
        $this->buscar($actor, $id);
        $texto = trim($texto);

        if ($texto === '' || mb_strlen($texto) > self::NOTA_MAX) {
            throw new InvalidArgumentException('Escreva a nota (até ' . self::NOTA_MAX . ' caracteres).');
        }

        $this->pdo->prepare("INSERT INTO cliente_notas (cliente_id, autor, texto, origem, criado_em) VALUES (?, ?, ?, 'manual', ?)")->execute([$id, (string) ($actor['nome'] ?? ''), $texto, date(DATE_ATOM)]);
    }

    /** Nota vinda de fora (ClickUp). Devolve true se era nova. */
    public function notaImportada(int $clienteId, string $autor, string $texto, string $origem, string $origemId, string $criadoEm): bool
    {
        $st = $this->pdo->prepare('INSERT OR IGNORE INTO cliente_notas (cliente_id, autor, texto, origem, origem_id, criado_em) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([$clienteId, mb_substr($autor, 0, 120), mb_substr($texto, 0, self::NOTA_MAX), $origem, $origemId, $criadoEm]);

        return $st->rowCount() === 1;
    }

    // ---------- apoio ----------

    private function validar(array $d): array
    {
        $nome = trim((string) ($d['nome'] ?? ''));

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException('Informe o nome do cliente (até 120 caracteres).');
        }

        $dias = $d['dias'] ?? [];
        $dias = is_string($dias) ? array_filter(explode(',', $dias), 'strlen') : (array) $dias;

        foreach ($dias as $dia) {
            if (!in_array($dia, Rotina::DIAS, true)) {
                throw new InvalidArgumentException('O dia "' . $dia . '" não é válido (use segunda a sexta).');
            }
        }

        $dias = array_values(array_intersect(Rotina::DIAS, $dias));
        $turno = (string) ($d['turno'] ?? 'manha');

        if (!in_array($turno, Rotina::TURNOS, true)) {
            throw new InvalidArgumentException('Escolha um turno válido.');
        }

        $status = (string) ($d['status'] ?? 'ativo');

        if (!in_array($status, array_column($this->situacoes(), 'id'), true)) {
            throw new InvalidArgumentException('Escolha um status válido.');
        }

        $link = trim((string) ($d['link'] ?? ''));

        if ($link !== '' && !preg_match('#^https?://#i', $link)) {
            throw new InvalidArgumentException('O link precisa começar com http:// ou https://.');
        }

        $email = trim((string) ($d['contato_email'] ?? ''));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail de contato válido.');
        }

        $plataformas = $d['plataformas'] ?? [];
        $plataformas = is_string($plataformas) ? array_filter(explode(',', $plataformas), 'strlen') : (array) $plataformas;

        foreach ($plataformas as $p) {
            if (!in_array($p, self::PLATAFORMAS, true)) {
                throw new InvalidArgumentException('A plataforma "' . $p . '" não é válida.');
            }
        }

        $plataformas = array_values(array_intersect(self::PLATAFORMAS, $plataformas));

        // entregavel: uma etiqueta da lista (ou nenhuma); valor antigo que nao existe mais vira "sem entregavel"
        $entregaveis = $d['entregaveis'] ?? '';
        $entregaveis = is_array($entregaveis) ? (string) ($entregaveis[0] ?? '') : trim((string) $entregaveis);

        if ($entregaveis !== '' && !in_array($entregaveis, array_column($this->entregaveis(), 'id'), true)) {
            if (array_key_exists('entregaveis', $d) && !array_key_exists('id', $d)) {
                throw new InvalidArgumentException('Escolha um entregável da lista.');
            }

            $entregaveis = '';
        }

        $curtos = [];

        foreach (['empresa' => 120, 'descricao' => 500, 'contato_nome' => 120, 'contato_telefone' => 30, 'orcamento' => 60] as $campo => $max) {
            $valor = trim((string) ($d[$campo] ?? ''));

            if (mb_strlen($valor) > $max) {
                throw new InvalidArgumentException('O campo ' . $campo . ' é muito longo (máximo ' . $max . ' caracteres).');
            }

            $curtos[$campo] = $valor;
        }

        $observacoes = trim((string) ($d['observacoes'] ?? ''));

        if (mb_strlen($observacoes) > self::OBSERVACOES_MAX || mb_strlen($link) > 500) {
            throw new InvalidArgumentException('Texto muito longo nas observações ou no link (observações até ' . self::OBSERVACOES_MAX . ' caracteres).');
        }

        // CNPJ com 14 numeros, guardado ja formatado (00.000.000/0000-00); cidade livre; estado da lista
        $cnpj = self::formatarDocumento((string) ($d['cnpj'] ?? ''));

        if ($cnpj === null) {
            throw new InvalidArgumentException('Informe o CNPJ (14 números) ou o CPF (11 números).');
        }
        $cidade = trim((string) ($d['cidade'] ?? ''));

        if (mb_strlen($cidade) > 80) {
            throw new InvalidArgumentException('O nome da cidade é muito longo (máximo 80 caracteres).');
        }

        $estado = strtoupper(trim((string) ($d['estado'] ?? '')));

        if ($estado !== '' && !in_array($estado, self::UFS, true)) {
            throw new InvalidArgumentException('Escolha um estado válido.');
        }

        return $this->validarExtras($d) + ['entregaveis' => $entregaveis, 'cnpj' => $cnpj, 'cidade' => $cidade, 'estado' => $estado, 'nome' => $nome, 'link' => $link, 'dias' => $dias, 'turno' => $turno, 'status' => $status, 'contato_email' => $email, 'plataformas' => $plataformas, 'observacoes' => $observacoes] + $curtos;
    }

    /** Campo "CNPJ / CPF" (pedido do dono 30/11/2026): 14 numeros = CNPJ, 11 = CPF, vazio = ''. Outro tamanho = null (invalido). */
    public static function formatarDocumento(string $valor): ?string
    {
        $n = (string) preg_replace('/\D/', '', $valor);

        return match (strlen($n)) {
            0 => '',
            14 => substr($n, 0, 2) . '.' . substr($n, 2, 3) . '.' . substr($n, 5, 3) . '/' . substr($n, 8, 4) . '-' . substr($n, 12, 2),
            11 => substr($n, 0, 3) . '.' . substr($n, 3, 3) . '.' . substr($n, 6, 3) . '-' . substr($n, 9, 2),
            default => null,
        };
    }

    /** Dados da ficha usados pelos formularios dos agentes (aba Agentes, 27/11/2026). */
    /**
     * Acompanhamento do cliente (campos da lista Rotina no ClickUp, 02/12/2026). Otimizacao volta para "Nao feita" toda segunda
     * e Alinhamento todo dia 1 (o "Reset Semanal" do ClickUp, agora automatico).
     */
    public const ACOMPANHAMENTO = [
        'alinhamento' => ['Alinhamento mensal', ['feita' => 'Feita', 'agendada' => 'Agendada', 'nao_feita' => 'Não feita']],
        'otimizacao' => ['Otimização da semana', ['feita' => 'Feita', 'aguardando' => 'Aguardando', 'nao_feita' => 'Não feita', 'analisar' => 'Analisar']],
        'gravacao' => ['Gravação Videomaker', ['nosso' => 'Tem / Nosso', 'terceirizado' => 'Tem / Terceirizado', 'nao_tem' => 'Não tem']],
        'site' => ['Site', ['tem' => 'Tem', 'nao_tem' => 'Não tem']],
        'dominio' => ['Domínio de site', ['tem' => 'Tem', 'nao_tem' => 'Não tem']],
        'traqueamento' => ['Traqueamento do site', ['feito' => 'Feito', 'falta' => 'Falta concluir', 'nao_feito' => 'Não feito', 'sem_site' => 'Não tem site']],
    ];

    public function salvarAcompanhamento(array $actor, int $id, string $campo, string $valor): void
    {
        $this->buscar($actor, $id);

        if (!isset(self::ACOMPANHAMENTO[$campo]) || ($valor !== '' && !isset(self::ACOMPANHAMENTO[$campo][1][$valor]))) {
            throw new InvalidArgumentException('Opção inválida.');
        }

        $this->pdo->prepare('UPDATE clientes SET acomp_' . $campo . ' = ?, atualizado_em = ? WHERE id = ?')->execute([$valor, date(DATE_ATOM), $id]);
    }

    /** Segunda: otimizacao volta para "Nao feita"; dia 1: alinhamento tambem. Uma vez por semana/mes. */
    public static function resetAcompanhamento(PDO $pdo, DateTimeImmutable $agora): void
    {
        $marcas = ['otimizacao' => $agora->format('o-W'), 'alinhamento' => $agora->format('Y-m')];
        $quando = ['otimizacao' => (int) $agora->format('N') === 1, 'alinhamento' => (int) $agora->format('j') === 1];

        foreach ($marcas as $campo => $marca) {
            $st = $pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
            $st->execute(['reset_' . $campo]);

            if (!$quando[$campo] || $st->fetchColumn() === $marca) {
                continue;
            }

            $pdo->exec('UPDATE clientes SET acomp_' . $campo . " = 'nao_feita' WHERE acomp_" . $campo . " != ''");
            $pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['reset_' . $campo, $marca]);
        }
    }

    /**
     * Conta Google Ads gravada pelo escritório (a ficha tinha, a Rotina não; 16/12/2026).
     * Preenche vazio; conta diferente já preenchida só troca com $substituir. Grava como 123-456-7890.
     */
    public function definirContaGoogle(int $id, string $conta, bool $substituir = false): array
    {
        $d = (string) preg_replace('/\D/', '', $conta);

        if (strlen($d) !== 10) {
            throw new InvalidArgumentException('O ID do Google Ads tem 10 números (ex.: 123-456-7890).');
        }

        $st = $this->pdo->prepare('SELECT google_ads_id FROM clientes WHERE id = ?');
        $st->execute([$id]);
        $antes = $st->fetchColumn();

        if ($antes === false) {
            throw new InvalidArgumentException('Cliente não encontrado: ' . $id . '.');
        }

        $antes = (string) $antes;
        $depois = substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6);

        if (preg_replace('/\D/', '', $antes) === $d) {
            return ['antes' => $antes, 'depois' => $antes, 'mudou' => false];
        }

        if ($antes !== '' && !$substituir) {
            throw new InvalidArgumentException('O cliente já tem outra conta Google (' . $antes . '). Para trocar, mande substituir: true.');
        }

        $this->pdo->prepare('UPDATE clientes SET google_ads_id = ? WHERE id = ?')->execute([$depois, $id]);

        return ['antes' => $antes, 'depois' => $depois, 'mudou' => true];
    }

    public const CAMPOS_AGENTES = [
        'meta_conta_id' => 40, 'meta_paginas' => 1000, 'google_ads_id' => 20, 'whatsapp_comercial' => 30,
        'dominio' => 120, 'cores' => 200, 'logo' => 500, 'endereco' => 300, 'horario' => 200,
    ];

    private function salvarExtras(int $id, array $v): void
    {
        $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys(self::CAMPOS_AGENTES)));
        $args = array_map(static fn (string $c): string => $v[$c] ?? '', array_keys(self::CAMPOS_AGENTES));
        $this->pdo->prepare('UPDATE clientes SET ' . $sets . ' WHERE id = ?')->execute([...$args, $id]);
    }

    private function validarExtras(array $d): array
    {
        $r = [];

        foreach (self::CAMPOS_AGENTES as $campo => $max) {
            $valor = trim((string) ($d[$campo] ?? ''));

            if (mb_strlen($valor) > $max) {
                throw new InvalidArgumentException('O campo ' . $campo . ' é muito longo (máximo ' . $max . ' caracteres).');
            }

            $r[$campo] = $valor;
        }

        if ($r['meta_conta_id'] !== '' && !preg_match('/^(act_)?\d{5,20}$/', $r['meta_conta_id'])) {
            throw new InvalidArgumentException('O ID da conta Meta tem só números (pode começar com act_).');
        }

        if ($r['google_ads_id'] !== '' && !preg_match('/^\d{3}-?\d{3}-?\d{4}$/', $r['google_ads_id'])) {
            throw new InvalidArgumentException('O ID do Google Ads tem 10 números (ex.: 123-456-7890).');
        }

        $zap = preg_replace('/\D/', '', $r['whatsapp_comercial']);

        if ($r['whatsapp_comercial'] !== '' && (strlen((string) $zap) < 10 || strlen((string) $zap) > 13)) {
            throw new InvalidArgumentException('O WhatsApp comercial precisa ter DDD e número.');
        }

        if ($r['dominio'] !== '' && !preg_match('/^(https?:\/\/)?([a-z0-9-]+\.)+[a-z]{2,}(\/.*)?$/i', $r['dominio'])) {
            throw new InvalidArgumentException('Informe um domínio válido (ex.: site.com.br).');
        }

        if ($r['logo'] !== '' && !preg_match('#^https?://#i', $r['logo'])) {
            throw new InvalidArgumentException('O link da logo precisa começar com http:// ou https://.');
        }

        return $r;
    }

    private function formatar(array $c): array
    {
        $c['id'] = (int) $c['id'];
        $c['gestor_id'] = (int) $c['gestor_id'];
        $c['dias'] = $c['dias'] === '' ? [] : explode(',', (string) $c['dias']);
        $c['plataformas'] = $c['plataformas'] === '' ? [] : explode(',', (string) $c['plataformas']);
        $c['entregaveis'] = (string) ($c['entregaveis'] ?? '');
        $c['em_onboarding'] = (int) ($c['em_onboarding'] ?? 0);
        $c['slug'] = (string) ($c['slug'] ?? '');
        $ob = json_decode((string) ($c['onboarding'] ?? ''), true);
        $c['onboarding'] = is_array($ob) ? $ob : [];

        return $c;
    }
}
