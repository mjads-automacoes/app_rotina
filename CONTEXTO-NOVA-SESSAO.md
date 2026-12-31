# Rotina: auditoria completa e instruções para continuar em outra sessão

Atualizado em 13/11/2026. Este arquivo é o ponto de partida de qualquer sessão nova (na nuvem ou em outro computador). Leia inteiro antes de mexer no código. Tudo aqui foi conferido contra o código nesta data; se algo divergir, o código vale.

---

## 1. Resumo em 1 minuto

- **O que é:** sistema web próprio de gestão de tráfego pago, um "mini ClickUp": clientes com ficha, tarefas, rotina diária do gestor e automações internas. O objetivo de longo prazo é parar de usar o ClickUp (hoje ele só serve de fonte para importar os clientes).
- **Tecnologia:** PHP 8.2 + SQLite (um arquivo), JavaScript puro, sem Composer, sem npm, sem framework, sem dependência externa.
- **Estado:** funciona localmente e na nuvem, com 136 testes de PHP e 1 teste de navegador passando. **Está no ar desde 13/11/2026 em `https://rotina.whatsredirect.pro`** (seção 11). A imagem Docker foi construída e testada em 13/11/2026 (seção 4). O código está no GitHub em `mjads-automacoes/app_rotina`, branch `claude/new-session-10ewul` (primeiro commit feito em 13/11/2026 a partir de um .zip da pasta do dono; a `main` do GitHub ainda está vazia).
- **Nome:** "Rotina" é provisório. Fica em um único lugar: variável `ROTINA_APP_NAME` ou `src/config.php`.
- **Login de teste:** `admin` / senha `1` (administrador) e `ana` / senha `1` (gestora). Vêm de `scripts/seed-demo.php`.
- **Projeto independente:** não compartilha código, banco, login nem domínio com o WhatsRedirect (outro projeto do mesmo dono, na pasta `Gerador de Redirect_atual`). Não misture os dois.

## 2. Regras de trabalho (valem para toda sessão)

1. **Responder sempre em português do Brasil**, em linguagem simples. O dono não é programador: ele pede mudanças por print de tela com riscos e setas. Explique o que mudou na tela, não o código.
2. **Toda mudança vai para o ar.** Desde 13/11/2026 o sistema está online em `https://rotina.whatsredirect.pro` e o dono decidiu: "toda alteração feita, você terá de publicar pra que possa ser vista na versão online". Mexer no Easypanel, na VPS, no domínio ou na infraestrutura continua exigindo pedido explícito.
3. **Commit e push a cada mudança**, no ramo `claude/new-session-10ewul`, sem esperar pedido, mas só com os testes passando. Se um teste falhar, não envie e avise.
4. **Toda mudança termina com os testes rodados** (seção 5) e, quando for visual, com o preview no ar para ele olhar. Se um teste falhar, diga que falhou.
5. **Fazer exatamente o que foi pedido.** Mudanças de tela são pontuais ("remova isso", "mude o nome para X"). Não redesenhe o resto. Quando uma remoção deixar algo sem acesso ou sem uso, avise e pergunte, não decida sozinho.
6. **Manter o padrão do código:** sem dependências novas, sem script ou estilo inline (a CSP bloqueia), todo texto do servidor entra na tela por `textContent`, toda regra de negócio nova ganha teste em `tests/`.
7. **Atualizar este arquivo** ao fim de cada sessão que mudar comportamento, decisão ou pendência.

## 3. Passo zero: levar o código para a nuvem

A sessão na nuvem só enxerga o que estiver num repositório remoto. Hoje o projeto está apenas na pasta `C:\Users\Maquina 01\Documents\Rotina`, sem commit e sem remoto. Antes da primeira sessão na nuvem, no computador do dono:

```bash
cd "C:/Users/Maquina 01/Documents/Rotina"
git add -A
git commit -m "Rotina: estado inicial (mini ClickUp, rotina do dia, automacoes, importacao)"
# criar um repositorio PRIVADO e vazio no GitHub (ex.: rotina) e entao:
git remote add origin https://github.com/<usuario>/rotina.git
git push -u origin main
```

O `.gitignore` já deixa de fora o banco (`data/`, `*.sqlite`) e `.env`. Nenhum segredo está no código. O banco **não** vai para o repositório: na nuvem os dados de exemplo são recriados pelo `seed-demo.php`.

## 4. Como rodar

### Na nuvem (Linux)

Requisitos: PHP 8.2 ou mais novo com as extensões `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl` e `curl`; Node 22 ou mais novo (o teste de navegador usa `WebSocket` e `fetch` nativos). Se faltar PHP: `apt-get install -y php-cli php-sqlite3 php-mbstring php-curl`.

```bash
export ROTINA_DATA_DIR=/tmp/rotina-dados          # banco fora da pasta do projeto
php scripts/seed-demo.php                         # cria admin/1, ana/1, 10 clientes, tarefas da semana
php -S 0.0.0.0:8200 -t public public/router.php   # abre em http://localhost:8200
```

O seed só age em banco vazio. Para recomeçar do zero, apague a pasta de `ROTINA_DATA_DIR` e rode de novo. Sem seed, o primeiro acesso abre a tela **Primeiro acesso**, que cria o administrador.

### No Windows do dono

O PHP dele (8.4) vem com SQLite desligado, por isso os comandos levam `-d extension=pdo_sqlite -d extension=sqlite3`.

```powershell
powershell -File scripts/serve.ps1     # http://127.0.0.1:8200, dados em .\data
```

O preview que ele costuma usar roda com `ROTINA_DATA_DIR=C:/Users/MAQUIN~1/AppData/Local/Temp/rotina-preview` na porta 8200. O servidor morre quando é iniciado como tarefa de fundo do Claude; inicie destacado:

```powershell
$env:ROTINA_DATA_DIR = 'C:/Users/MAQUIN~1/AppData/Local/Temp/rotina-preview'
Start-Process -WindowStyle Hidden -FilePath php -ArgumentList '-d','extension=pdo_sqlite','-d','extension=sqlite3','-S','127.0.0.1:8200','-t','public','public/router.php' -WorkingDirectory "C:\Users\Maquina 01\Documents\Rotina"
```

### Docker (testado em 13/11/2026)

`docker compose up --build` abre em `http://localhost:8200` (imagem `php:8.2-apache`, volume `/data`, porta interna 80). Na nuvem o Docker existe, mas o serviço não vem ligado: rode `dockerd &` antes.

A partida do container é `scripts/docker-entrypoint.sh`: acerta o dono do volume `/data` (sem isso, um volume vindo de fora dava erro 500 "unable to open database file") e roda `scripts/tick.php` a cada minuto, então as automações não dependem de cron no servidor. Conferido: banco vazio abre o Primeiro acesso, senha curta é recusada com `ROTINA_SENHA_MIN=8`, os dados sobrevivem a reiniciar o container e o tick roda no fuso de Fortaleza.

## 5. Testes

```bash
php tests/run.php            # 136 testes; "php tests/run.php http" roda só os arquivos com "http" no nome
node tests/browser_test.js   # ponta a ponta num navegador sem janela; SHOT=pasta salva os prints
```

- `tests/run.php` é um executor próprio (funções `t`, `eq`, `ok`, `lanca` em `tests/helpers.php`). Cada teste usa banco em memória. Os testes rodam com `ROTINA_SENHA_MIN=8` (regra de produção), definido em `helpers.php`.
- `tests/browser_test.js` sobe o próprio servidor PHP (porta 8231) com banco temporário e seed, abre o navegador por CDP (porta 9362) e percorre login, rotina, tarefas, quadro, automações, clientes, histórico, importar, os 2 temas e o celular. Falha se houver qualquer erro de JavaScript no console.
- **No Linux (nuvem):** fora do Windows o teste já abre o navegador com `--no-sandbox`. Aponte para o Chromium: `EDGE_PATH=/opt/pw-browsers/chromium-1243/chrome-linux64/chrome node tests/browser_test.js` (caminho do ambiente da nuvem em 13/11/2026; se mudar, procure em `/opt/pw-browsers`). O teste também passa `-d extension=pdo_sqlite` ao PHP; onde a extensão já vem ligada isso só gera um aviso.
- A pasta de `SHOT` precisa existir ou ser criável. Os prints são a forma de conferir o visual sem o dono.

## 6. Mapa do código

```
public/
  index.php        entrada web: sessão (cookie rotina_sid), monta Request, chama App
  router.php       roteador do servidor embutido do PHP (uso local)
  .htaccess        reescrita para o index.php no Apache
  assets/
    theme.js       aplica o tema antes de pintar (localStorage "rotina_tema")
    app.js         comum: tema, menu do celular, confirmações, cores via data-cor,
                   menu de seleção dos dias, troca Rotina/Tarefas, window.Rotina
    rotina.js      tela Rotina (modo foco)
    tarefas.js     painel Tarefas: lista, quadro, filtros, gaveta
    automacoes.js  tela Automações: lista, liga/desliga, construtor
    app.css        todo o visual (tokens dos 2 temas no topo)
src/
  bootstrap.php    carrega as classes, rotina_config(), fuso horário
  config.php       configuração única (variáveis de ambiente)
  Db.php           abre o SQLite e migra (PRAGMA user_version, hoje versão 9)
  Http.php         AcessoNegado, e(), icone(), logo_plataforma(), seletor_dias(),
                   Sessao, Request, Response, View
  App.php          rotas (páginas e API), CSRF, cabeçalhos de segurança, flash
  Nucleo.php       monta os serviços; Nucleo::sistema() é o usuário "Sistema"
  Demo.php         dados FICTÍCIOS (19 clientes, 6+ por dia útil, semana da rotina, tarefas gerais); carregar/apagar
  Auth.php         usuários, login, bloqueio por tentativas, senha
  Clientes.php     clientes, ficha, notas
  Listas.php       listas e status
  Tarefas.php      tarefas, etiquetas, checklist, comentários, atividade
  Automacoes.php   gatilhos, condições, ações, tick
  Rotina.php       rotina do dia (visão sobre as tarefas) e histórico
  Importacao.php   ClickUp: importa clientes, sincroniza comentários <-> notas; token criptografado
views/             layout.php + uma view por tela (PHP puro)
scripts/
  seed-demo.php    dados de exemplo (só em banco vazio): cria admin/1 e ana/1 e chama Demo::carregar
  demo.php         na versão online: carregar|apagar os dados fictícios (ROTINA_DEMO no Easypanel)
  docker-entrypoint.sh  partida do container: dono do volume, ROTINA_DEMO, tick a cada minuto
  tick.php         roda as automações (para o cron do servidor)
  serve.ps1        servidor local no Windows
tests/             *_test.php, helpers.php, run.php, browser_test.js
Dockerfile, docker-compose.yml, .dockerignore, .gitignore, README.md
```

Total: cerca de 6.600 linhas.

### Convenções que não podem ser quebradas

- **Erros:** `AcessoNegado` vira 403, `InvalidArgumentException` vira 422 (ou aviso na tela e volta para a página), `RuntimeException` vira 404. Qualquer outra exceção vira 500 com mensagem genérica.
- **Permissão:** todo método de serviço recebe `$actor` (o usuário). Gestor vê só os clientes dele e as tarefas em que é responsável, criador ou dono do cliente. Admin vê tudo.
- **CSRF:** todo POST exige o token, no campo `csrf` do formulário ou no cabeçalho `X-CSRF-Token` (o `chamar()` do `app.js` já envia). O token está em `body[data-csrf]`.
- **CSP:** `default-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'self'; base-uri 'self'`. Não existe script nem estilo inline. Cor que vem de dado entra por `data-cor` (o `app.js` aplica) ou pelo atributo `cor` do `el()`.
- **`el(tag, attrs, filhos)`** em `window.Rotina`: `text` vira `textContent`; atributo desconhecido vira `setAttribute`. **Não aceita `onclick`**: crie o elemento e use `addEventListener`. Os outros utilitários são `toast`, `chamar`, `dataBR`, `iniciais`.
- **Banco:** mudança de estrutura é uma nova função `vN` em `Db.php`, com `VERSAO` incrementada. Nunca edite `v1` a `v20`. (`v20`, 01/12/2026: uma vez só, todos os clientes em Alerta passam para Ativo, pedido do dono.) (`v19`, 01/12/2026: `clientes.gestor_id` aceita vazio = "Sem responsável"; refaz a tabela; uma vez só, clientes do "Brender Kenn…" ficam sem responsável.) (`v18`, 01/12/2026: `usuarios.abas`, abas que a pessoa vê; NULL = todas.) (`v17`, 30/11/2026: título da tarefa da "Rotina diária" vira "Revisar Cliente - {cliente}", como no ClickUp, só se ainda for o original "Analisar {cliente}".) (`v16`, 30/11/2026: marca Meta Ads em todos os clientes que existiam, uma vez só, sem tirar o Google.) (`v15`, 30/11/2026: `pedidos.origem` = rotina|whatsapp.) (`v14`, 30/11/2026: `agente_chaves.cifrada`, a chave guardada cifrada com AES-GCM via `Importacao::cifrar`, para a chave geral ler as dos agentes.) (`v13`, 30/11/2026: tabela `agente_chaves` com o hash sha256 da chave de cada agente do OpenClaw, uma ativa por agente.) (`v12`, 30/11/2026: tira o CHECK de `clientes.status`; as colunas do quadro ficam em `meta` chave `situacoes` [{id,nome,cor,rotina}], via `Clientes::situacoes()`; admin reordena pelos 6 pontinhos (`POST /api/situacoes/ordem`) e cria na coluna fina do fim (`POST /api/situacoes`); coluna criada entra na rotina; v4/v11 viraram tolerantes à tabela sem CHECK.) (`v11`, 30/11/2026: situação `inativo` no CHECK de `clientes`, refaz a tabela como a v4; coluna Inativo no quadro, inativo não entra na rotina.) (`v10`, 27/11/2026: `tarefas.ordem_rotina`, ordem dos clientes na Rotina escolhida arrastando pelos 6 pontinhos; `POST /api/rotina/ordem` {turno, ids} grava ordem e período.) (`v9`, 27/11/2026: campos da ficha para os agentes + tabelas `pedidos` e `pedido_eventos`.) (`v8`, 24/11/2026: `tarefas.iniciada_em`, preenchida para as antigas a partir do histórico de status.) (`v7`, 24/11/2026: `cliente_notas.excluida` para exclusão marcada.) (`v6`, 24/11/2026: coluna `clientes.entregaveis`, lista separada por vírgula, idempotente.) (`v5`, 24/11/2026: colunas `cnpj`, `cidade`, `estado` em `clientes`, idempotente.) (`v4`, 24/11/2026: situação do cliente vira `novo|ativo|alerta|churn`; "pausado" virou "alerta". Refaz a tabela `clientes` com `PRAGMA foreign_keys = OFF` ligado no `migrate()` para o DROP não apagar em cascata; testado em `db_auth_test.php`.) (`v3`, 19/11/2026: apaga o site fictício `https://exemplo.com/...` dos clientes de demonstração, pedido do dono; a carga de demonstração também não preenche mais o site.)
- **Notificações (pedido do dono em 16/11/2026):** toda notificação aparece no canto superior direito e some em 5 segundos (ou com um clique). Use `toast(msg, erro)` do `window.Rotina`; avisos do servidor (flash, erro de login/setup/importar) levam `data-notificacao="ok|erro"` e o `app.js` os converte. Na ficha em janela (iframe), a notificação sai na tela principal. Não crie faixas de aviso paradas na página. (O quadro informativo fixo da tela Automações não é notificação e continua.)
- **Ficha em janela (16/11/2026):** no modo embutido a ficha usa 2 colunas (dados | tarefas e notas), sem o nome repetido nem o link "Clientes / ficha".
- **Ficha sem botão Salvar (16/11/2026, pedido do dono):** o formulário `form[data-autosalvar]` salva sozinho via `POST /api/clientes/{id}` (JSON; 700 ms depois de parar de digitar, na hora em menus/caixas e ao sair do campo; `fetch keepalive` ao fechar a página). O status "Salvando…/✓ Salvo/Não salvo" fica no topo do cartão (não é notificação; erro vira notificação). Mudou o nome: atualiza o título da janela. **Excluir** virou ícone de lixeira ao lado do nome: na janela da Rotina fica no topo da janela (`POST /api/clientes/{id}/excluir`, confirma, fecha e recarrega a Rotina); na ficha em página cheia, ao lado do h1 (formulário para a rota de página). Excluir mantém as tarefas do cliente, sem cliente: as abertas do dia passam a aparecer no Check List (perguntado ao dono). Desde 23/11/2026 não há mais o aviso "Salva sozinha / ✓ Salvo" no topo do cartão (pedido do dono); erro ao salvar continua aparecendo como notificação.
- **Arquivos da tela:** no `layout.php` use sempre `asset('arquivo.js')` (em `Http.php`), que acrescenta `?v=` com a marca do conteúdo. A Cloudflare na frente do domínio guarda `/assets/*` por até 4 horas; sem a marca, cada mudança apareceria com CSS/JS velho.
- **API:** responde sempre `{ok: true, ...}` ou `{ok: false, message}`.
- **Modo embutido:** quando a página é pedida de dentro de um iframe (`Sec-Fetch-Dest: iframe`), o layout recebe `embutido = true`, o `body` ganha só a classe `embutido` e some o menu. É assim que a ficha abre em pop-up. Não use a classe `sem-menu` nesse caso (ela aplica a largura da tela de login).

