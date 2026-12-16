// Teste de ponta a ponta no navegador (Edge headless via CDP): node tests/browser_test.js
// Sobe o proprio servidor PHP com banco temporario + dados de exemplo. SHOT=pasta salva prints (tema escuro e claro).
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
// Fora do Windows (nuvem, conteiner como root) o Chromium so abre sem a sandbox.
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
// PORTA_TESTE e PORTA_CDP trocam as portas (um Edge esquecido de outra rodada pode prender a 9362)
const PORTA = Number(process.env.PORTA_TESTE || 8231);
const CDP = Number(process.env.PORTA_CDP || 9362);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Análise do dia: o escritório publica a análise de hoje de 6 clientes do admin (🔴 com 3 sugestões, 🟡 com orçamento pendente, 🟢, sem campanha, sem campanha com sugestão, sem campanha e sem sugestão em risco de churn)
  const seedAnalise = path.join(dados, 'seed-analise.php');
  fs.writeFileSync(seedAnalise, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$adm = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn();
$c = $pdo->query("SELECT id, nome FROM clientes WHERE gestor_id = $adm AND status = 'ativo' ORDER BY id LIMIT 6")->fetchAll();
$orcOk = ['estado' => 'confirmado', 'mensal' => 600, 'meta' => 450, 'google' => 150, 'metaCusto' => 8];
$n->analise->publicar(date('Y-m-d'), [
  ['cliente_id' => (int) $c[0]['id'], 'nivel' => 'verde', 'campanha_ativa' => true, 'dados' => ['relacao' => ['churn' => 'satisfeito', 'como' => 'Elogiou os resultados.', 'emAberto' => [], 'tratar' => ['Agradecer'], 'mensagem' => 'Obrigado pela confiança!', 'oportunidade' => 'Propor segunda campanha'], 'orcamento' => $orcOk, 'verba' => ['gasto' => 180, 'orcamento' => 600, 'nivel' => 'verde', 'frase' => 'no ritmo'], 'linhas' => ['meta' => 'R$ 20,00 ontem · 4 conversas · R$ 5,00 cada']], 'sugestoes' => []],
  ['cliente_id' => (int) $c[1]['id'], 'nivel' => 'vermelho', 'campanha_ativa' => true, 'dados' => [
      'orcamento' => $orcOk,
      'verba' => ['gasto' => 410, 'orcamento' => 600, 'nivel' => 'vermelho', 'frase' => '32% acima', 'verbaDiariaIdeal' => 15, 'projecaoMes' => 790],
      'meta' => ['valor' => 8, 'origem' => 'categoria', 'selo' => '🟡', 'tendencia' => '↑12% na semana'],
      'linhas' => ['meta' => 'R$ 28,00 ontem · 3 conversas · R$ 9,30 cada', 'google' => 'R$ 12,00 · 1 conversão · R$ 12,00 (sem meta definida)'],
      'efeito' => 'OTM-028 de 25/11: custo por conversa caiu 18%',
      'cliente' => ['quer' => 'volume', 'termometro' => 'risco', 'evidencias' => [['data' => date('Y-m-d'), 'frase' => 'estamos sem leads', 'quem' => 'Ana']]]],
    'sugestoes' => [
      ['tipo' => 'verba', 'texto' => 'Conjunto B R$ 30→24 · A R$ 30→36/dia (total igual)', 'dados' => ['plano' => [['id' => '1', 'nome' => 'Conjunto A', 'de' => 30, 'para' => 36], ['id' => '2', 'nome' => 'Conjunto B', 'de' => 30, 'para' => 24]]]],
      ['tipo' => 'criativo', 'texto' => 'Criativo: "barulho na suspensão antes da viagem"', 'dados' => ['angulo' => 'barulho na suspensão antes da viagem']],
      ['tipo' => 'otm', 'texto' => 'OTM-031: 4 negativas no Google', 'dados' => ['otm' => 'OTM-031']],
    ]],
  ['cliente_id' => (int) $c[2]['id'], 'nivel' => 'amarelo', 'campanha_ativa' => true, 'dados' => ['relacao' => ['churn' => 'neutro', 'como' => 'Sem novidades.', 'emAberto' => [], 'tratar' => ['Acompanhar'], 'mensagem' => 'Tudo certo por aqui.'], 'orcamento' => ['estado' => 'pendente', 'sugestao' => ['valor' => 800, 'origem' => 'gasto30']], 'verba' => ['gasto' => 350]], 'sugestoes' => [['tipo' => 'manual', 'texto' => 'Responder os comentários do anúncio', 'dados' => []]]],
  ['cliente_id' => (int) $c[3]['id'], 'nivel' => 'cinza', 'campanha_ativa' => false, 'dados' => [], 'sugestoes' => []],
  ['cliente_id' => (int) $c[4]['id'], 'nivel' => 'cinza', 'campanha_ativa' => false, 'dados' => ['relacao' => ['churn' => 'cancelar', 'como' => 'Cliente irritado com a falta de retorno.', 'emAberto' => ['Pediu relatório', 'Reclamou do custo'], 'tratar' => ['Ligar hoje', 'Mostrar resultado'], 'mensagem' => "Oi, tudo bem?\nVamos conversar hoje.", 'plano' => ['Reunião de alinhamento', 'Oferta de teste']]], 'sugestoes' => [['tipo' => 'manual', 'texto' => 'Retomar a campanha pausada', 'dados' => []]]],
  ['cliente_id' => (int) $c[5]['id'], 'nivel' => 'cinza', 'campanha_ativa' => false, 'dados' => ['relacao' => ['churn' => 'risco', 'como' => 'Campanha pausada e cliente cobrando retorno.', 'emAberto' => ['Perguntou quando volta'], 'tratar' => ['Responder hoje'], 'mensagem' => 'Oi! Podemos falar hoje sobre a volta da campanha?']], 'sugestoes' => []],
]);
echo json_encode(['verde' => (int) $c[0]['id'], 'vermelho' => (int) $c[1]['id'], 'pendente' => (int) $c[2]['id'], 'semCampanha' => $c[3]['nome'], 'paradoComSugestao' => (int) $c[4]['id'], 'riscoParado' => (int) $c[5]['id'], 'riscoParadoNome' => $c[5]['nome']]);
`);
  const seedA = spawnSync('php', [...EXT, seedAnalise], { env, encoding: 'utf8' });
  const ANALISE = JSON.parse(seedA.stdout.trim().split('\n').pop() || 'null');
  assert.ok(ANALISE && ANALISE.vermelho > 0, 'análise do dia publicada: ' + seedA.stdout + seedA.stderr);
  // Pesquisa de satisfação do social: gera o link do mês para o primeiro cliente ativo
  const seedPesquisa = path.join(dados, 'seed-pesquisa.php');
  fs.writeFileSync(seedPesquisa, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$id =(int) $pdo->query("SELECT id FROM clientes WHERE status = 'ativo' ORDER BY id LIMIT 1")->fetchColumn();
$pdo->prepare("UPDATE clientes SET entregaveis = 'trafego_social' WHERE id = ?")->execute([$id]);
echo json_encode($n->pesquisas->gerarDoMes('2026-12')[0]);
`);
  const seedP = spawnSync('php', [...EXT, seedPesquisa], { env, encoding: 'utf8' });
  const PESQUISA = JSON.parse(seedP.stdout.trim().split('\n').pop() || 'null');
  assert.ok(PESQUISA && PESQUISA.token, 'link da pesquisa gerado: ' + seedP.stdout + seedP.stderr);
  // Esteira social (10/12/2026): 2 cartões do dia de hoje, um com arte PNG em "Aprovação do designer" e outro em "Falta dado"
  const seedSocial = path.join(dados, 'seed-social.php');
  fs.writeFileSync(seedSocial, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$agora = new DateTimeImmutable('now');
$dia = (int) $agora->format('N') <= 5 ? Rotina::DIAS[(int) $agora->format('N') - 1] : '';
$adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn());
$semana = Esteira::semanaDe($agora);
$up = $pdo->prepare("UPDATE esteira SET dia = ?, coluna = ?, link = ?, observacao = ?, semana = ?, etapa_em = ? WHERE id = ?");
$a = $n->esteira->adicionar('social', $n->clientes->criar($adm, ['nome' => 'Social Com Arte']));
$up->execute([$dia, 'aprovacao', 'https://drive.exemplo/arte', "Legenda do post\\nSegunda linha", $semana, $agora->modify('-30 hours')->format(DATE_ATOM), $a]);
$n->esteira->salvarArte($a, $semana, 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$b = $n->esteira->adicionar('social', $n->clientes->criar($adm, ['nome' => 'Social Falta Dado']));
$up->execute([$dia, 'falta_dado', '', 'FALTA DADO (10/12 09:00): foto do produto', $semana, $agora->format(DATE_ATOM), $b]);
echo json_encode(['arte' => $a, 'falta' => $b, 'dia' => $dia]);
`);
  const seedS = spawnSync('php', [...EXT, seedSocial], { env, encoding: 'utf8' });
  const SOCIAL = JSON.parse(seedS.stdout.trim().split('\n').pop() || 'null');
  assert.ok(SOCIAL && SOCIAL.arte > 0, 'esteira social semeada: ' + seedS.stdout + seedS.stderr);
  // Minha semana (11/12/2026): um gestor com 3 clientes (um na segunda com ID da conta, um ativo sem dia e um inativo)
  const seedSemana = path.join(dados, 'seed-semana.php');
  fs.writeFileSync(seedSemana, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$g = $n->auth->criar('Gestor Semana', 'semana@exemplo.com', 'senhaforte1', 'gestor');
$ins = $pdo->prepare("INSERT INTO clientes (gestor_id, nome, empresa, dias, turno, status, meta_conta_id, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, datetime('now'), datetime('now'))");
$ins->execute([$g, 'Semana Pronto', 'Pronto Ltda', 'segunda', 'manha', 'ativo', 'act_1234567']);
$pronto = (int) $pdo->lastInsertId();
$ins->execute([$g, 'Semana Sem Dia', '', '', 'manha', 'ativo', '']);
$semDia = (int) $pdo->lastInsertId();
$ins->execute([$g, 'Semana Inativo', '', '', 'tarde', 'inativo', '']);
echo json_encode(['gestor' => $g, 'pronto' => $pronto, 'semDia' => $semDia, 'inativo' => (int) $pdo->lastInsertId()]);
`);
  const seedSm = spawnSync('php', [...EXT, seedSemana], { env, encoding: 'utf8' });
  const SEMANA = JSON.parse(seedSm.stdout.trim().split('\n').pop() || 'null');
  assert.ok(SEMANA && SEMANA.inativo > 0, 'minha semana semeada: ' + seedSm.stdout + seedSm.stderr);
  const php = spawn('php', [...EXT, '-S', `127.0.0.1:${PORTA}`, '-t', path.join(RAIZ, 'public'), path.join(RAIZ, 'public', 'router.php')], { env, stdio: 'ignore' });
  const edge = spawn(EDGE, [...EXTRA_NAV, '--headless=new', `--remote-debugging-port=${CDP}`, '--window-size=1440,900', '--user-data-dir=' + path.join(dados, 'edge'), 'about:blank'], { stdio: 'ignore' });
  let ws;
  try {
    for (let i = 0; i < 50; i++) { try { await fetch(BASE + '/login', { redirect: 'manual' }); break; } catch { await sleep(200); } }
    let lista;
    for (let i = 0; i < 40; i++) { try { lista = await (await fetch(`http://127.0.0.1:${CDP}/json`)).json(); break; } catch { await sleep(250); } }
    ws = new WebSocket(lista.find((t) => t.type === 'page').webSocketDebuggerUrl);
    await new Promise((r) => (ws.onopen = r));
    let id = 0; const pend = new Map(); const erros = [];
    ws.onmessage = (m) => {
      const d = JSON.parse(m.data);
      if (d.id && pend.has(d.id)) { pend.get(d.id)(d); pend.delete(d.id); }
      if (d.method === 'Runtime.exceptionThrown') erros.push(d.params.exceptionDetails.text + ' ' + (d.params.exceptionDetails.exception?.description || ''));
      if (d.method === 'Runtime.consoleAPICalled' && d.params.type === 'error') erros.push('console.error: ' + d.params.args.map((a) => a.value || a.description).join(' '));
      if (d.method === 'Log.entryAdded' && d.params.entry.level === 'error' && !String(d.params.entry.url).includes('favicon')) erros.push('log: ' + d.params.entry.text + ' ' + d.params.entry.url);
    };
    const send = (method, params = {}) => new Promise((r) => { const i = ++id; pend.set(i, r); ws.send(JSON.stringify({ id: i, method, params })); });
    const ev = async (expr) => (await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true })).result.result.value;
    const esperar = async (expr, n = 80) => { for (let i = 0; i < n; i++) { if (await ev(expr)) return true; await sleep(150); } return false; };
    const ir = async (url) => { await send('Page.navigate', { url: BASE + url }); await sleep(250); await esperar("document.readyState === 'complete'"); };
    const texto = (sel) => ev(`(document.querySelector(${JSON.stringify(sel)}) || {}).textContent || ''`);
    const clicar = (sel) => ev(`document.querySelector(${JSON.stringify(sel)}).click()`);
    const n = (sel) => ev(`document.querySelectorAll(${JSON.stringify(sel)}).length`);
    const preencher = (campos) => ev(Object.entries(campos).map(([nome, v]) => `(()=>{const e=document.querySelector('form [name=${nome}]'); if(e){ e.value=${JSON.stringify(v)}; }})()`).join(';'));
    const shot = async (nome) => {
      if (!process.env.SHOT) return;
      fs.mkdirSync(process.env.SHOT, { recursive: true });
      fs.writeFileSync(path.join(process.env.SHOT, nome), Buffer.from((await send('Page.captureScreenshot', { format: 'png' })).result.data, 'base64'));
    };
    const tema = (t) => ev(`document.documentElement.dataset.tema = ${JSON.stringify(t)}`);
    await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

    // ---- login
    await ir('/?r=' + Date.now() + '#dia');
    assert.equal(await ev('location.pathname'), '/login', 'sem sessao cai no login');
    await ev("(() => { const c = document.querySelector('form [name=email]'); c.focus(); c.dispatchEvent(new FocusEvent('focusin', { bubbles: true })); })()");
    assert.equal(await ev("!document.querySelector('.emoji-botao') || document.querySelector('.emoji-botao').hidden"), true, 'sem emoji na tela de login');
    await preencher({ email: 'admin', senha: '1' });
    await ev("document.querySelector('form').requestSubmit()");
    assert.ok(await esperar("location.pathname === '/'"), 'entrou');
    assert.ok(await esperar("!!document.querySelector('.menu .marca')"), 'menu carregou');
    assert.equal(await texto('.menu .marca'), 'Rotina ADS', 'nome do produto (logo + nome) vem da configuracao');
    // a Rotina abre no Quadro (02/12/2026); a tela antiga do dia (testada abaixo) fica em /#dia
    assert.ok(await esperar("!document.getElementById('tarefas').hidden && document.getElementById('painelRotina').hidden"), 'Rotina abre no Quadro');
    await ir('/?r=' + Date.now() + '#dia');
    await ev("location.reload()"); await sleep(600); await esperar("document.readyState === 'complete'");

    await ev("window.localStorage.setItem('rotina_tema', 'escuro')");
    await tema('escuro');

    // ---- Rotina (modo foco)
    assert.ok(await esperar("document.querySelector('#rotinaDias strong')"), 'a rotina carregou');
    const hoje = await ev("document.getElementById('rotina').dataset.hoje");
    assert.ok((await n('#rotinaClientes .rotina-cliente')) >= 2, 'clientes do dia aparecem');
    // 6 pontinhos: arrastar o ultimo cliente da Tarde para a Manha e de volta (ordem e periodo gravados)
    assert.equal(await ev("[...document.querySelectorAll('#rotinaClientes .rotina-cliente')].every(b => b.firstElementChild.classList.contains('rotina-alca') && b.querySelectorAll('.rotina-alca i').length === 6)"), true, '6 pontinhos na frente de cada cliente');
    const arrastar = (de, para) => ev(`(async () => {
      const linha = [...document.querySelectorAll('#rotinaClientes [data-grupo-turno="${de}"] .rotina-cliente')].pop();
      const id = linha.dataset.cliente, g = document.querySelector('#rotinaClientes [data-grupo-turno="${para}"]');
      linha.querySelector('.rotina-alca').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }));
      const dt = new DataTransfer();
      linha.dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: dt }));
      g.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt, clientY: g.getBoundingClientRect().bottom + 500 }));
      linha.dispatchEvent(new DragEvent('dragend', { bubbles: true, dataTransfer: dt }));
      for (let i = 0; i < 60; i++) { await new Promise(r => setTimeout(r, 150)); const r = await fetch('/api/rotina?data=' + rotina.dataset.hoje, { headers: { Accept: 'application/json' } }).then(x => x.json()); const t = r.semana[rotina.dataset.hoje].turnos['${para}'].clientes; if (t.length && t[t.length - 1].id == id) return true; }
      return false;
    })()`);
    if ((await n('#rotinaClientes [data-grupo-turno="tarde"] .rotina-cliente')) > 0) {
      assert.equal(await arrastar('tarde', 'manha'), true, 'arrastado da Tarde para o fim da Manha');
      assert.equal(await arrastar('manha', 'tarde'), true, 'e de volta para o fim da Tarde');
    }
    // formato: cliente em foco em cima, na largura toda; checklist e clientes lado a lado embaixo
    assert.equal(await ev("[...document.getElementById('rotinaGrade').children].map(c => c.id).join(',') + '|' + (rotinaClientes.getBoundingClientRect().left < rotinaFoco.getBoundingClientRect().left)"), 'rotinaChecklist,rotinaClientes,rotinaFoco|true', 'ordem: checklist em cima; clientes (esquerda) e foco (direita) embaixo');
    assert.equal(await ev("(() => { const f = rotinaFoco.getBoundingClientRect(), c = rotinaChecklist.getBoundingClientRect(), k = rotinaClientes.getBoundingClientRect(); return c.bottom <= k.top && Math.abs(f.top - k.top) < 2 && Math.abs(f.width - k.width) < 2 && Math.abs(f.height - k.height) < 2 && c.width > k.width * 1.8; })()"), true, 'checklist na largura toda; clientes e foco lado a lado, mesma largura e altura');
    assert.equal(await ev("(() => { const i = document.querySelector('#rotinaChecklist .rotina-item'); return [...i.children].map(c => c.className).join('|'); })()"), 'rotina-item-texto|rotina-mais-wrap|rotina-concluir', 'checklist: tres pontinhos antes do concluir');
    assert.ok((await texto('#rotinaDias small')).endsWith('concluídos'), 'barra do dia: N de M concluidos');
    // visual Premium (gamificado) nos dois temas, sem o seletor antigo
    // o XP do dia deu lugar a faixa das Metas (14/12/2026): XP do mes e a escada de degraus
    assert.ok(await esperar("!!document.querySelector('#rotinaDias #metasFaixa .metas-xp')"), 'faixa das Metas no topo');
    assert.equal(await ev("document.documentElement.dataset.tema + '|' + getComputedStyle(document.querySelector('#rotinaDias #metasFaixa .metas-xp')).display + '|' + !!document.querySelector('#rotinaDias .gamer-anel') + '|' + !document.querySelector('[data-visual-toggle]')"), 'escuro|block|true|true', 'escuro e o visual Premium');
    // botao de tema roda: escuro -> neon (inspirado no GTA VI) -> claro -> escuro
    await clicar('.menu-acoes [data-theme-toggle]');
    assert.equal(await ev("document.documentElement.dataset.tema + '|' + getComputedStyle(document.body).backgroundImage.includes('gradient') + '|' + getComputedStyle(document.documentElement).getPropertyValue('--acento').trim()"), 'neon|true|#ff3ea5', 'tema Neon');
    await clicar('.menu-acoes [data-theme-toggle]');
    assert.equal(await ev("document.documentElement.dataset.tema + '|' + getComputedStyle(document.querySelector('#rotinaDias #metasFaixa .metas-xp')).display"), 'claro|block', 'tema claro tambem no visual Premium (com a faixa das Metas)');
    await clicar('.menu-acoes [data-theme-toggle]');
    assert.equal(await ev('document.documentElement.scrollHeight <= innerHeight + 1'), true, 'Rotina cabe na tela, sem barra de rolagem da pagina');
    // cabecalhos: tres pontinhos para editar o nome e mudar a cor
    await clicar('[data-cab="menu"][data-bloco="clientes"]');
    await clicar('[data-cab="editar"][data-bloco="clientes"]');
    await ev("(() => { const c = document.getElementById('rotinaCabNome'); c.value = 'Meus clientes'; c.dispatchEvent(new Event('input', { bubbles: true })); })()");
    await clicar('[data-cab="salvar-nome"]');
    await clicar('[data-cab="menu"][data-bloco="clientes"]');
    await clicar('[data-cab="cores"]');
    await clicar('[data-cab="cor"][data-cor="rosa"]');
    assert.ok(await esperar("(() => { const h = document.querySelector('#rotinaClientes .rotina-cabecalho'); return h.textContent.includes('Meus clientes') && rotinaClientes.classList.contains('cor-rosa') && [...rotinaClientes.querySelectorAll('.rotina-grupo-topo')].every(g => getComputedStyle(g).borderLeftColor === 'rgb(236, 72, 153)'); })()"), 'nome e cor mudam, e os cabecalhos de turno acompanham');
    await sleep(500);
    await ir('/?r=' + Date.now() + '#dia');
    assert.ok(await esperar("(() => { const h = document.querySelector('#rotinaClientes .rotina-cabecalho'); return h && h.textContent.includes('Meus clientes') && rotinaClientes.classList.contains('cor-rosa'); })()"), 'cabecalho continua depois de recarregar');
    assert.equal(await ev("getComputedStyle(document.querySelector('#rotinaChecklist .rotina-cabecalho h3'), '::before').display"), 'none', 'sem a barrinha antes do titulo');
    await clicar('[data-cab="menu"][data-bloco="foco"]');
    await clicar('[data-cab="cor"][data-bloco="foco"][data-cor="laranja"]');
    assert.ok(await esperar("rotinaFoco.classList.contains('cor-laranja') && getComputedStyle(rotinaFoco.querySelector('.rotina-foco-tarefas h3')).borderLeftColor === 'rgb(249, 115, 22)'"), 'tres pontinhos do Em foco mudam a cor do bloco');
    assert.equal(await ev("!!document.querySelector('#tarefas .pagina-topo #rotinaDias')"), true, 'gamificacao do dia no topo do Quadro');
    // foco em duas colunas: a direita, depois de uma linha, as tarefas do cliente com o status
    assert.ok(await esperar("document.querySelectorAll('#rotinaFoco .rotina-foco-tarefas .rotina-tarefa .pilula').length > 0 && rotinaFoco.querySelector('.rotina-foco-tarefas').getBoundingClientRect().top >= rotinaFoco.querySelector('.rotina-foco-principal').getBoundingClientRect().bottom - 1"), 'tarefas do cliente embaixo do foco, com status');
    const nome1 = await texto('.rotina-foco-nome');
    const antes = await texto('#rotinaDias small');
    const semNull = "!/\\bnull\\b|undefined/.test(document.getElementById('rotina').innerText)";
    assert.equal(await ev(semNull), true, 'a tela da Rotina nao mostra null nem undefined');
    await shot('1-rotina-escuro.png');
    // foco no formato fixo: selo, nome, status, nova tarefa (sem subtitulo)
    assert.equal(await ev("(() => { const f = rotinaFoco.querySelector('.rotina-foco-principal'); return [...f.children].map(c => c.className.split(' ')[0]).join(','); })()"), 'rotina-selo,rotina-foco-nome,rotina-foco-status,rotina-foco-acoes,rotina-mais-wrap', 'formato fixo do foco (com os tres pontinhos de cor)');
    assert.equal(await ev("(() => { const c = rotinaFoco.querySelector('.rotina-foco-corpo'), n = c.lastElementChild, f = rotinaFoco.getBoundingClientRect(); return n.classList.contains('rotina-foco-nota') && f.bottom - n.getBoundingClientRect().bottom < 40; })()"), true, 'nova tarefa no fim do bloco do foco');
    assert.equal(await ev("(() => { const b = rotinaFoco.querySelector('[data-acao=\"abrir-cliente\"]').getBoundingClientRect(), p = rotinaFoco.querySelector('.rotina-foco-principal').getBoundingClientRect(), i = rotinaFoco.querySelector('[data-acao=\"iniciar\"]').getBoundingClientRect(); return b.left - p.left < 4 && i.right > p.right - 30; })()"), true, 'Ver informacoes a esquerda, Iniciar a direita');
    const tarefasAntes = await ev("document.querySelectorAll('#rotinaFoco .rotina-tarefa').length");
    await ev("document.getElementById('rotinaNota').value = 'Tarefa nova pelo foco'; document.getElementById('rotinaNota').dispatchEvent(new Event('input', { bubbles: true }))");
    await clicar('[data-acao="nova-tarefa"]');
    assert.ok(await esperar("[...document.querySelectorAll('#rotinaFoco .rotina-tarefa')].some(x => x.textContent.includes('Tarefa nova pelo foco'))"), 'nova tarefa aparece em Tarefas do cliente');
    assert.ok(await ev("document.querySelectorAll('#rotinaFoco .rotina-tarefa').length") > tarefasAntes, 'lista cresceu');
    assert.equal(await ev("document.getElementById('rotinaNota').value"), '', 'campo limpo apos criar');
    for (let i = 0; i < 3 && (await n('#rotinaFoco .rotina-tarefa')) <= 3; i++) {
      await ev("document.getElementById('rotinaNota').value = 'Extra " + i + "'; document.getElementById('rotinaNota').dispatchEvent(new Event('input', { bubbles: true }))");
      const antes2 = await n('#rotinaFoco .rotina-tarefa');
      await clicar('[data-acao="nova-tarefa"]');
      await esperar(`document.querySelectorAll('#rotinaFoco .rotina-tarefa').length > ${antes2}`);
    }
    assert.equal(await ev("(() => { const ul = rotinaFoco.querySelector('.rotina-tarefas-lista'), r = ul.getBoundingClientRect(); const vis = [...ul.children].filter(li => { const b = li.getBoundingClientRect(); return b.top >= r.top - 1 && b.bottom <= r.bottom + 1; }).length; return ul.children.length > 3 && vis === 3 && ul.scrollHeight > ul.clientHeight; })()"), true, 'tarefas do cliente: 3 visiveis, o resto rolando');
    assert.equal(await ev("[...document.querySelectorAll('#rotinaFoco .rotina-tarefa small')].every(x => x.textContent === rotina.dataset.hoje.slice(8, 10) + '/' + rotina.dataset.hoje.slice(5, 7))"), true, 'tarefas do cliente: so as de hoje');
    assert.equal(await ev("[...document.querySelectorAll('#rotinaFoco .rotina-tarefa-certo')].every(b => b.disabled)"), true, 'certo bloqueado antes de Iniciar');
    // botao de mais: detalhes da tarefa
    await clicar('#rotinaFoco .rotina-tarefa .rotina-tarefa-mais');
    assert.ok(await esperar("!!document.getElementById('rotinaDetalhe')"), 'mais abre o pop-up de detalhes');
    await ev("(() => { const t = document.getElementById('rotinaDetalhe'); t.value = 'Conferir verba da campanha'; t.dispatchEvent(new Event('input', { bubbles: true })); })()");
    assert.equal(await ev("(() => { const r = document.querySelector('.detalhe-caixa').getBoundingClientRect(); return Math.abs((r.left + r.right) / 2 - innerWidth / 2) < 3 && !document.querySelector('.detalhe-caixa button'); })()"), true, 'detalhes em pop-up no meio da tela, sem botoes');
    await clicar('.detalhe-fundo');
    assert.ok(await esperar("(document.querySelector('#rotinaFoco .rotina-tarefa-detalhe') || {}).textContent === 'Conferir verba da campanha'"), 'clicar fora salva e o detalhe aparece embaixo da tarefa');
    assert.equal(await ev("document.querySelector('[data-acao=\"concluir\"]') === null"), true, 'Concluir so aparece depois de Iniciar');
    await clicar('[data-acao="abrir-cliente"]');
    assert.ok(await esperar("!!document.querySelector('.janela-quadro')"), 'ficha abre em janela');
    await sleep(900);
    await shot('1b-ficha-janela.png');
    assert.equal(await ev("!!document.querySelector('.janela-topo .janela-titulo .btn-lixeira') && !document.querySelector('.janela-quadro').contentDocument.querySelector('.form-lixeira').offsetParent"), true, 'lixeira no topo da janela, ao lado do nome (e nao repetida dentro)');
    // aviso salvo dentro da janela aparece na tela principal, no canto superior direito
    await ev("(() => { const d = document.querySelector('.janela-quadro').contentDocument; const t = d.querySelector('.nota-form input[name=texto]'); t.value = 'Nota pela janela'; t.form.requestSubmit(); })()");
    assert.ok(await esperar("[...document.querySelectorAll('#notificacoes .notificacao')].some(n => n.textContent.includes('Nota adicionada'))"), 'notificacao da janela aparece na tela principal');
    assert.equal(await ev("(() => { const r = document.querySelector('#notificacoes .notificacao').getBoundingClientRect(); return r.top < 40 && innerWidth - r.right < 40; })()"), true, 'notificacao no canto superior direito');
    await shot('1c-notificacao.png');
    await ev("document.querySelector('.janela-topo [data-janela-fechar]').click()");
    assert.equal(await ev("document.querySelector('.janela-fundo') === null"), true, 'janela fecha');
    await clicar('[data-acao="iniciar"]');
    assert.ok(await esperar("!document.querySelector('[data-acao=\"concluir\"]') && !document.querySelector('[data-acao=\"iniciar\"]')"), 'depois de Iniciar nao ha botao Concluir (conclui pelo certo)');
    assert.ok(await esperar("[...document.querySelectorAll('#rotinaFoco .rotina-tarefa-certo')].length > 1 && [...document.querySelectorAll('#rotinaFoco .rotina-tarefa-certo')].every(b => !b.disabled)"), 'depois de Iniciar o certo fica liberado');
    // conclui a primeira: a segunda passa para Em andamento e o cliente continua em foco
    await clicar('#rotinaFoco .rotina-tarefa.is-foco .rotina-tarefa-certo');
    assert.ok(await esperar("(() => { const lis = [...document.querySelectorAll('#rotinaFoco .rotina-tarefa')]; return lis[0] && lis[0].textContent.includes('Concluído') && lis[1].textContent.includes('Em andamento'); })()"), 'primeira concluida, a segunda em andamento');
    assert.equal(await texto('.rotina-foco-nome'), nome1, 'cliente segue em foco ate terminar todas');
    assert.ok((await texto('#rotinaFoco .rotina-foco-status')).includes('Em andamento'), 'cliente continua Em andamento');
    for (let i = 0; i < 12 && (await texto('.rotina-foco-nome')) === nome1; i++) {
      await ev("(() => { const b = document.querySelector('#rotinaFoco .rotina-tarefa-certo:not(:disabled)'); if (b) b.click(); })()");
      await sleep(500);
    }
    assert.notEqual(await texto('#rotinaDias small'), antes, 'o progresso andou na hora');
    assert.notEqual(await texto('.rotina-foco-nome'), nome1, 'o proximo cliente entra em foco');
    assert.ok(await esperar("[...document.querySelectorAll('#rotinaClientes .rotina-cliente.is-concluido')].some(b => b.querySelector('.rotina-cliente-status').textContent === 'OK' && /⏱/.test(b.textContent))"), 'cliente concluido: verde, OK e tempo de execucao');
    assert.equal(await ev(semNull), true, 'sem null depois de concluir');
    await sleep(700);
    // checklist um por vez: o item da vez + a previa apagada do seguinte; concluir esconde o feito e traz o proximo
    const daVez = await texto('#rotinaChecklist .check-da-vez .rotina-item-texto');
    const previa = await texto('#rotinaChecklist .check-previa .rotina-item-texto');
    assert.ok(daVez !== '' && previa !== '' && await ev("getComputedStyle(document.querySelector('#rotinaChecklist .check-previa')).opacity < 0.6"), 'item da vez e previa apagada do seguinte');
    await clicar('#rotinaChecklist .check-da-vez .rotina-concluir');
    assert.ok(await esperar(`document.querySelector('#rotinaChecklist .check-da-vez .rotina-item-texto').textContent === ${JSON.stringify(previa)} && document.querySelector('#rotinaChecklist .contagem').textContent.startsWith('1 de')`), 'concluir esconde o feito e passa para o proximo');
    await sleep(700);
    await ir('/?r=' + Date.now() + '#dia');
    assert.ok(await esperar("document.querySelector('#rotinaDias strong') && document.querySelector('#rotinaChecklist .contagem')"));
    assert.ok((await texto('#rotinaChecklist .contagem')).startsWith('1 de'), 'o check sobrevive ao recarregar');
    // lapis: renomeia o item
    await clicar('#rotinaChecklist .rotina-item .rotina-mais');
    assert.equal(await ev("[...document.querySelectorAll('#rotinaChecklist .rotina-item .rotina-menu-op')].map(b => b.textContent).join(',')"), 'Editar,Excluir', 'tres pontinhos: Editar e Excluir');
    assert.equal(await ev("(() => { const [a, b] = document.querySelectorAll('#rotinaChecklist .rotina-item .rotina-menu-op'); return b.getBoundingClientRect().top >= a.getBoundingClientRect().bottom - 1; })()"), true, 'menu em lista: Excluir abaixo de Editar');
    await clicar('#rotinaChecklist [data-check="editar"]');
    assert.ok(await esperar("!!document.getElementById('rotinaEditar')"), 'tres pontinhos abrem o campo do nome');
    await ev("(() => { const c = document.getElementById('rotinaEditar'); c.value = 'Item renomeado'; c.dispatchEvent(new Event('input', { bubbles: true })); })()");
    await clicar('[data-check="salvar-nome"]');
    assert.ok(await esperar("document.querySelector('#rotinaChecklist .rotina-item-texto').textContent === 'Item renomeado'"), 'nome trocado na hora');
    // checklist aparece aos poucos: "Ver todos" mostra a lista inteira
    assert.ok(await ev("!!document.querySelector('#rotinaChecklist .rotina-item.is-proximo') && document.querySelector('[data-check=ver-todos]').textContent === 'Expandir'"), 'checklist mostra o proximo e o botao Expandir');
    await clicar('[data-check="ver-todos"]');
    // Add +: novo item no checklist
    const itensAntes = await n('#rotinaChecklist .rotina-item');
    await clicar('[data-check="abrir-novo"]');
    await ev("(() => { const c = document.getElementById('rotinaAddTexto'); c.value = 'Item novo do teste'; c.dispatchEvent(new Event('input', { bubbles: true })); document.getElementById('rotinaAddTurno').value = 'fechamento'; })()");
    await clicar('[data-check="salvar-novo"]');
    assert.ok(await esperar(`document.querySelectorAll('#rotinaChecklist .rotina-item').length > ${itensAntes} && document.getElementById('rotinaChecklist').textContent.includes('Item novo do teste')`), 'Add + cria item no checklist');
    assert.ok(await ev("[...document.querySelectorAll('#rotinaChecklist .rotina-subtitulo')].some(x => x.textContent === 'Fechamento')"), 'checklist mostra o Fechamento');
    await sleep(700);
    await ir('/?r=' + Date.now() + '#dia');
    await esperar("!!document.querySelector('[data-check=ver-todos]')");
    await clicar('[data-check="ver-todos"]');
    assert.ok(await esperar("document.getElementById('rotinaChecklist').textContent.includes('Item renomeado') && document.getElementById('rotinaChecklist').textContent.includes('Item novo do teste')"), 'nome e item novo continuam depois de recarregar');
    // Excluir pelo menu: pop-up de confirmacao proprio, no meio da tela
    const itensAntesExcluir = await n('#rotinaChecklist .rotina-item');
    await ev("[...document.querySelectorAll('#rotinaChecklist .rotina-item')].find(i => i.textContent.includes('Item novo do teste')).querySelector('.rotina-mais').click()");
    await clicar('#rotinaChecklist [data-check="excluir"]');
    assert.ok(await esperar("!!document.querySelector('.confirmar-caixa')"), 'pop-up de confirmacao abre');
    assert.equal(await ev("(() => { const r = document.querySelector('.confirmar-caixa').getBoundingClientRect(); return Math.abs((r.left + r.right) / 2 - innerWidth / 2) < 3 && Math.abs((r.top + r.bottom) / 2 - innerHeight / 2) < 3; })()"), true, 'pop-up no meio da tela');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar(`document.querySelectorAll('#rotinaChecklist .rotina-item').length === ${itensAntesExcluir} - 1 && !document.getElementById('rotinaChecklist').textContent.includes('Item novo do teste')`), 'Excluir tira o item');
    await sleep(600);
    await ir('/?r=' + Date.now() + '#dia');
    assert.ok(await esperar("!!document.querySelector('#rotinaChecklist .rotina-item') && !document.getElementById('rotinaChecklist').textContent.includes('Item novo do teste')"), 'item excluido nao volta ao recarregar');
    await tema('claro');
    await shot('2-rotina-claro.png');
    await tema('escuro');

    // ---- Tarefas: lista, tarefa rapida, gaveta, quadro
    await ir('/#tarefas');
    // a nova Rotina (02/12/2026) abre o painel no Quadro, filtrado pelo gestor; o teste usa a Lista com todos
    assert.ok(await esperar("!!document.querySelector('#tarefas .coluna-quadro')"), 'abre no quadro');
    await clicar('#tarefas [data-vista="lista"]');
    await ev("(() => { const s = document.getElementById('fResponsavel'); s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); })()");
    assert.ok(await esperar("document.querySelectorAll('.tarefa-linha').length > 3"), 'lista de tarefas');
    await ev("document.getElementById('fLista').value = '2'; document.getElementById('fLista').dispatchEvent(new Event('change'))");
    await sleep(500);
    await ev("document.getElementById('rapidoTitulo').value = 'Tarefa rápida do teste'; document.getElementById('rapido').requestSubmit()");
    assert.ok(await esperar("[...document.querySelectorAll('.tarefa-titulo')].some(x => x.textContent === 'Tarefa rápida do teste')"), 'tarefa rapida criada');
    await ev("[...document.querySelectorAll('.tarefa-linha')].find(x => x.textContent.includes('Tarefa rápida do teste')).click()");
    assert.ok(await esperar("!document.getElementById('gaveta').hidden && document.querySelector('#gaveta .titulo-input')"), 'gaveta abriu');
    await ev("(() => { const f = document.querySelector('#gaveta .linha-add input'); f.value = 'Conferir tudo'; f.closest('form').requestSubmit(); })()");
    assert.ok(await esperar("document.querySelectorAll('#gaveta .item-check').length === 1"), 'item do checklist adicionado');
    await ev("(() => { const forms = document.querySelectorAll('#gaveta .linha-add'); const f = forms[forms.length - 1].querySelector('input'); f.value = 'Tudo certo por aqui'; forms[forms.length - 1].requestSubmit(); })()");
    assert.ok(await esperar("document.querySelector('#gaveta .atividade-comentario')"), 'comentario aparece na atividade');
    await shot('3-tarefa-gaveta-escuro.png');
    await ev("document.querySelector('#gaveta .gaveta-topo .btn-icone').click()");
    await clicar('[data-vista="quadro"]');
    assert.ok(await esperar("[...document.querySelectorAll('.coluna-quadro[data-status]')].map(c => c.dataset.statusNome).join('|') === 'Cliente novo|Clientes ativos|Clientes sem resposta|Clientes em churn|Alinhamento mensal|Rotina gestor|A fazer|Em execução|Gravações|Solicitar criativo|Alteração criativo|Rever task - criativo|Criativos prontos|Aguardando cliente|Cliente encerrado|Concluído'"), 'quadro com as colunas da Rotina do ClickUp, na mesma ordem (Kickoff pendente e Resolver acessos so aparecem com tarefas)');
    assert.ok((await n('.card-tarefa')) >= 3, 'cartoes no quadro');
    await shot('4-quadro-escuro.png');
    await tema('claro');
    await shot('5-quadro-claro.png');
    await tema('escuro');

    // ---- Automacoes
    await ir('/automacoes');
    assert.ok(await esperar("document.querySelectorAll('#autoLista .auto-card').length >= 5"), 'automacoes padrao + exemplo');
    await shot('6-automacoes-escuro.png');
    await ev("document.querySelector('#autoLista .interruptor').click()");
    assert.ok(await esperar("document.querySelector('#autoLista .interruptor').getAttribute('aria-checked') === 'false'"), 'automacao desligada');
    await clicar('#autoNova');
    assert.ok(await esperar("!document.getElementById('gaveta').hidden && document.querySelector('#gaveta input[type=text]')"), 'construtor abriu');
    await ev("(() => { const f = document.querySelector('#gaveta input[type=text]'); f.value = 'Teste automático'; f.dispatchEvent(new Event('input', { bubbles: true })); })()");
    await ev("(() => { const t = [...document.querySelectorAll('#gaveta input[type=text]')].pop(); t.value = 'Olá do teste'; t.dispatchEvent(new Event('input', { bubbles: true })); })()");
    await shot('7-automacao-construtor-escuro.png');
    await ev("[...document.querySelectorAll('#gaveta button')].find(b => b.textContent === 'Criar automação').click()");
    assert.ok(await esperar("[...document.querySelectorAll('#autoLista strong')].some(x => x.textContent === 'Teste automático')"), 'automacao criada');

    // ---- Clientes e ficha
    await ir('/clientes');
    assert.ok((await n('.cliente-card')) >= 8, 'cards de clientes');
    // kanban: 4 colunas, sem as iniciais; arrastar muda a situacao; opcao de Lista
    assert.equal(await ev("[...document.querySelectorAll('.kanban-coluna:not([hidden])')].map(c => c.dataset.situacao).join(',')"), 'novo,ativo,alerta,churn,inativo', 'quadro com Novo, Ativo, Alerta, Churn e Inativo');
    assert.equal(await ev("document.querySelector('.kanban-coluna[data-situacao=desligado]').hidden && !!document.querySelector('[data-ver-ocultas]')"), true, 'Desligado da operacao existe, oculto, com o botao para mostrar');
    assert.equal(await n('.cliente-card .avatar'), 0, 'sem os icones de iniciais');
    const idMover = await ev("document.querySelector('.kanban-ativo .cliente-card').dataset.id");
    await ev(`window.Rotina.moverCliente('${idMover}', 'churn')`);
    assert.ok(await esperar(`!!document.querySelector('.kanban-churn .cliente-card[data-id="${idMover}"]') && document.querySelector('.kanban-churn [data-qtd]').textContent === '1'`), 'cliente vai para Churn');
    await ir('/clientes');
    assert.ok(await esperar(`!!document.querySelector('.kanban-churn .cliente-card[data-id="${idMover}"]')`), 'Churn continua depois de recarregar');
    await clicar('[data-vista-btn="lista"]');
    assert.equal(await ev(`document.getElementById('clientesQuadro').hidden && !document.getElementById('clientesTabela').hidden && document.querySelector('#clientesTabela tr[data-id="${idMover}"] [data-selo]').textContent + '|' + document.querySelector('#clientesTabela tr[data-id="${idMover}"]').closest('tbody').dataset.situacao + '|' + [...document.querySelectorAll('#clientesTabela .lista-grupo:not([hidden])')].map(g => g.dataset.situacao).join(',')`), 'Churn|churn|novo,ativo,alerta,churn,inativo', 'Lista separada por situacao');
    await clicar('[data-vista-btn="quadro"]');
    await ev(`window.Rotina.moverCliente('${idMover}', 'ativo')`);
    await sleep(400);
    await shot('8-clientes-escuro.png');
    // colunas: 6 pontinhos (admin) e coluna fina para criar outra; arrastar a coluna muda a ordem
    assert.equal(await ev("document.querySelectorAll('.kanban-coluna .kanban-alca i').length === document.querySelectorAll('.kanban-coluna').length * 6 && !!document.querySelector('.kanban > .kanban-nova:last-child')"), true, '6 pontinhos em cada coluna e coluna fina no fim');
    await clicar('[data-nova-coluna]');
    await ev("(() => { const f = document.querySelector('[data-nova-coluna-form]'); f.nome.value = 'Onboarding'; f.requestSubmit(); })()");
    assert.ok(await esperar("document.readyState === 'complete' && [...document.querySelectorAll('.kanban-coluna:not([hidden])')].pop()?.getAttribute('aria-label') === 'Onboarding'"), 'admin cria a coluna Onboarding');
    await ev(`(() => {
      const col = [...document.querySelectorAll('.kanban-coluna:not([hidden])')].pop(), primeira = document.querySelector('.kanban-coluna');
      col.querySelector('.kanban-alca').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }));
      const dt = new DataTransfer();
      col.dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: dt }));
      primeira.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt, clientX: primeira.getBoundingClientRect().left + 5 }));
      col.dispatchEvent(new DragEvent('dragend', { bubbles: true, dataTransfer: dt }));
    })()`);
    await sleep(600);
    await ir('/clientes');
    assert.equal(await ev("document.querySelector('.kanban-coluna').getAttribute('aria-label') + '|' + document.querySelector('.lista-grupo').dataset.situacao.startsWith('s')"), 'Onboarding|true', 'coluna arrastada para o inicio (quadro e lista)');
    await ev("document.querySelector('.kanban-ativo .cliente-card').click()");
    assert.ok(await esperar("location.pathname.startsWith('/clientes/') && document.readyState === 'complete' && !!document.querySelector('.nota-form input[name=texto]')"), 'ficha do cliente');
    await ev("(() => { const t = document.querySelector('.nota-form input[name=texto]'); t.value = 'Nota criada no teste'; t.form.requestSubmit(); })()");
    assert.ok(await esperar("document.body.textContent.includes('Nota criada no teste')"), 'nota salva');
    assert.equal(await ev("(() => { const l = document.querySelector('[data-notas-lista]'), cs = getComputedStyle(l); return cs.overflowY === 'auto' && cs.scrollbarWidth === 'none' && document.querySelector('.coluna').getBoundingClientRect().bottom <= Math.max(document.querySelector('.ficha-grade > .cartao').getBoundingClientRect().bottom, document.querySelector('.coluna').getBoundingClientRect().top + 9999) ; })()"), true, 'notas rolam por dentro, sem barra');
    // editar e excluir a propria nota (lapis e lixeira)
    await ev("[...document.querySelectorAll('[data-nota]')].find(n => n.textContent.includes('Nota criada no teste')).querySelector('[data-nota-editar]').click()");
    await ev("(() => { const f = [...document.querySelectorAll('[data-nota-form]')].find(x => !x.hidden); f.querySelector('textarea').value = 'Nota editada no teste'; f.requestSubmit(); })()");
    assert.ok(await esperar("document.readyState === 'complete' && document.body.textContent.includes('Nota editada no teste') && !!document.querySelector('[data-nota]')"), 'nota editada');
    await ev("[...document.querySelectorAll('[data-nota]')].find(n => n.textContent.includes('Nota editada no teste')).querySelector('.nota-btn-excluir').click()");
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'confirma antes de excluir a nota');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar("document.readyState === 'complete' && !document.body.textContent.includes('Nota editada no teste') && !!document.querySelector('.nota-form')"), 'nota excluida');
    // calendario proprio do prazo: dias passados bloqueados, escolher preenche o campo
    await clicar('[data-cal-abrir]');
    assert.ok(await esperar("!!document.querySelector('.cal-painel')"), 'calendario abre');
    assert.equal(await ev("(() => { const min = document.querySelector('[data-calendario]').dataset.min; return [...document.querySelectorAll('.cal-dia')].every(b => b.disabled === (b.dataset.dia < min)); })()"), true, 'dias antes de hoje bloqueados');
    await ev("[...document.querySelectorAll('.cal-atalho')].find(b => b.textContent === 'Amanhã').click()");
    assert.equal(await ev("(() => { const v = document.querySelector('[data-calendario] input[name=prazo]').value; const t = document.querySelector('[data-cal-texto]').textContent; return /^\\d{4}-\\d{2}-\\d{2}$/.test(v) && t === v.slice(8, 10) + '/' + v.slice(5, 7) + '/' + v.slice(0, 4) && !document.querySelector('.cal-painel'); })()"), true, 'Amanha preenche o prazo e fecha');
    // emojis: ao focar um campo de texto aparece o 😊; ele abre a lista e o emoji entra no cursor
    await ev("(() => { const c = document.querySelector('.nota-form input[name=texto]'); c.value = 'Oi '; c.focus(); c.setSelectionRange(3, 3); c.dispatchEvent(new FocusEvent('focusin', { bubbles: true })); })()");
    assert.ok(await esperar("(() => { const b = document.querySelector('.emoji-botao'); return b && !b.hidden; })()"), 'botao de emoji aparece no campo');
    await clicar('.emoji-botao');
    assert.ok(await esperar("document.querySelectorAll('.emoji-painel .emoji-item').length > 20"), 'lista de emojis abre');
    assert.equal(await ev("(() => { const g = document.querySelector('.emoji-grade'); return g.scrollWidth <= g.clientWidth && g.querySelectorAll('.emoji-grupo').length === 6; })()"), true, 'todos os emojis numa lista, sem rolagem para o lado');
    await ev("document.querySelector('.emoji-painel .emoji-item').click()");
    assert.equal(await ev("document.querySelector('.nota-form input[name=texto]').value"), 'Oi 😀', 'emoji entra no campo');
    await ev("document.querySelector('h1').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))");
    assert.ok(await esperar("!document.querySelector('.emoji-painel') && document.querySelector('.emoji-botao').hidden"), 'clicar fora fecha os emojis');
    // CNPJ | Cidade | Estado no lugar do Site do Cliente; o CNPJ se formata enquanto digita
    assert.equal(await ev("!document.querySelector('form[data-autosalvar] [name=link]') && !!document.querySelector('[name=cnpj]') && !!document.querySelector('[name=cidade]') && document.querySelectorAll('select[name=estado] option').length === 28"), true, 'CNPJ, Cidade e Estado no lugar do site');
    assert.equal(await ev("(() => { const c = document.querySelector('[name=cnpj]'); c.value = '12345678000199'; c.dispatchEvent(new Event('input', { bubbles: true })); return c.value; })()"), '12.345.678/0001-99', 'CNPJ formatado');
    assert.equal(await ev("(() => { const c = document.querySelector('[name=cidade]'); c.focus(); c.dispatchEvent(new FocusEvent('focusin', { bubbles: true })); const b = document.querySelector('.emoji-botao'); return !b || b.hidden; })()"), true, 'sem emoji nos campos de empresa e contato');
    // Entregavel: etiqueta colorida (como no ClickUp), ao lado das plataformas, separada por uma linha; o admin edita a lista
    await clicar('[data-entregavel-abrir]');
    assert.ok(await esperar("document.querySelectorAll('.etiquetas-painel .etiqueta').length === 12"), 'lista de entregaveis abre com as etiquetas');
    await clicar('.etiquetas-painel [data-escolher="trafego"]');
    assert.equal(await ev("document.querySelector('[data-entregavel-atual] .etiqueta').textContent + '|' + document.querySelector('input[name=entregaveis]').value + '|' + !document.querySelector('.etiquetas-painel')"), 'Tráfego|trafego|true', 'escolher uma etiqueta');
    assert.equal(await ev("(() => { const c = document.querySelector('.entregavel'); c.style.width = '200px'; document.querySelector('input[name=entregaveis]').value = 'trafego_video_social'; window.Rotina.entregaveis.escolher('trafego_video_social'); const b = document.querySelector('.entregavel-botao').getBoundingClientRect(), e = document.querySelector('.entregavel-botao .etiqueta').getBoundingClientRect(); c.style.width = ''; return b.right - e.right >= 36; })()"), true, 'etiqueta longa nao passa por cima da seta');
    await clicar('[data-entregavel-abrir]');
    await clicar('.etiquetas-painel [data-editar-etiqueta="bot_disparos"]');
    await ev("(() => { const i = document.querySelector('.etiqueta-edicao .etiqueta-nome'); i.value = 'Bot de Disparos'; })()");
    await ev("document.querySelector('.etiqueta-edicao .btn-primario').click()");
    assert.ok(await esperar("[...document.querySelectorAll('.etiquetas-painel .etiqueta')].some(x => x.textContent === 'Bot de Disparos')"), 'admin renomeia a etiqueta');
    assert.equal(await ev("(() => { const p = document.querySelector('.plataformas').getBoundingClientRect(), e = document.querySelector('.plat-entregas-dir').getBoundingClientRect(); return e.left > p.right && getComputedStyle(document.querySelector('.plat-entregas-dir')).borderLeftStyle === 'solid'; })()"), true, 'entregaveis a direita, com linha divisoria');
    await ev("document.querySelector('h1').click()");
    // menus de selecao proprios: a lista abre no visual do sistema e a escolha vai para o campo original
    await clicar('select[name=status] + .selecao-botao');
    assert.ok(await esperar("document.querySelectorAll('.selecao-lista .selecao-op').length === 7"), 'lista propria do menu abre (5 situacoes + Onboarding + Desligado da operacao)');
    await ev("[...document.querySelectorAll('.selecao-lista .selecao-op')].find(b => b.textContent === 'Alerta').click()");
    assert.equal(await ev("document.querySelector('select[name=status]').value + '|' + document.querySelector('select[name=status] + .selecao-botao').textContent + '|' + !document.querySelector('.selecao-lista')"), 'alerta|Alerta|true', 'escolha vai para o campo e fecha a lista');
    assert.equal(await ev("[...document.querySelectorAll('.selecao-original')].every(s => getComputedStyle(s).display === 'none')"), true, 'menu antigo do navegador nunca aparece');
    // barra das observacoes: B, I, U e # aplicam a marcacao no texto selecionado
    assert.equal(await ev("(() => { const e = document.querySelector('[data-obs-editar]'); if (e) e.click(); const t = document.querySelector('textarea[name=observacoes]'); const fmt = (f, a, b) => { t.setSelectionRange(a, b); document.querySelector('[data-formato=' + f + ']').click(); }; t.value = 'abc def'; fmt('negrito', 0, 3); fmt('sublinhado', 2, 5); t.setSelectionRange(0, 0); document.querySelector('[data-formato=titulo]').click(); return t.value; })()"), '# **++abc++** def', 'barra: negrito, sublinhado e titulo');
    assert.equal(await ev("[...document.querySelectorAll('[data-obs-barra] .obs-fmt')].map(b => b.textContent).join('')"), '#BIU', 'botoes #, B, I, U');
    assert.equal(await ev("[...document.querySelectorAll('.lista-simples .tarefa-item')].every(li => { const t = li.querySelector('.tarefa-abrir').getBoundingClientRect(), x = li.querySelector('.tarefa-excluir').getBoundingClientRect(); return x.top < t.bottom && x.left >= t.right - 1; })"), true, 'X sempre na mesma linha da tarefa');
    // clicar numa tarefa da ficha mostra os detalhes dela
    await clicar('.lista-simples [data-tarefa-abrir]');
    assert.equal(await ev("(() => { const d = document.querySelector('.lista-simples [data-tarefa-detalhes]'); return !d.hidden && d.textContent.includes('Status') && d.textContent.includes('Prazo'); })()"), true, 'detalhes da tarefa aparecem ao clicar');
    await clicar('.lista-simples [data-tarefa-abrir]');
    // tarefas do cliente: adicionar pela ficha e excluir com confirmacao
    await ev("window.__semRecarregar = 1");
    await ev("(() => { const f = document.querySelector('.tarefa-nova'); f.querySelector('[name=titulo]').value = 'Tarefa criada na ficha'; f.querySelector('[name=prazo]').value = document.querySelector('[data-calendario]').dataset.min; f.requestSubmit(); })()");
    assert.ok(await esperar("[...document.querySelectorAll('.lista-simples li')].some(li => li.textContent.includes('Tarefa criada na ficha') && /\\d{2}\\/\\d{2}/.test(li.textContent))"), 'tarefa adicionada na ficha');
    assert.equal(await ev("window.__semRecarregar === 1"), true, 'ao vivo: a pagina nao recarregou');
    await ev("[...document.querySelectorAll('.lista-simples li')].find(li => li.textContent.includes('Tarefa criada na ficha')).querySelector('.btn-excluir-tarefa').click()");
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'confirmacao da ficha abre');
    await clicar('[data-confirmar-ok]');
    await sleep(400);
    assert.ok(await esperar("document.readyState === 'complete' && !document.body.textContent.includes('Tarefa criada na ficha') && document.body.textContent.includes('Tarefa excluída')"), 'tarefa excluida na ficha');
    assert.ok(await esperar("!!document.querySelector('#notificacoes .notificacao')"), 'aviso do servidor vira notificacao');
    assert.equal(await ev("document.querySelector('.conteudo .aviso') === null"), true, 'sem faixa de aviso parada no topo');
    await sleep(5600);
    assert.equal(await ev("document.querySelectorAll('#notificacoes .notificacao').length"), 0, 'notificacao some em 5 segundos');
    await shot('9-cliente-ficha-escuro.png');
    // menu de selecao dos dias: abre, marca, atualiza o rotulo e fecha ao clicar fora
    await ev("document.querySelector('.campo-multi [data-multi] summary').click()");
    assert.ok(await esperar("document.querySelector('.campo-multi [data-multi]').open"), 'menu de dias abre');
    await ev("(() => { const i = document.querySelector('.campo-multi [data-multi] input[value=quarta]'); i.checked = true; i.dispatchEvent(new Event('change', { bubbles: true })); })()");
    assert.ok(await esperar("document.querySelector('.campo-multi [data-multi-rotulo]').textContent.includes('Qua')"), 'rotulo mostra os dias marcados');
    await shot('9b-dias-menu-aberto.png');
    await ev("document.querySelector('h1').click()");
    assert.ok(await esperar("!document.querySelector('.campo-multi [data-multi]').open"), 'menu de dias fecha ao clicar fora');
    // salva sozinha: sem botao Salvar e sem o aviso "Salva sozinha"; muda um campo, recarrega e o valor continua
    assert.equal(await ev("[...document.querySelectorAll('form[data-autosalvar] button')].some(b => b.textContent.trim() === 'Salvar')"), false, 'sem botao Salvar');
    await ev("(() => { const i = document.querySelector('form[data-autosalvar] [name=contato_nome]'); i.value = 'Contato salvo sozinho'; i.dispatchEvent(new Event('input', { bubbles: true })); })()");
    assert.equal(await ev("!document.querySelector('[data-salvo-status]')"), true, 'sem o aviso Salva sozinha');
    await sleep(1500);
    await ir(await ev('location.pathname'));
    assert.ok(await esperar("document.readyState === 'complete' && document.querySelector('[name=contato_nome]').value === 'Contato salvo sozinho'"), 'valor continua depois de recarregar');
    assert.equal(await ev("!!document.querySelector('.cliente-nome-linha .btn-lixeira')"), true, 'lixeira ao lado do nome');
    await tema('claro');
    await shot('10-cliente-ficha-claro.png');
    await tema('escuro');

    // ---- Agentes: formulario montado pela especificacao; envio, detalhe e comentario
    await ir('/agentes');
    assert.equal(await ev("[...document.querySelectorAll('.org-setor b')].map(b => b.textContent).join(',') + '|' + !!document.querySelector('.org-tabela')"), 'Todos,Gestor de Tráfego,Criativos,Dev Sites,Social Media|true', 'organizador: setores no topo e tabela por setor em Todos');
    await ir('/agentes?setor=criativos');
    assert.equal(await n('.org-coluna'), 5, 'quadro do setor com 5 colunas');
    await ev("document.querySelector('.org-fazer').click()");
    assert.ok(await esperar("location.pathname === '/agentes/novo' && document.getElementById('pedAgente') && document.getElementById('pedAgente').value === 'criativos'"), 'Fazer pedido (Criativos) abre o formulario ja com Criativos');
    await ir('/agentes/novo');
    assert.ok(await esperar("!!document.getElementById('pedAgente')"), 'formulario de pedido carrega');
    await ev("(() => { const s = document.getElementById('pedAgente'); s.value = 'gestor_trafego'; s.dispatchEvent(new Event('change', { bubbles: true })); })()");
    await ev("(() => { const s = document.getElementById('pedTipo'); s.value = 'outro'; s.dispatchEvent(new Event('change', { bubbles: true })); })()");
    assert.ok(await esperar("document.querySelectorAll('.pedido-campo').length > 10"), 'campos do tipo aparecem');
    await ev("document.querySelector('.pedido-form button[type=submit]').click()");
    assert.ok(await esperar("!!document.querySelector('.pedido-campo.is-erro')"), 'falta campo obrigatorio: marca o campo');
    const idPedido = await ev(`(async () => { const d = await window.Rotina.chamar('GET', '/api/agentes/esquema'); const campos = {}; d.esquema.agents.gestor_trafego.forms.outro.fields.forEach(f => { if (f.required && !f.required_if) campos[f.id] = f.allow_none_option ? { nenhum: f.allow_none_option } : (f.options ? (typeof f.options[0] === 'object' ? f.options[0].value : f.options[0]) : 'teste'); }); const r = await window.Rotina.chamar('POST', '/api/pedidos', { agente: 'gestor_trafego', tipo: 'outro', cliente_id: d.clientes[0].id, prioridade: 'normal', prazo: d.hoje, campos }); return r.id; })()`);
    assert.ok(idPedido > 0, 'pedido criado');
    await ir('/agentes/' + idPedido);
    assert.ok((await texto('main')).includes('Pedido enviado') && (await texto('.pedido-status')).includes('A fazer'), 'detalhe do pedido com a linha do tempo');
    await ev("(() => { const f = document.querySelector('.pedido-comentar'); f.querySelector('textarea').value = 'Comentario de teste'; f.requestSubmit(); })()");
    assert.ok(await esperar("document.readyState === 'complete' && document.querySelector('.pedido-linha').textContent.includes('Comentario de teste')"), 'comentario no pedido');
    await ir('/agentes?setor=gestor_trafego');
    assert.ok((await n('#col-fila .org-cartao')) >= 1, 'pedido aparece no quadro do setor, na fila');

    // ---- Análise do dia (escritório, 04/12/2026): cartões por nível, botões das sugestões, orçamento e pedido de criativo
    await ir('/analise');
    assert.ok(await esperar("document.querySelectorAll('#analiseLista .analise-cartao').length === 5"), 'um cartão por cliente com campanha ativa, com sugestão ou em potencial churn');
    assert.equal(await ev("document.querySelector('.menu a.ativo') && document.querySelector('.menu a.ativo').getAttribute('href')"), '/analise', 'aba no menu, marcada');
    assert.equal(await ev("(() => { const c = document.querySelector('#analiseLista .analise-cartao'); return c.id + '|' + c.classList.contains('nivel-vermelho') + '|' + c.querySelector('.analise-nivel').textContent; })()"), 'cliente-' + ANALISE.paradoComSugestao + '|false|⚪', 'cartão com churn cancelar vem primeiro');
    assert.equal(await ev("document.querySelectorAll('#analiseLista .analise-cartao')[1].id"), 'cliente-' + ANALISE.riscoParado, 'depois dele, o risco de churn (mesmo sem campanha e sem sugestão)');
    assert.equal(await ev("document.querySelectorAll('#analiseLista .analise-cartao')[2].id"), 'cliente-' + ANALISE.vermelho, 'depois do churn, o 🔴, com id para o link');
    assert.ok((await texto('#analiseResumo')).includes('6 clientes · 1 🔴 · 1 🟡 · 1 🟢 · 2 em potencial churn'), 'resumo do dia');
    assert.ok((await texto('#analiseAtualizado')).startsWith('Atualizado '), 'hora da publicação');
    assert.ok((await texto('.analise-sem-campanha')).includes(ANALISE.semCampanha), 'sem campanha só na linha final');
    assert.ok(!(await texto('.analise-sem-campanha')).includes(ANALISE.riscoParadoNome), 'cliente em risco de churn não fica só na linha final');
    const risco = '#cliente-' + ANALISE.riscoParado;
    assert.equal(await texto(risco + ' .analise-churn'), '⚠️', 'selo do risco de churn');
    assert.equal(await ev(`document.querySelector('${risco} .analise-churn').title`), 'Potencial churn', 'título do risco de churn');
    assert.ok((await texto(risco + ' .analise-relacao')).includes('Perguntou quando volta'), 'bloco da relação no cartão do risco parado');
    assert.ok((await texto('#cliente-' + ANALISE.paradoComSugestao)).includes('Retomar a campanha pausada'), 'sem campanha mas com sugestão ganha cartão');
    const verm = '#cliente-' + ANALISE.vermelho;
    assert.ok((await texto(verm + ' .analise-verba')).includes('R$ 410,00 de R$ 600,00 · 32% acima'), 'verba do mês com 2 casas');
    assert.ok((await texto(verm)).includes('Ideal: R$ 15,00/dia · projeção R$ 790,00') && (await texto(verm)).includes('(meta R$ 8,00 · categoria) 🟡'), 'ritmo e meta');
    assert.equal(await ev(`[...document.querySelectorAll('${verm} [data-sugestao-tipo]')].map(s => s.dataset.sugestaoTipo + ':' + [...s.querySelectorAll('button')].map(b => b.textContent).join('/')).join(',')`), 'verba:Já fiz/Ignorar,criativo:Pedir criativo/Ignorar,otm:Aprovar/Ignorar', 'botões por tipo');
    await clicar(verm + ' [data-sugestao-tipo=otm] [data-acao=aprovar]');
    assert.ok(await esperar(`(() => { const s = document.querySelector('${verm} [data-sugestao-tipo=otm]'); return /aprovada/i.test(s.textContent) && !!s.querySelector('[data-acao=desfazer]') && !s.querySelector('[data-acao=aprovar]'); })()`), 'Aprovar: vê aprovada e o Desfazer');
    await clicar(verm + ' [data-sugestao-tipo=otm] [data-acao=desfazer]');
    assert.ok(await esperar(`!!document.querySelector('${verm} [data-sugestao-tipo=otm] [data-acao=aprovar]')`), 'Desfazer volta os botões');
    // orçamento pendente: valor sugerido já preenchido; divisão que não soma é recusada na tela; depois confirma
    // sinal do cliente: termômetro + o que ele disse (só quando há dados.cliente)
    assert.equal(await texto(verm + ' .analise-termometro'), '⚠️', 'termômetro de risco no cartão 🔴');
    assert.equal(await ev(`document.querySelector('${verm} .analise-termometro').title`), 'Cliente em risco', 'título do termômetro');
    const sinal = await texto(verm + ' .analise-sinal');
    assert.ok(sinal.includes('O que o cliente sinalizou') && sinal.includes('estamos sem leads') && sinal.includes('mais contatos'), 'linha do sinal com a frase e o que ele quer: ' + sinal);
    assert.equal(await n('#analiseLista .analise-sinal'), 1, 'só o cliente com dados.cliente tem a linha do sinal');
    assert.equal(await n('#analiseLista .analise-termometro'), 1, 'sem dados.cliente, sem termômetro');
    // relação com o cliente (dados.relacao)
    const canc = '#cliente-' + ANALISE.paradoComSugestao;
    assert.equal(await texto(canc + ' .analise-churn'), '🚨', 'churn cancelar');
    assert.equal(await ev(`document.querySelector('${canc} .analise-churn').title`), 'Falou em cancelar', 'título do churn');
    assert.equal(await n(canc + ' .analise-termometro'), 0, 'churn substitui o termômetro');
    assert.equal(await n('#analiseLista .analise-relacao'), 4, 'bloco só nos clientes com relacao');
    const rc = await texto(canc + ' .analise-relacao');
    assert.ok(rc.includes('Relação com o cliente') && rc.includes('Cliente irritado') && rc.includes('Em aberto no grupo') && rc.includes('Reclamou do custo') && rc.includes('Tratar hoje') && rc.includes('Ligar hoje') && rc.includes('Mensagem sugerida') && rc.includes('Plano de retenção') && rc.includes('Reunião de alinhamento'), 'bloco completo do cancelar');
    assert.ok(!rc.includes('Oportunidade'), 'sem oportunidade no cancelar');
    const sat = '#cliente-' + ANALISE.verde;
    assert.equal(await texto(sat + ' .analise-churn'), '🙂', 'churn satisfeito');
    const rs = await texto(sat + ' .analise-relacao');
    assert.ok(rs.includes('🚀 Oportunidade: Propor segunda campanha') && !rs.includes('Plano de retenção') && !rs.includes('Em aberto no grupo'), 'oportunidade só no satisfeito; sem listas vazias');
    assert.equal(await texto('#cliente-' + ANALISE.pendente + ' .analise-churn'), '😐', 'churn neutro');
    assert.equal(await n(verm + ' .analise-relacao'), 0, 'sem relacao, sem bloco');
    assert.equal(await ev(`getComputedStyle(document.querySelector('${canc} .analise-mensagem')).whiteSpace`), 'pre-wrap', 'mensagem mantém quebras');
    await ev("window.__copiado = null; navigator.clipboard.writeText = (t) => { window.__copiado = t; return Promise.resolve(); }");
    await clicar(canc + ' .analise-relacao button');
    assert.ok(await esperar(`document.querySelector('${canc} .analise-relacao button').textContent === 'Copiado ✓'`), 'botão vira Copiado');
    assert.equal(await ev('window.__copiado'), 'Oi, tudo bem?\nVamos conversar hoje.', 'mensagem copiada');
    assert.ok(await esperar(`document.querySelector('${canc} .analise-relacao button').textContent === 'Copiar'`, 30), 'botão volta a Copiar');
    const pendA = '#cliente-' + ANALISE.pendente;
    assert.ok((await texto(pendA + ' .analise-cartao-topo')).includes('💰 orçamento pendente'), 'selo de orçamento pendente');
    assert.equal(await ev(`document.querySelector('${pendA} form.analise-orc [name=valor]').value + '|' + document.querySelector('${pendA} form.analise-orc [name=unidade]').value`), '800|mes', 'sugestão pré-preenchida');
    await ev(`document.querySelector('${pendA}').scrollIntoView()`);
    await shot('13b-analise-orcamento-escuro.png');
    await ev(`(() => { const f = document.querySelector('${pendA} form.analise-orc'); f.querySelector('[name=meta]').value = '500'; f.querySelector('[name=google]').value = '200'; f.requestSubmit(); })()`);
    assert.ok(await esperar("[...document.querySelectorAll('#notificacoes .notificacao.is-erro')].some(x => x.textContent.includes('somar'))"), 'Meta + Google precisa somar');
    await ev(`(() => { const f = document.querySelector('${pendA} form.analise-orc'); f.querySelector('[name=google]').value = '300'; f.querySelector('[name=meta_custo]').value = '12,50'; f.requestSubmit(); })()`);
    assert.ok(await esperar(`(document.querySelector('${pendA} .analise-orc-enviado') || {}).textContent?.includes('R$ 800,00/mês')`), 'orçamento confirmado aparece no cartão');
    assert.equal(await ev(semNull.replace("'rotina'", "'analise'")), true, 'a Análise não mostra null nem undefined');
    await ev("document.querySelectorAll('#notificacoes .notificacao').forEach(x => x.remove()); scrollTo(0, 0)");
    await shot('13-analise-escuro.png');
    await tema('claro');
    await shot('14-analise-claro.png');
    await tema('escuro');
    // Pedir criativo: marca "pedida" e abre o formulário do agente de criativos com cliente, tipo e recado (ângulo) preenchidos
    await clicar(verm + ' [data-sugestao-tipo=criativo] [data-acao=pedir]');
    assert.ok(await esperar("location.pathname === '/agentes/novo' && !!document.querySelector('[data-campo=recado] input')"), 'abre o pedido de criativos');
    assert.equal(await ev("document.getElementById('pedAgente').value + '|' + document.getElementById('pedTipo').value + '|' + document.querySelector('[data-campo=recado] input').value + '|' + document.querySelector('[data-campo=cliente_id] select').value"), 'criativos|imagem|barulho na suspensão antes da viagem|' + ANALISE.vermelho, 'agente, tipo, recado e cliente preenchidos');
    await ir('/agentes/novo?agente=criativos&cliente=' + ANALISE.vermelho + '&tipo=imagem&recado=' + encodeURIComponent('Recado X'));
    assert.ok(await esperar("(document.querySelector('[data-campo=recado] input') || {}).value === 'Recado X'"), 'recado da URL no campo');
    await ir('/analise');
    assert.ok(await esperar(`/pedido/i.test((document.querySelector('${verm} [data-sugestao-tipo=criativo]') || {}).textContent || '')`), 'sugestão de criativo fica pedida');
    // link "Ver análise" nos cartões REVISAR CLIENTE do Quadro (só para quem tem a aba)
    await ir('/');
    await esperar("document.querySelectorAll('.cq-card').length > 0");
    assert.equal(await ev("[...document.querySelectorAll('.cq-card')].every(c => !!c.querySelector('a.ver-analise') === /REVISAR CLIENTE/i.test(c.querySelector('.cq-titulo').textContent)) && [...document.querySelectorAll('a.ver-analise')].every(a => /^\\/analise#cliente-\\d+$/.test(a.getAttribute('href')))"), true, 'Ver análise só nos cartões REVISAR CLIENTE');
    if (new Date().getDay() >= 1 && new Date().getDay() <= 5) assert.ok((await n('.cq-card a.ver-analise')) > 0, 'dia útil: há cartões REVISAR CLIENTE com o link');
    await shot('16-quadro-ver-analise-escuro.png');
    // ---- Minha semana (11/12/2026): o admin abre a semana do gestor, adiciona o inativo na terça e marca "Cliente saiu"
    assert.equal(await ev("(document.getElementById('abrirSemana') || {}).getAttribute && document.getElementById('abrirSemana').getAttribute('href')"), '/semana', 'botão Minha semana na Rotina');
    await ir('/semana?gestor=' + SEMANA.gestor);
    const sCard = (id, dia) => `.semana-coluna[data-dia=${dia}] .semana-card[data-cliente="${id}"]`;
    assert.ok(await esperar(`!!document.querySelector('${sCard(SEMANA.pronto, 'segunda')}')`), 'semana: cliente na coluna SEG');
    assert.equal(await ev("document.querySelector('.menu a.ativo') && document.querySelector('.menu a.ativo').getAttribute('href')"), '/', 'semana fica na aba Rotina');
    assert.equal(await ev("[...document.querySelectorAll('.semana-coluna-titulo')].map(h => h.textContent).join(',')"), 'SEG,TER,QUA,QUI,SEX', 'cinco colunas');
    assert.equal(await texto(sCard(SEMANA.pronto, 'segunda') + ' .semana-selo.is-pronto'), '✅', 'selo ✅ com ID da conta');
    assert.ok((await texto(`#semanaSemDia .semana-card[data-cliente="${SEMANA.semDia}"]`)).includes('⚠️ falta ID da conta'), 'sem dia na faixa "Sem dia", com o aviso do ID');
    assert.equal(await ev(`document.querySelector('#semanaSemDia .semana-card[data-cliente="${SEMANA.semDia}"] .semana-selo a').getAttribute('href')`), '/clientes/' + SEMANA.semDia, 'link para editar o cliente');
    assert.equal(await n('.semana-card[data-cliente="' + SEMANA.inativo + '"]'), 0, 'inativo fora da semana');
    await clicar('[data-adicionar=terca]');
    assert.ok(await esperar("!!document.getElementById('semanaBusca') && document.querySelectorAll('.semana-opcao').length === 3"), 'seletor com os 3 clientes do gestor');
    assert.equal(await texto('.semana-ajuda'), 'Não achou? Cadastre o cliente na aba Clientes primeiro.', 'texto de ajuda do seletor');
    await ev("(() => { const b = document.getElementById('semanaBusca'); b.value = 'inativo'; b.dispatchEvent(new Event('input', { bubbles: true })); })()");
    assert.equal(await ev("[...document.querySelectorAll('.semana-opcao')].filter(o => !o.hidden).map(o => o.dataset.cliente).join(',')"), String(SEMANA.inativo), 'busca filtra');
    await clicar(`.semana-opcao[data-cliente="${SEMANA.inativo}"]`);
    assert.ok((await texto('.semana-aviso')).includes('vai virar Ativo'), 'aviso antes de confirmar');
    assert.equal(await ev("document.querySelector('input[name=turnoAdicionar]:checked').value"), 'tarde', 'turno atual do cliente vem marcado');
    assert.ok((await texto('.semana-janela')).includes('O turno vale para todos os dias deste cliente.'), 'aviso do turno');
    await shot('20-semana-adicionar.png');
    await clicar('[data-janela-ok]');
    assert.ok(await esperar(`!document.querySelector('.semana-janela') && !!document.querySelector('${sCard(SEMANA.inativo, 'terca')}')`), 'cartão aparece na TER');
    await ev("document.querySelectorAll('#notificacoes .notificacao').forEach(x => x.remove())");
    await shot('21-semana-escuro.png');
    // Trocar só o turno: "Mesmo dia" + Tarde; o cartão continua na SEG, agora à tarde
    await clicar(sCard(SEMANA.pronto, 'segunda') + ' [data-acao=trocar]');
    assert.ok(await esperar("!!document.querySelector('.semana-janela select[name=para_dia]')"), 'diálogo Trocar');
    assert.equal(await ev("document.querySelector('.semana-janela select[name=para_dia] option').textContent"), 'Mesmo dia (Segunda), só o turno', 'opção mesmo dia');
    await ev("(() => { const s = document.querySelector('.semana-janela select[name=para_dia]'); s.value = 'segunda'; s.dispatchEvent(new Event('change', { bubbles: true })); document.querySelector('input[name=turnoTrocar][value=tarde]').click(); })()");
    await clicar('[data-janela-ok]');
    assert.ok(await esperar(`!document.querySelector('.semana-janela') && (document.querySelector('${sCard(SEMANA.pronto, 'segunda')} .semana-card-turno') || {}).textContent === 'Tarde'`), 'turno trocado sem trocar o dia');
    await clicar(sCard(SEMANA.inativo, 'terca') + ' [data-acao=saiu]');
    assert.ok(await esperar("!!document.getElementById('semanaMotivo')"), 'diálogo do motivo');
    await clicar('[data-janela-ok]');
    assert.ok(await esperar("(document.querySelector('.semana-janela-erro') || {}).textContent === 'Informe o motivo da saída.'"), 'motivo obrigatório');
    await ev("document.getElementById('semanaMotivo').value = 'Encerrou o contrato'");
    await clicar('[data-janela-ok]');
    assert.ok(await esperar(`!document.querySelector('.semana-janela') && !document.querySelector('.semana-card[data-cliente="${SEMANA.inativo}"]')`), 'Cliente saiu: o cartão some');
    assert.equal(await ev(semNull.replace("'rotina'", "'semana'")), true, 'a semana não mostra null nem undefined');
    // ---- Integracoes
    await ir('/integracoes');
    assert.ok((await texto('main')).includes('Integrações') && (await texto('main')).includes('ClickUp'), 'tela de integracoes');
    assert.equal(await ev("['clickup', 'meta', 'google', 'openclaw'].every(id => !!document.getElementById(id)) && !!document.querySelector('#google a[href=\"/integracoes/google/autorizar\"], #google input[name=client_id]')"), true, 'blocos ClickUp, Meta, Google Ads e OpenClaw');
    await shot('11-importar-escuro.png');

    // ---- Tema: escolha fica salva (parte do escuro: o navegador pode abrir claro, conforme o sistema)
    await ev("window.localStorage.setItem('rotina_tema', 'escuro')");
    await ir('/?r=' + Date.now() + '#dia');
    assert.equal(await ev('document.documentElement.dataset.tema'), 'escuro', 'tema escolhido anteriormente e respeitado ao abrir');
    await clicar('.menu [data-theme-toggle]');
    assert.equal(await ev('document.documentElement.dataset.tema'), 'neon', 'trocou para o neon');
    await clicar('.menu [data-theme-toggle]');
    assert.equal(await ev('document.documentElement.dataset.tema'), 'claro', 'trocou para o claro');
    await ir('/clientes');
    assert.equal(await ev('document.documentElement.dataset.tema'), 'claro', 'o tema claro foi lembrado');
    await clicar('.menu [data-theme-toggle]');
    assert.equal(await ev('document.documentElement.dataset.tema'), 'escuro');

    // ---- pesquisa de satisfação do social (página pública, 375x812, sem JS, CSP sem erros)
    await send('Emulation.setDeviceMetricsOverride', { width: 375, height: 812, deviceScaleFactor: 2, mobile: true });
    await ir(`/pesquisa/${PESQUISA.token}`);
    assert.equal(await n('input[name=nota]'), 11, 'pesquisa: 11 botões de nota');
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'pesquisa sem rolagem horizontal no celular');
    await shot('16-pesquisa-celular.png');
    await clicar('input[name=nota][value="8"]');
    await ev("(() => { const t = document.querySelector('textarea[name=falta]'); t.value = 'Mais fotos reais do espaço'; })()");
    await clicar('form button[type=submit]');
    assert.ok(await esperar("document.body.textContent.includes('Obrigado! Sua resposta já chegou para a equipe.')"), 'pesquisa: agradecimento depois de enviar');
    await shot('17-pesquisa-obrigado.png');
    await ir(`/pesquisa/${PESQUISA.token}`);
    assert.equal(await n('input[name=nota]'), 0, 'link respondido não mostra o formulário de novo');

    // ---- Esteira social (10/12/2026): miniatura da arte, selos, resumo do dia e gaveta com histórico (no fim de semana não há "hoje": pula)
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await ir('/esteira?tipo=social');
    if (SOCIAL.dia && await ev("document.getElementById('esteira').dataset.hoje !== ''")) {
      assert.ok(await esperar("[...document.querySelectorAll('img[src^=\"/api/esteira/social/arte/\"]')].some((i) => i.complete && i.naturalWidth > 0)"), 'esteira social: miniatura da arte carregou');
      assert.ok(await ev("[...document.querySelectorAll('.esteira-selo')].some((s) => s.textContent === 'Aguardando aprovação')"), 'selo Aguardando aprovação');
      assert.ok(await ev("[...document.querySelectorAll('.esteira-selo')].some((s) => s.textContent === 'Falta dado')"), 'selo Falta dado');
      assert.ok(await ev("[...document.querySelectorAll('.esteira-selo')].some((s) => s.textContent.startsWith('Parado há'))"), 'selo Parado há N h');
      assert.ok(await ev("document.getElementById('esteiraHoje').textContent.includes('Semana de') && !document.getElementById('esteiraHoje').textContent.includes('null')"), 'faixa do dia: Semana de');
      await shot('18-esteira-social.png');
      await clicar('.esteira-card[data-id="' + SOCIAL.arte + '"]');
      assert.ok(await esperar("!document.getElementById('gaveta').hidden && !!document.querySelector('#gaveta img') && document.getElementById('gaveta').textContent.includes('Semanas anteriores')"), 'gaveta com a arte e Semanas anteriores');
      assert.ok(await ev("document.getElementById('gaveta').textContent.includes('Segunda linha')"), 'gaveta mostra a legenda');
      await shot('19-esteira-social-gaveta.png');
      await ev("document.getElementById('gavetaFundo').click()");
    }

    // ---- celular
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/?r=' + Date.now() + '#dia');
    assert.ok(await esperar("document.querySelector('#rotinaDias strong')"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');
    await shot('12-rotina-celular.png');
    // Análise do dia no celular (largura 400)
    await send('Emulation.setDeviceMetricsOverride', { width: 400, height: 860, deviceScaleFactor: 2, mobile: true });
    await ir('/analise');
    assert.ok(await esperar("document.querySelectorAll('#analiseLista .analise-cartao').length === 5"), 'Análise no celular');
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'Análise sem rolagem horizontal no celular');
    await shot('15-analise-celular.png');
    // Minha semana no celular (375): uma coluna por dia, empilhadas, sem rolagem horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 375, height: 812, deviceScaleFactor: 2, mobile: true });
    await ir('/semana?gestor=' + SEMANA.gestor);
    assert.ok(await esperar("document.querySelectorAll('.semana-coluna').length === 5"), 'semana no celular');
    assert.ok(await ev("(() => { const c = [...document.querySelectorAll('.semana-coluna')].map(x => x.getBoundingClientRect()); return c.every((r, i) => i === 0 || r.top > c[i - 1].top); })()"), 'colunas empilhadas no celular');
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'semana sem rolagem horizontal no celular');
    await shot('22-semana-celular.png');

    assert.equal((await fetch(BASE + '/api/tarefas')).status, 401, 'a API exige login');
    assert.deepEqual(erros, [], 'sem erros de JavaScript/console: ' + erros.join(' / '));
    console.log('PASS: Rotina no navegador (login, rotina, tarefas, quadro, automacoes, clientes, integracoes, temas, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
