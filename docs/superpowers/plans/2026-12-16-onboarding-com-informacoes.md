# Onboarding com as informações do cliente · plano de construção

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** o cliente novo entra pela aba Onboarding da Rotina como um cartão com as anotações da reunião; o escritório lê e devolve "o que entendeu / o que falta / boas-vindas"; no "Onboarding feito" o cliente aparece em Clientes já completo e o escritório monta a ficha.

**Architecture:**
- **Cartão de onboarding:** é um registro da tabela `clientes` com a marca `em_onboarding = 1`, mais um JSON `onboarding` com as anotações, a leitura, as correções e a lista "falta". A listagem de clientes esconde quem tem a marca.
- **Escritório:** conversa com a Rotina por 4 ferramentas MCP novas da chave geral, no padrão das ferramentas do Perfil Google.
- **Computador:** a rodada de 10 em 10 minutos (`mjads-producao-pedidos`) lê os cartões e monta as fichas.
- **Diretor (VPS):** passa a criar o cartão em vez da pasta.

**Tech Stack:** PHP 8.2 + SQLite (Rotina, sem framework), JS puro nas telas, Node 20 (`ferramentas/rotina/rotina.mjs`), Claude Agent SDK no Diretor da VPS.

**Spec:** `docs/superpowers/specs/2026-12-16-onboarding-com-informacoes-design.md` (leia antes; as "Decisões tomadas na revisão" 1 a 8 valem como requisito).

## Global Constraints

- **Rotina, testes e publicação:**
  - Para rodar os testes, ponha o PHP no PATH: `export PATH="/c/Users/Guilherme Godeguezi/Tools/php:$PATH"`.
  - Rode `php tests/run.php` em segundo plano ou com tempo longo, porque leva mais de 120 s.
  - Um teste já falha antes desta obra: "esteira social MCP: entregar_post … esperado "2026-12-07"". Ele não conta.
- **Commits:** `git -c user.name=Claude -c user.email=noreply@anthropic.com commit`, mensagem em português terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- **Push:** só no fim (Tarefa 4), para `claude/new-session-10ewul`, com `git pull --rebase` antes e testes passando. Publicar é o push.
- **Migração:** a próxima livre é **v47** (`Db::VERSAO` hoje = 46). Siga o padrão `if ($atual < 47) { self::v47($pdo); }`.
- **Clientes antigos não mudam:** a migração não marca ninguém com `em_onboarding`. Só os cartões criados pelas telas ou ferramentas novas têm a marca.
- **Nada vai ao cliente.** Nenhuma mensagem nova para a equipe, com uma exceção: a resposta do Diretor a quem mandou "novo cliente:".
- **Dados sensíveis:** nunca copiados para a leitura, a ficha ou a boas-vindas (CPF, CNPJ, cartão, senha). O servidor recusa leitura com CPF, cartão ou senha (Tarefa 3).
- **VPS:** só por trecho, com backup em `~/backups/onboarding-cartao-<data>/`. Nunca suba o `CLAUDE.md` ou o `AGENTS.md` locais inteiros por cima sem conferir o diff.
- **Texto para o usuário:** português do Brasil e simples. Os nomes das colunas da aba ficam como estão: Agendar, Agendado, Feito.

## Review Focus

1. **Gestor abrindo ou salvando o cartão de outro gestor** (id trocado na URL ou na API): recebe "Cliente não encontrado". Teste na Tarefa 2.
2. **Anotações editadas depois da leitura:** o cartão volta a ficar pendente de leitura, a releitura mantém os campos corrigidos e os itens "falta" resolvidos. Teste na Tarefa 3.
3. **"Onboarding feito" clicado duas vezes, ou antes da leitura:** a segunda vez dá erro como hoje. Sem leitura, o cliente sai do onboarding e o escritório ainda o recebe para ler antes de montar a ficha. Teste nas Tarefas 2 e 3.
4. **Nome repetido** ("Padaria São João" e "padaria sao  joao"):
   - se o cliente existente ainda não teve onboarding feito, reaproveita o registro;
   - se ele já está ativo, recusa e cita qual é.
   Teste na Tarefa 2.
