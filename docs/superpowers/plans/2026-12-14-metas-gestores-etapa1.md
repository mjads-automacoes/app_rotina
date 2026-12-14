# Metas dos gestores · Etapa 1 · Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trocar o XP do dia (só visual) por metas mensais com degraus, calculadas no servidor a partir do que a Rotina já registra (rotina do dia, pedidos, Análise do dia, situação do cliente), com faixa no topo da Rotina, aba "Minhas metas", regras editáveis pelo admin e classificação de churn.

**Architecture:** Um módulo novo `src/Metas.php` (classe `Metas`) **deriva** os pontos lendo as tabelas existentes, dentro do tick que já roda a cada requisição (máx. 1×/min, `App.php` ~linha 93). Cada ponto vira uma linha em `metas_eventos` com chave única `(tipo, ref)`, então rodar a sincronização de novo nunca duplica. Nenhum outro módulo precisa chamar as Metas: mudança de situação do cliente é detectada comparando com uma foto guardada (`metas_situacao`). A base (%) é calculada na hora, não guardada, exceto no fechamento do mês.

**Tech Stack:** PHP 8.2 + SQLite + JavaScript puro, sem dependências; CSP sem script/estilo inline; testes `php tests/run.php` e `node tests/*browser_test.js` (Edge headless).

**Spec:** `docs/superpowers/specs/2026-12-14-metas-gestores-design.md` (ler inteiro antes de começar). Ler também `CLAUDE.md` e `CONTEXTO-NOVA-SESSAO.md` do projeto.

## Global Constraints

- Banco: nova função `v44` em `src/Db.php`, `VERSAO = 44` (comentário da constante ganha "Metas dos gestores: v44").
- Horário de Brasília em tudo; semana = segunda a domingo; todos os métodos recebem `DateTimeImmutable $agora` (nunca `new DateTimeImmutable()` dentro do módulo), para os testes controlarem o tempo.
- Nada de R$ ou valor em dinheiro em tela, evento ou regra.
- Nenhum ranking/comparação visível para gestores; o gestor só vê os próprios números.
- Mudança de regra vale dali para frente: o XP é gravado no evento no momento em que ele nasce e nunca é recalculado.
- Interruptor `ligado` (padrão `false`): desligado, gestores não veem faixa nem aba; admin vê tudo para conferir. Liberar para a equipe é decisão do Guilherme.
- Contagem oficial a partir de `inicio = 2027-01-01`; meses anteriores aparecem como "Temporada de teste".
- Participam: usuários `papel = 'gestor'` ativos + ids em `admins_participantes` (padrão vazio).
- `prefers-reduced-motion`: sem animação de "+XP", giro de medalha nem confete.
- Toda mudança termina com `php tests/run.php` e os testes de navegador passando (regra do `CLAUDE.md`).

## Review Focus

1. **Gestor sem carteira** (0 clientes no mês, ou gestor novo): nada divide por zero; faixa e aba mostram "Sem clientes na carteira este mês" e nenhum degrau.
2. **Semana que atravessa o mês** (ex.: 28/12/2026 a 03/01/2027, logo na virada do início oficial): o item "novidade" da semana pertence ao mês da **segunda-feira** da semana; os dias de rotina contam no mês da própria data.
3. **Sincronização concorrente** (duas requisições no mesmo minuto): `INSERT OR IGNORE` com índice único `(tipo, ref)` garante zero duplicatas; teste roda `sincronizar` duas vezes seguidas.
4. **Cliente oscilando de situação** (Ativo → Churn → Inativo no mesmo mês, ou Churn → Ativo → Churn): no máximo uma pendência aberta por cliente; sair de Churn para Inativo não abre outra.
5. **Teto atingido**: a ação além do teto aparece no extrato com 0 XP e motivo "teto da semana (8)" / "teto do dia", em vez de sumir.

---

## Estrutura de arquivos

| Arquivo | Responsabilidade |
|---|---|
| `src/Db.php` (modificar) | `v44`: tabelas das metas |
| `src/Metas.php` (criar) | Regras, sincronização (carteira, churn, eventos), base, resumo, fechamento, extrato, ações do admin |
| `src/Nucleo.php` (modificar) | `public Metas $metas` |
| `src/App.php` (modificar) | Tick chama `metas->sincronizar`; rotas `/metas` e `/api/metas/*`; aba |
| `src/Auth.php` (modificar) | Aba `metas` em `ABAS` |
| `views/metas.php` (criar) | Casca da aba (o JS desenha) |
| `views/layout.php` (modificar) | `metas.js` na aba |
| `public/assets/metas.js` (criar) | Aba Minhas metas (gestor) + painel do admin |
| `public/assets/rotina.js` (modificar) | Faixa A no lugar do XP do dia |
| `public/assets/app.css` (modificar) | Estilos da faixa, medalhão, extrato, comemoração |
| `tests/metas_test.php` (criar) | Testes de unidade das metas |
| `tests/metas_browser_test.js` (criar) | Faixa, aba, comemoração, admin |
| `scripts/seed-demo.php` (modificar) | Eventos de exemplo para a aba aparecer cheia no preview |
| `CONTEXTO-NOVA-SESSAO.md` (modificar) | Registro da entrega |

