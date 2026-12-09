// Teste de ponta a ponta da aba Gravações (Edge headless via CDP): node tests/gravacoes_browser_test.js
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
const PORTA = Number(process.env.PORTA_TESTE || 8241);
const CDP = Number(process.env.PORTA_CDP || 9372);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-grav-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados, ROTINA_GOOGLE_CLIENT_ID: 'x', ROTINA_GOOGLE_CLIENT_SECRET: 'y' };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Gravações: o Saulo (videomaker, aba Gravações), BILL BORRACHA e LAVANDERIA do admin (com endereço) na Esteira · Video Maker,
  // e uma agenda do Google lida há 2 horas (desatualizada) com o primeiro turno da manhã ocupado.
  const seedGrav = path.join(dados, 'seed-gravacoes.php');
  fs.writeFileSync(seedGrav, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$pdo = Db::padrao();
$n = Nucleo::montar($pdo);
$adm = $n->auth->buscar((int) $pdo->query("SELECT id FROM usuarios WHERE email = 'admin'")->fetchColumn());
$saulo = $n->auth->buscar($n->auth->criar('Saulo Video', 'saulo', '1', 'gestor'));
$n->auth->definirAbas((int) $saulo['id'], ['video_maker', 'gravacoes']);
$ana = $n->auth->buscar($n->auth->criar('Gestora Grav', 'gestorgrav', '1', 'gestor'));
$n->auth->definirAbas((int) $ana['id'], ['gravacoes']);
$bill = $n->clientes->criar($adm, ['nome' => 'BILL BORRACHA', 'dias' => ['segunda'], 'turno' => 'manha', 'endereco' => 'Rua das Flores, 10, Centro']);
$lav = $n->clientes->criar($adm, ['nome' => 'LAVANDERIA SOL', 'dias' => ['terca'], 'turno' => 'tarde', 'endereco' => 'Av. Brasil, 500']);
$n->esteira->adicionar('video', $bill);
$n->esteira->adicionar('video', $lav);
$tz = new DateTimeZone('America/Sao_Paulo');
$d = new DateTimeImmutable('tomorrow', $tz);
while ((int) $d->format('N') > 5) { $d = $d->modify('+1 day'); }
$n->gravacoes->publicarAgenda([['inicio' => $d->setTime(9, 0)->format(DATE_ATOM), 'fim' => $d->setTime(10, 0)->format(DATE_ATOM)]], new DateTimeImmutable('-2 hours', $tz));
echo json_encode(['bill' => $bill, 'lav' => $lav, 'ocupado' => $d->format('Y-m-d')]);
`);
  const s = spawnSync('php', [...EXT, seedGrav], { env, encoding: 'utf8' });
  const SEED = JSON.parse(s.stdout.trim().split('\n').pop() || 'null');
  assert.ok(SEED && SEED.bill > 0, 'seed das gravações: ' + s.stdout + s.stderr);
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

    // ---- admin: a tela, a agenda desatualizada e a grade
    await entrar('admin');
    await ev("window.localStorage.setItem('rotina_tema', 'escuro')");
    await ir('/gravacoes');
    assert.ok(await esperar("document.querySelectorAll('#gravGrade .grav-turno').length >= 28"), 'grade de 3 semanas x 2 turnos');
    assert.ok((await texto('#gravLido')).includes('Agenda do Saulo lida às'), 'topo: agenda lida às HH:MM: ' + (await texto('#gravLido')));
    assert.equal(await ev('!document.getElementById("gravAviso").hidden'), true, 'faixa amarela visível');
    assert.ok((await texto('#gravAviso')).includes('A agenda do Google não é atualizada desde'), 'texto da faixa');
    assert.ok((await texto('#gravAviso')).includes('O Saulo confirma antes de valer.'), 'texto da faixa (fim)');
    const ocupado = await ev(`(() => { const c = document.querySelector('#gravGrade .grav-turno[data-data="${SEED.ocupado}"][data-turno="manha"]'); return c ? c.className + '|' + c.textContent : ''; })()`);
    assert.ok(ocupado.includes('is-agenda') && ocupado.includes('ocupado'), 'turno ocupado pela agenda fica cinza: ' + ocupado);
    assert.equal(await ev(`document.querySelector('#gravGrade .grav-turno[data-data="${SEED.ocupado}"][data-turno="manha"]').disabled`), true, 'ocupado não é clicável');
    assert.equal(await ev("document.getElementById('gravForm').hidden"), true, 'formulário fechado até clicar num turno');

    // ---- pedir: clica no primeiro turno livre, escolhe BILL, escritório faz o roteiro
    const primeiro = await ev("(() => { const c = document.querySelector('#gravGrade .grav-turno.is-livre'); return c.dataset.data + '|' + c.dataset.turno; })()");
    await clicar('#gravGrade .grav-turno.is-livre');
    assert.equal(await ev("!document.getElementById('gravForm').hidden"), true, 'formulário abre ao clicar no turno livre');
    await ev(`(() => { const s = document.querySelector('#gravForm [name=cliente_id]'); s.value = String(${SEED.bill}); s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    assert.equal(await ev("document.querySelector('#gravForm [name=local]').value"), 'Rua das Flores, 10, Centro', 'local preenchido com o endereço do cliente');
    // sem roteiro: o pedido é recusado com a mensagem
    await ev("document.getElementById('gravForm').requestSubmit()");
    assert.ok(await esperar("!!document.getElementById('notificacoes') && document.getElementById('notificacoes').textContent.includes('roteiro')"), 'avisa que falta o roteiro');
    await ev("(() => { const c = document.querySelector('#gravForm [name=roteiro_escritorio]'); c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); })()");
    assert.equal(await ev("document.querySelector('#gravForm [name=roteiro_link]').disabled"), true, 'marcar "Escritório faz o roteiro" desliga o link');
    await ev("document.getElementById('gravForm').requestSubmit()");
    const [dia, turno] = primeiro.split('|');
    const sel = `#gravGrade .grav-turno[data-data="${dia}"][data-turno="${turno}"]`;
    assert.ok(await esperar(`document.querySelector(${JSON.stringify(sel)}).classList.contains('is-aguardando')`), 'o turno fica amarelo');
    assert.ok((await texto(sel)).includes('BILL BORRACHA'), 'com o nome do cliente: ' + (await texto(sel)));
    assert.equal(await ev("document.getElementById('gravForm').hidden"), true, 'formulário fecha depois de pedir');
    assert.ok((await texto('#gravProximas')).includes('roteiro em produção pelo escritório'), 'próximas: roteiro em produção pelo escritório');
    assert.ok((await texto('#gravProximas')).includes('Cancelar'), 'quem pediu pode cancelar');
    assert.equal(await ev("!!document.getElementById('gravAguardando') && document.getElementById('gravAguardando').closest('section').hidden"), true, 'admin não é o videomaker: sem "Aguardando você"');

    // ---- segundo pedido (LAVANDERIA), para ficar aguardando o Saulo
    const livres = await ev("[...document.querySelectorAll('#gravGrade .grav-turno.is-livre')].slice(0, 2).map(c => c.dataset.data + '|' + c.dataset.turno)");
    const [dia2, turno2] = livres[0].split('|');
    await clicar(`#gravGrade .grav-turno[data-data="${dia2}"][data-turno="${turno2}"]`);
    await ev(`(() => { const s = document.querySelector('#gravForm [name=cliente_id]'); s.value = String(${SEED.lav}); s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    await preencher({ roteiro_link: 'https://docs.google.com/document/d/roteiro-lav', referencia_link: 'https://www.instagram.com/reel/abc' });
    await ev("document.getElementById('gravForm').requestSubmit()");
    assert.ok(await esperar(`document.querySelector('#gravGrade .grav-turno[data-data="${dia2}"][data-turno="${turno2}"]').classList.contains('is-aguardando')`), 'segundo pedido amarelo');

    // ---- Esteira · Video Maker: o cartão do BILL tem o botão "Marcar gravação"
    await ir('/esteira?tipo=video');
    assert.ok(await esperar("document.querySelectorAll('#esteiraQuadro .esteira-card').length >= 2"), 'cartões da esteira de vídeo');
    const botao = await ev(`(() => { const c = [...document.querySelectorAll('#esteiraQuadro .esteira-card')].find(x => x.textContent.includes('BILL BORRACHA')); const a = c && c.querySelector('a.esteira-gravar'); return a ? a.textContent.trim() + '|' + a.getAttribute('href') : ''; })()`);
    assert.equal(botao, `Marcar gravação|/gravacoes?cliente=${SEED.bill}`, 'botão no cartão do BILL');
    await ev(`[...document.querySelectorAll('#esteiraQuadro .esteira-card')].find(x => x.textContent.includes('BILL BORRACHA')).querySelector('a.esteira-gravar').click()`);
    assert.ok(await esperar("location.pathname === '/gravacoes'"), 'leva para /gravacoes');
    assert.equal(await ev('location.search'), `?cliente=${SEED.bill}`);
    assert.ok(await esperar("document.querySelectorAll('#gravGrade .grav-turno').length >= 28"), 'grade carregada');
    await clicar('#gravGrade .grav-turno.is-livre');
    assert.equal(await ev("document.querySelector('#gravForm [name=cliente_id]').value"), String(SEED.bill), '?cliente= pré-seleciona o cliente');
    await sair();

    // ---- Saulo: "Aguardando você", confirma o BILL e recusa nada; a LAVANDERIA fica aguardando para o print
    await entrar('saulo');
    await ir('/gravacoes');
    assert.ok(await esperar("document.querySelectorAll('#gravAguardando .grav-item').length === 2"), 'Saulo vê os 2 pedidos aguardando: ' + (await texto('#gravAguardando')));
    assert.equal(await ev("!document.getElementById('gravAguardando').closest('section').hidden"), true, 'seção "Aguardando você" visível');
    assert.ok((await texto('#gravAguardando')).includes('Recusar'), 'tem Recusar');
    await ev(`[...document.querySelectorAll('#gravAguardando .grav-item')].find(x => x.textContent.includes('BILL BORRACHA')).querySelector('[data-acao=confirmar]').click()`);
    assert.ok(await esperar(`document.querySelector(${JSON.stringify(sel)}).classList.contains('is-confirmada')`), 'o turno fica verde');
    assert.ok((await texto(sel)).includes('BILL BORRACHA'), 'verde com o nome');
    assert.equal(await ev("document.querySelectorAll('#gravAguardando .grav-item').length"), 1, 'sobra a LAVANDERIA');
    // recusar pede motivo
    await ev(`document.querySelector('#gravAguardando [data-acao=recusar]').click()`);
    assert.equal(await ev("!!document.querySelector('#gravAguardando .grav-motivo') && !document.querySelector('#gravAguardando .grav-motivo').hidden"), true, 'recusar pede o motivo');
    await ev(`document.querySelector('#gravAguardando [data-acao=cancelar-motivo]').click()`);
    assert.equal(await ev("document.querySelectorAll('#gravAguardando .grav-item').length"), 1, 'desistir de recusar mantém o pedido');
    // prints nos dois temas
    await tema('claro'); await sleep(150);
    await shot('task-3-claro.png');
    await tema('escuro'); await sleep(150);
    await shot('task-3-escuro.png');

    // ---- Google Agenda: o videomaker vê o botão Conectar; o gestor não vê nada; a faixa do retorno aparece
    await ir('/gravacoes');
    assert.ok(await esperar("!!document.querySelector('#agenda-google a[href=\"/google/conectar\"]')"), 'Saulo vê o botão Conectar meu Google Agenda');
    assert.equal((await texto('#agenda-google a[href="/google/conectar"]')).trim(), 'Conectar meu Google Agenda');
    assert.ok((await texto('#agenda-google')).includes('Conecte seu Google Agenda para a Rotina ver seus horários livres'), 'texto do bloco');
    assert.equal(await ev("document.getElementById('gravGoogleFaixa').hidden"), true, 'sem faixa sem ?google=');
    await ir('/gravacoes?google=conectado');
    assert.ok(await esperar("!document.getElementById('gravGoogleFaixa').hidden"), 'faixa aparece com ?google=conectado');
    assert.equal((await texto('#gravGoogleFaixa')).trim(), 'Agenda conectada. Os horários aparecem em até 5 minutos.');
    await ir('/gravacoes?google=cancelado');
    assert.equal((await texto('#gravGoogleFaixa')).trim(), 'Conexão cancelada.');
    await sair();
    await entrar('gestorgrav');
    await ir('/gravacoes');
    assert.ok(await esperar("document.querySelectorAll('#gravGrade .grav-turno').length >= 28"), 'gestor: grade carregada');
    assert.equal(await ev("(() => { const b = document.getElementById('agenda-google'); return b.hidden || b.children.length === 0; })()"), true, 'gestor não vê o bloco do Google');
    assert.equal(await ev("!!document.querySelector('a[href=\"/google/conectar\"]')"), false, 'gestor sem link de conectar');
    await sair();
    await entrar('saulo');
    // ---- celular sem rolagem horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/gravacoes');
    assert.ok(await esperar("document.querySelectorAll('#gravGrade .grav-turno').length >= 28"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');

    assert.deepEqual(erros, [], 'sem erros de JavaScript/console: ' + erros.join(' / '));
    console.log('PASS: aba Gravações no navegador (grade, agenda desatualizada, pedir, botão na Esteira, confirmar, recusar com motivo, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
