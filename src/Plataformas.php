<?php

declare(strict_types=1);

/**
 * Integracoes com o Meta (System User Token) e o Google Ads (app do Google Cloud + OAuth + developer token por MCC),
 * pedido do dono 30/11/2026: puxar as contas de anuncio e as paginas (Facebook/Instagram) para escolher na ficha
 * do cliente, na secao "Para os agentes". So LEITURA nas plataformas. Os segredos ficam cifrados (AES-256-GCM, mesma
 * chave do servidor do ClickUp) na tabela configuracoes e nunca voltam para a tela. A lista de contas fica guardada
 * (meta "plataformas_contas") e e atualizada pelo botao "Atualizar contas".
 */
final class Plataformas
{
    public const META_VERSAO = 'v27.0';     // Graph API mais recente em 30/11/2026
    public const GOOGLE_VERSAO = 'v26';     // Google Ads API mais recente em 30/11/2026 (sunset nov/2027)
    public const ESCOPO_GOOGLE = 'https://www.googleapis.com/auth/adwords';
    private const HOSTS = ['graph.facebook.com', 'googleads.googleapis.com', 'oauth2.googleapis.com'];

    /** @var callable(string,string,array,?string):array{status:int,json:?array} (metodo, url, cabecalhos, corpo) */
    private $http;

    public function __construct(private PDO $pdo, private Importacao $cofre, ?callable $http = null)
    {
        $this->http = $http ?? [$this, 'httpReal'];
    }

    // ---------- estado para a tela (sem segredos) ----------

    public function estado(): array
    {
        $app = $this->lerJson('google_app');
        $cache = $this->contas();

        return [
            'meta' => ['conectado' => $this->tem('meta_token'), 'contas' => count($cache['meta_contas']), 'paginas' => count($cache['meta_paginas'])],
            'google' => [
                'app' => $app !== null,
                'client_id' => $app !== null ? substr((string) $app['client_id'], 0, 12) . '…' : '',
                'conectado' => $this->tem('google_refresh'),
                // token proprio: a MCC usa um developer token diferente do geral (pedido do dono 30/11/2026)
                'mccs' => array_map(fn (array $m): array => ['id' => $m['id'], 'nome' => $m['nome'] ?? '', 'token_proprio' => ($m['dev_token'] ?? '') !== '' && ($m['dev_token'] ?? '') !== (string) $this->ler('google_dev_token')], $this->lerJson('google_mccs') ?? []),
                'dev_token' => $this->tem('google_dev_token'),
                'contas' => count($cache['google_contas']),
            ],
            'atualizado_em' => $cache['atualizado_em'],
            'erros' => $cache['erros'],
        ];
    }

