<?php

declare(strict_types=1);

/**
 * Esteira de Sites (site automático, pedido da diretoria 09/12/2026): todo cliente com LP no plano recebe a landing page em até
 * 7 dias, já rastreada. Usa a tabela "esteira" com tipo = 'site'. O escritório (computador) produz e move pelas ferramentas da
 * MCP; o gestor do cliente decide pelos botões (mandei ao cliente, aprovado, ajuste, publiquei) e responde as pendências.
 * "Falta dado" e "Com o cliente" pausam o prazo: o prazo é do escritório, não do cliente.
 */
final class Sites
{
    public const COLUNAS = [
        ['id' => 'confirmar', 'nome' => 'Confirmar', 'cor' => '#8f99a3'],
        ['id' => 'na_fila', 'nome' => 'Na fila', 'cor' => '#b6b6ff'],
        ['id' => 'falta_dado', 'nome' => 'Falta dado', 'cor' => '#f5a524'],
        ['id' => 'em_producao', 'nome' => 'Em produção', 'cor' => '#edadc8'],
        ['id' => 'previa', 'nome' => 'Prévia com o gestor', 'cor' => '#aec0f5'],
        ['id' => 'com_cliente', 'nome' => 'Com o cliente', 'cor' => '#96c7f2'],
        ['id' => 'ajuste', 'nome' => 'Ajuste', 'cor' => '#92ceac'],
        ['id' => 'aprovado', 'nome' => 'Aprovado · publicar', 'cor' => '#3b82f6'],
        ['id' => 'publicado', 'nome' => 'Publicado · conferindo', 'cor' => '#9b59b6'],
        ['id' => 'entregue', 'nome' => 'Entregue', 'cor' => '#2ecc71'],
        ['id' => 'nao_fazer', 'nome' => 'Não fazer', 'cor' => '#4b5260'],
    ];
    /** Colunas que o escritório pode pôr pela MCP (as outras são botões do gestor). */
    public const DO_ESCRITORIO = ['na_fila', 'falta_dado', 'em_producao', 'previa', 'ajuste', 'entregue'];
    public const PRAZO_DIAS = 7;
    private const PAUSAM = ['falta_dado', 'com_cliente'];
    private const FINAIS = ['entregue', 'nao_fazer'];
    /** Botões do gestor: de quais colunas vale, para onde leva e se pede texto. */
    private const ACOES = [
        'fazer' => [['confirmar', 'nao_fazer'], 'na_fila', false, 'Fazer o site'],
        'ja_tem_site' => [['confirmar', 'na_fila', 'falta_dado', 'em_producao', 'previa', 'com_cliente', 'ajuste', 'aprovado', 'publicado'], 'nao_fazer', true, 'Já tem site'],
        'nao_fazer' => [['confirmar', 'na_fila', 'falta_dado', 'em_producao', 'previa', 'com_cliente', 'ajuste', 'aprovado', 'publicado'], 'nao_fazer', true, 'Não fazer'],
        'mandei_cliente' => [['previa'], 'com_cliente', false, 'Mandei ao cliente'],
        'aprovado' => [['previa', 'com_cliente'], 'aprovado', false, 'Aprovado'],
        'pedir_ajuste' => [['previa', 'com_cliente', 'aprovado'], 'ajuste', true, 'Pedir ajuste'],
        'publiquei' => [['previa', 'com_cliente', 'aprovado'], 'publicado', false, 'Publiquei'],
        'responder_pendencia' => [null, null, true, 'Resposta'],
    ];
    private const TEXTO_MAX = Pedidos::TEXTO_MAX;
    /** Briefing do gestor (16/12/2026): botão "Incrementar pedido", até o site entrar em produção. */
    public const BRIEFING_CAMPOS = ['o_que', 'topo', 'referencias', 'gtm', 'outras'];
    public const BRIEFING_COLUNAS = ['confirmar', 'na_fila', 'falta_dado', 'em_producao'];
    private const BRIEFING_MAX = 5000;
    private const BRIEFING_NOMES = ['o_que' => 'O que o cliente quer', 'topo' => 'Topo do site', 'referencias' => 'Referências', 'gtm' => 'GTM', 'outras' => 'Outras informações'];
    private const FUSO = 'America/Sao_Paulo';

