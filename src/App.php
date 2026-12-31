<?php

declare(strict_types=1);

require_once __DIR__ . '/Http.php';

final class App
{
    private Nucleo $n;
    /** @var callable(): DateTimeImmutable */
    private $relogio;

    public function __construct(PDO $pdo, ?callable $relogio = null, ?callable $transporteGoogle = null, ?array $cfgGoogle = null)
    {
        $this->n = Nucleo::montar($pdo, $transporteGoogle, $cfgGoogle);
        $this->relogio = $relogio ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now');
    }

    public function handle(Request $r): Response
    {
        $r->sessao->d['csrf'] ??= bin2hex(random_bytes(32));

        try {
            $resp = $this->rotear($r);
        } catch (Throwable $e) {
            error_log('[rotina] ' . $e::class . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
            $resp = str_starts_with($r->caminho, '/api/')
                ? Response::json(['ok' => false, 'message' => 'Erro inesperado. Tente de novo.'], 500)
                : $this->tela($r, null, 'erro', ['titulo' => 'Algo deu errado', 'msg' => 'Erro inesperado. Tente de novo.'], 500);
        }

        $resp->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: https://drive.google.com https://*.googleusercontent.com; frame-src 'self' https://drive.google.com; form-action 'self'; frame-ancestors 'self'; base-uri 'self'",
        ];

        return $resp;
    }

    private function agora(): DateTimeImmutable
    {
        return ($this->relogio)();
    }

