# Metas dos gestores (XP com degraus) · design

Data: 14/12/2026 · Pedido do Guilherme (dono) · Status: rascunho para aprovação

## Por quê

O churn tem duas origens. O **comercial** (prometeram ao cliente algo que não foi entregue) não depende do gestor. O **de operação** (o resultado não veio e a comunicação falhou) o gestor consegue evitar. Esse segundo churn quase não acontece com o gestor atencioso e proativo: o que fala com o cliente todo dia, manda áudio, pede criativo, mexe na campanha e leva novidade.

O XP que existe hoje no topo da Rotina é um enfeite do dia: o navegador soma 50 por cliente concluído e 10 por item do checklist, e nada fica guardado (`public/assets/rotina.js`, ~linha 147). A ideia é trocá-lo por um sistema de metas de verdade, animado, que recompense esse comportamento. Mais adiante ele pode virar bônus em dinheiro, mas isso **não é divulgado agora**.

## Objetivos

- Recompensar o que evita o churn de operação: cumprir o obrigatório, falar com o cliente de verdade e ser proativo na campanha.
- **Meta individual**: cada gestor contra a própria meta, sem disputa entre eles. Uma carteira de 6 clientes tem a mesma chance que uma de 15.
- **Degraus**: Bronze, Prata, Ouro e Diamante no mês.
- Animado e chamativo: "+XP" na hora e comemoração ao subir de degrau.
- **Parametrizável e controlável**: o admin muda os valores sem programação, e todo ponto tem origem que dá para explicar (extrato).

## Fora do escopo

- Valores em dinheiro: nada de R$ em tela nenhuma.
- Ranking entre gestores ou qualquer comparação visível entre eles.
- IA dando nota de "qualidade" às conversas (talvez numa fase futura; hoje seria difícil defender a nota quando houver dinheiro).
- Transcrição dos áudios dos clientes.

## Anti-objetivos (falhou, mesmo funcionando)

- **Pontos por clique**: se o gestor consegue subir de degrau só marcando coisas, o sistema falhou. Tudo o que o gestor marca sozinho vale pouco e tem teto.
- **Incentivar spam ao cliente**: mandar 20 mensagens por dia não pode render 20 vezes mais. Toda ação de contato tem teto por cliente e por dia.
- **Mensagem robótica pontuando**: "bom dia, tudo bem, como estão os resultados?" colado em todos os grupos não conta.
- **Texto das conversas guardado na Rotina**: a ponte manda só dados da mensagem, nunca o conteúdo.
- **Gestor punido por churn comercial.**

## Abordagens consideradas

1. **Tudo na Rotina, com a ponte mandando eventos (escolhida).** A ponte do WhatsApp avisa a Rotina a cada mensagem do gestor num grupo de cliente. A Rotina guarda cada ponto, aplica as regras e mostra ao vivo. A favor: XP ao vivo, extrato com cada ponto, regras numa tela só. Contra: é o caminho com mais trabalho (ponte e Rotina).
2. **A ponte manda um resumo por dia.** Mexe menos na Rotina, mas o contato só aparece no dia seguinte e o extrato perde o detalhe. Descartada: fica difícil explicar um ponto contestado.
3. **O computador calcula tudo de madrugada.** Nada muda na VPS, mas nada é ao vivo e depende do PC ligado. Descartada: vai contra o "animado na hora".

O Guilherme escolheu a 1, **em duas etapas** (abaixo).

## Como funciona a pontuação

### Base (o obrigatório) · porcentagem
A base mede **quanto do obrigatório foi cumprido**, em %, por semana (segunda a domingo, horário de Brasília). É calculada **por cliente**, então o tamanho da carteira não pesa.

Itens da base, por cliente ativo na carteira (situações que entram na rotina: Ativo, Alerta e Churn, e as colunas criadas com `rotina: true`):

| Item | Fonte | Etapa |
|---|---|---|
| Rotina do cliente concluída em cada dia programado | `andamento` (status `concluido`) | 1 |
| Uma "novidade" por semana para o cliente | pedido de criativo/vídeo/ajuste do gestor para o cliente, OTM aprovada ou decisão na Análise do dia | 1 |
| Contato no grupo na segunda e na sexta | eventos da ponte | 2 |
| Responder o cliente em até 2 horas úteis | eventos da ponte (mesma regra do "cliente sem retorno") | 2 |

Base da semana = itens cumpridos ÷ itens devidos. Cliente que entrou ou saiu no meio da semana só conta os dias em que esteve na carteira.

### Bônus · XP
Por cima da base, ações que mostram proatividade somam XP. Todos os valores e tetos ficam na tela de Regras. **Os números abaixo são uma proposta inicial (decisão minha), para calibrar com o uso:**