    public function __construct(private PDO $pdo, private Clientes $clientes)
    {
    }

    public static function nomeColuna(string $id): string
    {
        return array_column(self::COLUNAS, 'nome', 'id')[$id] ?? $id;
    }

    /** Cartões da esteira. Admin vê todos; o gestor, só os clientes dele. Sem $todos, esconde os "Não fazer". */
    public function cartoes(array $actor, bool $todos = false, ?DateTimeImmutable $agora = null): array
    {
        $sql = "SELECT e.*, c.nome AS cliente_nome, c.gestor_id, c.status AS cliente_status, c.dominio, u.nome AS gestor_nome FROM esteira e
            JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE e.tipo = 'site'";
        $args = [];

        if (($actor['papel'] ?? '') !== 'admin') {
            $sql .= ' AND c.gestor_id = ?';
            $args[] = (int) $actor['id'];
        }

        if (!$todos) {
            $sql .= " AND e.coluna != 'nao_fazer'";
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY c.nome COLLATE NOCASE');
        $st->execute($args);
        $agora ??= new DateTimeImmutable();

        return array_map(fn (array $e): array => $this->formatar($e, $agora), $st->fetchAll());
    }

    public function obter(int $id): ?array
    {
        $st = $this->pdo->prepare("SELECT * FROM esteira WHERE id = ? AND tipo = 'site'");
        $st->execute([$id]);
        $e = $st->fetch();

        if ($e === false) {
            return null;
        }
        $e['extra'] = self::extra((string) ($e['extra'] ?? ''));
        $e['dias_pausados'] = (int) ($e['dias_pausados'] ?? 0);

        return $e;
    }

    /** Põe o cliente na esteira. Cliente novo (onboarding feito) vai para "Na fila" com o prazo; antigo, para "Confirmar". */
    public function adicionar(int $clienteId, bool $novo, ?DateTimeImmutable $agora = null): int
    {
        $agora ??= new DateTimeImmutable();
        $ja = $this->pdo->prepare("SELECT id FROM esteira WHERE tipo = 'site' AND cliente_id = ?");
        $ja->execute([$clienteId]);

        if (($id = $ja->fetchColumn()) !== false) {
            return (int) $id;
        }

        $coluna = $novo ? 'na_fila' : 'confirmar';
        $extra = self::extra('');
        if ($novo) {
            $extra['na_fila_em'] = $agora->format(DATE_ATOM); // começa a espera de 1 dia útil pelo briefing do gestor
        }
        $extra['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => 'Rotina', 'texto' => $novo ? 'Entrou na fila (onboarding feito). Prazo: 7 dias.' : 'Cliente com LP no plano: o gestor confirma se o escritório faz o site.'];
        $this->pdo->prepare("INSERT INTO esteira (tipo, cliente_id, coluna, responsavel_id, dia, rebranding, link, observacao, criado_em, atualizado_em, prazo, extra)
            VALUES ('site', ?, ?, NULL, '', 0, '', '', ?, ?, ?, ?)")
            ->execute([$clienteId, $coluna, $agora->format(DATE_ATOM), $agora->format(DATE_ATOM), $novo ? $agora->modify('+' . self::PRAZO_DIAS . ' days')->format('Y-m-d') : null, self::json($extra)]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Roda no tick: clientes ativos com LP no plano e sem cartão entram em "Confirmar"; quem saiu do plano ou foi desligado vai
     * para "Não fazer" (nada é apagado; entregue fica entregue). Cliente "Novo" espera o onboarding. Devolve quantos entraram.
     */
    public function sincronizar(?DateTimeImmutable $agora = null): int
    {
        $agora ??= new DateTimeImmutable();
        $nomes = array_column($this->clientes->entregaveis(), 'nome', 'id');
        $temLp = static fn (array $c): bool => Onboarding::caminhos((string) ($nomes[$c['entregaveis']] ?? ''))['lp'];
        $clientes = $this->pdo->query("SELECT c.id, c.status, c.entregaveis, e.id AS site_id, e.coluna FROM clientes c
            LEFT JOIN esteira e ON e.cliente_id = c.id AND e.tipo = 'site'")->fetchAll();
        $n = 0;

        foreach ($clientes as $c) {
            $fora = in_array($c['status'], ['desligado', 'inativo'], true);

            if ($c['site_id'] === null) {
                if (!$fora && $c['status'] !== 'novo' && $temLp($c)) {
                    $this->adicionar((int) $c['id'], false, $agora);
                    $n++;
                }
                continue;
            }

            if (in_array($c['coluna'], self::FINAIS, true)) {
                continue;
            }

            if ($fora || !$temLp($c)) {
                $this->mover((int) $c['site_id'], 'nao_fazer', $fora ? 'Cliente desligado/inativo na Rotina.' : 'Plano mudou: sem LP.', 'Rotina', $agora);
            }
        }

        return $n;
    }

    /** Prazo com as pausas, dias restantes e cor (verde 3+, amarelo 0 a 2, vermelho estourado, pausado). */
    public function prazoSite(array $e, DateTimeImmutable $agora): array
    {
        if (empty($e['prazo']) || in_array($e['coluna'], [...self::FINAIS, 'confirmar'], true)) {
            return ['prazo' => $e['prazo'] ?? null, 'dias_restantes' => null, 'cor' => ''];
        }

        $hoje = new DateTimeImmutable($agora->format('Y-m-d'));
        $prazo = new DateTimeImmutable((string) $e['prazo']);
        $pausado = !empty($e['pausado_desde']);

        if ($pausado) {
            $prazo = $prazo->modify('+' . self::dias((string) $e['pausado_desde'], $agora) . ' days');
        }
        $dias = (int) $hoje->diff($prazo)->format('%r%a');

        return ['prazo' => $prazo->format('Y-m-d'), 'dias_restantes' => $dias, 'cor' => $pausado ? 'pausado' : ($dias < 0 ? 'vermelho' : ($dias <= 2 ? 'amarelo' : 'verde'))];
    }

    // ---- escritório (MCP)

    /** Cartões para o escritório trabalhar (sem os finais), com a ficha do cliente. */
    public function paraEscritorio(?string $coluna = null, ?DateTimeImmutable $agora = null): array
    {
        $agora ??= new DateTimeImmutable();
        $sql = "SELECT e.*, c.nome AS cliente_nome, c.gestor_id, c.status AS cliente_status, u.nome AS gestor_nome, c.cores, c.logo, c.dominio, c.whatsapp_comercial,
            c.descricao, c.endereco, c.horario, c.observacoes FROM esteira e JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = c.gestor_id
            WHERE e.tipo = 'site' AND e.coluna NOT IN ('entregue', 'nao_fazer', 'confirmar')";
        $args = [];

        if ($coluna !== null && $coluna !== '') {
            $sql .= ' AND e.coluna = ?';
            $args[] = $coluna;
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY e.prazo, c.nome COLLATE NOCASE');
        $st->execute($args);

        return array_map(fn (array $e): array => $this->formatar($e, $agora) + ['ficha' => array_filter(['cores' => $e['cores'], 'logo' => $e['logo'], 'dominio' => $e['dominio'],
            'whatsapp' => $e['whatsapp_comercial'], 'descricao' => $e['descricao'], 'endereco' => $e['endereco'], 'horario' => $e['horario'], 'observacoes' => $e['observacoes']])], $st->fetchAll());
    }

    public function moverEscritorio(int $id, string $coluna, string $nota = '', ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->moverEscritorioSemTx($id, $coluna, $nota, $agora));
    }

    private function moverEscritorioSemTx(int $id, string $coluna, string $nota = '', ?DateTimeImmutable $agora = null): array
    {
        if (!in_array($coluna, self::DO_ESCRITORIO, true)) {
            throw new InvalidArgumentException('Essa coluna é do gestor (botão na tela). O escritório só move para: ' . implode(', ', self::DO_ESCRITORIO) . '.');
        }
        $e = $this->exigir($id);

        // "Confirmar" -> "Na fila" vale para o escritório só no cliente novo (ficha em Novos com LP, vindo do WhatsApp); "Não fazer" é sempre do gestor
        if ($e['coluna'] === 'nao_fazer' || ($e['coluna'] === 'confirmar' && $coluna !== 'na_fila')) {
            throw new InvalidArgumentException('Esse site está em "' . self::nomeColuna($e['coluna']) . '": quem decide é o gestor. Não mexa.');
        }
        // revisão final (10/12/2026): Entregue é o fim; e só se entrega depois do Publiquei do gestor, com o rastreamento verde
        if ($e['coluna'] === 'entregue') {
            throw new InvalidArgumentException('Esse site já está em "Entregue": não volta pela MCP.');
        }
        if ($coluna === 'entregue' && $e['coluna'] !== 'publicado') {
            throw new InvalidArgumentException('Só entrega depois que o gestor clicar Publiquei (coluna "Publicado · conferindo").');
        }
        if ($coluna === 'entregue' && ($e['extra']['rastreamento'] ?? '') !== 'verde') {
            throw new InvalidArgumentException('Só entrega com o rastreamento verde (grave site_dados rastreamento=verde antes).');
        }
        // briefing do gestor (16/12/2026): sem briefing, o site espera 1 dia útil na fila antes de entrar em produção
        // (revisão 16/12: vale para qualquer saída da fila, não só Em produção; senão o site pulava a espera indo direto à Prévia)
        $ate = !in_array($coluna, ['na_fila', 'falta_dado'], true) ? self::aguardaBriefingAte($e) : null;
        if ($ate !== null && ($agora ?? new DateTimeImmutable()) < $ate) {
            throw new InvalidArgumentException('Esperando o briefing do gestor até ' . $ate->format('d/m H:i') . ' (1 dia útil depois de entrar na fila). Trabalhe outro site.');
        }

        $this->mover($id, $coluna, $nota, 'Escritório', $agora ?? new DateTimeImmutable());

        return ['ok' => true, 'id' => $id, 'coluna' => $coluna, 'etapa' => self::nomeColuna($coluna)];
    }

    /** Grava links e situação: prévia, zip, domínio, gtm, rastreamento (verde | amarelo | vermelho | ''). */
    public function dados(int $id, array $d, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->dadosSemTx($id, $d, $agora));
    }

    private function dadosSemTx(int $id, array $d, ?DateTimeImmutable $agora = null): array
    {
        $e = $this->exigir($id);
        $x = $e['extra'];
        $mudou = [];

        foreach (['previa', 'zip', 'dominio', 'gtm', 'rastreamento'] as $k) {
            if (!array_key_exists($k, $d)) {
                continue;
            }
            $v = trim((string) $d[$k]);

            if (in_array($k, ['previa', 'zip'], true) && $v !== '' && !preg_match('#^https?://#i', $v)) {
                throw new InvalidArgumentException("O link de $k precisa começar com https://");
            }
            if ($k === 'rastreamento' && !in_array($v, ['verde', 'amarelo', 'vermelho', ''], true)) {
                throw new InvalidArgumentException('Rastreamento: verde, amarelo ou vermelho.');
            }
            if ($k === 'gtm' && $v !== '' && !preg_match('/^GTM-[A-Z0-9]{4,12}$/', $v)) {
                throw new InvalidArgumentException('GTM no formato GTM-XXXXXXX.');
            }
            $x[$k] = mb_substr($v, 0, 500);
            $mudou[] = $k;
        }

        $this->salvar($id, $e['coluna'], $x, $agora ?? new DateTimeImmutable());

        return ['ok' => true, 'id' => $id, 'gravado' => $mudou];
    }

    /** Troca a lista de pendências abertas. Item com o mesmo texto mantém o id, a data e a resposta já dada. */
    public function pendencias(int $id, array $lista, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->pendenciasSemTx($id, $lista, $agora));
    }

    private function pendenciasSemTx(int $id, array $lista, ?DateTimeImmutable $agora = null): array
    {
        $agora ??= new DateTimeImmutable();
        $e = $this->exigir($id);
        $x = $e['extra'];
        $antigas = array_column($x['pendencias'], null, 'texto');
        $novas = [];

        foreach ($lista as $p) {
            $texto = trim((string) (is_array($p) ? ($p['texto'] ?? '') : $p));

            if ($texto === '') {
                continue;
            }
            $texto = mb_substr($texto, 0, 500);
            $quem = trim((string) (is_array($p) ? ($p['quem'] ?? 'gestor') : 'gestor')) ?: 'gestor';
            $velha = $antigas[$texto] ?? null;

            // revisão final (10/12/2026): "reabrir" = a resposta não resolveu; apaga a resposta e o gestor responde de novo
            if ($velha !== null && is_array($p) && !empty($p['reabrir'])) {
                $velha = ['resposta' => '', 'respondido_em' => null, 'desde' => $agora->format(DATE_ATOM)] + $velha;
            }
            $novas[] = ($velha ?? ['id' => bin2hex(random_bytes(4)), 'texto' => $texto, 'desde' => $agora->format(DATE_ATOM), 'resposta' => '', 'respondido_em' => null]) + ['quem' => $quem];
        }
        $x['pendencias'] = $novas;
        $this->salvar($id, $e['coluna'], $x, $agora);

        return ['ok' => true, 'id' => $id, 'pendencias' => $novas];
    }

    /** O que o gestor fez (botões e respostas) e o escritório ainda não tratou. */
    public function respostas(): array
    {
        $out = [];

        foreach ($this->pdo->query("SELECT e.id, e.extra, e.coluna, c.nome FROM esteira e JOIN clientes c ON c.id = e.cliente_id WHERE e.tipo = 'site'")->fetchAll() as $e) {
            foreach (self::extra((string) $e['extra'])['acoes'] as $a) {
                if (empty($a['tratado'])) {
                    $out[] = ['site_id' => (int) $e['id'], 'cliente' => $e['nome'], 'coluna' => $e['coluna']] + $a;
                }
            }
        }

        return $out;
    }

    public function marcarTratado(int $id, string $item, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->marcarTratadoSemTx($id, $item, $agora));
    }

    private function marcarTratadoSemTx(int $id, string $item, ?DateTimeImmutable $agora = null): array
    {
        $e = $this->exigir($id);
        $x = $e['extra'];
        $achou = false;

        foreach ($x['acoes'] as &$a) {
            if ($a['id'] === $item) {
                $a['tratado'] = ($agora ?? new DateTimeImmutable())->format(DATE_ATOM);
                $achou = true;
            }
        }
        unset($a);

        if (!$achou) {
            throw new InvalidArgumentException('Item não encontrado nesse site.');
        }
        $this->salvar($id, $e['coluna'], $x, $agora ?? new DateTimeImmutable());

        return ['ok' => true, 'id' => $id, 'item' => $item];
    }

    // ---- gestor (tela)

    public function acaoGestor(array $actor, int $id, string $acao, string $texto = '', ?string $pendenciaId = null, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->acaoGestorSemTx($actor, $id, $acao, $texto, $pendenciaId, $agora));
    }

    private function acaoGestorSemTx(array $actor, int $id, string $acao, string $texto = '', ?string $pendenciaId = null, ?DateTimeImmutable $agora = null): array
    {
        $agora ??= new DateTimeImmutable();
        $e = $this->obter($id);

        if ($e === null || !$this->podeVer($actor, (int) $e['cliente_id'])) {
            throw new InvalidArgumentException('Site não encontrado.');
        }
        if (!isset(self::ACOES[$acao])) {
            throw new InvalidArgumentException('Ação inválida.');
        }
        [$de, $para, $pedeTexto, $rotulo] = self::ACOES[$acao];
        $texto = trim($texto);

        if ($pedeTexto && $texto === '') {
            throw new InvalidArgumentException($acao === 'pedir_ajuste' ? 'Explique o ajuste que precisa.' : 'Escreva o motivo ou a resposta.');
        }
        if (mb_strlen($texto) > self::TEXTO_MAX) {
            throw new InvalidArgumentException(sprintf('Texto longo demais: %s caracteres (o máximo é %s). Resuma ou mande o detalhe num link.',
                number_format(mb_strlen($texto), 0, ',', '.'), number_format(self::TEXTO_MAX, 0, ',', '.')));
        }
        if ($de !== null && !in_array($e['coluna'], $de, true)) {
            throw new InvalidArgumentException('Esse botão agora não vale: o site está em "' . self::nomeColuna($e['coluna']) . '".');
        }

        $x = $e['extra'];
        $quem = (string) ($actor['nome'] ?? 'Gestor');

        if ($acao === 'responder_pendencia') {
            $achou = false;
            foreach ($x['pendencias'] as &$p) {
                if ($p['id'] === $pendenciaId) {
                    $p['resposta'] = $texto;
                    $p['respondido_em'] = $agora->format(DATE_ATOM);
                    $achou = $p['texto'];
                }
            }
            unset($p);

            if ($achou === false) {
                throw new InvalidArgumentException('Pendência não encontrada (pode já ter sido resolvida).');
            }
            $x['acoes'][] = ['id' => bin2hex(random_bytes(4)), 'acao' => $acao, 'pendencia' => $achou, 'texto' => $texto, 'quem' => $quem, 't' => $agora->format(DATE_ATOM)];
            $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => $quem, 'texto' => 'Respondeu "' . mb_substr($achou, 0, 80) . '": ' . mb_substr($texto, 0, 300)];
            $this->salvar($id, $e['coluna'], $x, $agora);

            return ['ok' => true, 'id' => $id, 'coluna' => $e['coluna']];
        }

        $x['acoes'][] = ['id' => bin2hex(random_bytes(4)), 'acao' => $acao, 'texto' => $texto, 'quem' => $quem, 't' => $agora->format(DATE_ATOM)];
        $this->salvarExtra($id, $x);
        $this->mover($id, $para, $rotulo . ($texto !== '' ? ': ' . mb_substr($texto, 0, 300) : ''), $quem, $agora);

        return ['ok' => true, 'id' => $id, 'coluna' => $para, 'etapa' => self::nomeColuna($para)];
    }

    /**
     * Briefing do gestor (botão "Incrementar pedido"): o que o cliente quer, topo do site, referências, GTM e outras informações.
     * Salvar de novo substitui; não move o cartão. O escritório recebe pela ação "briefing" em site_respostas.
     */
    public function briefing(array $actor, int $id, array $campos, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->briefingSemTx($actor, $id, $campos, $agora ?? new DateTimeImmutable()));
    }

