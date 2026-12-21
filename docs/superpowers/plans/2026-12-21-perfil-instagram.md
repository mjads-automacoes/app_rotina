# Perfil do Instagram · plano de construção

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Todo cliente novo ganha, sozinho, um cartão na aba "Perfil Instagram" da Rotina com a bio, o nome, os links e os ajustes prontos para o gestor aplicar; o escritório escreve a proposta e confere pela API depois do "Apliquei".

**Architecture:** A esteira usa a tabela `esteira` com `tipo = 'instagram'`. A lógica do `PerfilGoogle` vira uma classe base `PerfilEsteira`, e `PerfilGoogle` e `PerfilInstagram` são filhas que dizem o tipo, os itens e os rótulos. No escritório: padrão, agente, validador e conferência pela API, no molde do `perfil-google`.

**Tech Stack:** PHP 8.2 + SQLite (Rotina, testes `php tests/run.php [filtro]`, PHP em `/c/Users/Guilherme Godeguezi/Tools/php`), JS puro na tela, Node 20 (`node --test`) no escritório, Graph API v23.0 (só leitura).

**Spec:** `docs/superpowers/specs/2026-12-21-perfil-instagram-design.md`

## Global Constraints

- Rotina: `C:\Users\Guilherme Godeguezi\Documents\app_rotina` (git, branch `claude/new-session-10ewul`). Escritório: `C:\Users\Guilherme Godeguezi\Documents\Escritório de agente` (sem git: antes de mudar um arquivo que já existe, copie para `<arquivo>.bak-20261221`).
- Tipo da esteira: `instagram`. Aba: `instagram`, rótulo "Perfil Instagram", rota `/instagram`, API `/api/instagram`.
- Colunas iguais às do Google: `na_fila`, `falta_acesso`, `proposta`, `aplicando`, `otimizado`, `nao_fazer`. Prazo: **3 dias úteis**. `falta_acesso` pausa o prazo.
- Itens (ids fixos, nesta ordem): `antes`, `nome_perfil`, `bio`, `links`, `categoria`, `botoes_contato`, `destaques`, `foto_perfil`. Todos `"modo": "manual"`.
- Limites: `nome_perfil` até **30** caracteres; `bio` até **150** caracteres (contar com `mb_strlen` / `Array.from`); até **5** links.
- UTM do link do site: `utm_source=instagram&utm_medium=social&utm_campaign=bio`. WhatsApp: `https://wa.me/55<DDD+número>?text=Ol%C3%A1!%20Vim%20pelo%20Instagram`.
- "Otimizado" só com **tudo pronto**: pelo escritório, só se todos os itens menos `antes` estiverem marcados feitos; pelo botão **Conferi** do gestor, sempre.
- O escritório **nunca** move para `nao_fazer` e nunca escreve no Instagram nem fala com cliente.
- Textos da tela em português do Brasil, no tom das abas Sites e Perfil Google.
- Publicar = push para `claude/new-session-10ewul`, **só com `php tests/run.php` todo verde e com OK do Guilherme**. Aviso à equipe só com OK separado.

## Review Focus

1. **Cliente antigo do Google não pode quebrar:** depois de extrair a base, `php tests/run.php perfil` (testes do Google) passa sem mudar nenhuma linha dos testes. (Task 1)
2. **Gestor de um cliente não vê nem mexe no cartão de outro gestor**, no Instagram como no Google. (Task 2, teste `perfil instagram: gestor só vê os próprios`)
3. **Escritório tentando pôr em Otimizado com item sem marcar** recebe erro dizendo quais itens faltam; o cartão fica em Aplicando. (Task 2 e Task 4)
4. **Bio com emoji ou quebra de linha** conta caracteres certo (150 como o Instagram conta) e a conferência pela API não acusa diferença só por espaço ou `\r\n`. (Task 5 e Task 6)
5. **Ficha sem WhatsApp e sem site:** o validador recusa um item `links` vazio ou inventado; a proposta sai sem `links` e com pendência. (Task 5)

---

### Task 1: Classe base `PerfilEsteira` (sem mudar o comportamento do Google)

**Files:**
- Create: `src/PerfilEsteira.php`
- Modify: `src/PerfilGoogle.php` (fica só com o que é do Google)
- Test: `tests/perfil_google_test.php` (não muda), `tests/google_browser_test.js` (não muda)

