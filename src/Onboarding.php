<?php

declare(strict_types=1);

/**
 * "Onboarding feito" (mapa do dono, 02/12/2026): ao clicar na ficha, nascem para o gestor do cliente as tarefas do inicio,
 * a depender do entregavel (todos tem Trafego):
 * - todos: Resolver acessos, Preparar kickoff, Analisar cliente (+ Otimizar perfil Google, que nao segura o cliente como Novo);
 * - criativo e site nao viram mais tarefa (16/12/2026): o escritorio produz sozinho (rodada de producao e Esteira de Sites);
 * Cartao de onboarding (16/12/2026): cliente novo nasce com a marca em_onboarding = 1 (fica so nesta aba), recebe as anotacoes
 * da reuniao e a leitura do escritorio; ao clicar "Onboarding feito" perde a marca e aparece em Clientes.
 * - "Completo" ou com "Social Media" / com "Video Maker": ficam marcados para as esteiras (partes 2 e 3 do projeto).
 * Quando todas essas tarefas sao concluidas, o cliente ganha um dia (o mais vazio do gestor) e passa a fazer parte da rotina.
 */
final class Onboarding
{
    public const TAREFAS = ['acessos' => 'RESOLVER ACESSOS', 'kickoff' => 'PREPARAR KICKOFF', 'criativo' => 'SOLICITAR CRIATIVO', 'analisar' => 'ANALISAR CLIENTE', 'site' => 'SOLICITAR SITE', 'google' => 'OTIMIZAR PERFIL GOOGLE', 'instagram' => 'OTIMIZAR PERFIL INSTAGRAM'];

    /** Campos que o escritorio extrai das anotacoes (bloco 2 do cartao). */
    /** Dados da ficha que o escritorio tambem tira das anotacoes (pedido do dono 22/12/2026): vao para a ficha no "Feito". */
    public const CAMPOS_FICHA_LEITURA = ['empresa', 'contato_nome', 'contato_telefone', 'contato_email', 'cnpj', 'cidade', 'estado', 'endereco', 'site', 'dominio',
        'whatsapp_comercial', 'meta_conta_id', 'google_ads_id', 'cores', 'logo', 'plataformas'];
    public const CAMPOS_LEITURA = ['oferta', 'servicos', 'publico', 'diferenciais', 'regiao', 'horario', 'tom', 'concorrentes', 'objetivo',
        'empresa', 'contato_nome', 'contato_telefone', 'contato_email', 'cnpj', 'cidade', 'estado', 'endereco', 'site', 'dominio',
        'whatsapp_comercial', 'meta_conta_id', 'google_ads_id', 'cores', 'logo', 'plataformas'];

    /** Quantos campos da ficha o ultimo "Onboarding feito" preencheu (mostrado no aviso da tela). */
    public int $fichaPreenchida = 0;

    private const EXTRAS_CARTAO = ['whatsapp_comercial', 'dominio', 'meta_conta_id', 'google_ads_id'];

    public function __construct(private PDO $pdo, private Tarefas $tarefas, private Clientes $clientes, private ?Esteira $esteira = null, private ?Sites $sites = null, private ?PerfilGoogle $perfilGoogle = null, private ?PerfilInstagram $perfilInstagram = null)
    {
    }

    /** O que o entregavel pede: lp (site), social (esteira de Social Media), video (esteira de Video Maker). */
    public static function caminhos(string $entregavel): array
    {
        $e = mb_strtolower($entregavel);
        $completo = str_starts_with($e, 'completo');

        return [
            'lp' => $completo || (bool) preg_match('/\blp\b/u', $e),
            'social' => $completo || str_contains($e, 'social'),
            'video' => str_contains(str_replace(' ', '', $e), 'videomaker') || str_contains($e, 'video maker'),
        ];
    }

    /**
     * Quadro da aba Onboarding (pedido do dono 02/12/2026): Agendar Onboarding -> Agendado -> Feito.
     * Agendar = clientes "Novo" sem reuniao marcada; Agendado = com data da 1a reuniao; Feito = onboarding feito (ultimos 30 dias),
     * com o andamento das tarefas do inicio.
     */
    public function quadro(array $actor, DateTimeImmutable $agora): array
    {
        $r = ['agendar' => [], 'agendado' => [], 'feito' => []];
        $nomes = array_column($this->pdo->query('SELECT id, nome FROM usuarios')->fetchAll(), 'nome', 'id');
        $limite = $agora->modify('-30 days')->format(DATE_ATOM);

        foreach ($this->clientes->listar($actor, null, true) as $c) {
            if ($c['status'] === 'desligado') {
                continue;
            }

            $id = (int) $c['id'];
            $feito = $this->estado($id);
            $agenda = $this->agenda($id);
            $item = ['id' => $id, 'nome' => (string) $c['nome'], 'gestor' => (string) ($nomes[$c['gestor_id']] ?? 'Sem responsável'), 'data' => $agenda,
                'em_onboarding' => (int) $c['em_onboarding'] === 1, 'lendo' => self::lendo($c['onboarding'])];

            if ($feito !== null) {
                if ((string) $feito['feito_em'] < $limite) {
                    continue;
                }

                $st = $this->pdo->prepare("SELECT COUNT(*), SUM(CASE WHEN s.tipo = 'fechado' THEN 1 ELSE 0 END) FROM tarefas t JOIN status s ON s.id = t.status_id WHERE t.origem_chave LIKE ?");
                $st->execute(['onb:' . $id . ':%']);
                [$total, $feitas] = $st->fetch(PDO::FETCH_NUM);
                $r['feito'][] = $item + ['feito_em' => $feito['feito_em'], 'tarefas' => (int) $total, 'feitas' => (int) $feitas, 'concluido' => !empty($feito['concluido_em'])];
            } elseif ($agenda !== null) {
                $r['agendado'][] = $item;
            } elseif ($c['status'] === 'novo' || (int) $c['em_onboarding'] === 1) {
                // cartão de onboarding aparece aqui qualquer que seja a situação (cliente do social reaproveitado vem "ativo")
                $r['agendar'][] = $item;
            }
        }

        usort($r['agendado'], static fn (array $a, array $b): int => strcmp((string) $a['data'], (string) $b['data']));

        return $r;
    }

    /** Nome comparavel: sem acento, minusculas, espacos colapsados. */
    public static function chaveNome(string $nome): string
    {
        $mapa = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n'];

        return trim((string) preg_replace('/\s+/u', ' ', strtr(mb_strtolower($nome), $mapa)));
    }

    private function exigirObrigatorios(string $nome, int $gestorId, string $entregaveis, string $orcamento): void
    {
        if (trim($nome) === '') {
            throw new InvalidArgumentException('Informe o nome do cliente.');
        }

        if ($gestorId <= 0) {
            throw new InvalidArgumentException('Escolha o gestor do cliente.');
        }

        if (!in_array($entregaveis, array_map('strval', array_column($this->clientes->entregaveis(), 'id')), true)) {
            throw new InvalidArgumentException('Escolha o plano (entregáveis) do cliente.');
        }

        if (!preg_match('/[1-9]/', $orcamento)) {
            throw new InvalidArgumentException('Informe o orçamento de anúncios (em reais).');
        }
    }