Referência visual aprovada: `C:\Users\Guilherme Godeguezi\Documents\Escritório de agente\.superpowers\brainstorm\41511-1797253373\content\degraus-xp.html` (card A = faixa; card B = medalhão; comemoração = botão do card B). Cores do tema Premium (`--acento` etc. em `app.css`), e os temas claro e neon precisam continuar legíveis.

---

### Task 1: Banco v44 e regras

**Files:**
- Modify: `src/Db.php` (constante `VERSAO`, chamada em `migrate`, nova `private static function v44(PDO $pdo)`)
- Create: `src/Metas.php`
- Modify: `src/Nucleo.php`
- Test: `tests/metas_test.php`

**Interfaces:**
- Produces:
  - Tabelas:
    - `metas_eventos(id INTEGER PK, gestor_id INTEGER NOT NULL, cliente_id INTEGER NULL, tipo TEXT NOT NULL, ref TEXT NOT NULL, xp INTEGER NOT NULL, motivo TEXT NOT NULL DEFAULT '', dia TEXT NOT NULL /*Y-m-d*/, autor_id INTEGER NULL, criado_em TEXT NOT NULL)`, `UNIQUE(tipo, ref)`, índice `(gestor_id, dia)`.
    - `metas_carteira(data TEXT, cliente_id INTEGER, gestor_id INTEGER NOT NULL, PRIMARY KEY(data, cliente_id))`.
    - `metas_situacao(cliente_id INTEGER PRIMARY KEY, status TEXT NOT NULL, gestor_id INTEGER NULL)`.
    - `metas_churn(id INTEGER PK, cliente_id INTEGER NOT NULL, gestor_id INTEGER NULL, mes TEXT NOT NULL /*Y-m*/, desde TEXT NOT NULL, estado TEXT NOT NULL CHECK (estado IN ('pendente','comercial','operacao','cancelado','desfeito')), observacao TEXT NOT NULL DEFAULT '', classificado_por INTEGER NULL, classificado_em TEXT NULL)`.
    - `metas_meses(mes TEXT, gestor_id INTEGER, xp INTEGER NOT NULL, base_pct REAL NOT NULL, carteira REAL NOT NULL, degrau TEXT NOT NULL /*'' | bronze | prata | ouro | diamante*/, teste INTEGER NOT NULL, fechado_em TEXT NOT NULL, PRIMARY KEY(mes, gestor_id))`.
    - `metas_regras_log(id INTEGER PK, autor_id INTEGER NOT NULL, antes TEXT NOT NULL, depois TEXT NOT NULL, criado_em TEXT NOT NULL)`.
  - `final class Metas { __construct(PDO $pdo, Rotina $rotina, Clientes $clientes) }`
  - `public const REGRAS_PADRAO` (valores abaixo)
  - `regras(): array` — lê `configuracoes.chave = 'metas_regras'` (JSON) mesclado sobre `REGRAS_PADRAO`.
  - `salvarRegras(array $actor, array $novas, DateTimeImmutable $agora): array` — só admin (`AcessoNegado` senão); valida; grava; registra em `metas_regras_log`; devolve as regras finais.
  - `participantes(): array` — lista de usuários `[id, nome, papel]` que participam.
  - `Nucleo::$metas`.

`REGRAS_PADRAO`:
```php
[
  'ligado' => false,
  'inicio' => '2027-01-01',
  'xp' => ['pedido_criativo' => 30, 'decisao_analise' => 15, 'semana_100' => 100, 'churn_operacao' => -500],
  'tetos' => ['pedido_criativo_semana' => 8, 'decisao_analise_cliente_dia' => 1],
  'bonus_sem_churn_pct' => 10,
  'base_minima_pct' => 90,
  'degraus' => ['bronze' => 60, 'prata' => 110, 'ouro' => 160, 'diamante' => 220], // XP por cliente no mês
  'admins_participantes' => [],
]
```