5. **Cliente em onboarding vazando:** não pode aparecer na lista de Clientes, na Minha semana, na foto da carteira das Metas, no `listar_clientes` nem no `buscar_cliente` da ferramenta. Teste na Tarefa 1.

---

### Tarefa 1: Marca "em onboarding", dados do cartão e o filtro

**Files:**
- Modify: `src/Db.php` (VERSAO 47, chamada e `v47`)
- Modify: `src/Clientes.php` (`listar`, `formatar`)
- Modify: `src/Mcp.php` (`buscarCliente`, perto da linha 441)
- Test: `tests/onboarding_cartao_test.php` (novo; o `tests/run.php` carrega `tests/*_test.php`, então confira se ele pega sozinho)

**Interfaces:**
- **Produces:**
  - colunas em `clientes`:
    - `em_onboarding INTEGER NOT NULL DEFAULT 0`;
    - `slug TEXT NOT NULL DEFAULT ''` (pasta do escritório);
    - `onboarding TEXT NOT NULL DEFAULT '{}'` (JSON do cartão);
  - `Clientes::listar(array $actor, ?int $gestorId = null, bool $comOnboarding = false): array`: sem o 3º argumento, esconde `em_onboarding = 1`;
  - `formatar` devolve também `em_onboarding` (int), `slug` (string) e `onboarding` (array decodificado; inválido = `[]`).
- **Formato do JSON `onboarding`**, usado por todas as tarefas:
  ```
  {"notas": string, "notas_em": ISO|null, "drive": string, "instagram": string,
   "leitura": {"campos": {oferta, servicos, publico, diferenciais, regiao, horario, tom, concorrentes, objetivo: string},
               "falta": [{"texto": string, "quem": "cliente"|"gestor", "resolvido": bool, "resposta": string}],
               "boas_vindas": string, "lida_em": ISO} | null,
   "corrigidos": [nome do campo de leitura.campos corrigido pela equipe],
   "ficha_em": ISO|null}
  ```
  WhatsApp, site, conta Meta, conta Google e horário reaproveitam as colunas que já existem: `whatsapp_comercial`, `dominio`, `meta_conta_id`, `google_ads_id`, `horario`.

- [ ] **Passo 1: teste que falha**, em `tests/onboarding_cartao_test.php`:
  ```php
  t('v47: cliente em onboarding não aparece em Clientes, Minha semana, Metas nem nas ferramentas', function (): void {
      [$n, $admin, $ana] = nucleo_teste();
      $id = $n->clientes->criar($ana, ['nome' => 'PADARIA TESTE', 'dias' => ['segunda'], 'turno' => 'manha']);
      $n->pdo->prepare('UPDATE clientes SET em_onboarding = 1 WHERE id = ?')->execute([$id]);
      eq([], array_column($n->clientes->listar($ana), 'id'), 'fora da lista padrão');
      eq([$id], array_column($n->clientes->listar($ana, null, true), 'id'), 'aparece com comOnboarding');
      eq(1, $n->clientes->buscar($ana, $id)['em_onboarding']);
      eq([], $n->clientes->buscar($ana, $id)['onboarding'], 'JSON vazio vira []');
  });
  t('v47: migração não marca clientes que já existem', function (): void {
      [$n, $admin, $ana] = nucleo_teste();
      $id = $n->clientes->criar($ana, ['nome' => 'ANTIGO', 'dias' => ['segunda'], 'turno' => 'manha']);
      $n->pdo->exec('PRAGMA user_version = 46');
      Db::migrate($n->pdo);
      eq(0, $n->clientes->buscar($ana, $id)['em_onboarding']);
  });
  ```
  Acrescente as asserções do Review Focus 5:
  - com status `ativo` e a marca ligada, o cliente não aparece em `listar_clientes` nem em `buscar_cliente`. Chame pelo mesmo caminho dos testes MCP que já existem: procure `buscar_cliente` em `tests/` e use o helper de lá;
  - não aparece na Minha semana: `Semana` usa `clientesDoGestor`, chame pelo método público que a usa;
  - não entra na carteira das Metas: o passo que grava `metas_carteira`.

  **Regra:** a marca vence o status. Filtre `em_onboarding = 0` nessas consultas: `Semana::clientesDoGestor`, a consulta de `Metas` (linha ~764), `Analise::clientes` e o `buscarCliente` do MCP.
