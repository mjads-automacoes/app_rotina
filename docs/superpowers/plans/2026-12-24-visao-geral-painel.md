# Nova Visão geral Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Transformar a Visão geral num painel da operação, com números, gráficos e pendências.

**Architecture:** Um serviço só de leitura (`src/Painel.php`) monta os dados; `src/Grafico.php` transforma listas em SVG; a view junta tudo e mantém os cartões por pessoa de `Rotina::visaoGeral`. Sem tabela nova e sem migração.

**Tech Stack:** PHP 8.3, SQLite, SVG, JS sem dependências.

**Spec:** docs/superpowers/specs/2026-12-24-visao-geral-painel-design.md

## Global Constraints
- **Não começar sem a aprovação do Guilherme.** Só leitura: nenhum INSERT, UPDATE ou DELETE em `Painel`.
- CSP: sem `style=` nem script na página. Todo texto de cliente passa por `e()`.
- Datas gravadas são convertidas para America/Sao_Paulo antes de virar dia, semana ou mês.
- Séries: escuro e neon `#338ced`, `#e76624`; claro `#257de0`, `#f47230`. Semáforo: `#dc3c3d`, `#fbb315`, `#0aac23`.
- `php` está em `~/Tools/php`. Push em `claude/new-session-10ewul` publica: só na Task 5.

## Review Focus
- Entrega às 22h30 do último dia do mês gravada em outro fuso: conta no mês de São Paulo (Task 1).
- Pedido entregue, ajustado e entregue de novo em outro mês: conta uma vez, na primeira entrega (Task 1).
- Cliente em `alerta` e com análise vermelha: conta uma vez (Task 1).
- Mês ou gestor inválido no endereço: usa o mês atual e todos, sem erro (Task 3).
- Nome de cliente com `<` ou `&` na lista e na dica do gráfico: aparece como texto (Task 3).

---

### Task 1: Clientes, agentes, criativos e social

**Files:** Create `src/Painel.php`, `tests/painel_test.php`; Modify `src/Nucleo.php`, `src/bootstrap.php` (se listar classes)

**Interfaces:**
- Produces: `new Painel(PDO $pdo)`, em `$n->painel`, e:
  - `clientes(string $mes, ?int $gestorId, DateTimeImmutable $agora): array` → `ativos:int, novos:int, churns:int, churns_sem_motivo:int, meses:list<{mes, novos, churns}>, desde:?string`
  - `atencao(?int $gestorId, DateTimeImmutable $agora): array` → `total:int, semaforo:{vermelho, amarelo, verde, sem_leitura}, lista:list<{cliente_id, nome, gestor, motivo:'alerta'|'vermelho', dias:?int}>`
  - `agentes(string $mes, ?int $gestorId): array` → por agente (`criativos`, `dev_sites`, `gestor_trafego`): `entregas, fila, produzindo, esperando`
  - `criativos(string $mes, ?int $gestorId): array` → `list<{semana, imagem, video}>`, com as semanas vazias em zero
  - `social(string $mes, ?int $gestorId): array` → `etapas:list<{id, nome, total}>, nota:?float, respostas:int`

- [ ] **Step 1: Testes que falham**, a partir de `cenario_auto()`:
  - ativos exclui `churn` e `novo`; onboarding Feito em `2026-12-10` conta em `2026-12` e não em `2026-11`
  - churn `pendente` e `operacao` somam 2, com 1 sem motivo; `cancelado` e `desfeito` não contam
  - `alerta` com análise vermelha: `eq(1, $a['total'])`; vermelho em 3 dias seguidos até hoje: `dias` igual a 2; análise de 8 dias atrás cai em `sem_leitura`
  - duas entregas (30/11 e 05/12) do mesmo pedido: 1 em novembro, 0 em dezembro; entrega `2027-01-01T01:30:00+00:00` conta em `2026-12`
  - pedido `video` vai para `video`; pedido de social não aparece em `agentes`
  - social ignora `cancelado`; notas 10 e 8 dão `9.0` com 2 respostas; sem resposta, `nota` é `null`
  - filtro da Ana não traz nada do Beto; pedido sem cliente segue o solicitante
- [ ] **Step 2:** `php tests/run.php painel`. Expected: FAIL, classe `Painel` não existe
- [ ] **Step 3: Implementar** os cinco métodos com as regras da tabela da spec.
- [ ] **Step 4:** `php tests/run.php painel`. Expected: PASS
- [ ] **Step 5:** `git commit -m "Visão geral: números de clientes, agentes, criativos e social"`

### Task 2: Pendências por quem resolve

**Files:** Modify `src/Painel.php`; Test `tests/painel_test.php`

