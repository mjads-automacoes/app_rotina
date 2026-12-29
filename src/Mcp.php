<?php

declare(strict_types=1);

/**
 * MCP dos agentes (30/11/2026): os agentes do OpenClaw (na nuvem deles) falam com a Rotina pelo endereco /mcp.
 * Protocolo MCP (JSON-RPC 2.0 por HTTP, resposta em JSON). Cada agente tem a propria chave (Bearer), gerada pelo
 * admin em Integracoes; a Rotina guarda so o hash. O agente so ve e mexe nos pedidos feitos a ele.
 * Regras do dono que valem aqui: nada vai ao ar sem humano (a entrega vai para "Para aprovacao"),
 * nunca inventar dado do cliente, tokens de plataformas ficam no OpenClaw/servidor, nunca na Rotina.
 * Chave geral do Escritorio (pedido do dono 30/11/2026): ve e mexe nos pedidos de todos os agentes e, pelo MCP,
 * lista, le, gera, troca e revoga as chaves dos agentes. Por isso a chave tambem fica guardada cifrada.
 */
final class Mcp
{
    public const VERSOES = ['2025-06-18', '2025-03-26', '2024-11-05'];
    public const ESCRITORIO = 'escritorio';
    private const URL_PESQUISA = 'https://rotina.whatsredirect.pro/pesquisa/'; // mesma base fixa de Gravacoes
    public const GESTOR_TRAFEGO = 'gestor_trafego'; // Análise do dia

    public function __construct(private PDO $pdo, private Pedidos $pedidos, private Clientes $clientes, private Importacao $cofre, private ?Esteira $esteira = null, private ?Analise $analise = null, private ?Gravacoes $gravacoes = null, private ?Sites $sites = null, private ?PesquisasSocial $pesquisas = null, private ?Semana $semana = null, private ?PerfilGoogle $perfilGoogle = null, private ?Onboarding $onboarding = null, private ?PerfilInstagram $perfilInstagram = null)
    {
    }

    /** Quem pode ter chave: a chave geral do Escritorio e cada agente da especificacao. */
    private function donos(): array
    {
        $r = [self::ESCRITORIO => 'Escritório (chave geral)'];

        foreach ($this->pedidos->esquema()['agents'] as $id => $a) {
            $r[$id] = (string) ($a['label'] ?? $id);
        }

        return $r;
    }

    // ---------- chaves dos agentes ----------

    /** Situacao da chave de cada agente (sem a chave, que so aparece uma vez ao gerar). */
    public function chaves(): array
    {
        $r = [];

        foreach ($this->donos() as $id => $nome) {
            $r[$id] = ['agente' => $id, 'nome' => $nome, 'ativa' => false, 'prefixo' => '', 'criada_em' => null, 'ultimo_uso' => null];
        }

        foreach ($this->pdo->query('SELECT * FROM agente_chaves WHERE revogada_em IS NULL')->fetchAll() as $c) {
            if (isset($r[$c['agente']])) {
                $r[$c['agente']] = ['ativa' => true, 'prefixo' => $c['prefixo'], 'criada_em' => $c['criado_em'], 'ultimo_uso' => $c['ultimo_uso']] + $r[$c['agente']];
            }
        }

        return array_values($r);
    }

    /** Gera a chave nova do agente (a anterior para de funcionar). Devolve a chave inteira: mostrar uma vez so. */
    public function gerarChave(array $actor, string $agente): string
    {
        $this->exigirAdmin($actor);
        $this->exigirAgente($agente);
        $chave = 'rtn_' . bin2hex(random_bytes(24));
        $agora = date(DATE_ATOM);
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('UPDATE agente_chaves SET revogada_em = ? WHERE agente = ? AND revogada_em IS NULL')->execute([$agora, $agente]);
            $this->pdo->prepare('INSERT INTO agente_chaves (agente, prefixo, hash, cifrada, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$agente, substr($chave, 0, 8) . '…' . substr($chave, -4), hash('sha256', $chave), $this->cofre->cifrar($chave), $actor['id'] ?? null, $agora]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        // a partir da chave geral, as dos agentes sao criadas e vinculadas sozinhas (pedido do dono 30/11/2026):
        // quem ainda nao tem chave ganha uma; o Escritorio le todas com listar_chaves
        if ($agente === self::ESCRITORIO) {
            foreach ($this->chaves() as $c) {
                if ($c['agente'] !== self::ESCRITORIO && !$c['ativa']) {
                    $this->gerarChave($actor, $c['agente']);
                }
            }
        }

        return $chave;
    }

    public function revogar(array $actor, string $agente): void
    {
        $this->exigirAdmin($actor);
        $this->exigirAgente($agente);
        $this->pdo->prepare('UPDATE agente_chaves SET revogada_em = ? WHERE agente = ? AND revogada_em IS NULL')->execute([date(DATE_ATOM), $agente]);
    }

    /** A chave ativa do agente, por extenso (so para a chave geral do Escritorio); null se nao houver ou for de antes da v14. */
    public function lerChave(string $agente): ?string
    {
        $st = $this->pdo->prepare('SELECT cifrada FROM agente_chaves WHERE agente = ? AND revogada_em IS NULL ORDER BY id DESC LIMIT 1');
        $st->execute([$agente]);
        $cifrada = (string) ($st->fetchColumn() ?: '');

        return $cifrada === '' ? null : $this->cofre->decifrar($cifrada);
    }

    /** Agente dono da chave do cabecalho "Authorization: Bearer ...", ou null. */
    public function autenticar(string $authorization): ?string
    {
        if (!preg_match('/^Bearer\s+(rtn_[a-f0-9]{48})$/i', trim($authorization), $m)) {
            return null;
        }

        $st = $this->pdo->prepare('SELECT id, agente FROM agente_chaves WHERE hash = ? AND revogada_em IS NULL');
        $st->execute([hash('sha256', strtolower($m[1]))]);
        $c = $st->fetch();

        if ($c === false) {
            return null;
        }

        $this->pdo->prepare('UPDATE agente_chaves SET ultimo_uso = ? WHERE id = ?')->execute([date(DATE_ATOM), $c['id']]);

        return (string) $c['agente'];
    }

    // ---------- protocolo ----------

    /** Uma mensagem JSON-RPC. Devolve a resposta, ou null para notificacao (sem id). */
    public function mensagem(mixed $msg, string $agente): ?array
    {
        if (!is_array($msg) || ($msg['jsonrpc'] ?? '') !== '2.0' || !is_string($msg['method'] ?? null)) {
            return self::erroRpc($msg['id'] ?? null, -32600, 'Requisição inválida.');
        }

        $id = $msg['id'] ?? null;
        $notificacao = !array_key_exists('id', $msg);
        $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

        try {
            $resultado = match ($msg['method']) {
                'initialize' => $this->inicializar($params, $agente),
                'ping' => new stdClass(),
                'tools/list' => ['tools' => $this->ferramentas($agente)],
                'tools/call' => $this->chamar($params, $agente),
                default => str_starts_with($msg['method'], 'notifications/') ? null : throw new BadMethodCallException('Método não suportado: ' . $msg['method']),
            };
        } catch (BadMethodCallException $e) {
            return $notificacao ? null : self::erroRpc($id, -32601, $e->getMessage());
        } catch (Throwable $e) {
            error_log('[rotina] mcp: ' . $e->getMessage());

            return $notificacao ? null : self::erroRpc($id, -32603, 'Erro interno.');
        }

        return $notificacao ? null : ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado];
    }

