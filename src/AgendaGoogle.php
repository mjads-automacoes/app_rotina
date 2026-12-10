<?php

declare(strict_types=1);

/**
 * Conexão do videomaker com o Google Agenda (OAuth). Guarda só o refresh token, cifrado;
 * nenhum token aparece em resposta, log, exceção ou aviso.
 */
final class AgendaGoogle
{
    private const AUTORIZACAO = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const REVOGAR = 'https://oauth2.googleapis.com/revoke';
    private const ESCOPOS = 'openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy';
    private const PERMITIDOS = [self::TOKEN, self::REVOGAR, 'https://www.googleapis.com/calendar/v3/'];
    public const CHAVE_CONEXAO = 'google_agenda_video';
    public const CHAVE_ESTADO = 'google_agenda_estado';

    /** @var callable */
    private $transporte;

    public function __construct(
        private PDO $pdo,
        private Importacao $cripto,
        private Gravacoes $gravacoes,
        private array $cfg,
        ?callable $transporte = null,
    ) {
        $this->transporte = $transporte ?? [self::class, 'transporteReal'];
    }

    public function configurado(): bool
    {
        return trim((string) ($this->cfg['client_id'] ?? '')) !== '' && trim((string) ($this->cfg['client_secret'] ?? '')) !== '';
    }

    public function urlRetorno(): string
    {
        return rtrim((string) ($this->cfg['url_publica'] ?? ''), '/') . '/google/retorno';
    }

