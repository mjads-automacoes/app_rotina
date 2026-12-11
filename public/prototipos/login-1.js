/* Rotina · Protótipo 1 · Quadro vivo
   Quadro kanban 3D (CSS 3D) + faíscas em Canvas 2D. Sem dependências. */
(function () {
  'use strict';

  var raiz = document.documentElement;
  var quadro = document.getElementById('quadro');
  var tela = document.getElementById('faiscas');
  var ctx = tela.getContext('2d');
  var efeitos = document.getElementById('efeitos');
  var reduz = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- Dados fictícios ---------- */

  var TAREFAS = [
    { t: '❗REVISAR CLIENTE - CLÍNICA SORRISO', p: 'urgente', turno: 'Manhã · 08h', g: 0 },
    { t: 'SUBIR CRIATIVOS - PADARIA BOM DIA', p: 'alta', turno: 'Manhã · 08h', g: 1 },
    { t: 'RELATÓRIO SEMANAL - AUTO PEÇAS CENTRAL', p: 'normal', turno: 'Tarde · 13h', g: 2 },
    { t: 'AJUSTAR ORÇAMENTO - PET SHOP AMIGO FIEL', p: 'alta', turno: 'Tarde · 13h', g: 3 },
    { t: '❗PIXEL SEM DISPARO - ACADEMIA FORÇA TOTAL', p: 'urgente', turno: 'Manhã · 08h', g: 1 },
    { t: 'NOVA CAMPANHA - ÓTICA BOA VISTA', p: 'normal', turno: 'Tarde · 13h', g: 0 },
    { t: 'RESPONDER LEADS - IMOBILIÁRIA HORIZONTE', p: 'alta', turno: 'Manhã · 08h', g: 2 },
    { t: 'OTIMIZAR PÚBLICOS - PIZZARIA DO BAIRRO', p: 'normal', turno: 'Tarde · 13h', g: 3 },
    { t: 'TROCAR CRIATIVO - MÓVEIS LAR DOCE LAR', p: 'alta', turno: 'Tarde · 13h', g: 0 },
    { t: 'CHECKLIST DE FECHAMENTO - ESCOLA SABER', p: 'normal', turno: 'Fechamento · 17h', g: 1 },
    { t: '❗CONTA SEM SALDO - FLORICULTURA JARDIM', p: 'urgente', turno: 'Manhã · 08h', g: 2 },
    { t: 'APROVAR ARTES - RESTAURANTE SABOR DA CASA', p: 'normal', turno: 'Fechamento · 17h', g: 3 }
  ];
  var GESTORES = [
    { n: 'Ana P.', i: 'AP' }, { n: 'Bruno L.', i: 'BL' },
    { n: 'Carla M.', i: 'CM' }, { n: 'Diego R.', i: 'DR' }
  ];
  var ROTULO_P = { urgente: 'Urgente', alta: 'Alta', normal: 'Normal' };

  /* ---------- Cartões ---------- */

  var colunas = [[], [], []];
  var livres = [];
  var proxima = 0;
  var contas = document.querySelectorAll('[data-conta]');

  function novo(tag, classe, texto) {
    var e = document.createElement(tag);
    if (classe) e.className = classe;
    if (texto) e.textContent = texto;
    return e;
  }

  function criarCartao() {
    var c = {};
    c.el = novo('div', 'cartao');
    var corpo = novo('div', 'cartao-corpo');
    var linha = novo('div', 'cartao-linha');
    c.prio = novo('span', 'prioridade');
    c.turno = novo('span', 'turno-cartao');
    linha.appendChild(c.prio);
    linha.appendChild(c.turno);
    c.titulo = novo('p', 'cartao-titulo');
    var pe = novo('div', 'cartao-pe');
    c.avatar = novo('span', 'avatar');
    c.gestor = novo('span');
    pe.appendChild(c.avatar);
    pe.appendChild(c.gestor);
    c.btn = novo('span', 'concluir', '✓');
    corpo.appendChild(linha);
    corpo.appendChild(c.titulo);
    corpo.appendChild(pe);
    corpo.appendChild(c.btn);
    c.el.appendChild(corpo);
    quadro.appendChild(c.el);
    return c;
  }

  function preencher(c) {
    var d = TAREFAS[proxima % TAREFAS.length];
    proxima++;
    var g = GESTORES[d.g];
    c.prio.className = 'prioridade ' + d.p;
    c.prio.textContent = ROTULO_P[d.p];
    c.turno.textContent = d.turno;
    c.titulo.textContent = d.t;
    c.avatar.className = 'avatar av-' + (d.g + 1);
    c.avatar.textContent = g.i;
    c.gestor.textContent = g.n;
    c.el.classList.remove('feito', 'voando');
  }

  function posicionar() {
    for (var i = 0; i < 3; i++) {
      for (var j = 0; j < colunas[i].length; j++) {
        var x = 24 + i * 392 + 14;
        var y = 146 + j * 128;
        colunas[i][j].el.style.transform = 'translate3d(' + x + 'px,' + y + 'px,14px)';
      }
      contas[i].textContent = colunas[i].length;
    }
  }

  /* ---------- Progresso do dia ---------- */

  var TOTAL = 12;
  var feitas = 5;
  var diaAtual = 2;
  var anel = document.getElementById('anel-valor');
  var anelNum = document.getElementById('anel-num');
  var detalhe = document.getElementById('dia-detalhe');
  var xp = document.getElementById('xp');
  var turnos = document.querySelectorAll('#turnos .turno');
  var pills = document.querySelectorAll('#dias .dia-pill');

  function atualizarDia(comPulo) {
    var p = feitas / TOTAL;
    anel.style.strokeDashoffset = (138.23 * (1 - p)).toFixed(2);
    anelNum.textContent = Math.round(p * 100) + '%';
    detalhe.textContent = feitas + ' de ' + TOTAL + ' tarefas concluídas';
    xp.textContent = '+' + feitas * 10 + ' XP';
    turnos[0].classList.toggle('ok', p >= 1 / 3);
    turnos[1].classList.toggle('ok', p >= 2 / 3);
    turnos[2].classList.toggle('ok', p >= 1);
    if (comPulo) {
      xp.classList.remove('pulo');
      void xp.offsetWidth;
      xp.classList.add('pulo');
    }
  }

  function novoDia() {
    feitas = 0;
    pills[diaAtual].classList.remove('ativo');
    diaAtual = (diaAtual + 1) % pills.length;
    pills[diaAtual].classList.add('ativo');
    atualizarDia(false);
  }

  /* ---------- Faíscas (Canvas 2D) ---------- */

  var particulas = [];
  var ondas = [];
  var cores = ['#c5d83a', '#9db021', '#dfe9a0'];
  var larg = 0, alt = 0, dpr = 1, sujo = false;

  function lerCores() {
    var s = getComputedStyle(raiz);
    cores = [s.getPropertyValue('--d1').trim(), s.getPropertyValue('--d2').trim(), s.getPropertyValue('--toque').trim()];
  }

  function faiscar(x, y) {
    for (var i = 0; i < 30; i++) {
      var a = Math.random() * Math.PI * 2;
      var v = 90 + Math.random() * 260;
      particulas.push({
        x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v - 120,
        vida: 0, dur: .6 + Math.random() * .6, r: 1.4 + Math.random() * 2.4,
        cor: cores[i % cores.length]
      });
    }
    ondas.push({ x: x, y: y, vida: 0 });
  }

  function desenharFaiscas(dt) {
    if (!particulas.length && !ondas.length) {
      if (sujo) { ctx.clearRect(0, 0, larg, alt); sujo = false; }
      return;
    }
    sujo = true;
    ctx.clearRect(0, 0, larg, alt);
    ctx.globalCompositeOperation = 'lighter';
    var i, p;
    for (i = ondas.length - 1; i >= 0; i--) {
      p = ondas[i];
      p.vida += dt;
      var k = p.vida / .6;
      if (k >= 1) { ondas.splice(i, 1); continue; }
      ctx.globalAlpha = (1 - k) * .8;
      ctx.strokeStyle = cores[0];
      ctx.lineWidth = 2.5 * (1 - k) + .5;
      ctx.beginPath();
      ctx.arc(p.x, p.y, 8 + k * 54, 0, Math.PI * 2);
      ctx.stroke();
    }
    for (i = particulas.length - 1; i >= 0; i--) {
      p = particulas[i];
      p.vida += dt;
      if (p.vida >= p.dur) { particulas.splice(i, 1); continue; }
      p.vy += 520 * dt;
      p.vx *= 1 - 1.6 * dt;
      p.x += p.vx * dt;
      p.y += p.vy * dt;
      ctx.globalAlpha = 1 - p.vida / p.dur;
      ctx.fillStyle = p.cor;
      ctx.beginPath();
      ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
      ctx.fill();
    }
    ctx.globalAlpha = 1;
    ctx.globalCompositeOperation = 'source-over';
  }

  function maisXp(x, y) {
    var e = novo('span', 'mais-xp', '+10 XP');
    e.style.left = x + 'px';
    e.style.top = y + 'px';
    e.addEventListener('animationend', function () { e.remove(); });
    efeitos.appendChild(e);
  }

  /* ---------- Relógio próprio (para pausar com a aba oculta) ---------- */

  var relogio = 0;
  var fila = [];

  function depois(ms, fn) {
    fila.push({ t: relogio + ms / 1000, fn: fn });
  }

  function rodarFila() {
    for (var i = 0; i < fila.length; i++) {
      if (fila[i].t <= relogio) {
        var item = fila.splice(i, 1)[0];
        i--;
        item.fn();
      }
    }
  }

  /* ---------- Ciclo do quadro ---------- */

  var fase = 0;

  function voar(c) {
    c.el.classList.add('voando');
    depois(620, function () { c.el.classList.remove('voando'); });
  }

  function concluir(c) {
    c.el.classList.add('feito');
    var r = c.btn.getBoundingClientRect();
    var x = r.left + r.width / 2;
    var y = r.top + r.height / 2;
    faiscar(x, y);
    maisXp(x, y);
    feitas++;
    atualizarDia(true);
    if (feitas >= TOTAL) depois(2600, novoDia);
  }

  function passo() {
    var c;
    if (fase === 0 && colunas[1].length) {
      c = colunas[1].shift();
      colunas[2].unshift(c);
      voar(c);
      if (colunas[2].length > 3) {
        var velho = colunas[2].pop();
        velho.el.classList.remove('visivel');
        depois(600, function () { livres.push(velho); });
      }
      posicionar();
      (function (alvo) { depois(940, function () { concluir(alvo); }); })(c);
    } else if (fase === 1 && colunas[0].length) {
      c = colunas[0].shift();
      colunas[1].push(c);
      voar(c);
      posicionar();
    } else if (fase === 2 && colunas[0].length < 4) {
      c = livres.pop() || criarCartao();
      preencher(c);
      colunas[0].push(c);
      c.el.classList.add('sem-transicao');
      posicionar();
      void c.el.offsetWidth;
      c.el.classList.remove('sem-transicao');
      c.el.classList.add('visivel');
    }
    fase = (fase + 1) % 3;
    depois(1500, passo);
  }

  /* ---------- Inclinação 3D (mouse / giro automático) ---------- */

  var mx = 0, my = 0, ax = 0, ay = 0;
  var geo = { x: 0, y: 0, s: 1, movel: false };

  function medir() {
    larg = window.innerWidth;
    alt = window.innerHeight;
    geo.movel = larg <= 860;
    if (geo.movel) {
      geo.x = larg * .34;
      geo.y = alt * .23;
      geo.s = Math.min(.7, larg / 1200 * 1.9);
    } else {
      geo.x = larg * .66;
      geo.y = alt * .48;
      geo.s = Math.min(larg * .78 / 1200, alt * 1.12 / 760);
    }
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    tela.width = Math.round(larg * dpr);
    tela.height = Math.round(alt * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    if (parado) inclinar();
  }

  function inclinar() {
    var t = relogio;
    var amp = geo.movel ? 7 : 2.2;
    var rx = 48 - ay * 6 + Math.sin(t * .31) * (geo.movel ? 3 : 1.2);
    var rz = (geo.movel ? -8 : -12) + ax * 8 + Math.sin(t * .22) * amp;
    quadro.style.transform =
      'translate3d(' + (geo.x + ax * 14).toFixed(1) + 'px,' + (geo.y + ay * 10).toFixed(1) + 'px,0) ' +
      'scale(' + geo.s.toFixed(3) + ') rotateX(' + rx.toFixed(2) + 'deg) rotateZ(' + rz.toFixed(2) + 'deg)';
  }

  /* ---------- Loop ---------- */

  var raf = 0, ultimo = 0, parado = reduz;

  function quadroAnimado(agora) {
    var dt = Math.min((agora - ultimo) / 1000, .05);
    ultimo = agora;
    relogio += dt;
    rodarFila();
    ax += (mx - ax) * Math.min(1, dt * 4);
    ay += (my - ay) * Math.min(1, dt * 4);
    inclinar();
    desenharFaiscas(dt);
    raf = requestAnimationFrame(quadroAnimado);
  }

  function ligar() {
    if (reduz || raf || document.hidden) return;
    ultimo = performance.now();
    raf = requestAnimationFrame(quadroAnimado);
  }

  function desligar() {
    if (raf) cancelAnimationFrame(raf);
    raf = 0;
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) desligar(); else ligar();
  });

  window.addEventListener('pointermove', function (e) {
    if (e.pointerType !== 'mouse') return;
    mx = e.clientX / larg * 2 - 1;
    my = e.clientY / alt * 2 - 1;
  }, { passive: true });

  document.addEventListener('mouseleave', function () { mx = 0; my = 0; });
  window.addEventListener('resize', medir);

  /* ---------- Tema ---------- */

  var botaoTema = document.getElementById('botao-tema');
  var rotuloTema = document.getElementById('rotulo-tema');

  botaoTema.addEventListener('click', function () {
    var neon = raiz.getAttribute('data-tema') !== 'neon';
    raiz.setAttribute('data-tema', neon ? 'neon' : 'escuro');
    rotuloTema.textContent = neon ? 'Tema Escuro' : 'Tema Neon';
    lerCores();
  });

  /* ---------- Formulário de mentira ---------- */

  var form = document.getElementById('form-login');
  var botao = document.getElementById('botao-entrar');
  var textoBotao = document.getElementById('texto-entrar');
  var aviso = document.getElementById('aviso');
  var ocupado = false;

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (ocupado) return;
    ocupado = true;
    botao.disabled = true;
    botao.classList.add('carregando');
    document.body.classList.add('entrando');
    textoBotao.textContent = 'Entrando…';
    aviso.textContent = '';
    setTimeout(function () {
      botao.classList.remove('carregando');
      textoBotao.textContent = 'Tudo certo ✓';
      aviso.textContent = 'Isto é um protótipo: nenhum dado foi enviado.';
      if (!reduz) {
        var r = botao.getBoundingClientRect();
        faiscar(r.left + r.width / 2, r.top + r.height / 2);
      }
    }, 1700);
    setTimeout(function () {
      document.body.classList.remove('entrando');
      textoBotao.textContent = 'Entrar';
      botao.disabled = false;
      ocupado = false;
    }, 3600);
  });

  /* ---------- Início ---------- */

  function iniciar() {
    lerCores();
    var inicial = [3, 2, 2];
    var todos = [];
    // Ordem de criação: CONCLUÍDO e EM EXECUÇÃO primeiro mantém a lista de tarefas coerente.
    for (var i = 2; i >= 0; i--) {
      for (var j = 0; j < inicial[i]; j++) {
        var c = criarCartao();
        preencher(c);
        if (i === 2) c.el.classList.add('feito');
        colunas[i].push(c);
      }
    }
    for (i = 0; i < 3; i++) todos = todos.concat(colunas[i]);
    medir();
    posicionar();
    atualizarDia(false);

    if (reduz) {
      todos.forEach(function (c) { c.el.classList.add('visivel'); });
      inclinar();
      return;
    }

    inclinar();
    todos.forEach(function (c, n) {
      depois(950 + n * 110, function () { c.el.classList.add('visivel'); });
    });
    depois(2700, passo);
    ligar();
  }

  iniciar();
})();
