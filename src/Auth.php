<?php

declare(strict_types=1);

final class Auth
{
    public function __construct(private PDO $pdo)
    {
    }

    public function total(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    }

    public function criar(string $nome, string $email, string $senha, string $papel): int
    {
        $nome = trim($nome);
        $email = strtolower(trim($email));

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException('Informe o nome (até 120 caracteres).');
        }

        // a coluna "email" guarda o LOGIN: pode ser um e-mail ou um login simples (ex.: admin)
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false && !preg_match('/^[a-z0-9][a-z0-9._-]{2,59}$/', $email)) {
            throw new InvalidArgumentException('Informe um login (3 a 60 letras, números, ponto, traço ou sublinhado) ou um e-mail válido.');
        }

        $this->validarSenha($senha);

        if (!in_array($papel, ['admin', 'gestor'], true)) {
            throw new InvalidArgumentException('O papel informado é inválido (use admin ou gestor).');
        }

        $existe = $this->pdo->prepare('SELECT 1 FROM usuarios WHERE email = ?');
        $existe->execute([$email]);

        if ($existe->fetchColumn()) {
            throw new InvalidArgumentException('Esse login já existe.');
        }

        $this->pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, papel, ativo, criado_em) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $papel, date(DATE_ATOM)]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Usuario sem o hash. */
    public function buscar(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, nome, email, papel, ativo, criado_em, abas, nivel FROM usuarios WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();

        return $u === false ? null : $u;
    }

    public function listar(): array
    {
        return $this->pdo->query('SELECT id, nome, email, papel, ativo, criado_em, abas, nivel FROM usuarios ORDER BY papel, nome')->fetchAll();
    }

    /**
     * Abas que podem ser liberadas ou escondidas por pessoa (pedido do dono 01/12/2026), na ordem do menu, com o endereco.
     * Abas novas (Comercial, Financeiro, Gestao, CS...) entram aqui quando forem criadas.
     */
    public const ABAS = ['visao_geral' => ['Visão geral', '/visao-geral'], 'rotina' => ['Rotina', '/'],
        'analise' => ['Análise do dia', '/analise'], // Análise do dia (escritório, 04/12/2026)
        'onboarding' => ['Onboarding', '/onboarding'], 'clientes' => ['Clientes', '/clientes'], 'agentes' => ['Agentes', '/agentes'],
        'automacoes' => ['Automações', '/automacoes'], 'designer' => ['Esteira · Social Media', '/esteira?tipo=social'], 'video_maker' => ['Esteira · Video Maker', '/esteira?tipo=video'],
        'sites' => ['Sites', '/sites'], // Esteira de Sites (site automático, 09/12/2026)
        'google' => ['Perfil Google', '/google'], // Perfil da Empresa no Google (15/12/2026)
        'instagram' => ['Perfil Instagram', '/instagram'], // Perfil do Instagram (21/12/2026)
        'metas' => ['Minhas metas', '/metas'], // Metas dos gestores (14/12/2026)
        'gravacoes' => ['Gravações', '/gravacoes'], // Gravações com o videomaker (09/12/2026)
        'integracoes' => ['Integrações', '/integracoes'], 'equipe' => ['Equipe', '/equipe']];
    /** Abas que o gestor so ve se o admin liberar (fora do padrao dele). */
    // Análise do dia e Gravações: fora do padrão do gestor até o Guilherme liberar (Tarefa 8)
    private const ABAS_FORA_DO_PADRAO_GESTOR = ['visao_geral', 'integracoes', 'equipe', 'designer', 'video_maker', 'analise', 'gravacoes'];

    /** Abas que podem ser marcadas para essa pessoa: todas, para qualquer nivel (pedido do dono 01/12/2026). */
    public static function abasPossiveis(array $u): array
    {
        return array_keys(self::ABAS);
    }

    /**
     * Abas que a pessoa ve (pedido do dono 01/12/2026: editaveis tambem para administradores). Sem escolha salva (NULL):
     * administrador ve todas; gestor ve todas menos Visao geral, Integracoes e Equipe.
     */
    public static function abasDe(array $u): array
    {
        $possiveis = self::abasPossiveis($u);

        if (($u['abas'] ?? null) === null) {
            return ($u['papel'] ?? '') === 'admin' ? $possiveis : array_values(array_diff($possiveis, self::ABAS_FORA_DO_PADRAO_GESTOR));
        }

        return array_values(array_intersect($possiveis, explode(',', (string) $u['abas'])));
    }

    /**
     * Abas que a pessoa realmente abre: as marcadas na Equipe e, para gestor, Minhas metas é automática: aparece só para
     * quem tem pelo menos 1 cliente ($u['tem_clientes'], que o App preenche) e some para quem não tem (social, videomaker),
     * seja qual for a marcação. Quem esconde a aba enquanto as metas estão desligadas é o App (metasEscondida).
     */
    public static function abasEfetivas(array $u): array
    {
        $abas = self::abasDe($u);
        if (($u['papel'] ?? '') !== 'gestor') {
            return $abas;
        }
        $sem = array_values(array_diff($abas, ['metas']));

        return !empty($u['tem_clientes']) ? [...$sem, 'metas'] : $sem;
    }

    public function definirAbas(int $id, array $abas): void
    {
        $abas = array_values(array_intersect(array_keys(self::ABAS), array_map('strval', $abas)));
        $this->pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?')->execute([implode(',', $abas), $id]);
    }

    /**
     * Niveis de acesso criados pelo admin (pedido do dono 02/12/2026): um nome e as abas que ele ve. Por dentro a pessoa e
     * "gestor" (nao gerencia o sistema), com as abas do nivel; Integracoes e Equipe podem ser marcadas se o dono quiser.
     */
    public function niveis(): array
    {
        $v = json_decode((string) ($this->pdo->query("SELECT valor FROM meta WHERE chave = 'niveis'")->fetchColumn() ?: ''), true);

        return is_array($v) ? $v : [];
    }

    /** Nome valido (ate 40 letras) e sem repetir outro nivel; $ignorar = o proprio nivel, ao renomear. */
    private function nomeDeNivel(string $nome, array $niveis, string $ignorar = ''): string
    {
        $nome = trim($nome);

        if ($nome === '' || mb_strlen($nome) > 40) {
            throw new InvalidArgumentException('Dê um nome ao nível de acesso (até 40 letras).');
        }

        $outros = array_filter($niveis, static fn (array $n): bool => $n['id'] !== $ignorar);

        foreach (['administrador', 'admin', 'gestor', ...array_map(static fn (array $n): string => mb_strtolower($n['nome']), $outros)] as $usado) {
            if (mb_strtolower($nome) === $usado) {
                throw new InvalidArgumentException('Já existe um nível chamado "' . $nome . '".');
            }
        }

        return $nome;
    }

    private function salvarNiveis(array $niveis): void
    {
        $this->pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['niveis', json_encode(array_values($niveis), JSON_UNESCAPED_UNICODE)]);
    }

    /** Renomeia um nivel criado (pedido do dono 02/12/2026); as pessoas continuam nele. */
    public function renomearNivel(string $id, string $nome): void
    {
        $niveis = $this->niveis();
        $nome = $this->nomeDeNivel($nome, $niveis, $id);
        $achou = false;

        foreach ($niveis as &$n) {
            if ($n['id'] === $id) {
                $n['nome'] = $nome;
                $achou = true;
            }
        }
        unset($n);

        if (!$achou) {
            throw new InvalidArgumentException('Nível de acesso não encontrado.');
        }

        $this->salvarNiveis($niveis);
    }

    /** Apaga um nivel criado; quem estava nele vira Gestor e continua com as abas que tinha. Devolve quantas pessoas estavam nele. */
    public function excluirNivel(string $id): int
    {
        $niveis = $this->niveis();
        $resto = array_filter($niveis, static fn (array $n): bool => $n['id'] !== $id);

        if (count($resto) === count($niveis)) {
            throw new InvalidArgumentException('Nível de acesso não encontrado.');
        }

        $st = $this->pdo->prepare('UPDATE usuarios SET nivel = NULL WHERE nivel = ?');
        $st->execute([$id]);
        $this->salvarNiveis($resto);

        return $st->rowCount();
    }

    public function criarNivel(string $nome, array $abas): string
    {
        $niveis = $this->niveis();
        $nome = $this->nomeDeNivel($nome, $niveis);

        $abas = array_values(array_intersect(array_keys(self::ABAS), array_map('strval', $abas)));

        if ($abas === []) {
            throw new InvalidArgumentException('Marque pelo menos uma aba para o nível "' . $nome . '".');
        }

        $id = 'n' . bin2hex(random_bytes(4));
        $niveis[] = ['id' => $id, 'nome' => $nome, 'abas' => $abas];
        $this->salvarNiveis($niveis);

        return $id;
    }

    /** Coloca a pessoa num nivel criado (gestor com as abas do nivel) ou tira (null). */
    public function definirNivel(int $id, ?string $nivel): void
    {
        if ($nivel === null) {
            $this->pdo->prepare('UPDATE usuarios SET nivel = NULL WHERE id = ?')->execute([$id]);

            return;
        }

        $n = array_column($this->niveis(), null, 'id')[$nivel] ?? null;

        if ($n === null) {
            throw new InvalidArgumentException('Nível de acesso não encontrado.');
        }

        $this->definirPapel($id, 'gestor');
        $this->pdo->prepare('UPDATE usuarios SET nivel = ? WHERE id = ?')->execute([$nivel, $id]);
        $this->definirAbas($id, $n['abas']);
    }

    /** Nome do nivel para mostrar: o criado, ou Admin/Gestor. */
    public function nomeNivel(array $u): string
    {
        $n = $u['nivel'] ?? null;

        if ($n !== null && $n !== '') {
            return (string) (array_column($this->niveis(), 'nome', 'id')[$n] ?? 'Gestor');
        }

        return ($u['papel'] ?? '') === 'admin' ? 'Admin' : 'Gestor';
    }

    /** Volta as abas ao padrao do nivel de acesso (usado quando o nivel muda). */
    public function abasPadrao(int $id): void
    {
        $this->pdo->prepare('UPDATE usuarios SET abas = NULL WHERE id = ?')->execute([$id]);
    }

    public function definirAtivo(int $id, bool $ativo): void
    {
        $this->pdo->prepare('UPDATE usuarios SET ativo = ? WHERE id = ?')->execute([$ativo ? 1 : 0, $id]);
    }

    /** Muda nome e login de quem ja existe (pedido do dono 30/11/2026). O login continua unico. */
    public function editar(int $id, string $nome, string $email): void
    {
        $nome = trim($nome);
        $email = strtolower(trim($email));

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException('Informe o nome (até 120 caracteres).');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false && !preg_match('/^[a-z0-9][a-z0-9._-]{2,59}$/', $email)) {
            throw new InvalidArgumentException('Informe um login (3 a 60 letras, números, ponto, traço ou sublinhado) ou um e-mail válido.');
        }

        $existe = $this->pdo->prepare('SELECT 1 FROM usuarios WHERE email = ? AND id != ?');
        $existe->execute([$email, $id]);

        if ($existe->fetchColumn()) {
            throw new InvalidArgumentException('Esse login já é de outra pessoa.');
        }

        $this->pdo->prepare('UPDATE usuarios SET nome = ?, email = ? WHERE id = ?')->execute([$nome, $email, $id]);
    }

    /** Nivel de acesso (admin ou gestor). Nunca deixa o sistema sem um administrador ativo. */
    public function definirPapel(int $id, string $papel): void
    {
        if (!in_array($papel, ['admin', 'gestor'], true)) {
            throw new InvalidArgumentException('Nível de acesso inválido.');
        }

        if ($papel === 'gestor') {
            $outros = $this->pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE papel = 'admin' AND ativo = 1 AND id != ?");
            $outros->execute([$id]);

            if ((int) $outros->fetchColumn() === 0) {
                throw new InvalidArgumentException('Precisa ficar pelo menos um administrador ativo.');
            }
        }

        $this->pdo->prepare('UPDATE usuarios SET papel = ? WHERE id = ?')->execute([$papel, $id]);
    }

    public function trocarSenha(int $id, string $nova): void
    {
        $this->validarSenha($nova);
        $this->pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $id]);
    }

    public function bloqueado(string $email, string $ip): bool
    {
        $desde = time() - (int) rotina_config('janela_bloqueio_min') * 60;
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM tentativas_login WHERE email = ? AND ip = ? AND criado_em >= ?');
        $st->execute([strtolower(trim($email)), $ip, $desde]);

        return (int) $st->fetchColumn() >= (int) rotina_config('max_tentativas_login');
    }

    /** Devolve o usuario (sem hash) ou null. Erros contam para o bloqueio; acerto zera. */
    public function autenticar(string $email, string $senha, string $ip): ?array
    {
        $email = strtolower(trim($email));

        if ($this->bloqueado($email, $ip)) {
            return null;
        }

        $st = $this->pdo->prepare('SELECT id, senha_hash, ativo FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        // Compara sempre contra algum hash para nao revelar (pelo tempo) se o e-mail existe.
        $hash = $u !== false ? (string) $u['senha_hash'] : '$2y$10$usesomesillystringforsalt.0000000000000000000000000000000';
        $certa = password_verify($senha, $hash);

        if ($u === false || !$certa || (int) $u['ativo'] !== 1) {
            $this->pdo->prepare('INSERT INTO tentativas_login (email, ip, criado_em) VALUES (?, ?, ?)')->execute([$email, $ip, time()]);

            return null;
        }

        $this->pdo->prepare('DELETE FROM tentativas_login WHERE email = ? AND ip = ?')->execute([$email, $ip]);

        if (password_needs_rehash((string) $u['senha_hash'], PASSWORD_DEFAULT)) {
            $this->pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
        }

        return $this->buscar((int) $u['id']);
    }

    private function validarSenha(string $senha): void
    {
        $min = (int) rotina_config('senha_min');

        if (mb_strlen($senha) < $min) {
            throw new InvalidArgumentException($min > 1 ? 'A senha precisa ter pelo menos ' . $min . ' caracteres.' : 'Informe a senha.');
        }
    }
}