**Interfaces:**
- Produces: `abstract class PerfilEsteira` com `public const COLUNAS`, `DO_ESCRITORIO`, `PRAZO_DIAS_UTEIS = 3` e todos os métodos públicos que hoje estão em `PerfilGoogle` (`cartoes`, `obter`, `adicionar`, `porNaEsteira`, `foraDaEsteira`, `sincronizar`, `prazo`, `paraEscritorio`, `moverEscritorio`, `proposta`, `pendencias`, `respostas`, `marcarTratado`, `acaoGestor`, `nomeColuna`, `maisDiasUteis`), com as mesmas assinaturas.
- Pontos que cada filha define:
  - `protected const TIPO` (`'google'`), `public const ITENS`, `public const SO_MANUAL`, `protected const ROTULO_APLIQUEI` (`'Apliquei no Google'`);
  - `protected function motivoParaNaoOtimizar(array $extra): ?string` (a base devolve `null`; usado por `moverEscritorio` quando a coluna é `otimizado`).
- Todo SQL com `'google'` fixo passa a usar `static::TIPO` (parâmetro, não concatenação).

- [ ] **Step 1:** Rode `php tests/run.php perfil` e `php tests/run.php mcp` e anote quantos passam (linha de base).
- [ ] **Step 2:** Mova a lógica para `PerfilEsteira`; `final class PerfilGoogle extends PerfilEsteira` fica com `TIPO`, `ITENS`, `SO_MANUAL`, `ROTULO_APLIQUEI` e o comentário do topo. O rótulo do botão `apliquei` em `ACOES` sai de `static::ROTULO_APLIQUEI`.
- [ ] **Step 3:** Rode `php tests/run.php` inteiro. Esperado: o mesmo número de testes da linha de base, todos passando, nenhum teste editado.
- [ ] **Step 4:** Commit `git add src/PerfilEsteira.php src/PerfilGoogle.php && git commit -m "perfil google: lógica comum numa base para servir também o Instagram"`.

### Task 2: `PerfilInstagram` na Rotina (classe, migração, onboarding, regra do Otimizado)

**Files:**
- Create: `src/PerfilInstagram.php`, `tests/perfil_instagram_test.php`
- Modify: `src/Db.php` (`VERSAO = 48`, `v48`), `src/Nucleo.php`, `src/Onboarding.php` (`TAREFAS`, construtor, fim do `concluir`), `src/Auth.php:73` (aba), `src/App.php:99` (`sincronizar`)

**Interfaces:**
- Consumes: `PerfilEsteira` (Task 1).
- Produces:
  - `final class PerfilInstagram extends PerfilEsteira` com `TIPO = 'instagram'`, `ITENS` dos Global Constraints, `SO_MANUAL = ITENS`, `ROTULO_APLIQUEI = 'Apliquei no Instagram'`, `SEM_MARCAR = ['antes']`;
  - `motivoParaNaoOtimizar(array $extra): ?string` → `null` se todo item da proposta fora de `SEM_MARCAR` tem `feito`; senão `'Faltam itens marcados: <títulos separados por vírgula>.'`;
  - `Nucleo::$perfilInstagram`; `Onboarding::__construct(..., ?PerfilGoogle $perfilGoogle = null, ?PerfilInstagram $perfilInstagram = null)`;
  - `Onboarding::TAREFAS['instagram'] = 'OTIMIZAR PERFIL INSTAGRAM'`, origem `perfil-instagram:<cliente_id>`, fora da lista `tarefas` do `meta onboarding:` (não segura o cliente como Novo, igual ao `google`);
  - `Db::v48`: acrescenta `instagram` às `abas` de quem tem `rotina` (mesma forma da `v46`);
  - `Auth`: `'instagram' => ['Perfil Instagram', '/instagram']`.
- `paraEscritorio` devolve, por cartão, `itens_feitos` e `itens_faltando` (ids), para o agente saber se já pode mover. Se for mais simples, ponha esses campos na base (vale para o Google também).

