# Onboarding com as informações do cliente · design

Data: 16/12/2026. Pedido do Guilherme (dono da MJ ADS), aprovado na conversa: "Isso, está certo" (abordagem B).

## Por que

Hoje o cliente novo nasce na aba Clientes com quase nada que o escritório usa: nome, empresa, contato, cidade, orçamento, plataformas, entregáveis e observações. O que trava a produção fica de fora:
- oferta e preço;
- serviços;
- público;
- diferenciais;
- WhatsApp de atendimento;
- Instagram;
- pasta do Drive;
- IDs das contas de anúncio;
- região e horário de atendimento.

O que foi conversado na reunião de onboarding se perde ou fica num `/novo-cliente` que alguém precisa lembrar de rodar. Além disso, o botão "Onboarding feito" não conversa com o escritório.

O Guilherme quer um caminho só e mais prático, com quatro passos:
1. o cliente cai primeiro na aba Onboarding;
2. a equipe registra lá tudo o que foi tratado na reunião;
3. ao clicar "Onboarding feito", o cliente aparece em Clientes já com essas informações;
4. o escritório tem tudo para produzir sem ficar travado em pendência.

## Objetivos

- **Porta de entrada:** o cliente novo entra pela aba Onboarding. A criação continua manual, pela Rotina ou pelo WhatsApp interno da equipe.
- **Campos do cartão:** cada cartão de onboarding guarda as anotações ou a transcrição da reunião, mais alguns campos curtos.
- **Leitura do escritório:** em até ~10 minutos o escritório lê as anotações e devolve no cartão três coisas: o que entendeu, o que falta e a boas-vindas pronta. A equipe pode corrigir o que ele entendeu.
- **Onboarding feito:** o cliente passa a aparecer em Clientes com tudo preenchido, e o escritório monta a ficha e a estratégia a partir disso. As esteiras e as tarefas do gestor seguem como hoje, menos as duas tarefas que duplicam trabalho do escritório.

## Fora do escopo

- Mudar quem conduz a reunião ou como ela é feita.
- Puxar a transcrição automaticamente do Meet. A equipe cola o texto.
- Mexer nos clientes que já existem, inclusive os que estão hoje com status "Novo".
- Mandar qualquer coisa ao cliente. A boas-vindas é copiada e enviada por um humano.

## O que não pode acontecer

- O escritório inventar dado do cliente. O que não está nas anotações vira "falta", nunca um palpite (regra de ouro 3).
- Um cliente sumir. Quem está no onboarding precisa estar sempre visível na aba Onboarding até ser marcado como feito.
- Produção duplicada: criativo ou site pedido duas vezes para o mesmo cliente.
- O cliente em onboarding aparecer na Minha semana, nas Metas ou na Análise do dia antes de "Onboarding feito".

## Abordagens consideradas

- **A) Formulário só com campos fixos** (oferta, serviços, público etc., cada um no seu campo). Fica organizado, mas é mais trabalhoso de preencher e perde o que não tem campo.
- **B) Campo para colar anotações ou transcrição + poucos campos curtos, e o escritório extrai o resto.** Menos trabalho para a equipe e nada se perde, mas depende do texto estar completo. É compensado pela lista "o que falta".
- **C) Manter como está e só acrescentar campos em Clientes.** Não resolve a ordem pedida (onboarding antes de cliente) nem o "quem lembra de rodar o `/novo-cliente`".

**Escolhida: B** (Guilherme, 16/12/2026), porque é como a equipe já trabalha: a reunião vira anotação.

## Como funciona

### 1. Entrada: cartão na aba Onboarding

- **Rotina:** botão "+ Cliente novo" na coluna Agendar. Campos obrigatórios:
  - nome;
  - gestor responsável;
  - plano/entregável (lista de entregáveis que já existe);
  - orçamento.
- **WhatsApp:** o "novo cliente: <nome>" no grupo Gestores passa a criar esse mesmo cartão na Rotina, por uma ferramenta nova da Rotina.
  - Os campos obrigatórios saem da mensagem. Se faltar algum, o Diretor pergunta em 1 linha, como já faz.
  - Se a mensagem trouxer anotações, elas entram no campo de anotações.
  - O Diretor **não** cria mais a pasta `clientes/<slug>/` nem a ficha na VPS. Responde com o link do cartão na Rotina.
- **Cliente em onboarding:** é um cliente da tabela de clientes marcado como "em onboarding".
  - Não aparece na lista da aba Clientes, na Minha semana, nas Metas nem na Análise do dia.
  - Aparece só na aba Onboarding (colunas Agendar e Agendado, como hoje).
  - A marca vale só para clientes criados depois desta mudança. Os atuais continuam onde estão.
- **Admin:** continua podendo abrir o cliente por link direto para corrigir algum dado.

