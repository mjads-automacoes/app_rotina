# Placar das Metas (só admin) — design curto

**Data:** 16/12/2026 · **Pedido do Guilherme:** "seria legal ter uma visualização com o desempenho de todos os gestores, saber quem está ganhando". **Aprovado por ele em 16/12/2026.**

## Intenção
O Guilherme (e os outros admins) querem ver, num olhar, quem está na frente, quem está acelerando e quem está parado nas Metas do mês. É ferramenta de acompanhamento da diretoria, não competição.

## Decisões dele
- **Só admins veem.** Gestores continuam vendo só os próprios números (regra da meta individual mantida). Nenhum dado novo chega a um gestor.
- Aprovou o desenho abaixo (placar no lugar da tabela "Equipe" do painel de admin da aba Minhas metas).

## Abordagens consideradas
1. **Placar dentro da aba Minhas metas, no lugar da tabela Equipe** (escolhida): reaproveita a área de admin e o clique que abre medalhão e extrato; nada de rota de página nova.
2. Página própria `/placar`: duplicaria seletor de gestor, medalhão e extrato; descartada.
3. Placar visível para gestores (ranking): descartada pelo Guilherme ("só os admins").

## O que o placar mostra
- Título "Placar do mês", com o mês e o selo "temporada de teste" quando for o caso; **seletor de mês** (mês atual + meses já fechados em `metas_meses`).
- **Pódio** com os 3 primeiros (medalha 🥇🥈🥉, nome, XP por cliente).
- **Ordem:** XP por cliente (XP do mês ÷ carteira do mês), desempate por XP total e depois por nome. Motivo: os degraus já são por cliente, então quem tem 8 clientes compete de igual com quem tem 29. Gestor sem carteira vai para o fim, com "sem carteira".
- **Cada linha:** posição, nome, XP por cliente, XP total, degrau atual (ou "—"), barra até o próximo degrau com as 4 medalhas, obrigatório da semana (vermelho abaixo de 90%) e do mês, **XP ganho nos últimos 7 dias** (só no mês atual), contadores 🎨 criativos · ✅ decisões · ⚠️ churn de operação, e pendências de churn.
- **Clique no nome** abre o medalhão e o extrato do gestor (como hoje na tabela Equipe).
- **Mês fechado:** números congelados de `metas_meses` (XP, carteira, base, degrau); contadores contados pelos eventos daquele mês; sem coluna de 7 dias nem obrigatório da semana.
- Funciona nos 3 temas e no celular (linhas viram cartões, sem rolagem horizontal). `prefers-reduced-motion`: sem animação.

## Fica igual
Participantes, regras, XP, degraus, fechamento do mês, o que os gestores veem, o interruptor `ligado`.

## Deixado ao construtor
Forma exata da API (sugestão: `GET /api/metas/placar?mes=AAAA-MM`, só admin, 403 para os demais), estilos, e se a tabela Equipe antiga some (sim: o placar a substitui).
