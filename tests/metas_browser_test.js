// Teste de ponta a ponta da faixa das Metas no topo da Rotina (Edge headless via CDP): node tests/metas_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo com as metas ligadas).
// SHOT=pasta salva prints (escuro e claro). PORTA_TESTE (padrão 8261) e PORTA_CDP (padrão 9392) evitam as portas dos outros testes.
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
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-metas-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // ajudante PHP: "evento" grava um ajuste de XP novo para o admin; "desligar" desliga as metas
  const ajudante = path.join(dados, 'metas-ajudante.php');
  fs.writeFileSync(ajudante, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn());
$acao = $argv[1] ?? '';
if ($acao === 'evento') { $n->metas->ajustar($adm, (int) $adm['id'], 40, 'Teste do navegador', new DateTimeImmutable()); }
if ($acao === 'desligar') { $n->metas->salvarRegras($adm, ['ligado' => false], new DateTimeImmutable()); }
echo json_encode(['admin' => (int) $adm['id'], 'regras' => $n->metas->regras()['ligado']]);
`);
  const rodar = (acao) => {
    const s = spawnSync('php', [...EXT, ajudante, acao], { env, encoding: 'utf8' });
    const r = JSON.parse(s.stdout.trim().split('\n').pop() || 'null');
    assert.ok(r && r.admin > 0, 'ajudante ' + acao + ': ' + s.stdout + s.stderr);
    return r;
  };
  const INFO = rodar('');
  assert.equal(INFO.regras, true, 'o seed liga as metas');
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
    // espera a página nova (não a anterior, que já estava "complete"): a primeira carga pode demorar com o tick do servidor
    const ir = async (url) => {
      await ev('window.__velha = true');
      await send('Page.navigate', { url: BASE + url });
      await sleep(250);
      await esperar("!window.__velha && document.readyState === 'complete'", 120);
    };
    const texto = (sel) => ev(`(document.querySelector(${JSON.stringify(sel)}) || {}).textContent || ''`);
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
      assert.ok(await esperar("!!document.querySelector('.menu .marca')"), 'menu carregou (' + email + ' em ' + (await ev('location.href + " " + document.body.innerText.slice(0, 300)')) + ')');
    };
    const sair = async () => { await ev("document.querySelector('form[action=\"/logout\"]').requestSubmit()"); assert.ok(await esperar("location.pathname === '/login'"), 'saiu'); };
    await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

    // ---- admin: a faixa aparece no topo da Rotina, no lugar do XP do dia
    await entrar('admin');
    await ev("window.localStorage.setItem('rotina_tema', 'escuro')");
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#rotinaDias #metasFaixa')"), 'faixa das metas dentro da barra do dia');
    const faixa = await texto('#metasFaixa');
    assert.ok(faixa.includes('XP no mês'), 'pílula de XP do mês: ' + faixa);
    assert.ok(faixa.includes('Obrigatório da semana:'), 'obrigatório da semana: ' + faixa);
    assert.ok(faixa.includes('Temporada de teste'), 'selo de temporada de teste (dezembro): ' + faixa);
    assert.equal(await ev("document.querySelectorAll('#metasFaixa .metas-degrau').length"), 4, '4 degraus na escada');
    assert.equal(await ev("[...document.querySelectorAll('#metasFaixa .metas-degrau')].map(d => d.querySelector('.metas-medalha').textContent).join('')"), '🥉🥈🥇💎', 'medalhas na ordem');
    assert.ok((await texto('#metasFaixa .metas-degrau')).includes('Bronze'), 'limiar com o nome do degrau');
    assert.equal(await ev("document.querySelectorAll('#metasFaixa .metas-degrau.is-ok').length >= 1 && !!document.querySelector('#metasFaixa .metas-degrau.is-prox')"), true, 'degrau atingido aceso e o próximo pulsando');
    assert.equal(await ev("!document.querySelector('#rotinaDias .gamer-xp') && !!document.querySelector('#rotinaDias .gamer-anel') && document.querySelector('#rotinaDias small').textContent.endsWith('concluídos')"), true, 'sem o XP do dia; o anel e "x de y concluídos" continuam');
    assert.equal(await ev("!!document.querySelector('#metasFaixa .gamer-ganho')"), false, 'primeira carga não anima nada');
    assert.equal(await ev(`window.localStorage.getItem('metas:visto:${INFO.admin}') !== null`), true, 'guarda o último evento visto');
    await sleep(400);
    await shot('task-7-escuro.png');
    await tema('claro'); await sleep(200);
    assert.equal(await ev("getComputedStyle(document.querySelector('#metasFaixa .metas-xp')).color !== getComputedStyle(document.querySelector('#metasFaixa .metas-xp')).backgroundColor"), true, 'tema claro legível');
    await shot('task-7-claro.png');
    await tema('neon'); await sleep(200);
    await shot('task-7-neon.png');
    await tema('escuro');

    // ---- ponto novo: concluir uma tarefa (checklist do Quadro) recarrega o resumo e o "+XP" sobe
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#metasFaixa') && !!document.querySelector('#tarefas .qc-certo[aria-pressed=false]')"), 'faixa e checklist do Quadro carregados');
    assert.equal(await ev("!!document.getElementById('metasFaixa').offsetParent && document.getElementById('metasFaixa').getBoundingClientRect().height < 110"), true, 'faixa visível e baixa no topo do Quadro: ' + (await ev("document.getElementById('metasFaixa').getBoundingClientRect().height")));
    const xpAntes = await texto('#metasFaixa .metas-xp b');
    assert.equal(await ev("!!document.querySelector('#metasFaixa .gamer-ganho')"), false, 'sem ponto novo, nada sobe');
    rodar('evento');
    await ev("document.querySelector('#tarefas .qc-certo[aria-pressed=false]').click()");
    assert.ok(await esperar("(() => { const g = document.querySelector('#metasFaixa .gamer-ganho'); return !!g && g.textContent.includes('XP'); })()", 40), '"+XP" sobe depois de concluir uma tarefa');
    assert.ok((await texto('#metasFaixa .gamer-ganho')).includes('+40 XP · Teste do navegador'), 'com o motivo: ' + (await texto('#metasFaixa .gamer-ganho')));
    // durante toda a subida o "+XP" fica dentro da faixa e não cobre o título do dia, o anel nem "x de y concluídos"
    const sobrepoe = `(() => {
      const g = document.querySelector('#metasFaixa .gamer-ganho'); if (!g) return 'ok';
      const r = g.getBoundingClientRect(), f = document.getElementById('metasFaixa').getBoundingClientRect();
      if (r.top < f.top - 1 || r.bottom > f.bottom + 1) return 'fora da faixa: ' + r.top + '/' + f.top;
      const cruza = (b) => !(r.right <= b.left || r.left >= b.right || r.bottom <= b.top || r.top >= b.bottom);
      const t = [...document.querySelectorAll('#rotinaDias > :not(#metasFaixa)')].find((x) => cruza(x.getBoundingClientRect()));
      return t ? 'cobre ' + (t.className || t.tagName) : 'ok';
    })()`;
    for (let i = 0; i < 10; i++) {
      assert.equal(await ev(sobrepoe), 'ok', '"+XP" não cobre a linha do dia (amostra ' + i + ')');
      if (i === 3) await shot('task-7-ganho.png');
      await sleep(120);
    }
    assert.ok(await esperar(`document.querySelector('#metasFaixa .metas-xp b').textContent !== ${JSON.stringify(xpAntes)}`, 40), 'o XP do mês subiu');
    // o mesmo ponto não anima de novo depois de recarregar a página
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#metasFaixa')"));
    await sleep(500);
    assert.equal(await ev("!!document.querySelector('#metasFaixa .gamer-ganho')"), false, 'ponto já visto não anima de novo');

    // ---- celular sem rolagem horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#metasFaixa')"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');
    await shot('task-7-celular.png');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await sair();

    // ---- gestora com as metas ligadas vê a própria faixa
    await entrar('ana');
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#metasFaixa')"), 'gestora vê a faixa com as metas ligadas');
    assert.ok((await texto('#metasFaixa')).includes('XP no mês'));
    // metas desligadas: a gestora não vê a faixa
    rodar('desligar');
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#rotinaDias strong')"), 'a rotina carregou');
    await sleep(800);
    assert.equal(await ev("!!document.querySelector('#metasFaixa')"), false, 'metas desligadas: sem faixa para a gestora');

    assert.deepEqual(erros, [], 'sem erros de JavaScript/console: ' + erros.join(' / '));
    console.log('PASS: faixa das Metas no navegador (XP do mês, escada, +XP ao concluir, ponto visto, celular, gestora, desligada)');
  } finally {
    // no Windows o Edge sobrevive ao kill (o processo lançado entrega para outro): fecha pelo navegador e, por garantia,
    // mata quem usa a pasta temporária deste teste (senão a porta do CDP fica presa e a próxima rodada fala com o Edge velho)
    try { if (ws && ws.readyState === 1) ws.send(JSON.stringify({ id: 999999, method: 'Browser.close' })); } catch {}
    await sleep(300);
    if (process.platform === 'win32') {
      spawnSync('powershell', ['-NoProfile', '-Command', `Get-CimInstance Win32_Process -Filter "Name='msedge.exe'" | Where-Object { $_.CommandLine -like '*${path.basename(dados)}*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }`], { stdio: 'ignore' });
    }
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
