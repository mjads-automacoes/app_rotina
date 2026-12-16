# Pedido de rastreamento na Rotina · plano

> Execução: inline (executing-plans), nesta sessão.

**Goal:** o gestor pede a conferência do rastreamento da LP pela aba Agentes, e o escritório responde no próprio pedido.
**Architecture:** o formulário vem de `src/agentes-formularios.json`; basta um tipo novo no agente `gestor_trafego`. O escritório trata o tipo na rodada da Rotina (`/solicitacoes`).
**Spec:** `docs/superpowers/specs/2026-12-16-pedido-rastreamento-design.md`

## Global Constraints
- Tipo `rastreamento`, rótulo "Rastreamento da landing page", agente `gestor_trafego`.
- Campos: `link_lp` (url, obrigatório), `plataformas` (multiselect google/meta, obrigatório), `codigo_google` (text), `codigo_gtm` (text), `observacao` (textarea).
- Prazo: em `min_lead_time.same_day_types` (mesmo dia até 16h).

## Review Focus
- Pedido sem link ou sem plataforma é recusado com a mensagem do campo.
- O tipo "Outro" do gestor continua igual (não quebrar o `$ref` compartilhado).

### Task 1: tipo novo na Rotina
**Files:** Modify `src/agentes-formularios.json`; Test `tests/pedido_rastreamento_test.php`
- [ ] Teste: o esquema tem `gestor_trafego.forms.rastreamento` com o rótulo e os 5 campos (2 obrigatórios); `gestor_trafego.rastreamento` está em `same_day_types`; criar com link e plataforma dá `a_fazer`; sem link lança 'Link da landing page'.
- [ ] Rodar e ver falhar; adicionar o tipo; rodar e ver passar; suíte inteira; commit e push.

### Task 2: escritório trata o tipo
**Files:** Modify `Escritório de agente/.claude/commands/solicitacoes.md` (seção da Rotina, item 1)
- [ ] `gestor_trafego` com tipo `rastreamento` → segue o item 9 (`rastreamento-gtm.md`) e entrega no pedido: semáforo no resumo, o que falta, ZIP se a LP é do escritório.
- [ ] LEIA-ME e memória.
