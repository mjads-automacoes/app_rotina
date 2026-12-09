<?php

declare(strict_types=1);

/**
 * Gravações com o videomaker (09/12/2026). O gestor pede um turno (manhã ou tarde) para um cliente dele; o videomaker confirma
 * ou recusa na Rotina. A agenda do Google do videomaker chega lida pelo computador do escritório (publicarAgenda) e só marca
 * turnos como ocupados; quem garante que dois pedidos não ficam no mesmo turno é o índice único do banco. O evento no Google
 * e o roteiro feito pelo escritório são tarefas do computador: aqui só ficam as pendências (pendenciasEscritorio).
 */
final class Gravacoes
{
    public const TURNOS = ['manha' => ['08:00', '12:00'], 'tarde' => ['13:30', '18:00']];
    private const NOME_TURNO = ['manha' => 'manhã', 'tarde' => 'tarde'];
    private const NOME_DIA = ['segunda' => 'segunda', 'terca' => 'terça', 'quarta' => 'quarta', 'quinta' => 'quinta', 'sexta' => 'sexta'];
    private const JANELA_DIAS = 21;
    private const AGENDA_VALIDA_MIN = 30;
    private const CHAVE_AGENDA = 'agenda_video_ocupado';
    private const ORIGENS = ['rotina', 'whatsapp'];

    public function __construct(private PDO $pdo, private Esteira $esteira)
    {
    }

