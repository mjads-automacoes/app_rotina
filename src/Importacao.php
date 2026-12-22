<?php

declare(strict_types=1);

/**
 * Ligacao com o ClickUp. Le (GET) clientes e comentarios de uma lista; a unica escrita e publicar como comentario
 * da tarefa a nota que o usuario envia na ficha do cliente (pedido do dono em 16/11/2026). So fala com api.clickup.com.
 * O token fica criptografado (AES-256-GCM) no banco e nunca volta para a tela.
 */
final class Importacao
{
    private const BASE = 'https://api.clickup.com/api/v2';
    /**
     * Opcoes do campo "Entregaveis" da lista Clientes Equipe, na ordem do ClickUp (lidas em 30/11/2026). Fichas importadas
     * antes de os nomes das listas suspensas serem guardados tem so o numero da opcao; esta lista traduz o numero.
     */
    private const ENTREGAVEIS_ORDEM_CLICKUP = ['Completo', 'Tráfego', 'Tráfego, LP e CRM', 'Tráfego e Social Media', 'Tráfego, Social Media e LP',
        'Tráfego, Social Media e CRM', 'Tráfego e CRM', 'Tráfego, Rebranding e CRM', 'Completo + Video Maker', 'Tráfego + LP', 'Tráfego + Videomaker + Social Media', 'Bot-Disparos'];

    /** @var callable(string,string,string,?array):array{status:int,json:?array} (url, token, metodo, corpo) */
    private $transporte;

    public function __construct(private PDO $pdo, private Clientes $clientes, ?callable $transporte = null, private ?string $chave = null)
    {
        $this->transporte = $transporte ?? [$this, 'transporteReal'];
    }

    // ---------- token ----------

    public function temToken(): bool
    {
        return (bool) $this->pdo->query("SELECT 1 FROM configuracoes WHERE chave = 'clickup_token'")->fetchColumn();
    }

    /** Ja trouxe clientes do ClickUp alguma vez (a configuracao da integracao esta completa). */
    public function jaImportou(): bool
    {
        return (bool) $this->pdo->query("SELECT 1 FROM clientes WHERE clickup_id IS NOT NULL AND clickup_id != '' LIMIT 1")->fetchColumn();
    }

    // ---------- gestor pelo status do ClickUp (pedido do dono 30/11/2026) ----------
    // Na lista "Clientes Equipe" cada status e o nome de um gestor (VICTÓRIA, LUIZ, YASMIM...). O status que bate com
    // alguem ativo da Equipe (primeiro nome, nome inteiro ou login, sem acento) vira o responsavel do cliente.

    private static function semAcento(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return (string) preg_replace('/[^a-z0-9 ]/', '', $s);
    }

    /** Id da pessoa ativa da Equipe cujo nome bate com o status, ou null. */
    public function gestorDoStatus(string $status): ?int
    {
        $st = self::semAcento($status);

        if (strlen($st) < 3) {
            return null;
        }

        $achados = [];

        foreach ($this->pdo->query('SELECT id, nome, email FROM usuarios WHERE ativo = 1')->fetchAll() as $u) {
            $nome = self::semAcento((string) $u['nome']);
            $primeiro = explode(' ', $nome)[0];
            $login = self::semAcento((string) preg_replace('/@.*/', '', (string) $u['email']));
            // grafia parecida com o primeiro nome (ERIK ~ Erick, VITORIA ~ Victoria, GABRIELE ~ Gabrielly)
            $parecido = strlen($st) >= 4 && strlen($primeiro) >= 4 && levenshtein($st, $primeiro) <= (min(strlen($st), strlen($primeiro)) >= 6 ? 2 : 1);

            if ($st === $nome || $st === $primeiro || $st === $login || $parecido) {
                $achados[(int) $u['id']] = true;
            }
        }

        return count($achados) === 1 ? (int) array_key_first($achados) : null; // ambiguo: nao arrisca
    }

    /** Como ficaria a divisao: por gestor (quantos clientes) e os status que nao batem com ninguem. */
    public function previaDistribuicao(): array
    {
        $nomes = $this->pdo->query('SELECT id, nome FROM usuarios')->fetchAll(PDO::FETCH_KEY_PAIR);
        $r = ['gestores' => [], 'sem_gestor' => [], 'mudam' => 0];

        foreach ($this->pdo->query("SELECT id, gestor_id, clickup_dados FROM clientes WHERE clickup_id IS NOT NULL AND clickup_id != ''")->fetchAll() as $c) {
            $status = (string) (json_decode((string) $c['clickup_dados'], true)['status'] ?? '');
            $g = $this->gestorDoStatus($status);

            if ($g === null) {
                $chave = $status !== '' ? mb_strtoupper($status) : '(sem status)';
                $r['sem_gestor'][$chave] = ($r['sem_gestor'][$chave] ?? 0) + 1;
                continue;
            }

            $r['gestores'][$g] ??= ['nome' => (string) ($nomes[$g] ?? ''), 'status' => mb_strtoupper($status), 'qtd' => 0];
            $r['gestores'][$g]['qtd']++;
            $r['mudam'] += (int) $c['gestor_id'] !== $g ? 1 : 0;
        }

        return $r;
    }