- [ ] **Passo 2:** rodar `php tests/run.php`. Esperado: FAIL ("no such column: em_onboarding").
- [ ] **Passo 3:** implementar.
  - `v47` faz `ALTER TABLE clientes ADD COLUMN` das 3 colunas, só se ainda não existirem (como na `v39`).
  - Acrescente os filtros listados no Passo 1.
  - `metas_situacao` (foto de situação) pode continuar incluindo todos.
- [ ] **Passo 4:** rodar os testes. Esperado: só o teste antigo do social falha. Se algum teste antigo pedir `user_version` 46 fixo, troque por `Db::VERSAO`.
- [ ] **Passo 5:** commit "Rotina: marca de cliente em onboarding (v47) fora das listas".

### Tarefa 2: Cartão de onboarding (criar, salvar, concluir)

**Files:**
- Modify: `src/Onboarding.php`
- Test: `tests/onboarding_cartao_test.php`; ajuste `tests/onboarding_test.php` onde ele espera SOLICITAR CRIATIVO ou SOLICITAR SITE.

**Interfaces:**
- **Consumes:** Tarefa 1.
- **Produces:**
  - `Onboarding::novoCartao(array $actor, array $dados): array`:
    - recebe `nome`, `gestor_id` (só admin escolhe; gestor = ele mesmo), `entregaveis` (id da lista de entregáveis), `orcamento` e `notas` (opcional);
    - devolve `['id' => int, 'reaproveitado' => bool]`.
    - **Obrigatórios:** nome, gestor, entregáveis e orçamento > 0. Faltando um, lança `InvalidArgumentException` com o nome do campo em português.
    - **Duplicata:** compara por `Onboarding::chaveNome()` com todos os clientes não desligados.
      - Igual a um cliente sem onboarding feito (`estado($id) === null`): marca `em_onboarding = 1`, completa só os campos vazios e devolve `reaproveitado: true`.
      - Igual a um com onboarding feito: lança "Já existe o cliente <NOME> (id N)".
    - O cartão novo nasce com `status = 'novo'`, `em_onboarding = 1` e dias vazios. Se a validação de `Clientes` exigir dias para status novo, crie pelo caminho de inserção sem exigir dias, como faz `criarSemGestor`.
  - `Onboarding::chaveNome(string $nome): string`: sem acento, minúsculas, espaços colapsados, trim.
  - `Onboarding::salvarCartao(array $actor, int $id, array $dados): array`:
    - campos aceitos: `notas`, `drive`, `instagram`, `whatsapp_comercial`, `dominio`, `meta_conta_id`, `google_ads_id` (mesma validação de `Clientes::validarExtras`), `campos` (correções do bloco 2: cada chave alterada entra em `corrigidos`) e `falta_resolver` (lista de `{texto, resposta}` que marca `resolvido: true`);
    - mudar `notas` grava `notas_em = agora`;
    - devolve o cartão (`cartao()`).
  - `Onboarding::cartao(array $actor, int $id): array` devolve:
    - `{id, nome, gestor, gestor_id, entregavel, orcamento, data (reunião), whatsapp_comercial, dominio, meta_conta_id, google_ads_id, drive, instagram, notas, leitura, corrigidos, lendo}`;
    - `lendo` é verdadeiro quando há notas e `leitura` é nula ou `leitura.lida_em < notas_em`.
  - **`quadro()`:** os cartões com marca entram em Agendar ou Agendado, como hoje, com `em_onboarding: true` e `lendo`. Use `listar($actor, null, true)`.
  - **`concluir()`:**
    - **só para quem tem a marca:** exige os obrigatórios de `novoCartao`, tira a marca (`em_onboarding = 0`) e mantém `status = 'novo'`;
    - **para todos:** a lista de tarefas passa a ser `['acessos', 'kickoff', 'analisar', 'google']`, sem `criativo` e sem `site`. As esteiras seguem iguais.
    - Atualize o docblock do topo da classe.

