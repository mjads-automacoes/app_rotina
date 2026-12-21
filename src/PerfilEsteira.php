<?php

declare(strict_types=1);

/**
 * Base das esteiras de perfil (Perfil Google desde 15/12/2026, Perfil Instagram desde 21/12/2026): todo cliente com onboarding
 * feito recebe a otimização do perfil. Usa a tabela "esteira" com o tipo da filha (static::TIPO). O escritório escreve a proposta (textos prontos, item a item) e move pelas
 * ferramentas da MCP; o gestor aplica no perfil, marca os itens e confirma pelos botões (Apliquei, Conferi).
 * Prazo de 3 dias úteis a partir de "Na fila"; "Falta acesso" pausa (o perfil ainda não está com a agência).
 * Só clientes novos entram sozinhos; um cliente antigo entra pelo botão do administrador (decisão do Guilherme, 14/12/2026).
 */
abstract class PerfilEsteira
{
    public const COLUNAS = [
        ['id' => 'na_fila', 'nome' => 'Na fila', 'cor' => '#b6b6ff'],
        ['id' => 'falta_acesso', 'nome' => 'Falta acesso', 'cor' => '#f5a524'],
        ['id' => 'proposta', 'nome' => 'Proposta pronta', 'cor' => '#aec0f5'],
        ['id' => 'aplicando', 'nome' => 'Aplicando', 'cor' => '#3b82f6'],
        ['id' => 'otimizado', 'nome' => 'Otimizado', 'cor' => '#2ecc71'],
        ['id' => 'nao_fazer', 'nome' => 'Não fazer', 'cor' => '#4b5260'],
    ];
    /** Colunas que o escritório pode pôr pela MCP (Aplicando é botão do gestor). */
    public const DO_ESCRITORIO = ['na_fila', 'falta_acesso', 'proposta', 'otimizado'];
    public const PRAZO_DIAS_UTEIS = 3;
    /** Cada esteira diz: o tipo na tabela "esteira", o nome da aba, o prefixo das ferramentas da MCP, os itens e o rótulo do Apliquei. */
    protected const TIPO = '';
    protected const NOME = '';
    protected const PREFIXO_MCP = '';
    public const ITENS = [];
    public const SO_MANUAL = [];
    protected const ROTULO_APLIQUEI = 'Apliquei';
    /** Itens só de leitura, sem caixinha de feito (não contam em itens_faltando). */
    public const SEM_MARCAR = [];
    private const PAUSAM = ['falta_acesso'];
    private const FINAIS = ['otimizado', 'nao_fazer'];
    /** Botões do gestor: de quais colunas vale, para onde leva (null = fica), se pede texto e o rótulo. */
    private const ACOES = [
        'apliquei' => [['proposta'], 'aplicando', false, null], // rótulo: static::ROTULO_APLIQUEI
        'conferi' => [['aplicando'], 'otimizado', false, 'Conferi'],
        'nao_fazer' => [['na_fila', 'falta_acesso', 'proposta', 'aplicando'], 'nao_fazer', true, 'Não fazer'],
        'marcar_item' => [['proposta', 'aplicando'], null, false, 'Item'],
        'responder_pendencia' => [null, null, true, 'Resposta'],
    ];
    private const TEXTO_MAX = 20000;
    private const ITEM_MAX = 5000;

    public function __construct(private PDO $pdo, private Clientes $clientes)
    {
    }

    public static function nomeColuna(string $id): string
    {
        return array_column(self::COLUNAS, 'nome', 'id')[$id] ?? $id;
    }

    /** Data + N dias úteis (seg a sex). */
    public static function maisDiasUteis(DateTimeImmutable $d, int $n): DateTimeImmutable
    {
        $d = new DateTimeImmutable($d->format('Y-m-d'));

        while ($n > 0) {
            $d = $d->modify('+1 day');
            if ((int) $d->format('N') <= 5) {
                $n--;
            }
        }

        return $d;
    }