## 7. Banco de dados (versão 2)

Arquivo `rotina.sqlite` na pasta de `ROTINA_DATA_DIR`. Chaves estrangeiras ligadas, modo WAL.

| Tabela | Para quê | Campos que importam |
|---|---|---|
| `usuarios` | equipe | `email` (guarda o **login**: e-mail ou login simples), `senha_hash`, `papel` (`admin`/`gestor`), `ativo` |
| `tentativas_login` | bloqueio | `email`, `ip`, `criado_em` |
| `clientes` | ficha | `gestor_id`, `nome`, `empresa`, `descricao`, `link`, `dias` (texto `segunda,quinta`), `turno` (`manha`/`tarde`/`fechamento`), `status` (`ativo`/`novo`/`pausado`), `contato_nome`, `contato_telefone`, `contato_email`, `plataformas`, `orcamento`, `observacoes`, `clickup_id`, `clickup_dados` (JSON) |
| `cliente_notas` | notas da ficha | `autor`, `texto`, `origem` (`manual`/`clickup`), `origem_id` |
| `listas` | listas de tarefas | 1 = "Rotina diária", 2 = "Geral" |
| `status` | colunas de cada lista | `tipo` (`aberto`/`andamento`/`fechado`), `ordem`, `cor` |
| `tarefas` | tarefas | `lista_id`, `cliente_id`, `status_id`, `titulo`, `descricao`, `prioridade` (1 Urgente a 4 Baixa), `responsavel_id`, `prazo` (AAAA-MM-DD), `turno`, `origem` (`manual`/`automacao`), `origem_chave` (única, evita duplicar), `concluida_em` |
| `etiquetas`, `tarefa_etiquetas` | etiquetas | |
| `tarefa_itens` | checklist da tarefa | `texto`, `feito`, `ordem` |
| `tarefa_atividades` | comentários e linha do tempo | `tipo` (`comentario` e eventos), `texto`, `usuario_id` (nulo = Sistema) |
| `automacoes` | regras | `gatilho`, `gatilho_config`, `condicoes`, `acoes` (JSON), `ativa`, `ultima_execucao` |
| `automacao_execucoes` | histórico e trava | `chave` única por automação |
| `meta` | interno | `ultimo_tick` |
| `configuracoes` | ajustes | `clickup_token` (criptografado) |

A versão 1 tinha `andamento`, `checklist_modelo`, `checklist_marcas` e `registros`. A versão 2 apagou essas tabelas: a rotina passou a ser feita de tarefas comuns.

**Dados que já nascem com o banco:** as 2 listas com seus status ("Geral" tem também "Em revisão") e 5 automações: *Rotina diária dos clientes*, *Checklist da manhã*, *Checklist da tarde*, *Checklist do fechamento* (todas seg a sex às 05:00) e *Tarefa atrasada ganha prioridade alta*.

## 8. Rotas

### Páginas

| Rota | O que faz |
|---|---|
| `GET/POST /setup` | cria o primeiro administrador (só com banco sem usuários) |
| `GET/POST /login`, `POST /logout` | entrar e sair |
| `GET /` | tela Rotina (com o painel Tarefas escondido dentro dela) |
| `GET /tarefas` | redireciona para `/#tarefas` |
| `GET/POST /clientes` | lista em cartões e criação |
| `GET/POST /clientes/{id}` | ficha e salvar |
| `POST /clientes/{id}/notas`, `POST /clientes/{id}/excluir` | nota e exclusão |
| `POST /clientes/{id}/tarefas`, `POST /clientes/{id}/tarefas/{tid}/excluir` | adicionar e excluir tarefa pela ficha |
| `GET /automacoes` | tela Automações |
| `GET /historico` | concluídas, com filtros `de`, `ate`, `cliente_id`, `responsavel_id` |
| `GET /integracoes`, `POST /integracoes/token`, `/integracoes/remover`, `/integracoes/executar` | ClickUp (tela "Integrações"; os antigos `/importar...` continuam funcionando, `GET /importar` redireciona) |
| `GET /conta`, `POST /conta/senha` | trocar a própria senha |
| `GET/POST /equipe`, `POST /equipe/{id}/ativo`, `POST /equipe/{id}/senha` | só admin |

### API (JSON, exige login)

| Rota | O que faz |
|---|---|
| `GET /api/meta` | listas, etiquetas, usuários, clientes, prioridades, gatilhos, hoje, usuário |
| `GET /api/rotina?data=&gestor=` | a semana da data, por dia e turno, separada em `checklist` e `clientes` |
| `POST /api/rotina/iniciar`, `/concluir`, `/reabrir` | recebem `tarefa_id` (concluir aceita `nota`) |
| `POST /api/rotina/gerar` | roda agora as automações agendadas de hoje |
| `GET/POST /api/tarefas` | listar (filtros `lista_id`, `status_id`, `cliente_id`, `responsavel_id`, `prioridade`, `etiqueta`, `busca`, `de`, `ate`, `abertas`, `concluidas`) e criar |
| `GET/POST /api/tarefas/{id}` | detalhe e edição |
| `POST /api/tarefas/{id}/status`, `/excluir`, `/comentarios`, `/itens` | mover, apagar, comentar, item de checklist |
| `POST /api/itens/{id}`, `/api/itens/{id}/excluir` | marcar e apagar item |
| `GET/POST /api/automacoes`, `POST /api/automacoes/{id}`, `/alternar`, `/executar`, `/excluir`, `GET /api/automacoes/{id}/execucoes` | automações |

## 9. Como cada parte funciona hoje

### Login e equipe

- O campo de login aceita **e-mail ou login simples** (3 a 60 caracteres: letras minúsculas, números, ponto, traço, sublinhado). É guardado em minúsculas na coluna `email`.
- **Senha mínima configurável** por `ROTINA_SENHA_MIN`. O padrão é **1**, a pedido do dono, para a fase de testes. Antes de publicar: `ROTINA_SENHA_MIN=8` e trocar as senhas.
- 5 erros seguidos do mesmo login e IP bloqueiam por 15 minutos. Mensagem genérica "Login ou senha incorretos."
- Admin cria gestores, ativa, desativa e redefine senha em Equipe. Ninguém desativa a própria conta.

### Tela Rotina (a principal)

Mostra **só o dia de hoje**. Não há abas de dias, nem filtro de turno, nem barra de progresso.