    /**
     * Cartao novo na aba Onboarding (criado na Rotina ou pelo WhatsApp). Gestor cria so para si; admin escolhe o gestor.
     * Nome repetido: reaproveita o cliente que ainda nao teve onboarding; recusa quem ja teve.
     */
    public function novoCartao(array $actor, array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $gestorId = $actor['papel'] === 'admin' ? (int) ($dados['gestor_id'] ?? 0) : (int) $actor['id'];
        $entregaveis = trim((string) ($dados['entregaveis'] ?? ''));
        $orcamento = trim((string) ($dados['orcamento'] ?? ''));
        $notas = trim((string) ($dados['notas'] ?? ''));
        $this->exigirObrigatorios($nome, $gestorId, $entregaveis, $orcamento);

        $chave = self::chaveNome($nome);
        $todos = $this->pdo->query("SELECT id, nome, gestor_id, entregaveis, orcamento, onboarding, status, dias FROM clientes WHERE status <> 'desligado'")->fetchAll();
        $naRotina = Clientes::situacoesNaRotina($this->pdo);

        foreach ($todos as $c) {
            if (self::chaveNome((string) $c['nome']) !== $chave) {
                continue;
            }

            $id = (int) $c['id'];
            $dono = (int) $c['gestor_id'];

            // recusa quem já teve onboarding, quem já está na rotina (situação da rotina e com dia) e cliente de outro gestor
            $jaNaRotina = in_array((string) $c['status'], $naRotina, true) && trim((string) $c['dias']) !== '';

            if ($this->estado($id) !== null || $jaNaRotina || ($actor['papel'] !== 'admin' && $dono > 0 && $dono !== (int) $actor['id'])) {
                throw new InvalidArgumentException('Já existe o cliente ' . $c['nome'] . ' (id ' . $id . ').');
            }

            $ob = json_decode((string) $c['onboarding'], true);
            $ob = is_array($ob) ? $ob : [];

            $ob['cartao'] ??= self::carimbo();

            if ($notas !== '' && trim((string) ($ob['notas'] ?? '')) === '') {
                $ob['notas'] = $notas;
                $ob['notas_em'] = self::carimbo();
            }

            $this->pdo->prepare("UPDATE clientes SET em_onboarding = 1, gestor_id = COALESCE(gestor_id, ?),
                entregaveis = CASE WHEN entregaveis = '' THEN ? ELSE entregaveis END, orcamento = CASE WHEN orcamento = '' THEN ? ELSE orcamento END,
                onboarding = ?, atualizado_em = ? WHERE id = ?")
                ->execute([$gestorId, $entregaveis, mb_substr($orcamento, 0, 60), json_encode($ob, JSON_UNESCAPED_UNICODE), date(DATE_ATOM), $id]);

            return ['id' => $id, 'reaproveitado' => true];
        }

        $id = $this->clientes->criar($actor, ['nome' => $nome, 'gestor_id' => $gestorId, 'status' => 'novo', 'entregaveis' => $entregaveis, 'orcamento' => $orcamento]);
        // "cartao" = nasceu como cartão de onboarding: depois do feito, o escritório monta a ficha mesmo sem anotações
        $ob = ['cartao' => self::carimbo()] + ($notas !== '' ? ['notas' => $notas, 'notas_em' => self::carimbo()] : []);
        $this->pdo->prepare('UPDATE clientes SET em_onboarding = 1, onboarding = ? WHERE id = ?')->execute([json_encode($ob, JSON_UNESCAPED_UNICODE), $id]);

        return ['id' => $id, 'reaproveitado' => false];
    }

    // ---------- webhook do ClickUp (pedido do dono 22/12/2026): cliente novo do ClickUp vira cartao em "Agendar Onboarding" ----------

    private const CHAVE_WEBHOOK = 'onboarding_webhook_token';

    /** Token do link (32 hex). Cria na primeira vez; $novo = true troca (o link antigo para de funcionar). So admin. */
    public function tokenWebhook(array $actor, bool $novo = false): string
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador vê o link do webhook.');
        }

        $atual = $this->pdo->query("SELECT valor FROM configuracoes WHERE chave = '" . self::CHAVE_WEBHOOK . "'")->fetchColumn();

        if (!$novo && is_string($atual) && preg_match('/^[0-9a-f]{32}$/', $atual)) {
            return $atual;
        }

        $token = bin2hex(random_bytes(16));
        $this->pdo->prepare('INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor')->execute([self::CHAVE_WEBHOOK, $token]);

