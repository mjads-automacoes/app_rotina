<?php

declare(strict_types=1);

/**
 * Análise do dia (03/12/2026): o escritório publica a análise de cada cliente com até 3 sugestões; o gestor decide
 * pelos botões e confirma orçamentos. A Rotina só guarda e mostra: não calcula ritmo nem meta.
 * Gestor só vê e decide os clientes em que ele é o gestor; admin vê e decide tudo.
 */
final class Analise
{
    public const NIVEIS = ['vermelho', 'amarelo', 'verde', 'cinza'];
    public const TIPOS = ['otm', 'criativo', 'verba', 'manual'];
    public const DIAS = [1 => 'segunda', 2 => 'terca', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sabado', 7 => 'domingo'];

    /** Ações aceitas por tipo de sugestão => estado que a sugestão ganha. "desfazer" vale para todos. */
    private const ACOES = [
        'otm' => ['aprovar' => 'aprovada', 'ignorar' => 'ignorada'],
        'criativo' => ['pedir' => 'pedida', 'ignorar' => 'ignorada'],
        'verba' => ['feito' => 'feita', 'ignorar' => 'ignorada'],
        'manual' => ['feito' => 'feita', 'ignorar' => 'ignorada'],
    ];

    /** Para levar o orçamento a mês (mesma conta do escritório, orcamentoParaMensal). */
    private const POR_MES = ['dia' => 30.4, 'semana' => 4.33, 'mes' => 1.0];

    private const MAX_SUGESTOES = 3;
    private const MAX_TEXTO = 300;
    private const MAX_DADOS = 20 * 1024;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Grava (ou substitui) as análises de uma data. Republicar no mesmo dia troca a análise e o texto/dados das sugestões
     * ainda pendentes; as já decididas ficam como estão; pendente que não veio de novo sai. Lote com erro não grava nada.
     */
    public function publicar(string $data, array $analises): array
    {
        $this->validarData($data);

        if (!array_is_list($analises)) {
            throw new InvalidArgumentException('As análises precisam vir numa lista.');
        }

        $limpas = [];

        foreach ($analises as $i => $a) {
            $limpas[] = $this->validarAnalise(is_array($a) ? $a : [], $i + 1);
        }

        $vistos = array_column($limpas, 'cliente_id');

        if (count($vistos) !== count(array_unique($vistos))) {
            throw new InvalidArgumentException('O mesmo cliente veio mais de uma vez no lote.');
        }

        $gestores = $this->gestoresDosClientes($vistos);
        $inexistentes = [];
        $gravadas = 0;
        $agora = date(DATE_ATOM);
        $this->pdo->beginTransaction();

        try {
            foreach ($limpas as $a) {
                if (!array_key_exists($a['cliente_id'], $gestores)) {
                    $inexistentes[] = $a['cliente_id'];
                    continue;
                }

                $this->gravarAnalise($data, $a, $gestores[$a['cliente_id']], $agora);
                $gravadas++;
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return ['gravadas' => $gravadas, 'clientes_inexistentes' => $inexistentes];
    }

    /** Clientes de todas as situações que entram na rotina (ativo, alerta, churn...), para o escritório ligar com as fichas. */
    public function clientes(): array
    {
        $naRotina = Clientes::situacoesNaRotina($this->pdo) ?: ['-'];
        $st = $this->pdo->prepare('SELECT c.id, c.nome, c.empresa, c.gestor_id, u.nome AS gestor_nome, c.dias, c.turno, c.orcamento, c.status, c.meta_conta_id, c.google_ads_id, c.slug, c.onboarding
            FROM clientes c LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE c.em_onboarding = 0 AND c.status IN (' . implode(',', array_fill(0, count($naRotina), '?')) . ') ORDER BY c.nome COLLATE NOCASE, c.id');
        $st->execute($naRotina);

        return array_map([$this, 'formatarCliente'], $st->fetchAll());
    }

    /** Clientes da rotina que têm o dia da semana da data (fuso da Rotina). */
    public function clientesDoDia(string $data): array
    {
        $dia = self::DIAS[(int) $this->validarData($data)->format('N')];

        return array_values(array_filter($this->clientes(), static fn (array $c): bool => in_array($dia, $c['dias'], true)));
    }

    /** Análises de um dia de um gestor. Gestor: sempre ele. Admin: o gestor pedido ou, sem pedido, ele mesmo. */
    public function doDia(array $u, string $data, ?int $gestorId = null): array
    {
        $this->validarData($data);
        $alvo = ($u['papel'] ?? '') === 'admin' && $gestorId !== null ? $gestorId : (int) $u['id'];
        $st = $this->pdo->prepare('SELECT id, nome FROM usuarios WHERE id = ?');
        $st->execute([$alvo]);
        $gestor = $st->fetch();

        if ($gestor === false) {
            throw new RuntimeException('Pessoa não encontrada.');
        }

        $st = $this->pdo->prepare("SELECT a.*, c.nome AS cliente_nome FROM analises a JOIN clientes c ON c.id = a.cliente_id
            WHERE a.data = ? AND c.gestor_id = ?
            ORDER BY CASE a.nivel WHEN 'vermelho' THEN 0 WHEN 'amarelo' THEN 1 WHEN 'verde' THEN 2 ELSE 3 END, c.nome COLLATE NOCASE, c.id");
        $st->execute([$data, $alvo]);
        $analises = $st->fetchAll();
        $sugestoes = [];

        if ($analises !== []) {
            $ids = array_column($analises, 'id');
            $st = $this->pdo->prepare($this->sqlSugestao() . ' WHERE s.analise_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY s.id');
            $st->execute($ids);

            foreach ($st->fetchAll() as $s) {
                $sugestoes[(int) $s['analise_id']][] = $this->formatarSugestao($s);
            }
        }

        return [
            'data' => $data,
            'gestor' => ['id' => (int) $gestor['id'], 'nome' => (string) $gestor['nome']],
            'analises' => array_map(fn (array $a): array => [
                'id' => (int) $a['id'],
                'data' => (string) $a['data'],
                'cliente_id' => (int) $a['cliente_id'],
                'cliente_nome' => (string) $a['cliente_nome'],
                'gestor_id' => $a['gestor_id'] !== null ? (int) $a['gestor_id'] : null,
                'nivel' => (string) $a['nivel'],
                'campanha_ativa' => (bool) $a['campanha_ativa'],
                'dados' => $this->json((string) $a['dados']),
                'criado_em' => (string) $a['criado_em'],
                'sugestoes' => $sugestoes[(int) $a['id']] ?? [],
            ], $analises),
        ];
    }

    /** Botão do gestor numa sugestão. Pode mudar ou desfazer enquanto o escritório não tratou. */
    public function decidir(array $u, int $sugestaoId, string $acao): array
    {
        $st = $this->pdo->prepare('SELECT s.id, s.tipo, s.tratada_em, c.gestor_id FROM analise_sugestoes s
            JOIN analises a ON a.id = s.analise_id JOIN clientes c ON c.id = a.cliente_id WHERE s.id = ?');
        $st->execute([$sugestaoId]);
        $s = $st->fetch();

        if ($s === false) {
            throw new RuntimeException('Sugestão não encontrada.');
        }

        $this->exigirGestorDoCliente($u, $s['gestor_id']);

        if ($s['tratada_em'] !== null) {
            throw new InvalidArgumentException('O escritório já tratou essa sugestão; não dá mais para mudar.');
        }

        $agora = date(DATE_ATOM);

        if ($acao === 'desfazer') {
            $up = $this->pdo->prepare("UPDATE analise_sugestoes SET estado = 'pendente', decidido_por = NULL, decidido_em = NULL, atualizado_em = ? WHERE id = ? AND tratada_em IS NULL");
            $up->execute([$agora, $sugestaoId]);
            $this->exigirNaoTratada($up);
        } else {
            $estado = self::ACOES[$s['tipo']][$acao] ?? null;

            if ($estado === null) {
                throw new InvalidArgumentException('Ação inválida para essa sugestão.');
            }

            $up = $this->pdo->prepare('UPDATE analise_sugestoes SET estado = ?, decidido_por = ?, decidido_em = ?, atualizado_em = ? WHERE id = ? AND tratada_em IS NULL');
            $up->execute([$estado, $u['id'] ?? null, $agora, $agora, $sugestaoId]);
            $this->exigirNaoTratada($up);
        }

        $st = $this->pdo->prepare($this->sqlSugestao() . ' WHERE s.id = ?');
        $st->execute([$sugestaoId]);

        return $this->formatarSugestao($st->fetch());
    }

    /** O escritório pode ter tratado a sugestão entre a leitura e a gravação: nenhuma linha mudou. */
    private function exigirNaoTratada(PDOStatement $up): void
    {
        if ($up->rowCount() === 0) {
            throw new InvalidArgumentException('Sugestão já tratada pelo escritório; não dá mais para mudar.');
        }
    }

    /** Decisões do gestor que o escritório ainda não tratou. */
    public function decisoesPendentes(): array
    {
        $st = $this->pdo->query("SELECT s.codigo, s.tipo, s.estado, s.texto, s.dados, a.cliente_id, c.nome AS cliente_nome, a.data,
                s.decidido_por, u.nome AS decidido_por_nome, s.decidido_em
            FROM analise_sugestoes s JOIN analises a ON a.id = s.analise_id JOIN clientes c ON c.id = a.cliente_id
            LEFT JOIN usuarios u ON u.id = s.decidido_por
            WHERE s.estado IN ('aprovada','pedida','feita','ignorada') AND s.tratada_em IS NULL
            ORDER BY s.decidido_em, s.id");

        return array_map(fn (array $s): array => [
            'codigo' => (string) $s['codigo'],
            'tipo' => (string) $s['tipo'],
            'estado' => (string) $s['estado'],
            'texto' => (string) $s['texto'],
            'dados' => $this->json((string) $s['dados']),
            'cliente_id' => (int) $s['cliente_id'],
            'cliente_nome' => (string) $s['cliente_nome'],
            'data' => (string) $s['data'],
            'decidido_por' => ['id' => $s['decidido_por'] !== null ? (int) $s['decidido_por'] : null, 'nome' => (string) ($s['decidido_por_nome'] ?? '')],
            'decidido_em' => $s['decidido_em'],
        ], $st->fetchAll());
    }

    /** O escritório marca o que fez com a decisão. OTM aprovada vira executada ou falhou; as outras guardam o estado. */
    public function marcar(string $codigo, string $resultado, string $texto = ''): void
    {
        if (!in_array($resultado, ['executada', 'falhou', 'registrada'], true)) {
            throw new InvalidArgumentException('O resultado precisa ser executada, falhou ou registrada.');
        }

        $st = $this->pdo->prepare('SELECT id, estado FROM analise_sugestoes WHERE codigo = ?');
        $st->execute([$codigo]);
        $s = $st->fetch();

        if ($s === false) {
            throw new RuntimeException('Sugestão não encontrada.');
        }

        if ($s['estado'] === 'pendente') {
            throw new InvalidArgumentException('O gestor ainda não decidiu essa sugestão.');
        }

        $estado = $s['estado'] === 'aprovada' && $resultado !== 'registrada' ? $resultado : $s['estado'];
        $texto = trim($texto);
        $agora = date(DATE_ATOM);
        $this->pdo->prepare('UPDATE analise_sugestoes SET estado = ?, tratada_em = ?, resultado = ?, atualizado_em = ? WHERE id = ?')
            ->execute([$estado, $agora, $texto === '' ? $resultado : $resultado . ': ' . $texto, $agora, $s['id']]);
    }

    /**
     * Gestor confirma o orçamento do cliente na tela. $v = valor, unidade (dia|semana|mes) e, opcionais, divisão Meta/Google
     * (tem que somar o valor) e meta de custo por resultado. Aceito de R$ 50 a R$ 50.000 por mês.
     */
    public function confirmarOrcamento(array $u, int $clienteId, array $v): int
    {
        $st = $this->pdo->prepare('SELECT id, gestor_id FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $c = $st->fetch();

        if ($c === false) {
            throw new RuntimeException('Cliente não encontrado.');
        }

        $this->exigirGestorDoCliente($u, $c['gestor_id']);
        $valor = $this->numero($v['valor'] ?? null, 'O valor');
        $unidade = (string) ($v['unidade'] ?? '');

        if ($valor === null || $valor <= 0) {
            throw new InvalidArgumentException('Informe um valor maior que zero.');
        }

        if (!isset(self::POR_MES[$unidade])) {
            throw new InvalidArgumentException('A unidade precisa ser dia, semana ou mês.');
        }

        $mensal = $valor * self::POR_MES[$unidade];

        if ($mensal < 50 || $mensal > 50000) {
            throw new InvalidArgumentException('O orçamento precisa ficar entre R$ 50 e R$ 50.000 por mês.');
        }

        $meta = $this->numero($v['meta'] ?? null, 'O valor do Meta');
        $google = $this->numero($v['google'] ?? null, 'O valor do Google');
        $metaCusto = $this->numero($v['meta_custo'] ?? null, 'A meta de custo');

        foreach ([$meta, $google] as $parte) {
            if ($parte !== null && $parte < 0) {
                throw new InvalidArgumentException('A divisão Meta/Google não pode ter valor negativo.');
            }
        }

        if ($meta !== null && $google !== null && abs($meta + $google - $valor) > 0.01) {
            throw new InvalidArgumentException('Meta + Google precisa somar o valor total.');
        }

        if (($meta === null) !== ($google === null) && ($meta ?? $google) > $valor + 0.01) {
            throw new InvalidArgumentException('Meta ou Google não pode passar do valor total.');
        }

        if ($metaCusto !== null && $metaCusto <= 0) {
            throw new InvalidArgumentException('A meta de custo precisa ser maior que zero.');
        }

        $this->pdo->prepare('INSERT INTO orcamento_confirmacoes (cliente_id, valor, unidade, meta, google, meta_custo, confirmado_por, confirmado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$clienteId, $valor, $unidade, $meta, $google, $metaCusto, $u['id'] ?? null, date(DATE_ATOM)]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Confirmações de orçamento que o escritório ainda não gravou na ficha. */
    public function orcamentosNaoLidos(): array
    {
        $st = $this->pdo->query('SELECT o.*, c.nome AS cliente_nome, u.nome AS confirmado_por_nome FROM orcamento_confirmacoes o
            JOIN clientes c ON c.id = o.cliente_id LEFT JOIN usuarios u ON u.id = o.confirmado_por
            WHERE o.lido_em IS NULL ORDER BY o.id');
        $f = static fn (mixed $x): ?float => $x === null ? null : (float) $x;

        return array_map(fn (array $o): array => [
            'id' => (int) $o['id'],
            'cliente_id' => (int) $o['cliente_id'],
            'cliente_nome' => (string) $o['cliente_nome'],
            'valor' => (float) $o['valor'],
            'unidade' => (string) $o['unidade'],
            'mensal' => round((float) $o['valor'] * self::POR_MES[$o['unidade']], 2),
            'meta' => $f($o['meta']),
            'google' => $f($o['google']),
            'meta_custo' => $f($o['meta_custo']),
            'confirmado_por' => ['id' => $o['confirmado_por'] !== null ? (int) $o['confirmado_por'] : null, 'nome' => (string) ($o['confirmado_por_nome'] ?? '')],
            'confirmado_em' => (string) $o['confirmado_em'],
        ], $st->fetchAll());
    }

    public function marcarOrcamentoLido(int $id): void
    {
        $st = $this->pdo->prepare('UPDATE orcamento_confirmacoes SET lido_em = ? WHERE id = ?');
        $st->execute([date(DATE_ATOM), $id]);

        if ($st->rowCount() === 0) {
            throw new RuntimeException('Confirmação de orçamento não encontrada.');
        }
    }

    private function gravarAnalise(string $data, array $a, ?int $gestorId, string $agora): void
    {
        $st = $this->pdo->prepare('SELECT id FROM analises WHERE data = ? AND cliente_id = ?');
        $st->execute([$data, $a['cliente_id']]);
        $id = $st->fetchColumn();

        // criado_em guarda a hora da última publicação (a tela mostra "Atualizado 8h31")
        if ($id === false) {
            $this->pdo->prepare('INSERT INTO analises (data, cliente_id, gestor_id, nivel, campanha_ativa, dados, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$data, $a['cliente_id'], $gestorId, $a['nivel'], $a['campanha_ativa'], $a['dados'], $agora]);
            $id = (int) $this->pdo->lastInsertId();
        } else {
            $id = (int) $id;
            $this->pdo->prepare('UPDATE analises SET gestor_id = ?, nivel = ?, campanha_ativa = ?, dados = ?, criado_em = ? WHERE id = ?')
                ->execute([$gestorId, $a['nivel'], $a['campanha_ativa'], $a['dados'], $agora, $id]);
        }

        $st = $this->pdo->prepare('SELECT codigo, estado FROM analise_sugestoes WHERE analise_id = ?');
        $st->execute([$id]);
        $existentes = array_column($st->fetchAll(), 'estado', 'codigo');
        $novos = [];
        $upd = $this->pdo->prepare("UPDATE analise_sugestoes SET texto = ?, dados = ?, atualizado_em = ? WHERE codigo = ? AND estado = 'pendente'");
        $ins = $this->pdo->prepare('INSERT INTO analise_sugestoes (analise_id, codigo, tipo, texto, dados, atualizado_em) VALUES (?, ?, ?, ?, ?, ?)');

        foreach ($a['sugestoes'] as $s) {
            $codigo = $data . ':' . $a['cliente_id'] . ':' . $s['tipo'];
            $novos[] = $codigo;

            if (array_key_exists($codigo, $existentes)) {
                $upd->execute([$s['texto'], $s['dados'], $agora, $codigo]);
            } else {
                $ins->execute([$id, $codigo, $s['tipo'], $s['texto'], $s['dados'], $agora]);
            }
        }

        $del = $this->pdo->prepare("DELETE FROM analise_sugestoes WHERE codigo = ? AND estado = 'pendente'");

        foreach (array_diff(array_keys($existentes), $novos) as $codigo) {
            $del->execute([$codigo]);
        }
    }

    private function validarAnalise(array $a, int $n): array
    {
        $clienteId = $a['cliente_id'] ?? null;

        if (!is_int($clienteId) || $clienteId <= 0) {
            throw new InvalidArgumentException("Análise {$n}: cliente_id inválido.");
        }

        $nivel = $a['nivel'] ?? null;

        if (!in_array($nivel, self::NIVEIS, true)) {
            throw new InvalidArgumentException("Análise {$n}: nível precisa ser vermelho, amarelo, verde ou cinza.");
        }

        $sugestoes = $a['sugestoes'] ?? [];

        if (!is_array($sugestoes) || !array_is_list($sugestoes)) {
            throw new InvalidArgumentException("Análise {$n}: as sugestões precisam vir numa lista.");
        }

        if (count($sugestoes) > self::MAX_SUGESTOES) {
            throw new InvalidArgumentException("Análise {$n}: no máximo 3 sugestões.");
        }

        $limpas = [];

        foreach ($sugestoes as $s) {
            $tipo = is_array($s) ? ($s['tipo'] ?? null) : null;

            if (!in_array($tipo, self::TIPOS, true)) {
                throw new InvalidArgumentException("Análise {$n}: tipo de sugestão precisa ser otm, criativo, verba ou manual.");
            }

            if (isset($limpas[$tipo])) {
                throw new InvalidArgumentException("Análise {$n}: só uma sugestão de cada tipo ({$tipo} repetido).");
            }

            $texto = $s['texto'] ?? null;

            if (is_string($texto) && !mb_check_encoding($texto, 'UTF-8')) {
                throw new InvalidArgumentException("Análise {$n}: o texto da sugestão precisa ser UTF-8.");
            }

            if (!is_string($texto) || trim($texto) === '' || mb_strlen($texto) > self::MAX_TEXTO) {
                throw new InvalidArgumentException("Análise {$n}: o texto da sugestão precisa ter de 1 a 300 caracteres.");
            }

            $limpas[$tipo] = ['tipo' => $tipo, 'texto' => trim($texto), 'dados' => $this->dadosJson($s['dados'] ?? [], $n)];
        }

        return [
            'cliente_id' => $clienteId,
            'nivel' => $nivel,
            'campanha_ativa' => !empty($a['campanha_ativa']) ? 1 : 0,
            'dados' => $this->dadosJson($a['dados'] ?? [], $n),
            'sugestoes' => array_values($limpas),
        ];
    }

    private function dadosJson(mixed $dados, int $n): string
    {
        if (!is_array($dados) || ($dados !== [] && array_is_list($dados))) {
            throw new InvalidArgumentException("Análise {$n}: dados precisa ser um objeto.");
        }

        try {
            $json = json_encode($dados === [] ? new stdClass() : $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException("Análise {$n}: dados com texto inválido (precisa ser UTF-8).");
        }

        if (strlen($json) > self::MAX_DADOS) {
            throw new InvalidArgumentException("Análise {$n}: dados passa de 20 KB.");
        }

        return $json;
    }

    /** Data AAAA-MM-DD válida, no fuso da Rotina. */
    private function validarData(string $data): DateTimeImmutable
    {
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $data, new DateTimeZone((string) rotina_config('timezone')))
            : false;

        if ($d === false || $d->format('Y-m-d') !== $data) {
            throw new InvalidArgumentException('A data precisa estar no formato AAAA-MM-DD.');
        }

        return $d;
    }

    /** gestor_id de cada cliente que existe (cliente_id => gestor_id ou null). */
    private function gestoresDosClientes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $st = $this->pdo->prepare('SELECT id, gestor_id FROM clientes WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute(array_values($ids));
        $r = [];

        foreach ($st->fetchAll() as $c) {
            $r[(int) $c['id']] = $c['gestor_id'] !== null ? (int) $c['gestor_id'] : null;
        }

        return $r;
    }

    private function exigirGestorDoCliente(array $u, mixed $gestorId): void
    {
        if (($u['papel'] ?? '') !== 'admin' && ($gestorId === null || (int) $gestorId !== (int) ($u['id'] ?? 0))) {
            throw new AcessoNegado('Só o gestor do cliente ou o administrador pode fazer isso.');
        }
    }

    private function numero(mixed $x, string $nome): ?float
    {
        if ($x === null || $x === '') {
            return null;
        }

        if (!is_int($x) && !is_float($x) && !(is_string($x) && is_numeric($x))) {
            throw new InvalidArgumentException($nome . ' precisa ser um número.');
        }

        return (float) $x;
    }

    private function sqlSugestao(): string
    {
        return 'SELECT s.*, u.nome AS decidido_por_nome FROM analise_sugestoes s LEFT JOIN usuarios u ON u.id = s.decidido_por';
    }

    private function formatarSugestao(array $s): array
    {
        return [
            'id' => (int) $s['id'],
            'codigo' => (string) $s['codigo'],
            'tipo' => (string) $s['tipo'],
            'texto' => (string) $s['texto'],
            'dados' => $this->json((string) $s['dados']),
            'estado' => (string) $s['estado'],
            'decidido_por_nome' => $s['decidido_por_nome'] ?? null,
            'decidido_em' => $s['decidido_em'],
            'tratada_em' => $s['tratada_em'],
            'resultado' => (string) $s['resultado'],
        ];
    }

    private static function fichaPendente(string $json): bool
    {
        $ob = json_decode($json, true);

        return is_array($ob) && !empty($ob['cartao']) && empty($ob['ficha_em']);
    }

    private function formatarCliente(array $c): array
    {
        return [
            'id' => (int) $c['id'],
            'nome' => (string) $c['nome'],
            'empresa' => (string) $c['empresa'],
            'gestor_id' => $c['gestor_id'] !== null ? (int) $c['gestor_id'] : null,
            'gestor_nome' => $c['gestor_nome'] !== null ? (string) $c['gestor_nome'] : null,
            'dias' => array_values(array_filter(array_map('trim', explode(',', (string) $c['dias'])), static fn (string $d): bool => $d !== '')),
            'turno' => (string) $c['turno'],
            'orcamento' => (string) $c['orcamento'],
            'status' => (string) $c['status'],
            'meta_conta_id' => (string) $c['meta_conta_id'],
            'google_ads_id' => (string) $c['google_ads_id'],
            // cartão de onboarding (16/12/2026): pasta do escritório (slug) e se ainda espera a ficha do passo 3e
            'slug' => (string) ($c['slug'] ?? ''),
            'ficha_pendente' => self::fichaPendente((string) ($c['onboarding'] ?? '')),
        ];
    }

    private function json(string $texto): array
    {
        $v = json_decode($texto, true);

        return is_array($v) ? $v : [];
    }
}