- [ ] **Step 1: Write the failing tests** em `tests/metas_test.php`:
  - `metas: regras padrão quando nada foi salvo` → `eq(160, $n->metas->regras()['degraus']['ouro'])`, `eq(false, ...['ligado'])`.
  - `metas: admin salva regras e fica no log` → salva `['xp' => ['pedido_criativo' => 40]]`; `regras()['xp']['pedido_criativo'] === 40`, `['xp']['semana_100'] === 100` (mescla), 1 linha em `metas_regras_log`.
  - `metas: gestor não salva regras` → `lanca(fn() => salvarRegras($ana, ...))`.
  - `metas: regras inválidas recusadas` → degraus fora de ordem (`prata` ≤ `bronze`) lança `InvalidArgumentException`; `base_minima_pct` fora de 0–100 lança; teto negativo lança; `churn_operacao` positivo lança.
  - `metas: participantes são gestores mais admins ligados` → com `nucleo_teste()`: participantes = [Ana, Beto]; depois de `admins_participantes => [$admin['id']]`, inclui Admin.
- [ ] **Step 2: Run** `php tests/run.php metas` → FAIL (classe não existe).
- [ ] **Step 3: Implement** a migração `v44`, a classe e o `Nucleo` (`$this->metas = new Metas($pdo, $this->rotina, $this->clientes);` depois de `rotina` e `clientes`). Validação: degraus estritamente crescentes bronze < prata < ouro < diamante, todos > 0; `inicio` no formato `Y-m-d`.
- [ ] **Step 4: Run** `php tests/run.php` → todos passam (os antigos também; migração nova não pode quebrar nenhum).
- [ ] **Step 5: Commit** `git add src/Db.php src/Metas.php src/Nucleo.php tests/metas_test.php && git commit -m "Metas: banco v44 e regras editáveis"`

---

### Task 2: Carteira diária e churn

**Files:**
- Modify: `src/Metas.php`
- Test: `tests/metas_test.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `sincronizar(DateTimeImmutable $agora): void` — por enquanto: (a) foto da carteira de hoje; (b) detecção de churn. As Tasks 3–5 acrescentam passos a este mesmo método.
  - `classificarChurn(array $actor, int $churnId, string $motivo /*'comercial'|'operacao'*/, string $observacao, DateTimeImmutable $agora): void` — só admin; só a partir de `pendente`.
  - `pendenciasChurn(array $actor): array` — admin: lista `[id, cliente_id, cliente_nome, gestor_id, gestor_nome, desde, mes]` das pendentes.

Regras de comportamento:
- **Carteira:** para cada cliente cujo `status` está numa situação com `rotina: true` em `Clientes::situacoes()` (hoje ativo, alerta, churn e colunas criadas) e tem `gestor_id` de participante, grava `metas_carteira(hoje, cliente_id, gestor_id)` com `INSERT OR IGNORE`.
- **Foto da situação:** na 1ª sincronização (tabela vazia) só grava a foto, sem abrir pendência.
- **Entrou em churn:** status anterior com rotina e ≠ `churn`, status novo `churn` **ou** status novo em `{inativo, desligado}` (saída da carteira) → abre `metas_churn` `pendente` com `gestor_id` = gestor da **foto anterior**, `mes` = mês de hoje, **a menos que** já exista pendência `pendente` para o cliente (Review Focus 4). Churn → Inativo não abre outra.
- **Churn desfeito:** status novo com rotina e ≠ `churn` (ex.: volta para ativo) com pendência `pendente` → `cancelado`; com a última em `operacao` no mês corrente ou anterior → `desfeito` + evento `churn_desfeito` (`ref = 'churn:<id>'`, xp = `-regras.xp.churn_operacao`, gestor = o do churn, motivo "Churn desfeito: <cliente>").
- **Classificar `operacao`:** evento `churn_operacao` (`ref = 'churn:<id>'`, xp = `regras.xp.churn_operacao`, dia = hoje, motivo "Churn de operação: <cliente>", `autor_id` = admin). `comercial`: nenhum evento.
- Atualiza a foto no fim.

- [ ] **Step 1: Write the failing tests** (cenário `cenario_auto()`, mudando `status` direto no banco entre duas sincronizações com `$agora` fixo):
  - `metas: carteira do dia registra só clientes da rotina de participantes` → BILL, LAVANDERIA (Ana) e DB (Beto) entram; NOVO não; 2× `sincronizar` = mesmas 3 linhas.
  - `metas: primeira sincronização não abre churn`.
  - `metas: cliente vai para Churn e abre pendência para o gestor de antes` → BILL ativo→churn; `pendenciasChurn($admin)` tem 1 item com `gestor_id` = Ana mesmo depois de trocar o gestor de BILL para Beto na mesma rodada.
  - `metas: Churn depois Inativo não abre segunda pendência`.
  - `metas: volta para ativo cancela pendência`.
  - `metas: classificar operação desconta e desfazer devolve` → classifica operação: evento −500 de Ana; volta para ativo: estado `desfeito` e evento +500; soma dos dois = 0.
  - `metas: classificar comercial não mexe em XP`.
  - `metas: gestor não classifica churn` → `lanca`.
- [ ] **Step 2: Run** `php tests/run.php metas` → FAIL.
- [ ] **Step 3: Implement** os passos em `sincronizar` e os dois métodos.
- [ ] **Step 4: Run** `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `git commit -am "Metas: carteira diária e churn com classificação do admin"` (incluir arquivos novos com `git add`).