- **Topo:** título "Rotina"; ao lado, para o admin, o seletor de gestor (vê a rotina de outro); à direita, o botão de atualizar. Abaixo, a barra do dia: "Terça-feira 17/11 | 0 de 14 concluídos".
- **Formato (17/11/2026, pelo modelo enviado pelo dono):** o **cliente em foco** fica em cima, na largura toda; embaixo, lado a lado, com a mesma largura e a mesma altura, **"Clientes do dia"** (esquerda) e **"Checklist do dia"** (direita) — trocados de lugar em 27/11/2026 a pedido. **Reorganizado de novo em 27/11/2026 (pedido do dono):** o **Checklist do dia fica em cima, na largura toda**, e embaixo, lado a lado e com a mesma altura, **Clientes do dia (esquerda)** e o **cliente em foco + Tarefas do cliente (direita, um embaixo do outro)**. O checklist é **um por vez** (ajustado em 27/11 a pedido): mostra só o **item da vez** (em destaque, com o turno) e, à direita, uma **prévia apagada do seguinte** ("Depois · turno"); ao concluir, o feito **some** e o próximo entra com uma animação. **"Expandir"** (link embaixo da prévia) mostra a lista inteira com os feitos (onde dá para desfazer) e **"Recolher"** volta; o bloco termina logo abaixo do item da vez, com o **"Add +" no cabeçalho** (ao lado da contagem; o formulário dele fica numa linha só: nome | turno | Salvar | Cancelar) (`state.checklistTodos`, `.check-foco` / `.check-da-vez` / `.check-previa`). No celular vira uma coluna só.
- **Tarefas do cliente no foco (17/11/2026):** o bloco do cliente em foco tem duas colunas separadas por uma linha vertical: à esquerda o de sempre (nome, subtítulo, nota, botões); à direita **"Tarefas do cliente"**, todas as tarefas vinculadas a ele (de `GET /api/tarefas?cliente_id=`) com data e status em pílula; a tarefa em foco fica destacada e muda de status na hora. No celular a lista desce para baixo. Mostra no máximo 3 tarefas; com mais, a lista rola por dentro (altura medida em JS) e já abre rolada até a tarefa em foco. Feito em `rotina.js` (`tarefasDoCliente`) e no fim de `app.css`.
- **Aba Agentes — PARTE 1 (27/11/2026, pedido do dono, especificação em `AGENTES-ESPECIFICACAO.md` e `src/agentes-formularios.json`):** menu **Agentes**. Pedidos da equipe aos 4 agentes do escritório (Gestor de Tráfego, Criativos, Dev Sites, Social Media). `/agentes` lista (filtros agente/status/cliente, ordem: falta informação, para aprovação, ajuste, fazendo, a fazer); `/agentes/novo` monta o formulário **a partir do JSON** (`agentes.js`: cabeçalho comum + campos do tipo; obrigatórios, `required_if`, opções condicionais, "não se aplica/sem oferta", pré-preenchimento "da ficha"); `/agentes/{id}` mostra o que foi pedido, a **linha do tempo** (pedido, status, pergunta, resposta, entrega v1/v2 com arquivos/links/textos/checklist, ajuste, aprovado, cancelado, comentários) e as ações. **Decisões do dono:** cada membro **aprova as próprias solicitações** (aprovador = solicitante; admin também pode); anexos **só por link do Drive** por enquanto; WhatsApp e ClickUp **continuam em paralelo** por enquanto. Ficha ganhou a seção **"Para os agentes"**: ID da conta Meta, ID do Google Ads, WhatsApp comercial, páginas FB/IG, domínio, cores, logo (link), endereço e horário (`Clientes::CAMPOS_AGENTES`). Código: `src/Pedidos.php` (criar/listar/obter/responder/decidir/comentar e, para os agentes, `agenteStatus`/`agentePerguntar`/`agenteEntregar`), rotas em `App.php` (`/agentes...`, `GET /api/agentes/esquema`, `POST /api/pedidos`). **Próximas partes:** (2) **MCP** na Rotina para os agentes da **OpenClaw** lerem pedidos e devolverem status/pergunta/entrega (os métodos `agente*` já existem e são testados); (3) cartão de **OTM** e alertas (24 h em Para aprovação, parado em Falta informação). Aviso de prazo mínimo por tipo ainda não feito. **Agentes como personagens (27/11, pedido do dono):** no topo da aba, 4 cartões de personagem (`Pedidos::PERSONAGENS`, sem nome próprio (Max/Luna/Byte/Sofia tirados a pedido em 27/11): Tráfego 📈 azul, Criativos 🎨 rosa, Dev Sites 💻 verde-água, Social 📱 âmbar) com avatar flutuando (o selo de nível "Nv" foi tirado a pedido), frase em balão, "Disponível/Trabalhando em N", números (na fila, para aprovar, entregues) e botão "Fazer pedido" (`/agentes/novo?agente=`, já escolhe o agente). Sem o subtítulo, sem o botão "Novo pedido" e sem o quadro "Nenhum pedido ainda" (tirados a pedido em 27/11): o pedido nasce pelo "Fazer pedido" de cada personagem.
- **Tema Neon (26/11/2026, pedido do dono, "baseado nas cores e tema do GTA VI"):** terceiro tema `data-tema="neon"`: noite roxa profunda, rosa-neon `#ff3ea5`, laranja de pôr do sol `#ff8a3d` e toque de ciano; botões e menu ativo em gradiente rosa→laranja com brilho, faixa do foco rosa→laranja→ciano, logo com contorno neon, XP em ciano. Só as cores e o clima (sem logo nem nome do jogo na tela). O botão de tema **roda Escuro → Neon → Claro → Escuro** e mostra o próximo (🌴 Neon / ☀ Claro / 🌙 Escuro). Bloco "TEMA NEON" no fim de `app.css`; `theme.js` aceita `neon`.
- **Visual Premium = TEMA ESCURO (24–25/11/2026, pedido do dono, com a logo preta e verde-lima dele):** o tema escuro agora é o visual Premium: preto profundo + verde-lima `#b4c62e`, botões e item ativo do menu em gradiente lima com brilho, logo redonda com contorno lima, cartões com leve reflexo, e **gamificação** na barra do dia da Rotina: anel de progresso (% do dia), **XP do dia** (cliente concluído = 50, item do checklist = 10), frase de incentivo (Bora começar 🚀 → Aquecendo ⚡ → Em ritmo 🔥 → Quase lá 💪 → Dia completo 🏆) e "+XP" subindo ao concluir. **Desde 25/11/2026 o tema claro segue o mesmo conceito** (pedido do dono): fundo e cartões em **cinza claro** (não branco; ajustado em 25/11 a pedido) com brilho lima, mesmo verde-lima, logo preta com contorno lima, menu ativo em gradiente lima e a mesma gamificação; os tokens antigos turquesa do topo do `app.css` ficam por baixo, sobrescritos pelo bloco Premium. O seletor "Premium/Clássico" foi removido em 25/11 a pedido. CSS no bloco "VISUAL PREMIUM" no fim de `app.css` (`:root[data-tema=escuro] ...`) + `topo()` em `rotina.js` (`.gamer`). Para desfazer no código: o commit anterior ao teste é `2c42530`.
- **"OK" e tempo de execução (24/11/2026, pedido do dono):** em "Clientes do dia", cliente concluído mostra **OK** (não mais "Concluído") e, entre o nome e o status, o **tempo de execução** (⏱): do primeiro "Iniciar" (`tarefas.iniciada_em`, gravada por `Tarefas::mover`; voltar para "a fazer" zera) até a última tarefa do cliente concluída naquele dia; em andamento mostra o tempo até agora. Calculado em `Rotina::dia` (`tempo_seg`).
- **Tudo em tempo real (24/11/2026, pedido do dono):** na ficha, os blocos **Tarefas** e **Notas** (`[data-ao-vivo]`) se atualizam sem recarregar a página: o `app.js` envia o formulário por `fetch`, troca só o bloco pela versão nova e mostra o aviso como notificação (`prepararTrecho` refaz cores e calendário). Quando a ficha está na janela sobre a Rotina, cada salvamento (autosave, tarefa, nota) chama `Rotina.recarregarRotina()` na tela de trás. A Rotina busca mudanças a cada **15 s** (antes 60 s) e ao voltar para a aba. Linha de tarefa com título longo quebra o texto e o ✕ fica sempre na mesma linha.
- **Detalhes da tarefa na ficha (24/11/2026, pedido do dono):** em "Tarefas deste cliente", clicar na tarefa abre/fecha embaixo dela os detalhes: o texto escrito no + da Rotina (`descricao`, com formatação) ou "Sem detalhes", e Status, Prazo, Responsável e Lista (`[data-tarefa-abrir]` em `app.js`).
- **Editar e excluir notas (24/11/2026, pedido do dono):** cada nota da ficha escrita pelo próprio usuário (mesmo nome de autor) — ou qualquer nota, para o administrador — tem **lápis** (edita no lugar: Salvar/Cancelar) e **lixeira** (pede confirmação). Rotas `POST /clientes/{id}/notas/{nota}` e `.../excluir` (`Clientes::notaEditar/notaExcluir`). A exclusão só marca `excluida = 1`, para a sincronização com o ClickUp não trazer de volta. Editar/excluir aqui **não** muda o comentário que já está no ClickUp. A lista de notas (`[data-notas-lista]`) tem a altura limitada para a coluna da direita não passar do fim de "Dados do cliente" (mínimo 160px; calculado no `app.js`); as demais rolam por dentro, **sem barra de rolagem visível**. Na ficha em janela, a página também rola sem barra.
- **Entregáveis (24/11/2026, pedido do dono, "como etiquetas", igual ao ClickUp):** na ficha, à direita de "Plataformas" e separado por uma **linha vertical**, um menu de **uma etiqueta colorida** por cliente ("—" = nenhuma). A lista começa igual à do ClickUp do dono (Completo, Tráfego, Tráfego LP e CRM, … Bot-Disparos, com as cores) e o **administrador edita**: ⋯ em cada etiqueta (nome, cor entre 14, excluir), arrastar pelos pontinhos para reordenar, "+ Novo entregável". A lista fica na tabela `meta` (chave `entregaveis`, `Clientes::entregaveis/salvarEntregaveis`, `POST /api/entregaveis {opcoes}`); o cliente guarda o id em `clientes.entregaveis`; excluir uma etiqueta deixa sem entregável quem a tinha. Front em `public/assets/entregaveis.js` (só na ficha).
- **Ficha, Empresa e contato (24/11/2026, pedido do dono):** os campos de texto desse bloco (nome, contato, telefone, orçamento, CNPJ, cidade) **não mostram o 😊 de emojis** (atributo `data-sem-emoji`, respeitado pelo `app.js`). Os botões Google Ads / Meta Ads ficaram mais estreitos.
- **CNPJ | Cidade | Estado (24/11/2026, pedido do dono):** na ficha, o campo "Site do Cliente" foi trocado por **CNPJ** (formata sozinho enquanto digita; o servidor exige 14 números e guarda como `00.000.000/0000-00`), **Cidade** (até 80) e **Estado** (menu com as 27 UFs, `Clientes::UFS`). O site antigo (`clientes.link`) continua guardado no banco, mas sem campo na tela.
- **Clientes em Quadro (kanban) e Lista (24/11/2026, pedido do dono):** a tela Clientes não tem mais os círculos de iniciais. Por padrão mostra um **quadro com 4 colunas**: **Novo** (neutro), **Ativo** (verde), **Alerta** (amarelo), **Churn** (vermelho), com contagem; **arrastar e soltar** um cartão muda a situação na hora (`POST /api/clientes/{id}` com `status`; volta e avisa se der erro). Botões **Quadro | Lista** no topo (a escolha fica no navegador); a Lista é uma tabela com cliente, contato, situação, dias, turno, responsável e plataformas, **separada em grupos Novo (cinza), Ativo (verde), Alerta (amarelo) e Churn (vermelho)**, no estilo do ClickUp (24/11): o nome do status numa **pílula colorida** com a contagem ao lado, **espaço** entre os grupos e os clientes **recuados** embaixo, cada um com uma bolinha da cor do status (um `tbody.lista-grupo` por situação; mover no quadro também muda a linha de grupo). A busca vale para os dois. Código em `public/assets/clientes.js` (carregado só na tela Clientes) e `views/clientes.php`. **Ativo, Alerta e Churn entram na rotina automática; só Novo fica de fora** (decisão do dono em 24/11/2026; `Automacoes.php`, `c.status IN (...)`). Importação do ClickUp: ativo, novo, churn (cancelado/perdido/inativo/encerrado) e o resto vira alerta.
- **Cabeçalhos editáveis (24/11/2026, pedido do dono):** "Checklist do dia" e "Clientes do dia" perderam a barrinha colorida antes do título e ganharam **três pontinhos (⋮)** à direita com **Editar nome** (campo + ✓, Enter salva, Esc cancela) e **Mudar cor** (8 cores: turquesa, azul, verde, amarelo, laranja, vermelho, rosa, roxo; a cor tinge a faixa do cabeçalho e a contagem). Fica salvo **por usuário** na tabela `meta` (chave `cabecalhos:{id}`), sem mudar o banco: `GET /api/rotina` devolve `cabecalhos`; `POST /api/rotina/cabecalho {bloco, nome?, cor?}` (`Rotina::cabecalhos/salvarCabecalho`). O checklist rola sem mostrar a barra lateral. O bloco **"Em foco"** também tem ⋮ (canto superior direito da coluna da esquerda), **só com as cores**: a cor pinta a faixa do topo, o brilho, o selo "EM FOCO" e o cabeçalho "Tarefas do cliente" (bloco `foco` no mesmo `meta`).
- **Tema principal azul-petróleo/turquesa (24/11/2026, pelo modelo enviado pelo dono):** os tokens do topo do `app.css` passaram do roxo para turquesa (`--acento: #14d2c0` no escuro, `#0d9488` no claro) com fundos azul-petróleo; os roxos fixos (setas dos menus, bordas) também viraram turquesa. Os cabeçalhos de turno (Manhã, Tarde, Fechamento) **acompanham a cor do cabeçalho principal de cada bloco** (classe `cor-*` no cartão define `--cab-cor`; trocado em 24/11 a pedido, antes cada turno tinha cor própria). **Fundo chumbo escuro** no tema escuro (cinza grafite escuro: `--bg #141619`, `--panel #1d2024`, escurecido a pedido), mantendo o turquesa como destaque. Cliente selecionado sem a barrinha à esquerda.
- **Emojis (24/11/2026, pedido do dono, opção A = emojis do próprio aparelho):** em **todo campo de texto** (input de texto e textarea, em todas as telas, inclusive os criados por script) aparece um **😊** no canto direito quando o campo está selecionado; ele abre uma lista própria com **todos os emojis numa lista só**, rolando só na vertical e sem barra de rolagem visível; as abas (Carinhas, Gestos, Corações, Trabalho, Símbolos, Outros) pulam para cada grupo. **Não aparece no login nem na primeira configuração** (telas `body.sem-menu`), pedido do dono. e o emoji entra onde estava o cursor (dispara `input`, então o salvamento automático funciona). Clicar fora ou Esc fecha. Código no fim de `app.js` (`EMOJIS`, `emoji*`), CSS no fim de `app.css`. Os desenhos são os do aparelho (no Windows diferem um pouco do WhatsApp).
- **Cuidado ao conferir deploy (23/11/2026):** confira **só o HTML de `/login`** (que não fica em cache) até aparecer o `?v=` novo. **Nunca** busque `/assets/arquivo?v=<novo>` antes disso: a Cloudflare guarda por 4h a versão velha nesse endereço novo, e todo mundo recebe o arquivo antigo. Se acontecer, mude qualquer coisa no arquivo (ex.: um comentário) para gerar outro `?v=` e publique de novo. Para checar se um arquivo da página `/` mudou sem fazer login, compare o md5 local com o `?v=` que aparece no HTML só depois que ele estiver lá.
- **Tarefas do cliente no foco, concluir uma a uma (23/11/2026, pedido do dono):** a lista "Tarefas do cliente" mostra **só as tarefas com prazo de hoje**. Cada uma tem, à direita do status, um **botão de certo (✓)**: cinza e bloqueado enquanto o cliente em foco está "A fazer"; depois de clicar em **Iniciar**, todos ficam verdes e clicáveis; clicar conclui aquela tarefa (`POST /api/rotina/concluir`). O ✓ da própria tarefa da rotina faz o mesmo que "Concluir" (o foco passa para o próximo cliente). Tarefa concluída: ✓ verde cheio e nome riscado. Assim dá para concluir várias tarefas do cliente no mesmo dia. **Atualizado no mesmo dia:** o botão "Concluir" do foco saiu (depois de Iniciar só há os ✓). Concluir uma tarefa põe a **próxima da lista em "Em andamento"** (`/api/rotina/iniciar`), e o **cliente só fica Concluído quando todas as tarefas de hoje dele terminam**: `Rotina::dia` devolve `analise_feita=true` e mostra o cliente como "Em andamento" enquanto houver tarefa aberta do cliente no dia (e não conta no "N de M concluídos"). Cada tarefa da lista também tem um **botão de mais (+)** (ícone desenhado e centralizado num quadrado suave na cor do bloco, desde 24/11) antes do status: abre um **pop-up no meio da tela**, sem botões, para escrever os **detalhes da tarefa** (guardados na `descricao` via `POST /api/tarefas/{id}`); **clicar fora ou Esc fecha e salva**, escrito ou apagado. O detalhe aparece em letra menor embaixo do título. Em "Clientes do dia", cliente **Concluído** fica levemente grifado de verde (`.is-concluido`).
- **Menus de seleção próprios (23/11/2026, pedido do dono):** todo `<select>` simples que existe quando a página abre vira um menu próprio (`selecao()` em `app.js`, exposto em `Rotina.selecao`): botão no visual do sistema e lista própria (opção escolhida com ✓ e fundo roxo, setas/Enter/Esc no teclado, abre para cima perto do fim da tela). O `<select>` original fica escondido de vez (`display: none`, para a lista antiga do navegador nunca abrir ao clicar fora ou no rótulo) no formulário e recebe o valor e os eventos `input`/`change` (o salvamento automático continua funcionando). Selects criados depois por script (automações, "Add +" do checklist, filtros e gaveta de tarefas) também viram o menu próprio, por um `MutationObserver` no `app.js`.
- **Confirmações (23/11/2026, pedido do dono):** nenhuma tela usa mais o `window.confirm` do navegador. Todas usam o pop-up próprio `Rotina.confirmar(mensagem)` (em `app.js`, devolve uma Promise): caixa simples no meio da tela, com "Cancelar" e o botão da ação ("Excluir" em vermelho); Enter confirma, Esc/clique fora cancela. `data-confirmar` nos botões das telas usa o mesmo pop-up. Na ficha em janela (iframe), abre na tela principal.
- **Acabamento visual da Rotina (23/11/2026, pedido do dono, só aparência):** cartões com sombra e cantos maiores; o foco tem faixa roxa/azul no topo e brilho suave; títulos dos blocos com marcador colorido; contagem "N de M" em pílula; turnos do checklist com linha ao lado; itens com hover arredondado; "Clientes do dia" com cabeçalho de turno contornado, cliente em foco com barra roxa à esquerda e status em pílula. Bloco "Rotina: acabamento visual" no fim de `app.css`. Depois (mesmo dia) os cabeçalhos ganharam destaque: topo de "Checklist do dia" e "Clientes do dia" em faixa colorida que fica presa no alto ao rolar; turnos (Manhã, Tarde, Fechamento) e "Tarefas do cliente" com fundo roxo claro e barra à esquerda. O item selecionado (cliente em foco, na lista de clientes; desde 24/11 em chumbo bem escuro `#111316` no tema escuro; na lista de tarefas a seleção escura foi tirada em 23/11 a pedido) usa um tom mais escuro (`--selecionado`) para não se confundir com os cabeçalhos.
- **Calendário do prazo (23/11/2026, pedido do dono):** na ficha, o prazo da nova tarefa usa um **calendário próprio** (`[data-calendario]` em `app.js`, CSS no fim de `app.css`), em português, com atalhos Hoje / Amanhã / Sem prazo; os dias antes de hoje aparecem riscados e bloqueados (`data-min` = hoje, vindo do servidor). O servidor também recusa prazo no passado em `POST /clientes/{id}/tarefas`. O campo de Observações não tem mais texto de exemplo (pedido do dono).
- **Barra de formatação das Observações (19/11/2026, pedido do dono):** ao lado do título "OBSERVAÇÕES" na ficha, botões **#** (liga/desliga "# " na linha = título), **B** (`**negrito**`), **I** (`*itálico*`), **U** (`++sublinhado++`, novo no `texto_rico()` → `<u>`). Aparece junto com o campo de texto (some quando as observações estão no modo de leitura, volta ao clicar "Editar observações"). Código em `app.js` (`[data-formato]`).
- **Menus de seleção (19/11/2026, pedido do dono):** todo `select` e o menu "Dias da rotina" ganharam fundo levemente destacado, seta dentro de um círculo, borda roxa no hover e seta roxa virada para cima quando aberto; itens marcados do menu de dias ficam destacados. Bloco no fim de `app.css`.
- **Botões "Add +" (19/11/2026, pedido do dono):** todo botão que dizia "Adicionar" agora diz **"Add +"** (ficha: tarefas e notas; tela de tarefas: nova tarefa e item do checklist). Na ficha, a data do prazo da nova tarefa ficou estreita, em pílula (sem o rótulo "PRAZO", tirado a pedido), e o "Add +" fica à direita.
- **Barra do dia (19/11/2026, pedido do dono):** "Quinta-feira 19/11 | N de M concluídos" fica **no topo, na mesma linha do título "Rotina"** (entre o seletor de gestor e o botão de atualizar), mais estreita. No celular desce para a linha de baixo.
- **Checklist do dia (19/11/2026, pedido do dono):** sem caixa de marcar. Cada item tem **três pontinhos (⋮)** logo antes do Concluir, que abrem um menu com **Editar** e **Excluir** (menu em lista, embaixo do botão, ou para cima se não couber; Excluir pede confirmação e usa `POST /api/tarefas/{id}/excluir`; clique fora ou Esc fecha o menu). Editar troca o nome na hora ( botão com ícone de certo ou Enter salva, Esc cancela; trocado do lápis em 19/11; `POST /api/tarefas/{id}` com `titulo`) e um botão **"Concluir"** à direita (vira "✓ Concluído"; clicar de novo desfaz). No fim do bloco, **"Add +"** abre um campo com o turno (Manhã, Tarde ou Fechamento) e cria o item para hoje (lista 1, responsável = gestor da tela). O checklist agora mostra também o turno **Fechamento** (`TURNOS_CHECK` em `rotina.js`); os clientes do dia continuam só Manhã e Tarde.
- **Rotina sem rolagem da página (17/11/2026, pedido do dono):** no computador (largura > 860px e altura ≥ 600px) a tela da Rotina ocupa exatamente a altura da janela; Checklist do dia e Clientes do dia rolam por dentro. Em tela menor ou no celular, a página rola normalmente. CSS com `:has(#painelRotina:not([hidden]))` no fim de `app.css`.
- **"Checklist do dia" (embaixo, à esquerda):** as tarefas sem cliente do dia, tudo à mostra, separadas em **Manhã** e **Tarde**, com a contagem "N de M". Clicar marca ou desmarca; a caixa de marcar fica à **esquerda** do texto.
- **Cliente em foco (em cima, largura toda), formato fixo pedido pelo dono em 17/11/2026:** selo "EM FOCO", nome, status (pílula), campo **"Nova tarefa"** com botão só de ícone (avião de papel; Enter também envia) e os botões "**Ver Mais**" (à esquerda; ficha em pop-up) e "**Iniciar**" → "**Concluir**" → "Reabrir". O subtítulo **não** aparece mais aqui. "Nova tarefa" cria uma tarefa do cliente com prazo hoje (lista 2, sem turno) e ela entra na lista "Tarefas do cliente" à direita. A antiga "Nota da tarefa" (comentário na tarefa / nota ao concluir) saiu da Rotina; as notas continuam na ficha do cliente. `rotina.js` tem `state.versao` para descartar recarga que chegue depois de um clique.
- **"Clientes do dia" (embaixo, à direita):** somente **Manhã** e **Tarde**, sem prefixo de hora. Clicar num cliente coloca ele em foco.
- **Foco automático:** o primeiro cliente não concluído do dia, manhã antes da tarde. Ao concluir, o próximo entra em foco.
- **Dia vazio:** mensagem e, se for hoje, o botão "Gerar rotina de hoje".
- A tela muda na hora e confirma no servidor; se o servidor recusar, desfaz e avisa. Recarrega sozinha a cada 60 segundos.
- A nota enviada vira um **comentário da tarefa** (aparece no Histórico e na gaveta da tarefa).

### Painel Tarefas

Vive dentro da tela Rotina, escondido (`<div id="tarefas" hidden>`). **Hoje não há botão visível para chegar nele**: só pelo endereço `/#tarefas`. Dentro dele há um alternador para voltar à Rotina. Tem vista **Lista** e **Quadro** (arrastar e soltar entre colunas), filtros (busca, lista, responsável, prioridade, cliente, só abertas), tarefa rápida e uma gaveta com status, responsável, prioridade, prazo, cliente, etiquetas, descrição, checklist, comentários e linha do tempo.

### Clientes e ficha

- Lista em cartões com busca. Formulário "Novo cliente": Nome da Empresa, Nome do Contato, Dias da rotina, Turno e, para o admin, Responsável.
- Ficha: Nome da Empresa, Nome do Contato, Responsável, Telefone, E-mail, Orçamento para Anúncios, Site do Cliente, Plataformas (cartões **Google Ads** e **Meta Ads** com logo), Dias da rotina (menu de seleção múltipla), Turno, Situação (Ativo, Novo, Pausado) e Observações. Ao lado: tarefas do cliente (com campo para **adicionar** tarefa, com prazo opcional, que entra na lista Geral com o usuário como responsável, e botão **✕ para excluir** cada uma, com confirmação; rotas `POST /clientes/{id}/tarefas` e `POST /clientes/{id}/tarefas/{tid}/excluir`), notas e, se veio do ClickUp, os dados guardados da importação.
- Só cliente **ativo com dia marcado** entra na rotina automática.
- Excluir um cliente apaga junto as tarefas **em aberto** dele (A fazer, Em andamento, Em revisão…), pedido do dono em 17/11/2026; as **concluídas** ficam, sem cliente, para o histórico.
- Os botões "Abrir link" e "Ver tarefas" do topo da ficha foram removidos a pedido.

### Automações

- **Gatilhos:** horário agendado (dias e hora), status mudou, tarefa criada, prazo venceu.
- **Condições:** lista, prioridade.
- **Ações:** criar tarefa (uma, uma por cliente agendado no dia, ou uma por gestor ativo), mudar status, atribuir, definir prioridade, adicionar etiqueta, comentar, adicionar item ao checklist. Textos aceitam `{cliente}`, `{tarefa}`, `{data}`, `{gestor}`.
- **Onde rodam:** dentro do sistema. A cada requisição de usuário logado, no máximo 1 vez por minuto, ele verifica o que está na hora. Para rodar sem ninguém acessando, agendar `php scripts/tick.php` a cada minuto.
- **Proteções:** não duplicam (chave única por automação, ação, dia e alvo), profundidade máxima 3 quando uma dispara outra, só o admin cria e edita, gestor desativado não recebe tarefa.
- A rotina do dia nasce da automação *Rotina diária dos clientes*: cria "Analisar {cliente}" para cada cliente ativo agendado naquele dia, no turno do cliente, com o gestor do cliente como responsável.