- [ ] **Step 1: Testes que falham** em `tests/perfil_instagram_test.php` (helpers no estilo `pg_cliente` / `pg_com_proposta`, prefixo `pi_`):
  - `perfil instagram: onboarding feito cria cartão em Na fila com prazo de 3 dias úteis e a tarefa OTIMIZAR PERFIL INSTAGRAM`: concluir numa sexta `2026-12-11 10:00` → coluna `na_fila`, prazo `2026-12-16`, tarefa `OTIMIZAR PERFIL INSTAGRAM - <NOME>` do gestor; o cartão do Google também existe; `adicionar` de novo não duplica.
  - `perfil instagram: lembrete não segura o cliente como Novo`: o `meta onboarding:<id>` não lista `instagram` em `tarefas`.
  - `perfil instagram: proposta aceita só os ids fixos e só modo manual`: item `descricao` → erro; item `bio` com `"modo": "api"` → erro.
  - `perfil instagram: escritório não põe em Otimizado com item sem marcar`: proposta com `antes`, `bio`, `links`; gestor clica `apliquei`; `moverEscritorio($id, 'otimizado')` lança `InvalidArgumentException` com `Faltam itens marcados: Bio, Links.`; depois de `marcar_item` em `bio` e `links` (o `antes` não precisa), o mesmo `moverEscritorio` passa.
  - `perfil instagram: Conferi do gestor leva para Otimizado mesmo com item sem marcar`.
  - `perfil instagram: escritório não move para Não fazer`: `moverEscritorio($id, 'nao_fazer')` → erro.
  - `perfil instagram: gestor só vê os próprios`: cartão da Ana não aparece em `cartoes($bruno)` e `acaoGestor($bruno, …)` → `Perfil não encontrado.`
  - `perfil instagram: cliente desligado vai para Não fazer no sincronizar`.
  - `perfil instagram: v48 dá a aba instagram a quem tem rotina`.
- [ ] **Step 2:** `php tests/run.php "perfil instagram"` → falham (classe não existe).
- [ ] **Step 3:** Implemente o que está em Interfaces.
- [ ] **Step 4:** `php tests/run.php` inteiro → tudo passa.
- [ ] **Step 5:** Commit `"perfil instagram: esteira, cartão no onboarding feito e regra do Otimizado"`.

### Task 3: Aba "Perfil Instagram" na tela

**Files:**
- Create: `views/instagram.php`, `tests/instagram_browser_test.js` (copiar a forma de `tests/google_browser_test.js`)
- Modify: `src/App.php` (tela `instagram` perto da linha 376, mapa de abas perto da 635, rotas `/api/instagram` perto da 1136), `views/layout.php:25,62`, `public/assets/google.js` (passa a ler a base da API do `data-api` da `<section>`; `views/google.php` ganha `data-api="/api/google"`)

**Interfaces:**
- Consumes: `PerfilInstagram` (Task 2).
- Produces: `GET /api/instagram` (`cartoes`, `colunas`, `fora`), `POST /api/instagram/por_na_esteira`, `POST /api/instagram/{id}/{acao}`, com as mesmas respostas das rotas do Google.
- Tela: título "Perfil Instagram"; subtítulo "Todo cliente novo tem o Instagram ajustado em até 3 dias úteis. O escritório escreve a bio, o nome e os links; você copia cada item, aplica no Instagram, marca o que fez e clica **Apliquei**. O escritório confere pela API e fecha o cartão quando tudo estiver marcado."; legenda do pausado "pausado (falta acesso ao Instagram)". O item `antes` aparece sem caixinha de feito.
- Erro do botão (ex.: "Faltam itens marcados") aparece como o Google já mostra os erros.

- [ ] **Step 1:** Teste HTTP que falha em `tests/http_test.php`: `http: GET /api/instagram devolve os cartões do gestor` (gestor com aba `instagram` recebe 200 e `colunas` com 6 itens; usuário sem a aba recebe 403 como no Google).
- [ ] **Step 2:** `php tests/run.php http` → falha.
- [ ] **Step 3:** Implemente rotas, view, `data-api` no JS e o item da navegação.
- [ ] **Step 4:** `php tests/run.php` → passa. Rode `node tests/google_browser_test.js` e `node tests/instagram_browser_test.js` (o de Instagram: abre `/instagram`, vê o cartão, clica Copiar da bio, marca item, clica Apliquei). Esperado: os dois passam.
- [ ] **Step 5:** Commit `"perfil instagram: aba na Rotina"`.

### Task 4: Ferramentas MCP do escritório

**Files:**
- Modify: `src/Mcp.php` (construtor com `?PerfilInstagram $perfilInstagram = null` no fim, ferramentas perto da linha 242, despacho perto da 651; `soGoogle` vira `soPerfil(string $agente, ?PerfilEsteira $p, callable $fn)`), `src/Nucleo.php`
- Test: `tests/mcp_test.php`

**Interfaces:**
- Consumes: `PerfilInstagram` (Task 2).
- Produces (só para o agente `escritorio`, mesmos argumentos das `google_*`): `listar_instagram {coluna?}` → `{perfis}`, `instagram_mover {id, coluna, nota}` (enum `DO_ESCRITORIO`), `instagram_proposta {id, itens}`, `instagram_pendencias {id, pendencias, reabrir?}`, `instagram_respostas {}` → `{respostas}`, `instagram_marcar_tratado {id, item}`. Descrições dizem que **o Instagram não é editado pela API**, que `otimizado` só passa com todos os itens marcados e que `nao_fazer` é do gestor.