---

### Task 3: Eventos de XP de pedidos e da Análise do dia, ajuste e vínculo

**Files:**
- Modify: `src/Metas.php`
- Test: `tests/metas_test.php`

**Interfaces:**
- Consumes: `sincronizar` (Task 2), `regras()`.
- Produces (passos novos em `sincronizar` + métodos):
  - `ajustar(array $actor, int $gestorId, int $xp, string $motivo, DateTimeImmutable $agora): void` — só admin; motivo obrigatório (`InvalidArgumentException` "Escreva o motivo do ajuste."); evento `ajuste`, `ref = 'ajuste:<uniqid>'`, `autor_id` = admin.
  - `pedidosSemVinculo(array $actor, DateTimeImmutable $agora): array` — admin: pedidos `agente = 'criativos'`, `status <> 'cancelado'`, do mês corrente e anterior, com `solicitante_id IS NULL` ou `cliente_id IS NULL`: `[id, codigo, cliente_nome, criado_em, tipo, campos_resumo]`.
  - `vincularPedido(array $actor, int $pedidoId, int $gestorId, int $clienteId): void` — só admin; grava `solicitante_id` e `cliente_id` em `pedidos` (o cliente precisa existir; o gestor precisa ser participante).

Regras:
- **Pedido de criativo:** `pedidos.agente = 'criativos'`, `solicitante_id` participante, `cliente_id` não nulo, `status <> 'cancelado'`, `criado_em` no mês corrente ou anterior (antes do `inicio` também pontua: é a temporada de teste). Evento `pedido_criativo`, `ref = 'pedido:<id>'`, `dia` = data de `criado_em`, mas se esse mês já está em `metas_meses` (fechado) usa o 1º dia do mês aberto. XP = `regras.xp.pedido_criativo`, ou **0 com motivo "teto da semana (N)"** se o gestor já tem `tetos.pedido_criativo_semana` eventos `pedido_criativo` com xp > 0 na mesma semana (seg–dom) da data do evento. Motivo normal: "Pedido de criativo · <cliente>".
- **Pedido cancelado depois:** evento `pedido_criativo` com xp > 0 e o pedido agora `cancelado` → evento `pedido_cancelado`, `ref = 'pedido:<id>'`, xp = −xp original, motivo "Pedido cancelado · <cliente>".
- **Decisão da Análise do dia:** `analise_sugestoes.estado IN ('aprovada','pedida','feita')`, `decidido_por` participante, `decidido_em` no mês corrente ou anterior; cliente = `analises.cliente_id`. Evento `decisao_analise`, `ref = 'sugestao:<id>'`, dia = data de `decidido_em`; XP = `regras.xp.decisao_analise`, ou 0 com "teto do dia" se o gestor já tem `tetos.decisao_analise_cliente_dia` eventos com xp > 0 para o mesmo cliente no mesmo dia. Motivo: "Decisão na Análise do dia · <cliente>". `ignorada` não pontua.
- Tudo com `INSERT OR IGNORE` (Review Focus 3).

- [ ] **Step 1: Write the failing tests:**
  - `metas: pedido de criativo do gestor vale XP` → Ana cria pedido `criativos` para BILL via `$n->pedidos->criar`; após `sincronizar`, 1 evento de 30 XP para Ana.
  - `metas: nono criativo da semana vale zero com motivo` → 9 pedidos na mesma semana: 8×30 e 1×0 com motivo contendo "teto da semana (8)" (Review Focus 5).
  - `metas: pedido sem cliente não pontua até o admin vincular` → `registrarWhatsapp` sem cliente reconhecido aparece em `pedidosSemVinculo`; após `vincularPedido` + `sincronizar`, gera evento para o gestor escolhido.
  - `metas: pedido do admin não pontua ninguém`.
  - `metas: pedido cancelado devolve o XP`.
  - `metas: decisão aprovada na análise vale XP e respeita teto por cliente e dia` → duas sugestões do mesmo cliente decididas no mesmo dia: 15 e 0.
  - `metas: sugestão ignorada não pontua`.
  - `metas: sincronizar duas vezes não duplica` → contagem de `metas_eventos` igual após 2ª chamada.
  - `metas: ajuste manual exige motivo e só admin`.
- [ ] **Step 2: Run** `php tests/run.php metas` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `"Metas: XP de pedidos de criativo, Análise do dia, ajuste e vínculo"`.

---

### Task 4: Base do obrigatório (%) e bônus de semana 100%

**Files:**
- Modify: `src/Metas.php`
- Test: `tests/metas_test.php`

