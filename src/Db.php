<?php

declare(strict_types=1);

/**
 * Consulta que fecha a leitura assim que devolve a linha (28/12/2026). fetch() e fetchColumn() são sempre usados aqui
 * para pegar UMA linha; com a leitura aberta, o SQLite não espera o busy_timeout na gravação seguinte e responde
 * "database is locked" na hora se outro processo estiver gravando (era o erro 500 do /mcp e das telas).
 * Para percorrer várias linhas use fetchAll() ou foreach.
 */
final class Consulta extends PDOStatement
{
    protected function __construct()
    {
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $linha = parent::fetch($mode, $cursorOrientation, $cursorOffset);
        $this->closeCursor();

        return $linha;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $valor = parent::fetchColumn($column);
        $this->closeCursor();

        return $valor;
    }
}

final class Db
{
    public const VERSAO = 50; // Repetir tarefas no Quadro (repeticoes): v50; Ordem manual das tarefas no Quadro da Rotina: v49; Perfil Instagram (aba Instagram): v48; Onboarding com as informações do cliente: v47; Perfil Google (aba Google): v46; Análise do dia para todos os gestores: v45; Metas dos gestores: v44; Minha semana: registro de eventos da carteira (cliente_eventos): v43; Piloto da Análise do dia com a Victória: v42; Esteira social por semana + artes: v41; Pesquisa de satisfação do social: v40; Esteira de Sites: v39; Análise do dia: v34; acesso total do Guilherme: v35; do Brender: v36; piloto da Gabrielly: v37; Gravações: v38

