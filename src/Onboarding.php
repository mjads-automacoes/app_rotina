<?php

declare(strict_types=1);

/**
 * "Onboarding feito" (mapa do dono, 02/12/2026): ao clicar na ficha, nascem para o gestor do cliente as tarefas do inicio,
 * a depender do entregavel (todos tem Trafego):
 * - todos: Resolver acessos, Preparar kickoff, Solicitar criativo, Analisar cliente;
 * - "Completo" ou com "LP": + Solicitar site;
 * - "Completo" ou com "Social Media" / com "Video Maker": ficam marcados para as esteiras (partes 2 e 3 do projeto).
 * Quando todas essas tarefas sao concluidas, o cliente ganha um dia (o mais vazio do gestor) e passa a fazer parte da rotina.
 */
final class Onboarding
{
    public const TAREFAS = ['acessos' => 'RESOLVER ACESSOS', 'kickoff' => 'PREPARAR KICKOFF', 'criativo' => 'SOLICITAR CRIATIVO', 'analisar' => 'ANALISAR CLIENTE', 'site' => 'SOLICITAR SITE', 'google' => 'OTIMIZAR PERFIL GOOGLE'];

    public function __construct(private PDO $pdo, private Tarefas $tarefas, private Clientes $clientes, private ?Esteira $esteira = null, private ?Sites $sites = null, private ?PerfilGoogle $perfilGoogle = null)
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

        foreach ($this->clientes->listar($actor) as $c) {
            if ($c['status'] === 'desligado') {
                continue;
            }

            $id = (int) $c['id'];
            $feito = $this->estado($id);
            $agenda = $this->agenda($id);
            $item = ['id' => $id, 'nome' => (string) $c['nome'], 'gestor' => (string) ($nomes[$c['gestor_id']] ?? 'Sem responsável'), 'data' => $agenda];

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
            } elseif ($c['status'] === 'novo') {
                $r['agendar'][] = $item;
            }
        }

        usort($r['agendado'], static fn (array $a, array $b): int => strcmp((string) $a['data'], (string) $b['data']));

        return $r;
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

    /** Botao "Onboarding feito": cria as tarefas (uma vez so). Devolve os titulos criados. */
    public function concluir(array $actor, int $clienteId, DateTimeImmutable $agora): array
    {
        $c = $this->clientes->buscar($actor, $clienteId);

        if ((int) ($c['gestor_id'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Escolha o responsável do cliente antes de marcar o onboarding como feito.');
        }

        if ($this->estado($clienteId) !== null) {
            throw new InvalidArgumentException('O onboarding deste cliente já foi marcado como feito.');
        }

        $nomes = array_column($this->clientes->entregaveis(), 'nome', 'id');
        $entregavel = (string) ($nomes[$c['entregaveis'] ?? ''] ?? '');
        $cam = self::caminhos($entregavel);
        // Perfil Google (15/12/2026): todo cliente novo, qualquer plano
        $chaves = ['acessos', 'kickoff', 'criativo', 'analisar', ...($cam['lp'] ? ['site'] : []), ...($this->perfilGoogle !== null ? ['google'] : [])];
        $lista = (int) $this->pdo->query('SELECT MIN(id) FROM listas')->fetchColumn();
        $hoje = $agora->format('Y-m-d');
        $criadas = [];

        foreach ($chaves as $k) {
            // Perfil Google: origem própria, para o lembrete não contar no "onboarding concluído" (não segura o cliente como Novo)
            $origem = $k === 'google' ? 'perfil-google:' . $clienteId : 'onb:' . $clienteId . ':' . $k;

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
            'tarefas' => array_values(array_diff($chaves, ['google'])),
            'esteira_social' => $cam['social'], 'esteira_video' => $cam['video'], 'concluido_em' => null,
        ], JSON_UNESCAPED_UNICODE)]);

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
