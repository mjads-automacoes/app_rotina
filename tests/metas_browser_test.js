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
$ana = (int) $pdo->query("SELECT id FROM usuarios WHERE email = 'ana'")->fetchColumn();
// Minhas metas (Task 8): um ponto que deu 0 por causa do teto, um negativo e um mês fechado de teste para a Ana
if ($acao === 'extrato') {
  $hoje = (new DateTimeImmutable())->format('Y-m-d');
  $pdo->prepare("INSERT INTO metas_eventos (gestor_id, cliente_id, tipo, ref, xp, motivo, dia, autor_id, criado_em) VALUES (?, NULL, 'tipo_novo_teste', 'teste:tipo', 0, 'Tipo sem rótulo', ?, NULL, ?)")->execute([$ana, $hoje, $hoje . ' 07:59:00']);
  $pdo->prepare("INSERT INTO metas_eventos (gestor_id, cliente_id, tipo, ref, xp, motivo, dia, autor_id, criado_em) VALUES (?, NULL, 'pedido_criativo', 'teste:teto', 0, 'Pedido de criativo · Padaria · teto da semana (8)', ?, NULL, ?)")->execute([$ana, $hoje, $hoje . ' 08:00:00']);
  $pdo->prepare("INSERT INTO metas_eventos (gestor_id, cliente_id, tipo, ref, xp, motivo, dia, autor_id, criado_em) VALUES (?, NULL, 'pedido_cancelado', 'teste:neg', -10, 'Pedido cancelado · Padaria', ?, NULL, ?)")->execute([$ana, $hoje, $hoje . ' 08:01:00']);
  $pdo->prepare("INSERT OR IGNORE INTO metas_meses (mes, gestor_id, xp, base_pct, carteira, degrau, teste, fechado_em) VALUES ('2026-11', ?, 900, 92.5, 4, 'prata', 1, '2026-12-01 00:05:00')")->execute([$ana]);
}
// sobe a Ana (ajuste grande do admin)
if ($acao === 'subir') { $n->metas->ajustar($adm, $ana, (int) ($argv[2] ?? 100), 'Ajuste grande de teste', new DateTimeImmutable()); }
echo json_encode(['admin' => (int) $adm['id'], 'ana' => $ana, 'regras' => $n->metas->regras()['ligado']]);
`);
  const rodar = (acao, ...args) => {
    const s = spawnSync('php', [...EXT, ajudante, acao, ...args.map(String)], { env, encoding: 'utf8' });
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
    let id = 0; const pend = new Map(); const erros = []; let aceitar422 = false;
    ws.onmessage = (m) => {
      const d = JSON.parse(m.data);
      if (d.id && pend.has(d.id)) { pend.get(d.id)(d); pend.delete(d.id); }
      if (d.method === 'Runtime.exceptionThrown') erros.push(d.params.exceptionDetails.text + ' ' + (d.params.exceptionDetails.exception?.description || ''));
      if (d.method === 'Runtime.consoleAPICalled' && d.params.type === 'error') erros.push('console.error: ' + d.params.args.map((a) => a.value || a.description).join(' '));
      // Task 9: os erros de validação esperados (422) do painel do admin não contam
      if (d.method === 'Log.entryAdded' && aceitar422 && String(d.params.entry.text).includes('422')) return;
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
    const sair = async () => { await ir('/conta'); await ev("document.querySelector('form[action=\"/logout\"]').requestSubmit()"); assert.ok(await esperar("location.pathname === '/login'"), 'saiu'); };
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
    // sem carteira (ex.: admin sem clientes): so o aviso; sem degraus nem obrigatorio (14/12/2026)
    await ev(`(() => { const f0 = window.fetch; window.fetch = async (...a) => { const r = await f0(...a); if (String(a[0]).includes('/api/metas/resumo')) { const j = await r.clone().json(); j.sem_carteira = true; return new Response(JSON.stringify(j), { status: 200, headers: { 'Content-Type': 'application/json' } }); } return r; }; document.dispatchEvent(new Event('rotina-atualizar')); })()`);
    assert.ok(await esperar("(() => { const f = document.getElementById('metasFaixa'), e = f && f.querySelector('.metas-escada'); return !!e && e.hidden && f.textContent.includes('Sem clientes na carteira') && !f.querySelector('.metas-base'); })()"), 'sem carteira: só o aviso, sem degraus nem obrigatório');
    await ir('/');
    assert.ok(await esperar("(() => { const e = document.querySelector('#metasFaixa .metas-escada'); return !!e && !e.hidden; })()"), 'com carteira os degraus voltam');
    assert.ok(faixa.includes('Temporada de teste'), 'selo de temporada de teste (dezembro): ' + faixa);
    assert.equal(await ev("document.querySelectorAll('#metasFaixa .metas-degrau').length"), 4, '4 degraus na escada');
    assert.equal(await ev("[...document.querySelectorAll('#metasFaixa .metas-degrau')].map(d => d.querySelector('.metas-medalha').textContent).join('')"), '🥉🥈🥇💎', 'medalhas na ordem');
    assert.ok((await texto('#metasFaixa .metas-degrau')).includes('Bronze'), 'limiar com o nome do degrau');
    assert.equal(await ev("document.querySelectorAll('#metasFaixa .metas-degrau.is-ok').length >= 1 && !!document.querySelector('#metasFaixa .metas-degrau.is-prox')"), true, 'degrau atingido aceso e o próximo pulsando');
    assert.ok(await ev("[...document.querySelectorAll('#metasFaixa .metas-degrau.is-prox small .metas-degrau-nome-curto, #metasFaixa .metas-degrau.is-ok small .metas-degrau-nome-curto')].length >= 1 && (document.querySelector('#metasFaixa .metas-degrau.is-prox small') || {}).textContent.length > 0 && /[A-Za-z]/.test(document.querySelector('#metasFaixa .metas-degrau.is-prox small').textContent)"), 'nome do próximo degrau visível embaixo da medalha');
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
    assert.equal(await ev("!!document.querySelector('.menu a[href=\"/metas\"]') && !document.querySelector('.metas-menu-selo')"), true, 'gestora vê a aba, mas nunca o selo de churn (o seed tem 1 pendente)');
    assert.ok((await texto('#metasFaixa')).includes('XP no mês'));

    // ---- Task 8: aba Minhas metas (medalhão, extrato, histórico) e comemoração ao subir de degrau
    rodar('extrato');
    const chaveDegrau = `Object.keys(localStorage).find((k) => k.startsWith('metas:degrau:${INFO.ana}:'))`;
    await ev(`(() => { const k = ${chaveDegrau}; if (k) localStorage.removeItem(k); })()`); // primeira visita de verdade
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasConteudo .metas-medalhao')"), 'medalhão desenhado');
    assert.equal(await ev("!!document.querySelector('.menu a[href=\"/metas\"]') && document.querySelector('.menu a[href=\"/metas\"] svg').innerHTML !== document.querySelector('.menu a[href=\"/\"] svg').innerHTML"), true, 'ícone próprio de Minhas metas no menu');
    const med = await texto('#metasConteudo .metas-medalhao');
    assert.ok(med.includes('Bronze'), 'medalha do degrau conquistado: ' + med);
    assert.ok(/Faltam [\d.]+ XP para o Prata/.test(med), '"Faltam X XP para o Prata": ' + med);
    assert.ok(med.includes('Obrigatório da semana') && med.includes('do mês') && med.includes('mínimo 90%'), 'base da semana e do mês com o mínimo: ' + med);
    assert.equal(await ev("[...document.querySelectorAll('.metas-contadores [data-contador]')].map((x) => x.dataset.contador).join(',')"), 'criativos,decisoes,churn', 'contadores montados a partir do objeto');
    assert.equal(await ev("document.querySelectorAll('.metas-anel circle').length"), 2, 'anel em SVG (trilho e progresso)');
    assert.ok(await esperar("document.querySelectorAll('.metas-extrato tbody tr').length >= 3"), 'extrato com linhas');
    const zero = await ev("(() => { const l = [...document.querySelectorAll('.metas-extrato tbody tr')].find((x) => x.classList.contains('is-zero')); return l ? l.textContent : ''; })()");
    assert.ok(zero.includes('teto da semana'), 'linha com 0 XP e o motivo do teto: ' + zero);
    assert.equal(await ev("(() => { const l = document.querySelector('.metas-extrato tr.is-zero td.metas-ext-xp'); const n = document.querySelector('.metas-extrato tr.is-neg td.metas-ext-xp'); return !!l && !!n && getComputedStyle(l).color !== getComputedStyle(n).color; })()"), true, '0 XP em cinza e negativo em vermelho');
    const tipos = await ev("[...document.querySelectorAll('.metas-extrato tbody tr td:nth-child(3)')].map((t) => t.textContent).join('|')");
    assert.ok(tipos.includes('Pedido cancelado') && !tipos.includes('pedido_cancelado'), 'pedido cancelado com nome legível: ' + tipos);
    assert.ok(tipos.includes('Tipo novo teste') && !tipos.includes('tipo_novo_teste'), 'tipo sem rótulo legível: ' + tipos);
    assert.equal(await ev("(document.querySelector('.metas-extrato tr.is-neg') || {}).textContent.includes('Pedido cancelado')"), true, 'pedido cancelado negativo em vermelho');
    assert.equal(await ev("[...document.querySelectorAll('#metasMes option')].map((o) => o.value).join(',').includes('2026-11')"), true, 'seletor de mês com o mês fechado');
    const hist = await texto('.metas-historico');
    assert.ok(hist.includes('Prata') && hist.includes('900') && hist.includes('92') && /teste/i.test(hist), 'histórico com degrau, XP, base e selo de teste: ' + hist);
    assert.equal(await ev('!document.querySelector("#metasFesta:not([hidden])")'), true, 'primeira visita só guarda o degrau, sem festa');
    assert.equal(await ev(`localStorage.getItem(${chaveDegrau})`), 'bronze', 'degrau guardado na primeira visita');
    await sleep(1400);
    await shot('task-8-escuro.png');
    await tema('claro'); await sleep(300); await shot('task-8-claro.png');
    await tema('neon'); await sleep(300); await shot('task-8-neon.png');
    await tema('escuro');
    await ev("(() => { const s = document.getElementById('metasMes'); s.value = '2026-11'; s.dispatchEvent(new Event('change')); })()");
    assert.ok(await esperar("(document.querySelector('.metas-extrato') || {}).textContent.includes('Nenhum ponto')"), 'mês fechado sem pontos: extrato vazio');
    // celular: sem rolagem horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/metas');
    assert.ok(await esperar("document.querySelectorAll('.metas-extrato tbody tr').length >= 3"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'Minhas metas sem rolagem horizontal no celular');
    await sleep(1400);
    await shot('task-8-celular.png');
    await ev('window.scrollTo(0, document.querySelector(".metas-extrato").getBoundingClientRect().top + window.scrollY - 120)'); await sleep(300);
    await shot('task-8-celular-extrato.png');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

    // subiu para o Prata: festa uma vez, com confete; clique fecha; recarregar não repete
    rodar('subir', 100);
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasFesta:not([hidden])')"), 'festa ao subir de degrau');
    assert.ok((await texto('#metasFesta')).includes('Você chegou no PRATA!'), 'texto da festa: ' + (await texto('#metasFesta')));
    assert.ok(await ev("document.querySelectorAll('#metasFesta .metas-conf').length > 20"), 'com confete');
    await sleep(700);
    await shot('task-8-festa.png');
    await ev("document.getElementById('metasFesta').click()");
    assert.ok(await esperar("!!document.getElementById('metasFesta').hidden"), 'clique fecha a festa');
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasConteudo .metas-medalhao')"));
    await sleep(600);
    assert.equal(await ev('!document.querySelector("#metasFesta:not([hidden])")'), true, 'recarregar não repete a festa');
    assert.ok((await texto('#metasConteudo .metas-medalhao')).includes('Prata'), 'medalhão no Prata');

    // na Rotina, a faixa dispara a mesma festa quando o degrau sobe durante o uso; sem confete com menos movimento
    await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#metasFaixa')"));
    await sleep(500);
    assert.equal(await ev('!document.querySelector("#metasFesta:not([hidden])")'), true, 'na Rotina, sem subida, sem festa');
    rodar('subir', 100);
    await ev("document.querySelector('.menu a[href=\"/metas\"]').focus()");
    await ev("document.dispatchEvent(new Event('rotina-atualizar'))");
    assert.ok(await esperar("!!document.querySelector('#metasFesta:not([hidden])')"), 'festa na Rotina ao subir para o Ouro');
    assert.ok((await texto('#metasFesta')).includes('Você chegou no OURO!'), 'festa do Ouro: ' + (await texto('#metasFesta')));
    assert.equal(await ev("document.querySelectorAll('#metasFesta .metas-conf').length"), 0, 'sem confete com prefers-reduced-motion');
    await shot('task-8-festa-calma.png');
    await ev("document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))");
    assert.ok(await esperar("!!document.getElementById('metasFesta').hidden"), 'Esc fecha a festa');
    assert.equal(await ev("document.activeElement && document.activeElement.getAttribute('href')"), '/metas', 'fechar a festa devolve o foco para onde estava');
    await send('Emulation.setEmulatedMedia', { features: [] });
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasConteudo .metas-medalhao')"));
    await sleep(600);
    assert.equal(await ev('!document.querySelector("#metasFesta:not([hidden])")'), true, 'Ouro já comemorado na Rotina: a aba não repete');
    // metas desligadas: a gestora não vê a faixa
    rodar('desligar');
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#rotinaDias strong')"), 'a rotina carregou');
    await sleep(800);
    assert.equal(await ev("!!document.querySelector('#metasFaixa')"), false, 'metas desligadas: sem faixa para a gestora');
    await sair();

    // ---- Task 8 · admin: ?gestor= escolhe o participante; vê o medalhão e o extrato dele, sem festa por ele; lugar do painel da Task 9
    await entrar('admin');
    await ir('/metas?gestor=' + INFO.ana);
    assert.ok(await esperar("!!document.querySelector('#metasConteudo .metas-medalhao')"), 'admin vê o medalhão');
    assert.equal(await ev('document.getElementById("metasGestor").value'), String(INFO.ana), 'seletor com a gestora do ?gestor=');
    assert.ok((await texto('#metasResumo')).includes('Ana Souza'), 'resumo com o nome da gestora: ' + (await texto('#metasResumo')));
    assert.ok((await texto('#metasConteudo .metas-medalhao')).includes('Ouro'), 'medalhão da Ana');
    assert.equal(await ev('!document.querySelector("#metasFesta:not([hidden])")'), true, 'admin olhando outra pessoa: sem festa');
    assert.equal(await ev("!!document.getElementById('metasAdmin')"), true, 'lugar do painel do admin (Task 9)');
    await ev(`(() => { const s = document.getElementById('metasGestor'); s.value = '${INFO.admin}'; s.dispatchEvent(new Event('change')); })()`);
    assert.ok(await esperar("(document.getElementById('metasResumo') || {}).textContent.includes('Mateus')"), 'trocou para o admin');
    assert.equal(await ev('new URL(location.href).searchParams.get("gestor")'), String(INFO.admin), 'URL acompanha o seletor');
    assert.ok(await esperar("[...document.querySelectorAll('.metas-extrato tbody tr')].some((l) => l.textContent.includes('Teste do navegador'))"), 'extrato do admin');
    await sleep(1200);
    await shot('task-8-admin.png');


    // ---- Task 9 · painel do admin: churn para classificar, equipe, pedidos sem vínculo, ajuste manual e regras
    // o selo da pendência vem do servidor: aparece em qualquer página, não só em /metas
    await ir('/');
    assert.ok(await esperar("!!document.querySelector('#rotinaDias')"), 'Rotina carregou');
    assert.equal(await texto('.menu a[href="/metas"] .metas-menu-selo'), '1', 'na Rotina, selo com 1 churn para classificar no menu');
    await ir('/metas?gestor=' + INFO.admin);
    assert.ok(await esperar("!!document.querySelector('#metasAdmin .metas-churn-cartao')"), 'cartão do churn pendente do seed');
    assert.equal(await texto('.menu a[href="/metas"] .metas-menu-selo'), '1', 'selo com 1 churn para classificar no menu');
    const cartaoChurn = await texto('#metasAdmin .metas-churn-cartao');
    assert.ok(cartaoChurn.includes('SORVETERIA GELATO BOM') && cartaoChurn.includes('Ana Souza'), 'cartão com cliente e gestor: ' + cartaoChurn);
    assert.ok(await ev("!!document.querySelector('.metas-churn-cartao [data-motivo=comercial]') && !!document.querySelector('.metas-churn-cartao [data-motivo=operacao]')"), 'botões Comercial e De operação');
    // placar do mês: uma linha por participante, ordem por XP por cliente, pódio; clicar no nome abre o medalhão dele
    assert.ok(await esperar("document.querySelectorAll('#metasPlacar [data-gestor]').length === 2"), 'placar com os dois participantes');
    const placar = await texto('#metasPlacar');
    assert.equal(await ev("document.querySelector('#metasAjuste [name=gestor_id]').value"), '', 'ajuste manual começa em "Escolha…"');
    assert.ok(placar.includes('Placar do mês') && placar.includes('Ana Souza') && placar.includes('Mateus') && placar.includes('XP'), 'placar com nomes e XP: ' + placar);
    const ordem = JSON.parse(await ev("JSON.stringify([...document.querySelectorAll('#metasPlacar tbody tr')].map((tr) => ({ id: tr.dataset.gestor, v: tr.children[2].textContent })))"));
    const num = (t) => (t === '—' ? -1 : Number(t.replace(',', '.')));
    assert.ok(num(ordem[0].v) >= num(ordem[1].v), 'primeiro é o de maior XP por cliente: ' + JSON.stringify(ordem));
    const podio = await ev("document.querySelectorAll('#metasPlacar .metas-podio-item').length");
    assert.ok(podio >= 1 && podio <= 3, 'pódio com 1 a 3 itens: ' + podio);
    assert.equal(await ev("document.querySelectorAll('#metasPlacarMes option').length >= 1"), true, 'select de mês com opções');
    if (await ev("document.querySelectorAll('#metasPlacarMes option').length") > 1) {
      await ev("(() => { const s = document.getElementById('metasPlacarMes'); s.value = s.options[1].value; s.dispatchEvent(new Event('change')); })()");
      assert.ok(await esperar("document.getElementById('metasPlacarMes') && document.getElementById('metasPlacarMes').selectedIndex === 1"), 'mês fechado carregou');
      // mês fechado: sem as colunas de semana e de 7 dias, sem barra de degraus, e o "(atual)" continua no mês corrente
      assert.ok(await esperar("document.querySelectorAll('#metasPlacar tbody tr').length >= 1 && !document.querySelector('#metasPlacar .metas-placar-barra')"), 'mês fechado sem barra');
      const cab = await ev("[...document.querySelectorAll('#metasPlacar thead th')].map((t) => t.textContent).join('|')");
      assert.ok(!cab.includes('7 dias') && !cab.includes('da semana') && cab.includes('Obrigatório do mês'), 'mês fechado sem colunas de semana/7 dias: ' + cab);
      assert.equal(await ev("document.querySelectorAll('#metasPlacar tbody tr')[0].children.length === document.querySelectorAll('#metasPlacar thead th').length"), true, 'células batem com o cabeçalho');
      assert.ok(await ev("document.getElementById('metasPlacarMes').options[0].textContent.includes('(atual)')"), '(atual) mantido com mês fechado selecionado');
      await ev("(() => { const s = document.getElementById('metasPlacarMes'); s.value = s.options[0].value; s.dispatchEvent(new Event('change')); })()");
      assert.ok(await esperar("document.querySelectorAll('#metasPlacar [data-gestor]').length === 2"), 'voltou ao mês atual');
    }
    await shot('placar-escuro.png');
    // notebook (~1100 px, com o menu): a tabela rola dentro do cartão e a página não ganha barra horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 1100, height: 800, deviceScaleFactor: 1, mobile: false }); await sleep(300);
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'placar sem rolagem horizontal da página a ~1100 px');
    assert.ok(await ev("(() => { const c = document.getElementById('metasPlacar').getBoundingClientRect(); const t = document.querySelector('#metasPlacar .tabela-rolagem').getBoundingClientRect(); return t.right <= c.right + 1; })()"), 'tabela do placar dentro do cartão a ~1100 px');
    await ev('window.scrollTo(0, document.getElementById("metasPlacar").getBoundingClientRect().top + window.scrollY - 20)'); await sleep(300);
    await shot('placar-1100.png');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false }); await sleep(300);
    await ev('window.scrollTo(0, document.getElementById("metasPlacar").getBoundingClientRect().top + window.scrollY - 20)'); await sleep(300);
    await shot('placar-escuro-painel.png');
    await tema('claro'); await sleep(300); await shot('placar-claro.png');
    await tema('neon'); await sleep(300); await shot('placar-neon.png');
    await tema('escuro');
    await ev('window.scrollTo(0, 0)');
    await ev(`document.querySelector('#metasPlacar tr[data-gestor="${INFO.ana}"] button').click()`);
    assert.ok(await esperar(`document.getElementById('metasGestor').value === '${INFO.ana}' && (document.getElementById('metasResumo') || {}).textContent.includes('Ana Souza')`), 'clicar na linha abre o medalhão da Ana');
    assert.equal(await ev('new URL(location.href).searchParams.get("gestor")'), String(INFO.ana), 'URL acompanha a linha clicada');
    // pedidos sem vínculo (seed): lista com seletores e "Vincular"
    assert.ok(await esperar("document.querySelectorAll('#metasVinculo .metas-vinculo-item').length === 1"), 'pedido sem vínculo do seed');
    await shot('task-9-escuro.png');
    await ev('window.scrollTo(0, document.getElementById("metasAdmin").getBoundingClientRect().top + window.scrollY - 20)'); await sleep(300);
    await shot('task-9-escuro-painel.png');
    await tema('claro'); await sleep(300); await shot('task-9-claro-painel.png');
    await tema('neon'); await sleep(300); await shot('task-9-neon-painel.png');
    await tema('escuro');
    await ev('window.scrollTo(0, document.getElementById("metasAjuste").getBoundingClientRect().top + window.scrollY - 90)'); await sleep(300);
    await shot('task-9-escuro-regras.png');
    await tema('claro'); await sleep(300); await shot('task-9-claro-regras.png');
    await tema('escuro');
    // classificar o churn como De operação: o cartão some e o selo também
    await ev("document.querySelector('.metas-churn-cartao textarea[name=observacao]').value = 'Atraso na entrega'");
    await ev("document.querySelector('.metas-churn-cartao [data-motivo=operacao]').click()");
    assert.ok(await esperar("!document.querySelector('#metasAdmin .metas-churn-cartao')"), 'cartão do churn some ao classificar');
    assert.ok(await esperar("!document.querySelector('.menu a[href=\"/metas\"] .metas-menu-selo')"), 'selo some sem pendência');
    assert.ok(await esperar("[...document.querySelectorAll('.metas-extrato tbody tr')].some((l) => l.textContent.includes('Churn de operação') && l.textContent.includes('-500'))"), 'extrato da Ana com o −500 do churn de operação');
    // vincular o pedido
    await ev(`(() => { const i = document.querySelector('#metasVinculo .metas-vinculo-item'); i.querySelector('[name=gestor_id]').value = '${INFO.ana}'; i.querySelector('[name=gestor_id]').dispatchEvent(new Event('change')); const c = i.querySelector('[name=cliente_id]'); c.value = [...c.options].find((o) => o.textContent.includes('ACADEMIA CORPO E MENTE')).value; })()`);
    await ev("[...document.querySelectorAll('#metasVinculo .metas-vinculo-item button')].find((b) => b.textContent.includes('Vincular')).click()");
    assert.ok(await esperar("document.querySelectorAll('#metasVinculo .metas-vinculo-item').length === 0"), 'pedido vinculado sai da lista');
    // ajuste manual: sem motivo mostra o erro do servidor; com motivo entra no extrato
    aceitar422 = true;
    await ev(`(() => { const f = document.getElementById('metasAjuste'); f.querySelector('[name=gestor_id]').value = '${INFO.ana}'; f.querySelector('[name=xp]').value = '-20'; f.querySelector('[name=motivo]').value = ''; f.requestSubmit(); })()`);
    assert.ok(await esperar("(document.getElementById('metasAjusteErro') || {}).textContent.includes('motivo')"), 'ajuste sem motivo mostra erro: ' + (await texto('#metasAjusteErro')));
    await ev("(() => { const f = document.getElementById('metasAjuste'); f.querySelector('[name=motivo]').value = 'Correção de teste'; f.requestSubmit(); })()");
    assert.ok(await esperar("!!document.getElementById('metasAjusteErro').hidden && (document.getElementById('metasAjusteOk') || {}).textContent.includes('lançado')"), 'ajuste com motivo lançado');
    assert.ok(await esperar("[...document.querySelectorAll('.metas-extrato tbody tr')].some((l) => l.textContent.includes('Correção de teste') && l.textContent.includes('-20'))"), 'ajuste no extrato da Ana');
    // regras: exemplo do Ouro recalcula ao digitar; salvar 170 vira 1.700; degraus fora de ordem mostram o erro
    assert.ok((await texto('#metasExemplo')).includes('Com 10 clientes, o Ouro fica em 1.600 XP'), 'exemplo inicial: ' + (await texto('#metasExemplo')));
    assert.ok((await texto('#metasRegras')).includes('Mudanças valem daqui para frente.'), 'aviso fixo');
    assert.ok((await texto('#metasRegras')).includes('Gestores veem a faixa e a aba Minhas metas'), 'ligado explica o que faz');
    assert.equal(await ev("document.querySelectorAll('#metasRegras input[name=admins_participantes]').length"), 1, 'admins participantes em caixas de marcar');
    for (const nome of ['ligado', 'inicio', 'xp.pedido_criativo', 'xp.decisao_analise', 'xp.semana_100', 'xp.churn_operacao', 'tetos.pedido_criativo_semana', 'tetos.decisao_analise_cliente_dia', 'bonus_sem_churn_pct', 'base_minima_pct', 'degraus.bronze', 'degraus.prata', 'degraus.ouro', 'degraus.diamante']) {
      assert.equal(await ev(`!!document.querySelector('#metasRegras [name="${nome}"]')`), true, 'campo da regra ' + nome);
    }
    await ev("(() => { const i = document.querySelector('#metasRegras [name=\"degraus.ouro\"]'); i.value = '170'; i.dispatchEvent(new Event('input', { bubbles: true })); })()");
    assert.ok((await texto('#metasExemplo')).includes('1.700 XP'), 'exemplo recalculado ao digitar: ' + (await texto('#metasExemplo')));
    await ev("document.getElementById('metasRegras').requestSubmit()");
    assert.ok(await esperar("(document.getElementById('metasRegrasOk') || {}).textContent.includes('salvas')"), 'regras salvas');
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasRegras [name=\"degraus.ouro\"]')"));
    assert.equal(await ev("document.querySelector('#metasRegras [name=\"degraus.ouro\"]').value"), '170', 'ouro salvo');
    assert.ok((await texto('#metasExemplo')).includes('1.700 XP'), 'exemplo com o valor salvo');
    await ev("(() => { const i = document.querySelector('#metasRegras [name=\"degraus.prata\"]'); i.value = '50'; i.dispatchEvent(new Event('input', { bubbles: true })); document.getElementById('metasRegras').requestSubmit(); })()");
    assert.ok(await esperar("(document.getElementById('metasRegrasErro') || {}).textContent.includes('crescentes')"), 'degraus fora de ordem mostram o erro: ' + (await texto('#metasRegrasErro')));
    aceitar422 = false;
    // celular: painel sem rolagem horizontal
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await ir('/metas');
    assert.ok(await esperar("!!document.querySelector('#metasRegras') && document.querySelectorAll('#metasPlacar [data-gestor]').length === 2"));
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'painel do admin sem rolagem horizontal no celular');
    await ev('window.scrollTo(0, document.getElementById("metasAdmin").getBoundingClientRect().top + window.scrollY - 10)'); await sleep(300);
    await shot('task-9-celular.png');
    await ev('window.scrollTo(0, document.getElementById("metasPlacar").getBoundingClientRect().top + window.scrollY - 10)'); await sleep(300);
    await shot('placar-celular.png');
    await ev('window.scrollTo(0, document.getElementById("metasRegras").getBoundingClientRect().top + window.scrollY - 10)'); await sleep(300);
    await shot('task-9-celular-regras.png');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    // ligar: a gestora passa a ver a aba; desligar: deixa de ver
    const salvarLigado = async (sim) => {
      await ir('/metas');
      assert.ok(await esperar("!!document.querySelector('#metasRegras [name=ligado]')"));
      await ev(`(() => { const c = document.querySelector('#metasRegras [name=ligado]'); c.checked = ${sim}; document.getElementById('metasRegras').requestSubmit(); })()`);
      assert.ok(await esperar("(document.getElementById('metasRegrasOk') || {}).textContent.includes('salvas')"), 'ligado salvo: ' + sim);
    };
    await salvarLigado(true);
    await sair();
    await entrar('ana');
    await ir('/conta'); // página sem pedidos em andamento: sair daqui não deixa 401 no console
    assert.equal(await ev("!!document.querySelector('.menu a[href=\"/metas\"]')"), true, 'ligado: a gestora vê a aba Minhas metas');
    await sair();
    await entrar('admin');
    await salvarLigado(false);
    await sair();
    await entrar('ana');
    await ir('/conta');
    assert.equal(await ev("!!document.querySelector('.menu a[href=\"/metas\"]')"), false, 'desligado: a gestora não vê a aba');
    await sair();

    assert.deepEqual(erros, [], 'sem erros de JavaScript/console: ' + erros.join(' / '));
    console.log('PASS: faixa das Metas no navegador (XP do mês, escada, +XP ao concluir, ponto visto, celular, gestora, desligada), aba Minhas metas (medalhão, extrato, histórico, festa, admin) e painel do admin (churn, equipe, vínculo, ajuste, regras, ligado)');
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