    private function briefingSemTx(array $actor, int $id, array $campos, DateTimeImmutable $agora): array
    {
        $e = $this->obter($id);

        if ($e === null || !$this->podeVer($actor, (int) $e['cliente_id'])) {
            throw new InvalidArgumentException('Site não encontrado.');
        }
        if (!in_array($e['coluna'], self::BRIEFING_COLUNAS, true)) {
            throw new InvalidArgumentException('O site já está em "' . self::nomeColuna($e['coluna']) . '": para mudar algo agora, use Pedir ajuste.');
        }
        $b = [];

        foreach (self::BRIEFING_CAMPOS as $k) {
            $v = trim(is_scalar($campos[$k] ?? null) ? (string) $campos[$k] : '');

            if ($k === 'gtm' && $v !== '') {
                $v = strtoupper($v);
                if (!preg_match('/^GTM-[A-Z0-9]{4,12}$/', $v)) {
                    throw new InvalidArgumentException('GTM no formato GTM-XXXXXXX (copie do Gerenciador de Tags).');
                }
            }
            if (mb_strlen($v) > self::BRIEFING_MAX) {
                throw new InvalidArgumentException(sprintf('Texto longo demais em "%s": %s caracteres (o máximo é %s). Resuma ou mande um link.',
                    self::BRIEFING_NOMES[$k], number_format(mb_strlen($v), 0, ',', '.'), number_format(self::BRIEFING_MAX, 0, ',', '.')));
            }
            $b[$k] = $v;
        }
        if (implode('', $b) === '') {
            throw new InvalidArgumentException('Preencha pelo menos um campo.');
        }

        $quem = (string) ($actor['nome'] ?? 'Gestor');
        $x = $e['extra'];
        $resumo = [];
        foreach ($b as $k => $v) {
            if ($v !== '') {
                $resumo[] = self::BRIEFING_NOMES[$k] . ': ' . $v;
            }
        }
        // só o último briefing fica pendente para o escritório
        $x['acoes'] = array_values(array_filter($x['acoes'], static fn (array $a): bool => ($a['acao'] ?? '') !== 'briefing' || !empty($a['tratado'])));
        $x['acoes'][] = ['id' => bin2hex(random_bytes(4)), 'acao' => 'briefing', 'texto' => implode("\n", $resumo), 'briefing' => $b, 'quem' => $quem, 't' => $agora->format(DATE_ATOM)];
        $x['briefing'] = $b + ['quem' => $quem, 't' => $agora->format(DATE_ATOM)];
        $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => $quem, 'texto' => 'Salvou o briefing do gestor'];
        $this->salvar($id, $e['coluna'], $x, $agora);