### 2. Depois da reunião: preencher o cartão

O cartão, aberto da aba Onboarding, mostra três blocos. As abas Sites e Perfil Google também deixam a equipe corrigir no cartão.

```
┌ Onboarding · Padaria X ─────── gestor: Erik ┐
│ Anotações da reunião  [texto colado]          │
│ WhatsApp [ ] Instagram [ ] Site [ ] Drive [ ] │
│ Conta Meta [ ] Conta Google [ ]               │
│ ── O escritório entendeu ── (editável)        │
│ Oferta: ...  Serviços: ...  Público: ...      │
│ Diferenciais: ...  Região: ...  Horário: ...  │
│ ⚠ Falta: preço do combo, foto da fachada      │
│ Boas-vindas: "Olá ..."  [copiar]              │
│               [ Onboarding feito ]            │
└───────────────────────────────────────────────┘
```

**Bloco 1 · Equipe preenche**
- Anotações da reunião: texto longo, colado do Meet ou digitado.
- WhatsApp de atendimento.
- Instagram.
- Site ou domínio.
- Pasta do Drive.
- ID da conta Meta e ID da conta Google Ads, que usam a mesma validação de hoje.

Nenhum desses campos é obrigatório para salvar. Os campos que já existem no cliente (`whatsapp_comercial`, `dominio`, `meta_conta_id`, `google_ads_id`, `horario`, `endereco`) são reaproveitados, sem duplicar.

**Bloco 2 · O escritório entendeu (editável pela equipe)**
- oferta e preços;
- serviços;
- público;
- diferenciais;
- região e raio de atendimento;
- horário de atendimento;
- tom de voz;
- concorrentes citados;
- objetivo do cliente.

Um item que não está nas anotações fica vazio e vai para "Falta".

**Bloco 3 · Falta e boas-vindas**
- A lista do que falta tem uma linha por item e diz quem responde (cliente ou gestor). Cada item pode ser marcado como resolvido ou respondido no próprio cartão.
- A boas-vindas é um texto pronto, com botão Copiar, no modelo de `templates/boas-vindas.md` do escritório.

**Regras da leitura**
- **Quando o escritório lê:** o computador, na rodada de 10 em 10 minutos (`mjads-producao-pedidos`), lista os cartões com anotações salvas cuja leitura está ausente ou mais velha que a última edição das anotações.
- **Como lê:** usa as regras do `recepcionista` (só o que está escrito, nada inventado) e grava os blocos 2 e 3 por uma ferramenta da Rotina.
- **Edição depois da leitura:** se a equipe editar as anotações, o escritório lê de novo. Os campos do bloco 2 que a equipe já corrigiu à mão não são sobrescritos.
- **Cartão sem anotações:** o escritório não lê nada e o bloco 2 fica vazio com o aviso "Cole as anotações da reunião".

### 3. "Onboarding feito"

- **O que o botão exige:** os campos obrigatórios (gestor já é exigido hoje). Não exige a leitura pronta.
  - Se a leitura ainda não saiu, o botão pede confirmação: "O escritório ainda não leu as anotações. Marcar assim mesmo?".
  - Depois, o escritório lê do mesmo jeito.
- **No clique:**
  - o cliente perde a marca "em onboarding" e passa a aparecer em Clientes, com tudo o que foi preenchido e lido;
  - continua com status "Novo" e vira "Ativo" pelo caminho de hoje (tarefas do início concluídas);
  - as esteiras seguem como hoje: Sites (se tem LP), Perfil Google, Social (se tem social) e Vídeo (se tem vídeo);
  - as tarefas do gestor passam a ser RESOLVER ACESSOS, PREPARAR KICKOFF, ANALISAR CLIENTE e o lembrete OTIMIZAR PERFIL GOOGLE. **Saem** SOLICITAR CRIATIVO e SOLICITAR SITE, porque o escritório já produz criativo (ficha em "1 · Novos") e site (Esteira de Sites) sozinho.
- **No escritório**, na próxima rodada:
  - cria ou completa `clientes/<slug>/` com `ficha.md` e `estrategia.md` a partir dos dados da Rotina (cartão + leitura);
  - guarda as anotações em `onboarding-reuniao.md` e a boas-vindas em `boas-vindas.md`;
  - deixa a ficha em `1 · Novos` se nada essencial trava, ou em `0 · Onboarding` com a lista do que falta, seguindo as regras do `recepcionista`;
  - esse passo substitui o `/novo-cliente` manual para quem veio por aqui. O `sincronizar-fichas-rotina.mjs` não deve criar uma ficha mínima por cima.

### 4. O que muda nos arquivos do escritório

