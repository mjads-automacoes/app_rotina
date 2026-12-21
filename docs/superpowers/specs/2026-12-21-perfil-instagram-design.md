# Perfil do Instagram (bio, link e ajustes) · desenho (21/12/2026)

## Por quê

A MJ ADS já reestrutura à mão a bio do Instagram de cada cliente novo: descrição nova, link com rastreio e ajustes no perfil. É uma entrega que o cliente **vê logo na entrada**, antes de qualquer campanha dar resultado. Hoje depende da memória e do tempo de cada gestor: às vezes sai, às vezes não, e cada um faz de um jeito.

O Guilherme quer que **todo cliente novo** ganhe esse trabalho **de forma automática**, no mesmo molde do Perfil Google (no ar desde 15/12/2026): o escritório escreve, o gestor aplica e confere, e a Rotina mostra o prazo de cada cliente.

**Sucesso:** todo cliente que passa por "Onboarding feito" tem a bio nova aplicada em até 3 dias úteis, e o gestor gasta só alguns minutos para copiar, colar e conferir.

## O que a API do Instagram permite (conferido em 21/12/2026)

- A API do Instagram (Graph API) **só lê** o perfil de conta comercial ou de criador: `name`, `biography`, `website`, `profile_picture_url`, número de seguidores e posts. **Não existe chamada para trocar a bio, o nome, o link ou a foto.** Então quem aplica é uma pessoa, no aplicativo.
- A leitura funciona até para perfil fora do portfólio da agência, pelo `business_discovery` (o escritório já usa isso em `ferramentas/social/estilo-instagram.mjs`). Perfil **pessoal** (não profissional) não aparece nessa leitura.
- O campo `website` da API traz **um** link. Quando o perfil tem vários links, a conferência automática só enxerga esse um.

## Decisões do Guilherme (21/12/2026)

| Ponto | Decisão |
|---|---|
| Quem aplica | **O gestor do cliente**, no Instagram. Depois do "Apliquei", o escritório lê o perfil pela API e confere sozinho. |
| Para quem | **Todo cliente novo**, qualquer plano (como o Perfil Google). Cliente antigo entra pelo botão do administrador. |
| Link | **1º link:** LP do escritório ou site do cliente, com UTM do Instagram. **2º link:** WhatsApp com mensagem pronta ("Olá! Vim pelo Instagram"). Cliente sem site: só o WhatsApp. |
| Aprovação | **Só o gestor.** Não passa pelo cliente antes de aplicar. |
| Prazo | **3 dias úteis** a partir do "Onboarding feito". |
| Caminho | **Aba própria "Perfil Instagram"** na Rotina, igual à do Google. |
| Otimizado | Só com **tudo pronto**: texto conferido pela API **e** todos os itens marcados pelo gestor (ou o gestor clica Conferi). |
| Sem Instagram / não quer | Escritório grava pendência e põe em "Falta acesso"; **o gestor** confirma com "Não fazer". |

## Abordagens consideradas

1. **Aba própria "Perfil Instagram"** (escolhida). Uma esteira nova (`tipo = 'instagram'`), cópia do funcionamento do Perfil Google: cartão por cliente, prazo, proposta item a item com Copiar, pendências, botões Apliquei/Conferi/Não fazer. Mais código, mas cada perfil anda no seu ritmo e o gestor já conhece a tela.
2. **Juntar no cartão do Google** (aba "Perfis"). Menos abas, mas o Google trava muito em "Falta acesso" (o cliente demora a dar gerente) e seguraria o Instagram junto. Os itens e os botões também são diferentes.
3. **Pedido comum (PED)** na Rotina. Mais rápido de fazer, mas sem prazo por cliente, sem Apliquei/Conferi e sem visão de quem ainda está sem bio. Não cumpre o "todo cliente novo, sem depender de memória".

## Desenho

### Fluxo

```
Onboarding feito ──► cartão "Na fila" (prazo 3 dias úteis)
                        │  escritório lê ficha, estratégia, site e o perfil atual (o "antes")
                        ├─► falta algo que trava (sem @, perfil pessoal, sem acesso) ──► "Falta acesso" (prazo pausado)
                        ▼
                  "Proposta pronta" ── gestor copia cada item, aplica no Instagram, marca feito
                        │  botão Apliquei
                        ▼
                    "Aplicando" ── escritório lê o perfil pela API e compara
                        │  bateu e todos os itens marcados: move sozinho para "Otimizado"
                        │  não bateu: grava pendência dizendo o que ficou diferente
                        │  (o gestor também pode clicar Conferi)
                        ▼
                    "Otimizado"
```

