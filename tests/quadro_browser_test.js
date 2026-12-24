// Teste de ponta a ponta da ordem do Quadro da Rotina (Edge headless via CDP): node tests/quadro_browser_test.js
// Mesmo arranque do browser_test.js (servidor PHP próprio, banco temporário, seed-demo). SHOT=pasta salva prints (claro e escuro).
// PORTA_TESTE (padrão 8263) e PORTA_CDP (padrão 9394) evitam as portas dos outros testes de navegador.
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RAIZ = path.resolve(__dirname, '..');
const EDGE = process.env.EDGE_PATH || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'chromium');
const EXTRA_NAV = process.platform === 'win32' ? [] : ['--no-sandbox'];
const PORTA = Number(process.env.PORTA_TESTE || 8263);
const CDP = Number(process.env.PORTA_CDP || 9394);
const BASE = `http://127.0.0.1:${PORTA}`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const EXT = ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'];

(async () => {
  const dados = fs.mkdtempSync(path.join(os.tmpdir(), 'rotina-quadro-e2e-'));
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

    const col = (nome) => `[...document.querySelectorAll('.coluna-quadro[data-status]')].find((c) => c.dataset.statusNome === ${JSON.stringify(nome)})`;
    const card = (nome) => `[...document.querySelectorAll('.cq-card')].find((c) => c.title === ${JSON.stringify(nome)})`;
    const ordem = (coluna = 'A fazer') => ev(`[...(${col(coluna)} || document.createElement('i')).querySelectorAll('.cq-card')].map((c) => c.title).join('|')`);
    const espera = async (esperado, msg, coluna) => { let v; for (let i = 0; i < 40; i++) { v = await ordem(coluna); if (v === esperado) return; await sleep(150); } assert.equal(v, esperado, msg); };
    // arrasta um cartao; alvo = outro cartao (metade de cima) ou a coluna inteira (rodape)
    const arrastar = (nome, alvo, emCima = true) => ev(`(() => {
      const c = ${card(nome)}, a = ${alvo}, dt = new DataTransfer(), r = a.getBoundingClientRect(), y = ${emCima} ? r.top + 5 : r.bottom - 5;
      c.dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: dt }));
      a.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt, clientX: r.left + 20, clientY: y }));
      const marca = !!document.querySelector('.cq-marca');
      a.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt, clientX: r.left + 20, clientY: y }));
      c.dispatchEvent(new DragEvent('dragend', { bubbles: true, dataTransfer: dt }));
      return marca;
    })()`);
    const escolher = (id, v) => ev(`(() => { const s = document.getElementById('${id}'); s.value = '${v}'; s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    const menu = async (nome, item) => {
      // a rolagem devolvida depois de redesenhar avisa um quadro depois, e rolar fecha o menu: espera assentar
      await ev('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(r, 30))))');
      await ev(`${card(nome)}.querySelector('.cq-menu-btn').click()`);
      const itens = await ev("[...document.querySelectorAll('.cq-menu [role=menuitem]')].map((b) => b.textContent).join('|')");
      if (item) await ev(`[...document.querySelectorAll('.cq-menu [role=menuitem]')].find((b) => b.textContent === ${JSON.stringify(item)}).click()`);
      return itens;
    };

    // ---- arrastar para a posicao
    await entrar('gabi');
    await ir('/#tarefas');
    await espera('Vencida|Remodelar|Ponto|Futura|Sem prazo', 'abre na ordem automática');
    assert.equal(await arrastar('Ponto', card('Remodelar')), true, 'linha mostra onde vai cair');
    await espera('Vencida|Ponto|Remodelar|Futura|Sem prazo', 'segunda tarefa passa para cima da primeira');
    assert.equal(await ev("document.querySelectorAll('.cq-marca').length"), 0, 'a linha some ao soltar');
    await ir('/conta'); await ir('/#tarefas');
    await espera('Vencida|Ponto|Remodelar|Futura|Sem prazo', 'a ordem fica salva');
    await arrastar('Futura', card('Rodando'));
    await espera('Futura|Rodando', 'solta na posição de outra coluna', 'Em execução');
    await arrastar('Futura', card('Remodelar'), false);
    await espera('Vencida|Ponto|Remodelar|Futura|Sem prazo', 'volta para depois de Remodelar');
    await tema('escuro'); await shot('quadro-1-escuro.png');

    // ---- falha de rede: avisa e volta ao que esta salvo
    await ev("window.__f = window.fetch; window.fetch = (u, o) => String(u).includes('/ordem') ? Promise.reject(new Error('sem rede')) : window.__f(u, o)");
    await arrastar('Sem prazo', card('Vencida'));
    assert.ok(await esperar("!!document.querySelector('.notificacao')"), 'avisa a falha');
    await espera('Vencida|Ponto|Remodelar|Futura|Sem prazo', 'volta ao que está salvo');
    await ev("window.fetch = () => Promise.reject(new Error('sem rede'))");
    await arrastar('Ponto', card('Rodando'));
    await sleep(400);
    await espera('Vencida|Ponto|Remodelar|Futura|Sem prazo', 'sem rede nenhuma, o cartão volta');
    await ev('window.fetch = window.__f');

    // ---- menu do cartao
    assert.equal(await menu('Vencida'), 'Descer|Mover para o fim|Adiar para amanhã', 'primeiro cartão não sobe');
    assert.equal(await ev("document.getElementById('gaveta').hidden"), true, 'menu não abre a gaveta');
    await shot('quadro-2-menu.png');
    await ev("document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))");
    assert.equal(await ev("document.querySelectorAll('.cq-menu').length"), 0, 'Escape fecha');
    assert.equal(await menu('Sem prazo', 'Mover para o topo'), 'Mover para o topo|Subir|Adiar para amanhã');
    await espera('Sem prazo|Vencida|Ponto|Remodelar|Futura', 'mover para o topo');
    await menu('Sem prazo', 'Descer');
    await espera('Vencida|Sem prazo|Ponto|Remodelar|Futura', 'descer');
    await menu('Ponto', 'Subir');
    await espera('Vencida|Ponto|Sem prazo|Remodelar|Futura', 'subir');
    await menu('Vencida', 'Mover para o fim');
    await espera('Ponto|Sem prazo|Remodelar|Futura|Vencida', 'mover para o fim');

    // ---- filtro rapido
    const chip = (k) => ev(`document.querySelector('[data-rapido="${k}"]').textContent`);
    assert.equal([await chip('todas'), await chip('atrasadas'), await chip('hoje')].join('|'), 'Todas 6|Atrasadas 1|Hoje 3');
    await clicar('[data-rapido="atrasadas"]');
    await espera('Vencida', 'só as atrasadas');
    await clicar('[data-rapido="hoje"]');
    await espera('Ponto|Remodelar', 'só as de hoje');
    await arrastar('Remodelar', card('Ponto'));
    await clicar('[data-rapido="todas"]');
    await espera('Remodelar|Ponto|Sem prazo|Futura|Vencida', 'com filtro, as escondidas mantêm a ordem');

    // ---- ordenar por
    await escolher('fOrdenar', 'prazo');
    await espera('Vencida|Remodelar|Ponto|Futura|Sem prazo', 'por prazo');
    assert.equal(await ev(`[...${col('A fazer')}.querySelectorAll('.cq-divisoria')].map((d) => d.textContent).join('|')`), 'Atrasadas|Hoje|Próximos dias|Sem prazo');
    assert.equal(await ev(`[...${col('Em execução')}.querySelectorAll('.cq-divisoria')].map((d) => d.textContent).join('|')`), 'Hoje', 'só grupos com tarefa');
    await shot('quadro-3-prazo.png');
    await ev("document.querySelectorAll('.notificacao').forEach((t) => t.remove())");
    assert.equal(await arrastar('Ponto', card('Vencida')), false, 'sem linha fora de Minha ordem');
    assert.ok(await esperar("[...document.querySelectorAll('.notificacao')].some((t) => t.textContent.includes('Para arrumar a ordem, escolha Minha ordem.'))"), 'explica');
    await espera('Vencida|Remodelar|Ponto|Futura|Sem prazo', 'a ordem não muda');
    assert.equal(await menu('Ponto'), 'Adiar para amanhã', 'menu sem posição fora de Minha ordem');
    await ev("document.body.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }))");
    await escolher('fOrdenar', 'prioridade');
    await espera('Vencida|Remodelar|Futura|Ponto|Sem prazo', 'por prioridade');
    await ir('/conta'); await ir('/#tarefas');
    await espera('Vencida|Remodelar|Futura|Ponto|Sem prazo', 'a escolha é lembrada');
    assert.equal(await ev("document.getElementById('fOrdenar').parentElement.querySelector('button').textContent.trim()"), 'Prioridade', 'o seletor mostra a escolha lembrada');
    assert.equal((await menu('Futura')) || '', '', 'tarefa já para amanhã não tem o que adiar');
    await escolher('fOrdenar', 'minha');
    await espera('Remodelar|Ponto|Sem prazo|Futura|Vencida', 'Minha ordem continua guardada');

    // ---- adiar
    await menu('Ponto', 'Adiar para amanhã');
    assert.ok(await esperar("document.querySelector('[data-rapido=\"hoje\"]').textContent === 'Hoje 2'"), 'adiada sai de hoje');
    await espera('Remodelar|Ponto|Sem prazo|Futura|Vencida', 'adiar não muda a posição');

    // ---- a tela nao volta para a primeira coluna, e o foco fica no cartao
    await ev("document.querySelector('.quadro').scrollLeft = 300");
    await menu('Ponto', 'Descer');
    await espera('Remodelar|Sem prazo|Ponto|Futura|Vencida', 'descer com a tela rolada');
    assert.equal(await ev("document.querySelector('.quadro').scrollLeft"), 300, 'a rolagem lateral fica');
    assert.ok(await esperar(`document.activeElement === ${card('Ponto')}.querySelector('.cq-menu-btn')`), 'o foco volta ao ⋮');
    await menu('Ponto', 'Subir');
    await espera('Remodelar|Ponto|Sem prazo|Futura|Vencida', 'de volta');

    // ---- recolher coluna
    await ev(`${col('Em execução')}.querySelector('.coluna-quadro-topo').click()`);
    assert.equal(await ev(`${col('Em execução')}.classList.contains('is-recolhida') && ${col('Em execução')}.getBoundingClientRect().width < 60`), true, 'recolhe');
    await ir('/conta'); await ir('/#tarefas');
    assert.ok(await esperar(`!!${col('Em execução')}?.classList.contains('is-recolhida')`), 'continua recolhida');
    await arrastar('Vencida', col('Em execução'));
    await espera('Remodelar|Ponto|Sem prazo|Futura', 'coluna recolhida aceita cartão');
    await shot('quadro-4-recolhida.png');
    await tema('claro'); await shot('quadro-5-claro.png'); await tema('neon'); await shot('quadro-6-neon.png'); await tema('escuro');

    // ---- preferencia estragada nao quebra a tela; celular
    await ev("localStorage.setItem('rotina.quadro', '{\"ordenar\":\"x\",\"recolhidas\":5}')");
    await send('Emulation.setDeviceMetricsOverride', { width: 375, height: 812, deviceScaleFactor: 2, mobile: true });
    await ir('/conta'); await ir('/#tarefas');
    await espera('Remodelar|Ponto|Sem prazo|Futura', 'preferência inválida volta ao padrão');
    assert.ok(await ev('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'sem rolagem horizontal no celular');
    await ev(`${card('Ponto')}.scrollIntoView({ inline: 'center', block: 'center' })`);
    await sleep(300); // rolar fecha o menu: espera a rolagem acabar
    await menu('Ponto');
    assert.ok(await ev("(() => { const r = document.querySelector('.cq-menu').getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight && document.querySelector('.cq-menu button').offsetHeight >= 40; })()"), 'menu cabe na tela, com toque de 40 px');
    await shot('quadro-7-celular.png');

    assert.deepEqual(erros, [], 'sem erros no console');
    console.log('PASS: Quadro da Rotina no navegador (arrastar, menu, filtro, ordenar, recolher, celular)');
  } finally {
    try { ws && ws.close(); } catch {}
    edge.kill(); php.kill();
    await sleep(300);
    try { fs.rmSync(dados, { recursive: true, force: true }); } catch {}
  }
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
