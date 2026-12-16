// Teste de ponta a ponta da aba Sites (Edge headless via CDP): node tests/sites_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo). SHOT=pasta salva prints (claro e escuro).
// PORTA_TESTE (padrão 8241) e PORTA_CDP (padrão 9372) evitam a porta do browser_test.js.
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
const PORTA = Number(process.env.PORTA_TESTE || 8251);
const CDP = Number(process.env.PORTA_CDP || 9382);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-sites-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Sites: 3 clientes do admin com LP (um em Falta dado com 1 pendência, um em Prévia com link, um em Confirmar) e 1 da gestora Gabi.
  const seedSites = path.join(dados, 'seed-sites.php');
  fs.writeFileSync(seedSites, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn());
$gabi = $n->auth->buscar($n->auth->criar('Gabi Gestora', 'gabi', '1', 'gestor'));
$n->auth->definirAbas((int) $gabi['id'], ['rotina', 'sites']);
$lp = array_column($n->clientes->entregaveis(), 'id', 'nome')['Tráfego + LP'];
$a = $n->clientes->criar($adm, ['nome' => 'OFICINA FALTA', 'entregaveis' => $lp]);
$b = $n->clientes->criar($adm, ['nome' => 'OFICINA PREVIA', 'entregaveis' => $lp]);
$c = $n->clientes->criar($adm, ['nome' => 'OFICINA ANTIGA', 'entregaveis' => $lp]);
$d = $n->clientes->criar($gabi, ['nome' => 'CLIENTE DA GABI', 'entregaveis' => $lp]);
$sa = $n->sites->adicionar($a, true); $n->sites->pendencias($sa, [['texto' => 'Número de WhatsApp com DDD', 'quem' => 'gestor']]); $n->sites->moverEscritorio($sa, 'falta_dado', 'falta WhatsApp');
$sb = $n->sites->adicionar($b, true, new DateTimeImmutable("-5 days")); $n->sites->moverEscritorio($sb, 'em_producao'); $n->sites->dados($sb, ['previa' => 'https://oficina-previa.vercel.app', 'gtm' => 'GTM-AB12CD3']); $n->sites->moverEscritorio($sb, 'previa', 'prévia pronta');
$n->sites->adicionar($c, false);
$n->sites->adicionar($d, true);
echo json_encode(['ok' => 1]);
`);
  const s = spawnSync('php', [...EXT, seedSites], { env, encoding: 'utf8' });
  assert.ok(s.stdout.includes('"ok"'), 'seed dos sites: ' + s.stdout + s.stderr);
  const php = spawn('php', [...EXT, '-S', `127.0.0.1:${PORTA}`, '-t', path.join(RAIZ, 'public'), path.join(RAIZ, 'public', 'router.php')], { env, stdio: 'ignore' });
  const edge = spawn(EDGE, [...EXTRA_NAV, '--headless=new', `--remote-debugging-port=${CDP}`, '--window-size=1440,1000', '--user-data-dir=' + path.join(dados, 'edge'), 'about:blank'], { stdio: 'ignore' });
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
    const preencher = (campos) => ev(Object.entries(campos).map(([nome, v]) => `(()=>{const e=document.querySelector('form [name=${nome}]'); if(e){ e.value=${JSON.stringify(v)}; }})()`).join(';'));
    const shot = async (nome) => {
      if (!process.env.SHOT) return;
      fs.mkdirSync(process.env.SHOT, { recursive: true });
      fs.writeFileSync(path.join(process.env.SHOT, nome), Buffer.from((await send('Page.captureScreenshot', { format: 'png' })).result.data, 'base64'));
    };
    const tema = (t) => ev(`document.documentElement.dataset.tema = ${JSON.stringify(t)}`);
    const entrar = async (email) => {
      await ir('/login');
      await preencher({ email, senha: '1' });
      await ev("document.querySelector('form').requestSubmit()");
      assert.ok(await esperar("location.pathname !== '/login'"), 'entrou como ' + email);
      assert.ok(await esperar("!!document.querySelector('.menu .marca')"), 'menu carregou');
    };
    const sair = async () => { await ev("document.querySelector('form[action=\"/logout\"]').requestSubmit()"); assert.ok(await esperar("location.pathname === '/login'"), 'saiu'); };
    await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });

    const card = (nome) => `[...document.querySelectorAll('.sites-cartao')].find((c) => c.textContent.includes(${JSON.stringify(nome)}))`;
    const colunaDe = (nome) => ev(`(${card(nome)} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') || ''`);

    // ---- admin: quadro com as colunas, prazo e links
    await entrar('admin');
    await ir('/sites');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 4"), 'admin vê os 4 sites');
    assert.equal(await colunaDe('OFICINA FALTA'), 'Falta dado');
    assert.equal(await colunaDe('OFICINA PREVIA'), 'Prévia com o gestor');
    assert.equal(await colunaDe('OFICINA ANTIGA'), 'Confirmar');
    assert.ok((await ev(`${card('OFICINA FALTA')}.textContent`)).includes('Pausado'), 'falta dado: prazo pausado');
    assert.ok((await ev(`${card('OFICINA PREVIA')}.textContent`)).includes('Faltam 2 dias'), 'prazo de 7 dias (entrou na fila há 5 dias)');
    assert.equal(await ev(`${card('OFICINA PREVIA')}.querySelector('a').href`), 'https://oficina-previa.vercel.app/', 'link da prévia');
    await shot('sites-admin.png');

    // responder pendência
    await ev(`${card('OFICINA FALTA')}.querySelector('.sites-pendencia textarea').value = '(18) 99999-0000'`);
    await ev(`${card('OFICINA FALTA')}.querySelector('.sites-pendencia button').click()`);
    assert.ok(await esperar(`(${card('OFICINA FALTA')} || {}).textContent?.includes('Sua resposta: (18) 99999-0000')`), 'resposta aparece no cartão');

    // pedir ajuste (pede texto)
    await ev(`[...${card('OFICINA PREVIA')}.querySelectorAll('.sites-acoes button')].find((b) => b.textContent === 'Pedir ajuste').click()`);
    assert.ok(await esperar(`!!${card('OFICINA PREVIA')}.querySelector('textarea[data-acao=pedir_ajuste]')`), 'abre o campo do ajuste');
    await ev(`${card('OFICINA PREVIA')}.querySelector('textarea[data-acao=pedir_ajuste]').value = 'Trocar a foto do topo'`);
    await ev(`[...${card('OFICINA PREVIA')}.querySelectorAll('.sites-texto button')].find((b) => b.textContent === 'Enviar').click()`);
    assert.ok(await esperar(`(${card('OFICINA PREVIA')} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') === 'Ajuste'`), 'foi para Ajuste');

    // fazer o site (confirmação)
    await ev(`[...${card('OFICINA ANTIGA')}.querySelectorAll('.sites-acoes button')].find((b) => b.textContent === 'Fazer o site').click()`);
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'pede confirmação');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar(`(${card('OFICINA ANTIGA')} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') === 'Na fila'`), 'foi para Na fila');
    assert.ok(await ev(`[...${card('OFICINA FALTA')}.querySelectorAll('.sites-acoes button')].some((b) => b.textContent === 'Incrementar pedido')`), 'Falta dado: botão do briefing');
    assert.ok(!(await ev(`[...${card('OFICINA PREVIA')}.querySelectorAll('.sites-acoes button')].some((b) => b.textContent === 'Incrementar pedido')`)), 'Ajuste/Prévia: sem botão do briefing');
    await sair();

    // ---- gestora: só o cliente dela, e a aba Sites no menu
    await entrar('gabi');
    assert.ok(await ev("!!document.querySelector('.menu a[href=\"/sites\"]')"), 'aba Sites no menu da gestora');
    await ir('/sites');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 1"), 'gestora vê só o dela');
    assert.ok((await texto('.sites-cartao')).includes('CLIENTE DA GABI'));

    // ---- briefing do gestor (16/12/2026): botão "Incrementar pedido", espera de 1 dia útil, GTM conferido
    const gabi = card('CLIENTE DA GABI');
    assert.ok((await ev(`${gabi}.textContent`)).includes('Aguardando briefing até'), 'cartão novo mostra a espera pelo briefing');
    const botaoBriefing = (nome) => `[...${card(nome)}.querySelectorAll('.sites-acoes button')].find((b) => /Incrementar pedido|Editar briefing/.test(b.textContent))`;
    await ev(`${botaoBriefing('CLIENTE DA GABI')}.click()`);
    assert.ok(await esperar(`!!${gabi}.querySelector('form.sites-briefing')`), 'abre o formulário do briefing');
    await ev(`(() => { const f = ${gabi}.querySelector('form.sites-briefing'); f.elements.gtm.value = 'GTM-1'; f.elements.topo.value = 'Foto da fachada com o dono'; f.requestSubmit(); })()`);
    assert.ok(await esperar("[...document.querySelectorAll('.notificacao')].some((t) => t.textContent.includes('GTM-XXXXXXX'))"), 'GTM errado: erro claro');
    assert.ok(await ev(`!!${gabi}.querySelector('form.sites-briefing')`), 'o formulário continua aberto depois do erro');
    await ev(`(() => { const f = ${gabi}.querySelector('form.sites-briefing'); f.elements.gtm.value = 'gtm-zz99yy8'; f.elements.referencias.value = 'https://instagram.com/exemplo'; f.requestSubmit(); })()`);
    assert.ok(await esperar(`!${card('CLIENTE DA GABI')}.querySelector('form.sites-briefing') && ${card('CLIENTE DA GABI')}.textContent.includes('GTM-ZZ99YY8')`), 'salvou e mostra o briefing com o GTM normalizado');
    assert.ok(!(await ev(`${card('CLIENTE DA GABI')}.textContent`)).includes('Aguardando briefing'), 'com briefing a espera some');
    assert.ok((await ev(`${card('CLIENTE DA GABI')}.textContent`)).includes('Briefing do gestor'));
    await ev(`${botaoBriefing('CLIENTE DA GABI')}.click()`);
    assert.equal(await ev(`${card('CLIENTE DA GABI')}.querySelector('form.sites-briefing').elements.topo.value`), 'Foto da fachada com o dono', 'reabrir traz o que já foi salvo');
    await ev(`[...${card('CLIENTE DA GABI')}.querySelectorAll('form.sites-briefing button')].find((b) => b.textContent === 'Cancelar').click()`);
    assert.ok(await esperar(`!${card('CLIENTE DA GABI')}.querySelector('form.sites-briefing')`), 'Cancelar fecha');
    // o que foi digitado sobrevive ao recarregamento do quadro (ex.: marcar "Mostrar Não fazer")
    await ev(`${botaoBriefing('CLIENTE DA GABI')}.click()`);
    await ev(`${card('CLIENTE DA GABI')}.querySelector('form.sites-briefing').elements.outras.value = 'Rascunho ainda não salvo'`);
    await ev(`document.activeElement && document.activeElement.blur(); document.getElementById('sitesTodos').click()`);
    await sleep(800);
    assert.ok(await esperar(`(${card('CLIENTE DA GABI')}.querySelector('form.sites-briefing') || {elements:{outras:{}}}).elements.outras.value === 'Rascunho ainda não salvo'`), 'rascunho mantido depois de recarregar');
    await ev(`[...${card('CLIENTE DA GABI')}.querySelectorAll('form.sites-briefing button')].find((b) => b.textContent === 'Cancelar').click()`);
    await ev(`document.getElementById('sitesTodos').click()`);

    // ---- celular sem rolagem horizontal da página (o quadro rola por dentro)
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/sites');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 1"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');

    // o 422 do GTM errado é provocado de propósito no teste do briefing
    const reais = erros.filter((e) => !(e.includes('422') && e.includes('/briefing')));
    assert.deepEqual(reais, [], 'sem erros de JavaScript/console: ' + reais.join(' / '));
    console.log('PASS: aba Sites no navegador (quadro, prazo, pendência, ajuste, fazer o site, briefing do gestor, gestora só vê o dela, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
