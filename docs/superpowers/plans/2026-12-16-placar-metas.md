# Placar das Metas (só admin) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trocar a tabela "Equipe" do painel de admin da aba Minhas metas por um placar ordenado por XP por cliente, com pódio, barra de degraus, XP dos últimos 7 dias e seletor de mês.

**Architecture:** Um método novo `Metas::placar()` monta as linhas (mês atual a partir de `resumo()`, mês fechado a partir de `metas_meses`) e uma rota admin `GET /api/metas/placar` as devolve. No front, `metas.js` troca `desenharEquipe` por `desenharPlacar`, que busca a rota e redesenha ao trocar o mês. O clique no nome continua abrindo medalhão e extrato.

**Tech Stack:** PHP 8.3 + SQLite, JS sem dependências, CSP estrita (sem style/script inline; `el.style.setProperty` permitido).

**Spec:** `docs/superpowers/specs/2026-12-16-placar-metas-design.md`

## Global Constraints

- Só admin: rota e método recusam não-admin (`AcessoNegado` → 403). Nenhum dado novo para gestor.
- Ordem: XP por cliente (XP ÷ carteira) desc; desempate XP total desc, depois nome asc. Sem carteira (carteira ≤ 0) vai para o fim.
- Todos os métodos recebem `DateTimeImmutable $agora`; nunca `new DateTimeImmutable()` dentro de `Metas`.
- Nada de R$/dinheiro na tela.
- Mês fechado: números de `metas_meses`; sem "7 dias" nem obrigatório da semana.
- 3 temas (escuro, claro, neon) e celular sem rolagem horizontal; `prefers-reduced-motion` sem animação.
- PHP fora do PATH: `export PATH="/c/Users/Guilherme Godeguezi/Tools/php:$PATH"`. Falha conhecida e alheia: "esteira social MCP: entregar_post com arte_base64…" (depende da data).

## Review Focus

1. Mês fechado com gestor que hoje não é mais participante: aparece com os números congelados (vem de `metas_meses`, não de `participantesDoMes`).
2. Empate de XP por cliente (ex.: todos com 0): ordem estável por XP total e nome; pódio mostra só quem tem XP > 0.
3. `mes` inválido ou futuro na rota: 422, não 500.
4. Gestor sem carteira no mês atual: fim da lista, XP por cliente "—", sem barra.
5. Gestor (não admin) chamando a rota: 403.

---

### Task 1: `Metas::placar()` e a rota

**Files:**
- Modify: `src/Metas.php` (novo método público perto de `equipe()`, linha ~576)
- Modify: `src/App.php` (rota perto de `/api/metas/admin`, linha ~1069)
- Test: `tests/metas_test.php`

**Interfaces:**
- Produces: `Metas::placar(array $actor, DateTimeImmutable $agora, ?string $mes = null): array` →
  `['mes' => 'AAAA-MM', 'atual' => bool, 'teste' => bool, 'meses' => ['AAAA-MM', ...] /* mês atual primeiro, depois os fechados desc */, 'linhas' => [ ['posicao' => int, 'id' => int, 'nome' => string, 'xp' => int, 'carteira' => float, 'xp_por_cliente' => ?float /* 1 casa; null sem carteira */, 'degrau' => string /* '' sem degrau */, 'degraus' => array /* do resumo; [] em mês fechado */, 'proximo' => ?array, 'base_semana' => ?float /* null em mês fechado */, 'base_mes' => float, 'ganho_7d' => ?int /* soma de xp de metas_eventos do gestor com dia nos últimos 7 dias, inclusive hoje; null em mês fechado */, 'contadores' => ['criativos'=>int,'decisoes'=>int,'churn'=>int], 'pendencias_churn' => int] ]]`
- Rota: `GET /api/metas/placar?mes=AAAA-MM` (sem `mes` = mês atual) → `{ok:true, ...placar}`; não-admin 403; `mes` fora de `meses` ou mal formado → 422.
- Mês atual: linhas de `participantesDoMes($agora)` + `resumo($actor, $id, $agora)`. Mês fechado: linhas de `metas_meses WHERE mes = ?` (nome de `usuarios`), contadores contados nos eventos do mês (`pedido_criativo`/`decisao_analise` com xp > 0; churn = `churn_operacao`).