- [ ] **Step 1:** Testes que falham: `mcp: escritório lista e grava proposta do instagram` (listar → 1 cartão; `instagram_proposta` → `ok`) e `mcp: instagram_mover para otimizado com item sem marcar devolve o erro` (resposta de erro com `Faltam itens marcados`) e `mcp: ferramentas instagram_* não aparecem para outro agente`.
- [ ] **Step 2:** `php tests/run.php mcp` → falham.
- [ ] **Step 3:** Implemente.
- [ ] **Step 4:** `php tests/run.php` → tudo passa.
- [ ] **Step 5:** Commit `"perfil instagram: ferramentas do escritório na MCP"`.

### Task 5: Padrão e validador no escritório

**Files:**
- Create: `base-conhecimento/padrao-perfil-instagram.md`, `ferramentas/instagram-perfil/validar-proposta.mjs`, `ferramentas/instagram-perfil/validar-proposta.test.mjs`

**Interfaces:**
- Produces: `export const ITENS`, `export const UTM = "utm_source=instagram&utm_medium=social&utm_campaign=bio"`, `export const TEXTO_WHATSAPP = "Ol%C3%A1!%20Vim%20pelo%20Instagram"`, `export function whatsappDaFicha(ficha: string): string | null` (dígitos da linha `Número de WhatsApp (com DDD):`, sem `55`; vazio, `_` ou `[PENDENTE]` → `null`), `export function validarProposta(proposta, ficha): { ok: boolean, erros: string[] }`. CLI: `node ferramentas/instagram-perfil/validar-proposta.mjs <slug>` lê `clientes/<slug>/instagram-perfil/proposta.json` e a `ficha.md`, imprime `{ ok, erros }`, sai com 1 se não ok.
- Padrão: o texto da seção "A proposta", "Pendências típicas", "Conferência automática" e "Cliente sem Instagram" do spec, no formato do `padrao-perfil-google.md`.

- [ ] **Step 1: Testes que falham** (`node --test`):
  - `aceita a proposta completa` (todos os ids, `links` com site + UTM e `wa.me` com o número da ficha) → `ok: true`;
  - `recusa id fora da lista`, `recusa modo api`, `exige antes, nome_perfil e bio`;
  - `nome_perfil com 31 caracteres é recusado`; `bio com 151 é recusada`; `bio de 150 com emoji passa` (conta por `Array.from`);
  - `bio com link, @dominio, wa.me ou telefone é recusada`; `bio com R$ só passa se a ficha diz que pode divulgar preço (linha "Pode divulgar preço…: sim")`; `bio com "garantido", "100%" ou "antes e depois" é recusada`;
  - `links: site sem a UTM exata é recusado`; `wa.me com número diferente da ficha é recusado`; `links com 6 linhas é recusado`; `item links sem nenhuma linha é recusado`;
  - `ficha sem WhatsApp e proposta sem links passa` (o item não entra).
- [ ] **Step 2:** `node --test ferramentas/instagram-perfil/validar-proposta.test.mjs` → falham.
- [ ] **Step 3:** Implemente. Formato de cada linha de `links`: `Título: URL`.
- [ ] **Step 4:** Os testes passam; `node --test ferramentas/google-perfil/validar-proposta.test.mjs` continua passando.

### Task 6: Conferência pela API

**Files:**
- Create: `ferramentas/instagram-perfil/conferir.mjs`, `ferramentas/instagram-perfil/conferir.test.mjs`
- Modify: `ferramentas/social/estilo-instagram.mjs` (só exportar a leitura do perfil, sem mudar o que o script faz)

**Interfaces:**
- Produces:
  - em `estilo-instagram.mjs`: `export async function lerPerfil(arroba: string): Promise<{username, name, biography, website, profile_picture_url} | null>` (mesmo token `privado/meta-publicar-token.txt`, conta do portfólio ou `business_discovery`);
  - `export function compararPerfil(proposta, perfil): { bateu: boolean, diferencas: string[] }`: `bio` x `biography` comparando com espaços e quebras (`\r\n`, `\n`, espaços repetidos) normalizados; `nome_perfil` x `name` (trim); host do 1º link (sem `www.`) x host de `website` (`wa.me` também aceita `api.whatsapp.com`). Item ausente na proposta não é comparado. `perfil === null` → `bateu: false`, `diferencas: ["Não consegui ler o perfil (pessoal, privado ou @ errado)"]`;
  - CLI `node ferramentas/instagram-perfil/conferir.mjs <slug>`: lê a proposta e o @ da ficha (mesmas regras do `estilo-instagram.mjs`), imprime `{ bateu, diferencas }`; só lê, nunca escreve.
  - `antes`: o agente usa `lerPerfil` para montar o item `antes` (texto: Nome, Bio, Link, data da leitura).

