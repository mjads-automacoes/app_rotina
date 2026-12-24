# Ordem e organização do quadro da Rotina Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** O gestor ordena as tarefas dentro das colunas do quadro da Rotina e ganha menu no cartão, "Ordenar por", filtro rápido e colunas que recolhem.

**Architecture:** Coluna nova `tarefas.ordem_quadro` (NULL = automática). `Tarefas::ordenarQuadro()` recebe a tarefa e o vizinho visível, monta a coluna inteira no servidor e grava posições só até o último cartão posicionado. No front, `tarefas.js` calcula o vizinho no arrasto e no menu; os demais modos de ordenação e filtros são só de tela, lembrados em `localStorage`.

**Tech Stack:** PHP 8.3 + SQLite, JS sem dependências, CSP estrita (sem style/script inline).

**Spec:** `docs/superpowers/specs/2026-12-24-ordem-quadro-rotina-design.md`

## Global Constraints

- Só o responsável pela tarefa e o admin mudam a ordem; outra pessoa: `AcessoNegado` com "Só o responsável ou o administrador muda a ordem deste quadro."
- Ordem do quadro: (1) sem posição e prioridade 1; (2) com posição, por `ordem_quadro`; (3) o resto. Dentro de 1 e 3: sem prazo por último, prazo, prioridade, id.
- `ordem_rotina` (clientes do dia) é outra coisa: não usar nem alterar.
- `listar()` só usa a ordem nova com `ordem=quadro`; ficha do cliente e MCP continuam como estão.
- Ordenar não grava atividade nem muda `atualizado_em`.
- Textos em português do Brasil; 3 temas (escuro, claro, neon); celular (375 px) sem rolagem horizontal da página.
- PHP: `export PATH="/c/Users/Guilherme Godeguezi/Tools/php:$PATH"`. Baseline em 23/12/2026: 467 de 467.
- Push em `claude/new-session-10ewul` publica o site: só na Task 5, com tudo verde.

## Review Focus

1. Arrastar com busca ligada: tarefas escondidas mantêm a ordem entre si (Task 1).
2. "Todas as listas": coluna com tarefas de listas diferentes e mesmo nome de status ordena junto (Task 1).
3. Vizinho concluído ou movido por outra pessoa no meio do arrasto: a tarefa vai para o fim da coluna, sem erro (Task 1).
4. Gestor que só vê a tarefa por ser dono do cliente: troca a coluna, mas não a ordem (Task 1).
5. Falha de rede ao soltar: aviso e o quadro volta ao estado do servidor (Task 2).

---

### Task 1: Ordem no servidor

**Files:**
- Modify: `src/Db.php` (`VERSAO` 49, `v49`, modelo: `v10`)
- Modify: `src/Tarefas.php` (`listar`, `atualizar`, `mover`, método novo)
- Modify: `src/App.php` (rota perto de `/api/tarefas`; `ordem` entre os filtros aceitos)
- Test: `tests/ordem_quadro_test.php` (criar)

**Interfaces:**
- Produces: `Tarefas::ordenarQuadro(array $actor, int $id, ?int $antesDe, ?int $depoisDe, ?int $statusId = null): bool` (true = ordem gravada)
- Produces: `POST /api/tarefas/ordem` `{tarefa_id, antes_de?, depois_de?, status_id?}` → `{ordenada: bool}`
- Produces: `GET /api/tarefas?ordem=quadro`

- [ ] **Step 1: Escrever os testes que falham**