| Ação | XP | Teto | Etapa |
|---|---|---|---|
| Pedido de criativo (imagem ou vídeo) feito pelo gestor | 30 | 8 por semana | 1 |
| OTM aprovada / decisão tomada na Análise do dia | 15 | 1 por cliente por dia | 1 |
| Semana com base em 100% | 100 | 1 por semana | 1 |
| Áudio do gestor no grupo do cliente | 15 | 2 por cliente por dia | 2 |
| Mensagem do gestor que o cliente responde em até 4 h | 10 | 2 por cliente por dia | 2 |
| Contato num dia sem obrigação (fora de seg/sex) | 10 | 1 por cliente por dia | 2 |
| Resposta ao cliente em até 30 min (horário comercial) | 10 | 2 por cliente por dia | 2 |
| Mês sem churn de operação | 10% de bônus no XP do mês | 1 por mês | 1 |
| **Churn de operação confirmado** | **−500** | — | 1 |

**Não pontua (detector de robô, etapa 2):** o mesmo texto (normalizado: sem emoji, minúsculas, sem espaços extras) mandado pelo gestor em 3 ou mais grupos de clientes no mesmo dia. A mensagem fica registrada com XP 0 e motivo "texto repetido em N grupos". Mensagem só de cumprimento ("bom dia", "oi", "tudo bem?") não ganha XP de contato extra, mas ainda conta para o obrigatório de segunda e sexta.

### Degraus · mês
Os degraus são mensais e **proporcionais à carteira**: cada um é definido em XP por cliente (carteira = média de clientes ativos no mês). Assim a meta é individual e justa. **Valores propostos (decisão minha):**

| Degrau | XP por cliente no mês |
|---|---|
| 🥉 Bronze | 60 |
| 🥈 Prata | 110 |
| 🥇 Ouro | 160 |
| 💎 Diamante | 220 |

Exemplo: carteira de 10 clientes → Ouro em 1.600 XP.

**Trava da base:** o degrau só vale se a **base média do mês for de pelo menos 90%** (valor editável). Quem não cumpre o obrigatório não sobe de degrau, por mais bônus que tenha. Na tela, o degrau aparece "conquistado, aguardando base" até a base chegar lá.

O mês fecha no último dia, às 23h59 de Brasília. O resultado fechado (degrau, XP, base) fica guardado e não muda depois, salvo ajuste manual do admin com motivo (fica no extrato).

### Churn de operação
Quando um cliente vai para a coluna **Churn** (ou é desligado da carteira), a Rotina abre uma pendência para os admins (Guilherme e Brender): **"Motivo do churn: comercial ou de operação?"**, com campo de observação.
- **Comercial:** fica registrado e não mexe em XP.
- **De operação:** −500 XP para o gestor do cliente no mês da classificação, e o mês perde o bônus de "sem churn".
- Enquanto não for classificado, não desconta nada. A pendência aparece para o admin até ser resolvida.
- Só admin classifica, nunca o gestor.

## O que cada pessoa vê

**Gestor**
- **Faixa no topo da Rotina (modelo A):** substitui o XP do dia de hoje. Mostra o XP do mês, a base da semana (%) e a escada Bronze → Diamante com o degrau atual aceso e o próximo pulsando. A cada ponto novo aparece o "+XP · motivo" subindo, como hoje.
- **Aba "Minhas metas" (modelo B):** medalhão do degrau atual (medalha girando), anel até o próximo degrau, "faltam X XP", base da semana e do mês, e contadores da semana (áudios, criativos, conversas, churn). Embaixo, o **extrato**: cada ponto com data, cliente, ação, XP e motivo (inclusive os que deram 0 e por quê). Também mostra o histórico dos meses fechados.
- **Comemoração:** ao subir de degrau, tela cheia com confete e a medalha (uma vez por degrau por mês). Respeita `prefers-reduced-motion`.
- O gestor só vê os próprios números.

**Admin (Guilherme e Brender)**
- **Regras:** valores de XP, tetos, % mínima da base, XP por cliente de cada degrau, desconto do churn e bônus sem churn. Mudança vale dali para frente (não recalcula o passado) e fica registrada com quem mudou e quando.
- **Visão da equipe:** cada gestor com degrau, XP, base e o extrato dele. É para o admin; não aparece para os gestores.
- **Pendências de churn** para classificar.
- **Ajuste manual** de XP com motivo obrigatório (aparece no extrato do gestor).

Referência visual aprovada: `Escritório de agente/.superpowers/brainstorm/41511-1797253373/content/degraus-xp.html` (cards A e B; as cores são as do tema Premium).

## Etapas

### Etapa 1 · só com o que a Rotina já sabe
- Registro de pontos (tabela de eventos de XP) alimentado por: rotina concluída, pedidos de criativo do gestor, OTM / decisões da Análise do dia, churn classificado, bônus de semana 100% e de mês sem churn.
- Base da semana com os itens da etapa 1.
- Tela de Regras, pendência de churn, ajuste manual, visão da equipe.
- Faixa A, aba Minhas metas (B) com extrato e comemoração.
- Fechamento do mês.