    /** Cartões. Admin vê todos; o gestor, só os clientes dele. Sem $todos, esconde os "Não fazer". */
    public function cartoes(array $actor, bool $todos = false, ?DateTimeImmutable $agora = null): array
    {
        $sql = "SELECT e.*, c.nome AS cliente_nome, c.gestor_id, c.status AS cliente_status, c.dominio, u.nome AS gestor_nome FROM esteira e
            JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE e.tipo = ?";
        $args = [static::TIPO];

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
        $st = $this->pdo->prepare("SELECT * FROM esteira WHERE id = ? AND tipo = ?");
        $st->execute([$id, static::TIPO]);
        $e = $st->fetch();

        if ($e === false) {
            return null;
        }
        $e['extra'] = self::extra((string) ($e['extra'] ?? ''));
        $e['dias_pausados'] = (int) ($e['dias_pausados'] ?? 0);

        return $e;
    }

    /** Põe o cliente na esteira em "Na fila", com o prazo de 3 dias úteis. Idempotente. */
    public function adicionar(int $clienteId, ?DateTimeImmutable $agora = null, string $motivo = 'Entrou na fila (onboarding feito).'): int
    {
        $agora ??= new DateTimeImmutable();
        $ja = $this->pdo->prepare("SELECT id FROM esteira WHERE tipo = ? AND cliente_id = ?");
        $ja->execute([static::TIPO, $clienteId]);

        if (($id = $ja->fetchColumn()) !== false) {
            return (int) $id;
        }
        $x = self::extra('');
        $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => 'Rotina', 'texto' => $motivo . ' Prazo: ' . static::PRAZO_DIAS_UTEIS . ' dias úteis.'];
        $this->pdo->prepare("INSERT INTO esteira (tipo, cliente_id, coluna, responsavel_id, dia, rebranding, link, observacao, criado_em, atualizado_em, prazo, extra)
            VALUES (?, ?, 'na_fila', NULL, '', 0, '', '', ?, ?, ?, ?)")
            ->execute([static::TIPO, $clienteId, $agora->format(DATE_ATOM), $agora->format(DATE_ATOM), self::maisDiasUteis($agora, static::PRAZO_DIAS_UTEIS)->format('Y-m-d'), self::json($x)]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Botão do administrador: põe um cliente antigo na esteira. */
    public function porNaEsteira(array $actor, int $clienteId, ?DateTimeImmutable $agora = null): int
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            throw new InvalidArgumentException('Só o administrador põe cliente antigo na esteira do ' . static::NOME . '.');
        }
        $st = $this->pdo->prepare('SELECT status FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $status = $st->fetchColumn();

        if ($status === false) {
            throw new InvalidArgumentException('Cliente não encontrado.');
        }
        if (in_array($status, ['desligado', 'inativo'], true)) {
            throw new InvalidArgumentException('Cliente desligado ou inativo não entra na esteira.');
        }

        return $this->adicionar($clienteId, $agora, 'Posto na esteira por ' . ($actor['nome'] ?? 'administrador') . ' (cliente antigo).');
    }

    /** Para o botão do administrador: clientes ativos que ainda não têm cartão (nome e id). */
    public function foraDaEsteira(array $actor): array
    {
        if (($actor['papel'] ?? '') !== 'admin') {
            return [];
        }

        $st = $this->pdo->prepare("SELECT c.id, c.nome FROM clientes c WHERE c.status NOT IN ('desligado', 'inativo')
            AND NOT EXISTS (SELECT 1 FROM esteira e WHERE e.tipo = ? AND e.cliente_id = c.id) ORDER BY c.nome COLLATE NOCASE");
        $st->execute([static::TIPO]);

        return $st->fetchAll();
    }

    /** Roda no tick: cliente desligado ou inativo vai para "Não fazer". Não adiciona ninguém (só clientes novos entram, pelo onboarding). */
    public function sincronizar(?DateTimeImmutable $agora = null): void
    {
        $agora ??= new DateTimeImmutable();
        $st = $this->pdo->prepare("SELECT e.id FROM esteira e JOIN clientes c ON c.id = e.cliente_id
            WHERE e.tipo = ? AND e.coluna NOT IN ('otimizado', 'nao_fazer') AND c.status IN ('desligado', 'inativo')");
        $st->execute([static::TIPO]);
        $fora = $st->fetchAll(PDO::FETCH_COLUMN);

        foreach ($fora as $id) {
            $this->tx((int) $id, function () use ($id, $agora): array {
                $this->mover((int) $id, 'nao_fazer', 'Cliente desligado/inativo na Rotina.', 'Rotina', $agora);

                return [];
            });
        }
    }

    /** Prazo com as pausas, dias restantes e cor (verde 3+ dias úteis, amarelo 0 a 2, vermelho estourado, pausado). */
    public function prazo(array $e, DateTimeImmutable $agora): array
    {
        if (empty($e['prazo']) || in_array($e['coluna'], self::FINAIS, true)) {
            return ['prazo' => $e['prazo'] ?? null, 'dias_restantes' => null, 'cor' => ''];
        }
        $hoje = new DateTimeImmutable($agora->format('Y-m-d'));
        $prazo = new DateTimeImmutable((string) $e['prazo']);
        $pausado = !empty($e['pausado_desde']);

        if ($pausado) {
            $prazo = self::maisDiasUteis($prazo, self::dias((string) $e['pausado_desde'], $agora));
        }
        $dias = $prazo >= $hoje ? self::diasUteisEntre($hoje, $prazo) : -self::diasUteisEntre($prazo, $hoje);

        return ['prazo' => $prazo->format('Y-m-d'), 'dias_restantes' => $dias, 'cor' => $pausado ? 'pausado' : ($dias < 0 ? 'vermelho' : ($dias <= 2 ? 'amarelo' : 'verde'))];
    }

    // ---- escritório (MCP)

    /** Cartões para o escritório trabalhar (sem os finais), com o que a Rotina sabe do cliente. */
    public function paraEscritorio(?string $coluna = null, ?DateTimeImmutable $agora = null): array
    {
        $agora ??= new DateTimeImmutable();
        $sql = "SELECT e.*, c.nome AS cliente_nome, c.gestor_id, c.status AS cliente_status, u.nome AS gestor_nome, c.dominio, c.whatsapp_comercial,
            c.descricao, c.endereco, c.horario, c.observacoes FROM esteira e JOIN clientes c ON c.id = e.cliente_id LEFT JOIN usuarios u ON u.id = c.gestor_id
            WHERE e.tipo = ? AND e.coluna NOT IN ('otimizado', 'nao_fazer')";
        $args = [static::TIPO];

        if ($coluna !== null && $coluna !== '') {
            $sql .= ' AND e.coluna = ?';
            $args[] = $coluna;
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY e.prazo, c.nome COLLATE NOCASE');
        $st->execute($args);

        return array_map(fn (array $e): array => $this->formatar($e, $agora) + self::marcados((string) $e['extra']) + ['ficha' => array_filter(['dominio' => $e['dominio'], 'whatsapp' => $e['whatsapp_comercial'],
            'descricao' => $e['descricao'], 'endereco' => $e['endereco'], 'horario' => $e['horario'], 'observacoes' => $e['observacoes']])], $st->fetchAll());
    }

    public function moverEscritorio(int $id, string $coluna, string $nota = '', ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, function () use ($id, $coluna, $nota, $agora): array {
            if (!in_array($coluna, self::DO_ESCRITORIO, true)) {
                throw new InvalidArgumentException('Essa coluna é do gestor (botão na tela). O escritório só move para: ' . implode(', ', self::DO_ESCRITORIO) . '.');
            }
            $e = $this->exigir($id);

            if (in_array($e['coluna'], self::FINAIS, true)) {
                throw new InvalidArgumentException('Esse perfil está em "' . self::nomeColuna($e['coluna']) . '": não volta pela MCP.');
            }
            if ($coluna === 'proposta' && $e['extra']['proposta'] === []) {
                throw new InvalidArgumentException('Grave a proposta (' . static::PREFIXO_MCP . '_proposta) antes de mover para "Proposta pronta".');
            }
            if ($coluna === 'otimizado' && $e['coluna'] !== 'aplicando') {
                throw new InvalidArgumentException('Só fica "Otimizado" depois que o gestor clicar Apliquei (coluna "Aplicando").');
            }
            if ($coluna === 'otimizado' && ($motivo = $this->motivoParaNaoOtimizar($e['extra'])) !== null) {
                throw new InvalidArgumentException($motivo);
            }
            $this->mover($id, $coluna, $nota, 'Escritório', $agora ?? new DateTimeImmutable());

            return ['ok' => true, 'id' => $id, 'coluna' => $coluna, 'etapa' => self::nomeColuna($coluna)];
        });
    }

    /**
     * Grava a proposta: lista de {id, titulo, texto, modo: 'api'|'manual'}. Item com o mesmo id e o mesmo texto mantém o "feito"
     * que o gestor marcou; texto novo desmarca.
     */
    public function proposta(int $id, array $itens, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, function () use ($id, $itens, $agora): array {
            $e = $this->exigir($id);
            $x = $e['extra'];
            $antigos = array_column($x['proposta'], null, 'id');
            $novos = [];

            foreach ($itens as $i) {
                $i = is_array($i) ? $i : [];
                $item = trim((string) ($i['id'] ?? ''));
                $texto = trim((string) ($i['texto'] ?? ''));
                $modo = (string) ($i['modo'] ?? '');

                if (!in_array($item, static::ITENS, true)) {
                    throw new InvalidArgumentException('Item desconhecido: "' . $item . '". Use: ' . implode(', ', static::ITENS) . '.');
                }
                if (isset($novos[$item])) {
                    throw new InvalidArgumentException('Item repetido: ' . $item . '.');
                }
                if (!in_array($modo, ['api', 'manual'], true)) {
                    throw new InvalidArgumentException('Modo do item ' . $item . ': api ou manual.');
                }
                if ($modo === 'api' && in_array($item, static::SO_MANUAL, true)) {
                    throw new InvalidArgumentException('O item ' . $item . ' é sempre manual (mudar pela API arrisca suspensão ou nova verificação).');
                }
                if ($texto === '') {
                    throw new InvalidArgumentException('Texto vazio no item ' . $item . '.');
                }
                $texto = mb_substr($texto, 0, self::ITEM_MAX);
                $velho = $antigos[$item] ?? null;
                $novos[$item] = ['id' => $item, 'titulo' => mb_substr(trim((string) ($i['titulo'] ?? $item)) ?: $item, 0, 120), 'texto' => $texto, 'modo' => $modo,
                    'feito' => $velho !== null && $velho['texto'] === $texto && !empty($velho['feito'])];
            }
            if ($novos === []) {
                throw new InvalidArgumentException('A proposta precisa de pelo menos um item.');
            }
            $agora ??= new DateTimeImmutable();
            $x['proposta'] = array_values($novos);
            $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => 'Escritório', 'texto' => 'Proposta gravada (' . count($novos) . ' itens).'];
            $this->salvar($id, $x, $agora);

            return ['ok' => true, 'id' => $id, 'itens' => count($novos)];
        });
    }

    /** Troca a lista de pendências abertas. Item com o mesmo texto mantém o id e a resposta; reabrir: true apaga a resposta. */
    public function pendencias(int $id, array $lista, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, function () use ($id, $lista, $agora): array {
            $agora ??= new DateTimeImmutable();
            $e = $this->exigir($id);
            $x = $e['extra'];
            $antigas = array_column($x['pendencias'], null, 'texto');
            $novas = [];

            foreach ($lista as $p) {
                $texto = mb_substr(trim((string) (is_array($p) ? ($p['texto'] ?? '') : $p)), 0, 500);

                if ($texto === '') {
                    continue;
                }
                $quem = trim((string) (is_array($p) ? ($p['quem'] ?? 'gestor') : 'gestor')) ?: 'gestor';
                $velha = $antigas[$texto] ?? null;

                if ($velha !== null && is_array($p) && !empty($p['reabrir'])) {
                    $velha = ['resposta' => '', 'respondido_em' => null, 'desde' => $agora->format(DATE_ATOM)] + $velha;
                }
                $novas[] = ($velha ?? ['id' => bin2hex(random_bytes(4)), 'texto' => $texto, 'desde' => $agora->format(DATE_ATOM), 'resposta' => '', 'respondido_em' => null]) + ['quem' => $quem];
            }
            $x['pendencias'] = $novas;
            $this->salvar($id, $x, $agora);

            return ['ok' => true, 'id' => $id, 'pendencias' => $novas];
        });
    }