**Interfaces:**
- Consumes: Tasks 1–3; `Rotina::dia(array $actor, string $data, ?int $gestorId)` (devolve `['semana' => [Y-m-d => ['turnos' => [turno => ['clientes' => [item com 'cliente_id','status_tipo']]]]]]`).
- Produces:
  - `base(int $gestorId, string $de, string $ate, DateTimeImmutable $agora): array` → `['devidos' => int, 'cumpridos' => int, 'pct' => float /*0–100, 1 casa*/, 'itens' => ['rotina' => [devidos, cumpridos], 'novidade' => [devidos, cumpridos]]]`. Sem devidos → `pct = 100.0`.
  - Passo novo em `sincronizar`: semanas encerradas (domingo < hoje) a partir do mês anterior → evento `semana_100` (`ref = 'semana:<gestor>:<segunda>'`, xp = `regras.xp.semana_100`, dia = domingo da semana, motivo "Semana com 100% do obrigatório") quando `base` da semana tem `devidos > 0` e `pct == 100`.

Regras do cálculo (só datas ≤ hoje):
- **Rotina:** para cada data no intervalo, cada item de `clientes` da rotina do gestor naquela data (`Rotina::dia` com o usuário do gestor como `$actor`) cujo `cliente_id` está na `metas_carteira` daquela data para esse gestor → devido 1; cumprido se `status_tipo === 'fechado'`. Hoje conta como parcial (o que já está fechado).
- **Novidade:** para cada semana cuja **segunda** cai no intervalo, cada cliente presente na carteira do gestor em algum dia daquela semana → devido 1; cumprido se na semana houver: pedido (qualquer agente, `status <> 'cancelado'`) com `solicitante_id` = gestor e esse `cliente_id`, **ou** decisão da Análise do dia (`aprovada|pedida|feita`) do gestor para esse cliente. A semana corrente conta como devida, para o gestor ver o que falta.

- [ ] **Step 1: Write the failing tests** (usar `$n->rotina->gerarDoDia` / tarefas de `cenario_auto()` como os testes de `rotina_dia_test.php` fazem; datas fixas a partir de `SEGUNDA_6H`):
  - `metas: base conta rotina concluída por cliente e dia` → BILL e LAVANDERIA na segunda; conclui só BILL → `itens.rotina = [2, 1]`.
  - `metas: novidade da semana cumprida por pedido ou decisão` → BILL com pedido = cumprido; LAVANDERIA sem nada = devido.
  - `metas: cliente fora da carteira no dia não é cobrado` → cliente que só entra na carteira na quarta não é cobrado na segunda.
  - `metas: gestor sem carteira tem base 100 e nenhum devido` (Review Focus 1).
  - `metas: semana que atravessa o mês cobra a novidade no mês da segunda` → semana 28/12/2026–03/01/2027: `base(..., '2027-01-01', '2027-01-31')` não inclui a novidade dessa semana; `base(..., '2026-12-01', '2026-12-31')` inclui (Review Focus 2).
  - `metas: semana 100% gera bônus uma vez` → depois do domingo, 1 evento de 100; 2ª sincronização não duplica; semana com 1 item faltando não gera.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `"Metas: base do obrigatório e bônus de semana completa"`.

---

### Task 5: Resumo, degraus, fechamento do mês e bônus sem churn

**Files:**
- Modify: `src/Metas.php`
- Test: `tests/metas_test.php`

**Interfaces:**
- Consumes: Tasks 1–4.
- Produces:
  - `resumo(array $actor, ?int $gestorId, DateTimeImmutable $agora, int $desde = 0): array` — gestor: sempre o próprio (ignora `$gestorId`); admin: o `$gestorId` pedido (obrigatório). Formato:
    ```
    ['ligado'=>bool,'teste'=>bool,'mes'=>'Y-m','gestor'=>['id','nome'],
     'xp'=>int,'carteira'=>float,'sem_carteira'=>bool,
     'degraus'=>[['id'=>'bronze','nome'=>'Bronze','xp'=>int,'atingido'=>bool], …4],
     'degrau'=>'' | id,'proximo'=>null | ['id','nome','falta'=>int],
     'aguardando_base'=>bool,'base_semana'=>float,'base_mes'=>float,'base_minima'=>int,
     'contadores'=>['criativos'=>int,'decisoes'=>int,'churn'=>int],
     'ultimo_evento_id'=>int,'novos'=>[['id','xp','motivo']…] /*eventos com id > ?desde, máx. 5*/]
    ```
  - `extrato(array $actor, ?int $gestorId, string $mes): array` → eventos do mês, mais novo primeiro: `[id, dia, cliente_nome, tipo, xp, motivo, autor_nome]`.
  - `historico(array $actor, ?int $gestorId): array` → linhas de `metas_meses` do gestor.
  - `equipe(array $actor, DateTimeImmutable $agora): array` — só admin: um `resumo` enxuto por participante (`id, nome, xp, degrau, base_mes, carteira, pendencias_churn`).
  - Passo novo em `sincronizar`: fechamento dos meses anteriores ainda não fechados (para cada participante com carteira ou evento no mês).