### Histórico (apagado em 23/11/2026)

A tela de Histórico foi removida a pedido do dono.

### Integrações (antiga "Importar do ClickUp", renomeada em 19/11/2026)

Só fala com `api.clickup.com`. Lê (`GET`) clientes e comentários; a **única escrita** é publicar como comentário da tarefa a nota enviada na ficha (pedido do dono em 16/11/2026: "tudo que eu preencher e mandar em Notas vai para os comentários do ClickUp, e puxa o que já estiver lá"). O admin cola o API Token, que fica criptografado com AES-256-GCM (chave em `ROTINA_SECRET` ou no arquivo `chave.key` da pasta de dados) e nunca volta para a tela. Cada tarefa da lista escolhida vira um cliente; os comentários viram notas; importar de novo atualiza sem duplicar. Regras do mapeamento:

- Situação: status do ClickUp com a palavra "ativo(s)" vira `ativo`; com "novo/nova" vira `novo`; o resto vira `pausado`. Na estrutura real do dono o status é "CLIENTES ATIVOS".
- Dia: etiqueta que começa com o nome do dia; se não houver, o dia da semana do vencimento.
- Turno: etiqueta `13h` ou `tarde` vira tarde; `17h` ou `fechamento` vira fechamento; senão manhã.
- **Observações = descrição da tarefa** (pedido do dono em 16/11/2026), pedida com `include_markdown_description=true` para vir com a formatação, inteira (até 20.000 caracteres, `Clientes::OBSERVACOES_MAX`). Na ficha ela aparece formatada por `texto_rico()` (em `Http.php`: escapa tudo antes e só cria as próprias tags; links só http/https), recolhida com Expandir, e o botão "Editar observações" mostra o campo de texto. Os campos personalizados **não** vão mais para as Observações: ficam no bloco "Dados do ClickUp" (`clickup_dados`).
- **Notas <-> comentários:** nota enviada na ficha de um cliente com `clickup_id` (e token salvo) vira comentário da tarefa (`POST /task/{id}/comment`) e fica salva aqui com `origem = clickup` e o id do comentário, para não duplicar ao puxar. Se o ClickUp falhar, a nota fica só aqui e a notificação avisa. Ao abrir a ficha, os comentários novos são puxados (no máximo 1 vez por minuto por cliente, `meta.clickup_sinc_{id}`; erro nunca quebra a página), convertidos das partes ricas do ClickUp para markdown (título, negrito, itálico, listas, links). Notas aceitam até 20.000 caracteres (`Clientes::NOTA_MAX`). O comentário sai no ClickUp com o nome do dono do token, sem assinatura de quem escreveu.
- **Subtítulo na Rotina** (`clientes.descricao`): **removido da ficha em 23/11/2026** a pedido do dono (já não aparecia na Rotina desde 17/11). A coluna continua no banco, sem uso na tela; salvar a ficha não mexe nela. A importação não preenche esse campo.

**Só foi validado com um transporte simulado nos testes. Nunca rodou contra o ClickUp de verdade.**

### Visual

Tema escuro (padrão) e claro, com botão no menu; segue o sistema na primeira visita e lembra a escolha. Funciona no celular (menu vira gaveta, sem rolagem horizontal). Os tokens de cor ficam no topo do `app.css`. Menu lateral: **Trabalho** (Rotina, Clientes) e **Sistema** (Automações, **Integrações** com ícone de elo de corrente e, para o admin, Equipe). O **Histórico** saiu do menu em 19/11/2026 e foi **apagado de vez em 23/11/2026** a pedido do dono (rota, tela `views/historico.php` e `Rotina::historico` removidos; `/historico` dá 404). As tarefas concluídas continuam no banco.

## 10. Histórico do que foi feito (em ordem)

1. A "Rotina de gestores" nasceu como módulo dentro do WhatsRedirect. Virou projeto independente nesta pasta e foi removida de lá.
2. Primeira versão: rotina com tabelas próprias (andamento, checklist, registros).
3. Segunda versão (migração v2): virou mini ClickUp. Tarefas com listas, status, prioridade, etiquetas, checklist, comentários; automações internas; ficha completa do cliente; importação do ClickUp; temas claro e escuro; Docker.
4. Ficha do cliente refeita: nomes dos campos, cartões de plataforma só com Google e Meta, menu de seleção dos dias.
5. Removidos os botões "Abrir link" e "Ver tarefas" da ficha. Removida a aba **Tarefas** do menu: as tarefas foram para dentro da tela Rotina.
6. O alternador "Rotina do dia | Tarefas" foi para o lado do título e depois **removido**, junto com o texto de progresso ("0 de 2 clientes concluídos"). O seletor de gestor foi para o lado do título.
7. Organização visual da Rotina melhorada (blocos de acabamento no fim do `app.css`).
8. "Concluir" só aparece depois de "Iniciar".
9. "Abrir cliente" passou a abrir a ficha em pop-up (iframe em modo embutido). Botões renomeados: "Abrir cliente" virou "Ver Informações"; "Concluir análise" virou "Concluir".
10. "Clientes do dia": só Manhã e Tarde, sem "08h/13h/17h", sem Fechamento.
11. Nota: passou a poder ser enviada sem concluir; botão só com ícone; rótulo "Nota da Tarefa".
12. Removidas as abas dos dias da semana: a Rotina mostra só hoje.
13. Checklist: título "Check List do Dia", tudo à mostra, separado em Manhã e Tarde. Removidos os botões de filtro de turno.
14. Login trocado para `admin` / `1`: o campo passou a aceitar login simples e a senha mínima virou configurável (padrão 1).

## 10b. PROJETO EM ANDAMENTO (02/12/2026): esteiras Designer/Video Maker e nova Rotina do gestor

Origem: mapa mental do dono (MindMeister 4128763064, lido via `app/api/maps/content.json` com Playwright). Fluxo:
formulário do cliente → Comercial (vai ao ClickUp) → contrato assinado → Onboarding (1ª reunião) → **Onboarding feito** →
cliente entra na rotina do gestor com dados e entregáveis → **a depender do entregável** (todos têm Tráfego):
- todos: tarefas 1. Resolver acessos 2. Preparar kickoff 3. Solicitar criativo 4. Criar task padrão "Analisar cliente";
- "Completo" ou contém "LP": + 5. Solicitar site;
- "Completo" ou contém "Social Media": entra na **Esteira de Social Media** (cliente novo começa em Re-Branding, que some após a 1ª conclusão);
- contém "Video Maker": entra na **Esteira de Video Maker** e o Agente Diretor manda mensagem (template a definir) no grupo de Video Maker;
- concluído → gestor: cliente ganha dia e turno na rotina dele; Designer: ganha um dia na rotina do designer;
  Video Maker: ganha um dia na agenda; ao concluir a gravação e anexar o link na esteira, ganha próxima data 30 dias depois
  (horário a definir) e lembretes no grupo faltando 15, 10 e 5 dias.

Respostas do dono (02/12/2026):
- Designer e Video Maker são **pessoas com login** (conta na Equipe, abas liberadas por pessoa).
- As tarefas do onboarding nascem num **botão "Onboarding feito"** na ficha (mudar situação não cria nada).
- Avisos do grupo do Video Maker saem **pelo OpenClaw da chave geral do Escritório** (fila de avisos lida pelo MCP; template depois).
- Na rotina do gestor, a coluna/tarefa de criativo **abre a ficha de pedido** (mesmo formulário da aba Agentes, já preenchido com a ficha)
  e envia ao agente responsável: **Criativo → agente "criativos"; Site → "dev_sites"**.
- Esteira de Social Media: colunas **Re-Branding → A fazer → Feito → Alteração → Aprovado** (Re-Branding some após a 1ª conclusão);
  cliente aparece **1 dia por semana** na rotina do designer (dia mais vazio).
- Esteira de Video Maker: **A agendar → Gravação marcada → Gravado (link do material) → Em edição → Entregue**, colunas **totalmente editáveis**;
  ao marcar Gravado com link, próxima gravação em 30 dias.
- Nova Rotina do gestor **igual ao ClickUp, otimizada**: Kanban/Lista com as fases do cliente (no ClickUp: cliente novo, clientes ativos,
  clientes sem resposta, clientes em churn, kickoff pendente, resolver acessos, alinhamento mensal, cliente encerrado) e as tarefas
  (a fazer, em execução, aguardando cliente, complete) + checklist 08h/13h/17h ("rotina gestor"). Campos da lista Rotina no ClickUp:
  Plataforma, Gravação Videomaker (Tem/Nosso, Tem/Terceirizado, Não tem), Alinhamento (Feita/Agendada/Não feita), Otimização
  (Feita/Aguardando/Não feita/Analisar), Site, Domínio de site, Traqueamento do site, Investimento, Observação, botão "Reset Semanal".
- Entrega **por partes, cada uma no ar**: 1) nova Rotina do gestor + botão Onboarding feito com as tarefas automáticas;
  2) aba Designer (Esteira SM); 3) aba Video Maker com lembretes; 4) avisos pelo OpenClaw.

Feito (02/12/2026), Parte 1A: **botão "✓ Onboarding feito"** na ficha (`src/Onboarding.php`, `POST /clientes/{id}/onboarding`,
`Nucleo::$onboarding`). Cria para o gestor, hoje, no turno do cliente, prioridade alta, origem `onboarding`, `origem_chave onb:{cliente}:{chave}`:
RESOLVER ACESSOS, PREPARAR KICKOFF, SOLICITAR CRIATIVO, ANALISAR CLIENTE (+ SOLICITAR SITE se "Completo" ou com "LP"),
com o nome do cliente em maiúsculas. Guarda `meta onboarding:{id}` (feito_em, entregavel, esteira_social, esteira_video, concluido_em).
`Tarefas::mover` → `Onboarding::aoConcluirTarefa`: concluída a última, o cliente ganha o dia mais vazio do gestor (`Clientes::diaMaisVazio`)
se não tinha e sai de Novo para Ativo. Na Rotina, as tarefas SOLICITAR CRIATIVO/SITE têm "Abrir ficha" → `/agentes/novo?agente=criativos|dev_sites&cliente=`.
Parte 1B (02/12/2026): "Clientes do dia" mostra o cliente **uma vez por turno** (`Rotina::dia`, `$posCliente`): a principal é a
"Revisar Cliente" (se houver), as outras viram `outras` → selo "+N tarefas"; o progresso continua contando todas.
Parte 1C (02/12/2026): **"Rotina do dia | Quadro e Lista"** no topo da Rotina (antes o painel de Tarefas só abria por `/#tarefas`).
O Quadro e Lista abre já filtrado pelo gestor da Rotina (`rotinaGestor` ou `data-eu`) e em Quadro; com "Todas as listas" o quadro junta
as listas numa coluna por nome de status (A fazer, Em andamento, Aguardando cliente, Em revisão, Concluído); soltar o cartão usa o
status de mesmo nome da lista da tarefa. v23: status **"Aguardando cliente"** (tipo andamento) antes do Concluído em cada lista.
Filtros do painel numa linha só. As fases do cliente (Novo, Ativo, Churn, Desligado...) continuam na aba Clientes (Quadro/Lista).