Colunas iguais às do Google: `na_fila`, `falta_acesso`, `proposta`, `aplicando`, `otimizado`, `nao_fazer`. "Falta acesso" pausa o prazo. Cliente desligado vai sozinho para "Não fazer" (igual ao Google).

### A proposta (o que o escritório escreve)

Ids fixos (validador e cartão usam):

| Id | Título no cartão | Regra |
|---|---|---|
| `antes` | Como está hoje | Só leitura: bio, nome, link e foto atuais, lidos pela API no início. Serve para o gestor mostrar o antes e depois ao cliente, se quiser. |
| `nome_perfil` | Nome do perfil (campo Nome) | Até **30** caracteres. Nome do negócio + o serviço principal ou a cidade, porque esse campo aparece na busca do Instagram (ex.: "Clínica Sorriso · Dentista Itajaí"). Não é o @. |
| `bio` | Bio | Até **150** caracteres, quebras de linha valem. O que faz e onde, um diferencial real da ficha e a chamada para o link. Sem preço que a ficha não autoriza, sem promessa de resultado, sem prêmio, número ou depoimento inventado. |
| `links` | Links | 1º: LP do escritório ou site + `?utm_source=instagram&utm_medium=social&utm_campaign=bio`, com título curto. 2º: `https://wa.me/55<número>?text=Ol%C3%A1!%20Vim%20pelo%20Instagram`, título "WhatsApp". Sem site: só o WhatsApp. Sem WhatsApp comercial na ficha: pendência. |
| `categoria` | Categoria do perfil | A categoria profissional que aparece no perfil, a que melhor descreve o negócio. |
| `botoes_contato` | Botões de contato | Só o que a ficha confirma: WhatsApp, ligar, e-mail, endereço ("Como chegar"). Endereço só se o cliente recebe no local. |
| `destaques` | Destaques sugeridos | 4 a 6 destaques com nome e o que vai em cada um (ex.: Serviços, Antes e depois só com foto real do cliente, Depoimentos só reais, Onde fica, Sobre). Capas na cor da marca. É sugestão; montar é com o gestor ou o social. |
| `foto_perfil` | Foto do perfil | Conferir: logo legível em círculo ou rosto do dono. Só arquivo do Drive ou a foto atual, nunca imagem gerada por IA nem banco de imagens. |

Todos os itens são `"modo": "manual"`: não há nada que o escritório aplique sozinho. Item sem dado real **não entra** e vira pendência.

**Saúde e estética:** a bio não cita procedimento com promessa de resultado nem "antes e depois" no texto; segue o mesmo cuidado de LGPD e ética do padrão do Perfil Google. (A regra 7 do `CLAUDE.md` é de anúncio; aqui vale por prudência, porque o perfil aparece nos anúncios.)

### Pendências típicas (quem: gestor)

- "@ do Instagram do cliente" (ficha sem o campo `Instagram:`).
- "Perfil é pessoal: mudar para conta profissional (Empresa ou Criador)" → "Falta acesso".
- "Acesso ao Instagram do cliente (login ou acesso pelo Business Suite)" → "Falta acesso".
- "WhatsApp comercial do cliente".
- "Foto do perfil / logo no Drive".

### Conferência automática

Depois do "Apliquei", na rodada seguinte, o escritório lê o perfil (`business_discovery`) e compara com a proposta:
- `biography` igual à `bio` (sem diferença de espaços e quebras de linha);
- `name` igual ao `nome_perfil`;
- `website` com o domínio do 1º link (ou `wa.me`, quando só há WhatsApp).