Regras:
- `xp` = soma de `metas_eventos.xp` do gestor com `dia` no mês.
- `carteira` = linhas de `metas_carteira` do gestor no mês ÷ dias distintos com qualquer linha de carteira no mês (dias em que houve sincronização); 0 se nenhum.
- Limiar de cada degrau = `ceil(regras.degraus[id] * carteira)`; `sem_carteira` quando `carteira == 0` → `degrau = ''`, `proximo = null` (Review Focus 1).
- `degrau` = maior limiar atingido **e** `base_mes >= base_minima_pct`; se algum limiar foi atingido mas a base não → `aguardando_base = true` e `degrau` = ''.
- `teste` = mês < mês de `regras.inicio`.
- `base_semana` = `base(segunda desta semana, hoje)`; `base_mes` = `base(1º do mês, min(hoje, fim do mês))`.
- `contadores`: eventos do mês com xp > 0 de `pedido_criativo` e `decisao_analise`; `churn` = churn `operacao` do gestor no mês.
- **Fechamento** (1ª sincronização de um mês novo): antes de gravar, se o participante não tem `metas_churn` em `operacao` no mês e o mês tem xp > 0 → evento `mes_sem_churn` (`ref = 'semchurn:<gestor>:<Y-m>'`, xp = `round(xp_mes * bonus_sem_churn_pct / 100)`, dia = último dia do mês, motivo "Mês sem churn de operação (+10%)"); depois grava `metas_meses` com xp final, base, carteira, degrau (com a trava) e `teste`. `INSERT OR IGNORE`: o mês fechado não muda mais.
- Gestor sem acesso: `resumo`/`extrato`/`historico` de outro gestor → o gestor sempre recebe o próprio; `equipe`, `pendenciasChurn` só admin.

- [ ] **Step 1: Write the failing tests:**
  - `metas: degrau proporcional à carteira` → carteira média 10 e 1.600 XP → `degrau = 'ouro'`, `proximo.id = 'diamante'`, `proximo.falta = 600`.
  - `metas: degrau travado pela base` → mesmo XP com base 80% → `degrau = ''` e `aguardando_base = true`.
  - `metas: carteira média com cliente que entrou no meio do mês` → 2 clientes em 10 dias + 1 cliente em 5 dos 10 dias → `carteira = 2.5`.
  - `metas: gestor sem carteira não quebra` (Review Focus 1).
  - `metas: fechamento do mês dá bônus sem churn e congela` → virando o mês, evento `mes_sem_churn` = 10% e linha em `metas_meses`; um evento novo com `dia` no mês fechado depois disso não muda `metas_meses`.
  - `metas: mês com churn de operação não ganha bônus`.
  - `metas: dezembro de 2026 é temporada de teste` → `resumo(...)['teste'] === true` em 15/12/2026 e `false` em 05/01/2027.
  - `metas: gestor só vê o próprio resumo` → Ana pedindo `gestorId` do Beto recebe o dela.
  - `metas: novos eventos desde o último visto` → `resumo` com `desde` devolve só os ids maiores.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** `novos` = eventos do gestor com `id > $desde`, mais antigos primeiro, no máximo 5; com `$desde = 0` vem vazio (primeira carga não anima).