```php
<?php

declare(strict_types=1);

/** Ana com tarefas A, B, C, D em "A fazer" (lista 2), prazos crescentes. */
function quadro_ana(): array
{
    [$n, $admin, $ana, $beto] = nucleo_teste();
    $ids = [];
    foreach (['A' => '2027-01-01', 'B' => '2027-01-02', 'C' => '2027-01-03', 'D' => '2027-01-04'] as $t => $prazo) {
        $ids[$t] = $n->tarefas->criar($ana, ['titulo' => $t, 'lista_id' => 2, 'prazo' => $prazo]);
    }
    $ver = static fn (): string => implode('', array_column($n->tarefas->listar($ana, ['ordem' => 'quadro', 'abertas' => 1]), 'titulo'));

    return [$n, $admin, $ana, $beto, $ids, $ver];
}

t('ordem do quadro: sem posicao segue o prazo; antes_de e depois_de posicionam', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    eq('ABCD', $ver());
    eq(true, $n->tarefas->ordenarQuadro($ana, $i['C'], $i['A'], null));
    eq('CABD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['C'], null, $i['B']);
    eq('ABCD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['A'], null, null);
    eq('BCDA', $ver(), 'sem vizinho vai para o fim');
});

t('ordem do quadro: abaixo do ultimo posicionado continua automatico; nova entra depois; urgente no topo', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $n->tarefas->ordenarQuadro($ana, $i['C'], $i['A'], null);
    $n->tarefas->atualizar($ana, $i['D'], ['prazo' => '2026-12-31']);
    eq('CDAB', $ver());
    $n->tarefas->criar($ana, ['titulo' => 'N', 'lista_id' => 2, 'prazo' => '2026-12-30']);
    eq('CNDAB', $ver());
    $n->tarefas->criar($ana, ['titulo' => 'U', 'lista_id' => 2, 'prioridade' => 1]);
    eq('UCNDAB', $ver());
});

t('ordem do quadro: listas diferentes com o mesmo status ordenam juntas; escondidas mantem a ordem', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $x = $n->tarefas->criar($ana, ['titulo' => 'X', 'lista_id' => 1, 'prazo' => '2027-01-05']);
    $n->tarefas->ordenarQuadro($ana, $x, $i['B'], null);
    eq('AXBCD', $ver());
    $n->tarefas->ordenarQuadro($ana, $i['D'], $x, null); // na tela filtrada so aparecem X e D
    eq('ADXBC', $ver());
});

t('ordem do quadro: vizinho que saiu da coluna nao da erro', function (): void {
    [$n, , $ana, , $i, $ver] = quadro_ana();
    $n->tarefas->moverPorTipo($ana, $i['B'], 'fechado');
    eq(true, $n->tarefas->ordenarQuadro($ana, $i['A'], $i['B'], null));
    eq('CDA', $ver());
});

t('ordem do quadro: trocar de coluna solta na posicao; por outro caminho zera', function (): void {
    [$n, , $ana, , $i] = quadro_ana();
    $exec = array_values(array_filter($n->listas->obter(2)['status'], static fn (array $s): bool => $s['nome'] === 'Em execução'))[0]['id'];
    $n->tarefas->mover($ana, $i['A'], $exec);
    $n->tarefas->ordenarQuadro($ana, $i['D'], $i['A'], null, $exec);
    $nomes = array_column($n->tarefas->listar($ana, ['ordem' => 'quadro', 'status_id' => $exec]), 'titulo');
    eq(['D', 'A'], $nomes);
    $n->tarefas->moverPorTipo($ana, $i['D'], 'aberto');
    eq(null, $n->tarefas->obter($ana, $i['D'])['ordem_quadro']);
});

t('ordem do quadro: so o responsavel e o admin; trocar o responsavel zera a posicao', function (): void {
    [$n, $admin, $ana, $beto, $i] = quadro_ana();
    eq(true, $n->tarefas->ordenarQuadro($admin, $i['C'], $i['A'], null));
    $n->tarefas->atualizar($admin, $i['C'], ['responsavel_id' => $beto['id']]);
    eq(null, $n->tarefas->obter($admin, $i['C'])['ordem_quadro']);
    // Ana criou a tarefa, entao ainda a ve, mas o quadro agora e do Beto
    lanca(fn () => $n->tarefas->ordenarQuadro($ana, $i['C'], null, null), 'Só o responsável');
    $exec = array_values(array_filter($n->listas->obter(2)['status'], static fn (array $s): bool => $s['nome'] === 'Em execução'))[0]['id'];
    eq(false, $n->tarefas->ordenarQuadro($ana, $i['C'], null, null, $exec), 'a coluna muda, a ordem nao');
    eq($exec, $n->tarefas->obter($ana, $i['C'])['status_id']);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `php tests/run.php ordem_quadro`
Expected: FAIL (`ordenarQuadro` não existe)

- [ ] **Step 3: Migração `v49`**: `ALTER TABLE tarefas ADD COLUMN ordem_quadro INTEGER`, só se a coluna não existir. `formatar()` devolve `ordem_quadro` como `?int`.

- [ ] **Step 4: `listar()` com `$f['ordem'] === 'quadro'`** usa o ORDER BY das Global Constraints; sem o filtro, o ORDER BY atual.

- [ ] **Step 5: `ordenarQuadro()`**, numa transação aberta depois de `mover()` (que já abre a dele):
  1. `obter($actor, $id)`; com `$statusId` diferente do atual, `mover()` e guardar que mudou.
  2. Sem permissão: se mudou de coluna, devolver `false`; se não, lançar `AcessoNegado`.
  3. Coluna = tarefas do mesmo `responsavel_id` (`IS ?`), mesmo nome de status (`mb_strtolower` no PHP, pois o `lower()` do SQLite não trata acento), sem as de checklist (`cliente_id IS NULL AND turno IS NOT NULL`), na ordem do quadro.
  4. Tirar a tarefa; inserir antes de `$antesDe` se ele estiver na coluna; senão depois de `$depoisDe` se estiver; senão no fim.
  5. Gravar `ordem_quadro` = 1..N do topo até a maior posição entre a tarefa movida e a última que já tinha posição. Abaixo disso continua NULL.

- [ ] **Step 6: Zerar a posição**: `mover()` grava `ordem_quadro = NULL` quando o status muda; `atualizar()` faz o mesmo quando `responsavel_id` muda.

- [ ] **Step 7: Rota** `POST /api/tarefas/ordem`: valores ausentes ou `0` viram `null`. Teste em `tests/http_test.php`, no estilo dos vizinhos: resposta 200 com `ordenada: true` para o responsável e 403 para outro gestor que vê a tarefa.

- [ ] **Step 8: Rodar tudo**

Run: `php tests/run.php`
Expected: todos passam

- [ ] **Step 9: Commit** `git commit -m "Quadro da Rotina: ordem manual das tarefas (servidor)"`

---

### Task 2: Arrastar para a posição

**Files:**
- Modify: `public/assets/tarefas.js` (`filtros`, `recarregar`, eventos de arrasto)
- Modify: `public/assets/app.css`
- Test: `tests/browser_test.js` (bloco "Tarefas")

**Interfaces:**
- Consumes: rota e filtro da Task 1.
- Produces: `async function posicionar(id, { antesDe, depoisDe, statusId })`: chama a rota e depois `recarregar()`; em erro, mostra o aviso e também recarrega.
- Produces: `vizinhoEm(coluna, clientY)` → cartão visível logo abaixo do ponteiro, ou `null`.

- [ ] **Step 1: Teste de navegador que falha**: com o responsável filtrado, guardar os `data-id` da primeira coluna com 2 ou mais cartões; disparar `dragstart` no 2º, `dragover` e `drop` com `clientY` no topo do 1º, e `dragend`; esperar os dois ids trocados; recarregar a página e conferir que a ordem ficou. Um segundo caso solta o cartão no topo de outra coluna e confere que ele é o primeiro dela.
- [ ] **Step 2: Rodar** `node tests/browser_test.js`. Expected: FAIL na troca de ordem.
- [ ] **Step 3: Implementar.** `recarregar()` pede `ordem=quadro`. No `dragover`, uma linha `.cq-marca` (3 px, `var(--acento)`) aparece onde o cartão vai cair e some no `dragend`. No `drop`, enviar `antes_de` = vizinho abaixo e `depois_de` = vizinho acima, com `status_id` quando a coluna mudou (manter a regra atual de achar o status da lista da tarefa). Soltar no mesmo lugar não chama a rota.
- [ ] **Step 4: Rodar** `node tests/browser_test.js`. Expected: PASS
- [ ] **Step 5: Commit** `git commit -m "Quadro da Rotina: arrastar para a posição"`

---

### Task 3: Menu ⋮ no cartão

**Files:**
- Modify: `public/assets/tarefas.js` (`cartaoQuadro`), `public/assets/app.css`
- Test: `tests/browser_test.js`

**Interfaces:**
- Consumes: `posicionar()` da Task 2; `POST /api/tarefas/{id}` com `{prazo}` (já existe).
- Produces: `menuCartao(t)`; botão `.cq-menu-btn` com `aria-haspopup="menu"` e `aria-label="Opções da tarefa"`.

- [ ] **Step 1: Teste que falha**: abrir o menu do último cartão da coluna, clicar "Mover para o topo" e esperar que ele seja o primeiro; o menu do primeiro cartão não mostra "Subir" nem "Mover para o topo"; clicar no menu não abre a gaveta; Escape fecha o menu.
- [ ] **Step 2: Rodar.** Expected: FAIL (`.cq-menu-btn` não existe)
- [ ] **Step 3: Implementar.** Itens, nesta ordem: Mover para o topo, Subir, Descer, Mover para o fim, Adiar para amanhã. Vizinhos calculados pelos cartões visíveis. "Adiar para amanhã" só com `t.origem === "manual"`, porque adiar tarefa automática mexe nos clientes do dia; o prazo vira `meta.hoje` + 1 dia. O menu fica preso ao `body` (o cartão tem `overflow: hidden`), com alvos de toque de 40 px.
- [ ] **Step 4: Rodar.** Expected: PASS
- [ ] **Step 5: Commit** `git commit -m "Quadro da Rotina: menu do cartão"`

---

### Task 4: Ordenar por, filtro rápido e colunas que recolhem

**Files:**
- Modify: `views/rotina.php` (`#filtros`), `public/assets/tarefas.js` (`vistaQuadro`), `public/assets/app.css`
- Test: `tests/browser_test.js`