    /**
     * Substitui a leitura da agenda do videomaker. $ocupados = [['inicio' => ISO-8601, 'fim' => ISO-8601], ...].
     * Item inválido: nada é gravado. Devolve quantos itens ficaram gravados.
     */
    public function publicarAgenda(array $ocupados, DateTimeImmutable $lidoEm): int
    {
        $lista = [];

        foreach (array_values($ocupados) as $i => $o) {
            $inicio = self::dataIso($o['inicio'] ?? null, 'início do item ' . ($i + 1));
            $fim = self::dataIso($o['fim'] ?? null, 'fim do item ' . ($i + 1));

            if ($fim <= $inicio) {
                throw new InvalidArgumentException('O fim do item ' . ($i + 1) . ' precisa ser depois do início.');
            }

            $lista[] = ['inicio' => $inicio->format(DATE_ATOM), 'fim' => $fim->format(DATE_ATOM)];
        }

        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')
            ->execute([self::CHAVE_AGENDA, json_encode(['lido_em' => $lidoEm->format(DATE_ATOM), 'ocupados' => $lista], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        return count($lista);
    }

    /** Turnos de amanhã até +21 dias (segunda a sexta), com o motivo de estarem ocupados (agenda do Google ou outra gravação). */
    public function turnosLivres(DateTimeImmutable $agora): array
    {
        $agora = $agora->setTimezone(self::tz());
        $hoje = $agora->setTime(0, 0);
        $ultimo = $hoje->modify('+' . self::JANELA_DIAS . ' days');
        $lido = $this->lerAgenda();
        $desatualizada = $lido['lido_em'] === null || self::data($lido['lido_em'], 'leitura') < $agora->modify('-' . self::AGENDA_VALIDA_MIN . ' minutes');

        $st = $this->pdo->prepare("SELECT g.id, g.data, g.turno, g.estado, c.nome AS cliente_nome FROM gravacoes g JOIN clientes c ON c.id = g.cliente_id
            WHERE g.estado IN ('aguardando','confirmada') AND g.data BETWEEN ? AND ?");
        $st->execute([$hoje->format('Y-m-d'), $ultimo->format('Y-m-d')]);
        $gravacoes = [];

        foreach ($st->fetchAll() as $g) {
            $gravacoes[$g['data'] . '|' . $g['turno']] = ['id' => (int) $g['id'], 'cliente_nome' => (string) $g['cliente_nome'], 'estado' => (string) $g['estado']];
        }

        $eventos = [];

        foreach ($lido['ocupados'] as $o) {
            $eventos[] = [self::data((string) $o['inicio'], 'agenda'), self::data((string) $o['fim'], 'agenda')];
        }

        $turnos = [];

        for ($dia = $hoje->modify('+1 day'); $dia <= $ultimo; $dia = $dia->modify('+1 day')) {
            $nome = Rotina::DIAS[(int) $dia->format('N') - 1] ?? null;

            if ($nome === null) {
                continue;
            }

            foreach (self::TURNOS as $turno => $_) {
                [$ini, $fim] = $this->limitesDoTurno($dia->format('Y-m-d'), $turno);
                $ocupadoAgenda = false;

                foreach ($eventos as [$ei, $ef]) {
                    if ($ei < $fim && $ef > $ini) {
                        $ocupadoAgenda = true;
                        break;
                    }
                }

                $g = $gravacoes[$dia->format('Y-m-d') . '|' . $turno] ?? null;
                $turnos[] = ['data' => $dia->format('Y-m-d'), 'dia' => $nome, 'turno' => $turno, 'livre' => $g === null && !$ocupadoAgenda,
                    'motivo' => $g !== null ? 'gravacao' : ($ocupadoAgenda ? 'agenda' : ''), 'gravacao' => $g];
            }
        }

        return ['lido_em' => $lido['lido_em'], 'agenda_desatualizada' => $desatualizada, 'turnos' => $turnos];
    }

    /** Cria o pedido (fica "aguardando" o videomaker) e avisa o videomaker no privado. */
    public function pedir(array $actor, array $d, string $origem = 'rotina', ?DateTimeImmutable $agora = null): array
    {
        $agora = ($agora ?? new DateTimeImmutable('now', self::tz()))->setTimezone(self::tz());

        if (!in_array($origem, self::ORIGENS, true)) {
            throw new InvalidArgumentException('A origem do pedido é inválida.');
        }

        $st = $this->pdo->prepare('SELECT id, nome, gestor_id, endereco, status FROM clientes WHERE id = ?');
        $st->execute([(int) ($d['cliente_id'] ?? 0)]);
        $cliente = $st->fetch();

        if ($cliente === false) {
            throw new InvalidArgumentException('Cliente não encontrado.');
        }

        if (in_array((string) ($cliente['status'] ?? ''), ['desligado', 'churn', 'inativo'], true)) {
            throw new InvalidArgumentException('Cliente desligado ou inativo.');
        }

        if (($actor['papel'] ?? '') !== 'admin' && ((int) ($actor['id'] ?? 0) <= 0 || (int) ($cliente['gestor_id'] ?? 0) !== (int) ($actor['id'] ?? 0))) {
            throw new AcessoNegado('Só o gestor do cliente ou o administrador pode pedir gravação.');
        }

        $data = (string) ($d['data'] ?? '');
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $data, self::tz());

        if ($dia === false || $dia->format('Y-m-d') !== $data) {
            throw new InvalidArgumentException('Escolha a data da gravação.');
        }

        $hoje = $agora->setTime(0, 0);

        if ($dia <= $hoje || $dia > $hoje->modify('+' . self::JANELA_DIAS . ' days')) {
            throw new InvalidArgumentException('Escolha uma data de amanhã até os próximos ' . self::JANELA_DIAS . ' dias.');
        }

        if (!isset(Rotina::DIAS[(int) $dia->format('N') - 1])) {
            throw new InvalidArgumentException('Só dá para gravar em dia útil (segunda a sexta).');
        }

        $turno = (string) ($d['turno'] ?? '');

        if (!isset(self::TURNOS[$turno])) {
            throw new InvalidArgumentException('Escolha o turno da gravação (manhã ou tarde).');
        }

        $roteiro = self::link($d['roteiro_link'] ?? null, 'roteiro');
        $referencia = self::link($d['referencia_link'] ?? null, 'referência');

        if ($roteiro === '' && empty($d['roteiro_escritorio'])) {
            throw new InvalidArgumentException('Informe o link do roteiro ou marque que o escritório faz o roteiro.');
        }

        $local = self::texto($d['local'] ?? null, 300, 'O local');
        $observacao = self::texto($d['observacao'] ?? null, 1000, 'A observação');
        $videomaker = $this->videomaker();
        $agoraTexto = $agora->format(DATE_ATOM);

        try {
            $this->pdo->prepare('INSERT INTO gravacoes (cliente_id, videomaker_id, pedido_por, origem, data, turno, estado, roteiro_estado, roteiro_link, referencia_link, local, observacao, criado_em, atualizado_em)
                VALUES (?, ?, ?, ?, ?, ?, \'aguardando\', ?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int) $cliente['id'], (int) $videomaker['id'], (int) $actor['id'], $origem, $data, $turno, $roteiro !== '' ? 'link' : 'a_fazer', $roteiro, $referencia,
                    $local !== '' ? $local : (string) ($cliente['endereco'] ?? ''), $observacao, $agoraTexto, $agoraTexto]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                throw new InvalidArgumentException('Esse turno acabou de ser pedido. Escolha outro.');
            }

            throw $e;
        }

        $id = (int) $this->pdo->lastInsertId();
        $this->avisarPessoa('pedido:' . $id, (int) $cliente['id'], $videomaker,
            '🎬 Gravação pedida: ' . $cliente['nome'] . ' · ' . self::quando($data, $turno, true) . '. Pedido por ' . ($actor['nome'] ?? 'a equipe') . '. Confirme na Rotina: https://rotina.whatsredirect.pro/gravacoes');

        return $this->obter($id);
    }

    /** O videomaker (ou o administrador) confirma ou recusa um pedido aguardando. Recusar exige motivo. */
    public function responder(array $actor, int $id, string $acao, string $motivo = '', ?DateTimeImmutable $agora = null): array
    {
        $agora = ($agora ?? new DateTimeImmutable('now', self::tz()))->setTimezone(self::tz());
        $g = $this->existente($id);

        if (($actor['papel'] ?? '') !== 'admin' && (int) ($actor['id'] ?? 0) !== (int) $g['videomaker_id']) {
            throw new AcessoNegado('Só o videomaker responde a este pedido.');
        }

        if (!in_array($acao, ['confirmar', 'recusar'], true)) {
            throw new InvalidArgumentException('Responda com confirmar ou recusar.');
        }

        if ($g['estado'] !== 'aguardando') {
            throw new InvalidArgumentException('Só dá para responder uma gravação aguardando.');
        }

        $motivo = trim($motivo);

        if ($acao === 'recusar' && $motivo === '') {
            throw new InvalidArgumentException('Informe o motivo da recusa.');
        }

        $confirmar = $acao === 'confirmar';

        if ($confirmar && (string) $g['data'] < $agora->setTimezone(self::tz())->format('Y-m-d')) {
            throw new InvalidArgumentException('Essa data já passou.');
        }

        $quando = $agora->format(DATE_ATOM);
        $this->pdo->beginTransaction();

        try {
            $st = $this->pdo->prepare("UPDATE gravacoes SET estado = ?, motivo = ?, evento_estado = ?, respondido_em = ?, respondido_por = ?, atualizado_em = ? WHERE id = ? AND estado = 'aguardando'");
            $st->execute([$confirmar ? 'confirmada' : 'recusada', $confirmar ? '' : self::limitar($motivo, 500), $confirmar ? 'criar' : 'nenhum', $quando, (int) $actor['id'], $quando, $id]);

            if ($st->rowCount() !== 1) {
                throw new InvalidArgumentException('Só dá para responder uma gravação aguardando.');
            }

            if ($confirmar) {
                $this->marcarNaEsteira((int) $g['cliente_id'], (string) $g['data'], $quando);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $texto = $confirmar
            ? '✅ ' . $this->usuario((int) $g['videomaker_id'])['nome'] . ' confirmou a gravação de ' . $g['cliente_nome'] . ' · ' . self::quando((string) $g['data'], (string) $g['turno']) . '.'
            : '❌ Gravação de ' . $g['cliente_nome'] . ' recusada: ' . self::limitar($motivo, 500) . '. Escolha outro turno em https://rotina.whatsredirect.pro/gravacoes';
        $this->avisarPessoa('resposta:' . $id, (int) $g['cliente_id'], $this->usuario((int) $g['pedido_por']), $texto);

        return $this->obter($id);
    }

    /** Quem pediu (ou o administrador) cancela uma gravação aguardando ou confirmada, até a data dela. */
    public function cancelar(array $actor, int $id, string $motivo, ?DateTimeImmutable $agora = null): array
    {
        $agora = ($agora ?? new DateTimeImmutable('now', self::tz()))->setTimezone(self::tz());
        $g = $this->existente($id);

        if (($actor['papel'] ?? '') !== 'admin' && (int) ($actor['id'] ?? 0) !== (int) $g['pedido_por']) {
            throw new AcessoNegado('Só quem pediu a gravação ou o administrador pode cancelar.');
        }

        if (!in_array($g['estado'], ['aguardando', 'confirmada'], true)) {
            throw new InvalidArgumentException('Só dá para cancelar uma gravação aguardando ou confirmada.');
        }

        $motivo = trim($motivo);

        if ($motivo === '') {
            throw new InvalidArgumentException('Informe o motivo do cancelamento.');
        }

        if ((string) $g['data'] < $agora->setTimezone(self::tz())->format('Y-m-d')) {
            throw new InvalidArgumentException('Só dá para cancelar até a data da gravação.');
        }

        $evento = match ($g['evento_estado']) {
            'criado' => 'apagar',
            'criar' => 'apagar', // o computador pode ter criado o evento sem marcar: ele procura e apaga
            default => $g['evento_estado'],
        };
        $this->pdo->prepare("UPDATE gravacoes SET estado = 'cancelada', motivo = ?, evento_estado = ?, atualizado_em = ? WHERE id = ?")
            ->execute([self::limitar($motivo, 500), $evento, $agora->format(DATE_ATOM), $id]);

        $this->liberarCartaoDaEsteira($g, $id, $agora);

        $this->avisarPessoa('cancelada:' . $id, (int) $g['cliente_id'], $this->usuario((int) $g['videomaker_id']),
            '🚫 Gravação cancelada: ' . $g['cliente_nome'] . ' · ' . self::quando((string) $g['data'], (string) $g['turno']) . '. Motivo: ' . self::limitar($motivo, 500));

        return $this->obter($id);
    }

    /** Lista as gravações (todas, para todos); links, local e observação só para o administrador, o videomaker, quem pediu e o gestor do cliente. */
    public function listar(array $actor, array $filtro = []): array
    {
        $sql = self::SQL_BASE . ' WHERE 1 = 1';
        $args = [];

        foreach (['estado' => 'g.estado = ?', 'cliente_id' => 'g.cliente_id = ?', 'de' => 'g.data >= ?', 'ate' => 'g.data <= ?'] as $campo => $cond) {
            if (isset($filtro[$campo]) && $filtro[$campo] !== '') {
                $sql .= ' AND ' . $cond;
                $args[] = $campo === 'cliente_id' ? (int) $filtro[$campo] : (string) $filtro[$campo];
            }
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY g.data, g.turno, g.id');
        $st->execute($args);
        $lista = [];

        foreach ($st->fetchAll() as $linha) {
            $g = self::formatar($linha);
            $pode = ($actor['papel'] ?? '') === 'admin' || ((int) ($actor['id'] ?? 0) > 0 && in_array((int) ($actor['id'] ?? 0), [(int) $linha['videomaker_id'], (int) $linha['pedido_por'], (int) ($linha['gestor_id'] ?? 0)], true));

            if (!$pode) {
                foreach (['roteiro_link', 'referencia_link', 'local', 'observacao'] as $campo) {
                    $g[$campo] = '';
                }
            }

            $lista[] = $g;
        }

        return $lista;
    }

    public function obter(int $id): ?array
    {
        $st = $this->pdo->prepare(self::SQL_BASE . ' WHERE g.id = ?');
        $st->execute([$id]);
        $linha = $st->fetch();

        return $linha === false ? null : self::formatar($linha);
    }

    /** Cancelou: o cartão do cliente na Esteira de vídeo não pode seguir "marcado" para a data cancelada. */
    private function liberarCartaoDaEsteira(array $g, int $id, DateTimeImmutable $agora): void
    {
        $st = $this->pdo->prepare("SELECT id, coluna, proxima_data FROM esteira WHERE tipo = 'video' AND cliente_id = ?");
        $st->execute([(int) $g['cliente_id']]);
        $cartao = $st->fetch();

        if ($cartao === false || (string) $cartao['proxima_data'] !== (string) $g['data']) {
            return;
        }

        $st = $this->pdo->prepare("SELECT MIN(data) FROM gravacoes WHERE cliente_id = ? AND estado = 'confirmada' AND id != ? AND data >= ?");
        $st->execute([(int) $g['cliente_id'], $id, $agora->format('Y-m-d')]);
        $outra = $st->fetchColumn();
        $coluna = (string) $cartao['coluna'];

        if ($outra === false || $outra === null) {
            $outra = null;

            if ($coluna === 'marcada') {
                $coluna = (string) $this->esteira->colunas('video')[0]['id'];
            }
        }

        $this->pdo->prepare('UPDATE esteira SET proxima_data = ?, coluna = ?, atualizado_em = ? WHERE id = ?')
            ->execute([$outra, $coluna, $agora->format(DATE_ATOM), (int) $cartao['id']]);
    }

    /** Clientes que a pessoa pode escolher no pedido (com o endereço, que preenche o local): gestor, os dele; administrador, todos. Sem desligados e inativos. */
    public function clientesDoUsuario(array $actor): array
    {
        $sql = "SELECT id, nome, endereco FROM clientes WHERE status NOT IN ('desligado', 'churn', 'inativo')";
        $args = [];

        if (($actor['papel'] ?? '') !== 'admin') {
            $sql .= ' AND gestor_id = ?';
            $args[] = (int) ($actor['id'] ?? 0);
        }

        $st = $this->pdo->prepare($sql . ' ORDER BY nome COLLATE NOCASE, id');
        $st->execute($args);

        return array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'endereco' => (string) ($c['endereco'] ?? '')], $st->fetchAll());
    }

    /** A pessoa é o videomaker que recebe os pedidos (a mesma regra de quem recebe o aviso)? */
    public function ehVideomaker(array $actor): bool
    {
        $ids = array_map('intval', array_column($this->esteira->pessoas('video'), 'id'));

        return $ids !== [] && (int) ($actor['id'] ?? 0) === min($ids);
    }

    /** Id do videomaker (null se ninguém tem a aba Esteira · Video Maker). */
    public function idDoVideomaker(): ?int
    {
        $ids = array_map('intval', array_column($this->esteira->pessoas('video'), 'id'));

        return $ids === [] ? null : min($ids);
    }

    /** Nome do videomaker que recebe os pedidos ('' se ninguém tem a aba Esteira · Video Maker). */
    public function nomeDoVideomaker(): string
    {
        $ids = array_map('intval', array_column($this->esteira->pessoas('video'), 'id'));

        return $ids === [] ? '' : (string) $this->usuario(min($ids))['nome'];
    }

    /** O que o computador do escritório precisa fazer: eventos do Google a criar/apagar e roteiros a escrever. */
    public function pendenciasEscritorio(?DateTimeImmutable $agora = null): array
    {
        $eventos = $this->pdo->query(self::SQL_BASE . " WHERE g.evento_estado IN ('criar','apagar') ORDER BY g.data, g.turno, g.id")->fetchAll();
        $hoje = ($agora ?? new DateTimeImmutable('now', self::tz()))->setTimezone(self::tz())->format('Y-m-d');
        $roteiros = $this->pdo->query(self::SQL_BASE . " WHERE g.estado IN ('aguardando','confirmada') AND g.roteiro_estado = 'a_fazer' AND g.data >= '" . $hoje . "' ORDER BY g.data, g.turno, g.id")->fetchAll();

        return ['eventos' => array_map([self::class, 'formatar'], $eventos), 'roteiros' => array_map([self::class, 'formatar'], $roteiros)];
    }

    /** O computador conta que criou ($estado = criado, com o id do evento) ou apagou ($estado = apagado) o evento no Google. */
    public function marcarEvento(int $id, string $estado, string $eventoId = ''): void
    {
        $g = $this->existente($id);

        if (!in_array($estado, ['criado', 'apagado'], true)) {
            throw new InvalidArgumentException('O estado do evento precisa ser criado ou apagado.');
        }

        $eventoId = trim($eventoId);

        if ($estado === 'criado' && $eventoId === '') {
            throw new InvalidArgumentException('Informe o id do evento criado.');
        }

        $criado = $estado === 'criado';

        // pedido já cancelado/recusado: o evento que acabou de ser criado ficou órfão e o próximo sync apaga
        if ($estado === 'criado' && !in_array($g['estado'], ['aguardando', 'confirmada'], true)) {
            $estado = 'apagar';
            $criado = true;
        }

        $this->pdo->prepare('UPDATE gravacoes SET evento_estado = ?, evento_id = CASE WHEN ? = \'criado\' THEN ? ELSE evento_id END, atualizado_em = ? WHERE id = ?')
            ->execute([$estado, $criado ? 'criado' : $estado, self::limitar($eventoId, 200), date(DATE_ATOM), $id]);
    }

    /** O escritório entrega o roteiro: guarda o link e muda o roteiro de "a fazer" para "feito". */
    public function anexarRoteiro(int $id, string $link): array
    {
        $g = $this->existente($id);
        $link = self::link($link, 'roteiro');

        if ($link === '') {
            throw new InvalidArgumentException('Informe o link do roteiro.');
        }

        if ($g['roteiro_estado'] !== 'a_fazer') {
            throw new InvalidArgumentException('Esse roteiro não está esperando o escritório.');
        }

        $this->pdo->prepare("UPDATE gravacoes SET roteiro_estado = 'feito', roteiro_link = ?, atualizado_em = ? WHERE id = ?")->execute([$link, date(DATE_ATOM), $id]);

        return $this->obter($id);
    }

    private const SQL_BASE = 'SELECT g.*, c.nome AS cliente_nome, c.gestor_id, p.nome AS pedido_por_nome FROM gravacoes g
        JOIN clientes c ON c.id = g.cliente_id LEFT JOIN usuarios p ON p.id = g.pedido_por';

    private static function formatar(array $g): array
    {
        return ['id' => (int) $g['id'], 'cliente_id' => (int) $g['cliente_id'], 'cliente_nome' => (string) $g['cliente_nome'], 'data' => (string) $g['data'],
            'turno' => (string) $g['turno'], 'estado' => (string) $g['estado'],
            'pedido_por' => ['id' => (int) $g['pedido_por'], 'nome' => (string) ($g['pedido_por_nome'] ?? '')], 'origem' => (string) $g['origem'],
            'roteiro_estado' => (string) $g['roteiro_estado'], 'roteiro_link' => (string) $g['roteiro_link'], 'referencia_link' => (string) $g['referencia_link'],
            'local' => (string) $g['local'], 'observacao' => (string) $g['observacao'], 'motivo' => (string) $g['motivo'], 'evento_estado' => (string) $g['evento_estado'],
            'evento_id' => (string) $g['evento_id'], 'criado_em' => (string) $g['criado_em'], 'respondido_em' => $g['respondido_em']];
    }

    /** Linha crua da gravação (com os ids como inteiros), ou erro. */
    private function existente(int $id): array
    {
        $st = $this->pdo->prepare(self::SQL_BASE . ' WHERE g.id = ?');
        $st->execute([$id]);
        $g = $st->fetch();

        if ($g === false) {
            throw new RuntimeException('Gravação não encontrada.');
        }

        return $g;
    }

    private function videomaker(): array
    {
        $ids = array_map('intval', array_column($this->esteira->pessoas('video'), 'id'));

        if ($ids === []) {
            throw new InvalidArgumentException('Nenhum videomaker cadastrado na Rotina.');
        }

        return $this->usuario(min($ids));
    }

    private function usuario(int $id): array
    {
        $st = $this->pdo->prepare('SELECT id, nome FROM usuarios WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();

        return $u === false ? ['id' => $id, 'nome' => ''] : $u;
    }

    /** Aviso no privado de uma pessoa: o destino vai na coluna "grupo" como pessoa:<id>:<nome> (a VPS só enxerga o aviso). */
    private function avisarPessoa(string $chave, int $clienteId, array $pessoa, string $texto): void
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO avisos (chave, grupo, cliente_id, texto, criado_em) VALUES (?, ?, ?, ?, ?)')
            ->execute([$chave, 'pessoa:' . (int) $pessoa['id'] . ':' . $pessoa['nome'], $clienteId, $texto, date(DATE_ATOM)]);
    }

    /** Cartão do cliente na Esteira · Video Maker vai para "Gravação marcada" com a data da gravação como próxima data. */
    private function marcarNaEsteira(int $clienteId, string $data, string $quando): void
    {
        $cartao = $this->esteira->adicionar('video', $clienteId);
        $coluna = in_array('marcada', array_column($this->esteira->colunas('video'), 'id'), true) ? 'marcada' : null;
        $this->pdo->prepare('UPDATE esteira SET coluna = COALESCE(?, coluna), proxima_data = ?, atualizado_em = ? WHERE id = ?')->execute([$coluna, $data, $quando, $cartao]);
    }

    private function lerAgenda(): array
    {
        $st = $this->pdo->prepare('SELECT valor FROM meta WHERE chave = ?');
        $st->execute([self::CHAVE_AGENDA]);
        $v = json_decode((string) ($st->fetchColumn() ?: ''), true);

        return is_array($v) ? ['lido_em' => isset($v['lido_em']) ? (string) $v['lido_em'] : null, 'ocupados' => (array) ($v['ocupados'] ?? [])] : ['lido_em' => null, 'ocupados' => []];
    }

    /** Início e fim do turno em um dia (Y-m-d), no horário de São Paulo. */
    private function limitesDoTurno(string $dia, string $turno): array
    {
        return [new DateTimeImmutable($dia . ' ' . self::TURNOS[$turno][0], self::tz()), new DateTimeImmutable($dia . ' ' . self::TURNOS[$turno][1], self::tz())];
    }

    /** "terça 10/11 de manhã" (com $de) ou "terça 10/11 manhã". */
    private static function quando(string $data, string $turno, bool $de = false): string
    {
        $dia = new DateTimeImmutable($data, self::tz());
        $nome = self::NOME_DIA[Rotina::DIAS[(int) $dia->format('N') - 1] ?? ''] ?? '';

        return $nome . ' ' . $dia->format('d/m') . ' ' . ($de ? 'de ' : '') . self::NOME_TURNO[$turno];
    }

    private static function tz(): DateTimeZone
    {
        return new DateTimeZone('America/Sao_Paulo');
    }

    private static function data(string $texto, string $nome): DateTimeImmutable
    {
        try {
            return (new DateTimeImmutable($texto, self::tz()))->setTimezone(self::tz());
        } catch (Exception) {
            throw new InvalidArgumentException('A data (' . $nome . ') é inválida.');
        }
    }

    /** Data e hora em ISO-8601 (ex.: 2026-11-10T11:30:00-03:00 ou ...Z); vazio ou texto relativo ("tomorrow") é recusado. */
    public static function dataIso(mixed $v, string $nome): DateTimeImmutable
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})?$/', $v)) {
            throw new InvalidArgumentException('A data (' . $nome . ') precisa estar no formato ISO-8601.');
        }

        return self::data($v, $nome);
    }

    /** Link opcional: vazio vira ''; senão precisa começar com http:// ou https://. */
    private static function link(mixed $v, string $nome): string
    {
        $v = trim((string) ($v ?? ''));

        if ($v === '') {
            return '';
        }

        if (!preg_match('~^https?://\S+$~i', $v) || mb_strlen($v) > 500) {
            throw new InvalidArgumentException('O link do ' . $nome . ' precisa começar com http:// ou https:// (até 500 caracteres).');
        }

        return $v;
    }

    private static function texto(mixed $v, int $max, string $nome): string
    {
        $v = trim((string) ($v ?? ''));

        if (mb_strlen($v) > $max) {
            throw new InvalidArgumentException($nome . ' pode ter até ' . $max . ' caracteres.');
        }

        return $v;
    }

    private static function limitar(string $v, int $max): string
    {
        return mb_substr($v, 0, $max);
    }
}