- [ ] **Step 1: testes que falham** em `tests/metas_test.php`, no estilo dos existentes (`cenario_http()`, `api()`, `apiget()`, `eq()`, `ok()`):
  - `t('placar: só admin; ordem por XP por cliente; sem carteira no fim', ...)`: com Ana (carteira 2, 100 XP → 50/cliente) e Beto (carteira 4, 120 XP → 30/cliente) e um gestor sem carteira, `eq(['Ana','Beto',<sem carteira>], nomes)`, `eq(1, linhas[0]['posicao'])`, `eq(50.0, linhas[0]['xp_por_cliente'])`, `eq(null, ultima['xp_por_cliente'])`; `eq(403, apiget($app,$ana,'/api/metas/placar')['status'])`.
  - `t('placar: empate desempata por XP total e nome', ...)`: dois gestores com 0 XP → ordem alfabética.
  - `t('placar: ganho dos últimos 7 dias', ...)`: evento de 30 XP há 3 dias e de 15 XP há 10 dias → `eq(30, ganho_7d)`.
  - `t('placar: mês fechado vem de metas_meses', ...)`: grave uma linha em `metas_meses` para 2026-11 (inclusive de um usuário hoje inativo) → `placar(..., '2026-11')` traz o XP gravado, `atual === false`, `ganho_7d === null`, `base_semana === null`, e `'2026-11'` está em `meses`.
  - `t('placar: mês inválido dá 422', ...)`: `mes=2026-13` e `mes=2099-01` → 422.
- [ ] **Step 2:** `php tests/run.php placar` → FAIL (método inexistente).
- [ ] **Step 3:** implementar `placar()` e a rota.
- [ ] **Step 4:** `php tests/run.php` → só a falha conhecida.
- [ ] **Step 5:** commit `Metas: placar dos gestores (API, só admin)`.

### Task 2: Placar na tela

**Files:**
- Modify: `public/assets/metas.js` (`desenharEquipe` → `desenharPlacar`; seção `#metasEquipe` vira `#metasPlacar`, título "Placar do mês")
- Modify: `public/assets/app.css` (estilos `.metas-placar-*`, nos 3 temas e no celular)
- Test: `tests/metas_browser_test.js` (ajustar asserções da tabela Equipe, linhas ~299-357)

**Interfaces:**
- Consumes: `GET /api/metas/placar` (Task 1).
- Ao carregar o painel de admin, busca `/api/metas/placar`; o `<select>` de mês (`#metasPlacarMes`) busca de novo com `?mes=`.
- Pódio `.metas-podio` com até 3 itens (só quem tem XP > 0), cada um com 🥇/🥈/🥉, nome e XP por cliente.
- Linhas `#metasPlacar [data-gestor]` com: posição, nome (botão que abre medalhão e extrato, como o `tr[data-gestor] button` atual), XP/cliente (formato pt-BR, 1 casa; "—" sem carteira), XP total, degrau, barra (`.metas-placar-barra` com `--p` via `style.setProperty` e as 4 medalhas; só no mês atual e com carteira), obrigatório da semana (classe `is-baixo` abaixo de `base_minima`) e do mês, "+N em 7 dias" (só mês atual), 🎨 ✅ ⚠️ e pendências de churn.
- Selo "temporada de teste" quando `teste`.

- [ ] **Step 1: asserções que falham** em `tests/metas_browser_test.js`, trocando as da tabela Equipe:
  - `#metasPlacar [data-gestor]` tem 2 itens (os dois participantes do seed) e o primeiro é o de maior XP por cliente;
  - `.metas-podio` existe e tem entre 1 e 3 itens;
  - clicar no nome da Ana abre o medalhão dela (mesma asserção de hoje, com o seletor novo);
  - trocar `#metasPlacarMes` para outro mês (se houver) não deixa erro no console; com um só mês, o select tem 1 opção;
  - no celular (390 px): `document.documentElement.scrollWidth <= innerWidth + 1`;
  - shots `placar-escuro.png`, `placar-claro.png`, `placar-neon.png`, `placar-celular.png` (variável `SHOT`, como os existentes).
- [ ] **Step 2:** rodar `PORTA_CDP=<livre> PORTA_TESTE=<livre> node tests/metas_browser_test.js` → FAIL.
- [ ] **Step 3:** implementar o placar (remover `desenharEquipe` e os estilos que só ela usava).
- [ ] **Step 4:** `php tests/run.php`, `node tests/metas_browser_test.js` e `node tests/browser_test.js` (portas livres; fechar o Edge que ficar escutando na porta usada) → passam. `browser_test.js` tem uma falha intermitente antiga ("nome e cor mudam"); uma rodada verde basta.
- [ ] **Step 5:** commit `Metas: placar dos gestores na aba Minhas metas (só admin)` e push em `claude/new-session-10ewul` (regra do projeto: com testes passando, vai para o ar).