    /** O que o gestor fez (botões e respostas) e o escritório ainda não tratou. Marcar item não entra (é só a lista dele). */
    public function respostas(): array
    {
        $out = [];

        $st = $this->pdo->prepare("SELECT e.id, e.extra, e.coluna, e.cliente_id, c.nome FROM esteira e JOIN clientes c ON c.id = e.cliente_id WHERE e.tipo = ?");
        $st->execute([static::TIPO]);

        foreach ($st->fetchAll() as $e) {
            foreach (self::extra((string) $e['extra'])['acoes'] as $a) {
                if (empty($a['tratado'])) {
                    $out[] = ['perfil_id' => (int) $e['id'], 'cliente_id' => (int) $e['cliente_id'], 'cliente' => $e['nome'], 'coluna' => $e['coluna']] + $a;
                }
            }
        }

        return $out;
    }

    public function marcarTratado(int $id, string $item, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, function () use ($id, $item, $agora): array {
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
                throw new InvalidArgumentException('Item não encontrado nesse perfil.');
            }
            $this->salvar($id, $x, $agora ?? new DateTimeImmutable());

            return ['ok' => true, 'id' => $id, 'item' => $item];
        });
    }

    // ---- gestor (tela)

    /** $alvo: o id da pendência (responder_pendencia) ou do item da proposta (marcar_item). */
    public function acaoGestor(array $actor, int $id, string $acao, string $texto = '', ?string $alvo = null, ?DateTimeImmutable $agora = null): array
    {
        return $this->tx($id, fn (): array => $this->acaoGestorSemTx($actor, $id, $acao, $texto, $alvo, $agora ?? new DateTimeImmutable()));
    }

    private function acaoGestorSemTx(array $actor, int $id, string $acao, string $texto, ?string $alvo, DateTimeImmutable $agora): array
    {
        $e = $this->obter($id);

        if ($e === null || !$this->podeVer($actor, (int) $e['cliente_id'])) {
            throw new InvalidArgumentException('Perfil não encontrado.');
        }
        if (!isset(self::ACOES[$acao])) {
            throw new InvalidArgumentException('Ação inválida.');
        }
        [$de, $para, $pedeTexto, $rotulo] = self::ACOES[$acao];
        $rotulo ??= static::ROTULO_APLIQUEI;
        $texto = trim($texto);

        if ($pedeTexto && $texto === '') {
            throw new InvalidArgumentException('Escreva o motivo ou a resposta.');
        }
        if (mb_strlen($texto) > self::TEXTO_MAX) {
            throw new InvalidArgumentException('Texto longo demais: resuma ou mande o detalhe num link.');
        }
        if ($de !== null && !in_array($e['coluna'], $de, true)) {
            throw new InvalidArgumentException('Esse botão agora não vale: o perfil está em "' . self::nomeColuna($e['coluna']) . '".');
        }
        $x = $e['extra'];
        $quem = (string) ($actor['nome'] ?? 'Gestor');

        if ($acao === 'marcar_item') {
            $achou = false;
            foreach ($x['proposta'] as &$i) {
                if ($i['id'] === $alvo) {
                    $i['feito'] = empty($i['feito']);
                    $achou = $i;
                }
            }
            unset($i);

            if ($achou === false) {
                throw new InvalidArgumentException('Item da proposta não encontrado.');
            }
            $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => $quem, 'texto' => ($achou['feito'] ? 'Marcou feito: ' : 'Desmarcou: ') . $achou['titulo']];
            $this->salvar($id, $x, $agora);

            return ['ok' => true, 'id' => $id, 'item' => $alvo, 'feito' => $achou['feito']];
        }

        if ($acao === 'responder_pendencia') {
            $achou = false;
            foreach ($x['pendencias'] as &$p) {
                if ($p['id'] === $alvo) {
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
            $this->salvar($id, $x, $agora);

            return ['ok' => true, 'id' => $id, 'coluna' => $e['coluna']];
        }

        $x['acoes'][] = ['id' => bin2hex(random_bytes(4)), 'acao' => $acao, 'texto' => $texto, 'quem' => $quem, 't' => $agora->format(DATE_ATOM)];
        $this->salvarExtra($id, $x);
        $this->mover($id, $para, $rotulo . ($texto !== '' ? ': ' . mb_substr($texto, 0, 300) : ''), $quem, $agora);

        return ['ok' => true, 'id' => $id, 'coluna' => $para, 'etapa' => self::nomeColuna($para)];
    }

    // ---- interno

    /** Para o escritório: ids dos itens da proposta já marcados pelo gestor e os que faltam (sem os só de leitura). */
    private static function marcados(string $json): array
    {
        $itens = array_filter(self::extra($json)['proposta'], static fn (array $i): bool => !in_array($i['id'], static::SEM_MARCAR, true));

        return ['itens_feitos' => array_values(array_column(array_filter($itens, static fn (array $i): bool => !empty($i['feito'])), 'id')),
            'itens_faltando' => array_values(array_column(array_filter($itens, static fn (array $i): bool => empty($i['feito'])), 'id'))];
    }

    /** O escritório pode pôr em "Otimizado"? null = pode; texto = por que não (o botão Conferi do gestor não passa por aqui). */
    protected function motivoParaNaoOtimizar(array $extra): ?string
    {
        return null;
    }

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
            $prazo = $prazo !== null ? self::maisDiasUteis(new DateTimeImmutable((string) $prazo), $dias)->format('Y-m-d') : null;
            $pausadoDesde = null;
        }
        if (in_array($para, self::PAUSAM, true) && empty($pausadoDesde)) {
            $pausadoDesde = $agora->format(DATE_ATOM);
        }
        $x = $e['extra'];
        $x['linha'][] = ['t' => $agora->format(DATE_ATOM), 'quem' => $quem, 'texto' => '→ ' . self::nomeColuna($para) . ($texto !== '' ? ': ' . $texto : '')];
        $this->pdo->prepare('UPDATE esteira SET coluna = ?, prazo = ?, pausado_desde = ?, dias_pausados = ?, extra = ?, atualizado_em = ? WHERE id = ?')
            ->execute([$para, $prazo, $pausadoDesde, $diasPausados, self::json(self::cortar($x)), $agora->format(DATE_ATOM), $id]);
    }

    private function salvar(int $id, array $x, DateTimeImmutable $agora): void
    {
        $this->pdo->prepare('UPDATE esteira SET extra = ?, atualizado_em = ? WHERE id = ?')->execute([self::json(self::cortar($x)), $agora->format(DATE_ATOM), $id]);
    }

    private function salvarExtra(int $id, array $x): void
    {
        $this->pdo->prepare('UPDATE esteira SET extra = ? WHERE id = ?')->execute([self::json(self::cortar($x)), $id]);
    }

    private function exigir(int $id): array
    {
        return $this->obter($id) ?? throw new InvalidArgumentException('Perfil não encontrado.');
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
        $p = $this->prazo($e, $agora);

        return ['id' => (int) $e['id'], 'cliente_id' => (int) $e['cliente_id'], 'cliente_nome' => $e['cliente_nome'], 'gestor_id' => $e['gestor_id'] === null ? null : (int) $e['gestor_id'],
            'gestor_nome' => $e['gestor_nome'] ?? null, 'coluna' => $e['coluna'], 'etapa' => self::nomeColuna($e['coluna']), 'prazo' => $e['prazo'], 'prazo_atual' => $p['prazo'],
            'dias_restantes' => $p['dias_restantes'], 'cor' => $p['cor'], 'dominio_cliente' => (string) ($e['dominio'] ?? ''), 'extra' => $e['extra'], 'atualizado_em' => $e['atualizado_em']];
    }

    /** Dias úteis da pausa: de pausado_desde até hoje (pausa de sexta a segunda = 1). */
    private static function dias(string $desde, DateTimeImmutable $agora): int
    {
        $a = new DateTimeImmutable(substr($desde, 0, 10));
        $b = new DateTimeImmutable($agora->format('Y-m-d'));

        return $b > $a ? self::diasUteisEntre($a, $b) : 0;
    }

    /** Dias úteis (seg a sex) depois de $a até $b, incluindo $b. */
    private static function diasUteisEntre(DateTimeImmutable $a, DateTimeImmutable $b): int
    {
        $n = 0;
        for ($d = $a->modify('+1 day'); $d <= $b; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') <= 5) {
                $n++;
            }
        }

        return $n;
    }

    private static function extra(string $json): array
    {
        $x = json_decode($json, true);
        $x = is_array($x) ? $x : [];

        return $x + ['proposta' => [], 'pendencias' => [], 'acoes' => [], 'linha' => []];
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
        $j = json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $j !== false ? $j : throw new RuntimeException('Não consegui gravar o cartão do perfil (dados inválidos).');
    }

    /** Uma escrita por vez no cartão: pega a trava de escrita do SQLite antes de ler (mesmo cuidado da Esteira de Sites). */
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
