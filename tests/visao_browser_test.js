// Painel da Visao geral no navegador (Edge headless via CDP): node tests/visao_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo). SHOT=pasta salva prints (claro e escuro).
// PORTA_TESTE (padrão 8264) e PORTA_CDP (padrão 9395) evitam as portas dos outros testes de navegador.
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
const PORTA = Number(process.env.PORTA_TESTE || 8264);
const CDP = Number(process.env.PORTA_CDP || 9395);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-visao-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Gabi e o dono: churn, onboarding, analises, pedidos, posts e tarefas para encher os quadros
  const arqSeed = path.join(dados, 'seed-visao.php');
  fs.writeFileSync(arqSeed, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
require '${RAIZ.replace(/\\/g, '/')}/tests/helpers.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$chefe = $n->auth->buscar($n->auth->criar('Chefe Teste', 'chefe', '1', 'admin'));
$gabi = $n->auth->buscar($n->auth->criar('Gabi Gestora', 'gabi', '1', 'gestor'));
$hoje = new DateTimeImmutable(); $ini = $hoje->modify('first day of this month'); $iso = $hoje->format(DATE_ATOM);
$ids = [];
for ($i = 1; $i <= 14; $i++) { $ids[] = $n->clientes->criar($gabi, ['nome' => 'CLIENTE COM NOME COMPRIDO DE TESTE ' . $i, 'dias' => ['segunda'], 'turno' => 'manha', 'status' => $i === 3 ? 'alerta' : 'ativo']); }
pn_ins($pdo, 'metas_carteira', ['data' => $hoje->modify('first day of this month')->modify('-3 months')->format('Y-m-d'), 'cliente_id' => $ids[0], 'gestor_id' => $gabi['id']]);
foreach ([0, 1, 2, 3] as $m) { $d = $ini->modify('-' . $m . ' months');
  for ($k = 0; $k <= $m; $k++) { pn_ins($pdo, 'metas_churn', ['cliente_id' => $ids[$k], 'gestor_id' => $gabi['id'], 'mes' => $d->format('Y-m'), 'desde' => $d->format('Y-m-d'), 'estado' => $k ? 'comercial' : 'pendente', 'observacao' => 'Cliente fechou a loja']); }
  for ($k = 0; $k < 4 - $m; $k++) { $pdo->prepare('INSERT OR REPLACE INTO meta (chave, valor) VALUES (?, ?)')->execute(['onboarding:' . $ids[$m * 3 + $k], json_encode(['feito_em' => $d->format(DATE_ATOM)])]); } }
foreach ($ids as $i => $c) { foreach ([3, 1, 0] as $d) { pn_analise($pdo, $c, $hoje->modify('-' . $d . ' days')->format('Y-m-d'), ['vermelho', 'amarelo', 'verde', 'verde', 'cinza'][$i % 5]); } }
foreach ([['criativos', 'criativos', 9], ['criativos', 'video', 4], ['dev_sites', 'lp_nova', 3], ['gestor_trafego', 'campanha_meta', 2]] as [$ag, $tp, $q]) { for ($k = 0; $k < $q; $k++) {
  $p = pn_pedido($pdo, $ag, ['para_aprovacao', 'falta_informacao', 'fazendo', 'concluido'][$k % 4], $ids[$k], ['tipo' => $tp, 'prazo' => $hoje->modify(($k - 3) . ' days')->format('Y-m-d')]);
  pn_entrega($pdo, $p, min($hoje, $ini->modify('+' . ($k * 3) . ' days'))->format(DATE_ATOM)); } }
foreach (['a_produzir', 'aprovacao', 'aprovacao', 'falta_dado', 'agendado', 'publicado', 'publicado'] as $k => $et) { pn_cartao($pdo, 'social', $ids[$k], $et, ['semana' => Esteira::semanaDe($k === 1 ? $hoje->modify('-7 days') : $hoje), 'etapa_em' => $iso]); }
pn_ins($pdo, 'pesquisas_social', ['cliente_id' => $ids[0], 'mes' => $hoje->format('Y-m'), 'token' => 'x', 'criada_em' => $iso, 'nota' => 9, 'respondida_em' => $iso]);
for ($k = 0; $k < 33; $k++) { $n->tarefas->criar($gabi, ['titulo' => 'Tarefa atrasada ' . $k, 'prazo' => $hoje->modify('-' . ($k + 1) . ' days')->format('Y-m-d'), 'responsavel_id' => $gabi['id']]); }
echo 'ok';
`);
  const s = spawnSync('php', [...EXT, arqSeed], { env, encoding: 'utf8' });
  assert.ok(s.stdout.endsWith('ok'), 'seed do painel: ' + s.stdout + s.stderr);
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
      if (d.method === 'Log.entryAdded' && d.params.entry.level === 'error' && !/favicon|metas\/resumo/.test(String(d.params.entry.url))) /* sem carteira, Metas responde 403 */ erros.push('log: ' + d.params.entry.text + ' ' + d.params.entry.url);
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
      fs.writeFileSync(path.join(process.env.SHOT, nome), Buffer.from((await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: await ev("({ x: 0, y: 0, width: innerWidth, height: document.documentElement.scrollHeight, scale: 1 })") })).result.data, 'base64'));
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

    await entrar('chefe');
    await ir('/visao-geral');
    assert.equal(await ev("getComputedStyle(document.querySelector('.pn-filtros button[type=submit]')).display"), 'none', 'com JS nao precisa do Aplicar');
    const filtros = () => ev("[...document.querySelectorAll('.pn-filtros .selecao button')].map((c) => Math.round(c.getBoundingClientRect().width)).filter((l) => l >= 120).length");
    assert.equal(await filtros(), 2, 'filtros de mes e gestor aparecem');
    assert.equal(await ev("document.querySelectorAll('.pn-quadro').length"), 6);
    // dica no mouse e no teclado
    await ev("document.querySelector('#pn-movimento').scrollIntoView()");
    await sleep(300);
    const r = JSON.parse(await ev("(() => { const b = document.querySelector('#pn-movimento .gr-marca').getBoundingClientRect(); return JSON.stringify({ x: b.left + b.width / 2, y: b.top + b.height / 2 }); })()"));
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: r.x, y: r.y });
    assert.ok(await esperar("!document.querySelector('.gr-dica').hidden", 20), 'dica aparece no mouse');
    assert.match(await texto('.gr-dica'), /^[a-zç]{3}\/\d\d · Novos: \d+$/);
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: 5, y: 5 });
    assert.ok(await esperar("document.querySelector('.gr-dica').hidden", 20), 'dica some');
    await ev("document.querySelector('#pn-movimento .gr-marca:last-of-type').focus({ preventScroll: true })");
    assert.ok(await esperar("!document.querySelector('.gr-dica').hidden", 20), 'dica aparece no teclado');
    // links do numero e lista de pendencias
    await ev("document.querySelector('#pn-pendencias .pn-grupo summary').click()");
    assert.match(await texto('#pn-pendencias .pn-grupo[open]'), /venceu há/);
    await ev("document.activeElement.blur()");
    for (const t of ['escuro', 'claro', 'neon']) { await tema(t); await sleep(200); await shot(`visao-${t}.png`); }
    // filtros
    const mes = await ev("document.querySelector('[name=mes]').options[1].value");
    await ev(`(() => { const s = document.querySelector('[name=mes]'); s.value = '${mes}'; s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    assert.ok(await esperar(`location.search.includes('mes=${mes}') && document.readyState === 'complete'`), 'trocar o mes recarrega');
    assert.equal(await ev("document.querySelector('[name=mes]').value"), mes);
    // celular
    await send('Emulation.setDeviceMetricsOverride', { width: 375, height: 812, deviceScaleFactor: 1, mobile: true });
    for (const t of ['escuro', 'claro', 'neon']) {
      await ir('/visao-geral'); await tema(t); await sleep(200);
      assert.ok(await ev('document.documentElement.scrollWidth <= 375'), 'sem rolagem lateral no celular: ' + await ev('document.documentElement.scrollWidth'));
    }
    assert.equal(await filtros(), 2, 'filtros aparecem no celular');
    await shot('visao-celular.png');
    assert.deepEqual(erros, [], 'sem erro no console');
    console.log('PASS: Visao geral no navegador (dica, filtro, temas, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