- [ ] **Step 4: Run** `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `"Metas: resumo, degraus por carteira e fechamento do mês"`.

---

### Task 6: Tick, rotas e aba

**Files:**
- Modify: `src/App.php` (tick ~linha 93; rotas perto das de `/api/semana` ~linha 947; mapa de abas ~linha 549; tela como `/semana` ~linha 335)
- Modify: `src/Auth.php` (`ABAS`: `'metas' => ['Minhas metas', '/metas']`; fica no padrão do gestor, fora de `ABAS_FORA_DO_PADRAO_GESTOR`)
- Create: `views/metas.php`
- Modify: `views/layout.php` (`metas.js` quando `$ativo === 'metas'`)
- Test: `tests/metas_test.php` (testes de HTTP no padrão de `tests/http_test.php`)

**Interfaces:**
- Consumes: métodos públicos das Tasks 1–5.
- Produces (JSON no padrão `$ok(...)` do `App.php`; erros no padrão já usado):
  - `GET /api/metas/resumo?gestor=&desde=` → `resumo`. Gestor com `ligado = false` → `{ligado:false}` e nada mais.
  - `GET /api/metas/extrato?gestor=&mes=Y-m` → `{eventos: extrato, historico: historico}`.
  - `GET /api/metas/admin` (admin) → `{regras, equipe, pendencias: pendenciasChurn, sem_vinculo: pedidosSemVinculo, participantes_possiveis: [admins]}`.
  - `POST /api/metas/regras` (admin, corpo = regras) → `{regras}`.
  - `POST /api/metas/churn/{id}` (admin, `motivo`, `observacao`).
  - `POST /api/metas/ajuste` (admin, `gestor_id`, `xp`, `motivo`).
  - `POST /api/metas/vincular/{pedidoId}` (admin, `gestor_id`, `cliente_id`).
  - `GET /metas` → tela `metas` (casca com `data-*` de papel e gestor; o JS desenha).
  - Tick: `$this->n->metas->sincronizar($this->agora());` dentro do `try` existente, depois de `sites->sincronizar`.
  - Aba: gestor com `ligado = false` não vê "Minhas metas" no menu nem abre `/metas` (redireciona para `/`).

- [ ] **Step 1: Write the failing tests:**
  - `metas http: gestor recebe o próprio resumo e não vê o de outro`.
  - `metas http: desligado o gestor recebe só ligado=false`.
  - `metas http: rotas de admin recusam gestor` (403 no padrão do `App`).
  - `metas http: admin salva regras e classifica churn pela API`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `"Metas: rotas, tick e aba Minhas metas"`.

---

### Task 7: Faixa no topo da Rotina (modelo A)

**Files:**
- Modify: `public/assets/rotina.js` (função `topo()`, ~linha 143)
- Modify: `public/assets/app.css` (blocos `.gamer*` ~linha 1060 e variantes de tema ~1103/1114)
- Create: `tests/metas_browser_test.js` (padrão de `tests/gravacoes_browser_test.js`: servidor próprio, banco temporário, seed)
- Modify: `scripts/seed-demo.php` (metas ligadas no demo + eventos de exemplo para o admin e um gestor)

**Interfaces:**
- Consumes: `GET /api/metas/resumo`.
- Produces: faixa `#metasFaixa` dentro de `ui.dias`.

Comportamento:
- A faixa **substitui** o "⚡ XP" do dia (`gamer-xp` e o `+N XP` calculado no navegador). Continuam o anel do dia, "x de y concluídos" e a frase.
- Faixa: pílula "⚡ <xp> XP no mês" · "Obrigatório da semana: <base_semana>%" (✅ quando ≥ `base_minima`) · escada com os 4 degraus (limiar abaixo de cada um), degrau atingido aceso, próximo pulsando; selo "Temporada de teste" quando `teste`; "Aguardando a base (mín. 90%)" quando `aguardando_base`; "Sem clientes na carteira este mês" quando `sem_carteira`.
- Carrega `/api/metas/resumo` junto do `/api/rotina` e de novo a cada 60 s e depois de cada conclusão de tarefa. Guarda `ultimo_evento_id` em `localStorage` (`metas:visto:<gestorId>`); para cada item de `novos`, mostra "+<xp> XP · <motivo>" subindo (um por vez). Na primeira carga não anima nada (só grava o id).
- `ligado: false` (gestor) → não desenha a faixa. Admin vendo um gestor (`?gestor=`) vê a faixa daquele gestor.
- Sem estilos inline (CSP): classes em `app.css`; larguras da barra via atributo `style` **não** pode; usar `<progress>` ou `--var` definida por classe/`setProperty` no JS (`el.style.setProperty` é permitido, é CSSOM).
- `prefers-reduced-motion`: sem pulso nem "+XP".

- [ ] **Step 1: Write the failing browser test** `metas_browser_test.js`:
  - login admin (`admin`/`1`), abre `/`, espera `#metasFaixa`; confere texto "XP no mês" e 4 degraus.
  - cria via PHP (script seed no teste) um evento novo para o admin, espera ≤ 65 s **ou** dispara a recarga concluindo uma tarefa; confere que aparece `.gamer-ganho` com "XP".
  - com `ligado = false` gravado e login de gestor: `#metasFaixa` não existe.
  - grava prints (tema escuro e claro) quando `SHOT` estiver definido.
- [ ] **Step 2: Run** `node tests/metas_browser_test.js` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `node tests/metas_browser_test.js` e `node tests/browser_test.js` → PASS (o teste antigo pode olhar o XP do dia: ajustar a asserção antiga para a faixa nova, sem apagar o resto).
- [ ] **Step 5: Commit** `"Metas: faixa de XP e degraus no topo da Rotina"`.

---

### Task 8: Aba Minhas metas do gestor (modelo B) e comemoração

**Files:**
- Create: `public/assets/metas.js`
- Modify: `views/metas.php`, `public/assets/app.css`
- Test: `tests/metas_browser_test.js`

**Interfaces:**
- Consumes: `GET /api/metas/resumo`, `GET /api/metas/extrato`.