    /** Contas e paginas guardadas (para os menus da ficha). Sem segredos. */
    public function contas(): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute(['plataformas_contas']);
        $c = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return (is_array($c) ? $c : []) + ['meta_contas' => [], 'meta_paginas' => [], 'google_contas' => [], 'atualizado_em' => null, 'erros' => []];
    }

    // ---------- Meta ----------

    /** Salva o System User Token depois de conferir que o Meta aceita. */
    public function salvarMeta(array $actor, string $token): array
    {
        $this->exigirAdmin($actor);
        $token = trim($token);

        if ($token === '' || strlen($token) > 1000 || preg_match('/\s/', $token)) {
            throw new InvalidArgumentException('Cole o token do usuário do sistema do Meta.');
        }

        $this->metaGet('/me?fields=id,name', $token); // recusa token invalido antes de guardar
        $this->gravar('meta_token', $token);

        return $this->atualizar($actor);
    }

    public function removerMeta(array $actor): void
    {
        $this->exigirAdmin($actor);
        $this->apagar('meta_token');
        $this->mexerCache(['meta_contas' => [], 'meta_paginas' => []]);
    }

    /** Pagina no formato guardado na ficha: "Nome (id) · @instagram (id)", com o rotulo para o menu. */
    public static function opcaoPagina(array $p): array
    {
        $ig = (string) ($p['ig'] ?? '');

        return ['valor' => $p['nome'] . ' (' . $p['id'] . ')' . ($ig !== '' ? ' · @' . $ig . ' (' . ($p['ig_id'] ?? '') . ')' : ''), 'nome' => (string) $p['nome'], 'extra' => $ig !== '' ? '@' . $ig : 'sem Instagram'];
    }

    /**
     * Paginas (e o Instagram de cada uma) que a conta de anuncios usa para anunciar (pedido do dono 30/11/2026):
     * /act_X/promote_pages do Graph. Consulta na hora, so leitura; o token fica no servidor.
     */
    public function paginasDaConta(string $conta): array
    {
        if (!preg_match('/^act_\d{5,20}$/', $conta)) {
            throw new InvalidArgumentException('Conta de anúncios inválida.');
        }

        $token = $this->ler('meta_token');

        if ($token === null || $token === '') {
            throw new InvalidArgumentException('Conecte o Meta em Integrações.');
        }

        $paginas = $this->metaTodos('/' . $conta . '/promote_pages?fields=name,instagram_business_account{id,username}&limit=50', $token);

        return array_map(static fn (array $p): array => self::opcaoPagina([
            'id' => (string) $p['id'], 'nome' => (string) ($p['name'] ?? $p['id']),
            'ig_id' => (string) ($p['instagram_business_account']['id'] ?? ''), 'ig' => (string) ($p['instagram_business_account']['username'] ?? ''),
        ]), $paginas);
    }

    // ---------- Google ----------

    public function salvarGoogleApp(array $actor, string $clientId, string $clientSecret): void
    {
        $this->exigirAdmin($actor);
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);

        if (!preg_match('/^[\w.-]+\.apps\.googleusercontent\.com$/', $clientId) || $clientSecret === '' || strlen($clientSecret) > 200) {
            throw new InvalidArgumentException('Cole o ID do cliente (termina em .apps.googleusercontent.com) e a chave secreta do app do Google Cloud.');
        }

        $this->gravar('google_app', (string) json_encode(['client_id' => $clientId, 'client_secret' => $clientSecret]));
        $this->apagar('google_refresh'); // app novo: autorizar de novo
    }

    /** Endereco do Google para o admin autorizar o acesso (leitura) as contas. */
    public function urlAutorizacao(array $actor, string $retorno, string $estado): string
    {
        $this->exigirAdmin($actor);
        $app = $this->lerJson('google_app') ?? throw new InvalidArgumentException('Salve primeiro os dados do app do Google Cloud.');

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $app['client_id'], 'redirect_uri' => $retorno, 'response_type' => 'code', 'scope' => self::ESCOPO_GOOGLE,
            'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $estado,
        ]);
    }

    /** Volta do Google: troca o codigo pelo refresh token (guardado cifrado). */
    public function concluirAutorizacao(array $actor, string $codigo, string $retorno): void
    {
        $this->exigirAdmin($actor);
        $app = $this->lerJson('google_app') ?? throw new InvalidArgumentException('Salve primeiro os dados do app do Google Cloud.');
        $r = $this->googleToken(['code' => $codigo, 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'redirect_uri' => $retorno, 'grant_type' => 'authorization_code']);

        if (empty($r['refresh_token'])) {
            throw new RuntimeException('O Google não devolveu a autorização permanente. Tente "Autorizar" de novo.');
        }

        $this->gravar('google_refresh', (string) $r['refresh_token']);
    }

    /** MCC (conta de administrador) com o developer token dela. */
    public function salvarMcc(array $actor, string $id, string $devToken, string $nome = ''): void
    {
        $this->exigirAdmin($actor);
        $id = (string) preg_replace('/\D/', '', $id);
        $devToken = trim($devToken);

        if (strlen($id) !== 10) {
            throw new InvalidArgumentException('O ID da MCC tem 10 números (ex.: 123-456-7890).');
        }

        if (!preg_match('/^[\w-]{10,60}$/', $devToken)) {
            throw new InvalidArgumentException('Cole o developer token da MCC (Central de API da MCC).');
        }

        $lista = array_values(array_filter($this->lerJson('google_mccs') ?? [], static fn (array $m): bool => $m['id'] !== self::formatarGoogle($id)));
        $lista[] = ['id' => self::formatarGoogle($id), 'nome' => mb_substr(trim($nome), 0, 60), 'dev_token' => $devToken];
        $this->gravar('google_mccs', (string) json_encode($lista));
    }

    /**
     * Descobre sozinha todas as MCCs que a conta Google autorizada acessa (pedido do dono 30/11/2026):
     * customers:listAccessibleCustomers + consulta "customer" em cada uma, ficando com as de administrador ativas.
     * O developer token informado (ou o ja guardado) vale para as MCCs novas; as que ja existem mantem o delas.
     */
    public function sincronizarMccs(array $actor, string $devToken = ''): array
    {
        $this->exigirAdmin($actor);
        $devToken = trim($devToken);

        if ($devToken !== '') {
            if (!preg_match('/^[\w-]{10,60}$/', $devToken)) {
                throw new InvalidArgumentException('Cole o developer token (Central de API da MCC).');
            }

            $this->gravar('google_dev_token', $devToken);
        }

        $token = (string) $this->ler('google_dev_token');

        if ($token === '') {
            throw new InvalidArgumentException('Cole o developer token para sincronizar as MCCs.');
        }

        if (!$this->tem('google_refresh')) {
            throw new InvalidArgumentException('Autorize no Google antes de sincronizar.');
        }

        $this->descobrirMccs($token);

        return $this->atualizar($actor);
    }

    /** Busca as MCCs acessiveis e junta com as guardadas (as que ja existem mantem nome manual e token). */
    private function descobrirMccs(string $token): void
    {
        $acesso = $this->acessoGoogle();
        $base = 'https://googleads.googleapis.com/' . self::GOOGLE_VERSAO;
        $ids = array_map(static fn (string $rn): string => (string) preg_replace('/\D/', '', $rn),
            $this->chamar('GET', $base . '/customers:listAccessibleCustomers', ['Authorization: Bearer ' . $acesso, 'developer-token: ' . $token], null, 'Google Ads')['resourceNames'] ?? []);
        $atuais = array_column($this->lerJson('google_mccs') ?? [], null, 'id');
        $achadas = 0;

        foreach (array_filter($ids, static fn (string $id): bool => strlen($id) === 10) as $id) {
            try {
                $r = $this->chamar('POST', $base . '/customers/' . $id . '/googleAds:search',
                    ['Authorization: Bearer ' . $acesso, 'developer-token: ' . $token, 'login-customer-id: ' . $id, 'Content-Type: application/json'],
                    (string) json_encode(['query' => 'SELECT customer.id, customer.descriptive_name, customer.manager, customer.status FROM customer']), 'Google Ads');
            } catch (RuntimeException | InvalidArgumentException) {
                continue; // conta sem acesso, cancelada etc.: fica de fora
            }

            $c = $r['results'][0]['customer'] ?? [];

            if (empty($c['manager']) || ($c['status'] ?? 'ENABLED') !== 'ENABLED') {
                continue;
            }

            $fid = self::formatarGoogle($id);
            $achadas++;
            $atuais[$fid] = ['id' => $fid, 'nome' => (string) ($c['descriptiveName'] ?? ($atuais[$fid]['nome'] ?? '')), 'dev_token' => $atuais[$fid]['dev_token'] ?? $token];
        }

        if ($achadas === 0 && $atuais === []) {
            throw new InvalidArgumentException('Nenhuma MCC encontrada nesta conta Google. Confira se o e-mail autorizado tem acesso às MCCs.');
        }

        $this->gravar('google_mccs', (string) json_encode(array_values($atuais)));
    }

    public function removerMcc(array $actor, string $id): void
    {
        $this->exigirAdmin($actor);
        $lista = array_values(array_filter($this->lerJson('google_mccs') ?? [], static fn (array $m): bool => $m['id'] !== $id));
        $this->gravar('google_mccs', (string) json_encode($lista));
        $this->mexerCache(['google_contas' => array_values(array_filter($this->contas()['google_contas'], static fn (array $c): bool => ($c['mcc'] ?? '') !== $id))]);
    }

    public function removerGoogle(array $actor): void
    {
        $this->exigirAdmin($actor);

        foreach (['google_app', 'google_refresh', 'google_mccs', 'google_dev_token'] as $k) {
            $this->apagar($k);
        }

        $this->mexerCache(['google_contas' => []]);
    }

    // ---------- puxar as contas ----------

    /** Busca de novo tudo nas plataformas e guarda. Um erro numa plataforma nao apaga o que veio da outra. */
    public function atualizar(array $actor): array
    {
        $this->exigirAdmin($actor);
        $atual = $this->contas();
        $novo = ['erros' => []];

        if ($this->tem('meta_token')) {
            try {
                $token = (string) $this->ler('meta_token');
                $novo['meta_contas'] = array_map(static fn (array $a): array => ['id' => 'act_' . $a['account_id'], 'nome' => (string) ($a['name'] ?? $a['account_id'])],
                    $this->metaTodos('/me/adaccounts?fields=name,account_id&limit=200', $token));
                $novo['meta_paginas'] = array_map(static fn (array $p): array => [
                    'id' => (string) $p['id'], 'nome' => (string) ($p['name'] ?? $p['id']),
                    'ig_id' => (string) ($p['instagram_business_account']['id'] ?? ''), 'ig' => (string) ($p['instagram_business_account']['username'] ?? ''),
                ], $this->metaTodos('/me/accounts?fields=name,instagram_business_account{id,username}&limit=200', $token));
            } catch (RuntimeException | InvalidArgumentException $e) {
                $novo['erros'][] = 'Meta: ' . $e->getMessage();
            }
        }

        if ($this->tem('google_refresh') && $this->tem('google_dev_token')) {
            try {
                $this->descobrirMccs((string) $this->ler('google_dev_token')); // MCC nova aparece sozinha no "Atualizar contas"
            } catch (RuntimeException | InvalidArgumentException $e) {
                $novo['erros'][] = 'Google Ads (MCCs): ' . $e->getMessage();
            }
        }

        if ($this->tem('google_refresh') && ($this->lerJson('google_mccs') ?? []) !== []) {
            try {
                $novo['google_contas'] = $this->googleContas();
            } catch (RuntimeException | InvalidArgumentException $e) {
                $novo['erros'][] = 'Google Ads: ' . $e->getMessage();
            }
        }

        foreach (['meta_contas', 'meta_paginas', 'google_contas'] as $k) {
            $lista = $novo[$k] ?? $atual[$k];
            usort($lista, static fn (array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));
            $novo[$k] = $lista;
        }

        $novo['atualizado_em'] = date(DATE_ATOM);
        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['plataformas_contas', json_encode($novo, JSON_UNESCAPED_UNICODE)]);

        return $this->estado();
    }

    private function googleContas(): array
    {
        $acesso = $this->acessoGoogle();
        $contas = [];
        $consulta = "SELECT customer_client.id, customer_client.descriptive_name, customer_client.manager, customer_client.status FROM customer_client WHERE customer_client.manager = FALSE AND customer_client.status = 'ENABLED'";

        foreach ($this->lerJson('google_mccs') ?? [] as $mcc) {
            $mccId = str_replace('-', '', $mcc['id']);
            $pagina = '';

            do {
                $corpo = ['query' => $consulta] + ($pagina !== '' ? ['pageToken' => $pagina] : []);
                $r = $this->chamar('POST', 'https://googleads.googleapis.com/' . self::GOOGLE_VERSAO . '/customers/' . $mccId . '/googleAds:search',
                    ['Authorization: Bearer ' . $acesso, 'developer-token: ' . $mcc['dev_token'], 'login-customer-id: ' . $mccId, 'Content-Type: application/json'], (string) json_encode($corpo), 'Google Ads (MCC ' . $mcc['id'] . ')');

                foreach ($r['results'] ?? [] as $linha) {
                    $c = $linha['customerClient'] ?? [];
                    $id = self::formatarGoogle((string) ($c['id'] ?? ''));

                    if ($id !== '' && !isset($contas[$id])) {
                        $contas[$id] = ['id' => $id, 'nome' => (string) (($c['descriptiveName'] ?? '') !== '' ? $c['descriptiveName'] : $id), 'mcc' => $mcc['id']];
                    }
                }

                $pagina = (string) ($r['nextPageToken'] ?? '');
            } while ($pagina !== '');
        }

        return array_values($contas);
    }

    /** Token de acesso de curta duracao, a partir do refresh token guardado. */
    private function acessoGoogle(): string
    {
        $app = $this->lerJson('google_app') ?? throw new RuntimeException('faltam os dados do app.');
        $acesso = (string) ($this->googleToken(['client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'refresh_token' => (string) $this->ler('google_refresh'), 'grant_type' => 'refresh_token'])['access_token'] ?? '');

        if ($acesso === '') {
            throw new RuntimeException('o Google não liberou o acesso. Clique em "Autorizar" de novo.');
        }

        return $acesso;
    }

    public static function formatarGoogle(string $id): string
    {
        $n = (string) preg_replace('/\D/', '', $id);

        return strlen($n) === 10 ? substr($n, 0, 3) . '-' . substr($n, 3, 3) . '-' . substr($n, 6) : '';
    }

    // ---------- HTTP ----------

    private function metaGet(string $caminho, string $token): array
    {
        $url = 'https://graph.facebook.com/' . self::META_VERSAO . $caminho;

        return $this->chamar('GET', $url . (str_contains($url, '?') ? '&' : '?') . 'access_token=' . rawurlencode($token), [], null, 'Meta');
    }

    /** Segue a paginacao do Graph (so dentro do graph.facebook.com), no maximo 25 paginas. */
    private function metaTodos(string $caminho, string $token): array
    {
        $itens = [];
        $r = $this->metaGet($caminho, $token);

        for ($i = 0; $i < 25; $i++) {
            array_push($itens, ...($r['data'] ?? []));
            $prox = (string) ($r['paging']['next'] ?? '');

            if ($prox === '' || !str_starts_with($prox, 'https://graph.facebook.com/')) {
                break;
            }

            $r = $this->chamar('GET', $prox, [], null, 'Meta');
        }

        return $itens;
    }

    private function googleToken(array $form): array
    {
        return $this->chamar('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query($form), 'Google');
    }

    private function chamar(string $metodo, string $url, array $cabecalhos, ?string $corpo, string $quem): array
    {
        $r = ($this->http)($metodo, $url, $cabecalhos, $corpo);
        $json = is_array($r['json'] ?? null) ? $r['json'] : [];

        if ($r['status'] >= 200 && $r['status'] < 300) {
            return $json;
        }

        $msg = (string) ($json['error']['message'] ?? $json['error_description'] ?? (is_string($json['error'] ?? null) ? $json['error'] : ''));

        if (in_array($r['status'], [400, 401, 403], true)) {
            throw new InvalidArgumentException($quem . ' recusou o acesso' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 200) : '.'));
        }

        throw new RuntimeException('Não foi possível falar com ' . $quem . ' agora (código ' . $r['status'] . ').');
    }

    private function httpReal(string $metodo, string $url, array $cabecalhos, ?string $corpo): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (!str_starts_with($url, 'https://') || !in_array($host, self::HOSTS, true) || !in_array($metodo, ['GET', 'POST'], true)) {
            throw new RuntimeException('Endereço não permitido.');
        }

        $ch = curl_init($url);
        $opcoes = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => [...$cabecalhos, 'Accept: application/json']];

        if ($metodo === 'POST') {
            $opcoes[CURLOPT_POST] = true;
            $opcoes[CURLOPT_POSTFIELDS] = (string) $corpo;
        }

        curl_setopt_array($ch, $opcoes);
        $corpoResp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($corpoResp === false) {
            throw new RuntimeException('Sem resposta de ' . $host . '.');
        }

        return ['status' => $status, 'json' => json_decode((string) $corpoResp, true)];
    }

    // ---------- guarda ----------

    private function exigirAdmin(array $actor): void
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador configura as integrações.');
        }
    }

    private function tem(string $chave): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM configuracoes WHERE chave = ?');
        $st->execute([$chave]);

        return (bool) $st->fetchColumn();
    }

    private function ler(string $chave): ?string
    {
        $st = $this->pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ?');
        $st->execute([$chave]);
        $v = $st->fetchColumn();

        return $v === false ? null : $this->cofre->decifrar((string) $v);
    }

    private function lerJson(string $chave): ?array
    {
        $v = json_decode((string) $this->ler($chave), true);

        return is_array($v) ? $v : null;
    }

    private function gravar(string $chave, string $valor): void
    {
        $this->pdo->prepare('INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON CONFLICT (chave) DO UPDATE SET valor = excluded.valor')->execute([$chave, $this->cofre->cifrar($valor)]);
    }

    private function apagar(string $chave): void
    {
        $this->pdo->prepare('DELETE FROM configuracoes WHERE chave = ?')->execute([$chave]);
    }

    private function mexerCache(array $partes): void
    {
        $c = array_merge($this->contas(), $partes);
        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['plataformas_contas', json_encode($c, JSON_UNESCAPED_UNICODE)]);
    }
}