**"Otimizado" quer dizer perfil inteiro pronto** (decisão do Guilherme). O cartão só vai sozinho para "Otimizado" quando **as duas coisas** valem: a API bateu **e** o gestor marcou como feitos todos os itens da proposta (menos o `antes`, que é só leitura). A API bateu mas falta marcar item: o cartão fica em "Aplicando" e a linha do tempo diz "texto conferido pela API; faltam: <itens>". Algo diferente na API: grava pendência curta dizendo o quê (ex.: "A bio no ar está diferente da proposta") e deixa em "Aplicando". Destaques, botões e foto a API não mostra: valem as caixinhas do gestor. O botão **Conferi** do gestor continua valendo e leva para "Otimizado" a qualquer momento. Ao mover, registra no `historico.md`.

Para isso a ferramenta `instagram_mover` para `otimizado` recusa cartão com item sem marcar (a não ser pelo botão Conferi do gestor), e `listar_instagram` devolve, por cartão, quais itens estão feitos.

### Cliente sem Instagram ou que não quer mexer

Decisão do Guilherme: **quem decide "Não fazer" é o gestor.** Se a ficha disser que o cliente não tem Instagram, ou que o dono não quer que mexam no perfil, o escritório **não escreve proposta**: grava a pendência "Cliente sem Instagram ou não quer que mexam no perfil: confirmar e, se for o caso, clicar Não fazer" e move para "Falta acesso" (prazo parado). O escritório nunca move para "Não fazer".

### Onde fica cada coisa

**Rotina (`app_rotina`):**
- Esteira `tipo = 'instagram'` na tabela `esteira` (não precisa de tabela nova).
- Classe `PerfilInstagram`. A lógica comum com `PerfilGoogle` (cartões, prazo, proposta, pendências, botões, linha do tempo) passa para uma classe base; cada uma diz o tipo, os itens, os rótulos e as colunas. Os testes do Google continuam passando sem mudança.
- Migração v48: aba `instagram` para quem tem a Rotina (como a v46 fez com `google`).
- Onboarding: no "Feito", põe o cliente na esteira `instagram` e cria o lembrete "OTIMIZAR PERFIL INSTAGRAM" (não segura o cliente como Novo, igual ao Google).
- Aba `/instagram` ("Perfil Instagram") e `/api/instagram…`, com a mesma tela do Google (o `google.js` passa a servir as duas, ou ganha um irmão).
- Ferramentas MCP do escritório: `listar_instagram`, `instagram_mover`, `instagram_proposta`, `instagram_pendencias`, `instagram_respostas`, `instagram_marcar_tratado`.

**Escritório:**
- `base-conhecimento/padrao-perfil-instagram.md` (itens, limites, links, nada inventado).
- Agente `.claude/agents/perfil-instagram.md` (ordem do trabalho, igual ao `perfil-google`).
- `ferramentas/instagram-perfil/validar-proposta.mjs` (limites de 30/150, ids fixos, UTM, `wa.me` com o número da ficha, nada de link ou telefone dentro da bio) e `ferramentas/instagram-perfil/conferir.mjs <slug>` (lê o perfil pela API e compara com a proposta).
- `ferramentas/rotina/rotina.mjs`: lista `DO_INSTAGRAM` com as ferramentas novas.
- Rodada `mjads-producao-pedidos`: passo novo "Perfil Instagram", só se existir o agente (mesma trava do 3d).
- `CLAUDE.md`: linha "Perfil Instagram" na tabela de setores.

## Regras que valem

- **Nada vai ao cliente pelo escritório.** O gestor decide se mostra o antes e depois no grupo.
- **Nada inventado:** serviço, diferencial, número, endereço, prêmio, depoimento.
- O escritório **não mexe** no Instagram do cliente: só lê.
- Publicar a Rotina só com `php tests/run.php` passando, push em `claude/new-session-10ewul`.
- Aviso à equipe sobre a aba nova só com OK do Guilherme.

## Fora do escopo

- Aplicar pela API (não existe).
- Montar os destaques e as capas (fica como sugestão).
- Clientes antigos em lote (só pelo botão do administrador, um a um).
- Mudar a bio de novo depois de "Otimizado" (vira pedido comum).

## O que fica para quem constrói

- Nome e forma da classe base comum (ou outra forma de não duplicar `PerfilGoogle`), desde que os testes do Google sigam passando.
- Se a tela reaproveita o `google.js` com parâmetro ou ganha um `instagram.js`.
- Texto exato das ajudas na tela, no tom das outras abas.