    /** Aplica a divisao: cada cliente vai para o gestor do status dele no ClickUp. Devolve quantos mudaram. */
    public function distribuirPorStatus(array $actor): int
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador distribui os clientes.');
        }

        $mudaram = 0;
        $up = $this->pdo->prepare('UPDATE clientes SET gestor_id = ?, atualizado_em = ? WHERE id = ?');

        foreach ($this->pdo->query("SELECT id, gestor_id, clickup_dados FROM clientes WHERE clickup_id IS NOT NULL AND clickup_id != ''")->fetchAll() as $c) {
            $g = $this->gestorDoStatus((string) (json_decode((string) $c['clickup_dados'], true)['status'] ?? ''));

            if ($g !== null && $g !== (int) $c['gestor_id']) {
                $up->execute([$g, date(DATE_ATOM), (int) $c['id']]);
                $mudaram++;
            }
        }

        return $mudaram;
    }

    // ---------- dias da rotina pelas automacoes do ClickUp (pedido do dono 30/11/2026) ----------
    // No ClickUp, as automacoes "Clientes Segunda Feira (Rotina X)"... criam toda semana a tarefa "Revisar Cliente - Nome"
    // na lista "Rotina X", com o prazo no dia do cliente. O dia da semana desse prazo (na ultima semana) e o dia do cliente.

    /** Le as listas "Rotina ..." e monta o mapa gestor -> dia -> clientes, ligando cada nome a um cliente da Rotina. */
    public function diasDasRotinas(DateTimeImmutable $agora): array
    {
        $fuso = new DateTimeZone('America/Sao_Paulo');
        $ate = $agora->setTimezone($fuso)->setTime(0, 0);
        $de = $ate->modify('-7 days');
        $clientes = $this->pdo->query('SELECT id, nome, gestor_id, dias FROM clientes')->fetchAll();
        $r = ['periodo' => [$de->format('d/m'), $ate->modify('-1 day')->format('d/m')], 'listas' => [], 'clientes' => [], 'gestores' => [], 'sem_cliente' => [], 'mudam' => 0];

        foreach ($this->listas() as $l) {
            if (!preg_match('/^rotina\s+(.+)$/i', trim((string) $l['nome']), $m)) {
                continue;
            }

            $gestor = $this->gestorDoStatus($m[1]);
            $lista = ['lista' => (string) $l['nome'], 'gestor_id' => $gestor, 'dias' => array_fill_keys(Rotina::DIAS, []), 'ativos' => 0];
            $pagina = 0;

            do {
                $resp = $this->get('/list/' . $l['id'] . '/task?include_closed=true&subtasks=false&page=' . $pagina
                    . '&due_date_gt=' . ($de->getTimestamp() * 1000 - 1) . '&due_date_lt=' . ($ate->getTimestamp() * 1000));

                foreach ($resp['tasks'] ?? [] as $t) {
                    if (!preg_match('/^\W*revisar cliente\s*[-–:]\s*(.+)$/iu', (string) ($t['name'] ?? ''), $mm) || empty($t['due_date'])) {
                        continue;
                    }

                    $n = (int) (new DateTimeImmutable('@' . (int) ((int) $t['due_date'] / 1000)))->setTimezone($fuso)->format('N');

                    if ($n > 5) {
                        continue;
                    }

                    $dia = Rotina::DIAS[$n - 1];
                    $nome = trim($mm[1]);
                    $id = $this->clientePeloNome($nome, $clientes, $gestor);
                    $lista['dias'][$dia][] = ['nome' => $nome, 'cliente_id' => $id];

                    if ($id === null) {
                        $r['sem_cliente'][$nome] = (string) $l['nome'];
                    } else {
                        $r['clientes'][$id][$dia] = true;
                        // o cliente fica com o gestor da Rotina onde ele esta no ClickUp (pedido do dono 01/12/2026)
                        if ($gestor !== null) {
                            $r['gestores'][$id] = $gestor;
                        }
                    }
                }

                $pagina++;
            } while (empty($resp['last_page']) && !empty($resp['tasks']) && $pagina < 20);

            $lista['total'] = array_sum(array_map('count', $lista['dias']));

            if ($lista['total'] > 0) {
                $r['listas'][] = $lista;
            }
        }

        foreach ($clientes as $c) {
            if (isset($r['clientes'][(int) $c['id']])) {
                $novos = array_values(array_intersect(Rotina::DIAS, array_keys($r['clientes'][(int) $c['id']])));
                $r['clientes'][(int) $c['id']] = $novos;
                $outroGestor = isset($r['gestores'][(int) $c['id']]) && $r['gestores'][(int) $c['id']] !== (int) $c['gestor_id'];
                $r['mudam'] += implode(',', $novos) !== (string) $c['dias'] || $outroGestor ? 1 : 0;
            }
        }

        return $r;
    }

    /** Aplica os dias (e o gestor da Rotina) lidos do ClickUp nos clientes ligados; os outros ficam como estao. Devolve quantos mudaram. */
    public function aplicarDiasDasRotinas(array $actor, DateTimeImmutable $agora): int
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador aplica os dias da rotina.');
        }

        $mudaram = 0;
        $up = $this->pdo->prepare('UPDATE clientes SET dias = ?, gestor_id = ?, atualizado_em = ? WHERE id = ? AND (dias != ? OR gestor_id IS NOT ?)');
        $lido = $this->diasDasRotinas($agora);

        foreach ($lido['clientes'] as $id => $dias) {
            $gestor = $lido['gestores'][$id] ?? $this->pdo->query('SELECT gestor_id FROM clientes WHERE id = ' . (int) $id)->fetchColumn();
            $gestor = $gestor === null || $gestor === false ? null : (int) $gestor;
            $up->execute([implode(',', $dias), $gestor, date(DATE_ATOM), $id, implode(',', $dias), $gestor]);
            $mudaram += $up->rowCount();
        }

        return $mudaram;
    }

    /** Cliente da Rotina pelo nome escrito na tarefa (sem acento, sem "ltda"; aceita pequena diferenca). Ambiguo = null. */
    private function clientePeloNome(string $nome, array $clientes, ?int $gestor): ?int
    {
        $limpa = static fn (string $s): string => trim((string) preg_replace('/\s+/', ' ', str_replace([' ltda', ' me ', ' eireli'], ' ', ' ' . self::semAcento($s) . ' ')));
        $alvo = $limpa($nome);

        if (strlen($alvo) < 3) {
            return null;
        }

        $iguais = [];
        $parecidos = [];

        foreach ($clientes as $c) {
            $n = $limpa((string) $c['nome']);

            if ($n === $alvo) {
                $iguais[] = $c;
            } elseif ((strlen($alvo) >= 6 && strlen($n) >= 6 && (str_contains($n, $alvo) || str_contains($alvo, $n))) || (strlen($alvo) >= 6 && levenshtein($n, $alvo) <= 2)) {
                $parecidos[] = $c;
            }
        }

        foreach ([$iguais, $parecidos] as $grupo) {
            if (count($grupo) > 1 && $gestor !== null) {
                $grupo = array_values(array_filter($grupo, static fn (array $c): bool => (int) $c['gestor_id'] === $gestor)) ?: $grupo;
            }

            if (count($grupo) === 1) {
                return (int) $grupo[0]['id'];
            }

            if (count($grupo) > 1) {
                return null;
            }
        }

        return null;
    }

    /** Clientes que nao vieram do ClickUp (os de teste), para a limpeza em Integracoes. */
    public function clientesForaDoClickup(): array
    {
        return $this->pdo->query("SELECT id, nome FROM clientes WHERE clickup_id IS NULL OR clickup_id = '' ORDER BY nome COLLATE NOCASE")->fetchAll();
    }

    /**
     * Deixa so os clientes importados do ClickUp (pedido do dono 30/11/2026): apaga os dados de exemplo inteiros
     * (clientes, tarefas e automacao de exemplo) e os demais clientes sem ClickUp (tarefas abertas vao junto,
     * concluidas ficam no historico). O exemplo nao e recarregado depois. So admin, e so depois de ter importado.
     */
    public function limparClientesDeTeste(array $actor, Nucleo $n): int
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador remove clientes de teste.');
        }

        if (!$this->jaImportou()) {
            throw new InvalidArgumentException('Importe os clientes do ClickUp antes de limpar os de teste.');
        }

        $total = Demo::apagar($n, true);
        $this->pdo->exec("INSERT OR REPLACE INTO meta (chave, valor) VALUES ('demo_desligado', '1')");

        foreach ($this->clientesForaDoClickup() as $c) {
            $this->clientes->excluir($actor, (int) $c['id']);
            $total++;
        }

        return $total;
    }

    public function salvarToken(string $token): void
    {
        $token = trim($token);

        if ($token === '' || strlen($token) > 200 || preg_match('/\s/', $token)) {
            throw new InvalidArgumentException('Informe o token do ClickUp (começa com pk_).');
        }

        $iv = random_bytes(12);
        $cifrado = openssl_encrypt($token, 'aes-256-gcm', $this->chaveBinaria(), OPENSSL_RAW_DATA, $iv, $tag);

        if ($cifrado === false) {
            throw new RuntimeException('Não foi possível proteger o token.');
        }

        $this->pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('clickup_token', ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor")
            ->execute([base64_encode($iv . $tag . $cifrado)]);
    }

    public function removerToken(): void
    {
        $this->pdo->exec("DELETE FROM configuracoes WHERE chave = 'clickup_token'");
    }

    private function token(): string
    {
        $bruto = $this->pdo->query("SELECT valor FROM configuracoes WHERE chave = 'clickup_token'")->fetchColumn();

        if ($bruto === false) {
            throw new RuntimeException('Conecte o ClickUp primeiro: cole o token em Importar.');
        }

        $b = base64_decode((string) $bruto, true) ?: '';
        $token = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $this->chaveBinaria(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));

        if ($token === false) {
            throw new RuntimeException('Não foi possível ler o token salvo. Cole o token de novo.');
        }

        return $token;
    }

    /** Cifra um segredo com a chave do servidor (AES-256-GCM); tambem usado nas chaves dos agentes (Mcp). */
    public function cifrar(string $texto): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt($texto, 'aes-256-gcm', $this->chaveBinaria(), OPENSSL_RAW_DATA, $iv, $tag);

        if ($cifrado === false) {
            throw new RuntimeException('Não foi possível proteger o segredo.');
        }

        return base64_encode($iv . $tag . $cifrado);
    }

    /** O contrario de cifrar(); null se nao der para ler (outra chave do servidor, dado corrompido). */
    public function decifrar(string $guardado): ?string
    {
        $b = base64_decode($guardado, true);

        if ($b === false || strlen($b) < 29) {
            return null;
        }

        $texto = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $this->chaveBinaria(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));

        return $texto === false ? null : $texto;
    }

    private function chaveBinaria(): string
    {
        if ($this->chave === null || $this->chave === '') {
            $env = (string) getenv('ROTINA_SECRET');
            $arquivo = rtrim((string) rotina_config('data_dir'), '/\\') . '/chave.key';

            if ($env !== '') {
                $this->chave = $env;
            } else {
                if (!is_file($arquivo)) {
                    if (!is_dir(dirname($arquivo))) {
                        mkdir(dirname($arquivo), 0775, true);
                    }

                    file_put_contents($arquivo, bin2hex(random_bytes(32)), LOCK_EX);
                    @chmod($arquivo, 0600);
                }

                $this->chave = trim((string) file_get_contents($arquivo));
            }
        }

        return hash('sha256', $this->chave, true);
    }

    // ---------- leitura ----------

    /** Listas do ClickUp: [id, nome, caminho]. */
    public function listas(): array
    {
        $listas = [];

        foreach ($this->get('/team')['teams'] ?? [] as $time) {
            foreach ($this->get('/team/' . $time['id'] . '/space?archived=false')['spaces'] ?? [] as $espaco) {
                foreach ($this->get('/space/' . $espaco['id'] . '/folder?archived=false')['folders'] ?? [] as $pasta) {
                    foreach ($pasta['lists'] ?? [] as $l) {
                        $listas[] = ['id' => (string) $l['id'], 'nome' => $l['name'], 'caminho' => $espaco['name'] . ' / ' . $pasta['name'] . ' / ' . $l['name']];
                    }
                }

                foreach ($this->get('/space/' . $espaco['id'] . '/list?archived=false')['lists'] ?? [] as $l) {
                    $listas[] = ['id' => (string) $l['id'], 'nome' => $l['name'], 'caminho' => $espaco['name'] . ' / ' . $l['name']];
                }
            }
        }

        return $listas;
    }

    /**
     * Importa (ou atualiza) os clientes da lista. Admin: os novos ficam com ele e o gestor e designado depois na ficha
     * (pedido do dono 30/11/2026); importar de novo atualiza o cliente onde ele estiver, sem duplicar nem trocar o gestor.
     */
    public function importar(array $actor, string $listaId, array $opcoes = []): array
    {
        if (!preg_match('/^\d{1,20}$/', $listaId)) {
            throw new InvalidArgumentException('Escolha uma lista válida do ClickUp.');
        }

        $gestorId = $actor['papel'] === 'admin' && !empty($opcoes['gestor_id']) ? (int) $opcoes['gestor_id'] : (int) $actor['id'];
        $r = ['criados' => 0, 'atualizados' => 0, 'notas' => 0, 'preenchidos' => 0];
        $pagina = 0;

        do {
            $resp = $this->get('/list/' . $listaId . '/task?include_closed=false&subtasks=false&include_markdown_description=true&page=' . $pagina);

            foreach ($resp['tasks'] ?? [] as $t) {
                $dados = $this->mapear($t);
                $existente = $this->clientes->buscarPorClickup($actor['papel'] === 'admin' ? null : $gestorId, (string) $t['id']);
                // admin: o status do ClickUp com o nome de um gestor da Equipe define o responsavel (pedido do dono 30/11/2026)
                $doStatus = $actor['papel'] === 'admin' ? $this->gestorDoStatus((string) ($t['status']['status'] ?? '')) : null;

                if ($existente === null) {
                    $clienteId = $this->clientes->criar($actor, $dados + ['gestor_id' => $doStatus ?? $gestorId, 'clickup_id' => (string) $t['id']]);
                    $r['criados']++;
                } else {
                    $clienteId = $existente['id'];
                    // desligado da operacao continua desligado (so o dono tira de la)
                    if (($existente['status'] ?? '') === 'desligado') {
                        unset($dados['status']);
                    }
                    $this->clientes->atualizar($actor, $clienteId, $dados);
                    $r['atualizados']++;

                    if ($doStatus !== null && $doStatus !== (int) $existente['gestor_id']) {
                        $this->pdo->prepare('UPDATE clientes SET gestor_id = ? WHERE id = ?')->execute([$doStatus, $clienteId]);
                    }
                }

                $r['preenchidos'] += $this->preencherFicha($clienteId, $this->extrairFicha((array) (json_decode((string) $dados['clickup_dados'], true)['campos'] ?? [])));
                $r['notas'] += $this->sincronizarComentarios($clienteId, (string) $t['id']);
            }

            $pagina++;
        } while (empty($resp['last_page']) && !empty($resp['tasks']) && $pagina < 50);

        return $r;
    }

    // ---------- comentarios <-> notas ----------

    /** Traz os comentarios da tarefa como notas do cliente (com a formatacao), sem duplicar. Devolve quantos eram novos. */
    public function sincronizarComentarios(int $clienteId, string $taskId): int
    {
        $novos = 0;

        foreach ($this->get('/task/' . rawurlencode($taskId) . '/comment')['comments'] ?? [] as $c) {
            $texto = $this->comentarioTexto($c);

            if ($texto !== '' && $this->clientes->notaImportada($clienteId, (string) ($c['user']['username'] ?? 'ClickUp'), $texto, 'clickup', (string) $c['id'], date(DATE_ATOM, (int) (((int) ($c['date'] ?? 0)) / 1000)))) {
                $novos++;
            }
        }

        $this->pdo->prepare('INSERT INTO meta (chave, valor) VALUES (?, ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor')->execute(['clickup_sinc_' . $clienteId, (string) time()]);

        return $novos;
    }

    /** Na abertura da ficha: puxa os comentarios novos, no maximo 1 vez por minuto por cliente. Nunca quebra a pagina. */
    public function sincronizarSeNecessario(array $cliente): void
    {
        if (empty($cliente['clickup_id']) || !$this->temToken()) {
            return;
        }

        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['clickup_sinc_' . $cliente['id']]);

        if (time() - (int) $st->fetchColumn() < 60) {
            return;
        }

        try {
            $this->sincronizarComentarios((int) $cliente['id'], (string) $cliente['clickup_id']);
        } catch (Throwable $e) {
            error_log('[rotina] clickup: comentarios nao sincronizados: ' . $e->getMessage());
        }
    }

    /**
     * Nota enviada na ficha. Cliente ligado ao ClickUp (e token salvo): vira comentario da tarefa la e fica aqui ligada a ele.
     * Se o ClickUp falhar, a nota fica salva so aqui e o motivo volta em 'erro'.
     * @return array{clickup:bool, erro:?string}
     */
    public function enviarNota(array $actor, int $clienteId, string $texto): array
    {
        $cliente = $this->clientes->buscar($actor, $clienteId);
        $texto = trim($texto);

        if ($texto === '' || mb_strlen($texto) > Clientes::NOTA_MAX) {
            throw new InvalidArgumentException('Escreva a nota (até ' . Clientes::NOTA_MAX . ' caracteres).');
        }

        if (empty($cliente['clickup_id']) || !$this->temToken()) {
            $this->clientes->notaAdicionar($actor, $clienteId, $texto);

            return ['clickup' => false, 'erro' => null];
        }

        try {
            $resp = $this->enviar('/task/' . rawurlencode((string) $cliente['clickup_id']) . '/comment', ['comment_text' => $texto, 'notify_all' => false]);
            $idComentario = (string) ($resp['id'] ?? '');

            if ($idComentario === '') {
                throw new RuntimeException('O ClickUp não confirmou o comentário.');
            }
        } catch (RuntimeException $e) {
            $this->clientes->notaAdicionar($actor, $clienteId, $texto);

            return ['clickup' => false, 'erro' => $e->getMessage()];
        }

        $this->clientes->notaImportada($clienteId, (string) ($actor['nome'] ?? ''), $texto, 'clickup', $idComentario, date(DATE_ATOM));

        return ['clickup' => true, 'erro' => null];
    }

    /**
     * Comentario do ClickUp em texto com formatacao simples (markdown), a partir das partes ricas (negrito, titulo, lista...).
     * Sem as partes ricas, usa o texto puro.
     */
    private function comentarioTexto(array $c): string
    {
        $partes = $c['comment'] ?? null;

        if (!is_array($partes) || $partes === []) {
            return trim((string) ($c['comment_text'] ?? ''));
        }

        $linhas = [];
        $atual = '';
        $numero = 0;

        foreach ($partes as $p) {
            if (!is_array($p)) {
                continue;
            }

            $attr = is_array($p['attributes'] ?? null) ? $p['attributes'] : [];
            $texto = isset($p['text']) && is_string($p['text']) ? $p['text'] : (string) ($p['user']['username'] ?? '');
            $pedacos = explode("\n", $texto);

            foreach ($pedacos as $i => $pedaco) {
                if ($i > 0) {
                    // a quebra de linha carrega o formato da linha (titulo, lista, citacao)
                    $lista = is_array($attr['list'] ?? null) ? (string) ($attr['list']['list'] ?? '') : (string) ($attr['list'] ?? '');
                    $prefixo = '';

                    if (!empty($attr['header'])) {
                        $prefixo = str_repeat('#', max(1, min(6, (int) $attr['header']))) . ' ';
                    } elseif ($lista === 'ordered') {
                        $prefixo = (++$numero) . '. ';
                    } elseif ($lista !== '') {
                        $prefixo = '- ';
                    } elseif (!empty($attr['blockquote'])) {
                        $prefixo = '> ';
                    }

                    if ($lista !== 'ordered') {
                        $numero = 0;
                    }

                    $linhas[] = $prefixo . $atual;
                    $atual = '';
                }

                if ($pedaco !== '') {
                    $atual .= $this->comFormato($pedaco, $attr);
                }
            }
        }

        if ($atual !== '') {
            $linhas[] = $atual;
        }

        return trim(implode("\n", $linhas));
    }

    private function comFormato(string $texto, array $attr): string
    {
        if (trim($texto) === '') {
            return $texto;
        }

        preg_match('/^(\s*)(.*?)(\s*)$/su', $texto, $m);
        [$antes, $miolo, $depois] = [$m[1], $m[2], $m[3]];

        if (!empty($attr['code'])) {
            $miolo = '`' . $miolo . '`';
        }

        if (!empty($attr['italic'])) {
            $miolo = '*' . $miolo . '*';
        }

        if (!empty($attr['bold'])) {
            $miolo = '**' . $miolo . '**';
        }

        if (!empty($attr['strike'])) {
            $miolo = '~~' . $miolo . '~~';
        }

        if (is_string($attr['link'] ?? null) && preg_match('#^https?://#i', $attr['link'])) {
            $miolo = '[' . $miolo . '](' . $attr['link'] . ')';
        }

        return $antes . $miolo . $depois;
    }

    /** Valor legivel de um campo personalizado do ClickUp (lista suspensa e etiquetas viram os nomes). */
    private static function valorCampo(array $cf): string
    {
        $valor = $cf['value'] ?? null;
        $opcoes = (array) ($cf['type_config']['options'] ?? []);
        $nomeOpcao = static function ($v) use ($opcoes): string {
            if (is_array($v)) {
                return (string) ($v['name'] ?? $v['label'] ?? '');
            }

            foreach ($opcoes as $o) {
                if ((string) ($o['id'] ?? '') === (string) $v || (isset($o['orderindex']) && (string) $o['orderindex'] === (string) $v)) {
                    return (string) ($o['name'] ?? $o['label'] ?? '');
                }
            }

            return '';
        };

        return match ((string) ($cf['type'] ?? '')) {
            'drop_down' => $valor === null || $valor === '' ? '' : $nomeOpcao($valor),
            'labels' => implode(', ', array_filter(array_map($nomeOpcao, (array) $valor))),
            'currency' => is_numeric($valor) ? 'R$ ' . number_format((float) $valor, 2, ',', '.') : '',
            'location' => is_array($valor) ? trim((string) ($valor['formatted_address'] ?? '')) : '',
            default => is_scalar($valor) ? trim((string) $valor) : '',
        };
    }

    /**
     * Dados da ficha tirados dos campos do ClickUp (pedido do dono 30/11/2026): "DADOS" (formulario de contrato,
     * "Rotulo: valor"), "ONBOARDING" (perguntas numeradas) e "Entregaveis". So valores conferidos; o que nao der para
     * ler com seguranca fica de fora (nunca inventar). Devolve campo => valor ja no formato da ficha.
     */
    public function extrairFicha(array $campos): array
    {
        $cf = [];

        foreach ($campos as $c) {
            $cf[self::semAcento((string) $c['nome'])] = (string) $c['valor'];
        }

        $dados = '';
        $onb = '';

        foreach ($cf as $nome => $valor) {
            if (str_contains($nome, 'dados')) {
                $dados .= "\n" . $valor;
            } elseif (str_contains($nome, 'onboarding')) {
                $onb .= "\n" . $valor;
            }
        }

        $tudo = $dados . "\n" . $onb;
        $r = [];
        // "Rotulo: valor" do formulario (a linha do rotulo pode continuar na seguinte, ex.: o CEP do endereco)
        $rotulo = static function (string $texto, array $chaves, bool $continua = false): string {
            $linhas = preg_split('/\r?\n/', $texto) ?: [];

            foreach ($linhas as $i => $linha) {
                if (!str_contains($linha, ':')) {
                    continue;
                }

                [$antes, $depois] = explode(':', $linha, 2);
                $antes = self::semAcento($antes);

                foreach ($chaves as $k) {
                    if (str_contains($antes, $k)) {
                        $valor = trim($depois);

                        for ($j = $i + 1; $continua && isset($linhas[$j]) && trim($linhas[$j]) !== '' && !preg_match('/^[^:]{3,60}\([^)]*\)\s*:|^(e-?mail|endere|seu |cpf|rg|cnpj|tel)/iu', trim($linhas[$j])); $j++) {
                            $valor .= ' · ' . trim($linhas[$j]);
                        }

                        return trim($valor, " \t·");
                    }
                }
            }

            return '';
        };
        // resposta de uma pergunta numerada do onboarding ("8 - QUAL O HORARIO...?")
        $resposta = static function (string $texto, string $chave): string {
            $linhas = preg_split('/\r?\n/', $texto) ?: [];
            $achou = false;
            $saida = [];

            foreach ($linhas as $linha) {
                $limpa = trim(str_replace(['*', '#', '_'], '', $linha));

                if (preg_match('/^\d{1,2}\s*[-–.)]\s*\S/u', $limpa)) {
                    if ($achou) {
                        break;
                    }

                    $achou = str_contains(self::semAcento($limpa), $chave);
                    continue;
                }

                if ($achou) {
                    if ($limpa === '' && $saida !== []) {
                        break;
                    }

                    if ($limpa !== '') {
                        $saida[] = $limpa;
                    }
                }
            }

            return trim(implode(' ', $saida));
        };
        // telefone com DDD em qualquer escrita: (19)97105-2748, 31984948169, 31 35813532, +55 11 9...
        $telefone = static function (string $t): string {
            foreach (preg_split('/[^\d()+\s.-]+/', $t) ?: [] as $pedaco) {
                $n = (string) preg_replace('/\D/', '', $pedaco);

                if (strlen($n) >= 12 && str_starts_with($n, '55')) {
                    $n = substr($n, 2);
                }

                if (strlen($n) === 10 || strlen($n) === 11) {
                    return '(' . substr($n, 0, 2) . ') ' . substr($n, 2, -4) . '-' . substr($n, -4);
                }
            }

            return '';
        };

        $nome = $rotulo($dados, ['seu nome completo', 'nome completo', 'nome do responsavel', 'responsavel']);
        if ($nome !== '' && mb_strlen($nome) <= 120 && !preg_match('/\d{3}/', $nome)) {
            $r['contato_nome'] = $nome;
        }

        $empresa = $rotulo($dados, ['nome da empresa', 'razao social']);
        if ($empresa !== '' && mb_strlen($empresa) <= 120) {
            $r['empresa'] = $empresa;
        }

        $tel = $telefone($rotulo($dados, ['seu whatsapp', 'whatsapp', 'telefone', 'celular']));
        if ($tel !== '') {
            $r['contato_telefone'] = $tel;
        }

        // CNPJ completo (14 numeros); sem ele, o CPF do mesmo formulario (pedido do dono 30/11/2026). CNPJ incompleto nao entra.
        $cnpj = (string) preg_replace('/\D/', '', $rotulo($dados, ['cnpj']));
        $cpf = (string) preg_replace('/\D/', '', $rotulo($dados, ['cpf']));
        // campos proprios do ClickUp ("CNPJ CLIENTE", "Qual seu CPF?") quando o formulario nao tiver
        foreach ($cf as $nomeCampo => $valor) {
            $n = (string) preg_replace('/\D/', '', $valor);
            if (strlen($cnpj) !== 14 && str_contains($nomeCampo, 'cnpj') && strlen($n) === 14) {
                $cnpj = $n;
            }
            if (strlen($cpf) !== 11 && str_contains($nomeCampo, 'cpf') && strlen($n) === 11) {
                $cpf = $n;
            }
        }
        if (strlen($cnpj) === 14) {
            $r['cnpj'] = (string) Clientes::formatarDocumento($cnpj);
        } elseif (strlen($cpf) === 11) {
            $r['cnpj'] = (string) Clientes::formatarDocumento($cpf);
        }

        foreach ([$rotulo($dados, ['e-mail da empresa', 'email da empresa']), $rotulo($dados, ['e-mail', 'email']), $tudo] as $fonte) {
            if (preg_match('/[\w.+-]+@[\w-]+(\.[\w-]+)+/', $fonte, $m) && filter_var($m[0], FILTER_VALIDATE_EMAIL)) {
                $r['contato_email'] = strtolower($m[0]);
                break;
            }
        }

        $end = $rotulo($dados, ['endereco da empresa', 'endereco comercial', 'endereco'], true);
        if ($end !== '' && !preg_match('/^mesmo/i', $end)) {
            $r['endereco'] = mb_substr($end, 0, 300);
        }

        // cidade/UF no endereco em linhas ("Nova Lima" / "Mg 34007790"): a linha que comeca com a UF e a anterior e a cidade
        $linhasEnd = array_values(array_filter(array_map('trim', explode(' · ', $end)), 'strlen'));
        foreach ($linhasEnd as $i => $linha) {
            if ($i > 0 && preg_match('/^([a-z]{2})\b[\s,.-]*(\d{5}-?\d{3})?\s*$/i', $linha, $m) && in_array(strtoupper($m[1]), Clientes::UFS, true)
                && !preg_match('/\d/', $linhasEnd[$i - 1]) && mb_strlen($linhasEnd[$i - 1]) <= 80) {
                $r['cidade'] = $linhasEnd[$i - 1];
                $r['estado'] = strtoupper($m[1]);
            }
        }

        // cidade/UF: "Campinas/SP" ou "Campinas - SP" no onboarding ou nos dados
        if (!isset($r['estado']) && preg_match('/\b([A-ZÀ-Ú][a-zà-ú]+(?:\s(?:d[aeo]s?|[A-ZÀ-Ú][a-zà-ú]+))*)\s*[\/-]\s*([A-Z]{2})\b/u', $tudo, $m) && in_array($m[2], Clientes::UFS, true)) {
            $r['cidade'] = $m[1];
            $r['estado'] = $m[2];
        }

        $zap = $telefone($resposta($onb, 'whatsapp'));
        if ($zap === '') {
            $zap = $telefone($rotulo($dados, ['telcel da empresa', 'tel cel da empresa', 'telefone da empresa', 'celular da empresa', 'whatsapp comercial']));
        }
        if ($zap !== '') {
            $r['whatsapp_comercial'] = $zap;
        }

        // orcamento: campo "Investimento" do ClickUp; senao a resposta do onboarding (ex.: R$ 250,00 por semana)
        foreach ($cf as $nomeCampo => $valor) {
            if (str_starts_with($nomeCampo, 'investimento') && $valor !== '') {
                // importado antes: so o numero (ex.: 600) -> R$ 600,00
                $r['orcamento'] = mb_substr(is_numeric($valor) ? 'R$ ' . number_format((float) $valor, 2, ',', '.') : $valor, 0, 60);
            }
        }
        if (!isset($r['orcamento']) && preg_match('/R\$\s?[\d.]+(?:,\d{2})?(?:\s*(?:por|\/|ao|a)\s*(?:semana|m[eê]s|dia))?/iu', $resposta($onb, 'investimento'), $m)) {
            $r['orcamento'] = mb_substr($m[0], 0, 60);
        }

        $horario = $resposta($onb, 'horario');
        if ($horario !== '' && !preg_match('/^nao informado/i', self::semAcento($horario))) {
            $primeira = preg_split('/(?<=[.!])\s/u', $horario)[0] ?? $horario;
            $r['horario'] = mb_substr(trim($primeira), 0, 200);
        }

        if (preg_match('#https?://(?:drive|docs)\.google\.com/\S+#i', $tudo, $m)) {
            $r['logo'] = rtrim($m[0], ').,;');
        }

        // campos soltos de outras listas (MATEUS > Clientes ativos etc.): so entram se o formulario nao trouxe
        foreach ($cf as $nomeCampo => $valor) {
            if ($valor === '') {
                continue;
            }

            if (!isset($r['contato_nome']) && ($nomeCampo === 'nome cliente' || $nomeCampo === 'nome do cliente') && mb_strlen($valor) <= 120 && !preg_match('/\d{3}/', $valor)) {
                $r['contato_nome'] = trim($valor);
            } elseif (!isset($r['contato_telefone']) && (str_starts_with($nomeCampo, 'contato cliente') || $nomeCampo === 'telefone' || $nomeCampo === 'whatsapp') && $telefone($valor) !== '') {
                $r['contato_telefone'] = $telefone($valor);
            } elseif (!isset($r['contato_email']) && in_array($nomeCampo, ['email', 'e-mail', 'email cliente'], true) && filter_var(trim($valor), FILTER_VALIDATE_EMAIL)) {
                $r['contato_email'] = strtolower(trim($valor));
            } elseif (!isset($r['endereco']) && str_starts_with($nomeCampo, 'endereco') && !str_contains($nomeCampo, 'residen') && mb_strlen($valor) <= 300) {
                $r['endereco'] = $valor;
            } elseif (!isset($r['cores']) && str_contains($nomeCampo, 'paleta') && mb_strlen($valor) <= 200) {
                $r['cores'] = $valor;
            }
        }

        // entregavel: o nome do campo "Entregaveis" do ClickUp igual a uma etiqueta da lista da Rotina
        foreach ($cf as $nomeCampo => $valor) {
            if (str_starts_with($nomeCampo, 'entregave') && $valor !== '') {
                if (ctype_digit($valor)) {
                    $valor = self::ENTREGAVEIS_ORDEM_CLICKUP[(int) $valor] ?? '';
                }

                foreach ($this->clientes->entregaveis() as $e) {
                    if (self::semAcento($e['nome']) === self::semAcento($valor)) {
                        $r['entregaveis'] = $e['id'];
                    }
                }
            }
        }

        return $r;
    }

    // ---------- vasculhar o ClickUp todo atras do que falta nas fichas (pedido do dono 01/12/2026) ----------
    // Em etapas (o ClickUp limita as consultas por minuto): cada etapa le algumas listas e guarda o progresso em
    // meta "vasculha"; a tela continua sozinha ate a ultima lista. So preenche campo vazio; nome do cliente tem de bater.

    /** Campos da ficha que a varredura tenta completar. */
    private const CAMPOS_FICHA = ['empresa', 'contato_nome', 'contato_telefone', 'contato_email', 'cnpj', 'cidade', 'estado', 'orcamento',
        'whatsapp_comercial', 'endereco', 'horario', 'logo', 'entregaveis', 'cores'];

    public function vasculhaEstado(): ?array
    {
        $v = json_decode((string) ($this->pdo->query("SELECT valor FROM meta WHERE chave = 'vasculha'")->fetchColumn() ?: ''), true);

        return is_array($v) ? $v : null;
    }

    /** Quantos clientes ainda tem algum campo vazio. */
    public function fichasIncompletas(): int
    {
        $onde = implode(' OR ', array_map(static fn (string $c): string => "TRIM(COALESCE($c, '')) = ''", self::CAMPOS_FICHA));

        return (int) $this->pdo->query("SELECT COUNT(*) FROM clientes WHERE $onde")->fetchColumn();
    }

    /** Uma etapa da varredura (ate ~$segundos). Comeca do zero se $recomecar. Devolve o estado. */
    public function vasculhar(array $actor, bool $recomecar = false, int $segundos = 20): array
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador vasculha o ClickUp.');
        }

        $estado = $recomecar ? null : $this->vasculhaEstado();

        if ($estado === null || !empty($estado['fim'])) {
            if (!$recomecar && $estado !== null) {
                return $estado;
            }

            $estado = ['listas' => array_map(static fn (array $l): array => ['id' => $l['id'], 'nome' => $l['caminho']], $this->listas()), 'feitas' => 0,
                'preenchidos' => 0, 'clientes' => [], 'inicio' => date(DATE_ATOM), 'fim' => null, 'aviso' => ''];
        }

        $limite = microtime(true) + $segundos;
        $clientes = $this->pdo->query('SELECT id, nome, gestor_id FROM clientes')->fetchAll();
        $estado['aviso'] = '';

        while ($estado['feitas'] < count($estado['listas']) && microtime(true) < $limite) {
            $lista = $estado['listas'][$estado['feitas']];

            try {
                for ($pagina = 0; $pagina < 8; $pagina++) {
                    $resp = $this->get('/list/' . $lista['id'] . '/task?include_closed=true&subtasks=false&include_markdown_description=true&page=' . $pagina);

                    foreach ($resp['tasks'] ?? [] as $t) {
                        $nome = trim((string) ($t['name'] ?? ''));

                        if ($nome === '' || preg_match('/^(revisar cliente|solicitar|resolver acessos|subir|estruturar|trackeamento)\b/iu', $nome)) {
                            continue;
                        }

                        $id = $this->clienteExato($nome, $clientes);

                        if ($id === null) {
                            continue;
                        }

                        $campos = [];

                        foreach ((array) ($t['custom_fields'] ?? []) as $cf) {
                            $v = self::valorCampo($cf);

                            if ($v !== '') {
                                $campos[] = ['nome' => (string) $cf['name'], 'valor' => $v];
                            }
                        }

                        $desc = trim((string) (($t['markdown_description'] ?? '') !== '' ? $t['markdown_description'] : ($t['description'] ?? '')));

                        if ($desc !== '') {
                            // a descricao pode ser o formulario de contrato ou o onboarding: le das duas formas
                            $campos[] = ['nome' => 'DADOS (descrição)', 'valor' => str_replace(['**', '__'], '', $desc)];
                            $campos[] = ['nome' => 'ONBOARDING (descrição)', 'valor' => $desc];
                        }

                        $n = $this->preencherFicha($id, $this->extrairFicha($campos));

                        if ($n > 0) {
                            $estado['preenchidos'] += $n;
                            $estado['clientes'][(string) $id] = ($estado['clientes'][(string) $id] ?? 0) + $n;
                        }
                    }

                    if (!empty($resp['last_page']) || empty($resp['tasks'])) {
                        break;
                    }
                }

                $estado['feitas']++;
            } catch (RuntimeException $e) {
                // limite de consultas do ClickUp (ou falha passageira): para aqui e continua na proxima etapa, nesta mesma lista
                $estado['aviso'] = 'O ClickUp pediu uma pausa. A varredura continua em 1 minuto.';
                break;
            }
        }

        if ($estado['feitas'] >= count($estado['listas'])) {
            $estado['fim'] = date(DATE_ATOM);
        }

        $this->pdo->prepare("INSERT OR REPLACE INTO meta (chave, valor) VALUES ('vasculha', ?)")->execute([json_encode($estado, JSON_UNESCAPED_UNICODE)]);

        return $estado;
    }

    /** Nome de tarefa igual ao do cliente (sem acento, sem LTDA/ME/EPP, pontuacao ignorada) ou com no maximo 2 letras de diferenca. */
    private function clienteExato(string $nome, array $clientes): ?int
    {
        $limpa = static fn (string $s): string => trim((string) preg_replace(['/\b(ltda|me|epp|eireli|s a|sa)\b/', '/\s+/'], ['', ' '], (string) preg_replace('/[^a-z0-9 ]/', ' ', self::semAcento($s))));
        $alvo = $limpa($nome);

        if (strlen($alvo) < 4) {
            return null;
        }

        $achados = [];

        foreach ($clientes as $c) {
            $n = $limpa((string) $c['nome']);

            if ($n === $alvo || (strlen($alvo) >= 8 && levenshtein($n, $alvo) <= 2)) {
                $achados[(int) $c['id']] = true;
            }
        }

        return count($achados) === 1 ? (int) array_key_first($achados) : null;
    }

    /** Preenche as fichas vazias com os dados do ClickUp ja guardados (sem importar de novo). Um cliente ou todos. */
    public function preencherGuardados(?int $clienteId = null): int
    {
        $sql = "SELECT id, clickup_dados FROM clientes WHERE clickup_dados IS NOT NULL AND clickup_dados != ''" . ($clienteId !== null ? ' AND id = ' . $clienteId : '');
        $total = 0;

        foreach ($this->pdo->query($sql)->fetchAll() as $c) {
            $campos = (array) (json_decode((string) $c['clickup_dados'], true)['campos'] ?? []);
            $total += $this->preencherFicha((int) $c['id'], $this->extrairFicha($campos));
        }

        return $total;
    }

    /** Preenche so os campos vazios da ficha com o que veio do ClickUp (o que alguem ja digitou fica). Devolve quantos. */
    public function preencherFicha(int $clienteId, array $extraidos): int
    {
        if ($extraidos === []) {
            return 0;
        }

        $st = $this->pdo->prepare('SELECT * FROM clientes WHERE id = ?');
        $st->execute([$clienteId]);
        $atual = $st->fetch();
        $mudar = [];

        foreach ($extraidos as $campo => $valor) {
            if ($atual !== false && array_key_exists($campo, $atual) && trim((string) $atual[$campo]) === '' && $valor !== '') {
                $mudar[$campo] = $valor;
            }
        }

        if ($mudar !== []) {
            $this->pdo->prepare('UPDATE clientes SET ' . implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($mudar))) . ' WHERE id = ?')
                ->execute([...array_values($mudar), $clienteId]);
        }

        return count($mudar);
    }

    /**
     * Tarefa do ClickUp que chegou pelo webhook do Onboarding (16/12/2026). Aceita o corpo da automacao "Chamar webhook"
     * ({payload: {...}}) ou a tarefa direto. Com o token salvo, busca a tarefa completa na API (campos e descricao);
     * sem token, usa o que veio. Sem nome: null.
     */
    public function tarefaDoWebhook(array $corpo): ?array
    {
        $t = is_array($corpo['payload'] ?? null) ? $corpo['payload'] : (is_array($corpo['task'] ?? null) ? $corpo['task'] : $corpo);
        $id = (string) ($t['id'] ?? $corpo['task_id'] ?? '');
        $id = preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id) ? $id : '';

        if ($id !== '' && $this->temToken()) {
            try {
                $api = $this->get('/task/' . rawurlencode($id) . '?include_markdown_description=true');
                $t = !empty($api['id']) ? $api : $t;
            } catch (Throwable) {
                // ClickUp fora do ar ou token vencido: segue com o que veio no webhook
            }
        }

        if (!isset($t['custom_fields']) && is_array($t['fields'] ?? null)) {
            $t['custom_fields'] = $t['fields'];
        }

        if (!isset($t['description']) && isset($t['text_content']) && is_string($t['text_content'])) {
            $t['description'] = $t['text_content'];
        }

        if (isset($t['status']) && !is_array($t['status'])) {
            $t['status'] = ['status' => (string) $t['status']];
        }

        $t['id'] = $id;
        $t['custom_fields'] = array_values(array_filter((array) ($t['custom_fields'] ?? []), static fn ($cf): bool => is_array($cf) && isset($cf['name'])));
        $t['tags'] = array_values(array_filter((array) ($t['tags'] ?? []), 'is_array'));
        $t['assignees'] = array_values(array_filter((array) ($t['assignees'] ?? []), 'is_array'));

        return is_scalar($t['name'] ?? null) && trim((string) $t['name']) !== '' ? $t : null;
    }

    /** Dados do cliente tirados da tarefa (mesmo mapeamento da importacao). */
    public function dadosDaTarefa(array $t): array
    {
        return $this->mapear($t);
    }

    private function mapear(array $t): array
    {
        $status = (string) ($t['status']['status'] ?? '');
        $tags = array_map(static fn (array $x): string => mb_strtolower(trim((string) ($x['name'] ?? ''))), (array) ($t['tags'] ?? []));
        $campos = [];
        // Observacoes = a descricao da tarefa, com a formatacao (markdown) e inteira; os campos ficam em "Dados do ClickUp"
        $obs = trim((string) (($t['markdown_description'] ?? '') !== '' ? $t['markdown_description'] : ($t['description'] ?? '')));

        foreach ((array) ($t['custom_fields'] ?? []) as $cf) {
            $valor = self::valorCampo($cf);

            if ($valor !== '') {
                $campos[] = ['nome' => (string) $cf['name'], 'valor' => $valor];
            }
        }

        $sem = static fn (string $s): string => strtr(mb_strtolower($s), ['á' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        $dias = [];
        $turno = 'manha';

        foreach ($tags as $tag) {
            $limpa = $sem($tag);

            foreach (Rotina::DIAS as $dia) {
                if (str_starts_with($limpa, $dia)) {
                    $dias[] = $dia;
                }
            }

            if (in_array($limpa, ['13h', 'tarde'], true)) {
                $turno = 'tarde';
            } elseif (in_array($limpa, ['17h', 'fechamento'], true)) {
                $turno = 'fechamento';
            }
        }

        if ($dias === [] && !empty($t['due_date'])) {
            $n = (int) (new DateTimeImmutable('@' . (int) ((int) $t['due_date'] / 1000)))->setTimezone(new DateTimeZone('America/Fortaleza'))->format('N');

            if ($n <= 5) {
                $dias[] = Rotina::DIAS[$n - 1];
            }
        }

        // na lista "Clientes Equipe" o status da tarefa e o gestor; a situacao fica no campo "Status" (ATIVO, ALERTA DE CHURN...)
        foreach ($campos as $c) {
            if (self::semAcento($c['nome']) === 'status' && $c['valor'] !== '' && $this->gestorDoStatus($status) !== null) {
                $status = $c['valor'];
            }
        }

        $limpoStatus = $sem($status);
        // kanban de clientes (24/11/2026): ativo, novo, churn (cancelado/perdido/inativo) e o resto em alerta
        $situacao = preg_match('/alerta/', $limpoStatus) ? 'alerta' : (preg_match('/\bativos?\b/', $limpoStatus) ? 'ativo' : (preg_match('/\bnov[oa]s?\b/', $limpoStatus) ? 'novo'
            : (preg_match('/inativ|desligad/', $limpoStatus) ? 'inativo' : (preg_match('/churn|cancel|perdid|encerrad/', $limpoStatus) ? 'churn' : 'alerta'))));

        return [
            'nome' => mb_substr(trim((string) $t['name']), 0, 120),
            'observacoes' => mb_substr($obs, 0, Clientes::OBSERVACOES_MAX),
            'dias' => array_values(array_unique($dias)),
            'turno' => $turno,
            'status' => $situacao,
            'link' => preg_match('#^https?://#i', (string) ($t['url'] ?? '')) ? (string) $t['url'] : '',
            'clickup_dados' => json_encode(['url' => (string) ($t['url'] ?? ''), 'status' => (string) ($t['status']['status'] ?? ''), 'tags' => $tags, 'responsaveis' => array_column((array) ($t['assignees'] ?? []), 'username'),
                'prazo' => $t['due_date'] ?? null, 'campos' => $campos], JSON_UNESCAPED_UNICODE),
        ];
    }

    private function get(string $caminho): array
    {
        return $this->resposta(($this->transporte)(self::BASE . $caminho, $this->token(), 'GET', null));
    }

    private function enviar(string $caminho, array $corpo): array
    {
        return $this->resposta(($this->transporte)(self::BASE . $caminho, $this->token(), 'POST', $corpo));
    }

    private function resposta(array $r): array
    {
        if ($r['status'] === 401 || $r['status'] === 403) {
            throw new RuntimeException('O ClickUp recusou o token. Gere um novo e cole de novo.');
        }

        if ($r['status'] < 200 || $r['status'] >= 300 || !is_array($r['json'])) {
            throw new RuntimeException('Não foi possível falar com o ClickUp agora (código ' . $r['status'] . ').');
        }

        return $r['json'];
    }

    /** @return array{status:int,json:?array} */
    private function transporteReal(string $url, string $token, string $metodo = 'GET', ?array $corpo = null): array
    {
        if (!str_starts_with($url, self::BASE . '/') || !in_array($metodo, ['GET', 'POST'], true)) {
            throw new RuntimeException('Endereço não permitido.');
        }

        $ch = curl_init($url);
        $opcoes = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: ' . $token, 'Accept: application/json']];

        if ($metodo === 'POST') {
            $opcoes[CURLOPT_POST] = true;
            $opcoes[CURLOPT_POSTFIELDS] = json_encode($corpo ?? [], JSON_UNESCAPED_UNICODE);
            $opcoes[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        } else {
            $opcoes[CURLOPT_HTTPGET] = true;
        }

        curl_setopt_array($ch, $opcoes);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'json' => is_string($corpo) ? json_decode($corpo, true) : null];
    }
}