    private function rotear(Request $r): Response
    {
        $caminho = $r->caminho === '/' ? '/' : rtrim($r->caminho, '/');
        $api = str_starts_with($caminho, '/api/');

        // MCP dos agentes do OpenClaw: entra pela chave do agente (Bearer), sem sessao nem CSRF
        if ($caminho === '/mcp') {
            return $this->mcp($r);
        }

        // Pesquisa de satisfacao do social: o token de 32 hex no link e a credencial; sem login e sem CSRF de sessao
        if (str_starts_with($caminho, '/pesquisa/')) {
            return $this->pesquisaPublica($r, substr($caminho, strlen('/pesquisa/')));
        }

        // Webhook do ClickUp para o Onboarding (22/12/2026): o token de 32 hex no link e a credencial; sem login e sem CSRF
        if (str_starts_with($caminho, '/webhook/clickup/')) {
            return $this->webhookClickup($r, substr($caminho, strlen('/webhook/clickup/')));
        }

        if ($r->metodo === 'POST' && !$this->csrfOk($r)) {
            return $api ? Response::json(['ok' => false, 'message' => 'Sessão expirada. Recarregue a página.'], 403)
                : $this->erro($r, 403, 'Sessão expirada', 'Recarregue a página e tente de novo.');
        }

        if ($caminho === '/setup') {
            return $this->setup($r);
        }

        if ($this->n->auth->total() === 0) {
            return Response::redirect('/setup');
        }

        if ($caminho === '/login') {
            return $this->login($r);
        }

        $u = $this->usuarioLogado($r);

        if ($u === null) {
            return $api ? Response::json(['ok' => false, 'message' => 'Entre para continuar.'], 401) : Response::redirect('/login');
        }

        if ($caminho === '/logout' && $r->metodo === 'POST') {
            unset($r->sessao->d['uid']);
            $r->sessao->renovar();

            return Response::redirect('/login');
        }

        // As automacoes rodam aqui dentro: a cada requisicao (no maximo 1 vez por minuto) o sistema ve o que esta na hora.
        try {
            $this->n->automacoes->tickSeNecessario($this->agora());
            $this->n->esteira->novoCiclo($this->agora());
            $this->n->esteira->lembretes($this->agora());
            $this->n->sites->sincronizar($this->agora()); // Esteira de Sites: clientes com LP entram em "Confirmar"; fora do plano vão para "Não fazer"
            $this->n->perfilGoogle->sincronizar($this->agora()); // Perfil Google: cliente desligado vai para "Não fazer"
            $this->n->perfilInstagram->sincronizar($this->agora()); // Perfil Instagram: idem
            Clientes::resetAcompanhamento($this->n->pdo, $this->agora());
        } catch (Throwable $e) {
            error_log('[rotina] tick falhou: ' . $e->getMessage());
        }

        // Metas dos gestores: foto da carteira, churn, pedidos, decisões e fechamento do mês. No máximo 1 vez por minuto
        // e num try próprio: uma falha das metas não para o resto do sistema.
        try {
            $this->n->metas->sincronizarSeNecessario($this->agora());
        } catch (Throwable $e) {
            error_log('[rotina] metas falhou: ' . $e->getMessage());
        }

        // abas liberadas na Equipe (pedido do dono 01/12/2026): aba escondida = fora do menu e endereco bloqueado
        $aba = self::abaDoCaminho($caminho);
        $minhas = Auth::abasEfetivas($u);

        // tarefas sao usadas pela Rotina e pela ficha do cliente: liberadas se uma das duas estiver
        // aba Esteira (02/12/2026): abre para quem tem pelo menos uma das duas esteiras
        $bloqueada = $aba === 'tarefas' ? array_intersect(['rotina', 'clientes'], $minhas) === []
            : ($aba === 'esteira' ? array_intersect(['designer', 'video_maker'], $minhas) === [] : ($aba !== null && !in_array($aba, $minhas, true)));

        if ($bloqueada) {
            if (!$api && $caminho === '/' && $minhas !== []) {
                return Response::redirect(Auth::ABAS[$minhas[0]][1]);
            }

            return $api ? Response::json(['ok' => false, 'message' => 'Você não tem acesso a esta aba.'], 403)
                : $this->erro($r, 403, 'Acesso restrito', $minhas === [] ? 'Nenhuma aba liberada para você. Fale com o administrador.' : 'Esta aba não está liberada para você.', $u);
        }

        try {
            return $api ? $this->api($r, $caminho, $u) : $this->paginas($r, $caminho, $u);
        } catch (InvalidArgumentException $e) {
            if ($api) {
                return Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            $this->flash($r, 'erro', $e->getMessage());

            return Response::redirect($this->voltarPara($caminho));
        } catch (AcessoNegado $e) {
            return $api ? Response::json(['ok' => false, 'message' => $e->getMessage()], 403) : $this->erro($r, 403, 'Acesso restrito', $e->getMessage(), $u);
        } catch (RuntimeException $e) {
            return $api ? Response::json(['ok' => false, 'message' => $e->getMessage()], 404) : $this->erro($r, 404, 'Não encontrado', $e->getMessage(), $u);
        }
    }

    /** Formulario publico da pesquisa de satisfacao (GET mostra, POST grava). Token invalido = 404 neutro, sem nome de cliente. */
    private function pesquisaPublica(Request $r, string $token): Response
    {
        $naoValido = fn (): Response => $this->tela($r, null, 'pesquisa-erro', ['titulo' => 'Link inválido', 'msg' => 'Este link não é válido. Peça um novo para a equipe da MJ ADS.'], 404);
        $cabecalhos = ['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer'];
        $pesquisa = preg_match('/^[a-f0-9]{32}$/', $token) === 1 ? $this->n->pesquisas->porToken($token) : null;

        if ($pesquisa === null || !in_array($r->metodo, ['GET', 'POST'], true)) {
            $resp = $naoValido();
            $resp->headers += $cabecalhos;

            return $resp;
        }

        $erro = '';
        $nota = '';
        $falta = '';

        if ($r->metodo === 'POST' && !$pesquisa['respondida']) {
            $nota = (string) ($r->post['nota'] ?? '');
            $falta = (string) ($r->post['falta'] ?? '');

            try {
                if (preg_match('/^(10|[0-9])$/', $nota) !== 1) {
                    throw new InvalidArgumentException('Escolha uma nota de 0 a 10.');
                }

                $this->n->pesquisas->responder($token, (int) $nota, $falta);
                $pesquisa['respondida'] = true;
            } catch (InvalidArgumentException $e) {
                $erro = $e->getMessage();
            }
        }

        $resp = $this->tela($r, null, 'pesquisa', ['pesquisa' => $pesquisa, 'erro' => $erro, 'nota' => $nota, 'falta' => $falta], $erro !== '' ? 422 : 200);
        $resp->headers += $cabecalhos;

        return $resp;
    }

    /** Endereco MCP (JSON-RPC por HTTP). Resposta em JSON; GET nao abre fluxo (405). */
    private function webhookClickup(Request $r, string $token): Response
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token) || !$this->n->onboarding->webhookValido($token)) {
            return Response::json(['ok' => false, 'message' => 'Link inválido.'], 404);
        }

        if ($r->metodo !== 'POST') {
            return Response::json(['ok' => true, 'message' => 'Link do webhook da Rotina ativo. O ClickUp envia por POST.']);
        }

        $tarefa = $r->post === [] ? null : $this->n->importacao->tarefaDoWebhook($r->post);

        if ($tarefa === null) {
            return Response::json(['ok' => false, 'message' => 'Não veio o nome do cliente (tarefa do ClickUp).'], 400);
        }

        try {
            return Response::json(['ok' => true] + $this->n->onboarding->doClickup($tarefa, $this->n->importacao));
        } catch (InvalidArgumentException $e) {
            return Response::json(['ok' => false, 'message' => $e->getMessage()], 400);
        }
    }

    private function mcp(Request $r): Response
    {
        if ($r->metodo !== 'POST') {
            return new Response(405, ['Allow' => 'POST', 'Content-Type' => 'application/json; charset=utf-8'], (string) json_encode(Mcp::erroRpc(null, -32000, 'Use POST.')));
        }

        $agente = $this->n->mcp->autenticar($r->header('authorization'));

        if ($agente === null) {
            return new Response(401, ['WWW-Authenticate' => 'Bearer realm="rotina"', 'Content-Type' => 'application/json; charset=utf-8'], (string) json_encode(Mcp::erroRpc(null, -32001, $r->header('authorization') === '' ? 'Falta a chave do agente (Authorization: Bearer).' : 'Chave do agente inválida ou revogada.'), JSON_UNESCAPED_UNICODE));
        }

        $corpo = $r->post;

        if ($corpo === []) {
            return Response::json(Mcp::erroRpc(null, -32700, 'JSON inválido.'), 400);
        }

        $lote = array_is_list($corpo);
        $respostas = [];

        foreach ($lote ? $corpo : [$corpo] as $msg) {
            $resp = $this->n->mcp->mensagem($msg, $agente);

            if ($resp !== null) {
                $respostas[] = $resp;
            }
        }

        if ($respostas === []) {
            return new Response(202, [], '');
        }

        return Response::json($lote ? $respostas : $respostas[0]);
    }

    private function voltarPara(string $caminho): string
    {
        if (preg_match('#^/(clientes/\d+|clientes|equipe|conta|integracoes)#', $caminho, $m)) {
            return '/' . $m[1];
        }

        return '/';
    }

    // ---------- autenticacao ----------

    private function setup(Request $r): Response
    {
        if ($this->n->auth->total() > 0) {
            return $r->metodo === 'POST' ? $this->erro($r, 403, 'Cadastro inicial encerrado', 'Já existe um administrador. Entre com a sua conta.') : Response::redirect('/login');
        }

        if ($r->metodo === 'POST') {
            try {
                $id = $this->n->auth->criar((string) ($r->post['nome'] ?? ''), (string) ($r->post['email'] ?? ''), (string) ($r->post['senha'] ?? ''), 'admin');
                $r->sessao->d['uid'] = $id;
                $r->sessao->renovar();

                return Response::redirect('/');
            } catch (InvalidArgumentException $e) {
                return $this->tela($r, null, 'setup', ['erro' => $e->getMessage(), 'valores' => $r->post], 422);
            }
        }

        return $this->tela($r, null, 'setup', ['erro' => '', 'valores' => []]);
    }

    private function login(Request $r): Response
    {
        if ($this->usuarioLogado($r) !== null) {
            return Response::redirect('/');
        }

        if ($r->metodo === 'POST') {
            $email = (string) ($r->post['email'] ?? '');

            if ($this->n->auth->bloqueado($email, $r->ip)) {
                return $this->tela($r, null, 'login', ['erro' => 'Muitas tentativas. Aguarde alguns minutos e tente de novo.', 'email' => $email], 429);
            }

            $u = $this->n->auth->autenticar($email, (string) ($r->post['senha'] ?? ''), $r->ip);

            if ($u === null) {
                return $this->tela($r, null, 'login', ['erro' => 'Login ou senha incorretos.', 'email' => $email]);
            }

            $r->sessao->d['uid'] = (int) $u['id'];
            $r->sessao->renovar();

            return Response::redirect('/');
        }

        return $this->tela($r, null, 'login', ['erro' => '', 'email' => '']);
    }

    private function usuarioLogado(Request $r): ?array
    {
        $uid = (int) ($r->sessao->d['uid'] ?? 0);
        $u = $uid > 0 ? $this->n->auth->buscar($uid) : null;
        if ($u === null || (int) $u['ativo'] !== 1) {
            return null;
        }
        // Minhas metas só abre para gestor com pelo menos 1 cliente (social e videomaker também são papel gestor)
        $st = $this->n->pdo->prepare('SELECT EXISTS (SELECT 1 FROM clientes WHERE gestor_id = ?)');
        $st->execute([(int) $u['id']]);
        $u['tem_clientes'] = (bool) $st->fetchColumn();

        return $u;
    }

    private function csrfOk(Request $r): bool
    {
        $enviado = (string) ($r->post['csrf'] ?? $r->header('x-csrf-token'));
        $enviado = $enviado !== '' ? $enviado : $r->header('x-csrf-token');

        return $enviado !== '' && hash_equals((string) $r->sessao->d['csrf'], $enviado);
    }

    // ---------- paginas ----------

    private function paginas(Request $r, string $caminho, array $u): Response
    {
        $admin = $u['papel'] === 'admin';

        if ($caminho === '/' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'rotina', ['gestores' => $admin ? array_values(array_filter($this->gestores(), static fn (array $x): bool => in_array('rotina', Auth::abasDe($x), true))) : [], 'hoje' => $this->agora()]);
        }

        if ($caminho === '/tarefas' && $r->metodo === 'GET') {
            return Response::redirect('/#tarefas');
        }

        // aba Onboarding (02/12/2026): Agendar Onboarding -> Agendado -> Feito
        if ($caminho === '/onboarding' && $r->metodo === 'GET') {
            // cartao de onboarding (16/12/2026): ?cartao=<id> abre o cartao direto (link que o Diretor manda)
            return $this->tela($r, $u, 'onboarding', ['quadro' => $this->n->onboarding->quadro($u, $this->agora()), 'abrir' => (int) ($r->query['cartao'] ?? 0),
                'planos' => $this->n->clientes->entregaveis(), 'gestores' => $u['papel'] === 'admin' ? array_values(array_filter($this->gestores(), static fn (array $x): bool => in_array($x['papel'], ['gestor', 'admin'], true))) : []]);
        }

        // aba Esteira (02/12/2026): as duas esteiras numa aba so, com Social Media | Video Maker dentro
        if ($caminho === '/designer' || $caminho === '/video-maker') {
            return Response::redirect('/esteira?tipo=' . ($caminho === '/designer' ? 'social' : 'video'));
        }

        if ($caminho === '/esteira' && $r->metodo === 'GET') {
            $minhas = Auth::abasDe($u);
            $tipos = array_values(array_filter(['social', 'video'], static fn (string $t): bool => in_array(Esteira::ABA[$t], $minhas, true)));
            $tipo = in_array($r->query['tipo'] ?? '', $tipos, true) ? (string) $r->query['tipo'] : $tipos[0];

            return $this->tela($r, $u, 'esteira', ['tipo' => $tipo, 'tipos' => $tipos, 'colunas' => $this->n->esteira->colunas($tipo), 'pessoas' => $this->n->esteira->pessoas($tipo),
                'faltando' => $u['papel'] === 'admin' ? $this->n->esteira->faltando($tipo) : [], 'hoje' => $this->agora(),
                'avisos' => $u['papel'] === 'admin' && $tipo === 'video' ? $this->n->esteira->avisos() : [], 'modelos' => $this->n->esteira->modelos(),
                'podeAdicionar' => $tipo === 'social' && $this->n->esteira->podeAdicionar($u, 'social')]);
        }

        // Análise do dia (escritório, 04/12/2026): a tela é montada pelo analise.js a partir de /api/analise
        if ($caminho === '/analise' && $r->metodo === 'GET') {
            $this->analiseGestor($r, $u);

            return $this->tela($r, $u, 'analise', ['hoje' => $this->agora()->format('Y-m-d')]);
        }

        // Minha semana (11/12/2026): o gestor monta a carteira por dia; a tela é montada pelo semana.js a partir de /api/semana
        if ($caminho === '/semana' && $r->metodo === 'GET') {
            $this->semanaGestor($r, $u);

            return $this->tela($r, $u, 'semana');
        }

        // Minhas metas (14/12/2026): casca; o metas.js desenha a partir de /api/metas. Desligada, só o admin abre.
        if ($caminho === '/metas' && $r->metodo === 'GET') {
            if ($this->metasEscondida($u)) {
                return Response::redirect('/');
            }
            $participantes = $u['papel'] === 'admin' ? $this->n->metas->participantesDoMes($this->agora()) : [];

            return $this->tela($r, $u, 'metas', ['participantes' => $participantes]);
        }

        // Esteira de Sites (site automático, 09/12/2026): a tela é montada pelo sites.js a partir de /api/sites
        if ($caminho === '/sites' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'sites', ['hoje' => $this->agora()->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d')]);
        }

        // Perfil da Empresa no Google (15/12/2026): a tela é montada pelo google.js a partir de /api/google
        if ($caminho === '/google' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'google', ['hoje' => $this->agora()->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d')]);
        }

        // Perfil do Instagram (21/12/2026): mesma tela (google.js), a partir de /api/instagram
        if ($caminho === '/instagram' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'instagram', ['hoje' => $this->agora()->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d')]);
        }

        // Gravações com o videomaker (09/12/2026): a tela é montada pelo gravacoes.js a partir de /api/gravacoes
        if ($caminho === '/gravacoes' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'gravacoes', ['hoje' => $this->agora()->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d')]);
        }
        // Conexão do videomaker com o Google Agenda (OAuth): ida e volta ficam na aba Gravações
        if ($caminho === '/google/conectar' && $r->metodo === 'GET') {
            if (!$this->n->gravacoes->ehVideomaker($u)) {
                throw new AcessoNegado('Só o videomaker conecta a agenda.');
            }

            if (!$this->n->agendaGoogle->configurado()) {
                return Response::redirect('/gravacoes?google=erro');
            }

            $state = bin2hex(random_bytes(16));
            $r->sessao->d['google_state'] = $state;

            return Response::redirect($this->n->agendaGoogle->urlAutorizacao($state));
        }

        if ($caminho === '/google/retorno' && $r->metodo === 'GET') {
            $esperado = (string) ($r->sessao->d['google_state'] ?? '');
            $recebido = is_string($r->query['state'] ?? null) ? $r->query['state'] : '';

            if ($esperado === '' || !hash_equals($esperado, $recebido)) {
                return $this->erro($r, 400, 'Conexão com o Google', 'Pedido de conexão inválido. Volte para Gravações e tente de novo.', $u);
            }

            unset($r->sessao->d['google_state']); // o state vale uma vez só, mesmo que a conexão falhe

            if (isset($r->query['error']) && $r->query['error'] !== '') {
                return Response::redirect('/gravacoes?google=cancelado');
            }

            try {
                $estado = $this->n->agendaGoogle->conectar($u, is_string($r->query['code'] ?? null) ? $r->query['code'] : '', $this->agora());
            } catch (Throwable) {
                return Response::redirect('/gravacoes?google=erro');
            }

            return Response::redirect('/gravacoes?google=' . (($estado['situacao'] ?? '') === 'conectado' ? 'conectado' : 'erro'));
        }
        // Visao geral (pedido do dono 01/12/2026): quem ve e decidido pelas abas da Equipe
        if ($caminho === '/visao-geral' && $r->metodo === 'GET') {
            return $this->visaoGeral($r, $u);
        }

        if ($caminho === '/automacoes' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'automacoes', ['contas' => $u['papel'] === 'admin' ? $this->gestores() : []]);
        }

        if ($caminho === '/clientes') {
            if ($r->metodo === 'POST') {
                $id = $this->n->clientes->criar($u, $this->dadosCliente($r->post));
                $this->flash($r, 'ok', 'Cliente criado.');

                return Response::redirect('/clientes/' . $id);
            }

            return $this->tela($r, $u, 'clientes', ['lista' => $this->n->clientes->listar($u), 'gestores' => $admin ? $this->gestores() : [], 'nomes' => array_column($this->n->auth->listar(), 'nome', 'id'), 'situacoes' => $this->n->clientes->situacoes(), 'vistaSalva' => $this->n->clientes->visualizacao($u)]);
        }

        // editar ou excluir uma nota da ficha (pedido do dono, 24/11/2026)
        if ($r->metodo === 'POST' && preg_match('#^/clientes/(\d+)/notas/(\d+)(/excluir)?$#', $caminho, $m)) {
            if (($m[3] ?? '') !== '') {
                $this->n->clientes->notaExcluir($u, (int) $m[1], (int) $m[2]);
                $this->flash($r, 'ok', 'Nota excluída.');
            } else {
                $this->n->clientes->notaEditar($u, (int) $m[1], (int) $m[2], (string) ($r->post['texto'] ?? ''));
                $this->flash($r, 'ok', 'Nota atualizada.');
            }

            return Response::redirect('/clientes/' . (int) $m[1]);
        }

        // botao "Onboarding feito" (mapa do dono, 02/12/2026): cria as tarefas do inicio para o gestor, a depender do entregavel
        if ($r->metodo === 'POST' && preg_match('#^/clientes/(\d+)/onboarding$#', $caminho, $m)) {
            $criadas = $this->n->onboarding->concluir($u, (int) $m[1], $this->agora());
            $this->flash($r, 'ok', 'Onboarding feito: ' . count($criadas) . ' tarefa(s) criada(s) na rotina do gestor.');

            return Response::redirect('/clientes/' . (int) $m[1]);
        }

        if (preg_match('#^/clientes/(\d+)(?:/(excluir|notas|tarefas)|/tarefas/(\d+)/(excluir))?$#', $caminho, $m)) {
            $id = (int) $m[1];
            $acao = ($m[4] ?? '') !== '' ? 'tarefa-excluir' : ($m[2] ?? '');

            if ($r->metodo === 'POST') {
                if ($acao === 'tarefas') {
                    // tarefa avulsa do cliente, criada pela ficha (lista Geral, responsavel = quem criou)
                    $this->n->clientes->buscar($u, $id);
                    $prazo = (string) ($r->post['prazo'] ?? '');

                    // pedido do dono (23/11/2026): o prazo nao pode ser um dia que ja passou
                    if ($prazo !== '' && $prazo < $this->agora()->format('Y-m-d')) {
                        throw new InvalidArgumentException('O prazo não pode ser um dia que já passou.');
                    }

                    $this->n->tarefas->criar($u, ['titulo' => (string) ($r->post['titulo'] ?? ''), 'prazo' => $prazo, 'lista_id' => 2, 'cliente_id' => $id]);
                    $this->flash($r, 'ok', 'Tarefa adicionada.');

                    return Response::redirect('/clientes/' . $id);
                }

                if ($acao === 'tarefa-excluir') {
                    $tarefa = $this->n->tarefas->obter($u, (int) $m[3]);

                    if ((int) $tarefa['cliente_id'] !== $id) {
                        throw new RuntimeException('Tarefa não encontrada neste cliente.');
                    }

                    $this->n->tarefas->excluir($u, (int) $m[3]);
                    $this->flash($r, 'ok', 'Tarefa excluída.');

                    return Response::redirect('/clientes/' . $id);
                }

                if ($acao === 'excluir') {
                    $this->n->clientes->excluir($u, $id);
                    $this->flash($r, 'ok', 'Cliente excluído.');

                    return Response::redirect('/clientes');
                }

                if ($acao === 'notas') {
                    // cliente ligado ao ClickUp: a nota tambem vira comentario da tarefa la
                    $envio = $this->n->importacao->enviarNota($u, $id, (string) ($r->post['texto'] ?? ''));

                    if ($envio['erro'] !== null) {
                        $this->flash($r, 'erro', 'Nota salva aqui, mas não foi enviada ao ClickUp: ' . $envio['erro']);
                    } else {
                        $this->flash($r, 'ok', $envio['clickup'] ? 'Nota adicionada e enviada ao ClickUp.' : 'Nota adicionada.');
                    }
                } else {
                    $this->n->clientes->atualizar($u, $id, $this->dadosCliente($r->post));
                    $this->flash($r, 'ok', 'Cliente atualizado.');
                }

                return Response::redirect('/clientes/' . $id);
            }

            $this->n->clientes->buscar($u, $id); // confere o acesso antes de mexer
            $this->n->importacao->preencherGuardados($id); // campos vazios da ficha com os dados do ClickUp ja guardados
            $cliente = $this->n->clientes->buscar($u, $id);
            $this->n->importacao->sincronizarSeNecessario($cliente); // comentarios novos do ClickUp viram notas

            return $this->tela($r, $u, 'cliente', [
                'cliente' => $cliente,
                'notas' => $this->n->clientes->notas($u, $id),
                'tarefas' => $this->n->tarefas->listar($u, ['cliente_id' => $id], 100),
                'gestor' => $this->n->auth->buscar((int) $cliente['gestor_id'])['nome'] ?? 'Sem responsável',
                'gestores' => $this->gestores(),
                'hoje' => $this->agora()->format('Y-m-d'),
                'entregaveis' => $this->n->clientes->entregaveis(),
                'situacoes' => $this->n->clientes->situacoes(),
                'contasPlataformas' => $this->n->plataformas->contas(),
                'onboarding' => $this->n->onboarding->estado($id),
            ]);
        }

        // ---- aba Agentes (27/11/2026): lista, novo pedido, detalhe e as acoes de quem pediu
        if ($caminho === '/agentes' && $r->metodo === 'GET') {
            // organizador de demandas por setor (pedido do dono 09/12/2026); "agente" (links antigos) vira o setor
            $f = array_map('strval', array_intersect_key($r->query, array_flip(['setor', 'agente', 'busca', 'atrasados', 'urgentes', 'por', 'ver'])));
            $f['setor'] ??= $f['agente'] ?? '';

            return $this->tela($r, $u, 'agentes', ['org' => $this->n->pedidos->organizador($u, $f, $this->agora()), 'filtros' => $f, 'esquema' => $this->n->pedidos->esquema()]);
        }

        if ($caminho === '/agentes/novo' && $r->metodo === 'GET') {
            return $this->tela($r, $u, 'agentes-novo', ['clienteInicial' => (int) ($r->query['cliente'] ?? 0), 'agenteInicial' => (string) ($r->query['agente'] ?? '')]);
        }

        if (preg_match('#^/agentes/(\d+)(?:/(responder|aprovar|ajuste|cancelar|comentar))?$#', $caminho, $m)) {
            $id = (int) $m[1];

            if ($r->metodo === 'POST') {
                $texto = (string) ($r->post['texto'] ?? '');
                $acao = $m[2] ?? '';

                if ($acao === 'responder') {
                    $this->n->pedidos->responder($u, $id, $texto);
                    $this->flash($r, 'ok', 'Resposta enviada ao agente.');
                } elseif ($acao === 'comentar') {
                    $this->n->pedidos->comentar($u, $id, $texto);
                    $this->flash($r, 'ok', 'Comentário adicionado.');
                } elseif (in_array($acao, ['aprovar', 'ajuste', 'cancelar'], true)) {
                    $this->n->pedidos->decidir($u, $id, $acao, $texto);
                    $this->flash($r, 'ok', ['aprovar' => 'Pedido aprovado.', 'ajuste' => 'Ajuste pedido ao agente.', 'cancelar' => 'Pedido cancelado.'][$acao]);
                }

                // aprovar / pedir ajuste direto no cartao do organizador: volta para a mesma tela
                $volta = (string) ($r->post['volta'] ?? '');

                return Response::redirect(preg_match('~^/agentes(\?[^\s#]*)?$~', $volta) ? $volta : '/agentes/' . $id);
            }

            return $this->tela($r, $u, 'agentes-pedido', ['pedido' => $this->n->pedidos->obter($u, $id), 'esquema' => $this->n->pedidos->esquema()]);
        }

        // "Importar" virou "Integracoes" (19/11/2026); os enderecos antigos /importar continuam funcionando
        if ($caminho === '/importar' && $r->metodo === 'GET') {
            return Response::redirect('/integracoes' . (isset($r->query['listas']) ? '?listas=1' : ''));
        }

        if (preg_match('#^/(?:integracoes|importar)(/.*)?$#', $caminho, $m)) {
            // quem tem a aba (liberada na Equipe) usa a aba inteira, como administrador (pedido do dono 01/12/2026)
            return $this->importar($r, '/integracoes' . ($m[1] ?? ''), ['papel' => 'admin'] + $u);
        }

        if ($caminho === '/conta') {
            return $this->tela($r, $u, 'conta');
        }

        if ($caminho === '/conta/senha' && $r->metodo === 'POST') {
            $atual = $this->n->pdo->prepare('SELECT senha_hash FROM usuarios WHERE id = ?');
            $atual->execute([$u['id']]);

            if (!password_verify((string) ($r->post['atual'] ?? ''), (string) $atual->fetchColumn())) {
                throw new InvalidArgumentException('A senha atual não confere.');
            }

            $this->n->auth->trocarSenha((int) $u['id'], (string) ($r->post['nova'] ?? ''));
            $this->flash($r, 'ok', 'Senha alterada.');

            return Response::redirect('/conta');
        }

        if ($caminho === '/equipe' || str_starts_with($caminho, '/equipe/')) {
            // quem tem a aba (liberada na Equipe) gerencia a equipe como administrador (pedido do dono 01/12/2026)
            return $this->equipe($r, $caminho, ['papel' => 'admin'] + $u);
        }

        return $this->erro($r, 404, 'Página não encontrada', 'Esse endereço não existe.', $u);
    }

    /** A aba de cada endereco (null = sempre liberado, como Conta, Integracoes e Equipe, que tem regra propria). */
    private static function abaDoCaminho(string $c): ?string
    {
        return match (true) {
            $c === '/' || $c === '/tarefas' || str_starts_with($c, '/api/rotina') => 'rotina',
            $c === '/semana' || $c === '/api/semana' || str_starts_with($c, '/api/semana/') => 'rotina', // Minha semana
            str_starts_with($c, '/api/tarefas') || str_starts_with($c, '/api/itens') || str_starts_with($c, '/api/repeticoes') => 'tarefas',
            str_starts_with($c, '/clientes') || str_starts_with($c, '/api/clientes') || str_starts_with($c, '/api/situacoes') || str_starts_with($c, '/api/entregaveis') || str_starts_with($c, '/api/plataformas') => 'clientes',
            str_starts_with($c, '/agentes') || str_starts_with($c, '/api/pedidos') || str_starts_with($c, '/api/agentes') => 'agentes',
            str_starts_with($c, '/automacoes') || str_starts_with($c, '/api/automacoes') => 'automacoes',
            $c === '/visao-geral' => 'visao_geral',
            str_starts_with($c, '/api/esteira/social') => 'designer',
            str_starts_with($c, '/api/esteira/video') => 'video_maker',
            $c === '/esteira' || $c === '/designer' || $c === '/video-maker' => 'esteira',
            $c === '/onboarding' || str_starts_with($c, '/api/onboarding') => 'onboarding',
            str_starts_with($c, '/integracoes') || str_starts_with($c, '/importar') => 'integracoes',
            $c === '/equipe' || str_starts_with($c, '/equipe/') => 'equipe',
            $c === '/analise' || str_starts_with($c, '/api/analise') => 'analise', // Análise do dia
            $c === '/gravacoes' || str_starts_with($c, '/api/gravacoes') || str_starts_with($c, '/google/') || $c === '/api/google/desconectar' => 'gravacoes', // Gravações com o videomaker (e a conexão com o Google Agenda)
            $c === '/sites' || str_starts_with($c, '/api/sites') => 'sites', // Esteira de Sites
            $c === '/google' || str_starts_with($c, '/api/google') => 'google', // Perfil da Empresa no Google
            $c === '/instagram' || str_starts_with($c, '/api/instagram') => 'instagram', // Perfil do Instagram
            $c === '/metas' || str_starts_with($c, '/api/metas') => 'metas', // Metas dos gestores
            default => null,
        };
    }

    /** Endereco publico do sistema (atras do proxy do Easypanel vem em https). */
    private function base(Request $r): string
    {
        $host = $r->header('host');

        return ($r->header('x-forwarded-proto') ?: (preg_match('/^(localhost|127\.)/', $host) ? 'http' : 'https')) . '://' . $host;
    }

    /** Meta e Google Ads (pedido do dono 30/11/2026): segredos, autorizacao do Google, MCCs e "Atualizar contas". So admin. */
    private function plataformas(Request $r, string $caminho, array $u): ?Response
    {
        $pl = $this->n->plataformas;
        $retorno = $this->base($r) . '/integracoes/google/retorno';
        $voltar = static fn (string $ancora): Response => Response::redirect('/integracoes#' . $ancora);

        if ($r->metodo === 'GET' && $caminho === '/integracoes/google/retorno') {
            $estado = (string) ($r->sessao->d['google_estado'] ?? '');
            unset($r->sessao->d['google_estado']);

            if (isset($r->query['error'])) {
                $this->flash($r, 'erro', 'A autorização no Google foi cancelada.');
            } elseif ($estado === '' || !hash_equals($estado, (string) ($r->query['state'] ?? ''))) {
                $this->flash($r, 'erro', 'Autorização expirada. Clique em "Autorizar no Google" de novo.');
            } else {
                $pl->concluirAutorizacao($u, (string) ($r->query['code'] ?? ''), $retorno);

                // com o developer token ja guardado, as MCCs sincronizam sozinhas logo apos autorizar
                if ($pl->estado()['google']['dev_token']) {
                    try {
                        $e = $pl->sincronizarMccs($u);
                        $this->flash($r, 'ok', 'Google Ads autorizado: ' . count($e['google']['mccs']) . ' MCC(s) e ' . $e['google']['contas'] . ' conta(s).');
                    } catch (InvalidArgumentException | RuntimeException $ex) {
                        $this->flash($r, 'erro', 'Autorizado, mas a sincronização das MCCs falhou: ' . $ex->getMessage());
                    }
                } else {
                    $this->flash($r, 'ok', 'Google Ads autorizado. Agora cole o developer token para sincronizar as MCCs.');
                }
            }

            return $voltar('google');
        }

        // link comum (GET): a CSP form-action bloquearia o redirecionamento de um formulario para o Google
        if ($r->metodo === 'GET' && $caminho === '/integracoes/google/autorizar') {
            $r->sessao->d['google_estado'] = bin2hex(random_bytes(16));

            return Response::redirect($pl->urlAutorizacao($u, $retorno, $r->sessao->d['google_estado']));
        }

        if ($r->metodo !== 'POST') {
            return null;
        }

        $p = $r->post;

        switch ($caminho) {
            case '/integracoes/meta/token':
                $e = $pl->salvarMeta($u, (string) ($p['token'] ?? ''));
                $this->flash($r, $e['erros'] === [] ? 'ok' : 'erro', $e['erros'] === [] ? 'Meta conectado: ' . $e['meta']['contas'] . ' conta(s) e ' . $e['meta']['paginas'] . ' página(s).' : implode(' ', $e['erros']));

                return $voltar('meta');
            case '/integracoes/meta/remover':
                $pl->removerMeta($u);
                $this->flash($r, 'ok', 'Meta desconectado.');

                return $voltar('meta');
            case '/integracoes/google/app':
                $pl->salvarGoogleApp($u, (string) ($p['client_id'] ?? ''), (string) ($p['client_secret'] ?? ''));
                $this->flash($r, 'ok', 'App do Google salvo. Agora clique em "Autorizar no Google".');

                return $voltar('google');
            case '/integracoes/google/mcc':
                $pl->salvarMcc($u, (string) ($p['mcc'] ?? ''), (string) ($p['dev_token'] ?? ''), (string) ($p['nome'] ?? ''));
                $e = $pl->atualizar($u);
                $this->flash($r, $e['erros'] === [] ? 'ok' : 'erro', $e['erros'] === [] ? 'MCC salva: ' . $e['google']['contas'] . ' conta(s) do Google Ads.' : implode(' ', $e['erros']));

                return $voltar('google');
            case '/integracoes/google/sincronizar':
                $e = $pl->sincronizarMccs($u, (string) ($p['dev_token'] ?? ''));
                $this->flash($r, $e['erros'] === [] ? 'ok' : 'erro', $e['erros'] === [] ? count($e['google']['mccs']) . ' MCC(s) sincronizada(s): ' . $e['google']['contas'] . ' conta(s) do Google Ads.' : implode(' ', $e['erros']));

                return $voltar('google');
            case '/integracoes/google/mcc/remover':
                $pl->removerMcc($u, (string) ($p['mcc'] ?? ''));
                $this->flash($r, 'ok', 'MCC removida.');

                return $voltar('google');
            case '/integracoes/google/remover':
                $pl->removerGoogle($u);
                $this->flash($r, 'ok', 'Google Ads desconectado.');

                return $voltar('google');
            case '/integracoes/plataformas/atualizar':
                $e = $pl->atualizar($u);
                $this->flash($r, $e['erros'] === [] ? 'ok' : 'erro', $e['erros'] === [] ? 'Contas atualizadas.' : implode(' ', $e['erros']));

                return Response::redirect('/integracoes');
        }

        return null;
    }

    private function importar(Request $r, string $caminho, array $u): Response
    {
        $imp = $this->n->importacao;

        // chave de cada agente para copiar e colar no OpenClaw (pedido do dono 02/12/2026); so admin (a aba ja e so dele)
        if ($r->metodo === 'GET' && preg_match('#^/integracoes/agentes/([a-z_]+)/ver$#', $caminho, $m)) {
            if ($u['papel'] !== 'admin') {
                throw new AcessoNegado('Só o administrador vê as chaves.');
            }

            $chave = $this->n->mcp->lerChave($m[1]);

            return Response::json($chave === null ? ['ok' => false, 'message' => 'Esse agente está sem chave: clique em "Gerar chave".'] : ['ok' => true, 'chave' => $chave], $chave === null ? 404 : 200);
        }

        if (preg_match('#^/integracoes/(meta|google|plataformas)/#', $caminho) && ($resp = $this->plataformas($r, $caminho, $u)) !== null) {
            return $resp;
        }

        if ($r->metodo === 'POST') {
            if ($caminho === '/integracoes/token' || $caminho === '/integracoes/remover') {
                if ($u['papel'] !== 'admin') {
                    throw new AcessoNegado('Só o administrador conecta o ClickUp.');
                }

                if ($caminho === '/integracoes/token') {
                    $imp->salvarToken((string) ($r->post['token'] ?? ''));
                    $this->flash($r, 'ok', 'ClickUp conectado. Agora escolha a lista.');

                    return Response::redirect('/integracoes?listas=1'); // ja busca as listas: o bloco segue aberto no passo 2
                } else {
                    $imp->removerToken();
                    $this->flash($r, 'ok', 'ClickUp desconectado.');
                }

                return Response::redirect('/integracoes');
            }

            if ($caminho === '/integracoes/distribuir') {
                if ($u['papel'] !== 'admin') {
                    throw new AcessoNegado('Só o administrador distribui os clientes.');
                }

                $mudaram = $imp->distribuirPorStatus($u);
                $imp->preencherGuardados();
                $this->flash($r, 'ok', $mudaram . ' cliente(s) passaram para o gestor do status no ClickUp.');

                return Response::redirect('/integracoes#clickup');
            }

            if ($caminho === '/integracoes/vasculhar') {
                @set_time_limit(90);
                $imp->vasculhar($u, ($r->post['recomecar'] ?? '') === '1');

                return Response::redirect('/integracoes#vasculha');
            }

            if ($caminho === '/integracoes/dias-faltam') {
                $n = $this->n->clientes->distribuirDiasQueFaltam($u);
                $this->flash($r, 'ok', $n . ' cliente(s) ganharam dia, nos dias mais vazios de cada gestor.');

                return Response::redirect('/integracoes?dias=1#dias-faltam');
            }

            if ($caminho === '/integracoes/dias') {
                $mudaram = $imp->aplicarDiasDasRotinas($u, $this->agora());
                $this->flash($r, 'ok', $mudaram . ' cliente(s) ficaram com os dias e o gestor das Rotinas do ClickUp.');

                return Response::redirect('/integracoes?dias=1#clickup');
            }

            if ($caminho === '/integracoes/preencher') {
                if ($u['papel'] !== 'admin') {
                    throw new AcessoNegado('Só o administrador preenche as fichas.');
                }

                $this->flash($r, 'ok', $imp->preencherGuardados() . ' campo(s) das fichas preenchido(s) com os dados do ClickUp.');

                return Response::redirect('/integracoes#clickup');
            }

            if ($caminho === '/integracoes/limpar-teste') {
                $total = $imp->limparClientesDeTeste($u, $this->n);
                $this->flash($r, 'ok', $total . ' cliente(s) de teste removido(s). Ficaram só os do ClickUp.');

                return Response::redirect('/integracoes');
            }

            if ($caminho === '/integracoes/executar') {
                $res = $imp->importar($u, (string) ($r->post['lista_id'] ?? ''), ['gestor_id' => $r->post['gestor_id'] ?? null]);
                $this->flash($r, 'ok', 'Importação concluída: ' . $res['criados'] . ' cliente(s) novo(s), ' . $res['atualizados'] . ' atualizado(s), ' . $res['notas'] . ' nota(s) e ' . $res['preenchidos'] . ' campo(s) da ficha preenchido(s) com os dados do ClickUp.');

                return Response::redirect('/integracoes');
            }

            // chave de cada agente do OpenClaw (MCP): a chave aparece uma vez so, na proxima tela
            if (preg_match('#^/integracoes/agentes/([a-z_]+)/(chave|revogar)$#', $caminho, $m)) {
                if ($m[2] === 'chave') {
                    $r->sessao->d['chave_agente'] = ['agente' => $m[1], 'chave' => $this->n->mcp->gerarChave($u, $m[1])];
                } else {
                    $this->n->mcp->revogar($u, $m[1]);
                    $this->flash($r, 'ok', 'Chave revogada: o agente perdeu o acesso.');
                }

                return Response::redirect('/integracoes#openclaw');
            }

            throw new RuntimeException('Esse endereço não existe.');
        }

        $chaveNova = $r->sessao->d['chave_agente'] ?? null;
        unset($r->sessao->d['chave_agente']);
        $listas = [];
        $erro = '';

        // dias da rotina pelas automacoes do ClickUp: so quando o admin pede (le todas as listas "Rotina ...")
        $diasRotina = null;

        if ($u['papel'] === 'admin' && $imp->temToken() && ($r->query['dias'] ?? '') === '1') {
            try {
                $diasRotina = $imp->diasDasRotinas($this->agora());
            } catch (RuntimeException $e) {
                $erro = $e->getMessage();
            }
        }


        if ($imp->temToken() && ($r->query['listas'] ?? '') === '1') {
            try {
                $listas = $imp->listas();
            } catch (RuntimeException $e) {
                $erro = $e->getMessage();
            }
        }

        return $this->tela($r, $u, 'integracoes', ['conectado' => $imp->temToken(), 'listas' => $listas, 'erro' => $erro, 'gestores' => $u['papel'] === 'admin' ? $this->gestores() : [],
            'importou' => $imp->jaImportou(), 'diasRotina' => $diasRotina, 'vasculha' => $u['papel'] === 'admin' ? $imp->vasculhaEstado() : null, 'incompletas' => $u['papel'] === 'admin' && $imp->temToken() ? $imp->fichasIncompletas() : 0, 'nomesEquipe' => array_column($this->n->auth->listar(), 'nome', 'id'), 'plataformas' => $u['papel'] === 'admin' ? $this->n->plataformas->estado() : null, 'retornoGoogle' => $this->base($r) . '/integracoes/google/retorno', 'deTeste' => $u['papel'] === 'admin' && $imp->jaImportou() ? $imp->clientesForaDoClickup() : [],
            'divisao' => $u['papel'] === 'admin' && $imp->jaImportou() ? $imp->previaDistribuicao() : null, 'diasFaltam' => $diasRotina !== null ? $this->n->clientes->previaDiasQueFaltam() : null, 'agentesMcp' => $u['papel'] === 'admin' ? $this->n->mcp->chaves() : [], 'chaveNova' => $chaveNova, 'personagens' => Pedidos::PERSONAGENS]);
    }

    private function equipe(Request $r, string $caminho, array $u): Response
    {
        if ($caminho === '/equipe' && $r->metodo === 'POST') {
            // nivel: Gestor, Administrador, um nivel criado ("n:<id>") ou um nivel novo criado agora ("novo"), pedido do dono 02/12/2026
            $escolha = (string) ($r->post['papel'] ?? 'gestor');
            $nivel = null;

            if ($escolha === 'novo') {
                $nivel = $this->n->auth->criarNivel((string) ($r->post['nivel_nome'] ?? ''), (array) ($r->post['nivel_abas'] ?? []));
            } elseif (str_starts_with($escolha, 'n:')) {
                $nivel = substr($escolha, 2);
            }

            $novoId = $this->n->auth->criar((string) ($r->post['nome'] ?? ''), (string) ($r->post['email'] ?? ''), (string) ($r->post['senha'] ?? ''), $escolha === 'admin' ? 'admin' : 'gestor');

            if ($nivel !== null) {
                $this->n->auth->definirNivel($novoId, $nivel);
            }

            $this->flash($r, 'ok', 'Pessoa adicionada' . ($escolha === 'novo' ? ' com o nível de acesso novo "' . trim((string) ($r->post['nivel_nome'] ?? '')) . '"' : '') . '.');

            return Response::redirect('/equipe');
        }

        // renomear ou apagar um nivel de acesso criado (pedido do dono 02/12/2026)
        if (preg_match('#^/equipe/niveis/(n[0-9a-f]+)$#', $caminho, $m) && $r->metodo === 'POST') {
            if (($r->post['acao'] ?? '') === 'excluir') {
                $qtd = $this->n->auth->excluirNivel($m[1]);
                $this->flash($r, 'ok', 'Nível apagado.' . ($qtd > 0 ? ' ' . $qtd . ' pessoa(s) que estavam nele viraram Gestor e continuam com as mesmas abas.' : ''));
            } else {
                $this->n->auth->renomearNivel($m[1], (string) ($r->post['nome'] ?? ''));
                $this->flash($r, 'ok', 'Nível renomeado.');
            }

            return Response::redirect('/equipe');
        }

        if (preg_match('#^/equipe/(\d+)/(ativo|senha|editar)$#', $caminho, $m) && $r->metodo === 'POST') {
            $id = (int) $m[1];

            if ($this->n->auth->buscar($id) === null) {
                throw new RuntimeException('Usuário não encontrado.');
            }

            if ($m[2] === 'editar') {
                // nome e login; a senha so muda se vier preenchida
                $this->n->auth->editar($id, (string) ($r->post['nome'] ?? ''), (string) ($r->post['email'] ?? ''));

                // abas, tambem as proprias (pedido do dono 01/12/2026); nas proprias a Equipe fica sempre (evita se trancar para fora)
                if (isset($r->post['abas_enviado'])) {
                    $abas = (array) ($r->post['abas'] ?? []);
                    $this->n->auth->definirAbas($id, $id === (int) $u['id'] ? [...$abas, 'equipe'] : $abas);
                }

                // nivel de acesso: o admin nao tira o proprio (evita ficar trancado para fora da Equipe)
                if (isset($r->post['papel']) && $id !== (int) $u['id']) {
                    $quem = $this->n->auth->buscar($id) ?? [];
                    $antes = ($quem['nivel'] ?? null) ? 'n:' . $quem['nivel'] : (string) ($quem['papel'] ?? '');
                    $escolha = (string) $r->post['papel'];

                    if (str_starts_with($escolha, 'n:')) {
                        // nivel criado: so aplica (com as abas dele) quando muda; se nao mudou, valem as abas marcadas
                        if ($antes !== $escolha) {
                            $this->n->auth->definirNivel($id, substr($escolha, 2));
                        }
                    } else {
                        $this->n->auth->definirPapel($id, $escolha);
                        $this->n->auth->definirNivel($id, null);

                        // mudou o nivel: as abas voltam ao padrao do novo nivel (as marcadas eram do nivel antigo)
                        if ($antes !== $escolha) {
                            $this->n->auth->abasPadrao($id);
                        }
                    }
                }

                if ((string) ($r->post['senha'] ?? '') !== '') {
                    $this->n->auth->trocarSenha($id, (string) $r->post['senha']);
                }

                $this->flash($r, 'ok', 'Dados atualizados.');

                return Response::redirect('/equipe');
            }

            if ($m[2] === 'ativo') {
                if ($id === (int) $u['id']) {
                    throw new InvalidArgumentException('Você não pode desativar a própria conta.');
                }

                $this->n->auth->definirAtivo($id, ($r->post['ativo'] ?? '') === '1');
                $this->flash($r, 'ok', 'Acesso atualizado.');
            } else {
                $this->n->auth->trocarSenha($id, (string) ($r->post['senha'] ?? ''));
                $this->flash($r, 'ok', 'Senha redefinida.');
            }

            return Response::redirect('/equipe');
        }

        if ($caminho === '/equipe' && $r->metodo === 'GET') {
            // numeros de cada pessoa nos cartoes (pedido do dono 30/11/2026)
            $clientes = $this->n->pdo->query('SELECT gestor_id, COUNT(*) FROM clientes GROUP BY gestor_id')->fetchAll(PDO::FETCH_KEY_PAIR);
            $abertas = $this->n->pdo->query("SELECT t.responsavel_id, COUNT(*) FROM tarefas t JOIN status s ON s.id = t.status_id WHERE s.tipo != 'fechado' AND t.responsavel_id IS NOT NULL GROUP BY t.responsavel_id")->fetchAll(PDO::FETCH_KEY_PAIR);

            return $this->tela($r, $u, 'equipe', ['usuarios' => $this->n->auth->listar(), 'niveis' => $this->n->auth->niveis(), 'qtdClientes' => $clientes, 'qtdAbertas' => $abertas]);
        }

        return $this->erro($r, 404, 'Página não encontrada', 'Esse endereço não existe.', $u);
    }

    // ---------- API ----------

    private function api(Request $r, string $caminho, array $u): Response
    {
        $get = $r->metodo === 'GET';
        $post = $r->metodo === 'POST';
        $n = $this->n;
        $p = $r->post;
        $ok = static fn (array $extra = []): Response => Response::json(['ok' => true] + $extra);

        // ---- Análise do dia (escritório, 04/12/2026): o dia do gestor, os botões das sugestões e a confirmação do orçamento
        if ($caminho === '/api/analise' && $get) {
            $dia = $n->analise->doDia($u, (string) ($r->query['data'] ?? $this->agora()->format('Y-m-d')), $this->analiseGestor($r, $u));
            $doDia = array_column($dia['analises'], 'cliente_id');
            $orcamentos = [];

            // orçamento já confirmado na tela e ainda não gravado na ficha pelo escritório (só dos clientes que a pessoa vê)
            foreach ($n->analise->orcamentosNaoLidos() as $o) {
                if (in_array($o['cliente_id'], $doDia, true)) {
                    $orcamentos[(string) $o['cliente_id']] = $o;
                }
            }

            return $ok($dia + ['orcamentos' => (object) $orcamentos, 'agora' => $this->agora()->format(DATE_ATOM), 'hoje' => $this->agora()->format('Y-m-d')]);
        }

        // ---- Minha semana (11/12/2026): carteira do gestor por dia; admin escolhe o gestor (?gestor=)
        if ($caminho === '/api/semana' && $get) {
            return $ok($n->semana->semana($u, $this->semanaGestor($r, $u)) + ['hoje' => $this->agora()->format('Y-m-d')]);
        }

        if ($caminho === '/api/semana/candidatos' && $get) {
            return $ok(['clientes' => $n->semana->candidatos($u, (string) ($r->query['dia'] ?? ''), $this->semanaGestor($r, $u))]);
        }

        if ($post && preg_match('#^/api/semana/(adicionar|trocar|turno|tirar|saiu)$#', $caminho, $m)) {
            $id = (int) ($p['cliente_id'] ?? 0);
            $txt = static fn (string $k): string => is_scalar($p[$k] ?? null) ? (string) $p[$k] : '';

            switch ($m[1]) {
                case 'adicionar':
                    return $ok(['cliente' => $n->semana->adicionar($u, $id, $txt('dia'), $txt('turno'))]);
                case 'turno': // só o turno, mantendo os dias
                    return $ok(['cliente' => $n->semana->turno($u, $id, $txt('turno'))]);
                case 'trocar':
                    return $ok(['cliente' => $n->semana->trocar($u, $id, $txt('de_dia'), $txt('para_dia'), $txt('turno'))]);
                case 'tirar':
                    $n->semana->tirar($u, $id, $txt('dia'));

                    return $ok();
                default:
                    $n->semana->saiu($u, $id, $txt('motivo'));

                    return $ok();
            }
        }

        // ---- Metas dos gestores (14/12/2026): resumo e extrato do gestor; o resto é do admin
        if ($caminho === '/api/metas/resumo' && $get) {
            if ($this->metasEscondida($u)) {
                return $ok(['ligado' => false]);
            }

            return $ok($n->metas->resumo($u, $this->metasGestor($r, $u), $this->agora(), (int) ($r->query['desde'] ?? 0)));
        }

        if ($caminho === '/api/metas/extrato' && $get) {
            if ($this->metasEscondida($u)) {
                return $ok(['ligado' => false]);
            }
            $g = $this->metasGestor($r, $u);

            return $ok(['eventos' => $n->metas->extrato($u, $g, (string) ($r->query['mes'] ?? $this->agora()->format('Y-m'))), 'historico' => $n->metas->historico($u, $g)]);
        }

        if ($caminho === '/api/metas/placar' && $get) {
            if ($u['papel'] !== 'admin') {
                throw new AcessoNegado('Só o admin vê o placar das metas.');
            }

            return $ok($n->metas->placar($u, $this->agora(), isset($r->query['mes']) ? (string) $r->query['mes'] : null));
        }

        if ($caminho === '/api/metas/admin' && $get) {
            if ($u['papel'] !== 'admin') {
                throw new AcessoNegado('Só o admin vê a administração das metas.');
            }

            return $ok(['regras' => $n->metas->regras(),
                // só id e nome para os seletores de gestor (o XP e as pendências ficam no /api/metas/placar)
                'equipe' => array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'nome' => $p['nome']], $n->metas->participantesDoMes($this->agora())), 'pendencias' => $n->metas->pendenciasChurn($u),
                'sem_vinculo' => $n->metas->pedidosSemVinculo($u, $this->agora()),
                // painel do admin: clientes para o seletor de "Pedidos sem vínculo"
                'clientes' => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'nome' => $c['nome'], 'gestor_id' => (int) $c['gestor_id']], $n->clientes->listar($u)),
                'participantes_possiveis' => array_values(array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => $x['nome']],
                    array_filter($n->auth->listar(), static fn (array $x): bool => (int) $x['ativo'] === 1 && $x['papel'] === 'admin')))]);
        }

        if ($post && $caminho === '/api/metas/regras') {
            return $ok(['regras' => $n->metas->salvarRegras($u, array_diff_key($p, ['csrf' => 1]), $this->agora())]);
        }

        if ($post && preg_match('#^/api/metas/churn/(\d+)$#', $caminho, $m)) {
            $n->metas->classificarChurn($u, (int) $m[1], is_scalar($p['motivo'] ?? null) ? (string) $p['motivo'] : '', is_scalar($p['observacao'] ?? null) ? (string) $p['observacao'] : '', $this->agora());

            return $ok();
        }

        if ($post && $caminho === '/api/metas/ajuste') {
            $n->metas->ajustar($u, (int) ($p['gestor_id'] ?? 0), (int) ($p['xp'] ?? 0), is_scalar($p['motivo'] ?? null) ? (string) $p['motivo'] : '', $this->agora());

            return $ok();
        }

        if ($post && preg_match('#^/api/metas/vincular/(\d+)$#', $caminho, $m)) {
            $n->metas->vincularPedido($u, (int) $m[1], (int) ($p['gestor_id'] ?? 0), (int) ($p['cliente_id'] ?? 0));

            return $ok();
        }

        if ($post && preg_match('#^/api/analise/sugestoes/(\d+)/(aprovar|pedir|feito|ignorar|desfazer)$#', $caminho, $m)) {
            return $ok(['sugestao' => $n->analise->decidir($u, (int) $m[1], $m[2])]);
        }

        if ($post && preg_match('#^/api/analise/orcamento/(\d+)$#', $caminho, $m)) {
            return $ok(['id' => $n->analise->confirmarOrcamento($u, (int) $m[1], array_intersect_key($p, array_flip(['valor', 'unidade', 'meta', 'google', 'meta_custo'])))]);
        }

        // ---- Esteira de Sites (09/12/2026): cartões do gestor (ou todos, para o admin) e os botões
        if ($caminho === '/api/sites' && $get) {
            return $ok(['cartoes' => $n->sites->cartoes($u, !empty($r->query['todos']), $this->agora()), 'colunas' => Sites::COLUNAS]);
        }

        // briefing do gestor (16/12/2026): botão "Incrementar pedido"
        if ($post && preg_match('#^/api/sites/(\d+)/briefing$#', $caminho, $m)) {
            return $ok(['site' => $n->sites->briefing($u, (int) $m[1], array_intersect_key($p, array_flip(Sites::BRIEFING_CAMPOS)), $this->agora())]);
        }

        if ($post && preg_match('#^/api/sites/(\d+)/([a-z_]+)$#', $caminho, $m)) {
            return $ok(['site' => $n->sites->acaoGestor($u, (int) $m[1], $m[2], (string) ($p['texto'] ?? ''), isset($p['pendencia']) ? (string) $p['pendencia'] : null, $this->agora())]);
        }

        // ---- Perfil da Empresa no Google (15/12/2026): cartões do gestor (ou todos, para o admin), os botões e o "pôr na esteira" do admin
        if ($caminho === '/api/google' && $get) {
            return $ok(['cartoes' => $n->perfilGoogle->cartoes($u, !empty($r->query['todos']), $this->agora()), 'colunas' => PerfilGoogle::COLUNAS, 'fora' => $n->perfilGoogle->foraDaEsteira($u)]);
        }

        if ($post && $caminho === '/api/google/por_na_esteira') {
            return $ok(['id' => $n->perfilGoogle->porNaEsteira($u, (int) ($p['cliente_id'] ?? 0), $this->agora())]);
        }

        if ($post && preg_match('#^/api/google/(\d+)/([a-z_]+)$#', $caminho, $m)) {
            return $ok(['perfil' => $n->perfilGoogle->acaoGestor($u, (int) $m[1], $m[2], (string) ($p['texto'] ?? ''), isset($p['alvo']) ? (string) $p['alvo'] : null, $this->agora())]);
        }

        // ---- Perfil do Instagram (21/12/2026): idem ao Google
        if ($caminho === '/api/instagram' && $get) {
            return $ok(['cartoes' => $n->perfilInstagram->cartoes($u, !empty($r->query['todos']), $this->agora()), 'colunas' => PerfilInstagram::COLUNAS, 'fora' => $n->perfilInstagram->foraDaEsteira($u)]);
        }

        if ($post && $caminho === '/api/instagram/por_na_esteira') {
            return $ok(['id' => $n->perfilInstagram->porNaEsteira($u, (int) ($p['cliente_id'] ?? 0), $this->agora())]);
        }

        if ($post && preg_match('#^/api/instagram/(\d+)/([a-z_]+)$#', $caminho, $m)) {
            return $ok(['perfil' => $n->perfilInstagram->acaoGestor($u, (int) $m[1], $m[2], (string) ($p['texto'] ?? ''), isset($p['alvo']) ? (string) $p['alvo'] : null, $this->agora())]);
        }

        // ---- Gravações com o videomaker (09/12/2026): turnos, pedidos, confirmar/recusar e cancelar
        if ($caminho === '/api/gravacoes/turnos' && $get) {
            return $ok($n->gravacoes->turnosLivres($this->agora()) + ['clientes' => $n->gravacoes->clientesDoUsuario($u), 'sou_videomaker' => $n->gravacoes->ehVideomaker($u), 'videomaker' => $n->gravacoes->nomeDoVideomaker(), 'google' => $n->gravacoes->ehVideomaker($u) || $u['papel'] === 'admin' ? $n->agendaGoogle->estado() : null, 'hoje' => $this->agora()->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d')]);
        }

        if ($caminho === '/api/google/desconectar' && $post) {
            if (!$n->gravacoes->ehVideomaker($u) && $u['papel'] !== 'admin') {
                throw new AcessoNegado('Só o videomaker ou um administrador desconecta a agenda.');
            }

            return $ok(['google' => $n->agendaGoogle->desconectar($u)]);
        }

        if ($caminho === '/api/gravacoes' && $get) {
            return $ok(['gravacoes' => $n->gravacoes->listar($u, array_intersect_key($r->query, array_flip(['estado', 'cliente_id', 'de', 'ate'])))]);
        }

        if ($caminho === '/api/gravacoes' && $post) {
            return $ok(['gravacao' => $n->gravacoes->pedir($u, $p, 'rotina', $this->agora())]);
        }

        if ($post && preg_match('#^/api/gravacoes/(\d+)/(confirmar|recusar|cancelar)$#', $caminho, $m)) {
            $motivo = (string) ($p['motivo'] ?? '');

            return $ok(['gravacao' => $m[2] === 'cancelar' ? $n->gravacoes->cancelar($u, (int) $m[1], $motivo, $this->agora()) : $n->gravacoes->responder($u, (int) $m[1], $m[2], $motivo, $this->agora())]);
        }
        if ($caminho === '/api/meta' && $get) {
            return $ok([
                'listas' => $n->listas->listar(),
                'etiquetas' => $n->tarefas->etiquetas(),
                // rotina = a pessoa tem a aba Rotina (o filtro do Quadro so mostra essas, pedido do dono 02/12/2026)
                'usuarios' => array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => $x['nome'], 'rotina' => in_array('rotina', Auth::abasDe($x), true)], $this->gestores()),
                'clientes' => array_map(static fn (array $c): array => ['id' => $c['id'], 'nome' => $c['nome']], $n->clientes->listar($u)),
                'prioridades' => array_map(static fn (int $k, string $v): array => ['id' => $k, 'nome' => $v], array_keys(Tarefas::PRIORIDADES), Tarefas::PRIORIDADES),
                'gatilhos' => Automacoes::GATILHOS,
                'hoje' => $this->agora()->format('Y-m-d'),
                'usuario' => ['id' => (int) $u['id'], 'nome' => $u['nome'], 'papel' => $u['papel']],
            ]);
        }

        // ---- rotina do dia
        if ($caminho === '/api/rotina' && $get) {
            return $ok($n->rotina->dia($u, (string) ($r->query['data'] ?? $this->agora()->format('Y-m-d')), isset($r->query['gestor']) ? (int) $r->query['gestor'] : null) + ['cabecalhos' => $n->rotina->cabecalhos($u)]);
        }

        // aba Agentes: o formulario e montado no navegador a partir da especificacao
        if ($caminho === '/api/agentes/esquema' && $get) {
            $clientes = array_map(static fn (array $c): array => array_intersect_key($c, array_flip(['id', 'nome', 'gestor_id', 'cidade', 'estado', 'orcamento', 'meta_conta_id', 'meta_paginas', 'google_ads_id', 'whatsapp_comercial', 'dominio', 'cores', 'logo', 'endereco', 'horario'])), $n->clientes->listar($u));

            return $ok(['esquema' => $n->pedidos->esquema(), 'clientes' => $clientes, 'usuarios' => array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => $x['nome']], $this->gestores()), 'eu' => ['id' => (int) $u['id'], 'nome' => $u['nome']], 'hoje' => $this->agora()->format('Y-m-d')]);
        }

        if ($caminho === '/api/pedidos' && $post) {
            return $ok(['id' => $n->pedidos->criar($u, $p)]);
        }

        // colunas do quadro de clientes: ordem pelos 6 pontinhos e coluna nova (so admin)
        // paginas e Instagram da conta de anuncios escolhida na ficha (pedido do dono 30/11/2026)
        if ($caminho === '/api/plataformas/meta/paginas' && $get) {
            return $ok(['paginas' => $n->plataformas->paginasDaConta((string) ($r->query['conta'] ?? ''))]);
        }

        if ($caminho === '/api/clientes/vista' && $post) {
            return $ok(['vista' => $n->clientes->salvarVisualizacao($u, $p)]);
        }

        if ($caminho === '/api/situacoes/ordem' && $post) {
            return $ok(['situacoes' => $n->clientes->ordenarSituacoes($u, (array) ($p['ids'] ?? []))]);
        }

        if ($post && preg_match('#^/api/situacoes/([a-z0-9_]+)$#', $caminho, $m) && $m[1] !== 'ordem') {
            return $ok(['situacoes' => $n->clientes->editarSituacao($u, $m[1], array_intersect_key($p, ['nome' => 1, 'cor' => 1]))]);
        }

        if ($caminho === '/api/situacoes' && $post) {
            return $ok(['situacoes' => $n->clientes->criarSituacao($u, (string) ($p['nome'] ?? ''))]);
        }

        if ($caminho === '/api/entregaveis' && $post) {
            return $ok(['entregaveis' => $n->clientes->salvarEntregaveis($u, (array) ($p['opcoes'] ?? []))]);
        }

        if ($caminho === '/api/rotina/cabecalho' && $post) {
            return $ok(['cabecalhos' => $n->rotina->salvarCabecalho($u, (string) ($p['bloco'] ?? ''), array_intersect_key($p, array_flip(['nome', 'cor'])))]);
        }

        if ($caminho === '/api/rotina/ordem' && $post) {
            $n->rotina->ordenar($u, (string) ($p['turno'] ?? ''), array_map('intval', (array) ($p['ids'] ?? [])));

            return $ok();
        }

        if ($post && preg_match('#^/api/rotina/(iniciar|concluir|reabrir|gerar)$#', $caminho, $m)) {
            if ($m[1] === 'gerar') {
                return $ok($n->rotina->gerarDoDia($this->agora()));
            }

            $id = (int) ($p['tarefa_id'] ?? 0);
            match ($m[1]) {
                'iniciar' => $n->rotina->iniciar($u, $id),
                'concluir' => $n->rotina->concluir($u, $id, (string) ($p['nota'] ?? '')),
                'reabrir' => $n->rotina->reabrir($u, $id),
            };

            return $ok();
        }

        // ---- ficha do cliente: salva sozinha a cada mudanca; excluir pela lixeira do topo
        if ($post && preg_match('#^/api/clientes/(\d+)/acompanhamento$#', $caminho, $m)) {
            $n->clientes->salvarAcompanhamento($u, (int) $m[1], (string) ($p['campo'] ?? ''), (string) ($p['valor'] ?? ''));

            return $ok();
        }

        if ($post && preg_match('#^/api/clientes/(\d+)(?:/(excluir))?$#', $caminho, $m)) {
            $id = (int) $m[1];

            if (($m[2] ?? '') === 'excluir') {
                $n->clientes->excluir($u, $id);

                return $ok();
            }

            $n->clientes->atualizar($u, $id, $this->dadosCliente($p));
            $c = $n->clientes->buscar($u, $id);

            return $ok(['cliente' => ['id' => $c['id'], 'nome' => $c['nome']]]);
        }

        // ---- tarefas
        if ($caminho === '/api/tarefas' && $get) {
            $f = array_intersect_key($r->query, array_flip(['lista_id', 'status_id', 'cliente_id', 'responsavel_id', 'prioridade', 'etiqueta', 'busca', 'de', 'ate', 'abertas', 'concluidas', 'ordem']));

            return $ok(['tarefas' => $n->tarefas->listar($u, $f)]);
        }

        // colunas do Quadro da Rotina (iguais as do ClickUp), editaveis pelo admin em todas as listas de uma vez
        if ($caminho === '/api/listas/colunas' && $post) {
            return $ok(['listas' => $n->listas->salvarPipeline($u, (array) ($p['colunas'] ?? []))]);
        }

        if ($caminho === '/api/tarefas' && $post) {
            return $ok(['id' => $n->tarefas->criar($u, $this->camposTarefa($p))]);
        }

        // tarefas que se repetem (31/12/2026): cada gestor as proprias; admin escolhe a pessoa (?dono=)
        if ($caminho === '/api/repeticoes' && $get) {
            return $ok(['repeticoes' => $n->repeticoes->listar($u, isset($r->query['dono']) ? (int) $r->query['dono'] : null, $this->agora())]);
        }

        if ($caminho === '/api/repeticoes' && $post) {
            return $ok(['id' => $n->repeticoes->criar($u, $p, $this->agora())]);
        }

        if ($post && preg_match('#^/api/repeticoes/(\d+)(?:/(alternar|excluir))?$#', $caminho, $m)) {
            match ($m[2] ?? '') {
                'alternar' => $n->repeticoes->alternar($u, (int) $m[1], ($p['ativa'] ?? '') === '1' || ($p['ativa'] ?? false) === true, $this->agora()),
                'excluir' => $n->repeticoes->excluir($u, (int) $m[1]),
                default => $n->repeticoes->atualizar($u, (int) $m[1], $p, $this->agora()),
            };

            return $ok();
        }

        // posicao na coluna do Quadro (24/12/2026): os vizinhos sao os cartoes que estao na tela
        if ($caminho === '/api/tarefas/ordem' && $post) {
            $num = static fn (string $k): ?int => (int) ($p[$k] ?? 0) ?: null;

            return $ok(['ordenada' => $n->tarefas->ordenarQuadro($u, (int) ($p['tarefa_id'] ?? 0), $num('antes_de'), $num('depois_de'), $num('status_id'))]);
        }

        if (preg_match('#^/api/tarefas/(\d+)(?:/(status|excluir|comentarios|itens))?$#', $caminho, $m)) {
            $id = (int) $m[1];
            $acao = $m[2] ?? '';

            if ($get && $acao === '') {
                return $ok(['tarefa' => $n->tarefas->obter($u, $id)]);
            }

            if ($post) {
                switch ($acao) {
                    case '':
                        $n->tarefas->atualizar($u, $id, $this->camposTarefa($p, false));
                        break;
                    case 'status':
                        $n->tarefas->mover($u, $id, (int) ($p['status_id'] ?? 0));
                        break;
                    case 'excluir':
                        $n->tarefas->excluir($u, $id);
                        break;
                    case 'comentarios':
                        $n->tarefas->comentar($u, $id, (string) ($p['texto'] ?? ''));
                        break;
                    case 'itens':
                        return $ok(['id' => $n->tarefas->itemAdicionar($u, $id, (string) ($p['texto'] ?? ''))]);
                }

                return $ok();
            }
        }

        if ($post && preg_match('#^/api/itens/(\d+)(?:/(excluir))?$#', $caminho, $m)) {
            ($m[2] ?? '') === 'excluir' ? $n->tarefas->itemExcluir($u, (int) $m[1]) : $n->tarefas->itemAlternar($u, (int) $m[1], ($p['feito'] ?? '') === '1' || ($p['feito'] ?? false) === true);

            return $ok();
        }

        // ---- cartao de onboarding (16/12/2026): criar, abrir e salvar anotacoes/correcoes
        // link do webhook do ClickUp (so admin): ver e trocar
        if ($caminho === '/api/onboarding/webhook' && ($get || $post)) {
            return $ok(['caminho' => '/webhook/clickup/' . $n->onboarding->tokenWebhook($u, $post && !empty($p['novo']))]);
        }

        // menu ⋮ do cartao (22/12/2026): editar e excluir
        if ($post && preg_match('#^/api/onboarding/(\d+)/responsavel$#', $caminho, $m)) {
            return $ok(['cartao' => $n->onboarding->trocarResponsavel($u, (int) $m[1], (int) ($p['gestor_id'] ?? 0))]);
        }

        if ($post && preg_match('#^/api/onboarding/(\d+)/voltar$#', $caminho, $m)) {
            $n->onboarding->voltarParaAgendar($u, (int) $m[1]);

            return $ok();
        }

        if ($post && preg_match('#^/api/onboarding/(\d+)/(editar|excluir)$#', $caminho, $m)) {
            return $m[2] === 'editar' ? $ok(['cartao' => $n->onboarding->editarCartao($u, (int) $m[1], $p)]) : $ok(['resultado' => $n->onboarding->excluirCartao($u, (int) $m[1])]);
        }

        if ($post && $caminho === '/api/onboarding/novo') {
            return $ok($n->onboarding->novoCartao($u, $p));
        }

        if ($get && preg_match('#^/api/onboarding/(\d+)$#', $caminho, $m)) {
            return $ok(['cartao' => $n->onboarding->cartao($u, (int) $m[1])]);
        }

        if ($post && preg_match('#^/api/onboarding/(\d+)/salvar$#', $caminho, $m)) {
            return $ok(['cartao' => $n->onboarding->salvarCartao($u, (int) $m[1], $p)]);
        }

        // ---- aba Onboarding: agendar a reuniao e marcar como feito
        if ($post && preg_match('#^/api/onboarding/(\d+)/(agendar|feito)$#', $caminho, $m)) {
            if ($m[2] === 'agendar') {
                $n->onboarding->agendar($u, (int) $m[1], (string) ($p['data'] ?? ''));

                return $ok();
            }

            $criadas = $n->onboarding->concluir($u, (int) $m[1], $this->agora(), trim((string) ($p['orcamento'] ?? '')));

            return $ok(['criadas' => $criadas, 'ficha' => $n->onboarding->fichaPreenchida]);
        }

        // ---- esteiras (Designer / Video Maker), 02/12/2026
        if ($post && $caminho === '/api/esteira/video/modelos') {
            return $ok(['modelos' => $n->esteira->salvarModelos($u, $p)]);
        }

        if ($post && $caminho === '/api/esteira/video/colunas') {
            return $ok(['colunas' => $n->esteira->salvarColunas($u, 'video', (array) ($p['colunas'] ?? []))]);
        }

        if ($get && preg_match('#^/api/esteira/social/arte/(\d+)$#', $caminho, $m)) {
            $arte = $n->esteira->arte($u, (int) $m[1]);

            return $arte === null ? Response::json(['ok' => false, 'message' => 'Arte não encontrada.'], 404)
                : new Response(200, ['Content-Type' => $arte['mime'], 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff'], $arte['dados']);
        }

        if ($get && preg_match('#^/api/esteira/social/(\d+)/historico$#', $caminho, $m)) {
            return $ok(['historico' => $n->esteira->historico($u, (int) $m[1])]);
        }

        // Social (11/12/2026): quem tem a aba Designer (o Pablo) busca e adiciona cliente ou cadastra um novo
        if ($get && $caminho === '/api/esteira/social/buscar') {
            return $ok(['clientes' => $n->esteira->buscarParaAdicionar($u, 'social', (string) ($r->query['q'] ?? ''))]);
        }

        if ($post && $caminho === '/api/esteira/social/cadastrar') {
            return $ok(['id' => $n->esteira->cadastrarClienteSocial($u, $p)]);
        }

        if (preg_match('#^/api/esteira/(social|video)(?:/(\d+)(?:/(mover|excluir))?|/(puxar|adicionar))?$#', $caminho, $m)) {
            $tipo = $m[1];
            $id = (int) ($m[2] ?? 0);
            $acao = ($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '');

            if ($get && $id === 0 && $acao === '') {
                $resp = isset($r->query['responsavel']) && (int) $r->query['responsavel'] > 0 ? (int) $r->query['responsavel'] : null;

                $lista = ['cartoes' => $n->esteira->cartoes($u, $tipo, $resp), 'colunas' => $n->esteira->colunas($tipo), 'pessoas' => array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => $x['nome']], $n->esteira->pessoas($tipo))];

                // Social (10/12/2026): a segunda desta semana e os posts da semana passada que nao foram publicados
                if ($tipo === 'social') {
                    $lista += ['semana' => Esteira::semanaDe($this->agora()), 'passada' => $n->esteira->pendentesDaSemanaPassada($u, $this->agora()),
                        'planos_social' => $n->esteira->planosSocial()];
                }

                return $ok($lista);
            }

            if ($post) {
                $res = match (true) {
                    $acao === 'puxar' => ['adicionados' => $n->esteira->puxarPelosEntregaveis($u, $tipo)],
                    $acao === 'adicionar' && $tipo === 'social' => ['id' => $n->esteira->adicionarPelaTela($u, 'social', (int) ($p['cliente_id'] ?? 0), (string) ($p['dia'] ?? ''))],
                    $acao === 'adicionar' => $u['papel'] === 'admin' ? ['id' => $n->esteira->adicionar($tipo, (int) ($p['cliente_id'] ?? 0))] : throw new AcessoNegado('Só o administrador adiciona.'),
                    $acao === 'mover' => $n->esteira->mover($u, $id, (string) ($p['coluna'] ?? '')),
                    $acao === 'excluir' => $n->esteira->remover($u, $id),
                    $id > 0 => $n->esteira->editar($u, $id, $p),
                    default => throw new InvalidArgumentException('Ação inválida.'),
                };

                return $ok(is_array($res) ? $res : []);
            }
        }

        // ---- automacoes
        // cada conta tem as proprias automacoes (pedido do dono 01/12/2026): admin escolhe a conta (?dono=); gestor ve as dele
        if ($caminho === '/api/automacoes' && $get) {
            $dono = $u['papel'] === 'admin' ? (isset($r->query['dono']) ? (int) $r->query['dono'] : null) : (int) $u['id'];

            return $ok(['automacoes' => $n->automacoes->listar($dono), 'gatilhos' => Automacoes::GATILHOS]);
        }

        if ($caminho === '/api/automacoes' && $post) {
            return $ok(['id' => $n->automacoes->criar($u, $p)]);
        }

        if ($caminho === '/api/automacoes/copiar' && $post) {
            return $ok(['copiadas' => $n->automacoes->copiar($u, (int) ($p['de'] ?? 0), (int) ($p['para'] ?? 0))]);
        }

        if (preg_match('#^/api/automacoes/(\d+)(?:/(alternar|executar|excluir|execucoes))?$#', $caminho, $m)) {
            $id = (int) $m[1];
            $acao = $m[2] ?? '';

            if ($get && $acao === 'execucoes') {
                return $ok(['execucoes' => $n->automacoes->execucoes($id)]);
            }

            if ($post) {
                switch ($acao) {
                    case '':
                        $n->automacoes->atualizar($u, $id, $p);
                        break;
                    case 'alternar':
                        $n->automacoes->alternar($u, $id, ($p['ativa'] ?? '') === '1' || ($p['ativa'] ?? false) === true);
                        break;
                    case 'excluir':
                        $n->automacoes->excluir($u, $id);
                        break;
                    case 'executar':
                        return $ok($n->automacoes->executarAgora($u, $id, $this->agora()));
                }

                return $ok();
            }
        }

        return Response::json(['ok' => false, 'message' => 'Rota inexistente.'], 404);
    }

    /** Campos aceitos de uma tarefa; na edicao so entram os que vieram. */
    private function camposTarefa(array $p, bool $criacao = true): array
    {
        $campos = [];

        foreach (['titulo', 'descricao', 'prioridade', 'prazo', 'turno', 'cliente_id', 'responsavel_id', 'etiquetas'] + ($criacao ? [8 => 'lista_id'] : []) as $k) {
            if (array_key_exists($k, $p)) {
                $campos[$k] = $p[$k];
            }
        }

        if (isset($campos['etiquetas']) && is_string($campos['etiquetas'])) {
            $campos['etiquetas'] = array_filter(array_map('trim', explode(',', $campos['etiquetas'])), 'strlen');
        }

        return $campos;
    }

    // ---------- apoio ----------

    private function dadosCliente(array $post): array
    {
        if (isset($post['dias_enviado']) && !isset($post['dias'])) {
            $post['dias'] = [];
        }

        if (isset($post['plataformas_enviado']) && !isset($post['plataformas'])) {
            $post['plataformas'] = [];
        }

        return array_intersect_key($post, array_flip(['nome', 'empresa', 'descricao', 'link', 'cnpj', 'cidade', 'estado', 'entregaveis', 'meta_conta_id', 'meta_paginas', 'google_ads_id', 'whatsapp_comercial', 'dominio', 'cores', 'logo', 'endereco', 'horario', 'dias', 'turno', 'status', 'gestor_id', 'contato_nome', 'contato_telefone', 'contato_email', 'plataformas', 'orcamento', 'observacoes']));
    }

    /** Análise do dia: admin escolhe o gestor (?gestor=); gestor só abre a própria (pedir a de outra pessoa = acesso negado). */
    private function analiseGestor(Request $r, array $u): ?int
    {
        $g = isset($r->query['gestor']) && $r->query['gestor'] !== '' ? (int) $r->query['gestor'] : null;

        if ($g !== null && $u['papel'] !== 'admin' && $g !== (int) $u['id']) {
            throw new AcessoNegado('Você só vê a análise dos seus clientes.');
        }

        return $g;
    }

    /** Metas: mesma regra da Minha semana (admin escolhe ?gestor=; gestor só a própria). */
    private function metasGestor(Request $r, array $u): ?int
    {
        $g = isset($r->query['gestor']) && $r->query['gestor'] !== '' ? (int) $r->query['gestor'] : null;

        if ($g !== null && $u['papel'] !== 'admin' && $g !== (int) $u['id']) {
            throw new AcessoNegado('Você só vê as suas metas.');
        }

        return $g;
    }

    /** Metas desligadas: só o admin enxerga a aba (menu, tela e dados). */
    private function metasEscondida(array $u): bool
    {
        return $u['papel'] !== 'admin' && !$this->n->metas->regras()['ligado'];
    }

    /** Minha semana: mesma regra da Análise do dia (admin escolhe ?gestor=; gestor só a própria). */
    private function semanaGestor(Request $r, array $u): ?int
    {
        $g = isset($r->query['gestor']) && $r->query['gestor'] !== '' ? (int) $r->query['gestor'] : null;

        if ($g !== null && $u['papel'] !== 'admin' && $g !== (int) $u['id']) {
            throw new AcessoNegado('Você só vê a semana dos seus clientes.');
        }

        return $g;
    }
    private function gestores(): array
    {
        return array_values(array_filter($this->n->auth->listar(), static fn (array $x): bool => (int) $x['ativo'] === 1));
    }

    /** Visao geral: painel da operacao (24/12/2026) + equipe hoje. Mes ou gestor invalido no endereco = mes atual e todos. */
    private function visaoGeral(Request $r, array $u): Response
    {
        $agora = $this->agora();
        $painel = $this->n->painel;
        $atual = $agora->format('Y-m');
        $gestores = $painel->gestores();
        $gestor = is_string($r->query['gestor'] ?? null) ? (int) $r->query['gestor'] : 0;
        $gestor = in_array($gestor, array_map('intval', array_column($gestores, 'id')), true) ? $gestor : null;
        $mes = is_string($r->query['mes'] ?? null) ? $r->query['mes'] : '';
        $desde = $painel->primeiroMes() ?? $atual;
        $meses = [];
        for ($m = $agora->modify('first day of this month'); count($meses) < 12 && $m->format('Y-m') >= min($desde, $atual); $m = $m->modify('-1 month')) {
            $meses[] = $m->format('Y-m');
        }
        $mes = in_array($mes, $meses, true) ? $mes : $atual;

        return $this->tela($r, $u, 'visao_geral', ['vg' => $this->n->rotina->visaoGeral($agora, $gestor), 'painel' => [
            'mes' => $mes, 'meses' => $meses, 'gestor' => $gestor, 'gestores' => $gestores, 'abas' => Auth::abasEfetivas($u),
            'clientes' => $painel->clientes($mes, $gestor, $agora), 'movimento' => $painel->movimento($mes, $gestor, $u['papel'] === 'admin'),
            'atencao' => $painel->atencao($gestor, $agora), 'agentes' => $painel->agentes($mes, $gestor), 'criativos' => $painel->criativos($mes, $gestor, $agora),
            'social' => $painel->social($mes, $gestor), 'pendencias' => $painel->pendencias($gestor, $agora),
        ]]);
    }

    /** Renderiza a view dentro do layout (com menu se houver usuario; centralizado se nao). */
    private function tela(Request $r, ?array $u, string $view, array $vars = [], int $status = 200): Response
    {
        $flash = $r->sessao->d['flash'] ?? null;
        unset($r->sessao->d['flash']);
        $conteudo = View::render($view, ['r' => $r, 'usuario' => $u, 'flash' => $flash] + $vars);
        if ($view === 'login') {
            // login "Esteira da agência" (11/12/2026): página inteira, fora do layout
            return Response::html($conteudo, $status);
        }

        return Response::html(View::render('layout', ['r' => $r, 'usuario' => $u, 'flash' => $flash, 'ativo' => $view, 'conteudo' => $conteudo, 'metasEscondida' => $u !== null && $this->metasEscondida($u),
            // selo de churn para classificar no item "Minhas metas": só admin, em todas as páginas
            'churnPendente' => $u !== null && $u['papel'] === 'admin' ? $this->n->metas->contarPendenciasChurn() : 0, 'embutido' => $r->header('Sec-Fetch-Dest') === 'iframe']), $status);
    }

    private function erro(Request $r, int $status, string $titulo, string $msg, ?array $u = null): Response
    {
        return $this->tela($r, $u, 'erro', ['titulo' => $titulo, 'msg' => $msg], $status);
    }

    private function flash(Request $r, string $tipo, string $msg): void
    {
        $r->sessao->d['flash'] = ['tipo' => $tipo, 'msg' => $msg];
    }
}