- [ ] **Passo 1: testes que falham.** Nomes e asserções principais:
  - `novo cartão: obrigatórios; gestor cria só para si; admin escolhe o gestor`. Sem orçamento → `lanca(...)` com "orçamento". Gestor passando `gestor_id` de outro → o cartão fica com ele mesmo.
  - `novo cartão: nome repetido reaproveita quem não teve onboarding e recusa quem já teve`. Use "Padaria São João" contra "padaria sao  joao".
  - `salvar cartão: notas novas deixam o cartão "lendo"; correção entra em corrigidos; gestor de outro recebe "Cliente não encontrado"`.
  - `onboarding feito: tira a marca, exige os obrigatórios só de quem tem a marca, sem SOLICITAR CRIATIVO nem SOLICITAR SITE`. Confira que a tarefa ANALISAR CLIENTE existe e SOLICITAR CRIATIVO não.
  - `onboarding feito duas vezes: a segunda dá erro`. Já existe hoje; garanta que continua passando.
- [ ] **Passo 2:** rodar. Esperado: FAIL ("Call to undefined method Onboarding::novoCartao").
- [ ] **Passo 3:** implementar em `src/Onboarding.php`.
- [ ] **Passo 4:** rodar os testes. Esperado: só o antigo do social falha.
- [ ] **Passo 5:** commit "Rotina: cartão de onboarding com anotações; feito sem pedir criativo e site".

### Tarefa 3: Leitura do escritório e ferramentas MCP

**Files:**
- Modify: `src/Onboarding.php`
- Modify: `src/Mcp.php` (definições em `ferramentas()` junto às do Perfil Google e despacho em `chamar()`)
- Test: `tests/onboarding_cartao_test.php`

**Interfaces:**
- **Consumes:** Tarefas 1 e 2.
- **Produces:** todos os métodos são chamados com o ator sistema e todas as ferramentas são **só da chave geral**. Use um helper `soOnboarding` igual ao `soGoogle`, com a mensagem "Ferramenta só da chave geral do Escritório.".
  - `Onboarding::paraEscritorio(): array` devolve `{ler: [cartão…], montar_ficha: [cartão…]}`:
    - `ler`: cartões com notas e leitura ausente ou velha, com ou sem a marca, até 30 dias depois do feito;
    - `montar_ficha`: onboarding feito, sem a marca, `ficha_em` nulo e leitura em dia. Se a leitura está velha ou ausente, o cartão fica só em `ler`. Isso cumpre a decisão 5 do documento: a ficha espera a leitura.
    - Cada cartão traz também `entregavel` (nome), `orcamento`, `cidade`, `estado` e `slug`.
  - `Onboarding::gravarLeitura(int $id, array $leitura, DateTimeImmutable $agora): array`:
    - recebe `{campos, falta, boas_vindas}`;
    - recusa com `InvalidArgumentException("A leitura tem dado sensível (<tipo>); leia de novo sem ele.")` se algum texto casar com:
      - CPF: `/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/`;
      - cartão: `/\b(?:\d[ -]?){13,19}\b/`;
      - senha: `/\bsenha\b\s*[:=]/i`;
    - mantém os campos em `corrigidos` e o `resolvido`/`resposta` dos itens "falta" de mesmo texto, comparado por `chaveNome`;
    - grava `lida_em = agora`.
  - `Onboarding::marcarFicha(int $id, string $slug, DateTimeImmutable $agora): array`: grava `slug` (só `[a-z0-9-]+`) e `ficha_em`.
  - `Onboarding::criarPeloWhatsapp(array $dados): array`:
    - recebe `nome`, `gestor_nome`, `quem_nome`, `entregavel` (texto, comparado sem acento com os nomes da lista de entregáveis), `orcamento` e `notas`;
    - resolve o gestor por nome entre os usuários papel gestor. Se não houver `gestor_nome`, usa `quem_nome` se este for gestor;
    - erros: "pessoa não encontrada na Rotina: X" e "nome ambíguo na Rotina: X (A, B)", o mesmo texto das Gravações;
    - chama `novoCartao` como admin com o `gestor_id` achado e devolve `{id, reaproveitado, link: "/onboarding?cartao=<id>"}`.
  - Ferramentas MCP (nome → método):
    - `listar_onboarding` (só leitura) → `paraEscritorio`;
    - `onboarding_leitura` `{id, campos, falta, boas_vindas}` → `gravarLeitura`;
    - `onboarding_ficha` `{id, slug}` → `marcarFicha`;
    - `criar_onboarding` `{nome, gestor_nome?, quem_nome, entregavel, orcamento, notas?}` → `criarPeloWhatsapp`.