- [ ] **Step 1: Testes que falham** de `compararPerfil`: `bate com quebras de linha diferentes`, `acusa bio diferente`, `acusa nome diferente`, `aceita www. no site`, `aceita api.whatsapp.com para wa.me`, `perfil nulo não bate`.
- [ ] **Step 2:** `node --test ferramentas/instagram-perfil/conferir.test.mjs` → falham.
- [ ] **Step 3:** Implemente.
- [ ] **Step 4:** Testes passam. Rode `node ferramentas/social/estilo-instagram.mjs --slug <um cliente com Instagram>` e confira que gera o mesmo `perfil.json` de antes.

### Task 7: Agente, ferramenta da Rotina, rodada e manual

**Files:**
- Create: `.claude/agents/perfil-instagram.md`
- Modify: `ferramentas/rotina/rotina.mjs:38-41` (`DO_INSTAGRAM` e `PERMITIDAS`), `C:\Users\Guilherme Godeguezi\.claude\scheduled-tasks\mjads-producao-pedidos\SKILL.md` (gatilho perto da linha 48 e passo novo depois do 3d), `CLAUDE.md` (linha "Perfil Instagram" na tabela de setores, depois de "Perfil Google")

**Interfaces:**
- Consumes: ferramentas da Task 4, validador da Task 5, `conferir.mjs` e `lerPerfil` da Task 6.
- Agente (`model: claude-opus-5-5`), mesma ordem do `perfil-google.md`:
  1. `instagram_respostas` primeiro (apliquei: marcar tratado; conferi: histórico; nao_fazer: histórico com motivo; resposta de pendência: só o que o gestor escreveu).
  2. Cartões em `aplicando`: rode `conferir.mjs`. Bateu e `itens_faltando` vazio → `instagram_mover` para `otimizado` com a nota "conferido pela API" e histórico. Bateu com item faltando → nota na linha do tempo (pela pendência `"Falta marcar: <itens>"`). Não bateu → pendência com as diferenças.
  3. Até 3 propostas novas por rodada, prazo mais curto primeiro: achar o cliente; ficha diz sem Instagram ou que não quer mexer → pendência "Cliente sem Instagram ou não quer que mexam no perfil: confirmar e, se for o caso, clicar Não fazer" e `falta_acesso`; sem @ → pendência e `falta_acesso`; `lerPerfil` nulo → pendência "Perfil é pessoal ou privado: mudar para conta profissional" e `falta_acesso`; senão escreve `clientes/<slug>/instagram-perfil/proposta.json` e `proposta.md`, valida (no máximo 2 voltas), grava proposta, pendências (ou `[]`), move para `proposta`, histórico.
  4. Nunca: inventar dado, mexer no Instagram, falar com cliente, mover para `nao_fazer`.
- Rodada: "Perfil Instagram" só roda **se existir `.claude/agents/perfil-instagram.md`** (mesma trava do 3d); gatilho = `instagram_respostas` não vazio, ou cartão em `na_fila`/`aplicando`, ou `falta_acesso` com pendência respondida.

- [ ] **Step 1:** Escreva os arquivos (backup `.bak-20261221` dos que já existem). Se a sessão não conseguir escrever em `.claude` (aconteceu no Perfil Google), deixe o texto do agente em `docs/superpowers/plans/perfil-instagram-agente.md` e avise o Guilherme para copiar.
- [ ] **Step 2:** `node ferramentas/rotina/rotina.mjs listar_instagram '{}'` contra a Rotina publicada (depois da Task 8) devolve `{ perfis: [...] }`.

### Task 8: Ensaio e publicação (só com OK do Guilherme)

- [ ] **Step 1:** `php tests/run.php` todo verde; os dois testes `node --test` do escritório verdes; os testes de navegador do Google e do Instagram verdes.
- [ ] **Step 2:** Mostre ao Guilherme o resumo e peça o OK para publicar. Com OK: `git push origin claude/new-session-10ewul`.
- [ ] **Step 3:** Ensaio com **um** cliente real escolhido pelo Guilherme: admin põe na esteira (botão "pôr na esteira"), roda o agente, confere a proposta no cartão. Nada é aplicado no Instagram sem o gestor.
- [ ] **Step 4:** Grave a memória do projeto (`perfil-instagram.md` + linha no `MEMORY.md`) com o que está no ar e o que falta (aviso à equipe só com OK).