### Etapa 2 · contato pelo WhatsApp
- A ponte (`openclaw/uazapi-ponte/ponte.mjs`, VPS) passa a mandar para a Rotina **um evento por mensagem do gestor ou do cliente em grupo de cliente**, com: cliente (slug do escritório), quem mandou (id da equipe ou "cliente"), tipo (texto, áudio, imagem, vídeo, figurinha, reação), tamanho (caracteres ou segundos de áudio), horário, se é cumprimento sozinho e a marca de **texto repetido** (a ponte guarda o resumo criptográfico do texto normalizado do dia por gestor e conta em quantos grupos apareceu). **O texto nunca sai da ponte.**
- A Rotina calcula: contato de seg/sex, tempo de resposta, cliente respondeu ou não, áudios, contato em dia livre e texto repetido.
- Se a Rotina estiver fora do ar, a ponte guarda os eventos numa fila em arquivo e reenvia depois (nada se perde).
- Entram na base: contato seg/sex e resposta em 2 h úteis. Entram no bônus: áudio, conversa respondida, dia livre e resposta rápida.

## Restrições

- A Rotina é PHP + SQLite (`app_rotina`), com migrações numeradas em `src/Db.php` (hoje v43). As novas tabelas entram como v44 em diante.
- A ponte roda na VPS e só é alterada por patch (como nas mudanças anteriores).
- Os grupos de clientes são só leitura: a ponte nunca escreve neles.
- Horário de Brasília em tudo. Feriados seguem a mesma lista do "cliente sem retorno".
- Nenhum dado sensível no extrato ou nos eventos (nada de texto de mensagem, telefone ou token).
- Aviso à equipe e liberação geral só com OK do Guilherme (como nos pilotos anteriores).

## Lançamento e regras do contato (decididas pelo Guilherme)

- **Todos os gestores de uma vez**, sem piloto.
- **Vale a partir de 01/01/2027.** Se ficar pronto antes, o restante de dezembro roda como teste, visível para os gestores e marcado "Temporada de teste". Tudo é zerado em 01/01. (Proposta minha: o teste visível serve para calibrar os valores com uso real.)
- **Interruptor "ligado" na tela de Regras, começando desligado** (decisão minha no plano): o código pode ir para o ar, mas os gestores só veem a faixa e a aba quando o Guilherme ligar.
- **Cada gestor fala nos grupos pelo número próprio**, o que está em `privado/equipe.json` (na VPS, `~/.config/mjads-equipe.json`). É por esse número que a ponte identifica quem escreveu.
- **Só o gestor do cliente pontua.** Mensagem de qualquer outra pessoa da MJ ADS (outro gestor cobrindo, Pablo, Guilherme) não dá XP a ninguém **e não cumpre o obrigatório** do gestor do cliente: contato de segunda e sexta e resposta em 2 h só contam se vierem dele. Mensagens enviadas pelo número que lê os grupos (`fromMe`) também não pontuam.

## Casos de borda (decisões minhas, para o Guilherme conferir)

- **Cliente na coluna Churn continua na carteira** enquanto estiver lá: ainda deve a rotina e conta no tamanho da carteira. É a hora de o gestor lutar para manter o cliente.
- **Saída da carteira** = ir para Inativo, ser desligado da operação ou o evento `saiu` da Minha semana. Abre a pendência de churn se ainda não houver uma para esse cliente no mês.
- **Churn desfeito:** se o cliente volta para Ativo antes da classificação, a pendência é cancelada. Se já tinha sido classificado como de operação, os −500 são devolvidos automaticamente, com uma linha no extrato.
- **Cliente que muda de gestor no meio do mês:** o XP já ganho fica com quem ganhou. A carteira de cada um conta os dias em que o cliente esteve com ele. O churn de operação desconta do gestor que estava com o cliente quando ele entrou em Churn (ou saiu).
- **Quem participa:** usuários com papel `gestor` que tenham clientes. Admins (Guilherme e Brender) ficam de fora, mesmo com clientes, salvo se o admin ligar a participação na tela de Regras.
- **Pedido de criativo:** só pontua se a Rotina souber quem pediu (solicitante = gestor) e para qual cliente. Pedidos que entram pelo WhatsApp sem esse vínculo aparecem numa lista para o admin vincular. Depois de vinculados, pontuam.

## Fica a cargo de quem construir

- Formato das tabelas, nomes e índices.
- Como a ponte entrega os eventos (ferramenta nova no `/mcp` com a chave de agente, como as outras, ou um endpoint próprio).
- Como ligar slug do escritório ↔ cliente da Rotina e número do WhatsApp ↔ usuário da Rotina (pode exigir um campo novo; não usar o nome como chave).
- Como a faixa recebe pontos novos ao vivo (por exemplo, consulta periódica leve) e como evitar repetir animação de ponto já visto.
- Recalcular ou não a base durante a semana (mostrar parcial é o esperado).
