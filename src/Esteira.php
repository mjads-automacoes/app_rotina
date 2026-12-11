<?php

declare(strict_types=1);

/**
 * Esteiras (mapa do dono, 02/12/2026). "social" = Esteira de Social Media (aba Designer); "video" = Esteira de Video Maker.
 * Cada cliente tem um cartao por esteira, numa coluna, com o responsavel (designer / video maker) e um dia da semana
 * na rotina dele. Social Media: Re-Branding -> A fazer -> Feito -> Alteracao -> Aprovado; o Re-Branding vale so ate a
 * primeira aprovacao. O cartao social guarda o post da semana (campo semana = segunda ISO); toda semana, no dia do cliente,
 * o post da semana passada vai para esteira_historico e o cartao recomeca em "A produzir" (novo ciclo).
 */
final class Esteira
{
    public const TIPOS = ['social' => 'Esteira de Social Media', 'video' => 'Esteira de Video Maker'];
    /** aba que libera cada esteira (a pessoa responsavel precisa ter a aba). */
    public const ABA = ['social' => 'designer', 'video' => 'video_maker'];
    private const COLUNAS_PADRAO = [
        'social' => [
            // igual ao "Kanban · Social Media" do ClickUp (campo "Etapa social"), pedido do dono 02/12/2026
            ['id' => 'a_produzir', 'nome' => 'A produzir', 'cor' => '#b6b6ff'],
            ['id' => 'em_producao', 'nome' => 'Em produção', 'cor' => '#edadc8'],
            ['id' => 'falta_dado', 'nome' => 'Falta dado', 'cor' => '#cecece'],
            ['id' => 'aprovacao', 'nome' => 'Aprovação do designer', 'cor' => '#aec0f5'],
            ['id' => 'com_cliente', 'nome' => 'Com o cliente', 'cor' => '#96c7f2'],
            ['id' => 'ajuste', 'nome' => 'Ajuste', 'cor' => '#92ceac'],
            ['id' => 'agendado', 'nome' => 'Agendado', 'cor' => '#646464'],
            ['id' => 'publicado', 'nome' => 'Publicado', 'cor' => '#2ecc71'],
            ['id' => 'cancelado', 'nome' => 'Cancelado', 'cor' => '#6647f0'],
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

    /**
     * Cartoes da esteira (com nome do cliente e do responsavel). Social Media: quem tem a aba da esteira ve todos (pedido do
     * dono 10/12/2026, para o Pablo acompanhar); Video Maker: responsavel nao-admin ve so os dele. Mexer continua so admin,
     * aba Clientes ou o responsavel (pode_editar).
     */
    public function cartoes(array $actor, string $tipo, ?int $responsavel = null): array
    {
        $sql = 'SELECT e.*, c.nome AS cliente_nome, c.status AS cliente_status, u.nome AS responsavel_nome FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            LEFT JOIN usuarios u ON u.id = e.responsavel_id WHERE e.tipo = ? AND c.status != \'desligado\'';
        $args = [self::tipo($tipo)];

        if (!self::veTudo($actor, $tipo)) {
            $sql .= ' AND e.responsavel_id = ?';
            $args[] = (int) $actor['id'];
        } elseif ($responsavel !== null) {
            $sql .= ' AND e.responsavel_id = ?';
            $args[] = $responsavel;
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY c.nome COLLATE NOCASE');
        $st->execute($args);

        $artes = $this->pdo->prepare('SELECT id, criado_em FROM esteira_artes WHERE esteira_id = ? AND semana = ?');

        return array_map(function (array $e) use ($artes, $actor): array {
            $artes->execute([$e['id'], (string) $e['semana']]);
            $arte = $artes->fetch();

            return ['arte_id' => $arte === false ? null : (int) $arte['id'], 'arte_v' => $arte === false ? null : (string) $arte['criado_em'],
                'pode_editar' => self::podeEditar($actor, $e)] + self::cartaoParaTela($e);
        }, $st->fetchAll());
    }

    private static function cartaoParaTela(array $e): array
    {
        return ['id' => (int) $e['id'], 'tipo' => $e['tipo'], 'cliente_id' => (int) $e['cliente_id'], 'cliente_nome' => $e['cliente_nome'],
            'coluna' => $e['coluna'], 'responsavel_id' => $e['responsavel_id'] === null ? null : (int) $e['responsavel_id'], 'responsavel_nome' => $e['responsavel_nome'],
            'dia' => (string) $e['dia'], 'rebranding' => (int) $e['rebranding'] === 1, 'link' => (string) $e['link'], 'observacao' => (string) $e['observacao'],
            'proxima_data' => $e['proxima_data'], 'aprovado_em' => $e['aprovado_em'], 'atualizado_em' => $e['atualizado_em'],
            'semana' => $e['semana'], 'etapa_em' => $e['etapa_em'], 'entregue_em' => $e['entregue_em']];
    }

    public const ARTE_MAX = 600000;

    /** Guarda a arte do post (JPG, PNG ou WebP em base64) da semana; na mesma semana troca a imagem e mantem o id. */
    public function salvarArte(int $esteiraId, string $semana, string $base64): int
    {
        $erro = new InvalidArgumentException('Arte inválida: mande JPG, PNG ou WebP de até 600 KB.');
        $bin = base64_decode(trim($base64), true);

        if ($bin === false || $bin === '' || strlen($bin) > self::ARTE_MAX) {
            throw $erro;
        }

        $info = @getimagesizefromstring($bin);

        if ($info === false || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || $this->obter($esteiraId) === null) {
            throw $erro;
        }

        $st = $this->pdo->prepare('INSERT INTO esteira_artes (esteira_id, semana, mime, dados, criado_em) VALUES (?, ?, ?, ?, ?)
            ON CONFLICT(esteira_id, semana) DO UPDATE SET mime = excluded.mime, dados = excluded.dados, criado_em = excluded.criado_em');
        $st->bindValue(1, $esteiraId, PDO::PARAM_INT);
        $st->bindValue(2, $semana);
        $st->bindValue(3, $info['mime']);
        $st->bindValue(4, $bin, PDO::PARAM_LOB);
        $st->bindValue(5, (new DateTimeImmutable('now'))->format(DATE_ATOM));
        $st->execute();
        $q = $this->pdo->prepare('SELECT id FROM esteira_artes WHERE esteira_id = ? AND semana = ?');
        $q->execute([$esteiraId, $semana]);

        return (int) $q->fetchColumn();
    }

    /** Arte para servir ao navegador, ou null se nao existe. Mesma visibilidade dos cartoes. */
    public function arte(array $actor, int $arteId): ?array
    {
        $st = $this->pdo->prepare('SELECT esteira_id, mime, dados FROM esteira_artes WHERE id = ?');
        $st->execute([$arteId]);
        $a = $st->fetch();

        if ($a === false) {
            return null;
        }

        $this->podeVer($actor, (int) $a['esteira_id']);

        return ['mime' => (string) $a['mime'], 'dados' => is_resource($a['dados']) ? (string) stream_get_contents($a['dados']) : (string) $a['dados']];
    }

    /** Posts de semanas passadas do cartao, do mais novo para o mais velho. */
    public function historico(array $actor, int $esteiraId, int $limite = 8): array
    {
        $this->podeVer($actor, $esteiraId);
        $nomes = array_column($this->colunas('social'), 'nome', 'id');
        $st = $this->pdo->prepare('SELECT h.semana, h.etapa, h.link, h.legenda, h.arte_id, h.entregue_em, a.criado_em AS arte_v FROM esteira_historico h LEFT JOIN esteira_artes a ON a.id = h.arte_id WHERE h.esteira_id = ? ORDER BY h.semana DESC LIMIT ?');
        $st->bindValue(1, $esteiraId, PDO::PARAM_INT);
        $st->bindValue(2, max(1, $limite), PDO::PARAM_INT);
        $st->execute();

        return array_map(static fn (array $h): array => ['semana' => $h['semana'], 'etapa' => $h['etapa'], 'etapa_nome' => (string) ($nomes[$h['etapa']] ?? $h['etapa']),
            'link' => (string) $h['link'], 'legenda' => (string) $h['legenda'], 'arte_id' => $h['arte_id'] === null ? null : (int) $h['arte_id'], 'arte_v' => $h['arte_v'] === null ? null : (string) $h['arte_v'], 'entregue_em' => $h['entregue_em']], $st->fetchAll());
    }

    /** Posts da semana passada que ficaram no historico sem publicar (fora "Publicado" e "Cancelado"). Mesma visibilidade dos cartoes. */
    public function pendentesDaSemanaPassada(array $actor, DateTimeImmutable $agora): array
    {
        $passada = (new DateTimeImmutable(self::semanaDe($agora)))->modify('-7 days')->format('Y-m-d');
        $sql = "SELECT e.id, e.dia, h.etapa, c.nome AS cliente_nome FROM esteira_historico h JOIN esteira e ON e.id = h.esteira_id JOIN clientes c ON c.id = e.cliente_id
            WHERE e.tipo = 'social' AND c.status != 'desligado' AND h.semana = ? AND h.etapa NOT IN ('publicado', 'cancelado')";
        $args = [$passada];

        if (!self::veTudo($actor, 'social')) {
            $sql .= ' AND e.responsavel_id = ?';
            $args[] = (int) $actor['id'];
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY c.nome COLLATE NOCASE');
        $st->execute($args);
        $nomes = array_column($this->colunas('social'), 'nome', 'id');

        return array_map(static fn (array $h): array => ['cliente_nome' => $h['cliente_nome'], 'dia' => (string) $h['dia'],
            'etapa_nome' => (string) ($nomes[$h['etapa']] ?? $h['etapa']), 'esteira_id' => (int) $h['id']], $st->fetchAll());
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
        // Social Media: sempre comeca em "A produzir"; cliente novo leva o selo Re-Branding ate o 1o "Publicado"
        $coluna = $this->colunas($tipo)[0]['id'];
        $agora = date(DATE_ATOM);
        $this->pdo->prepare('INSERT INTO esteira (tipo, cliente_id, coluna, responsavel_id, dia, rebranding, link, observacao, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, \'\', \'\', ?, ?)')
            ->execute([$tipo, $clienteId, $coluna, $responsavel, $responsavel !== null ? $this->diaMaisVazio($tipo, $responsavel) : '', $tipo === 'social' && $novo ? 1 : 0, $agora, $agora]);

        $id = (int) $this->pdo->lastInsertId();

        // Video Maker: o Agente Diretor avisa o grupo (texto provisório, "template a definir" no mapa do dono)
        // so para cliente novo (onboarding): puxar os clientes antigos pelos entregaveis nao enche o grupo de mensagens
        if ($tipo === 'video' && $novo) {
            $c = $this->pdo->prepare('SELECT nome FROM clientes WHERE id = ?');
            $c->execute([$clienteId]);
            $dia = (string) ($this->obter($id)['dia'] ?? '');
            $this->avisar('entrada:' . $id, $clienteId, strtr($this->modelos()['entrada'], ['{cliente}' => (string) $c->fetchColumn(), '{dia}' => $dia !== '' ? self::NOME_DIA[$dia] : 'a definir']));
        }

        return $id;
    }

    /** Textos dos avisos do grupo (o "template a definir" do mapa): o dono edita na aba Video Maker. */
    public const MODELOS_PADRAO = [
        'entrada' => '🎬 Cliente novo na esteira de Video Maker: {cliente}. Dia na agenda: {dia}.',
        'lembrete' => '⏰ Faltam {dias} dias para a próxima captação de {cliente} ({data}).',
    ];

    public function modelos(): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['aviso_modelos']);
        $v = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return (is_array($v) ? array_intersect_key($v, self::MODELOS_PADRAO) : []) + self::MODELOS_PADRAO;
    }

    public function salvarModelos(array $actor, array $d): array
    {
        self::exigirAdmin($actor);
        $novo = [];

        foreach (self::MODELOS_PADRAO as $k => $padrao) {
            $t = trim((string) ($d[$k] ?? ''));
            if (mb_strlen($t) > 1000) {
                throw new InvalidArgumentException('Texto muito longo (máximo 1000 caracteres).');
            }
            $novo[$k] = $t === '' ? $padrao : $t;
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['aviso_modelos', json_encode($novo, JSON_UNESCAPED_UNICODE)]);

        return $novo;
    }

    private const NOME_DIA = ['segunda' => 'segunda-feira', 'terca' => 'terça-feira', 'quarta' => 'quarta-feira', 'quinta' => 'quinta-feira', 'sexta' => 'sexta-feira'];

    /**
     * Colunas editaveis da esteira de Video Maker (pedido do dono, 02/12/2026): renomear, cor, ordem, criar e excluir (so vazia).
     * Os ids "gravado" (pede o link e marca a proxima gravacao em 30 dias) continuam valendo mesmo renomeados.
     */
    public function salvarColunas(array $actor, string $tipo, array $lista): array
    {
        self::exigirAdmin($actor);

        self::tipo($tipo);

        $atuais = array_column($this->colunas($tipo), null, 'id');
        $nova = [];

        foreach (array_slice($lista, 0, 15) as $c) {
            $nome = trim((string) ($c['nome'] ?? ''));
            $cor = strtolower(trim((string) ($c['cor'] ?? '#8f99a3')));

            if ($nome === '' || mb_strlen($nome) > 30) {
                throw new InvalidArgumentException('Cada coluna precisa de um nome (até 30 caracteres).');
            }

            $id = (string) ($c['id'] ?? '');
            $id = isset($atuais[$id]) ? $id : 'c' . bin2hex(random_bytes(4));
            $nova[] = ['id' => $id, 'nome' => $nome, 'cor' => preg_match('/^#[0-9a-f]{6}$/', $cor) ? $cor : '#8f99a3'];
        }

        if (count($nova) < 2) {
            throw new InvalidArgumentException('A esteira precisa de pelo menos 2 colunas.');
        }

        foreach (array_diff(array_keys($atuais), array_column($nova, 'id')) as $saiu) {
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM esteira WHERE tipo = ? AND coluna = ?');
            $st->execute([$tipo, $saiu]);

            if ((int) $st->fetchColumn() > 0) {
                throw new InvalidArgumentException('A coluna "' . $atuais[$saiu]['nome'] . '" tem clientes: mova-os antes de excluir.');
            }
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['esteira_colunas:' . $tipo, json_encode($nova, JSON_UNESCAPED_UNICODE)]);

        return $nova;
    }

    /** Aviso para o grupo (fila lida pelo OpenClaw da chave geral do Escritorio). Chave unica: o mesmo aviso nao repete. */
    public function avisar(string $chave, ?int $clienteId, string $texto): void
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO avisos (chave, grupo, cliente_id, texto, criado_em) VALUES (?, \'video_maker\', ?, ?, ?)')
            ->execute([$chave, $clienteId, $texto, date(DATE_ATOM)]);
    }

    public function avisos(bool $soPendentes = true, int $limite = 50): array
    {
        $st = $this->pdo->query('SELECT a.id, a.grupo, a.cliente_id, c.nome AS cliente_nome, a.texto, a.criado_em, a.enviado_em FROM avisos a LEFT JOIN clientes c ON c.id = a.cliente_id'
            . ($soPendentes ? ' WHERE a.enviado_em IS NULL' : '') . ' ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limite)));

        return array_map(static fn (array $a): array => ['id' => (int) $a['id'], 'grupo' => $a['grupo'], 'cliente' => $a['cliente_nome'], 'texto' => $a['texto'], 'criado_em' => $a['criado_em'], 'enviado_em' => $a['enviado_em']], $st->fetchAll());
    }

    public function marcarAvisoEnviado(int $id): bool
    {
        $st = $this->pdo->prepare('UPDATE avisos SET enviado_em = ? WHERE id = ? AND enviado_em IS NULL');
        $st->execute([date(DATE_ATOM), $id]);

        return $st->rowCount() === 1;
    }

    /**
     * Video Maker: lembretes no grupo faltando 15, 10 e 5 dias para a proxima captacao (uma vez cada). Aos 15 dias o cartao
     * que estava na ultima coluna volta para a primeira, para o video maker agendar. Devolve quantos avisos criou.
     */
    public function lembretes(DateTimeImmutable $agora): int
    {
        $hoje = $agora->format('Y-m-d');
        $cols = array_column($this->colunas('video'), 'id');
        $n = 0;
        $st = $this->pdo->query("SELECT e.id, e.cliente_id, e.coluna, e.proxima_data, c.nome FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            WHERE e.tipo = 'video' AND e.proxima_data IS NOT NULL AND c.status != 'desligado'");

        foreach ($st->fetchAll() as $e) {
            $faltam = (int) (new DateTimeImmutable($hoje))->diff(new DateTimeImmutable((string) $e['proxima_data']))->format('%r%a');

            foreach ([5, 10, 15] as $d) {
                if ($faltam <= $d && $faltam > 0) {
                    $this->avisar('lembrete:' . $e['id'] . ':' . $e['proxima_data'] . ':' . $d, (int) $e['cliente_id'],
                        strtr($this->modelos()['lembrete'], ['{dias}' => (string) $faltam, '{cliente}' => (string) $e['nome'], '{data}' => date('d/m', (int) strtotime((string) $e['proxima_data']))]));
                    $n += (int) $this->pdo->query('SELECT changes()')->fetchColumn();
                    break;
                }
            }

            if ($faltam <= 15 && $e['coluna'] === end($cols)) {
                $this->pdo->prepare('UPDATE esteira SET coluna = ?, atualizado_em = ? WHERE id = ?')->execute([$cols[0], date(DATE_ATOM), $e['id']]);
            }
        }

        return $n;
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

        // Video Maker: "Gravado" so com o link do material; a proxima gravacao fica marcada para 30 dias depois
        if ($e['tipo'] === 'video' && $coluna === 'gravado' && $e['coluna'] !== 'gravado') {
            if (trim((string) $e['link']) === '') {
                throw new InvalidArgumentException('Anexe o link do material gravado (clique no cliente) antes de mover para "Gravado".');
            }

            $this->pdo->prepare('UPDATE esteira SET proxima_data = ? WHERE id = ?')->execute([(new DateTimeImmutable('today'))->modify('+30 days')->format('Y-m-d'), $id]);
        }

        $aprovado = $e['tipo'] === 'social' && $coluna === 'publicado';
        $semana = $e['tipo'] === 'social' ? self::semanaDe(new DateTimeImmutable('now')) : null;
        $this->pdo->prepare('UPDATE esteira SET coluna = ?, rebranding = CASE WHEN ? THEN 0 ELSE rebranding END, aprovado_em = CASE WHEN ? THEN ? ELSE aprovado_em END,
            semana = CASE WHEN ? IS NOT NULL THEN COALESCE(semana, ?) ELSE semana END, etapa_em = ?, atualizado_em = ? WHERE id = ?')
            ->execute([$coluna, $aprovado ? 1 : 0, $aprovado ? 1 : 0, date(DATE_ATOM), $semana, $semana, date(DATE_ATOM), date(DATE_ATOM), $id]);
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
        $proxima = $e['proxima_data'];

        if (array_key_exists('proxima_data', $d)) {
            $v = trim((string) $d['proxima_data']);
            $proxima = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        }

        $link = mb_substr($link, 0, 500);
        // social: mexer no link ou na observacao e mexer no post desta semana
        $semana = $e['tipo'] === 'social' && ($link !== (string) $e['link'] || $obs !== (string) $e['observacao']) ? self::semanaDe(new DateTimeImmutable('now')) : null;
        $this->pdo->prepare('UPDATE esteira SET responsavel_id = ?, dia = ?, link = ?, observacao = ?, proxima_data = ?, semana = COALESCE(semana, ?), atualizado_em = ? WHERE id = ?')
            ->execute([$responsavel, $dia, $link, $obs, $proxima, $semana, date(DATE_ATOM), $id]);
    }

    public function remover(array $actor, int $id): void
    {
        self::exigirAdmin($actor);
        $this->pdo->prepare('DELETE FROM esteira WHERE id = ?')->execute([$id]);
    }

    // ---------- agente de Social Media pelo MCP (02/12/2026) ----------
    // O agente so trabalha nas etapas de producao: pega (Em producao), avisa que falta dado (Falta dado) e entrega para a
    // aprovacao do designer (link da arte + legenda). Daí em diante (cliente, agendar, publicar) e com a equipe.
    private const ETAPAS_DO_AGENTE = ['a_produzir', 'em_producao', 'falta_dado', 'ajuste'];

    /** Posts da semana de um dia (padrao: hoje), com a ficha do cliente para criar o post. */
    public function paraAgente(string $dia): array
    {
        $dia = in_array($dia, Rotina::DIAS, true) ? $dia : '';
        $st = $this->pdo->prepare("SELECT e.id, e.coluna, e.dia, e.semana, e.rebranding, e.link, e.observacao, c.id AS cliente_id, c.link AS cliente_link, c.nome, c.cores, c.logo, c.endereco, c.horario,
            c.whatsapp_comercial, c.dominio, c.descricao, c.observacoes FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            WHERE e.tipo = 'social' AND c.status != 'desligado'" . ($dia !== '' ? ' AND e.dia = ?' : '') . ' ORDER BY c.nome COLLATE NOCASE');
        $st->execute($dia !== '' ? [$dia] : []);
        $nomes = array_column($this->colunas('social'), 'nome', 'id');

        return array_map(static fn (array $e): array => ['id' => (int) $e['id'], 'cliente_id' => (int) $e['cliente_id'], 'cliente' => $e['nome'], 'etapa' => $nomes[$e['coluna']] ?? $e['coluna'], 'coluna' => $e['coluna'],
            'pode_trabalhar' => in_array($e['coluna'], self::ETAPAS_DO_AGENTE, true), 'dia' => $e['dia'], 'semana' => $e['semana'], 're_branding' => (int) $e['rebranding'] === 1,
            'link' => $e['link'], 'observacao' => $e['observacao'], 'ficha' => array_filter(['cores' => $e['cores'], 'logo' => $e['logo'], 'endereco' => $e['endereco'],
                'horario' => $e['horario'], 'whatsapp' => $e['whatsapp_comercial'], 'site' => $e['dominio'], 'descricao' => $e['descricao'], 'observacoes' => $e['observacoes'], 'link' => $e['cliente_link']])], $st->fetchAll());
    }

    /** Acao do agente num post: comecar | falta_dado | entregar. */
    public function agente(int $id, string $acao, string $texto = '', string $link = '', string $arteBase64 = ''): array
    {
        $e = $this->obter($id);

        if ($e === null || $e['tipo'] !== 'social') {
            throw new InvalidArgumentException('Post não encontrado na esteira de Social Media.');
        }

        if (!in_array($e['coluna'], self::ETAPAS_DO_AGENTE, true)) {
            throw new InvalidArgumentException('Esse post já está com a equipe (etapa "' . ($this->colunas('social')[array_search($e['coluna'], array_column($this->colunas('social'), 'id'), true)]['nome'] ?? $e['coluna']) . '"). Não mexa.');
        }

        $cols = array_column($this->colunas('social'), 'id');
        $para = ['comecar' => 'em_producao', 'falta_dado' => 'falta_dado', 'entregar' => 'aprovacao'][$acao] ?? null;

        if ($para === null || !in_array($para, $cols, true)) {
            throw new InvalidArgumentException('Ação inválida.');
        }

        $obs = (string) $e['observacao'];
        $linkNovo = (string) $e['link'];

        if ($acao === 'falta_dado') {
            if (trim($texto) === '') {
                throw new InvalidArgumentException('Escreva o que está faltando.');
            }
            $obs = trim('FALTA DADO (' . date('d/m H:i') . '): ' . trim($texto) . "\n\n" . $obs);
        }

        if ($acao === 'entregar') {
            if (!preg_match('#^https?://#i', trim($link))) {
                throw new InvalidArgumentException('Mande o link da arte (Google Drive), começando com https://');
            }
            if (trim($texto) === '') {
                throw new InvalidArgumentException('Mande a legenda do post.');
            }
            $linkNovo = mb_substr(trim($link), 0, 500);
            $obs = trim($texto);
        }

        $agora = date(DATE_ATOM);
        $semanaDeHoje = self::semanaDe(new DateTimeImmutable('now'));
        $semana = $acao === 'entregar' ? (string) ($e['semana'] ?? $semanaDeHoje) : (string) ($e['semana'] ?? '');
        $this->pdo->beginTransaction();

        try {
            if ($acao === 'entregar' && trim($arteBase64) !== '') {
                $this->salvarArte($id, $semana, $arteBase64);
            }

            $this->pdo->prepare('UPDATE esteira SET coluna = ?, link = ?, observacao = ?, etapa_em = ?, entregue_em = CASE WHEN ? THEN ? ELSE entregue_em END,
                semana = CASE WHEN ? THEN COALESCE(semana, ?) ELSE semana END, atualizado_em = ? WHERE id = ?')
                ->execute([$para, $linkNovo, mb_substr($obs, 0, 2000), $agora, $acao === 'entregar' ? 1 : 0, $agora, $acao === 'entregar' ? 1 : 0, $semanaDeHoje, $agora, $id]);
            $this->pdo->commit();
        } catch (Throwable $t) {
            $this->pdo->rollBack();

            throw $t;
        }

        return ['ok' => true, 'id' => $id, 'etapa' => $this->colunas('social')[array_search($para, $cols, true)]['nome'], 'semana' => $acao === 'entregar' ? $semana : ($e['semana'] ?? null)];
    }

    public const ETAPAS_DO_ESCRITORIO = ['com_cliente', 'ajuste', 'agendado', 'publicado', 'cancelado'];

    /** Ordem das etapas entregues: o espelho do escritorio so anda para frente (mesma etapa = nada muda); publicado e cancelado sao finais. */
    private const RANK_ETAPA = ['aprovacao' => 0, 'com_cliente' => 1, 'ajuste' => 1, 'agendado' => 2, 'publicado' => 3, 'cancelado' => 3];

    private static function avanca(string $de, string $para): bool
    {
        if ($de === $para || in_array($de, ['publicado', 'cancelado'], true)) {
            return false;
        }

        return self::RANK_ETAPA[$para] >= (self::RANK_ETAPA[$de] ?? 0);
    }

    /**
     * O escritorio (ClickUp/VPS) espelha no cartao o que aconteceu fora da Rotina. Semana antiga (ja arquivada) atualiza so o historico.
     * So anda para frente (mudou = false quando a etapa pedida e anterior a atual ou o post ja esta publicado/cancelado).
     */
    public function etapaDoEscritorio(int $id, string $semana, string $etapa): array
    {
        if (!in_array($etapa, self::ETAPAS_DO_ESCRITORIO, true)) {
            throw new InvalidArgumentException('Etapa inválida.');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana) !== 1) {
            throw new InvalidArgumentException('Semana inválida (AAAA-MM-DD).');
        }

        $e = $this->obter($id);

        if ($e === null || $e['tipo'] !== 'social') {
            throw new InvalidArgumentException('Post não encontrado na esteira de Social Media.');
        }

        $nome = (string) ($this->colunas('social')[array_search($etapa, array_column($this->colunas('social'), 'id'), true)]['nome'] ?? $etapa);
        $agora = date(DATE_ATOM);

        if ($e['semana'] === null || $e['semana'] === $semana) {
            if (in_array($e['coluna'], ['a_produzir', 'em_producao', 'falta_dado'], true)) {
                throw new InvalidArgumentException('Esse post ainda não foi entregue.');
            }

            if (!self::avanca((string) $e['coluna'], $etapa)) {
                return ['ok' => true, 'id' => $id, 'semana' => $semana, 'etapa' => $nome, 'onde' => 'cartao', 'mudou' => false];
            }

            $publicado = $etapa === 'publicado' ? 1 : 0;
            $this->pdo->prepare('UPDATE esteira SET coluna = ?, rebranding = CASE WHEN ? THEN 0 ELSE rebranding END, aprovado_em = CASE WHEN ? THEN ? ELSE aprovado_em END,
                etapa_em = ?, atualizado_em = ? WHERE id = ?')->execute([$etapa, $publicado, $publicado, $agora, $agora, $agora, $id]);

            return ['ok' => true, 'id' => $id, 'semana' => $semana, 'etapa' => $nome, 'onde' => 'cartao', 'mudou' => true];
        }

        $st = $this->pdo->prepare('SELECT etapa FROM esteira_historico WHERE esteira_id = ? AND semana = ?');
        $st->execute([$id, $semana]);
        $antes = $st->fetchColumn();

        if ($antes === false) {
            throw new InvalidArgumentException('Post dessa semana não encontrado.');
        }

        if (!self::avanca((string) $antes, $etapa)) {
            return ['ok' => true, 'id' => $id, 'semana' => $semana, 'etapa' => $nome, 'onde' => 'historico', 'mudou' => false];
        }

        $this->pdo->prepare('UPDATE esteira_historico SET etapa = ? WHERE esteira_id = ? AND semana = ?')->execute([$etapa, $id, $semana]);

        return ['ok' => true, 'id' => $id, 'semana' => $semana, 'etapa' => $nome, 'onde' => 'historico', 'mudou' => true];
    }

    /** Segunda-feira (AAAA-MM-DD) da semana ISO de $d. */
    public static function semanaDe(DateTimeImmutable $d): string
    {
        return $d->setISODate((int) $d->format('o'), (int) $d->format('W'), 1)->format('Y-m-d');
    }

    /**
     * Virada semanal (Social Media), de segunda a sexta: no dia do cliente (ou depois, se o dia passou sem rodar) o post da semana
     * passada vai para esteira_historico e o cartao recomeca em "A produzir", ja com a semana de hoje. Cartao sem post so ganha a semana.
     * Devolve quantos cartoes foram arquivados.
     */
    public function novoCiclo(DateTimeImmutable $agora): int
    {
        $n = (int) $agora->format('N');

        if ($n > 5) {
            return 0;
        }

        $primeira = $this->colunas('social')[0]['id'];
        $semana = self::semanaDe($agora);
        $sql = "FROM esteira e JOIN clientes c ON c.id = e.cliente_id WHERE e.tipo = 'social' AND c.status != 'desligado' AND e.dia != '' AND (e.semana IS NULL OR e.semana < ?)";
        $pre = $this->pdo->prepare("SELECT 1 $sql LIMIT 1");
        $pre->execute([$semana]);

        // roda a cada requisicao: sem cartao de semana antiga, nem abre transacao
        if ($pre->fetchColumn() === false) {
            return 0;
        }

        $iso = $agora->format(DATE_ATOM);
        $arquivados = 0;
        $mudou = 0;
        $this->pdo->beginTransaction();

        try {
            $st = $this->pdo->prepare("SELECT e.* $sql");
            $st->execute([$semana]);
            $hist = $this->pdo->prepare('INSERT OR IGNORE INTO esteira_historico (esteira_id, semana, etapa, link, legenda, entregue_em, arquivado_em, arte_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, (SELECT id FROM esteira_artes WHERE esteira_id = ? AND semana = ?))');
            $zera = $this->pdo->prepare("UPDATE esteira SET coluna = ?, link = '', observacao = '', entregue_em = NULL, semana = ?, etapa_em = ?, atualizado_em = ? WHERE id = ? AND (semana IS NULL OR semana < ?)");
            $soSemana = $this->pdo->prepare('UPDATE esteira SET semana = ? WHERE id = ?');
            // cartao parado na primeira coluna de uma semana antiga: a observacao era daquela semana
            $soSemanaLimpa = $this->pdo->prepare("UPDATE esteira SET semana = ?, observacao = '' WHERE id = ?");

            foreach ($st->fetchAll() as $e) {
                $idx = array_search($e['dia'], Rotina::DIAS, true);

                if ($idx === false || $idx > $n - 1 || ($e['semana'] !== null && $e['semana'] >= $semana)) {
                    continue;
                }

                if ((string) $e['link'] === '' && $e['coluna'] === $primeira) {
                    ($e['semana'] !== null ? $soSemanaLimpa : $soSemana)->execute([$semana, $e['id']]);
                    $mudou++;
                    continue;
                }

                $antiga = $e['semana'] ?? self::semanaDe(new DateTimeImmutable((string) ($e['entregue_em'] ?? $e['atualizado_em'])));

                // cartao antigo sem semana cujo post e desta semana: so ganha a semana, nao arquiva
                if ($antiga >= $semana) {
                    $soSemana->execute([$semana, $e['id']]);
                    $mudou++;
                    continue;
                }

                $hist->execute([$e['id'], $antiga, $e['coluna'], $e['link'], $e['observacao'], $e['entregue_em'], $iso, $e['id'], $antiga]);
                $zera->execute([$primeira, $semana, $iso, $iso, $e['id'], $semana]);
                $arquivados += $zera->rowCount();
            }

            if ($arquivados + $mudou > 0) {
                $this->pdo->prepare('DELETE FROM esteira_artes WHERE semana < ?')->execute([(new DateTimeImmutable($semana))->modify('-84 days')->format('Y-m-d')]);
            }

            $this->pdo->commit();
        } catch (Throwable $ex) {
            $this->pdo->rollBack();
            throw $ex;
        }

        return $arquivados;
    }

    /**
     * Entrada pela tela (pedido do dono 11/12/2026): na de Social Media, quem tem a aba Designer (o Pablo) adiciona um cliente
     * que ja existe ou cadastra um novo; o admin tambem. Na de Video Maker, so o admin.
     */
    public function podeAdicionar(array $actor, string $tipo): bool
    {
        return $actor['papel'] === 'admin' || (self::tipo($tipo) === 'social' && in_array(self::ABA['social'], Auth::abasDe($actor), true));
    }

    private function exigirAdicionar(array $actor, string $tipo): void
    {
        if (!$this->podeAdicionar($actor, $tipo)) {
            throw new AcessoNegado('Só quem cuida da esteira adiciona.');
        }
    }

    /** Ate 20 clientes (nao desligados) que ainda nao estao nesta esteira e cujo nome contem $q, sem diferenciar acento e caixa. */
    public function buscarParaAdicionar(array $actor, string $tipo, string $q): array
    {
        $this->exigirAdicionar($actor, $tipo);
        $chave = self::chaveNome($q);

        if ($chave === '') {
            return [];
        }

        $nomes = array_column($this->clientes->entregaveis(), 'nome', 'id');
        $st = $this->pdo->prepare("SELECT c.id, c.nome, c.entregaveis FROM clientes c WHERE c.status != 'desligado'
            AND NOT EXISTS (SELECT 1 FROM esteira e WHERE e.tipo = ? AND e.cliente_id = c.id) ORDER BY c.nome COLLATE NOCASE");
        $st->execute([$tipo]);
        $achados = [];

        foreach ($st->fetchAll() as $c) {
            if (str_contains(self::chaveNome((string) $c['nome']), $chave)) {
                $achados[] = ['id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'entregavel_nome' => (string) ($nomes[$c['entregaveis']] ?? '')];

                if (count($achados) === 20) {
                    break;
                }
            }
        }

        return $achados;
    }

    /** Poe o cliente na esteira pela tela (Social Media: com o selo Re-Branding) e, se veio um dia valido, grava o dia. */
    public function adicionarPelaTela(array $actor, string $tipo, int $clienteId, string $dia = ''): int
    {
        $this->exigirAdicionar($actor, $tipo);
        $st = $this->pdo->prepare("SELECT 1 FROM clientes WHERE id = ? AND status != 'desligado'");
        $st->execute([$clienteId]);

        if ($st->fetchColumn() === false) {
            throw new InvalidArgumentException('Cliente não encontrado.');
        }

        $ja = $this->pdo->prepare('SELECT 1 FROM esteira WHERE tipo = ? AND cliente_id = ?');
        $ja->execute([$tipo, $clienteId]);

        if ($ja->fetchColumn() !== false) {
            throw new InvalidArgumentException('Esse cliente já está na esteira.');
        }

        $id = $this->adicionar($tipo, $clienteId, true);

        if (in_array($dia, Rotina::DIAS, true)) {
            $this->pdo->prepare('UPDATE esteira SET dia = ?, atualizado_em = ? WHERE id = ?')->execute([$dia, date(DATE_ATOM), $id]);
        }

        return $id;
    }

    /** Cadastra um cliente novo (sem gestor) com um plano que tem Social Media e ja o poe na esteira de Social Media. */
    public function cadastrarClienteSocial(array $actor, array $d): int
    {
        $this->exigirAdicionar($actor, 'social');
        $nome = trim((string) ($d['nome'] ?? ''));

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException('Informe o nome do cliente (até 120 caracteres).');
        }

        $entregavel = trim((string) ($d['entregavel'] ?? ''));

        if (!in_array($entregavel, array_column($this->planosSocial(), 'id'), true)) {
            throw new InvalidArgumentException('Escolha um plano com Social Media.');
        }

        $instagram = trim((string) ($d['instagram'] ?? ''));

        if (mb_strlen($instagram) > 80) {
            throw new InvalidArgumentException('O Instagram tem até 80 caracteres.');
        }

        $drive = trim((string) ($d['drive'] ?? ''));

        if ($drive !== '' && !str_starts_with($drive, 'https://')) {
            throw new InvalidArgumentException('O link do Drive precisa começar com https://.');
        }

        $chave = self::chaveNome($nome);

        foreach ($this->pdo->query("SELECT nome FROM clientes WHERE status != 'desligado'")->fetchAll(PDO::FETCH_COLUMN) as $outro) {
            if ($chave !== '' && self::chaveNome((string) $outro) === $chave) {
                throw new InvalidArgumentException('Já existe um cliente com esse nome: use a busca.');
            }
        }

        $this->pdo->beginTransaction();

        try {
            $clienteId = $this->clientes->criarSemGestor(['nome' => $nome, 'status' => 'ativo', 'entregaveis' => $entregavel, 'link' => $drive,
                'observacoes' => $instagram !== '' ? 'Instagram: ' . $instagram : '']);
            $id = $this->adicionarPelaTela($actor, 'social', $clienteId, (string) ($d['dia'] ?? ''));
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return $id;
    }

    /** Gatilho do ClickUp (via MCP): poe o cliente na esteira de Social Media (dia mais vazio, Re-Branding). Acha por clickup_id ou nome; cria sem gestor se nao existir. */
    public function adicionarDoEscritorio(string $nome, ?string $clickupId = null, ?string $plano = null): array
    {
        $nome = trim($nome);
        $clickupId = $clickupId !== null && trim($clickupId) !== '' ? trim($clickupId) : null;

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException('Informe o nome do cliente (até 120 caracteres).');
        }

        $this->pdo->beginTransaction();

        try {
            $chave = self::chaveNome($nome);
            // Primeiro entre os clientes ativos; se so houver par entre os desligados, o cliente saiu: nao recria nem poe na esteira.
            $achado = $this->acharClienteDoEscritorio($clickupId, $chave, false);
            $desligado = $achado === null ? $this->acharClienteDoEscritorio($clickupId, $chave, true) : null;

            if ($desligado !== null) {
                $this->pdo->commit();

                return ['desligado' => true, 'cliente_id' => (int) $desligado['id'], 'cliente_nome' => (string) $desligado['nome']];
            }

            $criado = $achado === null;

            if ($criado) {
                $entregavel = '';
                $chavePlano = self::chaveNome((string) $plano);

                if ($chavePlano !== '') {
                    foreach ($this->clientes->entregaveis() as $e) {
                        if (self::chaveNome((string) $e['nome']) === $chavePlano) {
                            $entregavel = (string) $e['id'];
                            break;
                        }
                    }
                }

                $clienteId = $this->clientes->criarSemGestor(['nome' => $nome, 'status' => 'ativo', 'entregaveis' => $entregavel, 'clickup_id' => $clickupId]);
            } else {
                // Nao grava o clickup_id num cliente achado pelo nome: a tarefa de onboarding pode nao ser a tarefa do cliente (a importacao sincroniza por clickup_id).
                $clienteId = (int) $achado['id'];
            }

            $ja = $this->pdo->prepare("SELECT id FROM esteira WHERE tipo = 'social' AND cliente_id = ?");
            $ja->execute([$clienteId]);
            $cartao = $ja->fetchColumn();
            $jaEstava = $cartao !== false;
            $cartaoId = $jaEstava ? (int) $cartao : $this->adicionar('social', $clienteId, true);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        $c = $this->pdo->prepare('SELECT nome FROM clientes WHERE id = ?');
        $c->execute([$clienteId]);

        return ['cliente_id' => $clienteId, 'cartao_id' => $cartaoId, 'cliente_nome' => (string) $c->fetchColumn(), 'dia' => (string) ($this->obter($cartaoId)['dia'] ?? ''),
            'cliente_criado' => $criado, 'ja_estava' => $jaEstava];
    }

    /** Cliente pelo clickup_id e, sem par, pela chave do nome: so entre os desligados ($desligados) ou so entre os demais. */
    private function acharClienteDoEscritorio(?string $clickupId, string $chave, bool $desligados): ?array
    {
        $filtro = $desligados ? "status = 'desligado'" : "status != 'desligado'";

        if ($clickupId !== null) {
            $st = $this->pdo->prepare("SELECT id, nome FROM clientes WHERE clickup_id = ? AND $filtro ORDER BY id LIMIT 1");
            $st->execute([$clickupId]);

            if ($c = $st->fetch()) {
                return $c;
            }
        }

        if ($chave !== '') {
            foreach ($this->pdo->query("SELECT id, nome FROM clientes WHERE $filtro ORDER BY id")->fetchAll() as $c) {
                if (self::chaveNome((string) $c['nome']) === $chave) {
                    return $c;
                }
            }
        }

        return null;
    }

    /** Entregaveis (planos) que levam Social Media, para o cadastro pela tela: [{id, nome}]. */
    public function planosSocial(): array
    {
        return array_values(array_map(static fn (array $e): array => ['id' => (string) $e['id'], 'nome' => (string) $e['nome']],
            array_filter($this->clientes->entregaveis(), static fn (array $e): bool => Onboarding::caminhos((string) $e['nome'])['social'] ?? false)));
    }

    /** Nome para comparar: minusculas, sem acento, sem "ltda", "me", "eireli" e "s.a", so letras e numeros. */
    private static function chaveNome(string $nome): string
    {
        $s = strtr(mb_strtolower($nome), ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u',
            'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
        $s = (string) preg_replace('#(?<![a-z0-9])(ltda|me|eireli|s\.a|s/a)\.?(?![a-z0-9])#', ' ', $s);

        return (string) preg_replace('/[^a-z0-9]/', '', $s);
    }

    private function podeMexer(array $actor, int $id): array
    {
        $e = $this->obter($id);

        if ($e === null) {
            throw new RuntimeException('Cartão não encontrado.');
        }

        if (!self::podeEditar($actor, $e)) {
            throw new AcessoNegado('Este cliente é de outra pessoa da esteira.');
        }

        return $e;
    }

    /** Ver (arte, historico): quem ve todos os cartoes da esteira ou o responsavel. */
    private function podeVer(array $actor, int $id): array
    {
        $e = $this->obter($id);

        if ($e === null) {
            throw new RuntimeException('Cartão não encontrado.');
        }

        if (!self::veTudo($actor, (string) $e['tipo']) && (int) $e['responsavel_id'] !== (int) $actor['id']) {
            throw new AcessoNegado('Este cliente é de outra pessoa da esteira.');
        }

        return $e;
    }

    /** Ve todos os cartoes: admin, aba Clientes ou, na de Social Media, quem tem a aba da esteira. */
    private static function veTudo(array $actor, string $tipo): bool
    {
        $abas = Auth::abasDe($actor);

        return $actor['papel'] === 'admin' || in_array('clientes', $abas, true) || ($tipo === 'social' && in_array(self::ABA['social'], $abas, true));
    }

    private static function podeEditar(array $actor, array $e): bool
    {
        return $actor['papel'] === 'admin' || (int) $e['responsavel_id'] === (int) $actor['id'] || in_array('clientes', Auth::abasDe($actor), true);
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