    public static function open(string $caminho): PDO
    {
        $pdo = new PDO('sqlite:' . $caminho, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STATEMENT_CLASS => [Consulta::class], // fecha a leitura: ver Consulta
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        if ($caminho !== ':memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }

        return $pdo;
    }

    /** Abre (e migra) o banco do arquivo configurado. */
    public static function padrao(): PDO
    {
        $dir = (string) rotina_config('data_dir');

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $pdo = self::open($dir . '/rotina.sqlite');
        self::migrate($pdo);

        return $pdo;
    }

    public static function migrate(PDO $pdo): void
    {
        $atual = (int) $pdo->query('PRAGMA user_version')->fetchColumn();

        if ($atual >= self::VERSAO) {
            return;
        }

        // a v4 refaz a tabela clientes: sem as chaves estrangeiras ligadas, o DROP nao apaga em cascata notas e tarefas
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->beginTransaction();

        try {
            if ($atual < 1) {
                self::v1($pdo);
            }

            if ($atual < 2) {
                self::v2($pdo);
            }

            if ($atual < 3) {
                self::v3($pdo);
            }

            if ($atual < 4) {
                self::v4($pdo);
            }

            if ($atual < 5) {
                self::v5($pdo);
            }

            if ($atual < 6) {
                self::v6($pdo);
            }

            if ($atual < 7) {
                self::v7($pdo);
            }

            if ($atual < 8) {
                self::v8($pdo);
            }

            if ($atual < 9) {
                self::v9($pdo);
            }

            if ($atual < 10) {
                self::v10($pdo);
            }

            if ($atual < 11) {
                self::v11($pdo);
            }

            if ($atual < 12) {
                self::v12($pdo);
            }

            if ($atual < 13) {
                self::v13($pdo);
            }

            if ($atual < 14) {
                self::v14($pdo);
            }

            if ($atual < 15) {
                self::v15($pdo);
            }

            if ($atual < 16) {
                self::v16($pdo);
            }

            if ($atual < 17) {
                self::v17($pdo);
            }

            if ($atual < 18) {
                self::v18($pdo);
            }

            if ($atual < 19) {
                self::v19($pdo);
            }

            if ($atual < 20) {
                self::v20($pdo);
            }

            if ($atual < 21) {
                self::v21($pdo);
            }

            if ($atual < 22) {
                self::v22($pdo);
            }

            if ($atual < 23) {
                self::v23($pdo);
            }

            if ($atual < 24) {
                self::v24($pdo);
            }

            if ($atual < 25) {
                self::v25($pdo);
            }

            if ($atual < 26) {
                self::v26($pdo);
            }

            if ($atual < 27) {
                self::v27($pdo);
            }

            if ($atual < 28) {
                self::v28($pdo);
            }

            if ($atual < 29) {
                self::v29($pdo);
            }

            if ($atual < 30) {
                self::v30($pdo);
            }

            if ($atual < 31) {
                self::v31($pdo);
            }

            if ($atual < 32) {
                self::v32($pdo);
            }

            if ($atual < 33) {
                self::v33($pdo);
            }

            // Análise do dia
            if ($atual < 34) {
                self::v34($pdo);
            }

            if ($atual < 35) {
                self::v35($pdo);
            }

            if ($atual < 36) {
                self::v36($pdo);
            }

            if ($atual < 37) {
                self::v37($pdo);
            }

            // Gravações com o videomaker (09/12/2026)
            if ($atual < 38) {
                self::v38($pdo);
            }

            // Esteira de Sites (site automático, 09/12/2026)
            if ($atual < 39) {
                self::v39($pdo);
            }

            // Pesquisa de satisfação do social media (09/12/2026)
            if ($atual < 40) {
                self::v40($pdo);
            }

            // Esteira social por semana + histórico (10/12/2026)
            if ($atual < 41) {
                self::v41($pdo);
            }

            // Piloto da Análise do dia: entra a gestora Victória (11/12/2026)
            if ($atual < 42) {
                self::v42($pdo);
            }

            // Minha semana: eventos da carteira do gestor (11/12/2026)
            if ($atual < 43) {
                self::v43($pdo);
            }

            // Metas dos gestores: eventos de XP, carteira, churn e fechamento mensal (14/12/2026)
            if ($atual < 44) {
                self::v44($pdo);
            }

            // Análise do dia liberada para todos os gestores (15/12/2026)
            if ($atual < 45) {
                self::v45($pdo);
            }

            // Perfil da Empresa no Google: aba Google para quem tem a Rotina (15/12/2026)
            if ($atual < 46) {
                self::v46($pdo);
            }

            // Onboarding com as informações do cliente: cartão na aba Onboarding (16/12/2026)
            if ($atual < 47) {
                self::v47($pdo);
            }

            // Perfil do Instagram: aba Instagram para quem tem a Rotina (21/12/2026)
            if ($atual < 48) {
                self::v48($pdo);
            }

            // Ordem manual das tarefas no Quadro da Rotina (24/12/2026)
            if ($atual < 49) {
                self::v49($pdo);
            }

            // Tarefas que se repetem no Quadro da Rotina (31/12/2026)
            if ($atual < 50) {
                self::v50($pdo);
            }

            $pdo->exec('PRAGMA user_version = ' . self::VERSAO);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            $pdo->exec('PRAGMA foreign_keys = ON');
            throw $e;
        }

        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    /**
     * Esteira social v41 (10/12/2026): o cartão guarda a semana do post (segunda ISO), quando mudou de coluna e quando foi entregue;
     * a virada semanal arquiva o post antigo em esteira_historico (um por cliente por semana).
     */
    private static function v41(PDO $pdo): void
    {
        $cols = array_column($pdo->query('PRAGMA table_info(esteira)')->fetchAll(), 'name');
        foreach (['semana' => 'TEXT', 'etapa_em' => 'TEXT', 'entregue_em' => 'TEXT'] as $c => $tipo) {
            if (!in_array($c, $cols, true)) {
                $pdo->exec("ALTER TABLE esteira ADD COLUMN $c $tipo");
            }
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS esteira_artes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            esteira_id INTEGER NOT NULL REFERENCES esteira(id) ON DELETE CASCADE,
            semana TEXT NOT NULL,
            mime TEXT NOT NULL,
            dados BLOB NOT NULL,
            criado_em TEXT NOT NULL,
            UNIQUE(esteira_id, semana)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS esteira_historico (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            esteira_id INTEGER NOT NULL REFERENCES esteira(id) ON DELETE CASCADE,
            semana TEXT NOT NULL,
            etapa TEXT NOT NULL,
            link TEXT NOT NULL DEFAULT \'\',
            legenda TEXT NOT NULL DEFAULT \'\',
            entregue_em TEXT,
            arquivado_em TEXT NOT NULL,
            arte_id INTEGER REFERENCES esteira_artes(id) ON DELETE SET NULL,
            UNIQUE(esteira_id, semana)
        )');
        $pdo->exec('UPDATE esteira SET etapa_em = atualizado_em WHERE etapa_em IS NULL');
        $up = $pdo->prepare('UPDATE esteira SET semana = ?, entregue_em = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, link, atualizado_em FROM esteira WHERE tipo = 'social' AND semana IS NULL AND (link != '' OR coluna != 'a_produzir')")->fetchAll() as $e) {
            $up->execute([Esteira::semanaDe(new DateTimeImmutable((string) $e['atualizado_em'])), $e['link'] !== '' ? $e['atualizado_em'] : null, $e['id']]);
        }
    }

    /**
     * Gravações v38 (09/12/2026): pedidos de gravação com o videomaker (pedido do gestor, confirmação ou recusa do videomaker,
     * evento no Google Agenda e roteiro). Um turno ativo (aguardando ou confirmada) por videomaker, garantido pelo índice único.
     */
    /**
     * Pesquisa de satisfação v40 (09/12/2026): uma pesquisa por cliente de social por mês, respondida pelo link público (token).
     * A resposta fica pendente até o escritório tratar e gravar o resumo.
     */
    private static function v40(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS pesquisas_social (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            mes TEXT NOT NULL,
            token TEXT NOT NULL UNIQUE,
            criada_em TEXT NOT NULL,
            respondida_em TEXT,
            nota INTEGER,
            falta_para_10 TEXT,
            tratada_em TEXT,
            resumo TEXT,
            UNIQUE(cliente_id, mes)
        )');
    }

    /** v46 (15/12/2026, Perfil Google): a esteira usa a tabela "esteira" (tipo google); aqui só a aba Google para quem tem a Rotina. */
    private static function v46(PDO $pdo): void
    {
        $st = $pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, abas FROM usuarios WHERE abas IS NOT NULL AND abas != ''")->fetchAll() as $u) {
            $abas = explode(',', (string) $u['abas']);
            if (in_array('rotina', $abas, true) && !in_array('google', $abas, true)) {
                $st->execute([implode(',', [...$abas, 'google']), $u['id']]);
            }
        }
    }

    /** v50 (31/12/2026, pedido do dono): cada gestor programa tarefas por dia da semana e hora; a tarefa criada guarda de qual repeticao veio. */
    private static function v50(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS repeticoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dono_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            titulo TEXT NOT NULL,
            cliente_id INTEGER REFERENCES clientes(id) ON DELETE CASCADE,
            lista_id INTEGER NOT NULL REFERENCES listas(id) ON DELETE CASCADE,
            prioridade INTEGER NOT NULL DEFAULT 3,
            dias TEXT NOT NULL,
            hora TEXT NOT NULL,
            ativa INTEGER NOT NULL DEFAULT 1,
            ultima_data TEXT,
            criado_por INTEGER,
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_repeticoes_dono ON repeticoes(dono_id)');

        if (!in_array('repeticao_id', array_column($pdo->query('PRAGMA table_info(tarefas)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE tarefas ADD COLUMN repeticao_id INTEGER REFERENCES repeticoes(id) ON DELETE SET NULL');
        }
    }

    /** v49 (24/12/2026, pedido do dono): posicao da tarefa na coluna do Quadro, escolhida arrastando (vazio = automatica, por prazo). */
    private static function v49(PDO $pdo): void
    {
        if (!in_array('ordem_quadro', array_column($pdo->query('PRAGMA table_info(tarefas)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE tarefas ADD COLUMN ordem_quadro INTEGER');
        }
    }

    /** v48 (21/12/2026, Perfil Instagram): a esteira usa a tabela "esteira" (tipo instagram); aqui só a aba Instagram para quem tem a Rotina. */
    private static function v48(PDO $pdo): void
    {
        $st = $pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, abas FROM usuarios WHERE abas IS NOT NULL AND abas != ''")->fetchAll() as $u) {
            $abas = explode(',', (string) $u['abas']);
            if (in_array('rotina', $abas, true) && !in_array('instagram', $abas, true)) {
                $st->execute([implode(',', [...$abas, 'instagram']), $u['id']]);
            }
        }
    }

    /**
     * v47 (16/12/2026, pedido do dono): o cliente novo entra como cartao da aba Onboarding. Marca "em onboarding" (fora de
     * Clientes, Minha semana, Metas e Analise ate o "Onboarding feito"), a pasta do escritorio (slug) e os dados do cartao
     * (JSON: anotacoes, leitura do escritorio, correcoes, falta). Nenhum cliente que ja existe recebe a marca.
     */
    private static function v47(PDO $pdo): void
    {
        $cols = array_column($pdo->query('PRAGMA table_info(clientes)')->fetchAll(), 'name');
        foreach (['em_onboarding' => 'INTEGER NOT NULL DEFAULT 0', 'slug' => "TEXT NOT NULL DEFAULT ''", 'onboarding' => "TEXT NOT NULL DEFAULT '{}'"] as $c => $tipo) {
            if (!in_array($c, $cols, true)) {
                $pdo->exec("ALTER TABLE clientes ADD COLUMN $c $tipo");
            }
        }
    }

    /** v39 (09/12/2026, site automático): prazo, pausa e dados (JSON) nos cartões da Esteira de Sites; aba Sites para quem tem a Rotina. */
    private static function v39(PDO $pdo): void
    {
        $cols = array_column($pdo->query('PRAGMA table_info(esteira)')->fetchAll(), 'name');
        foreach (['prazo' => 'TEXT', 'pausado_desde' => 'TEXT', 'dias_pausados' => 'INTEGER NOT NULL DEFAULT 0', 'extra' => "TEXT NOT NULL DEFAULT '{}'"] as $c => $tipo) {
            if (!in_array($c, $cols, true)) {
                $pdo->exec("ALTER TABLE esteira ADD COLUMN $c $tipo");
            }
        }
        $st = $pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, abas FROM usuarios WHERE abas IS NOT NULL AND abas != ''")->fetchAll() as $u) {
            $abas = explode(',', (string) $u['abas']);
            if (in_array('rotina', $abas, true) && !in_array('sites', $abas, true)) {
                $st->execute([implode(',', [...$abas, 'sites']), $u['id']]);
            }
        }
    }

    private static function v38(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS gravacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            videomaker_id INTEGER NOT NULL REFERENCES usuarios(id),
            pedido_por INTEGER NOT NULL REFERENCES usuarios(id),
            origem TEXT NOT NULL DEFAULT 'rotina',
            data TEXT NOT NULL,
            turno TEXT NOT NULL,
            estado TEXT NOT NULL DEFAULT 'aguardando',
            roteiro_estado TEXT NOT NULL DEFAULT 'link',
            roteiro_link TEXT NOT NULL DEFAULT '',
            referencia_link TEXT NOT NULL DEFAULT '',
            local TEXT NOT NULL DEFAULT '',
            observacao TEXT NOT NULL DEFAULT '',
            motivo TEXT NOT NULL DEFAULT '',
            evento_estado TEXT NOT NULL DEFAULT 'nenhum',
            evento_id TEXT NOT NULL DEFAULT '',
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL,
            respondido_em TEXT,
            respondido_por INTEGER REFERENCES usuarios(id)
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS gravacoes_turno_ativo ON gravacoes(videomaker_id, data, turno) WHERE estado IN ('aguardando','confirmada')");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gravacoes_cliente ON gravacoes(cliente_id)');
    }

    /**
     * v35 (04/12/2026, pedido do dono): o administrador Guilherme volta a ver todas as abas, inclusive as novas
     * (lista de abas salva = NULL; administrador sem lista ve todas). So mexe no usuario admin chamado Guilherme.
     */
    private static function v35(PDO $pdo): void
    {
        $pdo->exec("UPDATE usuarios SET abas = NULL WHERE papel = 'admin' AND nome = 'Guilherme'");
    }

    /**
     * v36 (04/12/2026, pedido do dono): o administrador Brender Kennidy tambem volta a ver todas as abas.
     */
    private static function v36(PDO $pdo): void
    {
        $pdo->exec("UPDATE usuarios SET abas = NULL WHERE papel = 'admin' AND nome = 'Brender Kennidy'");
    }

    /**
     * v37 (04/12/2026, pedido do dono): piloto da aba Analise do dia com a gestora Gabrielly. Ela continua com as abas
     * padrao de gestor e ganha a Analise do dia. So mexe nela se ainda nao tiver lista de abas propria.
     */
    private static function v37(PDO $pdo): void
    {
        $abas = Auth::abasDe(['papel' => 'gestor', 'abas' => null]);
        $abas[] = 'analise';
        $pdo->prepare("UPDATE usuarios SET abas = ? WHERE papel = 'gestor' AND nome = 'Gabrielly' AND abas IS NULL")
            ->execute([implode(',', array_values(array_unique($abas)))]);
    }

    /**
     * v45 (15/12/2026, pedido do dono): fim do piloto, a Analise do dia vale para todos os gestores de trafego. So entra
     * para gestor com pelo menos 1 cliente (social e videomaker tambem sao papel gestor e ficam como estao). Sem lista
     * de abas propria: padrao de gestor + Analise do dia; com lista propria: so ganha a Analise do dia.
     */
    private static function v45(PDO $pdo): void
    {
        $sel = $pdo->query("SELECT u.id, u.abas FROM usuarios u WHERE u.papel = 'gestor'
            AND EXISTS (SELECT 1 FROM clientes c WHERE c.gestor_id = u.id)");
        $upd = $pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?');
        foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $abas = $u['abas'] === null || $u['abas'] === ''
                ? Auth::abasDe(['papel' => 'gestor', 'abas' => null])
                : explode(',', (string) $u['abas']);
            if (!in_array('analise', $abas, true)) {
                $abas[] = 'analise';
                $upd->execute([implode(',', $abas), $u['id']]);
            }
        }
    }

    /** v44 (14/12/2026, Metas dos gestores): XP, foto da carteira, situacao dos clientes, churn e meses fechados. */
    private static function v44(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS metas_eventos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            gestor_id INTEGER NOT NULL,
            cliente_id INTEGER,
            tipo TEXT NOT NULL,
            ref TEXT NOT NULL,
            xp INTEGER NOT NULL,
            motivo TEXT NOT NULL DEFAULT \'\',
            dia TEXT NOT NULL,
            autor_id INTEGER,
            criado_em TEXT NOT NULL,
            UNIQUE (tipo, ref)
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_metas_eventos_gestor_dia ON metas_eventos(gestor_id, dia)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS metas_carteira (
            data TEXT,
            cliente_id INTEGER,
            gestor_id INTEGER NOT NULL,
            PRIMARY KEY (data, cliente_id)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS metas_situacao (
            cliente_id INTEGER PRIMARY KEY,
            status TEXT NOT NULL,
            gestor_id INTEGER
        )');
        $pdo->exec("CREATE TABLE IF NOT EXISTS metas_churn (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL,
            gestor_id INTEGER,
            mes TEXT NOT NULL,
            desde TEXT NOT NULL,
            estado TEXT NOT NULL CHECK (estado IN ('pendente','comercial','operacao','cancelado','desfeito')),
            observacao TEXT NOT NULL DEFAULT '',
            classificado_por INTEGER,
            classificado_em TEXT
        )");
        $pdo->exec('CREATE TABLE IF NOT EXISTS metas_meses (
            mes TEXT,
            gestor_id INTEGER,
            xp INTEGER NOT NULL,
            base_pct REAL NOT NULL,
            carteira REAL NOT NULL,
            degrau TEXT NOT NULL,
            teste INTEGER NOT NULL,
            fechado_em TEXT NOT NULL,
            PRIMARY KEY (mes, gestor_id)
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS metas_regras_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            autor_id INTEGER NOT NULL,
            antes TEXT NOT NULL,
            depois TEXT NOT NULL,
            criado_em TEXT NOT NULL
        )');
    }

    /**
     * v43 (11/12/2026, Minha semana): registro de quem entrou, trocou de dia, tirou dia ou saiu da carteira.
     * tipo: entrou_semana | trocou_dia | tirou_dia | saiu. Os campos de ID das contas ja existem desde a v9.
     */
    private static function v43(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cliente_eventos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL,
            tipo TEXT NOT NULL,
            dia TEXT NOT NULL DEFAULT '',
            motivo TEXT NOT NULL DEFAULT '',
            autor_id INTEGER,
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cliente_eventos_tipo ON cliente_eventos(tipo, criado_em)');
    }

    /**
     * v42 (11/12/2026, pedido do dono): a gestora Victória entra no piloto da aba Analise do dia. Sem lista de abas
     * propria, fica com as padrao de gestor + Analise do dia; com lista propria, so ganha a Analise do dia.
     */
    private static function v42(PDO $pdo): void
    {
        $sel = $pdo->query("SELECT id, abas FROM usuarios WHERE papel = 'gestor' AND nome IN ('Victória', 'Victoria', 'Vitória', 'Vitoria')");
        $upd = $pdo->prepare('UPDATE usuarios SET abas = ? WHERE id = ?');
        foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $abas = $u['abas'] === null || $u['abas'] === ''
                ? Auth::abasDe(['papel' => 'gestor', 'abas' => null])
                : explode(',', (string) $u['abas']);
            $abas[] = 'analise';
            $upd->execute([implode(',', array_values(array_unique($abas))), $u['id']]);
        }
    }

    /**
     * Análise do dia - v34 (03/12/2026): análise de cada cliente enviada pelo escritório, sugestões que o gestor decide
     * e orçamentos confirmados na tela (o escritório lê e grava na ficha).
     */
    private static function v34(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS analises (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            data TEXT NOT NULL,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            gestor_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            nivel TEXT NOT NULL CHECK (nivel IN ('vermelho','amarelo','verde','cinza')),
            campanha_ativa INTEGER NOT NULL DEFAULT 0,
            dados TEXT NOT NULL DEFAULT '{}',
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_analises_dia ON analises(data, cliente_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS analise_sugestoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            analise_id INTEGER NOT NULL REFERENCES analises(id) ON DELETE CASCADE,
            codigo TEXT NOT NULL,
            tipo TEXT NOT NULL CHECK (tipo IN ('otm','criativo','verba','manual')),
            texto TEXT NOT NULL,
            dados TEXT NOT NULL DEFAULT '{}',
            estado TEXT NOT NULL DEFAULT 'pendente' CHECK (estado IN ('pendente','aprovada','pedida','feita','ignorada','executada','falhou')),
            decidido_por INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            decidido_em TEXT,
            tratada_em TEXT,
            resultado TEXT NOT NULL DEFAULT '',
            atualizado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_analise_sugestoes_codigo ON analise_sugestoes(codigo)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_analise_sugestoes_analise ON analise_sugestoes(analise_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS orcamento_confirmacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            valor REAL NOT NULL,
            unidade TEXT NOT NULL CHECK (unidade IN ('dia','semana','mes')),
            meta REAL,
            google REAL,
            meta_custo REAL,
            confirmado_por INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            confirmado_em TEXT NOT NULL,
            lido_em TEXT
        )");
    }

    /** v20 (01/12/2026): pedido do dono, uma vez so: todos os clientes em Alerta passam para Ativo. */
    /**
     * v33 (02/12/2026, pedido do dono): tarefas de automacao repetidas (a automacao geral e a copia na conta do gestor criavam
     * as duas). No mesmo grupo (gestor, cliente, dia, turno, titulo): se uma ja foi concluida, as abertas saem; se nao, fica a mais antiga.
     */
    private static function v33(PDO $pdo): void
    {
        $grupos = [];

        foreach ($pdo->query("SELECT t.id, t.titulo, t.responsavel_id, t.cliente_id, t.prazo, t.turno, s.tipo FROM tarefas t JOIN status s ON s.id = t.status_id
            WHERE t.origem = 'automacao' ORDER BY t.id")->fetchAll() as $t) {
            $grupos[implode('|', [(string) $t['responsavel_id'], (string) $t['cliente_id'], (string) $t['prazo'], (string) $t['turno'], mb_strtolower(trim((string) $t['titulo']))])][] = $t;
        }

        $del = $pdo->prepare('DELETE FROM tarefas WHERE id = ?');

        foreach ($grupos as $ts) {
            if (count($ts) < 2) {
                continue;
            }

            $feita = array_filter($ts, static fn (array $t): bool => $t['tipo'] === 'fechado') !== [];
            $abertas = array_values(array_filter($ts, static fn (array $t): bool => $t['tipo'] !== 'fechado'));

            foreach ($feita ? $abertas : array_slice($abertas, 1) as $t) {
                $del->execute([$t['id']]);
            }
        }
    }

    /**
     * v32 (02/12/2026, pedido do dono, uma vez so): os clientes atuais que entram na rotina e ainda nao tem dia ganham o dia em
     * que o gestor deles tem menos clientes (o mesmo do botao "Clientes ainda sem dia"). Sem responsavel e "Novo" ficam de fora.
     */
    private static function v32(PDO $pdo): void
    {
        (new Clientes($pdo))->distribuirDiasQueFaltam(['id' => 0, 'papel' => 'admin']);
    }

    /**
     * v31 (02/12/2026, pedido do dono): os clientes do dia entram em "A fazer" como "❗REVISAR CLIENTE - {cliente}".
     * Troca o titulo nas automacoes "uma para cada cliente do dia" e nas tarefas de revisar cliente ainda abertas.
     */
    private static function v31(PDO $pdo): void
    {
        $velho = '/^\W*revisar cliente\s*[-–:]\s*/iu';
        $up = $pdo->prepare('UPDATE automacoes SET acoes = ? WHERE id = ?');

        foreach ($pdo->query('SELECT id, acoes FROM automacoes')->fetchAll() as $a) {
            $acoes = json_decode((string) $a['acoes'], true);

            if (!is_array($acoes)) {
                continue;
            }

            $mudou = false;

            foreach ($acoes as &$acao) {
                if (($acao['tipo'] ?? '') === 'criar_tarefa' && ($acao['por'] ?? '') === 'cliente_agendado' && preg_match($velho, (string) ($acao['titulo'] ?? ''))) {
                    $acao['titulo'] = (string) preg_replace($velho, '❗REVISAR CLIENTE - ', (string) $acao['titulo']);
                    $mudou = true;
                }
            }
            unset($acao);

            if ($mudou) {
                $up->execute([json_encode($acoes, JSON_UNESCAPED_UNICODE), $a['id']]);
            }
        }

        $upT = $pdo->prepare('UPDATE tarefas SET titulo = ? WHERE id = ?');

        foreach ($pdo->query("SELECT t.id, t.titulo FROM tarefas t JOIN status s ON s.id = t.status_id WHERE s.tipo != 'fechado' AND t.titulo LIKE '%revisar cliente%'")->fetchAll() as $t) {
            if (preg_match($velho, (string) $t['titulo'])) {
                $upT->execute([mb_substr((string) preg_replace($velho, '❗REVISAR CLIENTE - ', (string) $t['titulo']), 0, 200), $t['id']]);
            }
        }
    }

    /** v30 (02/12/2026, pedido do dono): niveis de acesso criados pelo admin (usuarios.nivel; a lista fica em meta "niveis"). */
    private static function v30(PDO $pdo): void
    {
        if (!in_array('nivel', array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE usuarios ADD COLUMN nivel TEXT');
        }
    }

    /** v29 (02/12/2026): Esteira de Social Media com as etapas do ClickUp; os cartoes vao para a etapa equivalente. */
    private static function v29(PDO $pdo): void
    {
        foreach (['rebranding' => 'a_produzir', 'a_fazer' => 'a_produzir', 'feito' => 'aprovacao', 'alteracao' => 'ajuste', 'aprovado' => 'publicado'] as $de => $para) {
            $pdo->prepare("UPDATE esteira SET coluna = ? WHERE tipo = 'social' AND coluna = ?")->execute([$para, $de]);
        }

        $pdo->exec("DELETE FROM meta WHERE chave = 'esteira_colunas:social'");
    }

    /** v28 (02/12/2026, pedido do dono): coluna que so aparece no Quadro quando tem tarefa (Kickoff pendente e Resolver acessos). */
    private static function v28(PDO $pdo): void
    {
        if (!in_array('so_com_tarefas', array_column($pdo->query('PRAGMA table_info(status)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE status ADD COLUMN so_com_tarefas INTEGER NOT NULL DEFAULT 0');
        }

        $pdo->exec("UPDATE status SET so_com_tarefas = 1 WHERE lower(nome) IN ('kickoff pendente', 'resolver acessos')");
    }

    /**
     * v27 (02/12/2026): colunas das listas iguais as da Rotina no ClickUp. "Em andamento" vira "Em execução" e "Em revisão"
     * vira "Rever task - criativo" (as tarefas ficam onde estavam); status criados pelo admin vao para o fim.
     */
    private static function v27(PDO $pdo): void
    {
        $pipeline = array_map(static fn (array $c): array => ['antigo' => '', 'nome' => $c[0], 'cor' => $c[1], 'tipo' => $c[2]], Listas::PIPELINE_CLICKUP);
        $pipeline[9]['antigo'] = 'em andamento';
        $pipeline[13]['antigo'] = 'em revisão';

        foreach ($pdo->query('SELECT id FROM listas')->fetchAll(PDO::FETCH_COLUMN) as $lista) {
            // status extras (fora do ClickUp) continuam, depois dos do ClickUp
            $nomes = array_map('mb_strtolower', array_column(Listas::PIPELINE_CLICKUP, 0));
            $st = $pdo->prepare('SELECT nome, cor, tipo FROM status WHERE lista_id = ? ORDER BY ordem');
            $st->execute([$lista]);
            $extras = [];

            foreach ($st->fetchAll() as $s) {
                $k = mb_strtolower((string) $s['nome']);
                if (!in_array($k, [...$nomes, 'em andamento', 'em revisão'], true)) {
                    $extras[] = ['antigo' => $k, 'nome' => (string) $s['nome'], 'cor' => (string) $s['cor'], 'tipo' => (string) $s['tipo']];
                }
            }

            Listas::aplicarPipeline($pdo, (int) $lista, [...$pipeline, ...$extras]);
        }
    }

    /** v26 (02/12/2026): acompanhamento do cliente, como os campos da Rotina no ClickUp (alinhamento, otimizacao, site...). */
    private static function v26(PDO $pdo): void
    {
        $tem = array_column($pdo->query('PRAGMA table_info(clientes)')->fetchAll(), 'name');

        foreach (array_keys(Clientes::ACOMPANHAMENTO) as $campo) {
            if (!in_array('acomp_' . $campo, $tem, true)) {
                $pdo->exec('ALTER TABLE clientes ADD COLUMN acomp_' . $campo . " TEXT NOT NULL DEFAULT ''");
            }
        }
    }

    /** v25 (02/12/2026): fila de avisos para os grupos do WhatsApp (o OpenClaw da chave geral busca pelo MCP e envia). */
    private static function v25(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS avisos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            chave TEXT NOT NULL UNIQUE,
            grupo TEXT NOT NULL,
            cliente_id INTEGER REFERENCES clientes(id) ON DELETE SET NULL,
            texto TEXT NOT NULL,
            criado_em TEXT NOT NULL,
            enviado_em TEXT
        )");
    }

    /** v24 (02/12/2026): esteiras de Social Media (aba Designer) e de Video Maker, um cartao por cliente em cada. */
    private static function v24(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS esteira (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tipo TEXT NOT NULL,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            coluna TEXT NOT NULL,
            responsavel_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            dia TEXT NOT NULL DEFAULT '',
            rebranding INTEGER NOT NULL DEFAULT 0,
            link TEXT NOT NULL DEFAULT '',
            observacao TEXT NOT NULL DEFAULT '',
            proxima_data TEXT,
            aprovado_em TEXT,
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL,
            UNIQUE (tipo, cliente_id)
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_esteira_resp ON esteira(tipo, responsavel_id)');
    }

    /** v23 (02/12/2026, nova Rotina do gestor igual ao ClickUp): status "Aguardando cliente" (tipo andamento) antes do Concluido em cada lista. */
    private static function v23(PDO $pdo): void
    {
        foreach ($pdo->query('SELECT id FROM listas')->fetchAll(PDO::FETCH_COLUMN) as $lista) {
            $tem = $pdo->prepare("SELECT 1 FROM status WHERE lista_id = ? AND lower(nome) = 'aguardando cliente'");
            $tem->execute([$lista]);

            if ($tem->fetchColumn()) {
                continue;
            }

            $min = $pdo->prepare("SELECT MIN(ordem) FROM status WHERE lista_id = ? AND tipo = 'fechado'");
            $min->execute([$lista]);
            $ordem = $min->fetchColumn();
            $ordem = $ordem === null || $ordem === false ? 99 : (int) $ordem;
            $pdo->prepare("UPDATE status SET ordem = ordem + 1 WHERE lista_id = ? AND ordem >= ?")->execute([$lista, $ordem]);
            $pdo->prepare("INSERT INTO status (lista_id, nome, cor, tipo, ordem) VALUES (?, 'Aguardando cliente', '#e16b16', 'andamento', ?)")->execute([$lista, $ordem]);
        }
    }

    /** v22 (01/12/2026, pedido do dono): clientes sem responsavel vao para a situacao oculta "Desligado da operacao". */
    private static function v22(PDO $pdo): void
    {
        $pdo->exec("UPDATE clientes SET status = 'desligado' WHERE gestor_id IS NULL");
    }

    /**
     * v21 (01/12/2026, pedido do dono): cada conta tem as proprias automacoes (automacoes.dono_id). As que ja existiam viram
     * uma copia por pessoa ativa (com o historico, para nada rodar de novo hoje); a que cria tarefa para uma pessoa fixa
     * fica so com essa pessoa. Sem ninguem cadastrado (instalacao nova) ficam como estao: valem para todas as contas.
     */
    private static function v21(PDO $pdo): void
    {
        if (!in_array('dono_id', array_column($pdo->query('PRAGMA table_info(automacoes)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE automacoes ADD COLUMN dono_id INTEGER REFERENCES usuarios(id) ON DELETE CASCADE');
        }

        $pessoas = array_map('intval', $pdo->query('SELECT id FROM usuarios WHERE ativo = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

        if ($pessoas === []) {
            return;
        }

        $copia = $pdo->prepare('INSERT INTO automacoes (nome, ativa, gatilho, gatilho_config, condicoes, acoes, criado_em, ultima_execucao, dono_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $historico = $pdo->prepare('INSERT INTO automacao_execucoes (automacao_id, chave, resumo, criado_em) SELECT ?, chave, resumo, criado_em FROM automacao_execucoes WHERE automacao_id = ?');

        foreach ($pdo->query('SELECT * FROM automacoes WHERE dono_id IS NULL ORDER BY id')->fetchAll() as $a) {
            $fixos = [];

            if ($a['gatilho'] === 'agenda') {
                foreach (json_decode((string) $a['acoes'], true) ?: [] as $acao) {
                    if (($acao['tipo'] ?? '') === 'criar_tarefa' && ($acao['por'] ?? 'unica') === 'unica' && is_int($acao['responsavel'] ?? null)) {
                        $fixos[] = $acao['responsavel'];
                    }
                }
            }

            $donos = $fixos !== [] ? array_values(array_intersect($pessoas, $fixos)) : $pessoas;

            foreach ($donos as $dono) {
                $copia->execute([$a['nome'], $a['ativa'], $a['gatilho'], $a['gatilho_config'], $a['condicoes'], $a['acoes'], $a['criado_em'], $a['ultima_execucao'], $dono]);
                $historico->execute([(int) $pdo->lastInsertId(), $a['id']]);
            }

            $pdo->prepare('DELETE FROM automacao_execucoes WHERE automacao_id = ?')->execute([$a['id']]);
            $pdo->prepare('DELETE FROM automacoes WHERE id = ?')->execute([$a['id']]);
        }
    }

    private static function v20(PDO $pdo): void
    {
        $pdo->exec("UPDATE clientes SET status = 'ativo' WHERE status = 'alerta'");
    }

    /**
     * v19 (01/12/2026): cliente pode ficar "Sem responsavel" (gestor_id vazio). Pedido do dono, uma vez so: os clientes
     * que estavam com o Brender Kennidy ficam sem responsavel (ele continua podendo ser escolhido depois).
     */
    private static function v19(PDO $pdo): void
    {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'clientes'")->fetchColumn();
        $novo = (string) preg_replace('/gestor_id\s+INTEGER\s+NOT\s+NULL/i', 'gestor_id INTEGER', $sql, 1);

        if ($novo !== $sql) {
            $indices = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'clientes' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec((string) preg_replace('/^CREATE TABLE\s+"?clientes"?/i', 'CREATE TABLE clientes_v19', $novo));
            $pdo->exec('INSERT INTO clientes_v19 SELECT * FROM clientes');
            $pdo->exec('DROP TABLE clientes');
            $pdo->exec('ALTER TABLE clientes_v19 RENAME TO clientes');

            foreach ($indices as $indice) {
                $pdo->exec((string) $indice);
            }
        }

        $pdo->exec("UPDATE clientes SET gestor_id = NULL WHERE gestor_id IN (SELECT id FROM usuarios WHERE nome LIKE 'Brender Kenn%')");
    }

    /** v18 (01/12/2026): abas que cada pessoa ve (NULL = todas). Configurado na Equipe. */
    private static function v18(PDO $pdo): void
    {
        if (!in_array('abas', array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE usuarios ADD COLUMN abas TEXT');
        }
    }

    /** v17 (30/11/2026): a tarefa da rotina por cliente passa a se chamar "Revisar Cliente - {cliente}", como no ClickUp. So troca o titulo original. */
    private static function v17(PDO $pdo): void
    {
        $pdo->exec("UPDATE automacoes SET acoes = REPLACE(acoes, '\"titulo\":\"Analisar {cliente}\"', '\"titulo\":\"Revisar Cliente - {cliente}\"') WHERE acoes LIKE '%\"titulo\":\"Analisar {cliente}\"%'");
    }

    /** v16 (30/11/2026): pedido do dono, uma vez so: todos os clientes que ja existem ficam com Meta Ads marcado (Google Ads ele marca a mao). */
    private static function v16(PDO $pdo): void
    {
        $pdo->exec("UPDATE clientes SET plataformas = CASE WHEN plataformas = '' THEN 'meta' ELSE plataformas || ',meta' END
            WHERE (',' || plataformas || ',') NOT LIKE '%,meta,%'");
    }

    /** v15 (30/11/2026): de onde veio o pedido aos agentes ("rotina" ou "whatsapp", lancado pelo OpenClaw via MCP). */
    private static function v15(PDO $pdo): void
    {
        if (!in_array('origem', array_column($pdo->query('PRAGMA table_info(pedidos)')->fetchAll(), 'name'), true)) {
            $pdo->exec("ALTER TABLE pedidos ADD COLUMN origem TEXT NOT NULL DEFAULT 'rotina'");
        }
    }

    /** v14 (30/11/2026): chave do agente tambem guardada cifrada, para a chave geral do Escritorio conseguir ler as dos agentes. */
    private static function v14(PDO $pdo): void
    {
        if (!in_array('cifrada', array_column($pdo->query('PRAGMA table_info(agente_chaves)')->fetchAll(), 'name'), true)) {
            $pdo->exec("ALTER TABLE agente_chaves ADD COLUMN cifrada TEXT NOT NULL DEFAULT ''");
        }
    }

    /** v13 (30/11/2026): chaves dos agentes do OpenClaw para o MCP (/mcp). Guarda so o hash; uma chave ativa por agente. */
    private static function v13(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS agente_chaves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            agente TEXT NOT NULL,
            prefixo TEXT NOT NULL DEFAULT '',
            hash TEXT NOT NULL UNIQUE,
            criado_por INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            criado_em TEXT NOT NULL,
            ultimo_uso TEXT,
            revogada_em TEXT
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agente_chaves_agente ON agente_chaves(agente)');
    }

    /**
     * v12 (30/11/2026): colunas do quadro de clientes criadas pelo admin (lista na tabela meta, chave "situacoes").
     * A situacao deixa de ter regra fixa no banco: quem valida e Clientes::situacoes(). Refaz a tabela como a v4.
     */
    private static function v12(PDO $pdo): void
    {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'clientes'")->fetchColumn();
        $novo = (string) preg_replace("/\s*CHECK \(status IN \([^)]*\)\)/", '', $sql, 1);

        if ($novo === $sql) {
            return; // ja sem a regra
        }

        $indices = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'clientes' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec((string) preg_replace('/^CREATE TABLE\s+"?clientes"?/i', 'CREATE TABLE clientes_v12', $novo));
        $pdo->exec('INSERT INTO clientes_v12 SELECT * FROM clientes');
        $pdo->exec('DROP TABLE clientes');
        $pdo->exec('ALTER TABLE clientes_v12 RENAME TO clientes');

        foreach ($indices as $indice) {
            $pdo->exec((string) $indice);
        }
    }

    /** v11 (30/11/2026): nova situacao de cliente "inativo" (coluna Inativo no quadro). Refaz a tabela como a v4. */
    private static function v11(PDO $pdo): void
    {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'clientes'")->fetchColumn();

        if (str_contains($sql, "'inativo'") || !str_contains($sql, 'CHECK (status')) {
            return;
        }

        $novo = str_replace("CHECK (status IN ('novo','ativo','alerta','churn'))", "CHECK (status IN ('novo','ativo','alerta','churn','inativo'))", $sql);

        if ($novo === $sql) {
            throw new RuntimeException('v11: nao encontrei a regra de status da tabela clientes.');
        }

        $indices = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'clientes' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec((string) preg_replace('/^CREATE TABLE\s+"?clientes"?/i', 'CREATE TABLE clientes_v11', $novo));
        $pdo->exec('INSERT INTO clientes_v11 SELECT * FROM clientes');
        $pdo->exec('DROP TABLE clientes');
        $pdo->exec('ALTER TABLE clientes_v11 RENAME TO clientes');

        foreach ($indices as $indice) {
            $pdo->exec((string) $indice);
        }
    }

    /** v10 (27/11/2026): ordem dos clientes na Rotina, escolhida arrastando pelos 6 pontinhos (vazio = ordem alfabetica). */
    private static function v10(PDO $pdo): void
    {
        if (!in_array('ordem_rotina', array_column($pdo->query('PRAGMA table_info(tarefas)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE tarefas ADD COLUMN ordem_rotina INTEGER');
        }
    }

    /**
     * v9 (27/11/2026, aba Agentes): dados da ficha que os formularios dos agentes puxam, e os pedidos aos agentes
     * com a linha do tempo de cada um (status, perguntas, respostas, entregas, aprovacao).
     */
    private static function v9(PDO $pdo): void
    {
        $colunas = array_column($pdo->query('PRAGMA table_info(clientes)')->fetchAll(), 'name');

        foreach (['meta_conta_id', 'meta_paginas', 'google_ads_id', 'whatsapp_comercial', 'dominio', 'cores', 'logo', 'endereco', 'horario'] as $coluna) {
            if (!in_array($coluna, $colunas, true)) {
                $pdo->exec("ALTER TABLE clientes ADD COLUMN {$coluna} TEXT NOT NULL DEFAULT ''");
            }
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS pedidos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            agente TEXT NOT NULL,
            tipo TEXT NOT NULL,
            cliente_id INTEGER REFERENCES clientes(id) ON DELETE SET NULL,
            cliente_nome TEXT NOT NULL DEFAULT '',
            prioridade TEXT NOT NULL DEFAULT 'normal',
            prazo TEXT NOT NULL,
            solicitante_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            aprovador_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL,
            status TEXT NOT NULL DEFAULT 'a_fazer' CHECK (status IN ('a_fazer','fazendo','falta_informacao','para_aprovacao','ajuste','concluido','cancelado')),
            campos TEXT NOT NULL DEFAULT '{}',
            versao INTEGER NOT NULL DEFAULT 0,
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pedidos_status ON pedidos(status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pedidos_cliente ON pedidos(cliente_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS pedido_eventos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            pedido_id INTEGER NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
            autor TEXT NOT NULL DEFAULT '',
            usuario_id INTEGER,
            tipo TEXT NOT NULL,
            texto TEXT NOT NULL DEFAULT '',
            dados TEXT NOT NULL DEFAULT '{}',
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pedido_eventos ON pedido_eventos(pedido_id)');
    }

    /**
     * v8 (24/11/2026, pedido do dono): hora em que a tarefa foi iniciada, para o tempo de execucao de cada cliente.
     * Tarefas antigas: usa o primeiro registro de mudanca para um status "em andamento".
     */
    private static function v8(PDO $pdo): void
    {
        if (!in_array('iniciada_em', array_column($pdo->query('PRAGMA table_info(tarefas)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE tarefas ADD COLUMN iniciada_em TEXT');
        }

        $pdo->exec("UPDATE tarefas SET iniciada_em = (
            SELECT MIN(a.criado_em) FROM tarefa_atividades a JOIN status s ON s.lista_id = tarefas.lista_id AND s.tipo = 'andamento'
            WHERE a.tarefa_id = tarefas.id AND a.tipo = 'status' AND a.texto LIKE '% → ' || s.nome
        ) WHERE iniciada_em IS NULL");
    }

    /**
     * v7 (24/11/2026, pedido do dono): editar e excluir notas. A nota excluida fica marcada (nao some do banco)
     * para a sincronizacao com o ClickUp nao trazer de volta um comentario que o dono apagou aqui.
     */
    private static function v7(PDO $pdo): void
    {
        if (!in_array('excluida', array_column($pdo->query('PRAGMA table_info(cliente_notas)')->fetchAll(), 'name'), true)) {
            $pdo->exec('ALTER TABLE cliente_notas ADD COLUMN excluida INTEGER NOT NULL DEFAULT 0');
        }
    }

    /** v6 (24/11/2026, pedido do dono): entregaveis de cada cliente (lista separada por virgula). */
    private static function v6(PDO $pdo): void
    {
        if (!in_array('entregaveis', array_column($pdo->query('PRAGMA table_info(clientes)')->fetchAll(), 'name'), true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN entregaveis TEXT NOT NULL DEFAULT ''");
        }
    }

    /** v5 (24/11/2026, pedido do dono): CNPJ, cidade e estado do cliente (no lugar do "Site do Cliente" na ficha). */
    private static function v5(PDO $pdo): void
    {
        $colunas = array_column($pdo->query('PRAGMA table_info(clientes)')->fetchAll(), 'name');

        foreach (['cnpj', 'cidade', 'estado'] as $coluna) {
            if (!in_array($coluna, $colunas, true)) {
                $pdo->exec("ALTER TABLE clientes ADD COLUMN {$coluna} TEXT NOT NULL DEFAULT ''");
            }
        }
    }

    /**
     * v4 (24/11/2026, pedido do dono): a situacao do cliente vira um kanban com Novo, Ativo, Alerta e Churn.
     * "pausado" passa a ser "alerta". O SQLite nao muda um CHECK: a tabela e refeita com o mesmo desenho, so com a lista nova.
     */
    private static function v4(PDO $pdo): void
    {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'clientes'")->fetchColumn();
        $novo = str_replace("CHECK (status IN ('ativo','novo','pausado'))", "CHECK (status IN ('novo','ativo','alerta','churn'))", $sql);

        if ($novo === $sql) {
            if (str_contains($sql, "'alerta','churn'") || !str_contains($sql, 'CHECK (status')) {
                return; // ja esta no formato novo
            }

            throw new RuntimeException('v4: nao encontrei a regra de status da tabela clientes.');
        }

        $indices = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'clientes' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec((string) preg_replace('/^CREATE TABLE\s+"?clientes"?/i', 'CREATE TABLE clientes_v4', $novo));
        // copia ainda com "pausado" (a regra nova so vale depois da troca abaixo)
        $pdo->exec('PRAGMA ignore_check_constraints = ON');
        $pdo->exec('INSERT INTO clientes_v4 SELECT * FROM clientes');
        $pdo->exec("UPDATE clientes_v4 SET status = 'alerta' WHERE status NOT IN ('novo','ativo','alerta','churn')");
        $pdo->exec('PRAGMA ignore_check_constraints = OFF');
        $pdo->exec('DROP TABLE clientes');
        $pdo->exec('ALTER TABLE clientes_v4 RENAME TO clientes');

        foreach ($indices as $indice) {
            $pdo->exec((string) $indice);
        }
    }

    private static function v1(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE usuarios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            senha_hash TEXT NOT NULL,
            papel TEXT NOT NULL CHECK (papel IN ('admin','gestor')),
            ativo INTEGER NOT NULL DEFAULT 1,
            criado_em TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE clientes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            gestor_id INTEGER NOT NULL REFERENCES usuarios(id),
            nome TEXT NOT NULL,
            descricao TEXT NOT NULL DEFAULT '',
            link TEXT NOT NULL DEFAULT '',
            dias TEXT NOT NULL DEFAULT '',
            turno TEXT NOT NULL DEFAULT 'manha' CHECK (turno IN ('manha','tarde','fechamento')),
            status TEXT NOT NULL DEFAULT 'ativo' CHECK (status IN ('ativo','novo','pausado')),
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX idx_clientes_gestor ON clientes(gestor_id)');
        $pdo->exec("CREATE TABLE andamento (
            data TEXT NOT NULL,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            status TEXT NOT NULL CHECK (status IN ('pendente','andamento','concluido')),
            usuario_id INTEGER NOT NULL,
            atualizado_em TEXT NOT NULL,
            PRIMARY KEY (data, cliente_id)
        )");
        $pdo->exec("CREATE TABLE checklist_modelo (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            turno TEXT NOT NULL CHECK (turno IN ('manha','tarde','fechamento')),
            chave TEXT NOT NULL,
            texto TEXT NOT NULL,
            ordem INTEGER NOT NULL,
            automatico INTEGER NOT NULL DEFAULT 0,
            UNIQUE (turno, chave)
        )");
        $pdo->exec("CREATE TABLE checklist_marcas (
            data TEXT NOT NULL,
            gestor_id INTEGER NOT NULL REFERENCES usuarios(id),
            turno TEXT NOT NULL,
            chave TEXT NOT NULL,
            PRIMARY KEY (data, gestor_id, turno, chave)
        )");
        $pdo->exec("CREATE TABLE registros (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            data TEXT NOT NULL,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            usuario_id INTEGER NOT NULL REFERENCES usuarios(id),
            tipo TEXT NOT NULL DEFAULT 'analise',
            nota TEXT NOT NULL DEFAULT '',
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX idx_registros_data ON registros(data)');
        $pdo->exec("CREATE TABLE tentativas_login (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            ip TEXT NOT NULL,
            criado_em INTEGER NOT NULL
        )");
        $pdo->exec('CREATE INDEX idx_tentativas ON tentativas_login(email, ip, criado_em)');

        // Checklist padrao (pode virar editavel depois). "automatico": o item se marca sozinho quando todos os clientes do turno estao concluidos.
        $itens = [
            ['manha', 'grupos', 'Atenção nos grupos', 0],
            ['manha', 'contas', 'Verificar contas e saldo', 0],
            ['manha', 'prioridades', 'Organizar prioridades do dia', 0],
            ['manha', 'analisar', 'Analisar {n} clientes', 1],
            ['manha', 'otimizacoes', 'Executar otimizações, testes e publicações', 0],
            ['tarde', 'grupos', 'Atenção nos grupos', 0],
            ['tarde', 'analisar', 'Analisar {n} clientes', 1],
            ['tarde', 'otimizacoes', 'Executar otimizações, testes e publicações', 0],
            ['tarde', 'retornos', 'Responder clientes pendentes', 0],
            ['fechamento', 'analisar', 'Analisar {n} clientes', 1],
            ['fechamento', 'resultados', 'Registrar resultados do dia', 0],
            ['fechamento', 'pendencias', 'Anotar pendências para amanhã', 0],
        ];
        $ins = $pdo->prepare('INSERT INTO checklist_modelo (turno, chave, texto, ordem, automatico) VALUES (?, ?, ?, ?, ?)');

        foreach ($itens as $i => [$turno, $chave, $texto, $auto]) {
            $ins->execute([$turno, $chave, $texto, $i + 1, $auto]);
        }
    }

    /** v3: o site ficticio (https://exemplo.com/...) dos clientes de demonstracao fica em branco (pedido do dono, 19/11/2026). */
    private static function v3(PDO $pdo): void
    {
        $existe = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'meta'")->fetchColumn();
        $valor = $existe ? $pdo->query("SELECT valor FROM meta WHERE chave = 'demo'")->fetchColumn() : false;
        $ids = $valor === false ? [] : array_map('intval', (array) (json_decode((string) $valor, true)['clientes'] ?? []));

        if ($ids !== []) {
            $pdo->exec("UPDATE clientes SET link = '' WHERE link LIKE 'https://exemplo.com/%' AND id IN (" . implode(',', $ids) . ')');
        }
    }

    /** v2: tarefas estilo ClickUp (listas, status, etiquetas, checklist, comentarios), automacoes internas e ficha completa do cliente. */
    private static function v2(PDO $pdo): void
    {
        foreach (['andamento', 'checklist_marcas', 'checklist_modelo', 'registros'] as $antiga) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $antiga);
        }

        foreach ([
            "empresa TEXT NOT NULL DEFAULT ''", "contato_nome TEXT NOT NULL DEFAULT ''", "contato_telefone TEXT NOT NULL DEFAULT ''",
            "contato_email TEXT NOT NULL DEFAULT ''", "plataformas TEXT NOT NULL DEFAULT ''", "orcamento TEXT NOT NULL DEFAULT ''",
            "observacoes TEXT NOT NULL DEFAULT ''", 'clickup_id TEXT', 'clickup_dados TEXT',
        ] as $coluna) {
            $pdo->exec('ALTER TABLE clientes ADD COLUMN ' . $coluna);
        }

        $pdo->exec('CREATE UNIQUE INDEX idx_clientes_clickup ON clientes(gestor_id, clickup_id) WHERE clickup_id IS NOT NULL');
        $pdo->exec("CREATE TABLE cliente_notas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
            autor TEXT NOT NULL DEFAULT '',
            texto TEXT NOT NULL,
            origem TEXT NOT NULL DEFAULT 'manual',
            origem_id TEXT,
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE UNIQUE INDEX idx_notas_origem ON cliente_notas(cliente_id, origem, origem_id) WHERE origem_id IS NOT NULL');

        $pdo->exec("CREATE TABLE listas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            cor TEXT NOT NULL DEFAULT '#7c5cff',
            criado_em TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE status (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lista_id INTEGER NOT NULL REFERENCES listas(id) ON DELETE CASCADE,
            nome TEXT NOT NULL,
            cor TEXT NOT NULL DEFAULT '#94a3b8',
            tipo TEXT NOT NULL CHECK (tipo IN ('aberto','andamento','fechado')),
            ordem INTEGER NOT NULL
        )");
        $pdo->exec("CREATE TABLE tarefas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lista_id INTEGER NOT NULL REFERENCES listas(id),
            cliente_id INTEGER REFERENCES clientes(id) ON DELETE SET NULL,
            status_id INTEGER NOT NULL REFERENCES status(id),
            titulo TEXT NOT NULL,
            descricao TEXT NOT NULL DEFAULT '',
            prioridade INTEGER NOT NULL DEFAULT 3 CHECK (prioridade BETWEEN 1 AND 4),
            responsavel_id INTEGER REFERENCES usuarios(id),
            prazo TEXT,
            turno TEXT CHECK (turno IS NULL OR turno IN ('manha','tarde','fechamento')),
            origem TEXT NOT NULL DEFAULT 'manual',
            origem_chave TEXT,
            criado_por INTEGER,
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL,
            concluida_em TEXT
        )");
        $pdo->exec('CREATE UNIQUE INDEX idx_tarefas_origem ON tarefas(origem_chave) WHERE origem_chave IS NOT NULL');
        $pdo->exec('CREATE INDEX idx_tarefas_resp_prazo ON tarefas(responsavel_id, prazo)');
        $pdo->exec('CREATE INDEX idx_tarefas_cliente ON tarefas(cliente_id)');
        $pdo->exec('CREATE TABLE etiquetas (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT NOT NULL UNIQUE, cor TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE tarefa_etiquetas (
            tarefa_id INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
            etiqueta_id INTEGER NOT NULL REFERENCES etiquetas(id) ON DELETE CASCADE,
            PRIMARY KEY (tarefa_id, etiqueta_id)
        )');
        $pdo->exec('CREATE TABLE tarefa_itens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tarefa_id INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
            texto TEXT NOT NULL,
            feito INTEGER NOT NULL DEFAULT 0,
            ordem INTEGER NOT NULL
        )');
        $pdo->exec("CREATE TABLE tarefa_atividades (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tarefa_id INTEGER NOT NULL REFERENCES tarefas(id) ON DELETE CASCADE,
            usuario_id INTEGER,
            tipo TEXT NOT NULL,
            texto TEXT NOT NULL DEFAULT '',
            criado_em TEXT NOT NULL
        )");
        $pdo->exec('CREATE INDEX idx_atividades_tarefa ON tarefa_atividades(tarefa_id, id)');
        $pdo->exec("CREATE TABLE automacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            ativa INTEGER NOT NULL DEFAULT 1,
            gatilho TEXT NOT NULL,
            gatilho_config TEXT NOT NULL DEFAULT '{}',
            condicoes TEXT NOT NULL DEFAULT '{}',
            acoes TEXT NOT NULL DEFAULT '[]',
            criado_em TEXT NOT NULL,
            ultima_execucao TEXT
        )");
        $pdo->exec("CREATE TABLE automacao_execucoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            automacao_id INTEGER NOT NULL REFERENCES automacoes(id) ON DELETE CASCADE,
            chave TEXT NOT NULL,
            resumo TEXT NOT NULL DEFAULT '',
            criado_em TEXT NOT NULL,
            UNIQUE (automacao_id, chave)
        )");
        $pdo->exec('CREATE TABLE meta (chave TEXT PRIMARY KEY, valor TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE configuracoes (chave TEXT PRIMARY KEY, valor TEXT NOT NULL)');

        // ---- padroes: duas listas e as automacoes que montam a rotina diaria
        $agora = date(DATE_ATOM);
        $lista = $pdo->prepare('INSERT INTO listas (id, nome, cor, criado_em) VALUES (?, ?, ?, ?)');
        $status = $pdo->prepare('INSERT INTO status (lista_id, nome, cor, tipo, ordem) VALUES (?, ?, ?, ?, ?)');
        $lista->execute([1, 'Rotina diária', '#7c5cff', $agora]);
        $lista->execute([2, 'Geral', '#22b8cf', $agora]);

        foreach ([
            1 => [['A fazer', '#94a3b8', 'aberto'], ['Em andamento', '#3b82f6', 'andamento'], ['Concluído', '#22c55e', 'fechado']],
            2 => [['A fazer', '#94a3b8', 'aberto'], ['Em andamento', '#3b82f6', 'andamento'], ['Em revisão', '#f59e0b', 'andamento'], ['Concluído', '#22c55e', 'fechado']],
        ] as $listaId => $itens) {
            foreach ($itens as $i => [$nome, $cor, $tipo]) {
                $status->execute([$listaId, $nome, $cor, $tipo, $i + 1]);
            }
        }

        $auto = $pdo->prepare('INSERT INTO automacoes (nome, ativa, gatilho, gatilho_config, condicoes, acoes, criado_em) VALUES (?, 1, ?, ?, ?, ?, ?)');
        $semana = ['dias' => ['segunda', 'terca', 'quarta', 'quinta', 'sexta'], 'hora' => '05:00'];
        $json = static fn (array $v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE);
        $auto->execute(['Rotina diária dos clientes', 'agenda', $json($semana), '{}', $json([
            ['tipo' => 'criar_tarefa', 'lista_id' => 1, 'titulo' => 'Analisar {cliente}', 'por' => 'cliente_agendado', 'turno' => 'cliente', 'prazo' => 'hoje', 'prioridade' => 3],
        ]), $agora]);

        foreach ([
            'Checklist da manhã' => ['manha', ['Atenção nos grupos', 'Verificar contas e saldo', 'Organizar prioridades do dia', 'Executar otimizações, testes e publicações']],
            'Checklist da tarde' => ['tarde', ['Atenção nos grupos', 'Executar otimizações, testes e publicações', 'Responder clientes pendentes']],
            'Checklist do fechamento' => ['fechamento', ['Registrar resultados do dia', 'Anotar pendências para amanhã']],
        ] as $nome => [$turno, $titulos]) {
            $acoes = array_map(static fn (string $t): array => ['tipo' => 'criar_tarefa', 'lista_id' => 1, 'titulo' => $t, 'por' => 'gestor', 'turno' => $turno, 'prazo' => 'hoje', 'prioridade' => 3], $titulos);
            $auto->execute([$nome, 'agenda', $json($semana), '{}', $json($acoes), $agora]);
        }

        $auto->execute(['Tarefa atrasada ganha prioridade alta', 'prazo_vencido', '{}', '{}', $json([
            ['tipo' => 'definir_prioridade', 'prioridade' => 2],
            ['tipo' => 'adicionar_etiqueta', 'nome' => 'atrasada'],
        ]), $agora]);
    }
}