**Interfaces:**
- Produces: `pendencias(?int $gestorId, DateTimeImmutable $agora): array` → `total:int, vencidas:int, grupos:list<{id:'gestores'|'social'|'escritorio'|'diretoria', nome, total, vencidas, itens:list<{texto, cliente, gestor, dias:int, vencida:bool, aba, link}>}>`

- [ ] **Step 1: Testes que falham:** pedido `para_aprovacao` de criativos entra em gestores; pedido de `social_media` não entra em grupo nenhum; cartão social em `aprovacao` entra em social; pedido `a_fazer` vencido entra em escritório e o que vence hoje não; pedido `dev_sites` de cliente com site em `previa` conta uma vez; churn sem motivo entra em diretoria; cliente `desligado` fica fora; vencidas vêm primeiro; com 35 itens, `total` é 35 e `itens` tem 30.
- [ ] **Step 2:** `php tests/run.php painel`. Expected: FAIL, método não existe
- [ ] **Step 3: Implementar** conforme a tabela Pendências da spec.
- [ ] **Step 4:** Rodar de novo. Expected: PASS
- [ ] **Step 5:** `git commit -m "Visão geral: pendências por quem resolve"`

### Task 3: Tela com gráficos

**Files:** Create `src/Grafico.php`, `views/_painel.php`; Modify `src/App.php:455-458`, `views/visao_geral.php`, `public/assets/app.css`; Test `tests/painel_test.php`, `tests/http_test.php`

**Interfaces:**
- Consumes: os métodos das Tasks 1 e 2.
- Produces: `Grafico::colunas(array $rotulos, array $series, bool $empilhado = false): string` e `Grafico::barras(array $itens): string`; cada série é `{nome, classe:'s1'|'s2', valores:int[]}`, cada item é `{nome, valor}`. Marcas têm `data-dica="<texto>"` e `tabindex="0"`. Endereço: `/visao-geral?mes=AAAA-MM&gestor=<id>`.

- [ ] **Step 1: Testes que falham:** SVG de `colunas` tem uma marca por valor maior que zero, e `role="img"` com os números no `aria-label`; lista só de zeros não divide por zero; a página tem os cinco números, os seis títulos da spec e "Equipe hoje"; `?mes=xx&gestor=999` responde 200 com o mês atual; cliente `A<b>&C` sai escapado; não existe `style=` na página; quem não é admin não recebe a observação do churn nem link para aba que não tem; gestor sem a aba continua com 403.
- [ ] **Step 2:** `php tests/run.php painel` e `php tests/run.php http`. Expected: FAIL
- [ ] **Step 3: Implementar.** Filtros são um formulário GET com botão Aplicar. Pendências e "Ver números" usam `<details>`. O filtro de gestor também vale para os cartões de "Equipe hoje".
- [ ] **Step 4:** Rodar de novo. Expected: PASS
- [ ] **Step 5:** `git commit -m "Visão geral: painel com gráficos"`

### Task 4: Dica nos gráficos, filtro direto e celular

**Files:** Create `public/assets/visao.js`, `tests/visao_browser_test.js`; Modify `views/layout.php:60-67`, `public/assets/app.css`

**Interfaces:** Consumes: `data-dica` da Task 3.

- [ ] **Step 1: Teste que falha** (mesmo arranque de `quadro_browser_test.js`, portas próprias): passar o mouse e focar uma barra mostra a dica com nome e valor; trocar o mês recarrega sem clicar em Aplicar, que fica escondido com JS; em 375 px `scrollWidth <= innerWidth`; nenhum erro no console nos 3 temas.
- [ ] **Step 2:** `node tests/visao_browser_test.js`. Expected: FAIL
- [ ] **Step 3: Implementar**; o texto da dica entra por `textContent`.
- [ ] **Step 4:** Rodar de novo. Expected: PASS
- [ ] **Step 5:** `git commit -m "Visão geral: dicas, filtro direto e celular"`

### Task 5: Conferência e publicação

- [ ] **Step 1:** `php tests/run.php`, `node tests/browser_test.js`, `node tests/visao_browser_test.js`. Expected: tudo passa.
- [ ] **Step 2:** Validar as cores das séries no fundo do tema neon. Prints nos 3 temas e em 375 px; olhar rótulos, cores e sobras.
- [ ] **Step 3:** Medir a página com 200 clientes, 1.000 pedidos e 6.000 análises. Expected: menos de 500 ms.
- [ ] **Step 4:** Uma revisão independente de tudo; corrigir o que for importante, com teste.
- [ ] **Step 5:** Atualizar o `README.md`, push, e conferir que o site no ar responde e serve `visao.js`.
- [ ] **Step 6:** Comparar os números no ar com a leitura da ferramenta do escritório e pedir ao Guilherme para olhar a tela. Aviso a outras pessoas só com o OK dele.