- [ ] **Passo 1: testes que falham.**
  - `leitura: cartão com notas aparece em ler; depois de gravar some; editar notas volta`.
  - `releitura mantém campo corrigido e falta resolvida` (Review Focus 2).
  - `leitura com CPF ou cartão é recusada e nada é gravado`.
  - `feito antes da leitura: vai para ler e só entra em montar_ficha depois da leitura` (Review Focus 3).
  - `marcarFicha grava slug e tira de montar_ficha; slug inválido recusado`.
  - `criar_onboarding pela ferramenta: gestor por nome; nome ambíguo dá erro; chave de agente recusada`.
- [ ] **Passo 2:** rodar. Esperado: FAIL.
- [ ] **Passo 3:** implementar.
- [ ] **Passo 4:** rodar os testes. Esperado: só o antigo do social falha.
- [ ] **Passo 5:** commit "Rotina: leitura do escritório e ferramentas do onboarding".

### Tarefa 4: Tela do cartão e publicação da Rotina

**Files:**
- Modify: `src/App.php` (rotas perto de `/api/onboarding/(\d+)/(agendar|feito)`, linha ~1314)
- Modify: `views/onboarding.php` e o JS da aba (o arquivo que a view carrega)
- Test: `tests/http_test.php` (ou o arquivo de testes HTTP da aba Onboarding que já existe)

**Interfaces:**
- **Consumes:** `novoCartao`, `salvarCartao`, `cartao` e `concluir` da Tarefa 2.
- **Produces:** rotas JSON com CSRF, no mesmo padrão de `/api/onboarding/{id}/agendar`:
  - `POST /api/onboarding/novo` → `novoCartao`;
  - `GET /api/onboarding/{id}` → `cartao`;
  - `POST /api/onboarding/{id}/salvar` → `salvarCartao`.

- [ ] **Passo 1: testes HTTP que falham.**
  - Gestor cria cartão e ele aparece na tela `/onboarding` e não em `/clientes`.
  - Gestor B pega 403 ou "Cliente não encontrado" no cartão do gestor A.
  - Salvar notas devolve `lendo: true`.
