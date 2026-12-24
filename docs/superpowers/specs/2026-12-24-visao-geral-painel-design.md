# Nova Visão geral: painel da operação

Pedido do dono (24/12/2026): gerentes e dono entram e veem a operação de modo geral, com gráficos: churns, clientes novos, clientes em atenção, operação dos agentes, criativos feitos, social media e pendências. **Situação: aprovado e construído em 24/12/2026.**

## Objetivo
Responder em menos de um minuto: a carteira cresce ou encolhe, quem está em risco, os agentes estão entregando, o que está parado e com quem.

**Não faz:** não altera cliente, pedido ou tarefa; não mostra valor de contrato nem verba; não manda mensagem; não cria ranking de gestores (isso é o Placar das metas).

## Tela (de cima para baixo)
1. Título, hora da atualização, filtro de **mês** (o atual e os anteriores com dados) e de **gestor** (todos ou um).
2. Cinco números: Clientes ativos, Clientes novos, Churns, Em atenção, Pendências (com quantas vencidas).
3. Seis quadros: Entraram e saíram; Clientes em atenção; Operação dos agentes; Criativos feitos por semana; Social media da semana; Pendências por quem resolve.
4. "Equipe hoje": o resumo e os cartões por pessoa que já existem, sem mudança de regra.

O mês vale para Clientes novos, Churns, entregas dos agentes, criativos e satisfação. O resto é sempre a situação de agora, e o quadro escreve "agora".

## Como cada número é contado
| Número | Regra |
|---|---|
| Clientes ativos | Situações que entram na rotina, menos `churn` e menos quem está (ou voltou) no onboarding |
| Clientes novos | Onboarding marcado como Feito no mês (`meta` `onboarding:<id>`, `feito_em`). Não usa a data de cadastro, porque importação também cadastra |
| Churns | `metas_churn` do mês nos estados `pendente`, `comercial` e `operacao`. `cancelado` e `desfeito` não contam. "Sem motivo" = `pendente` |
| Entraram e saíram | Os dois números acima, até 6 meses, a partir do primeiro mês com dado |
| Em atenção | Clientes ativos com situação `alerta` **ou** última análise vermelha, se a análise tem até 7 dias. Cada cliente conta uma vez. "Vermelho há N dias" = da primeira análise da sequência vermelha atual até hoje |
| Semáforo | Última análise de cada cliente ativo nos últimos 7 dias, por cor. Cinza e quem não tem análise aparecem como "Sem leitura" |
| Entregas dos agentes | Pedidos distintos com a **primeira** entrega no mês, por agente. Social não entra aqui |
| Agora dos agentes | Pedidos abertos: na fila (`a_fazer`), produzindo (`fazendo`, `ajuste`), esperando a equipe (`falta_informacao`, `para_aprovacao`) |
| Criativos feitos | Pedidos do agente Criativos com a primeira entrega na semana (segunda a domingo), Vídeo ou Imagem e outros. São pedidos entregues, não peças: um pedido pode ter 5 artes |
| Social da semana | Cartões da esteira social por etapa, fora `cancelado`. Satisfação = média das notas da pesquisa do mês e quantas respostas |

Cliente desligado não entra em nada que é "agora". O filtro de gestor usa o gestor do cliente; pedido sem cliente vale para quem pediu; churn usa o gestor gravado no churn.

## Pendências
| Quem resolve | O que entra |
|---|---|
| Gestores | Pedidos fora do social em `falta_informacao` ou `para_aprovacao`; sites em `confirmar`, `falta_dado`, `previa` e `aprovado`; Perfis Google e Instagram em `falta_acesso` e `proposta`; tarefas atrasadas |
| Social (Pablo) | Cartões da esteira social em `aprovacao` e `falta_dado` |
| Escritório | Pedidos fora do social em `a_fazer`, `fazendo` ou `ajuste` **com prazo vencido** |
| Diretoria | Churns sem motivo |

- Pedido de site não conta se o mesmo cliente já conta na Esteira de Sites. Vencida = prazo antes de hoje.
- Clicar na linha abre a lista: o que é, cliente, gestor, há quantos dias; vencidas primeiro, depois as mais antigas. Até 30 itens e o total.
- **Social sai só da esteira.** Em 24/12 havia 107 pedidos de social em "Para aprovação" que em grande parte repetem posts da esteira; somados, dariam um atraso que não existe. Limpar esses pedidos é outro assunto.

## Quem vê
Quem tem a aba Visão geral: administradores e as pessoas (ou níveis) marcadas em Equipe. Todos veem os mesmos números. O motivo do churn (a categoria Comercial ou Operação e o texto) aparece só para administrador. Os links só aparecem para quem pode abrir a aba de destino.

## Dados que faltam
O histórico de churn e de análise começa em dezembro de 2026. O gráfico começa no primeiro mês com dado e avisa "Histórico desde dez/2026". Sem dado, o quadro diz isso; nunca mostra zero no lugar de "não sei". Churn só é registrado para cliente que estava na carteira de um gestor que participa das metas.

## Visual
- Gráficos em SVG feito no servidor, sem biblioteca, seguindo o CSP. Cada gráfico tem "Ver números" (tabela) e dica ao passar o mouse ou focar.
- Cores das séries: escuro e neon `#338ced`, `#e76624`; claro `#257de0`, `#f47230` (validadas para daltonismo nos fundos escuro e claro em 24/12; no claro o laranja pede o número escrito na barra; no neon, validar na construção). Semáforo: `#dc3c3d`, `#fbb315`, `#0aac23`, sempre com o nome.
- Um eixo por gráfico, barras de até 24 px, 2 px entre barras, texto nas cores de texto do tema.
- Celular: tudo em uma coluna, números em duas, sem rolagem lateral.

## Caminhos avaliados
1. **Tela no servidor, contando na hora (recomendado):** usa o que já está gravado, sem tabela nova.
2. Gravar uma foto diária: histórico mais rico, mas só vale daqui para frente. Fica para depois, se fizer falta.
3. Ferramenta externa de painel: exigiria tirar dados de cliente da Rotina.