        return $token;
    }

    public function webhookValido(string $token): bool
    {
        $atual = $this->pdo->query("SELECT valor FROM configuracoes WHERE chave = '" . self::CHAVE_WEBHOOK . "'")->fetchColumn();

        return is_string($atual) && strlen($atual) === 32 && hash_equals($atual, $token);
    }

    /**
     * Cliente que chegou do ClickUp pelo webhook: cria o cartao em "Agendar Onboarding" (ou reaproveita o cliente que
     * ainda nao teve onboarding). Gestor pelo status ou pelo responsavel da tarefa; plano, orcamento e o resto da ficha
     * pelos campos (mesma leitura da importacao). Descricao e campos viram as anotacoes do cartao, para o escritorio ler.
     * Quem ja teve onboarding ou ja esta na rotina nao e mexido.
     */
    public function doClickup(array $t, Importacao $imp): array
    {
        $d = $imp->dadosDaTarefa($t);
        $campos = (array) (json_decode((string) $d['clickup_dados'], true)['campos'] ?? []);
        $taskId = (string) ($t['id'] ?? '');
        $gestor = $imp->gestorDoStatus((string) ($t['status']['status'] ?? ''));

        foreach ($gestor === null ? $t['assignees'] ?? [] : [] as $a) {
            $gestor ??= $imp->gestorDoStatus((string) ($a['username'] ?? ''));
        }

        $linhas = array_map(static fn (array $c): string => $c['nome'] . ': ' . $c['valor'], $campos);
        $notas = mb_substr(trim($d['observacoes'] . ($linhas !== [] ? "\n\n" . implode("\n", $linhas) : '')), 0, 30000);
        $naRotina = Clientes::situacoesNaRotina($this->pdo);
        $existente = null;

        if ($taskId !== '') {
            $existente = $this->clientes->buscarPorClickup(null, $taskId);
        }

        if ($existente === null) {
            $chave = self::chaveNome($d['nome']);

            foreach ($this->pdo->query("SELECT * FROM clientes WHERE status <> 'desligado' ORDER BY id")->fetchAll() as $c) {
                if (self::chaveNome((string) $c['nome']) === $chave) {
                    $existente = $c;
                    break;
                }
            }
        }

        if ($existente !== null && ($existente['status'] ?? '') !== 'desligado') {
            $id = (int) $existente['id'];
            $jaNaRotina = in_array((string) $existente['status'], $naRotina, true) && trim((string) $existente['dias']) !== '';

            if ($this->estado($id) !== null || $jaNaRotina) {
                return ['id' => $id, 'situacao' => 'ja_existe'];
            }

            $ob = json_decode((string) $existente['onboarding'], true);
            $ob = is_array($ob) ? $ob : [];
            $ob['cartao'] ??= self::carimbo();
            $ob['origem'] = 'clickup';

            if ($notas !== '' && trim((string) ($ob['notas'] ?? '')) === '') {
                $ob['notas'] = $notas;
                $ob['notas_em'] = self::carimbo();
            }

            $this->pdo->prepare('UPDATE clientes SET em_onboarding = 1, gestor_id = COALESCE(gestor_id, ?), clickup_id = COALESCE(clickup_id, ?),
                clickup_dados = COALESCE(clickup_dados, ?), onboarding = ?, atualizado_em = ? WHERE id = ?')
                ->execute([$gestor, $taskId !== '' ? $taskId : null, $d['clickup_dados'], json_encode($ob, JSON_UNESCAPED_UNICODE), date(DATE_ATOM), $id]);
            $imp->preencherFicha($id, $imp->extrairFicha($campos));

            return ['id' => $id, 'situacao' => 'atualizado'];
        }

        $dados = ['nome' => $d['nome'], 'link' => $d['link'], 'observacoes' => $d['observacoes'], 'status' => 'novo',
            'clickup_id' => $taskId !== '' ? $taskId : null, 'clickup_dados' => $d['clickup_dados']];
        $id = $gestor !== null ? $this->clientes->criar(Nucleo::sistema(), $dados + ['gestor_id' => $gestor]) : $this->clientes->criarSemGestor($dados);
        $ob = ['cartao' => self::carimbo(), 'origem' => 'clickup'] + ($notas !== '' ? ['notas' => $notas, 'notas_em' => self::carimbo()] : []);
        $this->pdo->prepare('UPDATE clientes SET em_onboarding = 1, onboarding = ? WHERE id = ?')->execute([json_encode($ob, JSON_UNESCAPED_UNICODE), $id]);
        $imp->preencherFicha($id, $imp->extrairFicha($campos));

        return ['id' => $id, 'situacao' => 'criado'];
    }

    /** Versao das anotacoes (com microssegundos: duas edicoes no mesmo segundo nao se confundem). */
    private static function carimbo(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d\TH:i:s.uP');
    }

    /** Ha anotacoes que o escritorio ainda nao leu: sem leitura, ou a leitura foi da versao anterior das notas. */
    public static function lendo(array $ob): bool
    {
        if (trim((string) ($ob['notas'] ?? '')) === '') {
            return false;
        }

        return !is_array($ob['leitura'] ?? null) || (string) ($ob['leitura']['notas_em'] ?? '') !== (string) ($ob['notas_em'] ?? '');
    }

    /** Tudo que o cartao mostra. */
    public function cartao(array $actor, int $id): array
    {
        $c = $this->clientes->buscar($actor, $id);
        $ob = $c['onboarding'];
        $gestor = $this->pdo->prepare('SELECT nome FROM usuarios WHERE id = ?');
        $gestor->execute([(int) $c['gestor_id']]);
        $planos = array_column($this->clientes->entregaveis(), 'nome', 'id');

        return ['id' => $id, 'nome' => (string) $c['nome'], 'gestor' => (string) ($gestor->fetchColumn() ?: 'Sem responsável'), 'gestor_id' => (int) $c['gestor_id'],
            'entregavel' => (string) ($planos[$c['entregaveis']] ?? ''), 'entregaveis' => (string) $c['entregaveis'], 'orcamento' => (string) $c['orcamento'], 'data' => $this->agenda($id),
            'em_onboarding' => (int) $c['em_onboarding'] === 1, 'feito' => $this->estado($id) !== null,
            'whatsapp_comercial' => (string) ($c['whatsapp_comercial'] ?? ''), 'dominio' => (string) ($c['dominio'] ?? ''),
            'meta_conta_id' => (string) ($c['meta_conta_id'] ?? ''), 'google_ads_id' => (string) ($c['google_ads_id'] ?? ''),
            'drive' => (string) ($ob['drive'] ?? ''), 'instagram' => (string) ($ob['instagram'] ?? ''), 'notas' => (string) ($ob['notas'] ?? ''),
            'leitura' => is_array($ob['leitura'] ?? null) ? $ob['leitura'] : null, 'corrigidos' => array_values((array) ($ob['corrigidos'] ?? [])),
            'lendo' => self::lendo($ob)];
    }

    /**
     * Responsavel do cartao (pedido do dono 22/12/2026, so admin): troca o gestor do cliente direto no cartao. Com o
     * onboarding ja feito, as tarefas do inicio ainda em aberto passam para o novo gestor.
     */
    public function trocarResponsavel(array $actor, int $id, int $gestorId): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador troca o responsável.');
        }

        if ($gestorId <= 0) {
            throw new InvalidArgumentException('Escolha o responsável.');
        }

        $this->clientes->atualizar($actor, $id, ['gestor_id' => $gestorId]);
        $this->pdo->prepare("UPDATE tarefas SET ordem_quadro = CASE WHEN responsavel_id = ? THEN ordem_quadro END, responsavel_id = ? WHERE cliente_id = ? AND (origem_chave LIKE ? OR origem_chave IN (?, ?))
            AND status_id IN (SELECT id FROM status WHERE tipo != 'fechado')")
            ->execute([$gestorId, $gestorId, $id, 'onb:' . $id . ':%', 'perfil-google:' . $id, 'perfil-instagram:' . $id]);

        return $this->cartao($actor, $id);
    }

    /** Menu ⋮ do cartao (22/12/2026), "Editar": nome, plano, orcamento e (admin) gestor. Cartao ja feito nao muda aqui. */
    public function editarCartao(array $actor, int $id, array $dados): array
    {
        $this->clientes->buscar($actor, $id);

        if ($this->estado($id) !== null) {
            throw new InvalidArgumentException('Onboarding já feito: edite pela ficha do cliente.');
        }

        $mudar = ['nome' => trim((string) ($dados['nome'] ?? '')), 'entregaveis' => trim((string) ($dados['entregaveis'] ?? '')), 'orcamento' => trim((string) ($dados['orcamento'] ?? ''))];
        $gestorId = $actor['papel'] === 'admin' ? (int) ($dados['gestor_id'] ?? 0) : (int) $actor['id'];
        $this->exigirObrigatorios($mudar['nome'], $gestorId, $mudar['entregaveis'], $mudar['orcamento']);

        if ($actor['papel'] === 'admin') {
            $mudar['gestor_id'] = $gestorId;
        }

        $this->clientes->atualizar($actor, $id, $mudar);

        return $this->cartao($actor, $id);
    }

    /**
     * Menu ⋮ do cartao, "Excluir": cliente que ainda e so "novo" (nasceu para o onboarding) e apagado, com as tarefas em
     * aberto; cliente que ja existia (ex.: veio da esteira do social) so sai do Onboarding e continua em Clientes.
     */
    public function excluirCartao(array $actor, int $id): string
    {
        $c = $this->clientes->buscar($actor, $id);

        if ($this->estado($id) !== null) {
            throw new InvalidArgumentException('Onboarding já feito: o cartão não pode ser excluído daqui.');
        }

        $this->pdo->prepare('DELETE FROM meta WHERE chave = ?')->execute(['onb_agenda:' . $id]);

        if ((string) $c['status'] === 'novo') {
            $this->clientes->excluir($actor, $id);

            return 'excluido';
        }

        $this->pdo->prepare("UPDATE clientes SET em_onboarding = 0, onboarding = '{}', atualizado_em = ? WHERE id = ?")->execute([date(DATE_ATOM), $id]);

        return 'fora_do_onboarding';
    }

    /** Salva o que a equipe escreveu no cartao (anotacoes, links, contas, correcoes da leitura, respostas do que falta). */
    public function salvarCartao(array $actor, int $id, array $dados): array
    {
        $c = $this->clientes->buscar($actor, $id);
        $extras = array_intersect_key($dados, array_flip(self::EXTRAS_CARTAO));

        if ($extras !== []) {
            $this->clientes->atualizar($actor, $id, array_map(static fn ($v): string => trim((string) $v), $extras));
        }

        $ob = $c['onboarding'];

        if (array_key_exists('notas', $dados)) {
            $notas = mb_substr(trim((string) $dados['notas']), 0, 30000);

            if ($notas !== (string) ($ob['notas'] ?? '')) {
                $ob['notas'] = $notas;
                $ob['notas_em'] = self::carimbo();
            }
        }

        foreach (['drive', 'instagram'] as $k) {
            if (array_key_exists($k, $dados)) {
                $ob[$k] = mb_substr(trim((string) $dados[$k]), 0, 300);
            }
        }

        if (is_array($dados['campos'] ?? null)) {
            $leitura = is_array($ob['leitura'] ?? null) ? $ob['leitura'] : ['campos' => [], 'falta' => [], 'boas_vindas' => '', 'lida_em' => null, 'notas_em' => null];
            $corrigidos = (array) ($ob['corrigidos'] ?? []);

            foreach ($dados['campos'] as $k => $v) {
                if (!in_array($k, self::CAMPOS_LEITURA, true)) {
                    continue;
                }

                $v = mb_substr(trim((string) $v), 0, 2000);

                if ($v !== (string) ($leitura['campos'][$k] ?? '')) {
                    $leitura['campos'][$k] = $v;
                    $corrigidos[] = $k;
                }
            }

            $ob['leitura'] = $leitura;
            $ob['corrigidos'] = array_values(array_unique($corrigidos));
        }

        if (is_array($dados['falta_resolver'] ?? null) && is_array($ob['leitura']['falta'] ?? null)) {
            foreach ($dados['falta_resolver'] as $r) {
                foreach ($ob['leitura']['falta'] as $i => $f) {
                    if (self::chaveNome((string) ($f['texto'] ?? '')) === self::chaveNome((string) ($r['texto'] ?? ''))) {
                        $ob['leitura']['falta'][$i]['resolvido'] = true;
                        $ob['leitura']['falta'][$i]['resposta'] = mb_substr(trim((string) ($r['resposta'] ?? '')), 0, 1000);
                    }
                }
            }
        }

        $this->pdo->prepare('UPDATE clientes SET onboarding = ?, atualizado_em = ? WHERE id = ?')
            ->execute([json_encode($ob ?: new stdClass(), JSON_UNESCAPED_UNICODE), date(DATE_ATOM), $id]);

        return $this->cartao($actor, $id);
    }

    /** Le o JSON do cartao direto do banco (ator sistema). */
    private function dadosCartao(int $id): array
    {
        return $this->clientes->buscar(Nucleo::sistema(), $id);
    }

    /**
     * O que o escritorio faz agora: ler = anotacoes sem leitura em dia (cartao aberto ou feito ha ate 30 dias);
     * montar_ficha = onboarding feito, fora da aba, leitura em dia e ficha ainda nao montada (a ficha espera a leitura).
     */
    public function paraEscritorio(): array
    {
        $r = ['ler' => [], 'montar_ficha' => []];
        $limite = (new DateTimeImmutable('-30 days'))->format(DATE_ATOM);
        $st = $this->pdo->query("SELECT id, em_onboarding, onboarding, cidade, estado, slug, status FROM clientes WHERE status <> 'desligado' AND onboarding NOT IN ('', '{}', '[]') ORDER BY id");

        foreach ($st->fetchAll() as $c) {
            $id = (int) $c['id'];
            $ob = json_decode((string) $c['onboarding'], true);

            $temNotas = is_array($ob) && trim((string) ($ob['notas'] ?? '')) !== '';

            if (!$temNotas && !is_array($ob['cartao'] ?? null) && empty($ob['cartao'])) {
                continue;
            }

            $feito = $this->estado($id);
            // aberto = ainda na aba Onboarding: com a marca, ou cliente "Novo" antigo que recebeu anotações e ainda não teve o feito
            $aberto = (int) $c['em_onboarding'] === 1 || ($c['status'] === 'novo' && $feito === null);
            $cartao = fn (): array => $this->cartao(Nucleo::sistema(), $id) + ['cidade' => (string) $c['cidade'], 'estado' => (string) $c['estado'], 'slug' => (string) $c['slug'],
                'notas_em' => (string) ($ob['notas_em'] ?? ''), 'feito_em' => $feito['feito_em'] ?? null];

            if ($temNotas && self::lendo($ob)) {
                if ($aberto || ($feito !== null && (string) $feito['feito_em'] >= $limite)) {
                    $r['ler'][] = $cartao();
                }
            } elseif ((int) $c['em_onboarding'] === 0 && $feito !== null && empty($ob['ficha_em'])) {
                $r['montar_ficha'][] = $cartao();
            }
        }

        return $r;
    }

    /** Recusa texto com CPF (com digito verificador valido), numero de cartao (Luhn valido) ou senha. */
    private static function semSensivel(string $texto): void
    {
        preg_match_all('/(?<![\d+])\d{3}[.\s]?\d{3}[.\s]?\d{3}[-\s]?\d{2}(?!\d)/', $texto, $m);

        foreach ($m[0] as $cpf) {
            if (self::cpfValido((string) preg_replace('/\D/', '', $cpf))) {
                throw new InvalidArgumentException('A leitura tem dado sensível (CPF); leia de novo sem ele.');
            }
        }

        preg_match_all('/(?<![\d+])\d(?:[ -]?\d){12,18}(?!\d)/', $texto, $m);

        foreach ($m[0] as $num) {
            $d = (string) preg_replace('/\D/', '', $num);

            // cartão: começa com 2-6 (bandeiras), Luhn valido; ID de conta e 0800 nao
            if (preg_match('/^[2-6]/', $d) && self::luhn($d)) {
                throw new InvalidArgumentException('A leitura tem dado sensível (cartão); leia de novo sem ele.');
            }
        }

        if (preg_match('/\bsenha\b\s*(?:[:=]|(?:é|e|eh)\s+\S+)/iu', $texto)) {
            throw new InvalidArgumentException('A leitura tem dado sensível (senha); leia de novo sem ele.');
        }
    }

    private static function cpfValido(string $d): bool
    {
        if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) {
            return false;
        }

        foreach ([9, 10] as $t) {
            $soma = 0;

            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $d[$i] * ($t + 1 - $i);
            }

            if ((int) $d[$t] !== ((10 * $soma) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    private static function luhn(string $d): bool
    {
        $soma = 0;

        foreach (str_split(strrev($d)) as $i => $c) {
            $v = (int) $c * ($i % 2 === 1 ? 2 : 1);
            $soma += $v > 9 ? $v - 9 : $v;
        }

        return $soma % 10 === 0;
    }

    /**
     * Grava o que o escritorio entendeu das anotacoes. Campos corrigidos pela equipe e itens "falta" ja respondidos ficam.
     * notas_em (opcional) = versao das notas que foi lida; sem ele, vale a versao atual.
     */
    public function gravarLeitura(int $id, array $dados, DateTimeImmutable $agora): array
    {
        $c = $this->dadosCartao($id);
        $ob = $c['onboarding'];
        $campos = [];

        foreach ((array) ($dados['campos'] ?? []) as $k => $v) {
            if (in_array($k, self::CAMPOS_LEITURA, true)) {
                $campos[$k] = mb_substr(trim((string) $v), 0, 2000);
            }
        }

        $falta = [];

        foreach (array_slice((array) ($dados['falta'] ?? []), 0, 30) as $f) {
            $texto = mb_substr(trim((string) (is_array($f) ? ($f['texto'] ?? '') : $f)), 0, 500);

            if ($texto !== '') {
                $quem = is_array($f) && in_array($f['quem'] ?? '', ['gestor', 'guilherme', 'cliente'], true) ? (string) $f['quem'] : 'gestor';
                $falta[] = ['texto' => $texto, 'quem' => $quem, 'resolvido' => false, 'resposta' => ''];
            }
        }

        $boas = mb_substr(trim((string) ($dados['boas_vindas'] ?? '')), 0, 4000);

        foreach ([...array_values(array_diff_key($campos, ['cnpj' => 1])), ...array_column($falta, 'texto'), $boas] as $t) {
            self::semSensivel($t);
        }

        $antiga = is_array($ob['leitura'] ?? null) ? $ob['leitura'] : [];

        foreach ((array) ($ob['corrigidos'] ?? []) as $k) {
            if (isset($antiga['campos'][$k])) {
                $campos[$k] = $antiga['campos'][$k];
            }
        }

        foreach ($falta as $i => $f) {
            foreach ((array) ($antiga['falta'] ?? []) as $velho) {
                if (!empty($velho['resolvido']) && self::chaveNome((string) $velho['texto']) === self::chaveNome($f['texto'])) {
                    $falta[$i]['resolvido'] = true;
                    $falta[$i]['resposta'] = (string) ($velho['resposta'] ?? '');
                }
            }
        }

        $ob['leitura'] = ['campos' => $campos, 'falta' => $falta, 'boas_vindas' => $boas, 'lida_em' => $agora->format(DATE_ATOM),
            'notas_em' => isset($dados['notas_em']) && $dados['notas_em'] !== '' ? (string) $dados['notas_em'] : ($ob['notas_em'] ?? null)];
        $this->pdo->prepare('UPDATE clientes SET onboarding = ? WHERE id = ?')->execute([json_encode($ob, JSON_UNESCAPED_UNICODE), $id]);

        // leitura que chega depois do "Feito": a ficha recebe o que ainda estiver vazio
        if ($this->estado($id) !== null) {
            $this->preencherFicha($id);
        }

        return $this->cartao(Nucleo::sistema(), $id);
    }

    /** O escritorio montou a pasta do cliente (clientes/<slug>/ficha.md). */
    public function marcarFicha(int $id, string $slug, DateTimeImmutable $agora): array
    {
        $c = $this->dadosCartao($id);
        $slug = trim($slug);

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) || strlen($slug) > 80) {
            throw new InvalidArgumentException('O slug usa só letras minúsculas, números e hífens (ex.: padaria-sao-joao).');
        }

        $ob = $c['onboarding'];
        $ob['ficha_em'] = $agora->format(DATE_ATOM);
        $this->pdo->prepare('UPDATE clientes SET slug = ?, onboarding = ? WHERE id = ?')->execute([$slug, json_encode($ob, JSON_UNESCAPED_UNICODE), $id]);

        return ['id' => $id, 'slug' => $slug, 'ficha_em' => $ob['ficha_em']];
    }

    /** Data e hora da 1a reuniao (Y-m-d\TH:i) ou null. */
    public function agenda(int $clienteId): ?string
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['onb_agenda:' . $clienteId]);
        $v = $st->fetchColumn();

        return $v === false || $v === '' ? null : (string) $v;
    }

    /** Marca (ou tira, com vazio) a data da reuniao de onboarding. */
    public function agendar(array $actor, int $clienteId, string $data): void
    {
        $this->clientes->buscar($actor, $clienteId);
        $data = trim($data);

        if ($data === '') {
            $this->pdo->prepare('DELETE FROM meta WHERE chave = ?')->execute(['onb_agenda:' . $clienteId]);

            return;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $data)) {
            throw new InvalidArgumentException('Escolha a data da reunião.');
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['onb_agenda:' . $clienteId, $data]);
    }

    /** Situacao do onboarding do cliente (null = ainda nao clicado). */
    public function estado(int $clienteId): ?array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['onboarding:' . $clienteId]);
        $v = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return is_array($v) ? $v : null;
    }

    /**
     * Menu ⋮ do cartao feito (22/12/2026, so admin), "Voltar para Agendar": desfaz o "Feito". Apaga as tarefas do inicio
     * ainda em aberto (as concluidas ficam no historico), tira o cliente das esteiras em que ele entrou por causa do feito
     * (so as entradas criadas depois do feito: quem ja estava numa esteira continua) e o cartao volta para "Agendar Onboarding".
     */
    public function voltarParaAgendar(array $actor, int $clienteId): void
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador volta um onboarding feito.');
        }

        $this->clientes->buscar($actor, $clienteId);
        $feito = $this->estado($clienteId);

        if ($feito === null) {
            throw new InvalidArgumentException('O onboarding deste cliente ainda não foi feito.');
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare("DELETE FROM tarefas WHERE cliente_id = ? AND (origem_chave LIKE ? OR origem_chave IN (?, ?))
                AND status_id IN (SELECT id FROM status WHERE tipo != 'fechado')")
                ->execute([$clienteId, 'onb:' . $clienteId . ':%', 'perfil-google:' . $clienteId, 'perfil-instagram:' . $clienteId]);
            $this->pdo->prepare("DELETE FROM esteira WHERE cliente_id = ? AND tipo IN ('social', 'video', 'site', 'google', 'instagram') AND criado_em >= ?")
                ->execute([$clienteId, (string) $feito['feito_em']]);
            $this->pdo->prepare('DELETE FROM meta WHERE chave IN (?, ?)')->execute(['onboarding:' . $clienteId, 'onb_agenda:' . $clienteId]);
            $this->pdo->prepare('UPDATE clientes SET em_onboarding = 1, atualizado_em = ? WHERE id = ?')->execute([date(DATE_ATOM), $clienteId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private const ESTADOS = ['acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'ceara' => 'CE', 'distrito federal' => 'DF',
        'espirito santo' => 'ES', 'goias' => 'GO', 'maranhao' => 'MA', 'mato grosso' => 'MT', 'mato grosso do sul' => 'MS', 'minas gerais' => 'MG', 'para' => 'PA',
        'paraiba' => 'PB', 'parana' => 'PR', 'pernambuco' => 'PE', 'piaui' => 'PI', 'rio de janeiro' => 'RJ', 'rio grande do norte' => 'RN',
        'rio grande do sul' => 'RS', 'rondonia' => 'RO', 'roraima' => 'RR', 'santa catarina' => 'SC', 'sao paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO'];

    /**
     * Ficha do cliente com tudo o que veio do cartao de onboarding (pedido do dono 22/12/2026). Ordem: o que ja esta na
     * ficha fica (nunca sobrescreve); depois a leitura do escritorio; depois os "Rotulo: valor" das anotacoes. Descricao =
     * oferta, servicos, publico...; Observacoes = as anotacoes inteiras. Valor que a ficha recusa (formato errado) e pulado.
     * Devolve quantos campos foram preenchidos.
     */
    public function preencherFicha(int $id): int
    {
        $c = $this->dadosCartao($id);
        $ob = is_array($c['onboarding']) ? $c['onboarding'] : [];
        $l = array_map(static fn ($v): string => trim((string) $v), (array) ($ob['leitura']['campos'] ?? []));
        $notas = trim((string) ($ob['notas'] ?? ''));
        $cand = [];

        foreach ([...self::CAMPOS_FICHA_LEITURA, 'horario'] as $k) {
            if (($l[$k] ?? '') !== '' && $k !== 'plataformas') {
                $cand[$k === 'site' ? 'link' : $k][] = $l[$k];
            }
        }

        if (isset($cand['estado'])) {
            $cand['estado'][0] = self::ESTADOS[self::chaveNome($cand['estado'][0])] ?? $cand['estado'][0];
        }

        if (isset($cand['link']) && !preg_match('#^https?://#i', $cand['link'][0])) {
            $cand['link'][0] = 'https://' . $cand['link'][0];
        }

        if ($notas !== '') {
            foreach ((new Importacao($this->pdo, $this->clientes))->extrairFicha([['nome' => 'dados', 'valor' => $notas]]) as $k => $v) {
                $cand[$k][] = (string) $v; // segunda opcao: vale se a da leitura for recusada
            }

            // o que o leitor do formulario nao pega: Instagram, site, contas de anuncio, cores, horario, "Cidade/Ac" (30/12/2026)
            foreach (self::lerNotas($notas) as $k => $v) {
                $cand[$k][] = $v;
            }
        }

        if (trim((string) ($ob['instagram'] ?? '')) !== '') {
            $cand['meta_paginas'][] = trim((string) $ob['instagram']); // campo antigo do cartao
        }

        $partes = [];

        foreach (['oferta' => 'Oferta', 'servicos' => 'Serviços', 'publico' => 'Público', 'diferenciais' => 'Diferenciais', 'regiao' => 'Região', 'objetivo' => 'Objetivo'] as $k => $rot) {
            if (($l[$k] ?? '') !== '') {
                $partes[] = $rot . ': ' . $l[$k];
            }
        }

        if ($partes !== []) {
            $cand['descricao'] = [mb_substr(implode(' · ', $partes), 0, 500)];
        }

        if ($notas !== '') {
            $cand['observacoes'] = [mb_substr($notas, 0, Clientes::OBSERVACOES_MAX)];
        }

        $pl = mb_strtolower($l['plataformas'] ?? '');
        $plats = array_keys(array_filter(['google' => str_contains($pl, 'google'), 'meta' => (bool) preg_match('/meta|facebook|instagram/', $pl),
            'tiktok' => str_contains($pl, 'tiktok'), 'linkedin' => str_contains($pl, 'linkedin')]));

        if ($plats !== []) {
            $cand['plataformas'] = [$plats];
        }

        // plataformas citadas nas anotacoes ("Google Ads", "Meta Ads", "TikTok Ads"...)
        $tn = mb_strtolower($notas);
        $platsNotas = array_keys(array_filter(['google' => (bool) preg_match('/google\s*ads|campanhas? (?:no|de) google/u', $tn),
            'meta' => (bool) preg_match('/meta\s*ads|facebook\s*ads|instagram\s*ads|tr[aá]fego (?:no |na )?(?:meta|facebook|instagram)|campanhas? (?:no|na|de) (?:meta|facebook|instagram)/u', $tn),
            'tiktok' => (bool) preg_match('/tik\s?tok\s*ads|campanhas? (?:no|de) tik\s?tok/u', $tn), 'linkedin' => (bool) preg_match('/linkedin\s*ads/u', $tn)]));

        if ($platsNotas !== []) {
            $cand['plataformas'][] = $platsNotas;
        }

        $total = 0;

        foreach ($cand as $campo => $opcoes) {
            $atual = $c[$campo] ?? null;

            if (!array_key_exists($campo, $c) || trim(is_array($atual) ? implode(',', $atual) : (string) $atual) !== '') {
                continue;
            }

            foreach ($opcoes as $valor) {
                if ($valor === '' || $valor === []) {
                    continue;
                }

                try {
                    $this->clientes->atualizar(Nucleo::sistema(), $id, [$campo => $valor]);
                    $c[$campo] = $valor;
                    $total++;
                    break;
                } catch (InvalidArgumentException) {
                    // formato que a ficha nao aceita (ex.: e-mail errado): tenta a proxima opcao ou fica para a equipe
                }
            }
        }

        return $total;
    }

    /**
     * Le das anotacoes (texto livre ou "Rotulo: valor" do formulario) os campos da ficha que o leitor do formulario
     * (Importacao::extrairFicha) nao cobre. So devolve o que reconhecer com seguranca; a ficha valida cada um.
     */
    public static function lerNotas(string $notas): array
    {
        $linhas = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $notas) ?: []), 'strlen'));
        // valor do primeiro rotulo "Xxx: valor" cujo nome (sem acento) contem uma das chaves
        $rotulo = static function (array $chaves) use ($linhas): string {
            foreach ($linhas as $linha) {
                if (!preg_match('/^[-*•\s]*([^:]{2,60}):\s*(.+)$/u', $linha, $m)) {
                    continue;
                }

                $nome = self::chaveNome($m[1]);

                foreach ($chaves as $k) {
                    if (str_contains($nome, $k)) {
                        return trim($m[2]);
                    }
                }
            }

            return '';
        };
        $r = [];

        // Instagram: @perfil ou instagram.com/perfil (nao confunde com e-mail)
        $ig = $rotulo(['instagram', 'insta']);
        foreach ([$ig, $notas] as $fonte) {
            if (preg_match('#instagram\.com/([A-Za-z0-9_.]{2,30})#i', $fonte, $m) || preg_match('/(?<![\w.@])@([A-Za-z0-9_.]{2,30})(?![\w@]*\.[a-z]{2,}\b)/', $fonte, $m)) {
                $r['meta_paginas'] = '@' . rtrim($m[1], '.');
                break;
            }
        }

        // site: rotulo "Site"/"Dominio" ou o primeiro endereco que nao e de rede social, Drive ou WhatsApp
        $outros = '#(instagram|facebook|fb\.com|wa\.me|whatsapp|google\.com|goo\.gl|youtube|youtu\.be|tiktok|linkedin|canva|clickup|meet\.|zoom\.)#i';
        foreach ([$rotulo(['site', 'dominio', 'pagina na internet']), $notas] as $fonte) {
            if (preg_match_all('#\b((?:https?://)?(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|adv|med|eng|arq|app|site|online|store|shop|tech|io)(?:\.br)?|(?:https?://)?(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)*\.br)(/[^\s,;)]*)?#i', $fonte, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($mm as $m) {
                    // parte de e-mail (algo@site.com.br) ou rede social/Drive/WhatsApp: nao e o site
                    if (($m[0][1] > 0 && $fonte[$m[0][1] - 1] === '@') || preg_match($outros, $m[0][0])) {
                        continue;
                    }

                    $r['dominio'] = strtolower((string) preg_replace('#^(https?://)?(www\.)?#i', '', $m[1][0]));
                    $r['link'] = preg_match('#^https?://#i', $m[0][0]) ? $m[0][0] : 'https://' . $m[0][0];
                    break 2;
                }
            }
        }

        // conta de anuncios Meta: act_123... ou o rotulo da conta com o numero
        if (preg_match('/\bact_(\d{5,20})\b/', $notas, $m)) {
            $r['meta_conta_id'] = 'act_' . $m[1];
        } elseif (preg_match('/\b(\d{8,20})\b/', $rotulo(['conta de anuncio', 'conta meta', 'conta do meta', 'conta do facebook', 'business manager', 'id da conta meta', 'meta ads']), $m)) {
            $r['meta_conta_id'] = $m[1];
        }

        // Google Ads: 123-456-7890 (perto de "google") ou o rotulo da conta
        if (preg_match('/\b(\d{3}-\d{3}-\d{4})\b/', $rotulo(['google ads', 'conta google', 'conta do google', 'id google']), $m)
            || preg_match('/google[^\n]{0,40}?\b(\d{3}-\d{3}-\d{4})\b/iu', $notas, $m)) {
            $r['google_ads_id'] = $m[1];
        }

        // orcamento de anuncios ("Investimento: R$ 1.500/mes"); "Valor do projeto" e o contrato, nao entra
        $orc = $rotulo(['orcamento', 'investimento em anuncio', 'investimento em trafego', 'investimento mensal', 'investimento', 'verba']);
        // ou a resposta da pergunta numerada do roteiro ("7 - QUANTO PRETENDE INVESTIR EM ANUNCIOS?")
        foreach ($orc === '' ? $linhas : [] as $i => $linha) {
            if (preg_match('/^\d{1,2}\s*[-–.)]/u', $linha) && preg_match('/invest|orcamento|verba/', self::chaveNome($linha))) {
                for ($j = $i + 1; isset($linhas[$j]) && !preg_match('/^\d{1,2}\s*[-–.)]/u', $linhas[$j]); $j++) {
                    if (preg_match('/R\$\s?\d/u', $linhas[$j])) {
                        $orc = $linhas[$j];
                        break 2;
                    }
                }
            }
        }
        if (preg_match('/(?:R\$\s?)?\d[\d.]*(?:,\d{2})?(?:\s*(?:mil|k))?(?:\s*(?:por|\/|ao|a)\s*(?:semana|m[eê]s|dia))?/iu', $orc, $m) && preg_match('/[1-9]/', $m[0])) {
            $r['orcamento'] = mb_substr(trim($m[0]), 0, 60);
        }

        $cores = $rotulo(['cores', 'cor da marca', 'paleta']);
        if ($cores !== '' && mb_strlen($cores) <= 200) {
            $r['cores'] = $cores;
        }

        $horario = $rotulo(['horario', 'funcionamento', 'atendimento']);
        if ($horario !== '' && mb_strlen($horario) <= 200 && preg_match('/\d|seg|ter|qua|qui|sex|sab|dom|24/iu', $horario)) {
            $r['horario'] = $horario;
        }

        $desc = $rotulo(['segmento', 'ramo', 'nicho', 'area de atuacao', 'o que a empresa faz', 'servicos', 'produtos', 'o que vende']);
        if ($desc !== '') {
            $r['descricao'] = mb_substr($desc, 0, 500);
        }

        // "Cidade/Ac" (UF com so a primeira maiuscula, como vem do formulario)
        if (preg_match('/\b([A-ZÀ-Ú][a-zà-ú]+(?:\s(?:d[aeo]s?|[A-ZÀ-Ú][a-zà-ú]+))*)\s*\/\s*([A-Z][a-zA-Z])\b/u', $notas, $m) && in_array(strtoupper($m[2]), Clientes::UFS, true)) {
            $r['cidade'] = $m[1];
            $r['estado'] = strtoupper($m[2]);
        } elseif (preg_match('/^(?:[-*•\s]*)cidade\s*:\s*([^\/\n,-]{2,60})(?:\s*[\/-]\s*([A-Za-z]{2}))?\s*$/imu', $notas, $m)) {
            $r['cidade'] = trim($m[1]);
            if (isset($m[2]) && in_array(strtoupper($m[2]), Clientes::UFS, true)) {
                $r['estado'] = strtoupper($m[2]);
            }
        }

        return $r;
    }

    /** Botao "Onboarding feito": cria as tarefas (uma vez so). Devolve os titulos criados. */
    public function concluir(array $actor, int $clienteId, DateTimeImmutable $agora, string $orcamento = ''): array
    {
        $c = $this->clientes->buscar($actor, $clienteId);

        // sem orcamento (31/12/2026): o que veio no clique do Feito ou o que estiver nas anotacoes da reuniao
        if (!preg_match('/[1-9]/', (string) $c['orcamento']) && (int) $c['em_onboarding'] === 1) {
            $orcamento = $orcamento !== '' ? $orcamento : (self::lerNotas((string) ($c['onboarding']['notas'] ?? ''))['orcamento'] ?? '');

            if (preg_match('/[1-9]/', $orcamento)) {
                $this->clientes->atualizar($actor, $clienteId, ['orcamento' => mb_substr($orcamento, 0, 60)]);
                $c = $this->clientes->buscar($actor, $clienteId);
            }
        }

        if ((int) ($c['gestor_id'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Escolha o responsável do cliente antes de marcar o onboarding como feito.');
        }

        if ($this->estado($clienteId) !== null) {
            throw new InvalidArgumentException('O onboarding deste cliente já foi marcado como feito.');
        }

        // cartao de onboarding: so sai da aba com o basico preenchido
        if ((int) $c['em_onboarding'] === 1) {
            $this->exigirObrigatorios((string) $c['nome'], (int) $c['gestor_id'], (string) $c['entregaveis'], (string) $c['orcamento']);
        }

        $nomes = array_column($this->clientes->entregaveis(), 'nome', 'id');
        $entregavel = (string) ($nomes[$c['entregaveis'] ?? ''] ?? '');
        $cam = self::caminhos($entregavel);
        // Perfil Google (15/12/2026): todo cliente novo, qualquer plano
        // sem SOLICITAR CRIATIVO e SOLICITAR SITE desde 16/12/2026: o escritorio produz sozinho
        $chaves = ['acessos', 'kickoff', 'analisar', ...($this->perfilGoogle !== null ? ['google'] : []), ...($this->perfilInstagram !== null ? ['instagram'] : [])];
        $lista = (int) $this->pdo->query('SELECT MIN(id) FROM listas')->fetchColumn();
        $hoje = $agora->format('Y-m-d');
        $criadas = [];

        foreach ($chaves as $k) {
            // Perfil Google: origem própria, para o lembrete não contar no "onboarding concluído" (não segura o cliente como Novo)
            $origem = match ($k) { 'google' => 'perfil-google:' . $clienteId, 'instagram' => 'perfil-instagram:' . $clienteId, default => 'onb:' . $clienteId . ':' . $k }; // Perfil Instagram (21/12/2026): idem

            if ($this->tarefas->existeOrigem($origem)) {
                continue;
            }

            $titulo = self::TAREFAS[$k] . ' - ' . mb_strtoupper((string) $c['nome']);
            $this->tarefas->criar(Nucleo::sistema(), ['lista_id' => $lista, 'titulo' => mb_substr($titulo, 0, 200), 'cliente_id' => $clienteId,
                'responsavel_id' => (int) $c['gestor_id'], 'prazo' => $hoje, 'turno' => $c['turno'] ?: 'manha', 'prioridade' => 2, 'origem' => 'onboarding', 'origem_chave' => $origem]);
            $criadas[] = $titulo;
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['onboarding:' . $clienteId, json_encode([
            'feito_em' => $agora->format(DATE_ATOM), 'por' => (int) $actor['id'], 'entregavel' => $entregavel,
            // a tarefa do Perfil Google é lembrete: não segura o cliente como "Novo" (o prazo dela fica na esteira google)
            'tarefas' => array_values(array_diff($chaves, ['google', 'instagram'])),
            'esteira_social' => $cam['social'], 'esteira_video' => $cam['video'], 'concluido_em' => null,
        ], JSON_UNESCAPED_UNICODE)]);

        // sai da aba Onboarding e aparece em Clientes (continua "Novo" ate as tarefas do inicio terminarem)
        $this->pdo->prepare('UPDATE clientes SET em_onboarding = 0 WHERE id = ?')->execute([$clienteId]);
        // ficha do cliente preenchida com tudo o que veio do cartao (22/12/2026)
        $this->fichaPreenchida = $this->preencherFicha($clienteId);

        // "Completo" ou com "Social Media": entra na Esteira de Social Media, em Re-Branding (cliente novo)
        if ($cam['social'] && $this->esteira !== null) {
            $this->esteira->adicionar('social', $clienteId, true);
        }

        // com LP: entra na Esteira de Sites em "Na fila", com prazo de 7 dias (site automático, 09/12/2026)
        if ($cam['lp'] && $this->sites !== null) {
            $this->sites->adicionar($clienteId, true, $agora);
        }

        // Perfil da Empresa no Google (15/12/2026): todo cliente novo entra em "Na fila", com prazo de 3 dias úteis
        if ($this->perfilGoogle !== null) {
            $this->perfilGoogle->adicionar($clienteId, $agora);
        }

        // Perfil do Instagram (21/12/2026): todo cliente novo, qualquer plano, em "Na fila" com prazo de 3 dias úteis
        if ($this->perfilInstagram !== null) {
            $this->perfilInstagram->adicionar($clienteId, $agora);
        }

        // com "Video Maker": entra na Esteira de Video Maker e o Agente Diretor avisa o grupo
        if ($cam['video'] && $this->esteira !== null) {
            $this->esteira->adicionar('video', $clienteId, true);
        }

        return $criadas;
    }

    /**
     * Chamado quando uma tarefa vai para "concluido": se era do onboarding e todas as do cliente terminaram, o cliente ganha o
     * dia mais vazio do gestor (se ainda nao tiver) e sai de "Novo" para "Ativo".
     */
    public static function aoConcluirTarefa(PDO $pdo, int $tarefaId): void
    {
        $t = $pdo->prepare('SELECT origem_chave, cliente_id FROM tarefas WHERE id = ?');
        $t->execute([$tarefaId]);
        $tarefa = $t->fetch();

        if ($tarefa === false || !str_starts_with((string) $tarefa['origem_chave'], 'onb:') || empty($tarefa['cliente_id'])) {
            return;
        }

        $clienteId = (int) $tarefa['cliente_id'];
        $abertas = $pdo->prepare("SELECT COUNT(*) FROM tarefas t JOIN status s ON s.id = t.status_id WHERE t.origem_chave LIKE ? AND s.tipo != 'fechado'");
        $abertas->execute(['onb:' . $clienteId . ':%']);

        if ((int) $abertas->fetchColumn() > 0) {
            return;
        }

        $c = $pdo->prepare('SELECT gestor_id, dias, status FROM clientes WHERE id = ?');
        $c->execute([$clienteId]);
        $c = $c->fetch();

        if ($c === false) {
            return;
        }

        $dias = (string) $c['dias'];

        if ($dias === '' && $c['gestor_id'] !== null) {
            $dias = Clientes::diaMaisVazio($pdo, (int) $c['gestor_id']);
        }

        $status = $c['status'] === 'novo' ? 'ativo' : $c['status'];
        $pdo->prepare('UPDATE clientes SET dias = ?, status = ?, atualizado_em = ? WHERE id = ?')->execute([$dias, $status, date(DATE_ATOM), $clienteId]);

        $st = $pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['onboarding:' . $clienteId]);
        $v = json_decode((string) ($st->fetchColumn() ?: ''), true);

        if (is_array($v) && empty($v['concluido_em'])) {
            $v['concluido_em'] = date(DATE_ATOM);
            $pdo->prepare('UPDATE meta SET valor = ? WHERE chave = ?')->execute([json_encode($v, JSON_UNESCAPED_UNICODE), 'onboarding:' . $clienteId]);
        }
    }
}