- [ ] **Passo 2:** rodar. Esperado: FAIL (404).
- [ ] **Passo 3: implementar as rotas e a tela.**
  - **Botão:** "+ Cliente novo" na coluna Agendar abre um formulário com nome, gestor (só para admin), plano e orçamento.
  - **Abrir o cartão:** clicar no cartão abre o painel com os 3 blocos do desenho do documento, no estilo do cartão da aba Google (`views/google.php`).
  - **Bloco 1:** textarea de anotações e campos curtos.
  - **Bloco 2:** campos editáveis, com o selo "corrigido" quando estão em `corrigidos`. Se `lendo`, mostra "O escritório está lendo as anotações (até ~10 min)". Sem notas, mostra "Cole as anotações da reunião".
  - **Bloco 3:** lista "Falta" com caixa de resolvido e campo de resposta, e a boas-vindas com botão Copiar.
  - **"Onboarding feito":** se `leitura` for nula, pede `confirm("O escritório ainda não leu as anotações. Marcar assim mesmo?")`.
  - **Link direto:** `/onboarding?cartao=<id>` abre o cartão; é o link que o Diretor manda.
- [ ] **Passo 4:** `php tests/run.php`. Esperado: só o antigo do social falha.
  - Também `node tests/browser_test.js`. Se falhar com "webSocketDebuggerUrl", é ambiente: registre e siga.
  - Abra a tela localmente (`php -S localhost:8080 -t public`, ou como o README manda) com a skill playwright-cli. Confira:
    - criar cartão;
    - colar notas;
    - o aviso "lendo";
    - o feito com confirmação.
- [ ] **Passo 5:** commit "Rotina: tela do cartão de onboarding". Depois `git pull --rebase` e `git push -q origin HEAD:claude/new-session-10ewul`.

### Tarefa 5: Escritório lê os cartões e monta a ficha

Pasta: `C:\Users\Guilherme Godeguezi\Documents\Escritório de agente` (sem git; guarde cópia `*.bak-20261216` de cada arquivo antes de editar).

**Files:**
- Modify: `ferramentas/rotina/rotina.mjs`. As 4 ferramentas novas usam a chave GERAL: inclua no mapa de ferramentas da chave geral, como as do Perfil Google, e no comentário do topo.
- Modify: `.claude/agents/recepcionista.md`. Nova seção "Cartão da Rotina (desde 16/12/2026)" com os dois modos:
  - **ler:** só o que está escrito; nada inventado; nunca copiar CPF, CNPJ, cartão ou senha; cada lacuna vira um item "falta" com `quem`; boas-vindas a partir de `templates/boas-vindas.md`;
  - **montar ficha:** a partir do cartão.
- Modify: `C:\Users\Guilherme Godeguezi\.claude\scheduled-tasks\mjads-producao-pedidos\SKILL.md`. Novo passo **3e**, entre 3d e 4, na rodada rápida e na completa:
  1. `node ferramentas/rotina/rotina.mjs listar_onboarding '{}'`.
  2. **Para cada item de `ler`, no máximo 3 por rodada:** acione o `recepcionista` no modo ler. Grave a leitura com `onboarding_leitura`, com o JSON gravado por Write e passado pela entrada. Leitura recusada por dado sensível: leia de novo uma vez, sem o dado; se recusar de novo, registre no resumo.
  3. **Para cada item de `montar_ficha`, no máximo 2 por rodada:**
     - slug: a regra de `CLAUDE.md` "Novo cliente", passo 1. Se `slug` já veio da Rotina, use-o;
     - pasta já existe: só preencha o que está vazio ou `[PENDENTE]`. Senão, `cp -r clientes/_modelo` + `templates/ficha-cliente.md`;
     - escreva `ficha.md`, `estrategia.md`, `onboarding-reuniao.md` (as notas, sem editar) e `boas-vindas.md`;
     - `Setor atual`: `1 · Novos` se nada essencial trava, senão `0 · Onboarding` com a lista do que falta;
     - registre no `historico.md` e chame `onboarding_ficha` com o slug.
  4. Nenhuma mensagem para equipe ou cliente neste passo.
