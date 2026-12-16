# Pedido de rastreamento da landing page na Rotina (desenho curto)

Data: 16/12/2026 · Pedido do Guilherme ("não conseguimos adicionar uma tela dentro da Rotina?").

## Por quê
Hoje o gestor só pede a conferência do rastreamento (GTM, conversão do Google Ads e do Meta) pelo WhatsApp
("Diretor, rastreamento: cliente · link"). Ele quer pedir pela Rotina, como os outros pedidos.

## Caminhos pensados
- **A (escolhido):** opção nova "Rastreamento da landing page" no pedido ao Gestor de Tráfego, na aba Agentes.
- B: aba própria com o semáforo de todas as LPs. Mais trabalho e precisa se manter sozinha. Fica para depois.
- C: botão na ficha do cliente que abre o pedido A já preenchido. Pode vir depois, em cima da A.

## O que muda
**Rotina** (`src/agentes-formularios.json`, agente `gestor_trafego`): tipo novo `rastreamento`, rótulo
"Rastreamento da landing page", com os campos:
- Link da landing page (obrigatório);
- Onde a campanha vai rodar: Google, Meta ou os dois (obrigatório);
- Código da conversão do Google Ads `AW-…/rótulo` (opcional);
- Código do GTM `GTM-…` (opcional);
- Observação (opcional).
Prazo: mesmo dia se pedir até 16h (como a análise da conta); depois, até 12h do próximo dia útil.

**Escritório** (`.claude/commands/solicitacoes.md`, rodada da Rotina): pedido `gestor_trafego` do tipo `rastreamento`
segue o item 9 (`base-conhecimento/rastreamento-gtm.md`): diagnóstico, correção do contêiner, diagnóstico de novo.
A entrega vai no próprio pedido: semáforo 🟢/🟡/🔴 no resumo e, se não for 🟢, exatamente o que o gestor precisa
fazer (e o ZIP, quando a LP é do escritório). O gestor aprova ou pede ajuste pelos botões.

## Fica igual
- O pedido pelo WhatsApp continua valendo.
- O escritório não ativa campanha nem mexe em conta de anúncio; só GTM, como hoje.

## Fora do escopo
Aba com o semáforo de todas as LPs (B) e botão na ficha (C).