Comportamento:
- **Medalhão:** anel SVG até o próximo degrau, medalha do degrau atual (🥉🥈🥇💎; sem degrau: anel vazio e "Rumo ao Bronze"), "Faltam <falta> XP para o <próximo>", base da semana e do mês com o mínimo, contadores (🎨 criativos, ✅ decisões, ⚠️ churn de operação). Etapa 2 acrescenta áudios e conversas: deixar a lista de contadores montada a partir do objeto `contadores`, para entrarem sem mexer no layout.
- **Extrato:** tabela do mês (data, cliente, o que foi, XP, motivo); XP 0 em cinza com o motivo; negativos em vermelho; seletor de mês (meses com evento ou fechados).
- **Histórico:** meses fechados com degrau, XP, base e selo "teste".
- **Comemoração:** se `degrau` mudou para cima desde a última visita (guardado em `localStorage` `metas:degrau:<gestorId>:<mes>`), tela cheia com confete e "Você chegou no <DEGRAU>!" uma vez por degrau por mês; clique fecha. Também dispara na faixa da Rotina (Task 7) se o degrau subir durante o uso. Sem confete com `prefers-reduced-motion` (só o cartão).
- Admin na aba: seletor de gestor (mesmo padrão `?gestor=` da Minha semana) para ver o medalhão/extrato de qualquer participante, e o painel da Task 9 abaixo.

- [ ] **Step 1: Write the failing browser tests:** gestor do demo abre `/metas`: vê medalhão, "Faltam", extrato com pelo menos uma linha e uma linha com 0 XP e motivo de teto; força subida de degrau (evento de ajuste grande via PHP) e confere `#metasFesta` visível uma vez e não de novo no recarregar.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** os testes de navegador e `php tests/run.php` → PASS.
- [ ] **Step 5: Commit** `"Metas: aba Minhas metas com medalhão, extrato e comemoração"`.

---

### Task 9: Painel do admin

**Files:**
- Modify: `public/assets/metas.js`, `views/metas.php`, `public/assets/app.css`
- Test: `tests/metas_browser_test.js`

**Interfaces:**
- Consumes: `GET /api/metas/admin`, `POST /api/metas/regras|churn/{id}|ajuste|vincular/{id}`.

Comportamento (só admin, abaixo do medalhão):
- **Equipe:** uma linha por participante (nome, degrau, XP, base do mês, carteira, pendências de churn); clicar abre o medalhão/extrato dele. Só admin vê (gestor nunca recebe isso da API).
- **Churn para classificar:** cartão por pendência (cliente, gestor, desde) com botões "Comercial" e "De operação" e observação; some ao classificar. Um selo com a contagem aparece no título da aba para o admin quando houver pendência.
- **Pedidos sem vínculo:** lista com seletores de gestor e cliente e botão "Vincular".
- **Ajuste manual:** gestor, XP (pode ser negativo), motivo obrigatório.
- **Regras:** formulário com todos os campos de `REGRAS_PADRAO` (ligado, início, XP de cada ação, tetos, bônus sem churn %, base mínima %, XP por cliente de cada degrau, admins participantes) com o exemplo "Com 10 clientes, o Ouro fica em 1.600 XP" recalculado ao digitar; "Salvar" mostra o erro de validação do servidor quando houver. Aviso fixo: "Mudanças valem daqui para frente."

- [ ] **Step 1: Write the failing browser tests:** admin classifica a pendência de churn do seed como "De operação" e ela some; salva regra `ouro = 170` e o exemplo vira 1.700; degraus fora de ordem mostram o erro; ajuste sem motivo mostra erro; liga/desliga `ligado` e o gestor passa a ver/não ver a aba.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** todos os testes → PASS.
- [ ] **Step 5: Commit** `"Metas: painel do admin (regras, churn, vínculos, ajustes, equipe)"`.

---

### Task 10: Fechamento

**Files:**
- Modify: `CONTEXTO-NOVA-SESSAO.md`
- (sem código novo)

- [ ] **Step 1:** `php tests/run.php` → todos passam; `node tests/browser_test.js`, `node tests/metas_browser_test.js` e os demais `*_browser_test.js` → passam.
- [ ] **Step 2:** subir o preview (`scripts/serve.ps1` ou o jeito descrito no `CONTEXTO`) com o seed, abrir `/` e `/metas` como admin nos temas escuro, claro e neon; conferir faixa, medalhão, comemoração e painel; anexar prints.
- [ ] **Step 3:** atualizar `CONTEXTO-NOVA-SESSAO.md` (o que é, tabelas v44, regras padrão, interruptor `ligado` desligado, etapa 2 pendente).
- [ ] **Step 4:** commit e push no ramo `claude/new-session-10ewul` (regra do projeto: com os testes passando, vai para o ar). Com `ligado = false`, os gestores não veem nada; **ligar é decisão do Guilherme** (avisar no relatório final).