- Modify: `ferramentas/gestao/sincronizar-fichas-rotina.mjs`. Se o cliente da Rotina tem `slug` não vazio, ligue por ele antes da regra de nome. Para isso, inclua `slug` no que `listar_clientes` devolve, em `Analise::clientes` na Rotina: um campo a mais, com teste na Tarefa 3 ou aqui, se ainda não feito.

- [ ] **Passo 1:** `node ferramentas/rotina/rotina.mjs listar_onboarding '{}'` responde `{ler:[], montar_ficha:[]}` contra a Rotina publicada.
- [ ] **Passo 2: ensaio** com um cartão de teste "TESTE ONBOARDING CLAUDE", gestor Guilherme, criado pela tela:
  - rode o passo 3e à mão;
  - confira a leitura no cartão;
  - clique feito;
  - rode de novo e confira `clientes/teste-onboarding-claude/` e o `slug` na Rotina;
  - depois apague a pasta e o cliente de teste: na Rotina, excluir pelo admin; a pasta vai para `_lixeira` se existir, senão apague.
- [ ] **Passo 3:** `node ferramentas/gestao/sincronizar-fichas-rotina.mjs --simular` não propõe criar ficha para cliente em onboarding nem para quem já tem slug.

### Tarefa 6: Diretor no WhatsApp cria o cartão

**Files:**
- Modify (local e VPS, por trecho, com backup):
  - `CLAUDE.md`, seção "Novo cliente pelo WhatsApp (Diretor na VPS)";
  - `openclaw/workspaces/diretor/AGENTS.md`, mesma seção. É a que o `diretor.mjs` usa para o tipo `novo_cliente`.
- Use o mesmo método da liberação de 15/12/2026: baixar, trocar só a seção com um script, conferir o diff e subir. Backup em `~/backups/onboarding-cartao-20261216/`.

**Novo texto da seção, em essência:**
1. Mensagem "novo cliente: <nome>" no grupo Gestores (ou no privado de gestor ou Guilherme): pegue nome, gestor, plano, orçamento e as anotações, se vierem. Faltou nome, plano ou orçamento: pergunte em 1 linha.
2. `node ~/escritorio/ferramentas/rotina/rotina.mjs criar_onboarding '<json>'`, com `quem_nome` = quem mandou e `notas` = a mensagem inteira sem editar.
3. Erro de pessoa não encontrada ou ambígua: pergunte em 1 linha. "Já existe o cliente": responda isso, curto.
4. Responda: "🆕 Cartão criado na aba Onboarding: <NOME> · gestor <nome>. Depois da reunião, colem as anotações no cartão: <link>. Em até 10 minutos o escritório devolve o que entendeu, o que falta e a boas-vindas." Se `reaproveitado`: "(já existia na Rotina; usei o mesmo cadastro)".
5. **Não** crie mais `clientes/<slug>/` nem ficha na VPS. A pasta nasce no computador depois do "Onboarding feito".

Na VPS, também:
- confira se `ferramentas/rotina/rotina.mjs` da VPS tem as ferramentas novas: copie o arquivo da Tarefa 5 com `node ferramentas/vps/copiar.mjs ferramentas/rotina ferramentas/rotina/rotina.mjs`;
- reinicie a ponte (`systemctl --user restart mjads-ponte`) e confira `is-active`.

- [ ] **Passo 1:** trocar a seção local, gerar o diff da VPS e subir.
- [ ] **Passo 2: teste real só com o Guilherme.** Mensagem de teste no privado dele com o Diretor: "novo cliente: TESTE DIRETOR CLAUDE · plano Tráfego · orçamento 1000". Confira:
  - a resposta com o link;
  - o cartão na aba;
  - depois apague o cliente de teste.

  Precisa do OK do Guilherme para mandar a mensagem de teste, ou peça que ele mande.
- [ ] **Passo 3:** atualizar a memória do projeto e o `LEIA-ME.md`, com a frase "Cliente novo entra pelo cartão da aba Onboarding (16/12/2026)". **Sem aviso à equipe:** isso só com o OK do Guilherme.