        return ['ok' => true, 'id' => $id, 'briefing' => $x['briefing']];
    }

    /** Até quando o site espera o briefing: 1 dia útil (seg a sex, mesma hora, São Paulo) depois de entrar na fila; null = não espera. */
    public static function aguardaBriefingAte(array $e): ?DateTimeImmutable
    {
        $x = $e['extra'] ?? [];

        if (!empty($x['briefing']) || empty($x['na_fila_em']) || !in_array($e['coluna'] ?? '', ['na_fila', 'falta_dado'], true)) {
            return null;
        }
        $ate = (new DateTimeImmutable((string) $x['na_fila_em']))->setTimezone(new DateTimeZone(self::FUSO))->modify('+1 day');

        while ((int) $ate->format('N') >= 6) {
            $ate = $ate->modify('+1 day');
        }

        return $ate;
    }

    // ---- interno

    private function mover(int $id, string $para, string $texto, string $quem, DateTimeImmutable $agora): void
    {
        $e = $this->exigir($id);
        $de = (string) $e['coluna'];
        $prazo = $e['prazo'];
        $pausadoDesde = $e['pausado_desde'];
        $diasPausados = (int) $e['dias_pausados'];

        if (in_array($de, self::PAUSAM, true) && !in_array($para, self::PAUSAM, true) && !empty($pausadoDesde)) {
            $dias = self::dias((string) $pausadoDesde, $agora);
            $diasPausados += $dias;
            $prazo = $prazo !== null ? (new DateTimeImmutable((string) $prazo))->modify("+$dias days")->format('Y-m-d') : null;
            $pausadoDesde = null;
        }
        if (in_array($para, self::PAUSAM, true) && empty($pausadoDesde)) {
            $pausadoDesde = $agora->format(DATE_ATOM);
        }
        // cartão que volta de "Não fazer" recomeça: prazo novo de 7 dias, sem pausas antigas (revisão final, 10/12/2026)
        if ($para === 'na_fila' && ($prazo === null || $de === 'nao_fazer')) {
            $prazo = $agora->modify('+' . self::PRAZO_DIAS . ' days')->format('Y-m-d');
            $diasPausados = 0;
            $pausadoDesde = null;
        }

        $x = $e['extra'];
        if ($para === 'na_fila' && in_array($de, ['confirmar', 'nao_fazer'], true)) {
            $x['na_fila_em'] = $agora->format(DATE_ATOM); // Fazer o site: começa a espera pelo briefing (Falta dado → Na fila não reinicia)
        }
        $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => $quem, 'texto' => '→ ' . self::nomeColuna($para) . ($texto !== '' ? ': ' . $texto : '')];
        $this->pdo->prepare("UPDATE esteira SET coluna = ?, prazo = ?, pausado_desde = ?, dias_pausados = ?, extra = ?, atualizado_em = ? WHERE id = ?")
            ->execute([$para, $prazo, $pausadoDesde, $diasPausados, self::json(self::cortar($x)), $agora->format(DATE_ATOM), $id]);
    }

    private function salvar(int $id, string $coluna, array $x, DateTimeImmutable $agora): void
    {
        $this->pdo->prepare('UPDATE esteira SET extra = ?, atualizado_em = ? WHERE id = ?')->execute([self::json(self::cortar($x)), $agora->format(DATE_ATOM), $id]);
    }

    private function salvarExtra(int $id, array $x): void
    {
        $this->pdo->prepare('UPDATE esteira SET extra = ? WHERE id = ?')->execute([self::json(self::cortar($x)), $id]);
    }

    private function exigir(int $id): array
    {
        $e = $this->obter($id);

        if ($e === null) {
            throw new InvalidArgumentException('Site não encontrado.');
        }

        return $e;
    }

    private function podeVer(array $actor, int $clienteId): bool
    {
        if (($actor['papel'] ?? '') === 'admin') {
            return true;
        }
        $st = $this->pdo->prepare('SELECT gestor_id FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);

        return (int) $st->fetchColumn() === (int) $actor['id'];
    }

    private function formatar(array $e, DateTimeImmutable $agora): array
    {
        $e['extra'] = self::extra((string) ($e['extra'] ?? ''));
        $e['dias_pausados'] = (int) ($e['dias_pausados'] ?? 0);
        $p = $this->prazoSite($e, $agora);
        $ate = self::aguardaBriefingAte($e);
        $espera = $ate !== null && $agora < $ate;

        return ['id' => (int) $e['id'], 'cliente_id' => (int) $e['cliente_id'], 'cliente_nome' => $e['cliente_nome'], 'gestor_id' => $e['gestor_id'] === null ? null : (int) $e['gestor_id'],
            'gestor_nome' => $e['gestor_nome'] ?? null, 'coluna' => $e['coluna'], 'etapa' => self::nomeColuna($e['coluna']), 'prazo' => $e['prazo'], 'prazo_atual' => $p['prazo'],
            'dias_restantes' => $p['dias_restantes'], 'cor' => $p['cor'], 'dominio_cliente' => (string) ($e['dominio'] ?? ''), 'extra' => $e['extra'], 'atualizado_em' => $e['atualizado_em'],
            'aguardando_briefing' => $espera, 'aguardar_briefing_ate' => $espera ? $ate->format('Y-m-d\\TH:i') : null];
    }

    private static function dias(string $desde, DateTimeImmutable $agora): int
    {
        $a = new DateTimeImmutable(substr($desde, 0, 10));
        $b = new DateTimeImmutable($agora->format('Y-m-d'));

        return max(0, (int) $a->diff($b)->format('%r%a'));
    }

    private static function extra(string $json): array
    {
        $x = json_decode($json, true);
        $x = is_array($x) ? $x : [];

        return $x + ['previa' => '', 'zip' => '', 'dominio' => '', 'gtm' => '', 'rastreamento' => '', 'pendencias' => [], 'acoes' => [], 'linha' => [], 'briefing' => null, 'na_fila_em' => null];
    }

    /** Guarda só as últimas 100 linhas do histórico e até 100 ações; ação ainda não tratada nunca é cortada. */
    private static function cortar(array $x): array
    {
        $x['linha'] = array_slice($x['linha'], -100);
        $sobra = count($x['acoes']) - 100;

        foreach ($x['acoes'] as $i => $a) {
            if ($sobra <= 0) {
                break;
            }
            if (!empty($a['tratado'])) {
                unset($x['acoes'][$i]);
                $sobra--;
            }
        }
        $x['acoes'] = array_values($x['acoes']);

        return $x;
    }

    private static function json(array $x): string
    {
        // texto com byte inválido vira \uFFFD em vez de apagar o cartão inteiro (revisão final, 10/12/2026)
        $j = json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($j === false) {
            throw new RuntimeException('Não consegui gravar o cartão do site (dados inválidos).');
        }

        return $j;
    }

    /**
     * Uma escrita por vez no cartão (revisão final, 10/12/2026): pega a trava de escrita do SQLite antes de ler,
     * para o clique do gestor e a rodada do escritório não apagarem a alteração um do outro.
     */
    private function tx(int $id, callable $f): array
    {
        if ($this->pdo->inTransaction()) {
            return $f();
        }
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('UPDATE esteira SET id = id WHERE id = ?')->execute([$id]);
            $r = $f();
            $this->pdo->commit();

            return $r;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
