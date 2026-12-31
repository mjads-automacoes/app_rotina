// Teste de ponta a ponta da repetição de tarefas no Quadro (Edge headless via CDP): node tests/repeticoes_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo). SHOT=pasta salva prints (claro e escuro).
// PORTA_TESTE (padrão 8269) e PORTA_CDP (padrão 9401) evitam as portas dos outros testes de navegador.
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
const PORTA = Number(process.env.PORTA_TESTE || 8269);
const CDP = Number(process.env.PORTA_CDP || 9401);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-repetir-e2e-'));
  const env = { ...process.env, ROTINA_DATA_DIR: dados };
  const seed = spawnSync('php', [...EXT, path.join(RAIZ, 'scripts', 'seed-demo.php')], { env, encoding: 'utf8' });
  assert.ok(seed.stdout.includes('Pronto'), 'dados de exemplo: ' + seed.stdout + seed.stderr);
  // Gabi: em "A fazer" (na ordem automática) Vencida, Remodelar, Ponto, Futura e Sem prazo; em "Em execução", Rodando
  const arqSeed = path.join(dados, 'seed-quadro.php');
  fs.writeFileSync(arqSeed, `<?php
require '${RAIZ.replace(/\\/g, '/')}/src/bootstrap.php';
$n = Nucleo::montar(Db::padrao());
$gabi = $n->auth->buscar($n->auth->criar('Gabi Gestora', 'gabi', '1', 'gestor'));
$dia = static fn (int $d): string => (new DateTimeImmutable())->modify($d . ' days')->format('Y-m-d');
foreach ([['Vencida', -1, 3], ['Remodelar', 0, 2], ['Ponto', 0, 3], ['Futura', 1, 2], ['Sem prazo', null, 3], ['Rodando', 0, 3]] as [$t, $d, $p]) {
    $id = $n->tarefas->criar($gabi, ['titulo' => $t, 'lista_id' => 2, 'prioridade' => $p] + ($d === null ? [] : ['prazo' => $dia($d)]));
}
$n->tarefas->moverPorTipo($gabi, $id, 'andamento');
echo 'ok';
`);
  const s = spawnSync('php', [...EXT, arqSeed], { env, encoding: 'utf8' });
  assert.ok(s.stdout.endsWith('ok'), 'seed do quadro: ' + s.stdout + s.stderr);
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
      if (d.method === 'Log.entryAdded' && d.params.entry.level === 'error' && !/favicon|metas\/resumo|api\/repeticoes$/.test(String(d.params.entry.url))) /* sem carteira, Metas responde 403 */ erros.push('log: ' + d.params.entry.text + ' ' + d.params.entry.url);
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
      if (!nome.includes('celular')) await ev("(() => { const q = document.querySelector('.quadro'); const c = [...document.querySelectorAll('.coluna-quadro[data-status]')].find((x) => x.dataset.statusNome === 'A fazer'); if (q && c) q.scrollLeft += c.getBoundingClientRect().left - q.getBoundingClientRect().left; })()");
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

    const dentro = (sel, t) => `[...document.querySelectorAll(${JSON.stringify(sel)})].find((x) => x.textContent.trim() === ${JSON.stringify(t)})`;
    const toque = async (sel, t) => { assert.ok(await esperar('!!' + dentro(sel, t)), 'botão ' + t); await ev(dentro(sel, t) + '.click()'); };
    const marcar = (...dias) => ev(`document.querySelectorAll('#gaveta .dias input').forEach((c) => { c.checked = ${JSON.stringify(dias)}.includes(c.value); })`);
    await entrar('gabi');
    await ir('/#tarefas');
    assert.ok(await esperar("!!document.querySelector('.card-tarefa')"), 'quadro abriu');
    await sleep(600); await shot('rep-0-topo.png');

    // ---- nova repetição pelo botão do topo
    await toque('#abrirRepeticoes', 'Minhas repetições');
    await toque('#gaveta button', '+ Nova repetição');
    assert.ok(await esperar("!!document.querySelector('#formRepeticao')"), 'formulário');
    await ev("document.querySelector('#formRepeticao input[type=text]').value = 'Pontos de contato'");
    await toque('#gaveta button', 'Salvar');
    await sleep(500);
    assert.ok(await ev("!!document.querySelector('#formRepeticao')"), 'sem dia marcado não salva');
    await marcar('segunda', 'sexta');
    await shot('rep-1-nova.png');
    await toque('#gaveta button', 'Salvar');
    assert.ok(await esperar("/Pontos de contato/.test(document.querySelector('.rep-item')?.textContent || '') && /Seg, Sex às 08:00/.test(document.querySelector('.rep-item').textContent) && /Próxima: \\d\\d\\/\\d\\d/.test(document.querySelector('.rep-item').textContent)"), 'lista com dias, hora e próxima');
    await shot('rep-2-lista.png');
    await toque('.rep-item button', 'Pausar');
    assert.ok(await esperar("/Pausada/.test(document.querySelector('.rep-item.is-pausada')?.textContent || '')"), 'pausa');
    await toque('.rep-item button', 'Ligar');
    assert.ok(await esperar("!!document.querySelector('.rep-item:not(.is-pausada)')"), 'liga');
    await toque('.rep-item button', 'Editar');
    assert.equal(await ev("[...document.querySelectorAll('#gaveta .dias input:checked')].map((c) => c.value).join()"), 'segunda,sexta', 'editar vem preenchido');
    await marcar('terca');
    await toque('#gaveta button', 'Salvar');
    assert.ok(await esperar("/Ter às 08:00/.test(document.querySelector('.rep-item')?.textContent || '')"), 'editou');

    // ---- a partir de um cartão: ganha o 🔁
    const cartao = `[...document.querySelectorAll('.card-tarefa')].find((c) => c.title === 'Ponto')`;
    await ev(cartao + '.click()');
    await toque('#gaveta button', '🔁 Repetir');
    await marcar('segunda', 'sexta');
    await shot('rep-3-na-tarefa.png');
    await toque('#gaveta button', 'Salvar repetição');
    assert.ok(await esperar(`!!${cartao}?.querySelector('.cq-repete')`), 'cartão com 🔁');
    assert.ok(await esperar("/🔁 Seg, Sex às 08:00/.test(document.querySelector('.rep-bloco')?.textContent || '')"), 'a tarefa diz quando repete');
    await toque('#gaveta button', 'Mudar');
    assert.ok(await esperar("document.querySelector('#formRepeticao input[type=text]')?.value === 'Ponto'"), 'Mudar abre a repetição');
    await toque('#gaveta button', 'Voltar');
    assert.ok(await esperar("document.querySelectorAll('.rep-item').length === 2"), 'duas na lista');

    // ---- excluir tira o símbolo e deixa a tarefa
    await ev("[...document.querySelectorAll('.rep-item')].find((x) => /^Ponto🔁|^Ponto(?!s)/.test(x.textContent)).querySelector('.btn-perigo').click()");
    assert.ok(await esperar("!!document.querySelector('[data-confirmar-ok]')"), 'pede confirmação');
    await clicar('[data-confirmar-ok]');
    assert.ok(await esperar(`document.querySelectorAll('.rep-item').length === 1 && !!${cartao} && !${cartao}.querySelector('.cq-repete')`), 'excluída; a tarefa fica');

    // ---- claro e celular
    await tema('claro'); await shot('rep-4-claro.png'); await tema('escuro');
    await send('Emulation.setDeviceMetricsOverride', { width: 375, height: 812, deviceScaleFactor: 2, mobile: true });
    await toque('.rep-item button', 'Editar');
    assert.ok(await ev('document.documentElement.scrollWidth <= innerWidth + 1 && document.getElementById("gaveta").scrollWidth <= innerWidth + 1'), 'cabe no celular');
    await shot('rep-5-celular.png');
    await send('Emulation.clearDeviceMetricsOverride');

    // ---- admin vê as da pessoa do filtro
    await sair();
    await entrar('admin');
    await ir('/#tarefas');
    assert.ok(await esperar("[...(document.querySelector('#fResponsavel')?.options || [])].some((o) => o.textContent === 'Gabi Gestora')"), 'filtro do admin');
    await ev("(() => { const s = document.querySelector('#fResponsavel'); s.value = [...s.options].find((o) => o.textContent === 'Gabi Gestora').value; s.dispatchEvent(new Event('change', { bubbles: true })); })()");
    await toque('#abrirRepeticoes', 'Minhas repetições');
    assert.ok(await esperar("document.querySelector('#gaveta h2')?.textContent === 'Repetições de Gabi Gestora' && document.querySelectorAll('.rep-item').length === 1"), 'admin vê as dela');

    assert.deepEqual(erros, [], 'sem erros no console');
    console.log('PASS: Repetir tarefas no navegador (nova, editar, pausar, pelo cartão, excluir, celular, admin)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