**Interfaces:**
- Consumes: `posicionar()` e o arrasto da Task 2; o menu da Task 3.
- Produces: `localStorage["rotina.quadro"]` = `{ordenar: "minha"|"prazo"|"prioridade"|"cliente", recolhidas: string[]}` (nomes de status em minúsculas). O filtro rápido não é lembrado: sempre abre em Todas.

- [ ] **Step 1: Testes que falham**: (a) `#fOrdenar` em `prazo` mostra `.cq-divisoria` só para os grupos que têm tarefa, na ordem Atrasadas, Hoje, Próximos dias, Sem prazo; (b) nesse modo, arrastar dentro da coluna não muda a ordem e mostra "Para arrumar a ordem, escolha Minha ordem."; (c) `[data-rapido="atrasadas"]` deixa só cartões `.is-atrasada`, e o número no botão bate com a quantidade; (d) clicar no título recolhe a coluna e ela continua recolhida depois de recarregar.
- [ ] **Step 2: Rodar.** Expected: FAIL (`#fOrdenar` não existe)
- [ ] **Step 3: Implementar.** Prioridade: 1 a 4, depois prazo. Cliente: nome em `localeCompare` pt-BR, sem cliente no fim, depois prazo. Fora de "Minha ordem", o menu ⋮ esconde os quatro itens de posição. Coluna recolhida mostra título e contagem e ainda aceita cartão solto, que vai para o fim. O Checklist do dia não recolhe nem é filtrado. `localStorage` inválido ou bloqueado volta ao padrão, sem erro.
- [ ] **Step 4: Rodar.** Expected: PASS
- [ ] **Step 5: Commit** `git commit -m "Quadro da Rotina: ordenar por, filtro rápido e recolher colunas"`

---

### Task 5: Conferência e publicação

- [ ] **Step 1:** `php tests/run.php` e `node tests/browser_test.js`. Expected: tudo passa.
- [ ] **Step 2:** Prints (`SHOT=pasta`) do quadro nos 3 temas e em 375 px; conferir a linha de soltar, o menu e as divisórias.
- [ ] **Step 3:** Atualizar a linha "Tarefas" da tabela do `README.md`.
- [ ] **Step 4:** Push em `claude/new-session-10ewul`; esperar a publicação e conferir que o site responde e que `public/assets/tarefas.js` no ar tem `cq-menu-btn`.
- [ ] **Step 5:** Pedir ao Guilherme para testar com as próprias tarefas. Aviso aos gestores só com o OK dele.