    public function urlAutorizacao(string $state): string
    {
        return self::AUTORIZACAO . '?' . http_build_query([
            'client_id' => (string) ($this->cfg['client_id'] ?? ''),
            'redirect_uri' => $this->urlRetorno(),
            'response_type' => 'code',
            'scope' => self::ESCOPOS,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function conectar(array $actor, string $code, DateTimeImmutable $agora): array
    {
        if (!$this->gravacoes->ehVideomaker($actor)) {
            throw new InvalidArgumentException('Só o videomaker conecta a agenda.');
        }

        try {
            $r = ($this->transporte)('POST', self::TOKEN, [
                'code' => $code,
                'client_id' => (string) ($this->cfg['client_id'] ?? ''),
                'client_secret' => (string) ($this->cfg['client_secret'] ?? ''),
                'redirect_uri' => $this->urlRetorno(),
                'grant_type' => 'authorization_code',
            ], null);
        } catch (Throwable) {
            return $this->falhar('Não foi possível falar com o Google. Tente de novo.');
        }

        $j = $r['json'] ?? null;
        $status = (int) ($r['status'] ?? 0);
        $refresh = is_array($j) ? (string) ($j['refresh_token'] ?? '') : '';

        if ($status !== 200) {
            return $this->falhar('O Google recusou a conexão' . (is_array($j) && !empty($j['error']) ? ' (' . $this->limpo((string) $j['error']) . ')' : '') . '.');
        }

        if ($refresh === '') {
            return $this->falhar('O Google não devolveu a autorização permanente. Conecte de novo e aceite todas as permissões.');
        }

        $dados = preg_split('/\s+/', trim((string) ($j['scope'] ?? ''))) ?: [];

        if (!in_array('https://www.googleapis.com/auth/calendar.events', $dados, true) || !in_array('https://www.googleapis.com/auth/calendar.freebusy', $dados, true)) {
            try {
                ($this->transporte)('POST', self::REVOGAR, ['token' => $refresh], null); // melhor esforço: não guardamos esse token
            } catch (Throwable) {
            }

            return $this->falhar('Você precisa marcar as permissões da agenda no Google. Conecte de novo e deixe todas marcadas.');
        }

        $email = $this->emailDoIdToken((string) ($j['id_token'] ?? ''));
        $this->gravar(self::CHAVE_CONEXAO, $this->cripto->cifrar((string) json_encode([
            'refresh_token' => $refresh, 'email' => $email, 'usuario_id' => (int) $actor['id'], 'conectado_em' => $agora->format(DATE_ATOM),
        ])));
        $this->gravarEstado(['situacao' => 'conectado', 'email' => $email, 'sincronizado_em' => null, 'erro' => null]);

        return $this->estado();
    }

    public function estado(): array
    {
        $e = $this->lerEstado();

        return [
            'configurado' => $this->configurado(),
            'situacao' => (string) ($e['situacao'] ?? 'desconectado'),
            'email' => $e['email'] ?? null,
            'sincronizado_em' => $e['sincronizado_em'] ?? null,
            'erro' => $e['erro'] ?? null,
        ];
    }

    public function desconectar(array $actor): array
    {
        if (!$this->gravacoes->ehVideomaker($actor) && ($actor['papel'] ?? '') !== 'admin') {
            throw new InvalidArgumentException('Só o videomaker ou um administrador desconecta a agenda.');
        }

        $con = $this->conexao();

        if ($con !== null) {
            try {
                ($this->transporte)('POST', self::REVOGAR, ['token' => $con['refresh_token']], null);
            } catch (Throwable) {
                // revogar é só cortesia: apagar o que guardamos vale de qualquer jeito
            }
        }

        $this->pdo->prepare('DELETE FROM configuracoes WHERE chave = ?')->execute([self::CHAVE_CONEXAO]);
        $this->gravarEstado(['situacao' => 'desconectado', 'email' => null, 'sincronizado_em' => null, 'erro' => null]);

        return $this->estado();
    }

    /** Token de acesso novo (renovado a cada chamada). Lança 'Google Agenda desconectada.' se não há conexão ou ela caiu. */
    public function tokenDeAcesso(): string
    {
        $con = $this->conexao();

        if ($con === null) {
            throw new RuntimeException('Google Agenda desconectada.');
        }

        $r = ($this->transporte)('POST', self::TOKEN, [
            'client_id' => (string) ($this->cfg['client_id'] ?? ''),
            'client_secret' => (string) ($this->cfg['client_secret'] ?? ''),
            'refresh_token' => $con['refresh_token'],
            'grant_type' => 'refresh_token',
        ], null);
        $j = $r['json'] ?? null;
        $status = (int) ($r['status'] ?? 0);

        if ($status === 400 && is_array($j) && ($j['error'] ?? '') === 'invalid_grant') {
            $this->expirar($con);
            throw new RuntimeException('Google Agenda desconectada.');
        }

        $acesso = is_array($j) ? (string) ($j['access_token'] ?? '') : '';

        if ($status !== 200 || $acesso === '') {
            $this->mesclarEstado(['erro' => 'Google indisponível (status ' . $status . ').']);

            throw new RuntimeException('Google recusou renovar o acesso (status ' . $status . (is_array($j) && !empty($j['error']) ? ', ' . $this->limpo((string) $j['error']) : '') . ').');
        }

        return $acesso;
    }

    private const CALENDARIO = 'primary';
    private const API = 'https://www.googleapis.com/calendar/v3/';
    private const INTERVALO = 300;

    /** Janela de consulta: de amanhã 00:00 até 21 dias depois, em horário de São Paulo. */
    public function janela(DateTimeImmutable $agora): array
    {
        $amanha = $agora->setTimezone(new DateTimeZone('America/Sao_Paulo'))->setTime(0, 0)->modify('+1 day');

        return ['de' => $amanha->format('Y-m-d') . 'T00:00:00-03:00', 'ate' => $amanha->modify('+21 days')->format('Y-m-d') . 'T00:00:00-03:00'];
    }

    /** Evento do Google para uma gravação (formato de Gravacoes::obter). */
    public function montarEvento(array $g): array
    {
        $horas = Gravacoes::TURNOS[$g['turno'] ?? ''] ?? null;

        if ($horas === null) {
            throw new InvalidArgumentException('Turno inválido.');
        }

        $linhas = [
            'Pedido por: ' . (string) ($g['pedido_por']['nome'] ?? ''),
            'Roteiro: ' . (($g['roteiro_link'] ?? '') !== '' ? $g['roteiro_link'] : 'em produção pelo escritório'),
            'Referência: ' . (($g['referencia_link'] ?? '') !== '' ? $g['referencia_link'] : 'sem referência'),
            'Observação: ' . (string) ($g['observacao'] ?? ''),
            'Rotina: https://rotina.whatsredirect.pro/gravacoes',
        ];

        return ['summary' => 'Gravação · ' . $g['cliente_nome']]
            + (($g['local'] ?? '') !== '' ? ['location' => $g['local']] : [])
            + [
                'description' => implode("\n", $linhas),
                'start' => ['dateTime' => $g['data'] . 'T' . $horas[0] . ':00', 'timeZone' => 'America/Sao_Paulo'],
                'end' => ['dateTime' => $g['data'] . 'T' . $horas[1] . ':00', 'timeZone' => 'America/Sao_Paulo'],
                'extendedProperties' => ['private' => ['gravacao_id' => (string) $g['id']]],
            ];
    }

    /** Roda só quando é hora (a cada 5 min, ou já quando há evento a criar/apagar). null = nada a fazer. */
    public function sincronizarSeNaHora(DateTimeImmutable $agora): ?array
    {
        if (!$this->configurado() || $this->estado()['situacao'] !== 'conectado') {
            return null;
        }

        $ultima = $this->lerEstado()['fb_tentado_em'] ?? null;
        $vencido = !is_string($ultima) || $agora->getTimestamp() - (new DateTimeImmutable($ultima))->getTimestamp() >= self::INTERVALO;
        $pendentes = $this->gravacoes->pendenciasEscritorio($agora)['eventos'] !== [];

        if (!$vencido && !$pendentes) {
            return null;
        }

        return $this->executar($agora, $vencido);
    }

    /** Lê a agenda do videomaker, publica os ocupados e cria/apaga os eventos pendentes. Nunca lança por falha do Google. */
    public function sincronizar(DateTimeImmutable $agora): array
    {
        return $this->executar($agora, true);
    }

    private function executar(DateTimeImmutable $agora, bool $comOcupados): array
    {
        $r = ['ocupados' => 0, 'criados' => 0, 'apagados' => 0, 'erros' => []];
        if ($comOcupados) {
            $this->mesclarEstado(['fb_tentado_em' => $agora->format(DATE_ATOM)]); // relógio só do freeBusy
        }

        try {
            $token = $this->tokenDeAcesso();
        } catch (Throwable $e) {
            $r['erros'][] = $e->getMessage();

            return $r;
        }

        $falhouFb = false;
        $erroFb = '';
        $errosEv = [];

        if ($comOcupados) {
            try {
                $r['ocupados'] = $this->gravacoes->publicarAgenda($this->ocupados($token, $agora), $agora);
            } catch (Throwable $e) {
                $falhouFb = true;
                $erroFb = $e->getMessage();
                $r['erros'][] = $erroFb;
            }
        }

        foreach ($this->gravacoes->pendenciasEscritorio($agora)['eventos'] as $g) {
            try {
                if ($g['evento_estado'] === 'criar') {
                    $id = $this->buscarEvento($token, (int) $g['id']) ?? $this->criarEvento($token, $g);
                    $this->gravacoes->marcarEvento((int) $g['id'], 'criado', $id);
                    $r['criados']++;
                } else {
                    $this->apagarEvento($token, $g);
                    $this->gravacoes->marcarEvento((int) $g['id'], 'apagado');
                    $r['apagados']++;
                }
            } catch (Throwable $e) {
                $errosEv[] = 'Gravação ' . $g['id'] . ': ' . $e->getMessage();
                $r['erros'][] = end($errosEv);
            }
        }

        // o erro do freeBusy só some quando um freeBusy dá certo; o dos eventos é refeito a cada rodada
        $estado = ['erro_eventos' => implode(' | ', $errosEv)];

        if ($comOcupados) {
            $estado['erro_fb'] = $erroFb;

            if (!$falhouFb) {
                $estado['sincronizado_em'] = $agora->format(DATE_ATOM);
            }
        }

        $estado['erro'] = implode(' | ', array_filter([(string) ($estado['erro_fb'] ?? $this->lerEstado()['erro_fb'] ?? ''), $estado['erro_eventos']]));

        $this->mesclarEstado($estado);

        return $r;
    }

    /** @return list<array{inicio:string,fim:string}> */
    private function ocupados(string $token, DateTimeImmutable $agora): array
    {
        $j = $this->chamar($token, 'POST', self::API . 'freeBusy', [
            'timeMin' => $this->janela($agora)['de'], 'timeMax' => $this->janela($agora)['ate'],
            'timeZone' => 'America/Sao_Paulo', 'items' => [['id' => self::CALENDARIO]],
        ], 'Não foi possível ler a agenda')[1];
        $cal = $j['calendars'][self::CALENDARIO] ?? null;

        if (!is_array($cal)) {
            throw new RuntimeException('A agenda não veio na resposta do Google.');
        }

        if (!empty($cal['errors'])) {
            $motivos = array_map(fn ($x) => $this->limpo((string) (is_array($x) ? ($x['reason'] ?? '') : '')), (array) $cal['errors']);

            throw new RuntimeException('Google recusou a agenda (' . implode(', ', array_filter($motivos)) . ').');
        }

        return array_map(fn ($b) => ['inicio' => (string) ($b['start'] ?? ''), 'fim' => (string) ($b['end'] ?? '')], (array) ($cal['busy'] ?? []));
    }

    private function buscarEvento(string $token, int $gravacaoId): ?string
    {
        $j = $this->chamar($token, 'GET', self::API . 'calendars/' . self::CALENDARIO . '/events?privateExtendedProperty=gravacao_id%3D' . $gravacaoId . '&showDeleted=false', null, 'Não foi possível procurar o evento')[1];
        $id = $j['items'][0]['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function criarEvento(string $token, array $g): string
    {
        $j = $this->chamar($token, 'POST', self::API . 'calendars/' . self::CALENDARIO . '/events', $this->montarEvento($g), 'Não foi possível criar o evento')[1];
        $id = $j['id'] ?? null;

        if (!is_string($id) || $id === '') {
            throw new RuntimeException('O Google não devolveu o id do evento.');
        }

        return $id;
    }

    private function apagarEvento(string $token, array $g): void
    {
        $eventoId = (string) $g['evento_id'];

        if ($eventoId === '') {
            $eventoId = (string) $this->buscarEvento($token, (int) $g['id']);
        }

        if ($eventoId === '') {
            return; // nunca chegou ao Google
        }

        $this->chamar($token, 'DELETE', self::API . 'calendars/' . self::CALENDARIO . '/events/' . rawurlencode($eventoId), null, 'Não foi possível apagar o evento', [404, 410]);
    }

    /** @return array{0:int,1:array} status e json; falha (fora de 2xx e de $aceitos) lança só com status e motivo do Google. */
    private function chamar(string $token, string $metodo, string $url, ?array $json, string $falha, array $aceitos = []): array
    {
        $r = ($this->transporte)($metodo, $url, null, $json, $token);
        $status = (int) ($r['status'] ?? 0);
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];

        if (($status < 200 || $status > 299) && !in_array($status, $aceitos, true)) {
            $e = $j['error'] ?? null;
            $motivo = is_array($e) ? (string) ($e['errors'][0]['reason'] ?? $e['status'] ?? '') : (is_string($e) ? $e : '');
            $motivo = $this->limpo($motivo);

            throw new RuntimeException($falha . ' (status ' . $status . ($motivo !== '' ? ', ' . $motivo : '') . ').');
        }

        return [$status, $j];
    }

    private function mesclarEstado(array $novo): void
    {
        $this->gravarEstado(array_merge($this->lerEstado(), $novo));
    }

    /** Só o transporte real fala com a internet; só aceita os endereços do Google que usamos. A checagem vem antes de qualquer curl. */
    public static function transporteReal(string $metodo, string $url, ?array $form, ?array $json, string $bearer = ''): array
    {
        $permitido = false;

        foreach (self::PERMITIDOS as $prefixo) {
            if (str_starts_with($url, $prefixo)) {
                $permitido = true;
                break;
            }
        }

        if (!$permitido) {
            throw new RuntimeException('Endereço não permitido.');
        }

        $cab = ['Accept: application/json'];
        $corpo = null;

        if ($form !== null) {
            $cab[] = 'Content-Type: application/x-www-form-urlencoded';
            $corpo = http_build_query($form);
        } elseif ($json !== null) {
            $cab[] = 'Content-Type: application/json';
            $corpo = (string) json_encode($json);
        }

        if ($bearer !== '') {
            $cab[] = 'Authorization: Bearer ' . $bearer;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_HTTPHEADER => $cab,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($corpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }

        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($resp === false) {
            throw new RuntimeException('Sem resposta do Google.');
        }

        $dec = json_decode((string) $resp, true);

        return ['status' => $status, 'json' => is_array($dec) ? $dec : null];
    }

    /** Marca a conexão como expirada e avisa o videomaker uma vez por conexão. */
    private function expirar(array $con): void
    {
        $e = $this->lerEstado();
        $this->gravarEstado(['situacao' => 'expirada', 'email' => $e['email'] ?? ($con['email'] ?? null), 'sincronizado_em' => $e['sincronizado_em'] ?? null,
            'erro' => 'A conexão com o Google caiu. Reconecte.']);

        $id = $this->gravacoes->idDoVideomaker();

        if ($id !== null) {
            // mesmo insert de Gravacoes::avisarPessoa (privado)
            $this->pdo->prepare('INSERT OR IGNORE INTO avisos (chave, grupo, cliente_id, texto, criado_em) VALUES (?, ?, ?, ?, ?)')->execute([
                'google-expirou-' . (string) ($con['conectado_em'] ?? ''),
                'pessoa:' . $id . ':' . $this->gravacoes->nomeDoVideomaker(),
                null,
                'Sua Google Agenda desconectou da Rotina. Reconecte em https://rotina.whatsredirect.pro/gravacoes',
                date(DATE_ATOM),
            ]);
        }
    }

    private function falhar(string $erro): array
    {
        $e = $this->lerEstado();
        $this->gravarEstado(['situacao' => (string) ($e['situacao'] ?? 'desconectado'), 'email' => $e['email'] ?? null, 'sincronizado_em' => $e['sincronizado_em'] ?? null, 'erro' => $erro]);

        return $this->estado();
    }

    private function conexao(): ?array
    {
        $st = $this->pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ?');
        $st->execute([self::CHAVE_CONEXAO]);
        $v = $st->fetchColumn();
        $txt = $v === false ? null : $this->cripto->decifrar((string) $v);
        $j = $txt === null ? null : json_decode($txt, true);

        return is_array($j) && !empty($j['refresh_token']) ? $j : null;
    }

    private function lerEstado(): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ?');
        $st->execute([self::CHAVE_ESTADO]);
        $j = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return is_array($j) ? $j : [];
    }

    private function gravarEstado(array $e): void
    {
        $this->gravar(self::CHAVE_ESTADO, (string) json_encode($e));
    }

    private function gravar(string $chave, string $valor): void
    {
        $this->pdo->prepare('INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON CONFLICT(chave) DO UPDATE SET valor = excluded.valor')->execute([$chave, $valor]);
    }

    private function emailDoIdToken(string $idToken): ?string
    {
        $partes = explode('.', $idToken);

        if (count($partes) < 2) {
            return null;
        }

        $b = base64_decode(strtr($partes[1], '-_', '+/'), false);
        $j = $b === false ? null : json_decode($b, true);
        $email = is_array($j) ? trim((string) ($j['email'] ?? '')) : '';

        return $email === '' ? null : $email;
    }

    /** Só o código de erro do Google (letras, números, _), nunca o corpo da resposta. */
    private function limpo(string $erro): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_]/', '', $erro) ?? '', 0, 40);
    }
}