Parte 2 (02/12/2026): **aba Designer = Esteira de Social Media** (`src/Esteira.php`, tabela `esteira` v24 com tipo social|video,
cliente, coluna, responsavel, dia, rebranding, link, observacao, proxima_data, aprovado_em; `views/esteira.php`, `public/assets/esteira.js`,
`GET/POST /api/esteira/{social|video}[/{id}[/mover|/excluir]|/puxar|/adicionar]`). Aba `designer` em `Auth::ABAS` (fora do padrão do gestor).
Responsáveis = pessoas ativas com a aba Designer (admin só se tiver abas escolhidas); entra com a pessoa menos ocupada e o dia mais vazio dela.
Onboarding feito com "Completo"/"Social" → cartão em **Re-Branding**; Aprovado tira o Re-Branding (`aprovado_em`); `Esteira::novoCiclo`
(roda a cada requisição, junto do tick) volta o aprovado para "A fazer" no dia do cliente da semana seguinte. Admin: "Puxar N cliente(s)
pelos entregáveis" (clientes que já existem entram em "A fazer"), trocar responsável, tirar da esteira. Designer vê e mexe só nos dele
(quem tem a aba Clientes vê todos). Tela: faixa "Hoje" + quadro arrastável + gaveta (responsável, dia, link, observação).
Partes 3 e 4 (02/12/2026): **aba Video Maker** (`/video-maker`, aba `video_maker`, mesma tela/JS da esteira com tipo video).
Colunas **editáveis** pelo admin ("Editar colunas": nome, cor, ordem, nova, excluir só vazia; `Esteira::salvarColunas`,
`POST /api/esteira/video/colunas`, `meta esteira_colunas:video`); o id `gravado` mantém a regra mesmo renomeado: mover para lá
**exige o link** e marca `proxima_data` = hoje + 30 dias (editável na gaveta, "Próxima gravação"). `Esteira::lembretes` (a cada
requisição): faltando 15, 10 e 5 dias cria um aviso (uma vez cada; chave `lembrete:{cartao}:{data}:{N}`) e, aos 15, o cartão que
estava na última coluna volta para a primeira. Onboarding com "Video Maker" → cartão + aviso de entrada (só cliente novo; "Puxar
pelos entregáveis" não avisa). **Avisos** (v25 `avisos`: chave única, grupo, cliente, texto, enviado_em): o OpenClaw da chave geral
lê com a ferramenta MCP **`listar_avisos`** e marca com **`marcar_aviso_enviado`** (só a chave do Escritório). Textos provisórios
(o "template a definir" do mapa). Na aba Video Maker o admin vê a lista "Avisos para o grupo do Video Maker".

Fechamento (02/12/2026): textos dos avisos **editáveis** pelo admin na aba Video Maker (`Esteira::modelos/salvarModelos`,
`meta aviso_modelos`, `POST /api/esteira/video/modelos`; {cliente} {dia} / {cliente} {dias} {data}). **Acompanhamento** na ficha
(campos da lista Rotina do ClickUp; v26 colunas `acomp_*`: alinhamento, otimizacao, gravacao, site, dominio, traqueamento;
`Clientes::ACOMPANHAMENTO`, `salvarAcompanhamento`, `POST /api/clientes/{id}/acompanhamento`, salva na hora via ficha-plataformas.js).
O "Reset Semanal" do ClickUp virou automático: `Clientes::resetAcompanhamento` (a cada requisição) põe Otimização em "Não feita"
toda segunda e Alinhamento todo dia 1 (só nos clientes que já têm valor; uma vez por semana/mês, `meta reset_*`).
Ainda fora do sistema: configurar o OpenClaw para chamar `listar_avisos` de tempos em tempos e mandar no grupo.
Quadro de tarefas mais "cara de ClickUp" (02/12/2026): sem o título "Tarefas" e sem "Rotina do dia | Quadro e Lista" no painel
(volta ao Dia pelo menu Rotina ou pelo botão "Dia" no topo da Rotina); **"+ Adicionar tarefa" no rodapé de cada coluna**
(`adicionarNaColuna` em tarefas.js: cria na lista da coluna com o responsável/cliente do filtro e prazo hoje, e move para aquele status);
o botão "Nova tarefa" do topo só aparece na Lista. **Checklist do dia** numa coluna fixa à esquerda do Quadro (`checklistDoDia` em tarefas.js; dados de `/api/rotina` do gestor do filtro, por turno, caixinha conclui/reabre via `/api/rotina/concluir|reabrir`, contador e barra); os itens de checklist (sem cliente, com turno) saem das colunas do quadro.

Reorganização por área (02/12/2026, pedido do dono: "uma aba para cada situação"): **Rotina abre direto no Quadro** estilo ClickUp
(o painel `#tarefas`; a tela antiga do dia ficou só em `/#dia`, sem botão; app.js decide pelo hash). **Aba Esteira** única
(`/esteira?tipo=social|video`; `/designer` e `/video-maker` redirecionam) com sub-abas Social Media | Video Maker conforme as abas
liberadas (`designer` = "Esteira · Social Media", `video_maker` = "Esteira · Video Maker"); `abaDoCaminho` → 'esteira', liberada se tiver
uma das duas; o menu mostra "Esteira" se tiver alguma. **Aba Onboarding** (`/onboarding`, aba `onboarding`,
`views/onboarding.php`, `onboarding.js`): **Agendar Onboarding → Agendado → Feito**. Agendar = clientes "Novo" sem data; Agendado =
com a data/hora da 1ª reunião (`meta onb_agenda:{id}`, `Onboarding::agendar`, `POST /api/onboarding/{id}/agendar`, vazio tira);
Feito = `Onboarding::concluir` (`POST /api/onboarding/{id}/feito`), mostra os últimos 30 dias com "x/y tarefas" ou "✓ Na rotina".
Arrastar: para Agendado pede a data, para Feito confirma, de volta para Agendar tira a data. Gestor vê só os clientes dele.
Quadro da Rotina (02/12/2026): "Quadro | Lista" saiu do topo (botões ficam escondidos; a Lista não tem mais acesso pela tela) e no lugar
entrou a **gamificação do dia** (`#rotinaDias`, desenhada pelo rotina.js: anel, "x de y concluídos", XP, frase; atualiza quando o
checklist do quadro muda — evento `rotina-atualizar` — e segue o responsável do filtro). **Colunas iguais às da Rotina do ClickUp**
(v27, `Listas::PIPELINE_CLICKUP`, 18 colunas na mesma ordem, aplicadas a TODAS as listas: "Em andamento"→"Em execução",
"Em revisão"→"Rever task - criativo"); só "A fazer" é tipo aberto (onde a tarefa nasce) e só "Concluído" é fechado;
`Tarefas::moverPorTipo('andamento')` prefere "Em execução". **Editáveis** pelo admin no botão "Editar colunas" do quadro
(`Listas::salvarPipeline`, `POST /api/listas/colunas`: nome, cor, tipo, ordem, nova, excluir só sem tarefas; vale para todas as listas).
O quadro junta as listas pela ordem das colunas. v28: `status.so_com_tarefas` — coluna que só aparece no Quadro quando tem tarefa (no filtro atual); já ligada em "Kickoff pendente" e "Resolver acessos"; o admin liga/desliga no editor ("Só aparece com tarefas"). Visual do Quadro: checklist com 340px (blocos por turno com "x/y", barra e "% feito"), colunas com 272px e título em CAIXA ALTA, cartões padronizados (`cartaoQuadro`: 112px, título em até 2 linhas, cliente só se não estiver no título + etiquetas numa linha, rodapé com prioridade/prazo/checklist/avatar; a etiqueta "atrasada" não repete; borda vermelha à esquerda quando atrasada). Filtros "Todas as listas", "Prioridade" e "Cliente" escondidos por CSS (os selects continuam no HTML, vazios = todos); ficam busca, responsável e "Só abertas". O filtro de responsável não tem mais a opção vazia "Responsável". Checklist do dia: sem caixinha; cada linha = texto | linha divisória vertical | botão redondo de "certo" (`.qc-certo`, verde quando feito, clica de novo para desmarcar). Cartão do Quadro: avatar do responsável no começo do rodapé e botão redondo de concluir no canto direito (`.cq-certo`, `data-concluir` → `alternarFeita`); a etiqueta com "atrasad" no nome (ex.: "🚨 Atrasada!") não aparece no cartão. Barras de rolagem da tela da Rotina escondidas (`html:has(#rotina)`, `#rotina *`); Shift + rolar desliza o quadro para o lado. "Só abertas" escondido (sempre marcado). Instruções para colar no OpenClaw (Escritório + 4 agentes, só ações que acrescentam; não mexem em chaves, clientes, rotina, automações): `docs/openclaw-instrucoes.md`. Em 02/12 a Rotina tinha 0 pedidos e as chaves dos 4 agentes nunca tinham sido usadas (só a do Escritório).
Esteira de Social Media igual ao "Kanban · Social Media" do ClickUp (view 8chngp6-16571, lista "Solicitações ao Escritório", campo
"Etapa social", faixas por "Dia do social"; cada cartão lá = post da semana de um cliente): v29 trocou as colunas para **A produzir →
Em produção → Falta dado → Aprovação do designer (no ClickUp "Aprovação Pablo") → Com o cliente → Ajuste → Agendado → Publicado → Cancelado**
(cartões antigos mapeados: rebranding/a_fazer→a_produzir, feito→aprovacao, alteracao→ajuste, aprovado→publicado). Re-Branding virou só
selo (cliente novo) até o 1º "Publicado"; `novoCiclo` volta o publicado da semana passada para a 1ª coluna no dia do cliente (e limpa o link).
Colunas do Social Media também editáveis. Tela: **só os clientes do dia** (botões Seg–Sex com contagem, começa em hoje; `desenharDoDia`). MCP do agente de Social Media (e do Escritório): `listar_posts_do_dia` (dia, padrão hoje; com a ficha), `comecar_post` (→ Em produção), `post_falta_dado` (→ Falta dado, anota), `entregar_post` (link https + legenda → Aprovação do designer); só nas etapas A produzir/Em produção/Falta dado/Ajuste (`Esteira::paraAgente`, `Esteira::agente`). Instruções refeitas em `docs/openclaw-instrucoes.md`. Integrações › OpenClaw › Agentes: cada agente tem **"Copiar chave"** (busca em `GET /integracoes/agentes/{agente}/ver`, só admin, `Mcp::lerChave`, e copia) e **"Trocar chave"/"Gerar chave"** (`POST /integracoes/agentes/{agente}/chave`).
Níveis de acesso criados pelo dono (pedido 02/12/2026, v30 `usuarios.nivel`): em Equipe › Adicionar pessoa, "Nível de acesso" tem **"+ Criar novo nível…"** (nome + abas; JS em app.js `[data-nivel-escolha]`). Os níveis ficam em `meta.niveis` (`[{id,nome,abas}]`, `Auth::niveis/criarNivel/definirNivel/nomeNivel`) e aparecem como opção `n:<id>` na criação e no Editar. Por baixo a pessoa é "gestor" e recebe as abas do nível; trocar de nível aplica as abas do nível novo; voltar para Gestor/Administrador limpa o nível. O cartão mostra o nome do nível. Abaixo dos cartões, "Níveis de acesso criados" lista cada nível (pessoas e abas) para renomear ou apagar (`POST /equipe/niveis/{id}`, `acao=excluir`; `Auth::renomearNivel/excluirNivel`); ao apagar, quem estava nele vira Gestor e mantém as abas.
Clientes do dia no Quadro (pedido do dono 02/12/2026): os clientes de cada dia entram na coluna **"A fazer"** do gestor do cliente como **"❗REVISAR CLIENTE - {cliente}"** (automação "Rotina diária dos clientes", ação "uma para cada cliente do dia"). v31 trocou o título nas automações desse tipo e nas tarefas de revisar cliente ainda abertas. `Automacoes::jaTemNoDia`: se duas automações (a geral e a cópia de uma conta) criarem a mesma tarefa no mesmo dia para o mesmo cliente, só a primeira vale. Os regex de "revisar cliente" (Rotina.php, Importacao.php) aceitam o ❗ no começo. v32 (uma vez): os clientes atuais na rotina sem dia ganharam o dia mais vazio do gestor (`distribuirDiasQueFaltam`); "Novo" e sem responsável ficaram de fora. Detalhe do pedido (Agentes › PED-…): classe `pedido-detalhe` (linha do tempo | o que foi pedido, lado a lado; uma coluna abaixo de 900px) — antes herdava a grade estreita do formulário (`pedido-grade`). Checklist duplicado (ex.: Erick): a automação geral (dono_id NULL) e a cópia na conta do gestor criavam as duas. `jaTemNoDia` agora também vale para "uma para cada gestor" (mesmo gestor, dia, turno e título, sem cliente). v33 apagou as tarefas de automação repetidas ainda abertas (se uma do grupo já estava concluída, saem as abertas; senão fica a mais antiga). As cópias continuam existindo em Automações (não foram apagadas). Agentes: cartões com subgrid (mesma altura e partes alinhadas; fallback flex); filtros do histórico tirados (ficam as abas; vindo filtrado pelo número do cartão aparece "ver de todos os agentes"). Rotina: o filtro de pessoas (e o seletor do topo) só mostra quem tem a aba Rotina (`/api/meta` usuarios[].rotina). Aba Agentes virou o **organizador de demandas por setor** (pedido do dono 09/12/2026, `Pedidos::organizador`, `Pedidos::COLUNAS`, views/agentes.php): setores no topo (Todos + 4 agentes, `?setor=`); resumo (Precisa de você = falta informação + aprovação, Atrasados, Na fila ou fazendo, Entregues em 30 dias) e "Fazer pedido" do setor; busca, "Só atrasados", "Só urgentes", "Pedido por" (`select[data-enviar-ao-mudar]` em app.js). Todos = tabela com uma linha por setor; setor = quadro Na fila | Com o agente (fazendo+ajuste) | Falta informação | Para aprovação | Entregues (30 dias), atrasados primeiro, 8 cartões + "Ver mais". Aprovar e Pedir ajuste no cartão (só admin ou o aprovador) com `volta` (só /agentes…). `?ver=entregues|cancelados` = lista completa. Links antigos `?agente=` viram o setor. Os cartões-personagem antigos e o histórico por abas saíram (CSS `.agente-card` ficou sem uso na aba).

## 11. Pendências e pontos de atenção

### Perguntas feitas ao dono, ainda sem resposta

1. **Onde ficam as Tarefas?** Sem o alternador, o painel só abre por `/#tarefas`. Opções oferecidas: colocar as tarefas em outro ponto da tela Rotina (por exemplo um bloco abaixo do checklist) ou tirar de vez.
2. **Turno "Fechamento":** a Rotina não mostra mais, mas ele continua existindo na ficha, no formulário de novo cliente, no banco, no construtor de automações e na automação *Checklist do fechamento*. Oferecido: tirar dos formulários e passar o que existe para Tarde.
3. **Rótulos com hora** ("08h · Manhã", "13h · Tarde") continuam na ficha, no novo cliente, na gaveta de tarefas e no construtor de automações. Oferecido: trocar para "Manhã" e "Tarde".
4. **Ficha em pop-up:** o link "Clientes / ficha" e o botão Excluir navegam dentro do pop-up para a lista de clientes. Oferecido: esconder os dois no modo embutido.

### Inconsistências reais encontradas na auditoria

- **Tarefas de fechamento invisíveis que acumulam.** A automação *Checklist do fechamento* cria todo dia 2 tarefas por gestor, e clientes com turno fechamento geram "Analisar {cliente}". Nada disso aparece na Rotina. Ficam abertas, vencem e a automação de atraso marca como "atrasada" com prioridade alta. Depende da resposta à pergunta 2; enquanto isso, dá para desligar essa automação na tela Automações.
- **Tarefas de outros dias somem da Rotina.** O que não foi concluído ontem não aparece hoje (continua no painel Tarefas e fica "atrasada").
- **Notas enviadas listadas abaixo do campo só existem na memória da página.** Somem ao recarregar. Continuam salvas como comentário da tarefa.
- **Sobras no código, sem efeito:** em `rotina.js`, os tratadores de `.ir-turno` e `.turno`, as referências a `rotinaProgressoTexto`, `rotinaBarra` e `rotinaBarraWrap`, e a variável `datas` em `escolherInicio`; no `app.css`, estilos de `.abas`, `.aba`, `.turnos`, `.turno`; em `Rotina.php` e na API, a semana inteira ainda é calculada e enviada, embora a tela use só hoje.
- **Colunas guardadas mas sem campo na tela:** `clientes.empresa`, `clientes.link` (o antigo "Site do Cliente", trocado por CNPJ/Cidade/Estado em 24/11/2026) e `clientes.descricao` (o antigo "Subtítulo na Rotina", removido da ficha em 23/11/2026).
- **Plataformas:** o serviço aceita google, meta, tiktok, linkedin e outros; a ficha só mostra Google e Meta. Salvar a ficha de um cliente que tinha outra plataforma apaga essa marcação.
- **Logo do Meta** é um desenho simples, não a marca oficial.
- **`data/.gitkeep`** é citado no `.gitignore` mas não existe (sem impacto: a pasta é criada ao abrir o banco).

### Antes de qualquer publicação (quando o dono pedir)

- `ROTINA_SENHA_MIN=8`, trocar as senhas `1`, `ROTINA_COOKIE_SECURE=1`, definir `ROTINA_SECRET`.
- Conferir o bloqueio de login atrás de proxy: ele usa o IP da conexão; o Dockerfile liga o `mod_remoteip` para faixas privadas.
- Backup do `rotina.sqlite` (o tick já roda sozinho dentro do container).
- Testar a importação com um token real do ClickUp.
- Projeto **separado** no Easypanel, com volume em `/data` e domínio próprio. O roteiro está no `README.md`.

### Ideias anotadas, não pedidas

Tarefas recorrentes por cliente, subtarefas, anexos, visão de calendário, carga por gestor, checklist editável pelo gestor, notificações, recuperação de senha por e-mail.

### Preview na VPS (pedido em 13/11/2026)

**No ar desde 13/11/2026 em `https://rotina.whatsredirect.pro`** (subdomínio provisório do WhatsRedirect, a pedido do dono, até ele ter domínio próprio; registro A `rotina` → `217.196.60.39`, passando pela Cloudflare). Também responde no endereço provisório do Easypanel `rotina-app.wgt1ud.easypanel.host`. Easypanel: projeto `rotina`, serviço App `app`, origem GitHub `mjads-automacoes/app_rotina` ramo `claude/new-session-10ewul`, build Dockerfile, volume `dados` em `/data`, variáveis `ROTINA_SENHA_MIN=8`, `ROTINA_COOKIE_SECURE=1`, `ROTINA_TIMEZONE=America/Fortaleza`, porta 80. Banco começou vazio (sem seed): o dono cria o administrador no Primeiro acesso. O dono fez tudo no painel guiado por prints: a sessão na nuvem **não alcança a VPS** (IP bloqueado; o painel fica na porta 3000, que o proxy não atravessa). **Atualização automática (16/11/2026):** o dono ligou um webhook no GitHub (evento push) apontando para o Gatilho de Implantação do serviço (endereço secreto); todo push no repositório implanta sozinho em 1 a 3 minutos. Para conferir de fora se a versão nova chegou, compare um arquivo público (ex.: `/assets/app.css` ou `/assets/rotina.js`) com o do ramo. O painel do Easypanel também abre em `https://wgt1ud.easypanel.host` (login aceito com o e-mail em minúsculas), mas as chamadas de API daqui deram 401 por causa de uma chave salva nos Network secrets da sessão para esse host; o dono preferiu o webhook. Ele colou o login e a senha do Easypanel no chat e foi orientado a trocar a senha. **Nunca grave credenciais em arquivo.**

**Dados fictícios online (pedido em 13/11/2026, opção B):** o dono quis os dados de teste na versão online para treinar. Feito pela variável `ROTINA_DEMO` no Easypanel (Ambiente): `carregar` cria os 19 clientes fictícios (pelo menos 6 por dia útil, pedido do dono) e a semana da rotina ligados ao primeiro administrador ativo (sem a Ana, sem senhas `1`), uma vez só; `apagar` remove só o que a carga criou (clientes fictícios, todas as tarefas deles, inclusive as que a rotina gerar depois, as tarefas criadas na carga e a automação de exemplo) e mantém o que for real. Roda na partida do container (precisa Implantar). O registro do que é fictício fica em `meta.demo`. Testado em `tests/demo_test.php` e no Docker.

## 12. Fora deste projeto (não tratar aqui)

O dono tem pendências no WhatsRedirect (outra pasta, outro repositório): um erro de conta MCC do Google Ads aguardando decisão dele, alterações locais aguardando "pode publicar", e um lembrete para trocar a senha do Easypanel que foi colada num chat. Nada disso pertence ao Rotina. Se ele tocar nesses assuntos numa sessão do Rotina, avise que é outro projeto.

## 13. Roteiro da primeira sessão na nuvem

1. Ler este arquivo e o `README.md`.
2. Conferir o ambiente: `php -v`, `php -m | grep -i sqlite`, `node -v`.
3. Rodar `php tests/run.php`. Tem de dar **90 de 90**.
4. Rodar o teste de navegador (com `EDGE_PATH` apontando para um Chromium). Se não houver navegador no ambiente, diga isso ao dono em vez de pular em silêncio.
5. Subir o preview (seção 4) e entrar com `admin` / `1`.
6. Perguntar ao dono o que ele quer mudar. Se ele não trouxer nada, apresentar as 4 perguntas da seção 11.
7. A cada mudança: código, teste novo ou ajustado, os dois conjuntos de teste, preview, explicação simples, commit e push (vai para o ar).
8. No fim, atualizar este arquivo.

- 30/11/2026: botão no topo do menu lateral recolhe o menu (só ícones, 72px), lembrado no navegador (`localStorage rotina_menu`, aplicado em `theme.js`); no celular não aparece. Nova tarefa do foco fica no fim do bloco; sem linha acima de Ver Mais/Iniciar; botão Atualizar da Rotina removido.

- 30/11/2026 — **Agentes parte 2 (MCP para o OpenClaw) feita.** O OpenClaw roda na nuvem dele; a Rotina expõe `POST /mcp` (JSON-RPC 2.0 por HTTP, resposta JSON, protocolos 2025-06-18/2025-03-26/2024-11-05, lote aceito, notificação = 202, GET = 405). Autenticação: `Authorization: Bearer rtn_…` (uma chave por agente, gerada pelo admin em Integrações › OpenClaw, aparece uma vez só; banco guarda só o hash; trocar/revogar corta o acesso). Ferramentas (`src/Mcp.php`): `listar_pedidos`, `ler_pedido` (campos, linha do tempo e ficha "Para os agentes"), `comecar_pedido`, `perguntar`, `entregar` (vai para "Para aprovação"). O agente só vê os pedidos dele. `.htaccess` + `index.php` repassam o Authorization pelo Apache. Falta: conferir com o dono a conexão real no OpenClaw e a parte 3 (cartão de aprovação OTM, alertas, prazo mínimo por tipo).
- 30/11/2026 — **Chave geral do Escritório** (`Mcp::ESCRITORIO`, primeira linha em Integrações › OpenClaw): vê e mexe nos pedidos de todos os agentes (`listar_pedidos` aceita `agente`; na linha do tempo aparece "Criativos (pelo Escritório)") e tem as ferramentas `listar_chaves` (com a chave por extenso), `gerar_chave` e `revogar_chave` para os agentes. A própria chave geral só é gerada/trocada/revogada pelo admin na tela. Chaves geradas antes da v14 não dá para ler (não foram guardadas cifradas): troque para poder ler.
- 30/11/2026 — Integrações em blocos (ClickUp | OpenClaw lado a lado, passos numerados). Só a chave geral tem botões (Gerar/Trocar/Revogar); os agentes mostram só **Ativo**/**Desligado**. Gerar a chave geral cria e vincula sozinha a chave de cada agente que ainda não tem (`Mcp::gerarChave`); trocar/revogar um agente só pelo MCP do Escritório.
- 30/11/2026 — Integrações virou grade de blocos expansíveis (cada bloco abre no próprio lugar, crescendo para baixo) (`<details class="integ-bloco">`): fechados mostram só logo, nome e status; ClickUp abre sozinho com erro/listas, OpenClaw abre quando acabou de gerar chave. Descrições longas removidas.
- 30/11/2026 — Pedidos do WhatsApp: ferramenta MCP `registrar_pedido_whatsapp` (`Pedidos::registrarWhatsapp`): o OpenClaw lança pedidos vindos do WhatsApp (também antigos, com `status` e `quando`); cliente e solicitante só são vinculados se o nome bater com um cadastrado; selo verde "WhatsApp" na lista e no detalhe; contam nos números dos cartões. Cartão dos agentes: "Para aprovar" virou "Aprovação". Integrações redesenhada: ClickUp com token e Conectar numa linha e passo 2 "Importar clientes"; OpenClaw em 3 passos (endereço, chave geral do Escritório em cartão destacado, agentes em grade com "Chave pronta, aguardando o agente" ou "Último acesso"). Chave geral salva como segredo de rede do ambiente Default (host rotina.whatsredirect.pro) para testar o MCP daqui; o dono colou a chave no chat, recomendado trocar.
- 30/11/2026 — Blocos de Integrações ficam abertos até a configuração completa: ClickUp até ter token **e** clientes importados (`Importacao::jaImportou`); OpenClaw até ter a chave geral. Ao salvar o token do ClickUp, já redireciona para `?listas=1` (busca as listas e o bloco segue aberto no passo 2).
- 30/11/2026 — Importação do ClickUp sem o campo Gestor: os clientes novos ficam com o admin que importou e o gestor é designado depois na ficha. Reimportar (admin) acha o cliente pelo `clickup_id` em qualquer gestor (`Clientes::buscarPorClickup(null, …)`), sem duplicar nem desfazer o gestor designado.
- 30/11/2026 — Limpeza dos clientes de teste: em Integrações › ClickUp aparece o passo 3 "Limpar clientes de teste" (só admin, só depois de ter importado) com a lista dos clientes sem `clickup_id`; o botão chama `Importacao::limparClientesDeTeste` → `Demo::apagar($n, true)` (exemplo inteiro, sem tocar em quem tem ClickUp) + exclusão dos demais sem ClickUp, e grava `meta.demo_desligado` para o exemplo não voltar mesmo com `ROTINA_DEMO=carregar` no Easypanel.
- 30/11/2026 — **Integrações Meta e Google Ads** (`src/Plataformas.php`, testes em `tests/plataformas_test.php`). Meta: System User Token (conferido em `/me` antes de guardar), puxa `/me/adaccounts` e `/me/accounts` (com `instagram_business_account`), Graph **v27.0**. Google Ads: app do Google Cloud (client id + secret) → link GET `/integracoes/google/autorizar` (OAuth, escopo adwords, offline; a URI de retorno `/integracoes/google/retorno` precisa estar no app do Google Cloud; GET porque a CSP form-action bloquearia o redirecionamento de formulário) → refresh token → MCCs com developer token → `customer_client` via `googleAds:search` na API **v26**. Segredos cifrados em `configuracoes` (`meta_token`, `google_app`, `google_refresh`, `google_mccs`); contas guardadas em `meta.plataformas_contas`, botão "Atualizar contas". Na ficha (Para os agentes): conta Meta e conta Google com menu de pesquisa, páginas FB/IG com várias escolhas (texto "Nome (id) · @ig (id)", separadas por "; ", limite 1000), cores da marca clicáveis (paleta + cor livre, guardadas "#rrggbb, ..."), tudo em `public/assets/ficha-plataformas.js`. Sem integração configurada, os campos voltam a ser texto. Atenção: o atributo `data-multi` já é do menu de dias (app.js); o das páginas é `data-busca-varias`.
- 30/11/2026 — Google Ads: MCCs sincronizadas sozinhas (`Plataformas::sincronizarMccs`): um developer token (guardado cifrado em `google_dev_token`) → `customers:listAccessibleCustomers` → consulta `customer` em cada id, fica com as de administrador ativas. Roda ao colar o token (passo 3), logo após autorizar no Google (se o token já existir) e a cada "Atualizar contas". MCC que já existia mantém o token dela.
- 30/11/2026 — Engrenagem de carregamento (`carregando()` em app.js, `.carregando` no CSS): aparece em toda `chamar()` que demore mais de 300 ms, em formulário que recarrega a página (150 ms) e em link para outra tela (400 ms); some no `pageshow`. Sem engrenagem: `chamar(..., { silencioso: true })` (atualização automática da Rotina a cada 15 s e salvamento automático da ficha).
- 30/11/2026 — Equipe em cartões (`views/equipe.php`): avatar com iniciais, @login, papel, status, números (clientes e pendentes), "Ver rotina" (`/?gestor=ID` pré-seleciona o gestor na Rotina), "Editar" (nome, login, nível de acesso e nova senha opcional → `POST /equipe/{id}/editar`, `Auth::editar` e `Auth::definirPapel`, que nunca deixa o sistema sem admin ativo; o admin não muda o próprio nível) e Desativar/Reativar com confirmação. "Adicionar pessoa" como cartão tracejado, já com o nível de acesso.
- 30/11/2026 — Gestor pelo status do ClickUp: na lista "Clientes Equipe" cada status é um gestor. `Importacao::gestorDoStatus` casa o status com alguém ativo da Equipe (nome, primeiro nome, login ou grafia parecida por levenshtein; ambíguo = ninguém). Em Integrações › ClickUp, passo "Gestores pelo status" mostra a prévia e "Aplicar divisão" (`/integracoes/distribuir`); importar como admin já distribui (novos e existentes). Status sem gestor (ATIVO, CHURN, STAND BY) mantêm o responsável atual.
- 30/11/2026 — Ficha preenchida pelo ClickUp ao importar (`Importacao::extrairFicha` + `preencherFicha`, só campos vazios): do campo DADOS ("Rótulo: valor": nome completo, nome da empresa, WhatsApp/telefone, CNPJ, e-mail da empresa, endereço com a linha do CEP), do ONBOARDING (perguntas numeradas: horário, investimento, WhatsApp comercial; cidade/UF no formato "Cidade/UF"), do campo "Investimento…" (orçamento, tem prioridade), link do Drive → logo, e "Entregáveis" (nome igual a uma etiqueta da Rotina). Campos do ClickUp guardam o nome da opção de listas suspensas/etiquetas (`valorCampo`). Na lista "Clientes Equipe", quando o status da tarefa é um gestor, a situação do cliente vem do campo "Status" (ATIVO, ALERTA DE CHURN...). Testes usam só dados inventados (nunca dados reais de cliente no repositório).
- 30/11/2026 — Preenchimento da ficha também sem importar de novo: `Importacao::preencherGuardados()` usa o `clickup_dados` já salvo; roda ao abrir a ficha do cliente, no "Aplicar divisão" e no botão "Preencher fichas" (Integrações › ClickUp). Telefone aceita qualquer escrita (10/11 dígitos); cidade/UF também das linhas do endereço ("Nova Lima" / "Mg 34007790"). Listas suspensas importadas antes desta versão estão guardadas como número (ex.: Entregáveis "3"): só uma nova importação traz o nome. Bloco "Dados do ClickUp" da ficha: curtos em linha, DADOS/ONBOARDING em blocos com as quebras de linha, altura máxima 560 px com rolagem oculta.
- 30/11/2026 — Campo da ficha virou "CNPJ / CPF" (`Clientes::formatarDocumento`: 14 números = CNPJ, 11 = CPF). Do ClickUp: CNPJ completo do formulário DADOS; sem ele, o CPF do formulário; reserva nos campos "CNPJ CLIENTE" e "Qual seu CPF?". Entregáveis guardados como número (importação antiga) são traduzidos por `Importacao::ENTREGAVEIS_ORDEM_CLICKUP` (ordem das opções do campo no ClickUp, igual à lista padrão da Rotina). Investimento guardado só como número vira "R$ x,xx". Situação: status/campo com "inativo" ou "desligado" vira Inativo.
- 30/11/2026 — Notas da ficha: lista em cima e o campo de nova nota embaixo, numa linha (input de texto), com o "Add +" à direita.
- 30/11/2026 — Aba Agentes: "Histórico de pedidos" com abas por situação (`Pedidos::GRUPOS`: Na fila, Em andamento, Aprovação, Entregues, Cancelados, com contagem) e filtro de origem (Rotina ou WhatsApp, `pedidos.origem`). Os números dos cartões dos agentes são links para o histórico daquele agente naquela situação. Pedido do WhatsApp do tipo "outro" mostra o texto do pedido como título. Os pedidos do WhatsApp só existem na Rotina quando o OpenClaw chama `registrar_pedido_whatsapp` (a Rotina não lê o WhatsApp).
- 30/11/2026 — Bloco "Dados do ClickUp" da ficha mostra só os textos longos (DADOS, ONBOARDING); as linhas curtas (Status, Responsáveis, BM, Entregáveis, contrato, vendedor...) ficam ocultas. Sem texto longo, o bloco não aparece. Os dados continuam guardados em `clickup_dados`.
- 30/11/2026 — Ficha: ao escolher a conta de anúncios Meta, `GET /api/plataformas/meta/paginas?conta=act_X` (`Plataformas::paginasDaConta`, Graph `/act_X/promote_pages` com `instagram_business_account`) acrescenta a página e o @ do Instagram dela em "Páginas do Facebook e Instagram" (sem tirar as que já estavam). Formato da página: `Plataformas::opcaoPagina`. Aba **Integrações só do administrador** (menu e rota: gestor recebe 403).
- 30/11/2026 — Dias da rotina pelas automações do ClickUp: lá, as automações "Clientes <Dia> (Rotina X)" criam toda semana "Revisar Cliente - Nome" na lista "Rotina X" (pasta TRÁFEGO/Tráfego), com prazo no dia do cliente. `Importacao::diasDasRotinas` lê a última semana (7 dias antes de hoje, fuso São Paulo) de todas as listas "Rotina …", liga o nome ao cliente (`clientePeloNome`: sem acento/LTDA, contém ou levenshtein ≤ 2; ambíguo prefere o gestor da lista) e `aplicarDiasDasRotinas` troca os dias. Tela: Integrações › ClickUp › "Dias pelas automações do ClickUp" (`?dias=1`, prévia por gestor e dia; `POST /integracoes/dias`). A automação "Rotina diária" da Rotina (criar tarefa por cliente agendado) já faz o papel das automações por dia do ClickUp. Automações de esteira (Solicitar Criativo > Esteira Designer/Gravação) e de churn (duplicar tarefa) do ClickUp não foram copiadas: o dono escolheu "só a rotina por dia por enquanto" (30/11/2026).
- 30/11/2026 — Clientes › Quadro com a altura da tela (`--kanban-alto` calculado em clientes.js): cada coluna rola por dentro (barra oculta) e a página não rola; colunas encolhem até 200px para caber; "+ Nova coluna" virou um botão do tamanho do cabeçalho, com o texto.
- 30/11/2026 — Clientes › Quadro: clicar no cabeçalho da coluna recolhe/abre na vertical (faixa de 52px, nome vertical e contagem); salvo na conta (ver abaixo); dá para soltar cartão na coluna recolhida (`areaSoltar` em clientes.js). Os 6 pontinhos não recolhem.
- 30/11/2026 — Última visualização da aba Clientes salva **por conta** (`Clientes::visualizacao`/`salvarVisualizacao`, `meta` chave `clientes_vista:{id}`, `POST /api/clientes/vista` silencioso): Quadro ou Lista e as colunas recolhidas. Vale em qualquer computador.
- 30/11/2026 — Google Ads: cada MCC tem botão "Token" para salvar o developer token próprio (`POST /integracoes/google/mcc`, selo "token próprio"); o token geral pode ser trocado ("Trocar token geral" → sincroniza). A sincronização mantém o token próprio de cada MCC.
- 30/11/2026 — Logo do ClickUp em Integrações (`logo_plataforma('clickup')`, SVG). Checklist do dia aberto: linhas divisórias entre os itens e linha vertical entre as duas colunas.
- 01/12/2026 — Editor de automações: na ação "Criar tarefa" com gatilho agendado, primeiro se escolhe **Onde vai aparecer?** (Clientes do dia = `por cliente_agendado` + turno do cliente ou fixo; Checklist do dia = sem cliente, turno Manhã/Tarde/Fechamento, "De quem": todos (`por gestor`) ou uma pessoa (`por unica` + responsável); Só na aba Tarefas = sem turno, com os campos antigos). Lista fica em "Mais opções". Frase de resumo embaixo e o cartão da automação mostra "→ Clientes do dia/Checklist do dia (turno)". O formato salvo não mudou (só a tela, `automacoes.js`). A tela da Rotina separa por "tem cliente ou não", não pela lista.
- 01/12/2026 — Varredura do ClickUp todo para completar fichas (`Importacao::vasculhar`, Integrações › ClickUp › "Completar fichas pelo ClickUp todo"): em etapas de ~20 s (estado em `meta.vasculha`; a tela se reenvia sozinha com `form[data-auto-enviar]`, 60 s de pausa se o ClickUp limitar). Lê todas as listas (até 8 páginas cada, inclui fechadas e a descrição), ignora tarefas "Revisar Cliente/Solicitar/Resolver acessos...", liga ao cliente só por nome igual (sem acento/LTDA/pontuação) ou até 2 letras de diferença, e extrai da descrição (formulário/onboarding) e dos campos ("Nome Cliente", "Contato Cliente", "E-mail", "ENDEREÇO CLIENTE" (location), "PALETA COR CLIENTE", "CNPJ CLIENTE", "Investimento…"). Só preenche campo vazio.
- 01/12/2026 — **Abas por pessoa** (Equipe › Editar › "Abas que pode ver"): `Auth::ABAS` (rotina, clientes, agentes, automacoes, com rótulo e endereço; abas novas como Comercial/Financeiro/Gestão/CS entram aqui), `Auth::abasDe` (admin = todas; NULL = todas), `Auth::definirAbas`. `App::abaDoCaminho` liga páginas e APIs a cada aba e bloqueia (403) o que não está liberado; `/` sem Rotina vai para a primeira aba liberada; tarefas (`/api/tarefas`, `/api/itens`) ficam liberadas se Rotina ou Clientes estiver. O menu (layout.php) esconde as abas não liberadas. Integrações e Equipe continuam só do admin.
- 01/12/2026 — Clientes: filtro por gestor no topo (só admin; mostra a quantidade e "Sem responsável"), junto com a busca (`filtrarClientes` em app.js, `data-gestor` nos cartões e linhas); "Novo cliente" virou botão pequeno no topo que abre o formulário flutuante. Cliente "Sem responsável": opção na ficha (admin), não entra em rotina (o JOIN com usuários da automação o deixa de fora), gestores não o veem.
- 01/12/2026 — Clientes › Quadro: colunas sempre com 300px (recolhida 52px), rolagem para o lado se não couber; 3 pontinhos depois da contagem (admin) abrem o editor de nome e cor de qualquer coluna, fixa ou criada (`Clientes::editarSituacao`, `POST /api/situacoes/{id}`, cores da paleta de entregáveis + as padrão). Atenção: importar de novo do ClickUp volta a situação pelo campo "Status" de lá (ATENÇÃO/ALERTA DE CHURN → Alerta).
- 01/12/2026 — Checklist: a animação de entrada do item da vez (`check-entra`) só toca quando o item muda (`state.checkDaVez`, classe `is-novo`); antes tocava a cada redesenho de 15 s e parecia piscar.
- 01/12/2026 — **Abas editáveis também para administradores** e nova aba **Visão geral** (`/visao-geral`, view `visao_geral.php`, `Rotina::visaoGeral`). `Auth::ABAS` agora inclui visao_geral, integracoes e equipe; `Auth::ABAS_SO_ADMIN` (integracoes, equipe) nunca vão para gestor; `Auth::abasPossiveis`; padrão (abas NULL): admin vê todas, gestor todas menos Visão geral. Ninguém edita as próprias abas (evita se trancar); mudar o nível de acesso volta as abas ao padrão (`Auth::abasPadrao`). Visão geral: por gestor ativo (administradores ficam de fora, pedido do dono 01/12/2026), clientes do dia (feitos/em andamento/não começados), checklist, atrasadas (abertas com prazo antes de hoje), concluídas desde segunda, carteira (clientes não inativos), última atividade e "O que está faltando"; situação Atrasado/Não começou/Em andamento/Tudo feito/Sem tarefas hoje, quem precisa de atenção primeiro. Ícone `painel`.
- 01/12/2026 — Ficha › Cores da marca: paleta só com cores RGB puras (canais 00/80/FF) em grupos Básicas/Escuras/Neutras (`GRUPOS_CORES` em ficha-plataformas.js) e painel novo com título, fechar, ✓ na cor escolhida e "Outra cor" (amostra que abre o seletor do navegador + campo #RRGGBB + Adicionar/Enter).
- 01/12/2026 — Rotina: nomes em "Clientes do dia" em maiúsculas e em "Tarefas do cliente" só a parte antes de " - " (ex.: REVISAR CLIENTE) em caixa alta e negrito, o nome do cliente normal (sem " - ", o título todo), só na tela (CSS `text-transform` em `.rotina-cliente-nome` e `.rotina-tarefa-titulo`); o nome guardado no cadastro não muda.
- 01/12/2026 — Abas: **todas as abas podem ser liberadas para qualquer pessoa** (gestor também pode ganhar Integrações e Equipe; quem tem a aba usa ela inteira, como admin: App passa `['papel' => 'admin'] + $u` para `importar()` e `equipe()`). Padrão (abas NULL): admin todas; gestor todas menos Visão geral, Integrações e Equipe. **Cada um pode editar as próprias abas**, mas no próprio perfil a Equipe fica sempre ligada (checkbox travado; o servidor acrescenta `equipe`). `Auth::ABAS_SO_ADMIN` foi removida.
- 01/12/2026 — **Automações por conta** (v21 `automacoes.dono_id`): cada conta tem as próprias; editar/excluir numa não mexe nas outras. A migração copiou cada automação para cada pessoa ativa (com o histórico de execuções, para nada rodar de novo no dia); a de "criar tarefa para pessoa fixa" ficou só com essa pessoa. Execução com dono: "cliente agendado" só os clientes com `gestor_id` = dono; "uma por gestor" só o dono; criar tarefa sem responsável fica com o dono; gatilhos de evento e prazo vencido só agem em tarefas com `responsavel_id` = dono (`eDoDono`). Sem dono (NULL, instalação nova/seed antes de existir gente) = vale para todas, aparece com o selo "Vale para todas as contas". Tela: admin escolhe "Automações de [conta]" (`GET /api/automacoes?dono=`), cria na conta escolhida (`dono_id`), e "Copiar de outra conta" (`Automacoes::copiar`, `POST /api/automacoes/copiar`). Gestor vê só as dele (só leitura). **Conta nova começa sem automações**: usar "Copiar de outra conta".
- 01/12/2026 — Clientes › Quadro: 3 pontinhos do topo da coluna juntinhos e mais visíveis (3px, gap 1.5px); Shift + rolar o mouse em cima do quadro desliza as colunas para o lado (clientes.js, evento `wheel`); a barra de rolagem lateral do quadro fica escondida (`#clientesQuadro` scrollbar none).
- 01/12/2026 — "Dias pelas automações do ClickUp" agora também troca o **responsável** do cliente para o gestor da lista "Rotina X" onde ele aparece (`diasDasRotinas` devolve `gestores`; `aplicarDiasDasRotinas` grava dias + gestor_id). Clientes que não aparecem nas Rotinas do ClickUp ficam como estão (escolha do dono). Conferido no ClickUp (semana 23–27/11): Erik 6 por dia seg/ter/qua/sex (qui sem), Gabrielly 4–5 por dia seg–sex, Luiz 6–8 por dia seg–sex, Yasmim 5–6 seg/ter/qua, Vitória só 1 (seg). O botão roda com o token do servidor e lê os 7 dias antes de hoje.
- 01/12/2026 — Clientes › Lista: clicar no título de qualquer coluna abre um filtro rápido (A→Z / Z→A, Todos/Nenhum, caixas com os valores, busca quando há mais de 8, "Limpar filtro desta coluna"). Ordem e filtro valem dentro de cada situação: as linhas nunca saem do `tbody` do grupo. Dias e Plataformas têm vários valores por cliente (`data-valores`, separados por |): a linha aparece se algum valor marcado bater. `data-ordem` em Dias/Turno ordena pela semana/turno. Linhas filtradas ganham `.fora-coluna` (somam com a busca e o filtro de gestor; a contagem do grupo respeita). Painel em `position: fixed` no body (clientes.js).
- 01/12/2026 — Clientes › Lista: clicar na célula de **Dias** abre Seg–Sex para marcar/tirar (salva a cada clique; sem nenhum = "sem dia", via `dias_enviado`) e na de **Turno** abre Manhã/Tarde/Fechamento (salva e fecha). `POST /api/clientes/{id}` com só o campo; atualiza a linha, o filtro rápido e o cartão do Quadro sem recarregar (`td.lista-editavel[data-campo][data-atual]`). Vale para qualquer célula, não só "sem dia". Idem para **Situação** (usa `Rotina.moverCliente`, a linha muda de grupo e o cartão de coluna), **Responsável** (só admin; lista de `data-gestores` + "Sem responsável") e **Plataformas** (Google Ads/Meta Ads marcam/tiram, mantém as outras; logos clonadas de `<template id="logosPlataformas">`). A janelinha fecha ao rolar a página. Lista com linhas divisórias sutis que não se encontram nos cruzamentos: cada célula tem a própria linha de baixo (`td::after`, folga de 10px e pontas em degradê) e a divisória entre colunas é curta, só no meio da altura (`td + td::before`, 30% a 70%).
- 01/12/2026 — Clientes › Lista: 6 pontinhos (`.lista-alca`) na frente do nome; arrastar a linha para outro grupo muda a situação (`Rotina.moverCliente`; a ordem dentro do grupo continua alfabética, escolha do dono). Clicar no título do grupo recolhe/abre (seta ▾), lembrado por conta em `meta clientes_vista:{id}` → `lista_recolhidas` (`Clientes::visualizacao/salvarVisualizacao`).
- 01/12/2026 — Revisão do ClickUp (out–nov): as automações das Rotinas cobrem sempre os mesmos ~98 clientes (Erik 24, Gabrielly 24, Luiz 32, Yasmim 17, Vitória 1; Vitória só tem tarefas de onboarding dos outros); a lista "Clientes Equipe" não tem campo de dia. Para os demais: **Integrações › ClickUp › Dias pelas automações › "Clientes ainda sem dia"** (`Clientes::previaDiasQueFaltam` / `distribuirDiasQueFaltam`, `POST /integracoes/dias-faltam`): cada cliente de situação que entra na rotina, com responsável e sem dia, vai para o dia em que o gestor dele tem menos clientes (empate: o mais cedo). Sem responsável fica de fora (só contado).
- 01/12/2026 — Situação oculta **"Desligado da operação"** (`Clientes::DESLIGADO`, id `desligado`, `rotina` false, `oculta` true; `situacoesDe` sempre a inclui e põe as ocultas no fim; `ordenarSituacoes` aceita a ordem sem elas). v22 moveu para ela todos os clientes sem responsável. Fora de tudo: `Rotina::dia` pula tarefas de cliente desligado, a Visão geral também, `Automacoes::eDoDono` recusa tarefas de cliente desligado, a rotina automática não o pega (rotina false) e a importação do ClickUp não muda a situação dele. Tela: coluna/grupo com `data-oculta hidden`; botão "Desligados (N)" mostra/esconde; o filtro de gestor não conta desligados. No selo da Lista aparece só "Desligado".
- 01/12/2026 — Visão geral: blocos sempre do mesmo tamanho (`.vg-grade` com `grid-auto-rows: 1fr` e stretch; bloco em coluna com "Ver rotina" no fim). "O que está faltando" aparece sempre ("Nada faltando" quando vazio) e a lista abre flutuando por cima, sem esticar o bloco.
- 01/12/2026 — Equipe: cartões do mesmo tamanho (`grid-auto-rows: 1fr`); "Editar" virou ícone de lápis (abre o formulário flutuando abaixo dos botões, ✕ fecha) e "Desativar" virou ícone de lixeira (com a mesma confirmação). "Reativar" continua em texto. Para desligar: escolher a situação na ficha, na Lista (clique na Situação) ou arrastar com os desligados à mostra.

## 14. Análise do dia (escritório) · 03/12/2026

**Não remova nem refaça esta parte; ela é de outra sessão (a do escritório de agentes da MJ ADS).** Se mexer em arquivos comuns, só acrescente.

**O que é.** Por dia, a Rotina mostra ao gestor a análise de cada cliente dele: nível (vermelho, amarelo, verde, cinza), números do dia e até 3 sugestões (tipos `otm`, `criativo`, `verba`, `manual`) com botões. A Rotina só guarda e mostra: não calcula ritmo nem meta e não chama Meta nem Google. Nenhum botão muda orçamento, ativa campanha ou mexe em pagamento.

**Quem alimenta.** O escritório de agentes, pelo MCP (`/mcp`) com a chave do agente `gestor_trafego`. As 6 ferramentas abaixo só aparecem para essa chave (as outras chaves, inclusive a geral do Escritório, não as veem e levam erro se chamarem):
- `listar_clientes`, `listar_clientes_do_dia {data?}`: clientes ativos (com gestor, dias, turno, orçamento).
- `publicar_analises {data, analises}`: grava ou substitui; republicar no mesmo dia mantém as decisões já tomadas. Lote com erro não grava nada.
- `listar_decisoes`: decisões do gestor ainda não tratadas e orçamentos confirmados ainda não lidos.
- `marcar_decisao {codigo, resultado, texto?}`: `executada`, `falhou` ou `registrada`.
- `marcar_orcamento_lido {id}`.

**Arquivos.**
- `src/Analise.php` (classe `Analise`, em `Nucleo::$analise`): regras. Gestor só vê e decide os clientes com `clientes.gestor_id` dele; admin vê tudo. Código da sugestão = `<data>:<cliente_id>:<tipo>`.
- `src/Mcp.php`: bloco "Análise do dia" (`ferramentasAnalise`, `soAnalise`, constante `GESTOR_TRAFEGO`, 6 braços no `match` de `chamar`).
- `tests/analise_test.php`: testes da classe e do MCP.
- Banco, migração `v34` em `src/Db.php` (`VERSAO = 34`): `analises` (uma por data e cliente), `analise_sugestoes` (código único; estados `pendente`, `aprovada`, `pedida`, `feita`, `ignorada`, `executada`, `falhou`; `tratada_em` marca que o escritório já tratou) e `orcamento_confirmacoes` (valor, unidade dia/semana/mês, divisão Meta/Google, meta de custo, `lido_em`).

**Se outra sessão também criar migração:** renumere a `v34` para o próximo número livre depois do rebase (e `VERSAO`), sem mudar o conteúdo.

### Aba "Análise do dia" (04/12/2026)
- **Aba `analise`** (`Auth::ABAS`, depois de `rotina`; menu Trabalho). Está em `ABAS_FORA_DO_PADRAO_GESTOR`: por enquanto só admin vê; liberar para gestores é decisão do Guilherme (pela Equipe, ou tirando da lista).
- **Página** `GET /analise?data=&gestor=` → `views/analise.php` + `public/assets/analise.js` (bloco CSS `Análise do dia` no fim do `app.css`). Admin troca o gestor pelo seletor (fonte: `/api/meta`, quem tem a aba Rotina). Gestor que pede `?gestor=` de outra pessoa recebe 403.
- **API** (CSRF como as outras; `AcessoNegado` 403, `InvalidArgumentException` 422, inexistente 404):
  - `GET /api/analise?data=&gestor=` → `Analise::doDia` + `orcamentos` (confirmações ainda não lidas pelo escritório, por `cliente_id`, só dos clientes da resposta) + `agora` (ISO) + `hoje`.
  - `POST /api/analise/sugestoes/{id}/{aprovar|pedir|feito|ignorar|desfazer}` → `Analise::decidir` (devolve `sugestao`).
  - `POST /api/analise/orcamento/{clienteId}` com `valor, unidade (dia|semana|mes), meta, google, meta_custo` → `Analise::confirmarOrcamento` (devolve `id`).
- **Tela:** cartão por cliente com `campanha_ativa` (`id="cliente-<id>"`), ordem 🔴, 🟡, outros com sugestão, resto; sem campanha só na linha "Sem campanha ativa hoje: …". Botões: 🤖 Aprovar/Ignorar, 🎨 Pedir criativo/Ignorar (marca `pedida` e abre `/agentes/novo?agente=criativos&cliente=<id>&tipo=imagem&recado=<dados.angulo>`), 💰 e ✋ Já fiz/Ignorar; decidida mostra quem/hora e "Desfazer" enquanto `tratada_em` for nulo; `resultado` vira "✅ Feito às 9h12: …" ou "⚠️ Não deu: …"; `aprovada|pedida` sem resposta há mais de 30 min (seg a sáb, 8h–21h, pela hora do servidor) mostra "⏳ aguardando o escritório desde 9h12". Sem análise no dia: "A análise de hoje ainda não chegou (sai às 8h30)."
- **Link "Ver análise"** → `/analise#cliente-<cliente_id>`: no Quadro (`tarefas.js`, cartões com `REVISAR CLIENTE` no título) e no cliente em foco da Rotina (`rotina.js`), só se o menu tem a aba (`.menu a[href="/analise"]`). Os dois são blocos `Análise do dia` que embrulham `cartaoQuadro`/`foco` sem mexer nelas.
- **`/agentes/novo`** aceita `?tipo=` e `?recado=` (`data-tipo`/`data-recado` em `views/agentes-novo.php`; o bloco `Análise do dia` do `agentes.js` escolhe o tipo e preenche o campo `recado` só no primeiro desenho).
- **Chaves de `dados` que a tela lê** (o escritório preenche; chave ausente = a linha some; dinheiro em número, a tela formata "R$ 1.234,56"):
  - `orcamento`: `{estado: confirmado|sugerido|pendente, mensal, meta, google, metaCusto, sugestao: {valor, origem: ficha|rotina|gasto30}}`. `pendente` = selo "💰 orçamento pendente" + formulário; `sugerido` = "⚠️ orçamento não confirmado" + formulário (valor vem de `sugestao.valor`).
  - `verba`: `{gasto, orcamento, nivel: vermelho|amarelo|verde, frase, verbaDiariaIdeal, projecaoMes}` → "Verba do mês [barra] R$ 410,00 de R$ 600,00 · <frase>" e "Ideal: R$ 15,00/dia · projeção R$ 790,00". Sem `orcamento`: "Gasto do mês R$ …".
  - `linhas`: `{meta: "texto", google: "texto"}` → linhas "Meta: …" e "Google: …" (texto pronto do escritório).
  - `meta`: `{valor, origem, selo, tendencia, custo}` → "(meta R$ 8,00 · categoria) 🟡 · ↑12% na semana"; `custo` só aparece se não houver `linhas.meta`.
  - `efeito`: texto → "📈 …" (efeito de OTM medido).
  - Sugestões: `otm` → `dados.otm`; `criativo` → `dados.angulo` (vai para o recado do pedido); `verba` → `dados.plano: [{id, nome, de, para}]` (linha pequena "Conjunto A: R$ 30,00 → R$ 36,00/dia").
- Testes: `tests/analise_test.php` (rotas: aba, 403, decidir, orçamento) e o bloco "Análise do dia" do `tests/browser_test.js` (o teste publica uma análise de hoje com `Analise::publicar` antes de subir o servidor).

## 15. Pesquisa de satisfação do social · 10/12/2026

- **Banco v40:** tabela `pesquisas_social` (uma por cliente de social por mês; `UNIQUE(cliente_id, mes)`, token de 32 hex). Classe `src/PesquisasSocial.php` (`$n->pesquisas`): `gerarDoMes`, `porToken`, `responder` (uma resposta só; nota < 10 exige texto; até 1000 caracteres), `pendentes`, `marcarTratada`. Entram clientes `ativo`/`alerta` dos planos com social (`trafego_social*`, `trafego_video_social`, `completo`, `completo_video`).
- **Página pública** `/pesquisa/<token>` (antes do CSRF e do login): nota 0 a 10 + "O que falta para ser 10?", sem JS, sem marca "Rotina" nem link de login (views `pesquisa` e `pesquisa-erro`, CSS `public/assets/pesquisa.css`). Token inválido = 404 neutro. Cabeçalhos `noindex` e `no-referrer`.
- **MCP** (só `social_media` e Escritório): `gerar_pesquisas_social {mes}` (devolve o link), `listar_respostas_pesquisa`, `marcar_pesquisa_tratada {id, resumo}`.
- Quem usa: o escritório (`ferramentas/social/pesquisa-satisfacao.mjs`) manda o link ao grupo Social Media para o Pablo encaminhar; a resposta vira regra do cliente no agente de social. Plano: `Escritório de agente/docs/superpowers/plans/2026-12-09-pesquisa-satisfacao-social.md`.

## 16. Protótipos de tela de login · 11/12/2026

Quatro protótipos animados em `public/prototipos/login-1..4.html` (+ `.css`/`.js` próprios, sem dependências, sem script/estilo inline, respeitam reduced motion, tema Escuro/Neon). Abrem em `https://rotina.whatsredirect.pro/prototipos/login-N.html`. O formulário é falso (não envia nada). O login real (`views/login.php`) NÃO mudou.
1. Quadro vivo (kanban 3D com XP) · 2. Órbita dos agentes (núcleo R + 4 agentes) · 3. Semana da rotina (prisma Seg–Sex, sol dos turnos) · 4. Esteira da agência (linha isométrica).
**Escolhido o 4 (11/12/2026) e aplicado no login real:** `views/login.php` é página inteira (fora do layout; `App::tela` devolve direto quando a view é `login`), com `public/assets/login.css` e `public/assets/login.js` (cópia do protótipo 4, envio de verdade, tema lido/gravado em `rotina_tema`; o Claro abre no Escuro porque o login só tem Escuro/Neon). Os contadores da cena (posts, pedidos, clientes) são decorativos, não vêm do banco.
A pasta `public/prototipos/` foi apagada a pedido do dono (11/12/2026); os 4 protótipos ficam só no histórico do git.

## 17. Metas dos gestores · etapa 1 · 14/12/2026

Especificação: `docs/superpowers/specs/2026-12-14-metas-gestores-design.md`. Pedido do Guilherme: trocar o XP enfeite do topo da Rotina por metas de verdade, para recompensar o que evita o churn de operação (gestor atencioso e proativo). Meta **individual** (cada gestor contra a própria carteira, sem ranking), em degraus mensais Bronze, Prata, Ouro e Diamante. Nenhum valor em dinheiro aparece em tela nenhuma.

- **Como pontua:** a "base" é a % do obrigatório cumprido na semana (rotina do cliente concluída nos dias programados + uma novidade por semana para cada cliente). Por cima, o XP de bônus. O degrau do mês só vale se a base média for de pelo menos 90%. Tudo o que o gestor marca sozinho tem teto, para não dar para subir só clicando.
- **Churn:** cliente que vai para Churn abre uma pendência para o admin classificar como comercial (não mexe em XP) ou de operação (−500 XP e o mês perde o bônus sem churn). Só admin classifica. Churn desfeito devolve os −500.
- **Código:** `src/Metas.php` (`$n->metas`), chamado a cada requisição por `Metas::sincronizar` (foto da carteira, churn, pedidos, decisões e fechamento do mês). Telas: faixa no topo da Rotina (`#metasFaixa`), aba **Minhas metas** (`GET /metas`, `public/assets/metas.js`, medalhão, extrato, meses fechados, comemoração ao subir de degrau) e o painel do admin (regras, pendências de churn, visão da equipe, pedidos sem vínculo, ajuste manual com motivo). API em `/api/metas/*`. Testes: `tests/metas_test.php` e `tests/metas_browser_test.js`.
- **Banco v44** (tabelas novas, nada antigo mudou):
  - `metas_eventos`: cada ponto de XP (gestor, cliente, tipo, ref, xp, motivo, dia). `UNIQUE (tipo, ref)` impede pontuar duas vezes a mesma coisa.
  - `metas_carteira`: foto diária de qual cliente estava com qual gestor (chave data + cliente).
  - `metas_situacao`: última situação conhecida de cada cliente, para perceber a entrada em Churn ou a saída da carteira.
  - `metas_churn`: pendências e classificação (`pendente`, `comercial`, `operacao`, `cancelado`, `desfeito`), com observação e quem classificou.
  - `metas_meses`: resultado fechado de cada mês por gestor (XP, base, carteira, degrau, se foi teste). Não muda depois, salvo ajuste manual do admin.
  - `metas_regras_log`: quem mudou as regras, quando, antes e depois.
- **Regras padrão** (`Metas::REGRAS_PADRAO`; o admin edita na tela e vale dali para frente; as salvas ficam em `configuracoes`, chave `metas_regras`):
  - `ligado`: **false**. `inicio`: **2027-01-01**.
  - XP: pedido de criativo **30**, decisão na Análise do dia **15**, semana com base 100% **100**, churn de operação **−500**.
  - Tetos: **8** pedidos de criativo por semana; **1** decisão por cliente por dia.
  - Bônus de mês sem churn de operação: **10%** do XP do mês. Base mínima para valer o degrau: **90%**.
  - Degraus (XP por cliente no mês): Bronze **60**, Prata **110**, Ouro **160**, Diamante **220**.
  - `admins_participantes`: vazio (admins não participam, salvo se ligados na tela de Regras).
- **Interruptor `ligado` começa DESLIGADO.** Com ele desligado os gestores não veem faixa nem aba (só o admin abre a página e o painel). **Ligar é decisão do Guilherme**; nenhum agente liga sozinho. Vale a partir de 01/01/2027; antes disso, ligado, o restante de dezembro roda como "Temporada de teste", visível e zerado em 01/01.
- **Etapa 2 pendente (plano separado):** a ponte do WhatsApp (VPS, por patch) mandar um evento por mensagem em grupo de cliente (contato de segunda e sexta, resposta em 2 horas úteis, áudios, conversa respondida, dia livre, detector de texto repetido). Hoje nada disso pontua; a base só usa o que a Rotina já sabe.
- **Seed de demonstração** liga as metas (para os testes e prints); em produção o padrão é desligado.

## 18. Perfil da Empresa no Google · fase 1 · 15/12/2026
- **Aba "Perfil Google"** (`/google`, `views/google.php`, `public/assets/google.js`, `src/PerfilGoogle.php`): esteira tipo `google` na tabela `esteira`. Colunas: Na fila → Falta acesso (pausa o prazo) → Proposta pronta → Aplicando → Otimizado, e Não fazer. Prazo de 3 dias úteis; pausa e dias restantes contados em dias úteis.
- **Entrada:** `Onboarding::concluir` cria o cartão e a tarefa "OTIMIZAR PERFIL GOOGLE - <cliente>" para o gestor (origem `perfil-google:<id>`, não trava a ativação). Admin põe cliente antigo pela barra da aba ("Pôr na esteira"). Cliente desligado/inativo vai para Não fazer no tick.
- **Gestor** (só os próprios clientes): marca item, Copiar, "Apliquei no Google" (→ Aplicando), "Conferi" (→ Otimizado), "Não fazer" (com motivo), responde pendência. Nome, categoria principal e endereço são sempre manuais.
- **MCP** (só chave `escritorio`): `listar_google`, `google_mover`, `google_proposta`, `google_pendencias`, `google_respostas`, `google_marcar_tratado`.
- **Banco v46:** só acrescenta `google` às abas gravadas de quem tem `rotina`. `abaDoCaminho`: `/api/google/desconectar` continua da aba Gravações (Google Agenda); o resto de `/google` e `/api/google` é da aba Google.
- Fase 2 (API do Google, avaliações) depende da liberação do acesso à API pedida pelo dono. Plano em `Escritório de agente/docs/superpowers/plans/2026-12-14-perfil-google.md`.

## Identidade visual Rotina ADS · 16/12/2026
O dono mandou a identidade (calendário com ✓ e arco, nome "Rotina ADS", "Gestão diária de tarefas") e aprovou a prévia. `logo_rotina()` em `src/Http.php` gera o SVG (id de gradiente único por chamada); as cores vêm de `--logo-a/--logo-b` por tema: Escuro = lima, Claro = lima escuro, Neon = roxo→rosa (as cores originais). Aparece no menu, no topo do celular, no login (`views/login.php`, cores em `login.css`) e como favicon (`public/assets/favicon.svg`, cores originais). "ADS" é fixo depois do `app_name`. Corrigido também `tests/esteira_test.php`, que esperava a semana fixa 2026-12-07 (agora usa a segunda-feira da semana atual).

## Onboarding: webhook do ClickUp e menu ⋮ · 22/12/2026
- **Webhook do ClickUp** (botão "🔗 Webhook do ClickUp", só admin): `GET/POST /api/onboarding/webhook` mostra/troca o link `/webhook/clickup/<token 32 hex>` (token em `configuracoes.onboarding_webhook_token`). A rota pública fica antes do CSRF (como `/pesquisa/`); token errado = 404. Aceita o corpo da automação "Chamar webhook" (`{payload:{...}}`) ou a tarefa direto; com o token do ClickUp salvo, busca a tarefa completa na API (`Importacao::tarefaDoWebhook`). `Onboarding::doClickup` cria o cartão em Agendar (gestor pelo status ou responsável via `gestorDoStatus`; senão "Sem responsável"), descrição + campos viram as anotações, ficha preenchida com `extrairFicha`. Mesma tarefa de novo não duplica; quem já teve onboarding ou está na rotina não é mexido. **Não testado com o ClickUp de verdade.**
- **Menu ⋮** nos cartões de Agendar/Agendado: Editar (nome, gestor só admin, plano, orçamento: `POST /api/onboarding/{id}/editar`) e Excluir (`/excluir`: cliente "novo" é apagado com as tarefas em aberto; quem já existia só sai do Onboarding). Cartão feito não muda.
- **Voltar para Agendar** (⋮ dos cartões em Feito, só admin; `POST /api/onboarding/{id}/voltar`, `Onboarding::voltarParaAgendar`): apaga as tarefas do início em aberto (`onb:`, `perfil-google:`, `perfil-instagram:`), as entradas de esteira criadas depois do feito e a meta `onboarding:<id>`; o cartão volta para Agendar.
- **Ficha no Feito** (22/12/2026): `Onboarding::CAMPOS_FICHA_LEITURA` (empresa, contato, telefone, e-mail, CNPJ, cidade, estado, endereço, site, domínio, WhatsApp, contas Meta/Google, cores, logo, plataformas) entram na leitura do escritório (MCP `onboarding_leitura`) e aparecem no cartão em "Para a ficha do cliente". `preencherFicha` roda no `concluir` e na leitura que chega depois do Feito: só campos vazios; ordem leitura → "Rótulo: valor" das anotações (`Importacao::extrairFicha`); descrição = oferta/serviços/público…; observações = anotações inteiras; valor recusado pela ficha é pulado. Acompanhamento (selects) não é preenchido. **O escritório precisa passar a mandar os campos novos (a descrição da ferramenta já pede).**
- **Responsável no cartão** (22/12/2026, só admin): menu "Responsável" no topo do cartão (`POST /api/onboarding/{id}/responsavel`, `Onboarding::trocarResponsavel`); com o feito, as tarefas do início em aberto vão para o novo gestor.
- **Cartão só com anotações** (30/12/2026, pedido do dono): a gaveta do cartão mostra só Responsável, "Anotações da reunião" (Salvar) e "Onboarding feito" (salva as anotações antes). Saíram da tela: campos curtos (Drive, Instagram, WhatsApp, domínio, contas), "O que o escritório entendeu", "O que falta" e a boas-vindas — o servidor/MCP continuam iguais. No Feito, `preencherFicha` também usa `Onboarding::lerNotas` (Instagram → meta_paginas, site/domínio, act_ Meta, Google Ads 123-456-7890, cores, horário, segmento → descrição, "Cidade/Ac") e plataformas citadas ("Google Ads", "Meta Ads"). "Valor do projeto" não vira orçamento. A resposta do `/feito` traz `ficha` (campos preenchidos).
- **Anotações salvam sozinhas** (31/12/2026): sem botão Salvar; grava 1 s depois de parar de digitar, ao sair do campo, ao fechar o cartão e antes do Feito ("Salvo automaticamente." embaixo).
- **Login não cai mais nas atualizações** (31/12/2026): `public/index.php` guarda as sessões em `ROTINA_DATA_DIR/sessoes` (volume /data); antes ficavam no /tmp do container, que é recriado a cada deploy. `session.gc_maxlifetime` = 12 h (era 24 min parado). O cookie continua de sessão (fechar o navegador desloga). Quem estava logado antes deste deploy entra uma última vez.
- **Observações sem botão Editar** (31/12/2026, ficha do cliente): o textarea `[data-obs-texto]` fica sempre à vista e salva com o autosalvar da ficha; texto longo fica recolhido (260 px) com Expandir/Recolher, e expandido cresce junto enquanto se escreve. A coluna da direita termina na mesma linha da esquerda: lista de Tarefas do cliente, Notas e "Dados do ClickUp" encolhem na proporção do tamanho (mínimo 140 px) e rolam por dentro com a barra escondida. O antigo `[data-obs-editar]`/`data-recolher` saiu da view.
- **Busca no Onboarding** (31/12/2026): campo "Buscar cliente" (`#onbBusca`) ao lado dos botões; filtra os cartões das 3 colunas pelo texto do cartão (nome, gestor), sem acento, e atualiza as contagens. Texto do topo da aba atualizado (as anotações preenchem a ficha no Feito).
- **Feito sem orçamento** (31/12/2026): `concluir(..., $orcamento)` usa o valor do clique ou `lerNotas()["orcamento"]` (rótulo Orçamento/Investimento/Verba ou a resposta da pergunta numerada "QUANTO PRETENDE INVESTIR"; "Valor do projeto" não conta). Sem nenhum, a tela pergunta o valor (`pedirOrcamento` em onboarding.js) e tenta de novo; o servidor continua exigindo.
- **Auditoria "9 regras de velocidade percebida"** (31/12/2026, vídeo de referência do dono): (1) `.htaccess`: arquivos com `?v=<md5>` vão com `Cache-Control: public, max-age=31536000, immutable` (antes o .js, que é `text/javascript`, ia sem cache); testado num Apache local. (2) Ações otimistas (status/concluir/ordem da Rotina, arrastar e status do Quadro, item de checklist) chamam a API com `silencioso`: a engrenagem que cobre a tela não aparece por cima de algo que já mudou; checklist da gaveta de tarefa marca na hora e desfaz se o servidor recusar. (3) Ficha do cliente: `pattern` em WhatsApp, domínio e IDs Meta/Google (quando sem integração); `:user-invalid` deixa o campo vermelho; o autosalvar não envia com campo errado e avisa qual. (4) `Clientes::validarExtras` aceita "ACT_ 123 456", Google Ads sem traço (vira 123-456-7890) e logo sem https (põe https://). Descartados: tela esqueleto (efeito debatido; a engrenagem com atraso de 300 ms já foi pedida pelo dono), barra de progresso falsa.
- Menu lateral: a lista de abas rola dentro do menu quando não cabe (o teste "Rotina cabe na tela" falhava depois da aba Perfil Instagram).

## Erro 500 "database is locked" · 28/12/2026
- **Sintoma:** em janelas de até uns 30 s, cerca de 1 em cada 3 chamadas do `/mcp` devolvia a página "Algo deu errado" (o Diretor não conseguiu registrar um pedido do WhatsApp).
- **Causa:** `fetch()`/`fetchColumn()` deixavam a leitura aberta; gravar em seguida, com outro processo gravando, dá "database is locked" na hora, sem esperar o `busy_timeout`.
- **Correção:** classe `Consulta` em `src/Db.php` (todas as consultas do PDO) fecha a leitura depois de cada `fetch()`/`fetchColumn()`. Para várias linhas use `fetchAll()` ou `foreach`, nunca `while (fetch())`. Teste: `tests/banco_ocupado_test.php`.

## Prioridade pelo WhatsApp · 29/12/2026
- `atualizar_pedido_whatsapp` (MCP, chave geral) ganhou a ação `prioridade` (campo `prioridade`: urgente, alta, normal, baixa). Vale só para pedido ainda não entregue; grava na linha do tempo "Prioridade: X → Y" com o nome de quem pediu.
- `Pedidos::listar` ordena por prioridade antes do prazo, dentro da mesma situação.

## Registro do WhatsApp aceita o texto em outro campo · 29/12/2026
- `registrar_pedido_whatsapp`: o campo certo é `pedido`; se vier vazio, usa `texto` ou `descricao`. Sem nenhum, o erro diz o nome do campo. Motivo: um pedido urgente da Salgueiro não entrou porque o Diretor usou outro nome.

## Tarefas que se repetem no Quadro · 31/12/2026
- Pedido do Luiz ("Pontos de contato" toda segunda e sexta). Cada gestor programa as próprias tarefas por dia da semana (segunda a sexta) e hora: "🔁 Repetir" dentro da tarefa ou botão "Minhas repetições" no topo da Rotina. O admin vê e muda as da pessoa escolhida no filtro.
- `src/Repeticoes.php`, tabela `repeticoes` e `tarefas.repeticao_id` (v50), `/api/repeticoes[/{id}[/alternar|/excluir]]`. Roda dentro de `Automacoes::tick`. Tarefa criada: `origem = 'repeticao'`, sem `origem_chave` (a Semana apaga as abertas que têm).
- Se a anterior (ou outra aberta igual) ainda está aberta, não cria; criar, editar ou religar depois da hora começa na próxima data. Feriado não é pulado, igual às automações.
- Testes: `tests/repeticoes_test.php` e `tests/repeticoes_browser_test.js`. Desenho: `docs/superpowers/specs/2026-12-31-repetir-tarefas-design.md`.