    public static function erroRpc(mixed $id, int $codigo, string $mensagem): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensagem]];
    }

    private function inicializar(array $params, string $agente): array
    {
        $pedida = (string) ($params['protocolVersion'] ?? '');
        $nome = $this->donos()[$agente] ?? $agente;
        $geral = $agente === self::ESCRITORIO
            ? 'Esta é a chave geral do Escritório: você vê e mexe nos pedidos de todos os agentes (use o campo "agente" em listar_pedidos para filtrar) e cuida das chaves deles com listar_chaves, gerar_chave e revogar_chave. Nunca mostre as chaves fora da configuração dos agentes. '
            : '';

        return [
            'protocolVersion' => in_array($pedida, self::VERSOES, true) ? $pedida : self::VERSOES[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'rotina', 'title' => 'Rotina (pedidos aos agentes)', 'version' => '1.0.0'],
            'instructions' => "Você é o agente \"{$nome}\" da Rotina. {$geral}Use listar_pedidos para ver a sua fila e ler_pedido antes de trabalhar. "
                . 'Marque comecar_pedido ao iniciar. Se faltar algum dado, use perguntar (nunca invente dado do cliente). '
                . 'Ao terminar, use entregar: a entrega vai para aprovação da equipe; nada vai ao ar sem um humano aprovar '
                . '(campanhas sempre em rascunho ou pausadas). Nunca imite fachada, equipe ou trabalho real do cliente com IA. '
                . 'Anexos são links (Google Drive).',
        ];
    }

    private function ferramentas(string $agente): array
    {
        $idPedido = ['pedido' => ['type' => 'string', 'description' => 'Código do pedido (ex.: PED-000123) ou o número.']];
        $geral = $agente === self::ESCRITORIO;
        $agentes = array_values(array_diff(array_keys($this->donos()), [self::ESCRITORIO]));
        $soAgente = ['type' => 'object', 'properties' => ['agente' => ['type' => 'string', 'enum' => $agentes]], 'required' => ['agente']];
        $extras = $geral ? [
            ['name' => 'listar_chaves', 'title' => 'Listar chaves dos agentes', 'description' => 'Situação e a chave por extenso de cada agente (para configurar o agente no OpenClaw).',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'gerar_chave', 'title' => 'Gerar ou trocar chave', 'description' => 'Cria uma chave nova para o agente. A anterior para de funcionar na hora.',
                'inputSchema' => $soAgente],
            ['name' => 'revogar_chave', 'title' => 'Revogar chave', 'description' => 'Corta o acesso do agente (fica sem chave).',
                'inputSchema' => $soAgente, 'annotations' => ['destructiveHint' => true]],
            // Agente Diretor (mapa do dono, 02/12/2026): avisos para o grupo do Video Maker (entrada na esteira e lembretes de 15/10/5 dias)
            ['name' => 'listar_avisos', 'title' => 'Avisos para os grupos', 'description' => 'Mensagens que a Rotina pede para mandar nos grupos do WhatsApp (hoje: grupo do Video Maker). Mande cada uma no grupo e depois chame marcar_aviso_enviado com o id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['todos' => ['type' => 'boolean', 'description' => 'true = inclui os já enviados (histórico).']]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'marcar_aviso_enviado', 'title' => 'Marcar aviso como enviado', 'description' => 'Depois de mandar o aviso no grupo, marca como enviado para não repetir.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'Id do aviso (de listar_avisos).']], 'required' => ['id']]],
        ] : [];

        // Esteira de Social Media (02/12/2026): o agente de Social Media (e o Escritorio) veem os posts do dia e entregam
        $esteira = in_array($agente, [self::ESCRITORIO, 'social_media'], true) ? [
            ['name' => 'listar_posts_do_dia', 'title' => 'Posts do dia (Esteira de Social Media)', 'description' => 'Os posts da semana dos clientes de um dia (padrão: hoje), com a etapa e a ficha do cliente (cores, logo, endereço, horário, WhatsApp, site). Trabalhe só nos que vierem com pode_trabalhar = true.',
                'inputSchema' => ['type' => 'object', 'properties' => ['dia' => ['type' => 'string', 'enum' => Rotina::DIAS, 'description' => 'Padrão: hoje.']]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'comecar_post', 'title' => 'Começar post', 'description' => 'Move o post para "Em produção".',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
            ['name' => 'post_falta_dado', 'title' => 'Falta dado', 'description' => 'Move o post para "Falta dado" e anota o que falta para a equipe ver.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'o_que_falta' => ['type' => 'string']], 'required' => ['id', 'o_que_falta']]],
            ['name' => 'entregar_post', 'title' => 'Entregar post para aprovação', 'description' => 'Manda o post para "Aprovação do designer" com o link da arte (Google Drive) e a legenda. Nada é publicado: a equipe aprova, manda ao cliente, agenda e publica.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'link_arte' => ['type' => 'string'], 'legenda' => ['type' => 'string', 'description' => 'Legenda pronta, com data e horário sugeridos no topo.'], 'arte_base64' => ['type' => 'string', 'description' => 'Opcional: a arte em JPG, PNG ou WebP (até 600 KB) em base64, para aparecer no cartão da Rotina.']], 'required' => ['id', 'link_arte', 'legenda']]],
            ['name' => 'post_etapa', 'title' => 'Espelhar etapa do post', 'description' => 'Espelha no cartão o que aconteceu fora da Rotina (ClickUp/VPS): com o cliente, ajuste, agendado, publicado ou cancelado. Use a semana que veio em listar_posts_do_dia/entregar_post.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'semana' => ['type' => 'string', 'description' => 'AAAA-MM-DD (segunda-feira da semana do post)'], 'etapa' => ['type' => 'string', 'enum' => Esteira::ETAPAS_DO_ESCRITORIO]], 'required' => ['id', 'semana', 'etapa']]],
            ['name' => 'adicionar_cliente_social', 'title' => 'Adicionar cliente à esteira de Social Media', 'description' => 'Coloca o cliente na esteira de Social Media (dia mais vazio, selo Re-Branding). Use quando o onboarding do ClickUp do cliente estiver feito/agendado/kickoff/entrega feita e o plano tiver social. Acha o cliente pelo clickup_id ou pelo nome; cria se não existir. Repetir não duplica. Cliente desligado não volta: responde desligado=true e não cria cartão.',
                'inputSchema' => ['type' => 'object', 'properties' => ['nome' => ['type' => 'string'], 'clickup_id' => ['type' => 'string'], 'plano' => ['type' => 'string', 'description' => 'Ex.: "Tráfego e Social Media" (só usado se o cliente for criado).']], 'required' => ['nome']]],
            ['name' => 'gerar_pesquisas_social', 'title' => 'Gerar pesquisas de satisfação do mês', 'description' => 'Cria (ou devolve, sem duplicar) a pesquisa de satisfação do mês de cada cliente de social e devolve o link de cada uma para a equipe mandar no grupo do cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['mes' => ['type' => 'string', 'description' => 'AAAA-MM']], 'required' => ['mes']]],
            ['name' => 'listar_respostas_pesquisa', 'title' => 'Respostas da pesquisa ainda não tratadas', 'description' => 'Respostas da pesquisa de satisfação que ainda não foram tratadas, com a nota e o que faltou para o 10.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'marcar_pesquisa_tratada', 'title' => 'Marcar resposta da pesquisa como tratada', 'description' => 'Registra o que foi feito com a resposta (até 500 caracteres) e tira da lista de pendentes.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'resumo' => ['type' => 'string']], 'required' => ['id', 'resumo']]],
        ] : [];

        // Esteira de Sites (09/12/2026): o Escritório e o agente dev_sites produzem e movem; o gestor decide pelos botões na tela
        $sites = in_array($agente, [self::ESCRITORIO, 'dev_sites'], true) && $this->sites !== null ? [
            ['name' => 'listar_sites', 'title' => 'Sites para fazer (Esteira de Sites)', 'description' => 'Cartões da Esteira de Sites que o escritório trabalha (sem Confirmar, Entregue e Não fazer), do prazo mais curto ao mais longo, com pendências, ações do gestor, links, a ficha do cliente e o briefing do gestor (extra.briefing: o_que, topo, referencias, gtm, outras). aguardando_briefing = true: o gestor ainda tem até aguardar_briefing_ate para incrementar o pedido; não ponha em produção (a Rotina recusa), trabalhe outro site.',
                'inputSchema' => ['type' => 'object', 'properties' => ['coluna' => ['type' => 'string', 'enum' => array_column(Sites::COLUNAS, 'id')]]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'site_mover', 'title' => 'Mover site', 'description' => 'Move o site para uma coluna do escritório (' . implode(', ', Sites::DO_ESCRITORIO) . '). Mandei ao cliente, Aprovado e Publiquei são botões do gestor. De "Confirmar" o escritório só põe "na_fila", e só para cliente novo (ficha em Novos com LP). "Falta dado" e "Com o cliente" pausam o prazo.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'coluna' => ['type' => 'string', 'enum' => Sites::DO_ESCRITORIO], 'nota' => ['type' => 'string', 'description' => 'O que foi feito (aparece na linha do tempo).']], 'required' => ['id', 'coluna']]],
            ['name' => 'site_dados', 'title' => 'Gravar links e rastreamento', 'description' => 'Grava o link da prévia, o link do ZIP, o domínio, o GTM (GTM-XXXX) e a situação do rastreamento (verde, amarelo, vermelho). Só os campos enviados mudam.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'previa' => ['type' => 'string'], 'zip' => ['type' => 'string'], 'dominio' => ['type' => 'string'], 'gtm' => ['type' => 'string'], 'rastreamento' => ['type' => 'string', 'enum' => ['verde', 'amarelo', 'vermelho', '']]], 'required' => ['id']]],
            ['name' => 'site_pendencias', 'title' => 'Pendências do site', 'description' => 'Troca a lista do que falta (o gestor vê no cartão e responde ali). Item com o mesmo texto mantém a resposta já dada (use reabrir: true quando a resposta não resolveu); lista vazia = nada falta.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'pendencias' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string'], 'quem' => ['type' => 'string', 'enum' => ['gestor', 'guilherme']], 'reabrir' => ['type' => 'boolean', 'description' => 'true = a resposta do gestor não resolveu: apaga a resposta e ele responde de novo']], 'required' => ['texto']]]], 'required' => ['id', 'pendencias']]],
            ['name' => 'site_respostas', 'title' => 'O que o gestor fez', 'description' => 'Botões que o gestor apertou (fazer, já tem site, mandei ao cliente, aprovado, pedir ajuste com o texto, publiquei), o briefing do gestor (acao briefing, com os campos em "briefing": grave na ficha e use no site; o GTM dele substitui o da agência) e respostas de pendência ainda não tratadas. Trate cada uma e chame site_marcar_tratado.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'site_marcar_tratado', 'title' => 'Marcar como tratado', 'description' => 'Depois de tratar uma ação ou resposta do gestor (id que veio em site_respostas).',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'id do site'], 'item' => ['type' => 'string', 'description' => 'id da ação']], 'required' => ['id', 'item']]],
        ] : [];

        // Perfil da Empresa no Google (15/12/2026): só a chave geral do Escritório; o gestor aplica e confere pelos botões na tela
        $google = $agente === self::ESCRITORIO && $this->perfilGoogle !== null ? [
            ['name' => 'listar_google', 'title' => 'Perfis para otimizar (Perfil Google)', 'description' => 'Cartões da esteira do Perfil da Empresa no Google que o escritório trabalha (sem Otimizado e Não fazer), do prazo mais curto ao mais longo, com proposta, pendências, ações do gestor e o que a Rotina sabe do cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['coluna' => ['type' => 'string', 'enum' => array_column(PerfilGoogle::COLUNAS, 'id')]]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'google_mover', 'title' => 'Mover perfil', 'description' => 'Move o cartão para uma coluna do escritório (' . implode(', ', PerfilGoogle::DO_ESCRITORIO) . '). "Proposta pronta" só com a proposta gravada; "Otimizado" só depois do Apliquei do gestor. "Falta acesso" pausa o prazo.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'coluna' => ['type' => 'string', 'enum' => PerfilGoogle::DO_ESCRITORIO], 'nota' => ['type' => 'string', 'description' => 'O que foi feito (aparece na linha do tempo).']], 'required' => ['id', 'coluna']]],
            ['name' => 'google_proposta', 'title' => 'Gravar a proposta do perfil', 'description' => 'Troca a proposta inteira (o gestor vê item a item, com Copiar e caixinha de feito). Ids: ' . implode(', ', PerfilGoogle::ITENS) . '. Nome, categoria_principal e endereco são sempre modo manual. Item com o mesmo texto mantém o feito.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'itens' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'enum' => PerfilGoogle::ITENS], 'titulo' => ['type' => 'string'], 'texto' => ['type' => 'string'], 'modo' => ['type' => 'string', 'enum' => ['api', 'manual']]], 'required' => ['id', 'titulo', 'texto', 'modo']]]], 'required' => ['id', 'itens']]],
            ['name' => 'google_pendencias', 'title' => 'Pendências do perfil', 'description' => 'Troca a lista do que falta (o gestor responde no cartão). Item com o mesmo texto mantém a resposta (reabrir: true quando a resposta não resolveu); lista vazia = nada falta.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'pendencias' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string'], 'quem' => ['type' => 'string', 'enum' => ['gestor', 'guilherme']], 'reabrir' => ['type' => 'boolean']], 'required' => ['texto']]]], 'required' => ['id', 'pendencias']]],
            ['name' => 'google_respostas', 'title' => 'O que o gestor fez no perfil', 'description' => 'Botões que o gestor apertou (apliquei, conferi, não fazer com o motivo) e respostas de pendência ainda não tratadas. Trate cada uma e chame google_marcar_tratado.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'google_marcar_tratado', 'title' => 'Marcar como tratado (perfil)', 'description' => 'Depois de tratar uma ação ou resposta do gestor (id que veio em google_respostas).',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'id do cartão'], 'item' => ['type' => 'string', 'description' => 'id da ação']], 'required' => ['id', 'item']]],
        ] : [];

        // Onboarding com as informações do cliente (16/12/2026): só a chave geral do Escritório
        $txt = static fn (string $d): array => ['type' => 'string', 'description' => $d];
        $onboarding = $agente === self::ESCRITORIO && $this->onboarding !== null ? [
            ['name' => 'listar_onboarding', 'title' => 'Cartões de onboarding', 'description' => 'O que o escritório faz no onboarding: "ler" = cartões com anotações da reunião ainda não lidas (ou editadas depois da leitura); "montar_ficha" = onboarding feito, leitura em dia e pasta do cliente ainda não montada.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'onboarding_leitura', 'title' => 'Gravar a leitura das anotações', 'description' => 'O que o escritório entendeu das anotações. Campos: ' . implode(', ', Onboarding::CAMPOS_LEITURA) . '. Os campos ' . implode(', ', Onboarding::CAMPOS_FICHA_LEITURA) . ' preenchem a ficha do cliente no "Feito" (só o que estiver vazio): estado como sigla (CE), site como endereço, plataformas como lista (Google Ads, Meta Ads). Deixe vazio o que não estiver nas anotações. Nada inventado: o que não está nas anotações vira item em "falta". Recusa CPF, número de cartão e senha. Campos corrigidos pela equipe e faltas já respondidas são mantidos.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'campos' => ['type' => 'object', 'properties' => array_fill_keys(Onboarding::CAMPOS_LEITURA, ['type' => 'string'])],
                    'falta' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string'], 'quem' => ['type' => 'string', 'enum' => ['gestor', 'guilherme', 'cliente']]], 'required' => ['texto']]],
                    'boas_vindas' => $txt('Mensagem de boas-vindas pronta para a equipe mandar ao cliente.'), 'notas_em' => $txt('Versão das anotações lida (campo notas_em do listar_onboarding).')], 'required' => ['id', 'campos', 'falta', 'boas_vindas', 'notas_em']]],
            ['name' => 'onboarding_ficha', 'title' => 'Ficha montada', 'description' => 'Avisa que a pasta clientes/<slug>/ (ficha, estratégia, boas-vindas) foi montada. Grava o slug no cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'slug' => $txt('Pasta do cliente: letras minúsculas, números e hífens.')], 'required' => ['id', 'slug']]],
            ['name' => 'criar_onboarding', 'title' => 'Criar cartão de onboarding', 'description' => 'Cliente novo pelo WhatsApp: cria o cartão na aba Onboarding da Rotina. Gestor pelo nome (sem gestor_nome, vale quem mandou, se for gestor). Nome repetido reaproveita o cadastro que ainda não teve onboarding.',
                'inputSchema' => ['type' => 'object', 'properties' => ['nome' => $txt('Nome do cliente.'), 'gestor_nome' => $txt('Gestor do cliente.'), 'quem_nome' => $txt('Quem mandou no WhatsApp.'),
                    'entregavel' => $txt('Plano, como na lista de entregáveis da Rotina (ex.: Tráfego + LP).'), 'orcamento' => $txt('Orçamento de anúncios (ex.: R$ 1.500 por mês).'), 'notas' => $txt('Anotações da reunião, se vieram.')],
                    'required' => ['nome', 'quem_nome', 'entregavel', 'orcamento']]],
        ] : [];

        $whats = ['name' => 'registrar_pedido_whatsapp', 'title' => 'Registrar pedido do WhatsApp', 'description' => 'Lança na Rotina um pedido que chegou pelo WhatsApp, para aparecer na aba Agentes (fila, aprovação, entregues). Serve também para pedidos antigos: informe o status e a data. Cliente só é vinculado se o nome bater com um cadastrado.',
            'inputSchema' => ['type' => 'object', 'properties' => ($geral ? ['agente' => ['type' => 'string', 'enum' => $agentes, 'description' => 'Agente que vai fazer.']] : []) + [
                'pedido' => ['type' => 'string', 'description' => 'O que foi pedido, como veio no WhatsApp.'],
                'cliente' => ['type' => 'string', 'description' => 'Nome do cliente, como cadastrado na Rotina.'],
                'solicitante' => ['type' => 'string', 'description' => 'Quem pediu no WhatsApp (nome).'],
                'tipo' => ['type' => 'string', 'description' => 'Tipo do pedido (padrão: outro).'],
                'prioridade' => ['type' => 'string', 'enum' => array_keys(Pedidos::PRIORIDADES)],
                'prazo' => ['type' => 'string', 'description' => 'AAAA-MM-DD'],
                'quando' => ['type' => 'string', 'description' => 'Data do pedido no WhatsApp, AAAA-MM-DD (padrão: hoje).'],
                'status' => ['type' => 'string', 'enum' => ['a_fazer', 'fazendo', 'para_aprovacao', 'concluido'], 'description' => 'Situação atual (padrão: a_fazer).'],
            ], 'required' => $geral ? ['agente', 'pedido'] : ['pedido']]];

        $retorno = $geral ? [['name' => 'atualizar_pedido_whatsapp', 'title' => 'Retorno do WhatsApp num pedido', 'description' => 'Lança num pedido que JÁ EXISTE o que a equipe mandou pelo WhatsApp. resposta = responde a pergunta do escritório (pedido em "Falta informação"; volta para a fila). ajuste = pede mudança no que foi entregue (Para aprovação ou Concluído; vai para "Ajuste"). complemento = informação a mais (link, foto, detalhe) num pedido ainda não entregue. prioridade = muda a prioridade de um pedido ainda não entregue (informe o campo prioridade; "máxima" = urgente). Fica na linha do tempo com o nome de quem mandou.',
            'inputSchema' => ['type' => 'object', 'properties' => $idPedido + [
                'acao' => ['type' => 'string', 'enum' => ['resposta', 'ajuste', 'complemento', 'prioridade']],
                'prioridade' => ['type' => 'string', 'enum' => array_keys(Pedidos::PRIORIDADES), 'description' => 'Só na ação prioridade: a nova prioridade.'],
                'texto' => ['type' => 'string', 'description' => 'O que a pessoa disse, com as palavras dela (e links/caminhos dos anexos).'],
                'quem' => ['type' => 'string', 'description' => 'Nome de quem mandou no WhatsApp.'],
            ], 'required' => ['pedido', 'acao', 'texto', 'quem']]]] : [];

        $contaGoogle = $geral ? [['name' => 'definir_conta_google', 'title' => 'Gravar conta Google Ads do cliente', 'description' => 'Grava o ID da conta Google Ads (10 números) no cadastro do cliente. Preenche quando está vazio; se o cliente já tem OUTRA conta, só troca com substituir: true (confirme antes com o gestor).',
            'inputSchema' => ['type' => 'object', 'properties' => ['cliente_id' => ['type' => 'integer'], 'google_ads_id' => ['type' => 'string', 'description' => '123-456-7890 ou 1234567890'], 'substituir' => ['type' => 'boolean']], 'required' => ['cliente_id', 'google_ads_id']]]] : [];

        // Perfil do Instagram (21/12/2026): só a chave geral do Escritório; a API do Instagram só lê, quem aplica é o gestor
        $instagram = $agente === self::ESCRITORIO && $this->perfilInstagram !== null ? [
            ['name' => 'listar_instagram', 'title' => 'Perfis para ajustar (Perfil Instagram)', 'description' => 'Cartões da esteira do Perfil do Instagram que o escritório trabalha (sem Otimizado e Não fazer), do prazo mais curto ao mais longo, com proposta, pendências, ações do gestor, itens_feitos / itens_faltando e o que a Rotina sabe do cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['coluna' => ['type' => 'string', 'enum' => array_column(PerfilInstagram::COLUNAS, 'id')]]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'instagram_mover', 'title' => 'Mover perfil do Instagram', 'description' => 'Move o cartão para uma coluna do escritório (' . implode(', ', PerfilInstagram::DO_ESCRITORIO) . '). "Proposta pronta" só com a proposta gravada; "Otimizado" só depois do Apliquei do gestor e com todos os itens marcados (menos o "antes"). "Falta acesso" pausa o prazo. "Não fazer" é só do gestor. O Instagram não é editado pela API: quem aplica é o gestor.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'coluna' => ['type' => 'string', 'enum' => PerfilInstagram::DO_ESCRITORIO], 'nota' => ['type' => 'string', 'description' => 'O que foi feito (aparece na linha do tempo).']], 'required' => ['id', 'coluna']]],
            ['name' => 'instagram_proposta', 'title' => 'Gravar a proposta do Instagram', 'description' => 'Troca a proposta inteira (o gestor vê item a item, com Copiar e caixinha de feito; o "antes" é só leitura). Ids: ' . implode(', ', PerfilInstagram::ITENS) . '. Todos modo manual. Item com o mesmo texto mantém o "feito" do gestor.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'itens' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'enum' => PerfilInstagram::ITENS], 'titulo' => ['type' => 'string'], 'texto' => ['type' => 'string'], 'modo' => ['type' => 'string', 'enum' => ['manual']]], 'required' => ['id', 'titulo', 'texto', 'modo']]]], 'required' => ['id', 'itens']]],
            ['name' => 'instagram_pendencias', 'title' => 'Pendências do perfil do Instagram', 'description' => 'Troca a lista do que falta (o gestor responde no cartão). Item com o mesmo texto mantém a resposta (reabrir: true quando a resposta não resolveu); lista vazia = nada falta.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'pendencias' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string'], 'quem' => ['type' => 'string', 'enum' => ['gestor', 'guilherme']], 'reabrir' => ['type' => 'boolean']], 'required' => ['texto']]]], 'required' => ['id', 'pendencias']]],
            ['name' => 'instagram_respostas', 'title' => 'O que o gestor fez no Instagram', 'description' => 'Botões que o gestor apertou (apliquei, conferi, não fazer com o motivo) e respostas de pendência ainda não tratadas. Trate cada uma e chame instagram_marcar_tratado.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'instagram_marcar_tratado', 'title' => 'Marcar como tratado (Instagram)', 'description' => 'Depois de tratar uma ação ou resposta do gestor (id que veio em instagram_respostas).',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => 'id do cartão'], 'item' => ['type' => 'string', 'description' => 'id da ação']], 'required' => ['id', 'item']]],
        ] : [];

        $vincular = $geral ? [['name' => 'vincular_cliente_pedido', 'title' => 'Ligar pedido ao cliente', 'description' => 'Liga um pedido (de WhatsApp, com nome de cliente que não bateu) ao cliente certo do cadastro, para o gestor do cliente poder aprovar. Pedido que já tem outro cliente só troca com substituir: true.',
            'inputSchema' => ['type' => 'object', 'properties' => $idPedido + ['cliente_id' => ['type' => 'integer'], 'substituir' => ['type' => 'boolean']], 'required' => ['pedido', 'cliente_id']]]] : [];

        return [...$this->ferramentasPedidos($idPedido, $geral, $agentes), $whats, ...$retorno, ...$contaGoogle, ...$vincular, ...$esteira, ...$sites, ...$google, ...$instagram, ...$onboarding, ...$extras, ...$this->ferramentasAnalise($agente), ...$this->ferramentasGravacoes($agente)];
    }

    private function ferramentasPedidos(array $idPedido, bool $geral, array $agentes): array
    {
        $filtroAgente = $geral ? ['agente' => ['type' => 'string', 'enum' => $agentes, 'description' => 'Só os pedidos deste agente.']] : [];

        return [
            ['name' => 'listar_pedidos', 'title' => 'Listar meus pedidos', 'description' => ($geral ? 'Lista os pedidos de todos os agentes.' : 'Lista os pedidos feitos a este agente.') . ' Por padrão só os abertos (a fazer, fazendo, falta informação, ajuste, para aprovação).',
                'inputSchema' => ['type' => 'object', 'properties' => $filtroAgente + [
                    'status' => ['type' => 'string', 'enum' => array_keys(Pedidos::STATUS), 'description' => 'Filtra por um status.'],
                    'incluir_encerrados' => ['type' => 'boolean', 'description' => 'Inclui concluídos e cancelados.'],
                ]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'ler_pedido', 'title' => 'Ler pedido', 'description' => 'Tudo do pedido: campos do formulário, prazo, prioridade, linha do tempo (perguntas, respostas, ajustes pedidos) e a ficha do cliente para os agentes.',
                'inputSchema' => ['type' => 'object', 'properties' => $idPedido, 'required' => ['pedido']], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'comecar_pedido', 'title' => 'Começar pedido', 'description' => 'Marca o pedido como "Fazendo".',
                'inputSchema' => ['type' => 'object', 'properties' => $idPedido + ['mensagem' => ['type' => 'string', 'description' => 'Recado opcional para a equipe.']], 'required' => ['pedido']]],
            ['name' => 'perguntar', 'title' => 'Perguntar à equipe', 'description' => 'Falta informação: a pergunta aparece no pedido e ele fica "Falta informação" até a equipe responder.',
                'inputSchema' => ['type' => 'object', 'properties' => $idPedido + ['pergunta' => ['type' => 'string']], 'required' => ['pedido', 'pergunta']]],
            ['name' => 'entregar', 'title' => 'Entregar para aprovação', 'description' => 'Envia o resultado (nova versão). O pedido vai para "Para aprovação": a equipe aprova, pede ajuste ou cancela. Nada vai ao ar sem aprovação.',
                'inputSchema' => ['type' => 'object', 'properties' => $idPedido + [
                    'resumo' => ['type' => 'string', 'description' => 'O que foi feito.'],
                    'arquivos' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nome' => ['type' => 'string'], 'url' => ['type' => 'string']], 'required' => ['url']], 'description' => 'Links do Google Drive.'],
                    'links' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nome' => ['type' => 'string'], 'url' => ['type' => 'string']], 'required' => ['url']], 'description' => 'Outros links (prévia, campanha em rascunho).'],
                    'textos' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Textos prontos (legendas, copies).'],
                    'checklist' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'O que a equipe deve conferir antes de aprovar.'],
                ], 'required' => ['pedido', 'resumo']]],
            ['name' => 'anexar_arquivos', 'title' => 'Anexar arquivos à entrega', 'description' => 'Anexa arquivos (links do Google Drive) à entrega atual, sem nova versão e sem mudar o status. Imagem e vídeo aparecem em miniatura no cartão da aba Agentes, com player e botão Baixar no pedido. O nome precisa ter a extensão (ex.: arte-01.png, reels.mp4).',
                'inputSchema' => ['type' => 'object', 'properties' => $idPedido + [
                    'arquivos' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nome' => ['type' => 'string'], 'url' => ['type' => 'string']], 'required' => ['url']], 'description' => 'Links dos arquivos no Google Drive.'],
                ], 'required' => ['pedido', 'arquivos']]],
        ];
    }

    /** Análise do dia (03/12/2026): só a chave gestor_trafego (o escritório que faz a análise dos gestores) vê essas ferramentas. */
    private function ferramentasAnalise(string $agente): array
    {
        if ($agente !== self::GESTOR_TRAFEGO) {
            return [];
        }

        $nada = ['type' => 'object', 'properties' => new stdClass()];
        $data = ['type' => 'string', 'description' => 'AAAA-MM-DD.'];

        return [
            ['name' => 'listar_clientes', 'title' => 'Clientes da rotina (Análise do dia)', 'description' => 'Todos os clientes da Rotina em situação de rotina (ativo, alerta, churn), com gestor, dias, turno, orçamento, situação (status) e IDs das contas (meta_conta_id, google_ads_id), para ligar com as fichas do escritório.',
                'inputSchema' => $nada, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'listar_clientes_do_dia', 'title' => 'Clientes do dia (Análise do dia)', 'description' => 'Clientes da rotina (ativo, alerta, churn) que têm o dia da semana da data (padrão: hoje), com situação e IDs das contas.',
                'inputSchema' => ['type' => 'object', 'properties' => ['data' => $data]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'listar_saidas', 'title' => 'Clientes que saíram da carteira (Minha semana)', 'description' => 'Clientes que o gestor marcou como "saiu" desde a data (AAAA-MM-DD, horário de Brasília), com o motivo, quem registrou e quando. Mais recentes primeiro.',
                'inputSchema' => ['type' => 'object', 'properties' => ['desde' => $data], 'required' => ['desde']], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'publicar_analises', 'title' => 'Publicar análises do dia', 'description' => 'Grava (ou substitui) as análises de uma data, até 3 sugestões por cliente (otm, criativo, verba, manual; no máximo uma de cada tipo, texto de até 300 caracteres). Republicar mantém as decisões que o gestor já tomou. Lote com erro não grava nada.',
                'inputSchema' => ['type' => 'object', 'properties' => ['data' => $data, 'analises' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'cliente_id' => ['type' => 'integer'],
                    'nivel' => ['type' => 'string', 'enum' => Analise::NIVEIS],
                    'campanha_ativa' => ['type' => 'boolean'],
                    'dados' => ['type' => 'object', 'description' => 'Números e blocos da análise (até 20 KB).'],
                    'sugestoes' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'object', 'properties' => [
                        'tipo' => ['type' => 'string', 'enum' => Analise::TIPOS],
                        'texto' => ['type' => 'string', 'maxLength' => 300],
                        'dados' => ['type' => 'object'],
                    ], 'required' => ['tipo', 'texto']]],
                ], 'required' => ['cliente_id', 'nivel']]]], 'required' => ['data', 'analises']]],
            ['name' => 'listar_decisoes', 'title' => 'Decisões dos gestores', 'description' => 'Decisões que o gestor tomou e o escritório ainda não tratou, e orçamentos confirmados na tela ainda não gravados na ficha.',
                'inputSchema' => $nada, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'marcar_decisao', 'title' => 'Marcar decisão tratada', 'description' => 'Depois de tratar a decisão: executada ou falhou (OTM aprovada) ou registrada (criativo, verba, manual, ignorada).',
                'inputSchema' => ['type' => 'object', 'properties' => ['codigo' => ['type' => 'string'], 'resultado' => ['type' => 'string', 'enum' => ['executada', 'falhou', 'registrada']], 'texto' => ['type' => 'string', 'description' => 'O que foi feito ou por que falhou.']], 'required' => ['codigo', 'resultado']]],
            ['name' => 'marcar_orcamento_lido', 'title' => 'Marcar orçamento como lido', 'description' => 'Depois de gravar o orçamento confirmado na ficha do cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
        ];
    }

    // ---------- Gravações com o videomaker (09/12/2026) ----------

    /** Só a chave geral (Diretor) vê estas ferramentas. O pedido fica aguardando o videomaker; nada vai para o cliente. */
    private function ferramentasGravacoes(string $agente): array
    {
        if ($agente !== self::ESCRITORIO) {
            return [];
        }

        $nada = ['type' => 'object', 'properties' => new stdClass()];
        $id = ['type' => 'integer', 'description' => 'Id da gravação.'];
        $txt = static fn (string $d): array => ['type' => 'string', 'description' => $d];
        $aviso = ' O pedido fica aguardando o videomaker (Saulo) confirmar; nada vai para o cliente.';

        return [
            ['name' => 'turnos_livres_video', 'title' => 'Turnos livres do videomaker', 'description' => 'Turnos (manhã/tarde) de amanhã até 21 dias, segunda a sexta, livres ou ocupados (gravação ou agenda do Google), e se a agenda está desatualizada.',
                'inputSchema' => $nada, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'pedir_gravacao', 'title' => 'Pedir gravação', 'description' => 'Cria o pedido de gravação com o videomaker em nome de um gestor (pedido_por_nome).' . $aviso,
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'cliente_id' => ['type' => 'integer', 'description' => 'Use buscar_cliente para achar o id.'], 'data' => $txt('AAAA-MM-DD'), 'turno' => ['type' => 'string', 'enum' => ['manha', 'tarde']],
                    'roteiro_link' => $txt('Link do roteiro (Google Drive).'), 'roteiro_escritorio' => ['type' => 'boolean', 'description' => 'true = o escritório escreve o roteiro.'],
                    'referencia_link' => $txt('Link de referência.'), 'local' => $txt('Local da gravação.'), 'observacao' => $txt('Observação.'),
                    'pedido_por_nome' => $txt('Nome de quem pediu, como cadastrado na Rotina (gestor do cliente).'),
                ], 'required' => ['cliente_id', 'data', 'turno', 'pedido_por_nome']]],
            ['name' => 'listar_gravacoes', 'title' => 'Listar gravações', 'description' => 'Lista todas as gravações, com links e detalhes.',
                'inputSchema' => ['type' => 'object', 'properties' => ['estado' => $txt('aguardando, confirmada, recusada ou cancelada.'), 'de' => $txt('AAAA-MM-DD'), 'ate' => $txt('AAAA-MM-DD')]], 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'responder_gravacao', 'title' => 'Responder gravação', 'description' => 'Confirma ou recusa em nome do videomaker. Só o videomaker pode responder.' . $aviso,
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => $id, 'acao' => ['type' => 'string', 'enum' => ['confirmar', 'recusar']], 'motivo' => $txt('Motivo (obrigatório ao recusar).'), 'quem_nome' => $txt('Nome de quem responde.')], 'required' => ['id', 'acao', 'quem_nome']]],
            ['name' => 'cancelar_gravacao', 'title' => 'Cancelar gravação', 'description' => 'Cancela a gravação (avisa o videomaker no privado). Nada vai para o cliente.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => $id, 'motivo' => $txt('Motivo.'), 'quem_nome' => $txt('Nome de quem cancela.')], 'required' => ['id', 'motivo', 'quem_nome']], 'annotations' => ['destructiveHint' => true]],
            ['name' => 'pendencias_gravacao', 'title' => 'Pendências de gravação do escritório', 'description' => 'Eventos do Google a criar/apagar e roteiros que o escritório precisa escrever.',
                'inputSchema' => $nada, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'anexar_roteiro_gravacao', 'title' => 'Anexar roteiro', 'description' => 'O escritório entrega o roteiro (link do Drive) de uma gravação que estava esperando por ele.',
                'inputSchema' => ['type' => 'object', 'properties' => ['id' => $id, 'link' => $txt('Link do roteiro.')], 'required' => ['id', 'link']]],
            ['name' => 'buscar_cliente', 'title' => 'Buscar cliente', 'description' => 'Acha clientes ativos pelo nome (trecho, sem acento e sem caixa): até 5, com id e gestor.',
                'inputSchema' => ['type' => 'object', 'properties' => ['nome' => $txt('Trecho do nome.')], 'required' => ['nome']], 'annotations' => ['readOnlyHint' => true]],
        ];
    }

    /** Gravações: só a chave geral. */
    private function soGravacoes(string $agente, callable $fn): array
    {
        if ($agente !== self::ESCRITORIO || $this->gravacoes === null) {
            throw new InvalidArgumentException('Ferramenta só da chave geral do Escritório.');
        }

        return $fn($this->gravacoes);
    }

    /** Minúsculas, sem acento (composto ou decomposto), sem espaços sobrando. */
    private static function semAcentoGravacoes(string $s): string
    {
        $s = (string) preg_replace('/\p{Mn}/u', '', strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
            'Á' => 'a', 'À' => 'a', 'Ã' => 'a', 'Â' => 'a', 'É' => 'e', 'Ê' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ú' => 'u', 'Ç' => 'c']));

        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($s)));
    }

    /** Usuário ativo da Rotina pelo nome. Nome inteiro único vence; senão o primeiro nome precisa ser único. */
    private function pessoaPorNome(string $nome): array
    {
        $alvo = self::semAcentoGravacoes($nome);
        $inteiros = [];
        $primeiros = [];

        if ($alvo !== '') {
            foreach ($this->pdo->query('SELECT id, nome, papel FROM usuarios WHERE ativo = 1')->fetchAll() as $u) {
                $completo = self::semAcentoGravacoes((string) $u['nome']);

                if ($completo === $alvo) {
                    $inteiros[] = $u;
                } elseif (explode(' ', $completo)[0] === $alvo) {
                    $primeiros[] = $u;
                }
            }
        }

        $achados = count($inteiros) === 1 ? $inteiros : [...$inteiros, ...$primeiros];

        if ($achados === []) {
            throw new InvalidArgumentException('pessoa não encontrada na Rotina: ' . trim($nome));
        }

        if (count($achados) > 1) {
            throw new InvalidArgumentException('nome ambíguo na Rotina: ' . trim($nome) . ' (' . implode(', ', array_column($achados, 'nome')) . ')');
        }

        return ['id' => (int) $achados[0]['id'], 'nome' => (string) $achados[0]['nome'], 'papel' => (string) $achados[0]['papel']];
    }

    /** Clientes que não estão desligados, por trecho do nome (sem acento e sem caixa): até 5. */
    private function buscarCliente(string $nome): array
    {
        $alvo = self::semAcentoGravacoes($nome);

        if ($alvo === '') {
            throw new InvalidArgumentException('informe o nome do cliente');
        }

        $r = [];
        $st = $this->pdo->query("SELECT c.id, c.nome, u.nome AS gestor_nome FROM clientes c LEFT JOIN usuarios u ON u.id = c.gestor_id WHERE c.status != 'desligado' AND c.em_onboarding = 0 ORDER BY c.nome");

        foreach ($st->fetchAll() as $c) {
            if (str_contains(self::semAcentoGravacoes((string) $c['nome']), $alvo)) {
                $r[] = ['id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'gestor_nome' => $c['gestor_nome'] === null ? null : (string) $c['gestor_nome']];
            }

            if (count($r) === 5) {
                break;
            }
        }

        return $r;
    }

    /** Ferramentas da Análise do dia: só a chave gestor_trafego. */
    private function soAnalise(string $agente, callable $fn): array
    {
        if ($agente !== self::GESTOR_TRAFEGO || $this->analise === null) {
            throw new InvalidArgumentException('Ferramenta só do agente Gestor de Tráfego.');
        }

        return $fn($this->analise);
    }

    /** Ferramentas da Esteira de Sites: so o Escritorio e o agente dev_sites. */
    private function soSites(string $agente, callable $fn): array
    {
        if (!in_array($agente, [self::ESCRITORIO, 'dev_sites'], true) || $this->sites === null) {
            throw new InvalidArgumentException('Ferramenta só do Escritório e do agente Dev Sites.');
        }

        return $fn($this->sites);
    }

    /** Ferramentas do Onboarding: so a chave geral do Escritorio. */
    private function soOnboarding(string $agente, callable $fn): array
    {
        if ($agente !== self::ESCRITORIO || $this->onboarding === null) {
            throw new InvalidArgumentException('Ferramenta só da chave geral do Escritório.');
        }

        return $fn($this->onboarding);
    }

    /** "novo cliente:" pelo WhatsApp: acha o gestor e o plano pelos nomes e cria o cartao como admin. */
    private function criarOnboarding(Onboarding $o, array $a): array
    {
        $gestorNome = trim((string) ($a['gestor_nome'] ?? ''));
        $gestor = $this->pessoaPorNome($gestorNome !== '' ? $gestorNome : (string) ($a['quem_nome'] ?? ''));

        if (!in_array($gestor['papel'], ['gestor', 'admin'], true)) {
            throw new InvalidArgumentException($gestorNome !== '' ? $gestor['nome'] . ' não é gestor na Rotina.' : 'Diga quem é o gestor do cliente (gestor_nome).');
        }

        $alvo = self::semAcentoGravacoes((string) ($a['entregavel'] ?? ''));
        $planos = $this->clientes->entregaveis();
        $plano = array_values(array_filter($planos, static fn (array $p): bool => self::semAcentoGravacoes((string) $p['nome']) === $alvo));

        if ($plano === []) {
            throw new InvalidArgumentException('plano não encontrado na Rotina: ' . trim((string) ($a['entregavel'] ?? '')) . ' (opções: ' . implode(', ', array_column($planos, 'nome')) . ')');
        }

        $r = $o->novoCartao(Nucleo::sistema(), ['nome' => (string) ($a['nome'] ?? ''), 'gestor_id' => $gestor['id'], 'entregaveis' => (string) $plano[0]['id'],
            'orcamento' => (string) ($a['orcamento'] ?? ''), 'notas' => (string) ($a['notas'] ?? '')]);

        return $r + ['gestor' => $gestor['nome'], 'link' => '/onboarding?cartao=' . $r['id']];
    }

    /** Ferramentas do Perfil Google: so a chave geral do Escritorio. */
    private function soGoogle(string $agente, callable $fn): array
    {
        if ($agente !== self::ESCRITORIO || $this->perfilGoogle === null) {
            throw new InvalidArgumentException('Ferramenta só da chave geral do Escritório.');
        }

        return $fn($this->perfilGoogle);
    }

    /** Ferramentas do Perfil Instagram: so a chave geral do Escritorio (21/12/2026). */
    private function soInstagram(string $agente, callable $fn): array
    {
        if ($agente !== self::ESCRITORIO || $this->perfilInstagram === null) {
            throw new InvalidArgumentException('Ferramenta só da chave geral do Escritório.');
        }

        return $fn($this->perfilInstagram);
    }

    /** Ferramentas da Esteira de Social Media: so o agente de Social Media e o Escritorio. */
    private function soSocial(string $agente, callable $fn): array
    {
        if (!in_array($agente, [self::ESCRITORIO, 'social_media'], true) || $this->esteira === null) {
            throw new InvalidArgumentException('Ferramenta só do agente de Social Media.');
        }

        return $fn();
    }

    private function diaDeHoje(): string
    {
        $n = (int) (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('N');

        return $n <= 5 ? Rotina::DIAS[$n - 1] : 'segunda';
    }

    private function chamar(array $params, string $agente): array
    {
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $geral = $agente === self::ESCRITORIO;
        $ferramenta = (string) ($params['name'] ?? '');

        if (!$geral && in_array($ferramenta, ['listar_chaves', 'gerar_chave', 'revogar_chave', 'listar_avisos', 'marcar_aviso_enviado'], true)) {
            $ferramenta = '?';
        }

        try {
            $dados = match ($ferramenta) {
                'listar_pedidos' => $this->listar($agente, $args),
                'ler_pedido' => $this->ler($agente, $args),
                'comecar_pedido' => $this->acao($agente, $args, fn (int $id, string $nome) => $this->pedidos->agenteStatus($id, 'fazendo', $nome, (string) ($args['mensagem'] ?? ''))),
                'perguntar' => $this->acao($agente, $args, fn (int $id, string $nome) => $this->pedidos->agentePerguntar($id, (string) ($args['pergunta'] ?? ''), $nome)),
                'entregar' => $this->acao($agente, $args, fn (int $id, string $nome) => ['versao' => $this->pedidos->agenteEntregar($id, $args, $nome)]),
                'anexar_arquivos' => $this->acao($agente, $args, fn (int $id, string $nome) => ['anexados' => $this->pedidos->agenteAnexar($id, (array) ($args['arquivos'] ?? []), $nome)]),
                'registrar_pedido_whatsapp' => (function () use ($args, $agente, $geral): array {
                    $args['agente'] = $geral ? (string) ($args['agente'] ?? '') : $agente;
                    $id = $this->pedidos->registrarWhatsapp($args, ($this->donos()[$args['agente']] ?? $args['agente']) . ($geral ? ' (pelo Escritório)' : ''));
                    $p = $this->pedidos->obter(Nucleo::sistema(), $id);

                    return ['ok' => true, 'pedido' => $p['codigo'], 'status' => $p['status'], 'cliente' => $p['cliente_nome'], 'cliente_vinculado' => $p['cliente_id'] !== null];
                })(),
                'definir_conta_google' => $geral
                    ? ['ok' => true] + $this->clientes->definirContaGoogle((int) ($args['cliente_id'] ?? 0), (string) ($args['google_ads_id'] ?? ''), !empty($args['substituir']))
                    : throw new RuntimeException('Ferramenta desconhecida: definir_conta_google'),
                'vincular_cliente_pedido' => $geral ? $this->acao($agente, $args, fn (int $id): array => $this->pedidos->vincularCliente($id, (int) ($args['cliente_id'] ?? 0), !empty($args['substituir'])))
                    : throw new RuntimeException('Ferramenta desconhecida: vincular_cliente_pedido'),
                'atualizar_pedido_whatsapp' => $geral ? $this->acao($agente, $args, function (int $id) use ($args): array {
                    $quem = trim((string) ($args['quem'] ?? ''));
                    $usuario = null;
                    try {
                        $u = $quem !== '' ? $this->pessoaPorNome($quem) : null;
                        if ($u !== null) {
                            [$quem, $usuario] = [(string) $u['nome'], (int) $u['id']];
                        }
                    } catch (Throwable) {
                        // nome fora da Rotina ou ambíguo: fica o nome como veio do WhatsApp
                    }

                    return ['registrado' => $this->pedidos->retornoWhatsapp($id, (string) ($args['acao'] ?? ''), (string) ($args['texto'] ?? ''), $quem, $usuario, (string) ($args['prioridade'] ?? ''))];
                }) : throw new RuntimeException('Ferramenta desconhecida: atualizar_pedido_whatsapp'),
                'listar_posts_do_dia' => $this->soSocial($agente, function () use ($args): array {
                    try {
                        $this->esteira?->novoCiclo(new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')));
                    } catch (Throwable $e) {
                        error_log('[rotina] mcp: virada da esteira falhou: ' . $e->getMessage()); // a lista sai mesmo assim
                    }

                    return ['dia' => (string) ($args['dia'] ?? $this->diaDeHoje()), 'posts' => $this->esteira?->paraAgente((string) ($args['dia'] ?? $this->diaDeHoje())) ?? []];
                }),
                'comecar_post' => $this->soSocial($agente, fn (): array => $this->esteira->agente((int) ($args['id'] ?? 0), 'comecar')),
                'post_falta_dado' => $this->soSocial($agente, fn (): array => $this->esteira->agente((int) ($args['id'] ?? 0), 'falta_dado', (string) ($args['o_que_falta'] ?? ''))),
                'entregar_post' => $this->soSocial($agente, fn (): array => $this->esteira->agente((int) ($args['id'] ?? 0), 'entregar', (string) ($args['legenda'] ?? ''), (string) ($args['link_arte'] ?? ''), (string) ($args['arte_base64'] ?? ''))),
                'post_etapa' => $this->soSocial($agente, fn (): array => $this->esteira->etapaDoEscritorio((int) ($args['id'] ?? 0), (string) ($args['semana'] ?? ''), (string) ($args['etapa'] ?? ''))),
                'adicionar_cliente_social' => $this->soSocial($agente, fn (): array => ['ok' => true] + $this->esteira->adicionarDoEscritorio((string) ($args['nome'] ?? ''), isset($args['clickup_id']) ? (string) $args['clickup_id'] : null, isset($args['plano']) ? (string) $args['plano'] : null)),
                'gerar_pesquisas_social' => $this->soSocial($agente, fn (): array => ['pesquisas' => array_map(static fn (array $p): array => ['id' => $p['id'], 'cliente_id' => $p['cliente_id'], 'nome' => $p['nome'], 'link' => self::URL_PESQUISA . $p['token'], 'nova' => $p['nova']], $this->pesquisas->gerarDoMes((string) ($args['mes'] ?? '')))]),
                'listar_respostas_pesquisa' => $this->soSocial($agente, fn (): array => ['respostas' => $this->pesquisas->pendentes()]),
                'marcar_pesquisa_tratada' => $this->soSocial($agente, function () use ($args): array {
                    $this->pesquisas->marcarTratada((int) ($args['id'] ?? 0), (string) ($args['resumo'] ?? ''));

                    return ['ok' => true];
                }),
                // Esteira de Sites
                'listar_sites' => $this->soSites($agente, fn (Sites $s): array => ['sites' => $s->paraEscritorio(isset($args['coluna']) ? (string) $args['coluna'] : null)]),
                'site_mover' => $this->soSites($agente, fn (Sites $s): array => $s->moverEscritorio((int) ($args['id'] ?? 0), (string) ($args['coluna'] ?? ''), (string) ($args['nota'] ?? ''))),
                'site_dados' => $this->soSites($agente, fn (Sites $s): array => $s->dados((int) ($args['id'] ?? 0), array_intersect_key($args, array_flip(['previa', 'zip', 'dominio', 'gtm', 'rastreamento'])))),
                'site_pendencias' => $this->soSites($agente, fn (Sites $s): array => $s->pendencias((int) ($args['id'] ?? 0), is_array($args['pendencias'] ?? null) ? $args['pendencias'] : [])),
                'site_respostas' => $this->soSites($agente, fn (Sites $s): array => ['respostas' => $s->respostas()]),
                'site_marcar_tratado' => $this->soSites($agente, fn (Sites $s): array => $s->marcarTratado((int) ($args['id'] ?? 0), (string) ($args['item'] ?? ''))),
                // Perfil da Empresa no Google
                'listar_onboarding' => $this->soOnboarding($agente, fn (Onboarding $o): array => $o->paraEscritorio()),
                'onboarding_leitura' => $this->soOnboarding($agente, function (Onboarding $o) use ($args): array {
                    // a versão lida é obrigatória: se a equipe editou as notas durante a leitura, o cartão continua "lendo"
                    if (trim((string) ($args['notas_em'] ?? '')) === '') {
                        throw new InvalidArgumentException('Informe notas_em (a versão das anotações que foi lida, do listar_onboarding).');
                    }

                    return $o->gravarLeitura((int) ($args['id'] ?? 0), $args, new DateTimeImmutable());
                }),
                'onboarding_ficha' => $this->soOnboarding($agente, fn (Onboarding $o): array => $o->marcarFicha((int) ($args['id'] ?? 0), (string) ($args['slug'] ?? ''), new DateTimeImmutable())),
                'criar_onboarding' => $this->soOnboarding($agente, fn (Onboarding $o): array => $this->criarOnboarding($o, $args)),
                'listar_google' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => ['perfis' => $g->paraEscritorio(isset($args['coluna']) ? (string) $args['coluna'] : null)]),
                'google_mover' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => $g->moverEscritorio((int) ($args['id'] ?? 0), (string) ($args['coluna'] ?? ''), (string) ($args['nota'] ?? ''))),
                'google_proposta' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => $g->proposta((int) ($args['id'] ?? 0), is_array($args['itens'] ?? null) ? $args['itens'] : [])),
                'google_pendencias' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => $g->pendencias((int) ($args['id'] ?? 0), is_array($args['pendencias'] ?? null) ? $args['pendencias'] : [])),
                'google_respostas' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => ['respostas' => $g->respostas()]),
                'listar_instagram' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => ['perfis' => $g->paraEscritorio(isset($args['coluna']) ? (string) $args['coluna'] : null)]),
                'instagram_mover' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => $g->moverEscritorio((int) ($args['id'] ?? 0), (string) ($args['coluna'] ?? ''), (string) ($args['nota'] ?? ''))),
                'instagram_proposta' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => $g->proposta((int) ($args['id'] ?? 0), is_array($args['itens'] ?? null) ? $args['itens'] : [])),
                'instagram_pendencias' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => $g->pendencias((int) ($args['id'] ?? 0), is_array($args['pendencias'] ?? null) ? $args['pendencias'] : [])),
                'instagram_respostas' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => ['respostas' => $g->respostas()]),
                'instagram_marcar_tratado' => $this->soInstagram($agente, fn (PerfilInstagram $g): array => $g->marcarTratado((int) ($args['id'] ?? 0), (string) ($args['item'] ?? ''))),
                'google_marcar_tratado' => $this->soGoogle($agente, fn (PerfilGoogle $g): array => $g->marcarTratado((int) ($args['id'] ?? 0), (string) ($args['item'] ?? ''))),
                // Análise do dia
                'listar_clientes' => $this->soAnalise($agente, fn (Analise $a): array => ['clientes' => $a->clientes()]),
                'listar_clientes_do_dia' => $this->soAnalise($agente, function (Analise $a) use ($args): array {
                    $data = (string) ($args['data'] ?? (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'));

                    return ['data' => $data, 'clientes' => $a->clientesDoDia($data)];
                }),
                'listar_saidas' => $this->soAnalise($agente, function () use ($args): array {
                    $desde = $args['desde'] ?? null;

                    if (!is_string($desde) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $desde, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $this->semana === null) {
                        throw new InvalidArgumentException('Informe "desde" como uma data válida no formato AAAA-MM-DD.');
                    }

                    return ['saidas' => $this->semana->saidas($desde)];
                }),
                'publicar_analises' => $this->soAnalise($agente, function (Analise $a) use ($args): array {
                    if (!is_string($args['data'] ?? null) || !is_array($args['analises'] ?? null)) {
                        throw new InvalidArgumentException('Informe a data e a lista de análises.');
                    }

                    return $a->publicar($args['data'], $args['analises']);
                }),
                'listar_decisoes' => $this->soAnalise($agente, fn (Analise $a): array => ['decisoes' => $a->decisoesPendentes(), 'orcamentos' => $a->orcamentosNaoLidos()]),
                'marcar_decisao' => $this->soAnalise($agente, function (Analise $a) use ($args): array {
                    $a->marcar((string) ($args['codigo'] ?? ''), (string) ($args['resultado'] ?? ''), (string) ($args['texto'] ?? ''));

                    return ['ok' => true];
                }),
                'marcar_orcamento_lido' => $this->soAnalise($agente, function (Analise $a) use ($args): array {
                    $a->marcarOrcamentoLido((int) ($args['id'] ?? 0));

                    return ['ok' => true];
                }),
                // Gravações com o videomaker
                'turnos_livres_video' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->turnosLivres(new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))),
                'pedir_gravacao' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->pedir($this->pessoaPorNome((string) ($args['pedido_por_nome'] ?? '')), $args, 'whatsapp')),
                'listar_gravacoes' => $this->soGravacoes($agente, fn (Gravacoes $g): array => ['gravacoes' => $g->listar(['id' => 0, 'nome' => 'Escritório', 'papel' => 'admin'], array_intersect_key($args, array_flip(['estado', 'de', 'ate'])))]),
                'responder_gravacao' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->responder($this->pessoaPorNome((string) ($args['quem_nome'] ?? '')), (int) ($args['id'] ?? 0), (string) ($args['acao'] ?? ''), (string) ($args['motivo'] ?? ''))),
                'cancelar_gravacao' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->cancelar($this->pessoaPorNome((string) ($args['quem_nome'] ?? '')), (int) ($args['id'] ?? 0), (string) ($args['motivo'] ?? ''))),
                'pendencias_gravacao' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->pendenciasEscritorio()),
                'anexar_roteiro_gravacao' => $this->soGravacoes($agente, fn (Gravacoes $g): array => $g->anexarRoteiro((int) ($args['id'] ?? 0), (string) ($args['link'] ?? ''))),
                'buscar_cliente' => $this->soGravacoes($agente, fn (Gravacoes $g): array => ['clientes' => $this->buscarCliente((string) ($args['nome'] ?? ''))]),
                'listar_avisos' => ['avisos' => $this->esteira?->avisos(empty($args['todos'])) ?? []],
                'marcar_aviso_enviado' => ['ok' => (bool) $this->esteira?->marcarAvisoEnviado((int) ($args['id'] ?? 0)), 'id' => (int) ($args['id'] ?? 0)],
                'listar_chaves' => ['chaves' => array_map(fn (array $c): array => $c + ['chave' => $c['ativa'] ? $this->lerChave($c['agente']) : null],
                    array_values(array_filter($this->chaves(), static fn (array $c): bool => $c['agente'] !== self::ESCRITORIO)))],
                'gerar_chave' => ['agente' => $this->agenteDosArgs($args), 'chave' => $this->gerarChave(Nucleo::sistema(), $this->agenteDosArgs($args))],
                'revogar_chave' => (function () use ($args): array {
                    $this->revogar(Nucleo::sistema(), $this->agenteDosArgs($args));

                    return ['ok' => true, 'agente' => $this->agenteDosArgs($args), 'ativa' => false];
                })(),
                default => throw new InvalidArgumentException('Ferramenta desconhecida: ' . (string) ($params['name'] ?? '')),
            };
        } catch (InvalidArgumentException | RuntimeException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        }

        return ['content' => [['type' => 'text', 'text' => (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]], 'structuredContent' => $dados];
    }

    private function listar(string $agente, array $args): array
    {
        $f = ['agente' => $agente === self::ESCRITORIO ? (string) ($args['agente'] ?? '') : $agente, 'status' => (string) ($args['status'] ?? ''), 'abertos' => empty($args['incluir_encerrados']) && ($args['status'] ?? '') === ''];
        $lista = array_map(static fn (array $p): array => [
            'pedido' => $p['codigo'], 'agente' => $p['agente'], 'origem' => $p['origem'], 'tipo' => $p['tipo_nome'], 'cliente' => $p['cliente_nome'], 'status' => $p['status'], 'status_nome' => $p['status_nome'],
            'prioridade' => $p['prioridade'], 'prazo' => $p['prazo'], 'versao' => (int) $p['versao'], 'atualizado_em' => $p['atualizado_em'],
        ], $this->pedidos->listar(Nucleo::sistema(), $f));

        return ['pedidos' => $lista, 'total' => count($lista)];
    }

    private function ler(string $agente, array $args): array
    {
        $p = $this->pedidos->obter(Nucleo::sistema(), $this->idDoAgente($agente, $args));
        $cliente = null;

        if ($p['cliente_id'] !== null) {
            $st = $this->pdo->prepare('SELECT nome, empresa, cnpj, cidade, estado, ' . implode(', ', array_keys(Clientes::CAMPOS_AGENTES)) . ' FROM clientes WHERE id = ?');
            $st->execute([(int) $p['cliente_id']]);
            $cliente = $st->fetch() ?: null;
        }

        return [
            'pedido' => $p['codigo'], 'agente' => $p['agente_nome'], 'tipo' => $p['tipo_nome'], 'status' => $p['status'], 'status_nome' => $p['status_nome'],
            'prioridade' => $p['prioridade'], 'prazo' => $p['prazo'], 'versao' => (int) $p['versao'], 'solicitante' => $p['solicitante_nome'],
            'cliente' => $p['cliente_nome'], 'campos' => $p['campos'],
            'ficha_cliente' => $cliente, // so o que a equipe preencheu; campo vazio = perguntar, nunca inventar
            'linha_do_tempo' => array_map(static fn (array $e): array => ['quando' => $e['criado_em'], 'autor' => $e['autor'], 'tipo' => $e['tipo'], 'texto' => $e['texto'], 'dados' => $e['dados']], $p['eventos']),
        ];
    }

    private function acao(string $agente, array $args, callable $fazer): array
    {
        $id = $this->idDoAgente($agente, $args);
        $st = $this->pdo->prepare('SELECT agente FROM pedidos WHERE id = ?');
        $st->execute([$id]);
        $dono = (string) $st->fetchColumn();
        // quem aparece na linha do tempo: o agente do pedido (e "pelo Escritorio" quando foi a chave geral)
        $nome = ($this->donos()[$dono] ?? $dono) . ($agente === self::ESCRITORIO ? ' (pelo Escritório)' : '');
        $extra = $fazer($id, $nome);
        $p = $this->pedidos->obter(Nucleo::sistema(), $id);

        return ['ok' => true, 'pedido' => $p['codigo'], 'status' => $p['status'], 'status_nome' => $p['status_nome']] + (is_array($extra) ? $extra : []);
    }

    /** Id do pedido, conferindo que ele foi feito a este agente (pedido de outro agente = "nao encontrado"). */
    private function idDoAgente(string $agente, array $args): int
    {
        $ref = trim((string) ($args['pedido'] ?? ''));
        $id = preg_match('/^(?:PED-)?0*(\d+)$/i', $ref, $m) ? (int) $m[1] : 0;
        $st = $this->pdo->prepare('SELECT agente FROM pedidos WHERE id = ?');
        $st->execute([$id]);

        $dono = $st->fetchColumn();

        if ($id === 0 || $dono === false || ($agente !== self::ESCRITORIO && $dono !== $agente)) {
            throw new RuntimeException('Pedido não encontrado: ' . ($ref !== '' ? $ref : '(vazio)') . '.');
        }

        return $id;
    }

    private function exigirAdmin(array $actor): void
    {
        if ($actor['papel'] !== 'admin') {
            throw new AcessoNegado('Só o administrador gerencia as chaves dos agentes.');
        }
    }

    /** Agente alvo das ferramentas de chave do Escritorio (nunca a propria chave geral: essa so o admin, na tela). */
    private function agenteDosArgs(array $args): string
    {
        $a = (string) ($args['agente'] ?? '');

        if ($a === self::ESCRITORIO || !isset($this->pedidos->esquema()['agents'][$a])) {
            throw new InvalidArgumentException('Agente inválido. Use: ' . implode(', ', array_keys($this->pedidos->esquema()['agents'])) . '.');
        }

        return $a;
    }

    private function exigirAgente(string $agente): void
    {
        if (!isset($this->donos()[$agente])) {
            throw new InvalidArgumentException('Agente inválido.');
        }
    }
}
