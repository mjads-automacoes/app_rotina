<?php

declare(strict_types=1);

/**
 * MCP dos agentes (30/11/2026): os agentes do OpenClaw (na nuvem deles) falam com a Rotina pelo endereco /mcp.
 * Protocolo MCP (JSON-RPC 2.0 por HTTP, resposta em JSON). Cada agente tem a propria chave (Bearer), gerada pelo
 * admin em Integracoes; a Rotina guarda so o hash. O agente so ve e mexe nos pedidos feitos a ele.
 * Regras do dono que valem aqui: nada vai ao ar sem humano (a entrega vai para "Para aprovacao"),
 * nunca inventar dado do cliente, tokens de plataformas ficam no OpenClaw/servidor, nunca na Rotina.
 */
final class Mcp
{
    public const VERSOES = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private PDO $pdo, private Pedidos $pedidos, private Clientes $clientes)
    {
    }

    // ---------- chaves dos agentes ----------

    /** Situacao da chave de cada agente (sem a chave, que so aparece uma vez ao gerar). */
    public function chaves(): array
    {
        $r = [];

        foreach ($this->pedidos->esquema()['agents'] as $id => $a) {
            $r[$id] = ['agente' => $id, 'nome' => (string) ($a['label'] ?? $id), 'ativa' => false, 'prefixo' => '', 'criada_em' => null, 'ultimo_uso' => null];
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
            $this->pdo->prepare('INSERT INTO agente_chaves (agente, prefixo, hash, criado_por, criado_em) VALUES (?, ?, ?, ?, ?)')
                ->execute([$agente, substr($chave, 0, 8) . '…' . substr($chave, -4), hash('sha256', $chave), $actor['id'] ?? null, $agora]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $chave;
    }

    public function revogar(array $actor, string $agente): void
    {
        $this->exigirAdmin($actor);
        $this->exigirAgente($agente);
        $this->pdo->prepare('UPDATE agente_chaves SET revogada_em = ? WHERE agente = ? AND revogada_em IS NULL')->execute([date(DATE_ATOM), $agente]);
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
                'tools/list' => ['tools' => $this->ferramentas()],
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
        $nome = $this->pedidos->esquema()['agents'][$agente]['label'] ?? $agente;

        return [
            'protocolVersion' => in_array($pedida, self::VERSOES, true) ? $pedida : self::VERSOES[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'rotina', 'title' => 'Rotina (pedidos aos agentes)', 'version' => '1.0.0'],
            'instructions' => "Você é o agente \"{$nome}\" da Rotina. Use listar_pedidos para ver a sua fila e ler_pedido antes de trabalhar. "
                . 'Marque comecar_pedido ao iniciar. Se faltar algum dado, use perguntar (nunca invente dado do cliente). '
                . 'Ao terminar, use entregar: a entrega vai para aprovação da equipe; nada vai ao ar sem um humano aprovar '
                . '(campanhas sempre em rascunho ou pausadas). Nunca imite fachada, equipe ou trabalho real do cliente com IA. '
                . 'Anexos são links (Google Drive).',
        ];
    }

    private function ferramentas(): array
    {
        $idPedido = ['pedido' => ['type' => 'string', 'description' => 'Código do pedido (ex.: PED-000123) ou o número.']];

        return [
            ['name' => 'listar_pedidos', 'title' => 'Listar meus pedidos', 'description' => 'Lista os pedidos feitos a este agente. Por padrão só os abertos (a fazer, fazendo, falta informação, ajuste, para aprovação).',
                'inputSchema' => ['type' => 'object', 'properties' => [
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
        ];
    }

    private function chamar(array $params, string $agente): array
    {
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $nome = $this->pedidos->esquema()['agents'][$agente]['label'] ?? $agente;

        try {
            $dados = match ((string) ($params['name'] ?? '')) {
                'listar_pedidos' => $this->listar($agente, $args),
                'ler_pedido' => $this->ler($agente, $args),
                'comecar_pedido' => $this->acao($agente, $args, fn (int $id) => $this->pedidos->agenteStatus($id, 'fazendo', $nome, (string) ($args['mensagem'] ?? ''))),
                'perguntar' => $this->acao($agente, $args, fn (int $id) => $this->pedidos->agentePerguntar($id, (string) ($args['pergunta'] ?? ''), $nome)),
                'entregar' => $this->acao($agente, $args, fn (int $id) => ['versao' => $this->pedidos->agenteEntregar($id, $args, $nome)]),
                default => throw new InvalidArgumentException('Ferramenta desconhecida: ' . (string) ($params['name'] ?? '')),
            };
        } catch (InvalidArgumentException | RuntimeException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        }

        return ['content' => [['type' => 'text', 'text' => (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]], 'structuredContent' => $dados];
    }

    private function listar(string $agente, array $args): array
    {
        $f = ['agente' => $agente, 'status' => (string) ($args['status'] ?? ''), 'abertos' => empty($args['incluir_encerrados']) && ($args['status'] ?? '') === ''];
        $lista = array_map(static fn (array $p): array => [
            'pedido' => $p['codigo'], 'tipo' => $p['tipo_nome'], 'cliente' => $p['cliente_nome'], 'status' => $p['status'], 'status_nome' => $p['status_nome'],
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
        $extra = $fazer($id);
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

        if ($id === 0 || $st->fetchColumn() !== $agente) {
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

    private function exigirAgente(string $agente): void
    {
        if (!isset($this->pedidos->esquema()['agents'][$agente])) {
            throw new InvalidArgumentException('Agente inválido.');
        }
    }
}
