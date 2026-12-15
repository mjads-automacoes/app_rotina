// Teste de ponta a ponta da aba Perfil Google (Edge headless via CDP): node tests/google_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo). SHOT=pasta salva prints (claro e escuro).
// PORTA_TESTE (padrão 8261) e PORTA_CDP (padrão 9392) evitam as portas do browser_test.js e do sites_browser_test.js.
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
const PORTA = Number(process.env.PORTA_TESTE || 8261);
const CDP = Number(process.env.PORTA_CDP || 9392);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-google-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Perfil Google: OFICINA PROPOSTA (admin, 2 itens + 1 pendência), OFICINA FILA (admin), OFICINA ANTIGA (fora da esteira) e 1 da gestora Gabi.
  const seedGoogle = path.join(dados, 'seed-google.php');
  fs.writeFileSync(seedGoogle, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn());
$gabi = $n->auth->buscar($n->auth->criar('Gabi Gestora', 'gabi', '1', 'gestor'));
$n->auth->definirAbas((int) $gabi['id'], ['rotina', 'google']);
$a = $n->clientes->criar($adm, ['nome' => 'OFICINA PROPOSTA']);
$b = $n->clientes->criar($adm, ['nome' => 'OFICINA FILA']);
$n->clientes->criar($adm, ['nome' => 'OFICINA ANTIGA']);
$d = $n->clientes->criar($gabi, ['nome' => 'CLIENTE DA GABI']);
$itens = [['id' => 'descricao', 'titulo' => 'Descrição', 'texto' => 'Oficina mecânica em Birigui.', 'modo' => 'api'], ['id' => 'nome', 'titulo' => 'Nome do negócio', 'texto' => 'Manter o nome real.', 'modo' => 'manual']];
$ga = $n->perfilGoogle->adicionar($a); $n->perfilGoogle->proposta($ga, $itens); $n->perfilGoogle->pendencias($ga, [['texto' => 'Horário de funcionamento (dias e horas)', 'quem' => 'gestor']]); $n->perfilGoogle->moverEscritorio($ga, 'proposta', 'proposta pronta');
$n->perfilGoogle->adicionar($b);
$gd = $n->perfilGoogle->adicionar($d); $n->perfilGoogle->proposta($gd, $itens); $n->perfilGoogle->moverEscritorio($gd, 'proposta');
echo json_encode(['ok' => 1]);
`);
  const s = spawnSync('php', [...EXT, seedGoogle], { env, encoding: 'utf8' });
  assert.ok(s.stdout.includes('"ok"'), 'seed do perfil google: ' + s.stdout + s.stderr);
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
    const botao = (nome, rotulo) => `[...${card(nome)}.querySelectorAll('.sites-acoes button')].find((b) => b.textContent === ${JSON.stringify(rotulo)})`;

    // ---- admin: quadro, proposta aberta, copiar, marcar item, pendência, Apliquei e Conferi, pôr na esteira
    await entrar('admin');
    assert.ok(await ev("!!document.querySelector('.menu a[href=\"/google\"]')"), 'aba Perfil Google no menu do admin');
    await ir('/google');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 3"), 'admin vê os 3 perfis');
    assert.equal(await colunaDe('OFICINA PROPOSTA'), 'Proposta pronta');
    assert.equal(await colunaDe('OFICINA FILA'), 'Na fila');
    assert.ok((await ev(`${card('OFICINA FILA')}.textContent`)).includes('Faltam'), 'prazo no cartão');
    assert.ok(await ev(`${card('OFICINA PROPOSTA')}.querySelector('.google-proposta').open`), 'proposta aberta em Proposta pronta');
    assert.ok((await ev(`${card('OFICINA PROPOSTA')}.textContent`)).includes('Oficina mecânica em Birigui.'), 'texto da descrição');
    assert.ok((await ev(`${card('OFICINA PROPOSTA')}.textContent`)).includes('✋ só manual'), 'item manual marcado');
    assert.equal(await ev(`${card('OFICINA PROPOSTA')}.querySelectorAll('.google-item button').length`), 2, 'Copiar em cada item');
    await ev(`${card('OFICINA PROPOSTA')}.querySelector('[data-item=descricao] input[type=checkbox]').click()`);
    assert.ok(await esperar(`(${card('OFICINA PROPOSTA')} || {}).textContent?.includes('1 de 2 feitos')`), 'marcar item conta como feito');
    await shot('google-admin.png');
    await tema('escuro'); await shot('google-admin-escuro.png'); await tema('claro');

    await ev(`${card('OFICINA PROPOSTA')}.querySelector('.sites-pendencia textarea').value = 'Seg a sex 8h às 18h'`);
    await ev(`${card('OFICINA PROPOSTA')}.querySelector('.sites-pendencia button').click()`);
    assert.ok(await esperar(`(${card('OFICINA PROPOSTA')} || {}).textContent?.includes('Sua resposta: Seg a sex 8h às 18h')`), 'resposta aparece no cartão');

    await ev(`${botao('OFICINA PROPOSTA', 'Apliquei no Google')}.click()`);
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'pede confirmação');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar(`(${card('OFICINA PROPOSTA')} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') === 'Aplicando'`), 'foi para Aplicando');
    await ev(`${botao('OFICINA PROPOSTA', 'Conferi')}.click()`);
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'pede confirmação do Conferi');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar(`(${card('OFICINA PROPOSTA')} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') === 'Otimizado'`), 'foi para Otimizado');

    assert.ok(await esperar("!document.getElementById('googleAdmin').hidden"), 'admin vê o Pôr na esteira');
    await ev(`(()=>{const s=document.querySelector('#googleAdmin select'); s.value=[...s.options].find((o)=>o.textContent==='OFICINA ANTIGA').value;})()`);
    await clicar('#googleAdmin [data-por-na-esteira]');
    assert.ok(await esperar(`(${card('OFICINA ANTIGA')} || {closest(){return null}}).closest('.kanban-coluna')?.getAttribute('aria-label') === 'Na fila'`), 'cliente antigo foi para Na fila');
    await sair();

    // ---- gestora: só o cliente dela, sem o Pôr na esteira
    await entrar('gabi');
    assert.ok(await ev("!!document.querySelector('.menu a[href=\"/google\"]')"), 'aba Perfil Google no menu da gestora');
    await ir('/google');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 1"), 'gestora vê só o dela');
    assert.ok((await texto('.sites-cartao')).includes('CLIENTE DA GABI'));
    assert.ok(await ev("document.getElementById('googleAdmin').hidden"), 'gestora não vê o Pôr na esteira');

    // ---- celular sem rolagem horizontal da página
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/google');
    assert.ok(await esperar("document.querySelectorAll('.sites-cartao').length === 1"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');
    await shot('google-celular.png');

    assert.deepEqual(erros, [], 'sem erros de JavaScript/console: ' + erros.join(' / '));
    console.log('PASS: aba Perfil Google no navegador (quadro, proposta, copiar, marcar item, pendência, Apliquei, Conferi, pôr na esteira, gestora só vê o dela, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
