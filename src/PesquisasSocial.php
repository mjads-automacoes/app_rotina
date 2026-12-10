<?php

declare(strict_types=1);

/**
 * Pesquisa de satisfação do social media (09/12/2026). Uma pesquisa por cliente de social por mês, com link público por token
 * (nota de 0 a 10 e "o que falta para ser 10"). A resposta fica guardada até o escritório tratar e gravar o resumo das regras.
 */
final class PesquisasSocial
{
    private const PLANOS_SOCIAL = ['trafego_social', 'trafego_social_lp', 'trafego_social_crm', 'trafego_video_social', 'completo', 'completo_video'];
    private const SITUACOES = ['ativo', 'alerta'];
    private const MAX_TEXTO = 1000;
    private const MAX_RESUMO = 500;

    public function __construct(private PDO $pdo)
    {
    }

    /** Cria a pesquisa do mês para cada cliente ativo com social. Idempotente: o que já existe volta com nova = false. */
    public function gerarDoMes(string $mes): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) !== 1) {
            throw new InvalidArgumentException('Mês inválido. Use AAAA-MM.');
        }

        $planos = implode(',', array_fill(0, count(self::PLANOS_SOCIAL), '?'));
        $situacoes = implode(',', array_fill(0, count(self::SITUACOES), '?'));
        $st = $this->pdo->prepare("SELECT id, nome FROM clientes WHERE entregaveis IN ($planos) AND status IN ($situacoes) ORDER BY id");
        $st->execute([...self::PLANOS_SOCIAL, ...self::SITUACOES]);
        $clientes = $st->fetchAll(PDO::FETCH_ASSOC);

        $busca = $this->pdo->prepare('SELECT id, token FROM pesquisas_social WHERE cliente_id = ? AND mes = ?');
        $insere = $this->pdo->prepare('INSERT INTO pesquisas_social (cliente_id, mes, token, criada_em) VALUES (?, ?, ?, ?)');
        $saida = [];

        foreach ($clientes as $c) {
            $busca->execute([(int) $c['id'], $mes]);
            $linha = $busca->fetch(PDO::FETCH_ASSOC);
            $nova = $linha === false;

            if ($nova) {
                $token = bin2hex(random_bytes(16));
                $insere->execute([(int) $c['id'], $mes, $token, date(DATE_ATOM)]);
                $linha = ['id' => (int) $this->pdo->lastInsertId(), 'token' => $token];
            }

            $saida[] = ['id' => (int) $linha['id'], 'cliente_id' => (int) $c['id'], 'nome' => (string) $c['nome'], 'token' => (string) $linha['token'], 'nova' => $nova];
        }

        return $saida;
    }

    public function porToken(string $token): ?array
    {
        $st = $this->pdo->prepare('SELECT p.id, p.cliente_id, c.nome, p.mes, p.respondida_em FROM pesquisas_social p JOIN clientes c ON c.id = p.cliente_id WHERE p.token = ?');
        $st->execute([$token]);
        $l = $st->fetch(PDO::FETCH_ASSOC);

        if ($l === false) {
            return null;
        }

        return ['id' => (int) $l['id'], 'cliente_id' => (int) $l['cliente_id'], 'nome' => (string) $l['nome'], 'mes' => (string) $l['mes'], 'respondida' => $l['respondida_em'] !== null];
    }

    public function responder(string $token, int $nota, string $falta): void
    {
        $pesquisa = $this->porToken($token);

        if ($pesquisa === null) {
            throw new InvalidArgumentException('Pesquisa não encontrada.');
        }

        if ($pesquisa['respondida']) {
            throw new InvalidArgumentException('Esta pesquisa já foi respondida.');
        }

        if ($nota < 0 || $nota > 10) {
            throw new InvalidArgumentException('A nota precisa ser de 0 a 10.');
        }

        $falta = trim($falta);

        if ($nota < 10 && $falta === '') {
            throw new InvalidArgumentException('Conte o que falta para chegar ao 10.');
        }

        if (mb_strlen($falta) > self::MAX_TEXTO) {
            throw new InvalidArgumentException('O texto pode ter no máximo ' . self::MAX_TEXTO . ' caracteres.');
        }

        $st = $this->pdo->prepare('UPDATE pesquisas_social SET nota = ?, falta_para_10 = ?, respondida_em = ? WHERE id = ? AND respondida_em IS NULL');
        $st->execute([$nota, $falta, date(DATE_ATOM), $pesquisa['id']]);

        if ($st->rowCount() === 0) {
            throw new InvalidArgumentException('Esta pesquisa já foi respondida.');
        }
    }

    /** Respondidas que ainda não foram tratadas pelo escritório. */
    public function pendentes(): array
    {
        $linhas = $this->pdo->query('SELECT p.id, p.cliente_id, c.nome, p.mes, p.nota, p.falta_para_10, p.respondida_em FROM pesquisas_social p JOIN clientes c ON c.id = p.cliente_id
            WHERE p.respondida_em IS NOT NULL AND p.tratada_em IS NULL ORDER BY p.respondida_em, p.id')->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'cliente_id' => (int) $l['cliente_id'], 'nome' => (string) $l['nome'], 'mes' => (string) $l['mes'],
            'nota' => (int) $l['nota'], 'falta_para_10' => (string) $l['falta_para_10'], 'respondida_em' => (string) $l['respondida_em']], $linhas);
    }

    public function marcarTratada(int $id, string $resumo): void
    {
        $resumo = trim($resumo);

        if (mb_strlen($resumo) > self::MAX_RESUMO) {
            throw new InvalidArgumentException('O resumo pode ter no máximo ' . self::MAX_RESUMO . ' caracteres.');
        }

        $st = $this->pdo->prepare('SELECT tratada_em FROM pesquisas_social WHERE id = ?');
        $st->execute([$id]);
        $linha = $st->fetch(PDO::FETCH_ASSOC);

        if ($linha === false) {
            throw new InvalidArgumentException('Pesquisa não encontrada.');
        }

        if ($linha['tratada_em'] !== null) {
            throw new InvalidArgumentException('Esta pesquisa já foi tratada.');
        }

        $this->pdo->prepare('UPDATE pesquisas_social SET tratada_em = ?, resumo = ? WHERE id = ?')->execute([date(DATE_ATOM), $resumo, $id]);
    }
}