- **`CLAUDE.md` e o `AGENTS.md` do Diretor** (seção "Novo cliente pelo WhatsApp"): passam a criar o cartão na Rotina em vez da pasta na VPS. A VPS só é alterada por trecho, com backup.
- **`mjads-producao-pedidos`:** ganha dois passos:
  - ler os onboardings pendentes;
  - montar a ficha dos que foram marcados como feitos.
- **`/novo-cliente`:** continua existindo para casos fora da Rotina, mas deixa de ser o caminho normal.

## Restrições

- **Rotina:** PHP 8.2 + SQLite, migração numerada (a próxima livre depois da atual). Testes em `php tests/run.php`. Publicar no ramo `claude/new-session-10ewul` só com testes passando.
- **Ferramentas novas:** seguem o padrão das esteiras (`listar_sites` / `site_dados` / `site_pendencias` / `site_respostas` / `site_marcar_tratado`): listar os pendentes, gravar a leitura, ler as respostas da equipe.
- **Gestor só vê os próprios cartões**, como hoje na aba Onboarding. Admin vê todos.
- **Dados sensíveis:** CPF, CNPJ, dado de pagamento ou senha colados nas anotações nunca são copiados para a leitura, a ficha ou a boas-vindas.
- **Mensagens:** nada é enviado ao cliente. Nenhum aviso novo à equipe sem OK do Guilherme.

## Decisões tomadas na revisão (chamadas do Claude, para o Guilherme conferir)

Saíram da leitura do documento por um revisor de fora. São escolhas de construção que não mudam o que o Guilherme pediu.

1. **"Em onboarding" é uma marca no cliente**, não um status novo. O status continua "Novo".
   - **Filtro:** fica num ponto só, a listagem de clientes, para que Clientes, Minha semana, Metas, Análise do dia e o `listar_clientes` da ferramenta ignorem quem tem a marca. Só a aba Onboarding e as ferramentas novas a enxergam.
   - **Importação do ClickUp:** se achar o mesmo cliente, ela atualiza esse registro e não cria outro.
   - **Clientes antigos:** os que estão "Novo" sem a marca seguem como hoje. Para eles, o "Onboarding feito" não exige os campos novos.
2. **Sem duplicata.** O "+ Cliente novo" e o WhatsApp procuram o nome, sem acento e sem diferença de maiúsculas, entre os clientes que existem.
   - Achou um que ainda não teve onboarding feito (por exemplo, criado pela esteira de Social ou pelo ClickUp): usa esse registro e põe a marca nele.
   - Achou um já ativo: recusa e mostra qual é.
3. **Ligação com a pasta do escritório.** A Rotina guarda o `slug` da pasta, que o escritório grava quando monta a ficha. A regra de criar o slug é a de hoje.
   - O `sincronizar-fichas-rotina.mjs` ignora clientes com a marca e clientes cuja ficha o passo novo ainda vai montar.
   - Se a pasta já existir, o passo novo só preenche o que está vazio ou `[PENDENTE]`. Nunca apaga o que alguém escreveu.
4. **Correção da equipe e releitura.**
   - Cada campo do bloco 2 tem a marca "corrigido pela equipe", e a releitura não toca nesses campos.
   - A lista "Falta" é refeita a cada leitura. Os itens já marcados como resolvidos ou respondidos ficam, pelo texto do item.
5. **A ficha espera a leitura.** Se o "Onboarding feito" for clicado antes da leitura, o escritório lê primeiro e só depois monta a ficha. Criativo e site começam só com a ficha montada, então nada sai com a leitura incompleta.
6. **As tarefas SOLICITAR CRIATIVO e SOLICITAR SITE saem de todo clique** em "Onboarding feito" daqui para frente, para clientes novos ou antigos, porque o escritório produz os dois sozinho. Pedido de site aberto à mão pelo gestor continua como hoje (fora do escopo).
7. **Dados sensíveis.**
   - O agente é instruído a não copiar esses dados.
   - A Rotina também recusa gravar uma leitura que contenha número com cara de CPF, cartão ou senha. Nesse caso ela devolve o erro e o escritório lê de novo, sem o dado.
   - O campo CNPJ que já existe no cliente continua como está.
8. **Quem cria o cartão.**
   - O gestor cria cartão só para si. O admin cria para qualquer gestor.
   - Pelo WhatsApp, o gestor é o nome dito na mensagem, procurado na Rotina. Nome não encontrado ou ambíguo: o Diretor pergunta em 1 linha. Sem nome na mensagem: o gestor é quem mandou, se for gestor.

## Decisões deixadas para quem constrói

- Como guardar as anotações e a leitura: colunas novas ou um campo JSON no cliente, desde que dê para saber se a leitura está velha em relação às anotações.
- O nome exato das ferramentas novas da Rotina.
- O visual do cartão, seguindo o estilo das abas Sites e Perfil Google.
