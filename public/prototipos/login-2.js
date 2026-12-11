/* Protótipo 2 · Órbita dos agentes — Canvas 2D com projeção 3D, sem dependências */
(function () {
  'use strict';

  var canvas = document.getElementById('cena');
  var ctx = canvas.getContext('2d');
  var raiz = document.documentElement;
  var elLado = document.querySelector('.lado-cena');
  var elChamada = document.querySelector('.chamada');
  var elTicker = document.getElementById('ticker');
  var elTickerId = document.getElementById('ticker-id');
  var elTickerTexto = document.getElementById('ticker-texto');
  var mqMenos = window.matchMedia('(prefers-reduced-motion: reduce)');

  var FONTE = 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
  var MONO = 'ui-monospace, Menlo, Consolas, "Liberation Mono", monospace';
  var TAU = Math.PI * 2;

  var TEMAS = {
    escuro: {
      nome: 'Escuro', a1: '#c5d83a', a2: '#9db021', a3: '#e4f07a', bg: '#050605', painel: '13,15,12',
      texto: '#f3f6ee', linha: '154,163,146', estrela: '243,246,238', nucleo: '#262b1c', sobre: '#0b0d08'
    },
    neon: {
      nome: 'Neon', a1: '#ff3ea5', a2: '#ff8a3d', a3: '#22d3ee', bg: '#0b0616', painel: '23,14,43',
      texto: '#f6efff', linha: '169,155,201', estrela: '236,225,255', nucleo: '#3a1f5e', sobre: '#1a0616'
    }
  };
  var tema = TEMAS.escuro;

  var AGENTES = [
    { nome: 'Gestor de Tráfego', curto: 'Tráfego', cor: '#3b82f6', claro: '#7fb0ff', icone: 'trafego', r: 0.56, incl: 0.42, giro: -0.35, vel: 0.62, fase: 0.6 },
    { nome: 'Criativos', curto: 'Criativos', cor: '#ec4899', claro: '#ff8cc6', icone: 'criativos', r: 0.74, incl: 0.35, giro: 0.28, vel: 0.46, fase: 2.5 },
    { nome: 'Dev Sites', curto: 'Dev Sites', cor: '#14b8a6', claro: '#5fe3d3', icone: 'dev', r: 0.92, incl: 0.47, giro: -0.14, vel: 0.35, fase: 4.3 },
    { nome: 'Social Media', curto: 'Social', cor: '#f59e0b', claro: '#ffcf6b', icone: 'social', r: 1.08, incl: 0.38, giro: 0.52, vel: 0.27, fase: 5.6 }
  ];
  var CLIENTES = ['Padaria Aurora', 'Clínica Vida Plena', 'Loja Horizonte', 'Studio Prisma', 'Auto Center Norte', 'Pet Shop Amigo', 'Imobiliária Lar Novo'];
  var SITUACOES = ['Para aprovação', 'Entregue', 'Em produção', 'Para aprovação'];
  var N_SEG = 96;

  AGENTES.forEach(function (a) {
    a.ox = new Float32Array(N_SEG + 1);
    a.oy = new Float32Array(N_SEG + 1);
    a.oz = new Float32Array(N_SEG + 1);
    a.lx = a.ly = a.lz = 0;
    a.px = a.py = a.pz = 0; a.ps = 1;
    a.batida = 0;
  });

  // ---------- estado ----------
  var W = 0, H = 0, DPR = 1, cx = 0, cy = 0, R = 200, RN = 40, FOCO = 800, celular = false;
  var tempo = 0, intro = 0, ultimo = 0, rodando = false, raf = 0;
  var impulso = 0, alvoImpulso = 0, clarao = 0;
  var parX = 0, parY = 0, alvoX = 0, alvoY = 0, ultimaEntrada = -99, relogio = 0;
  var gY = 0, gX = 0, cosGY = 1, sinGY = 0, cosGX = 1, sinGX = 0;
  var pedidos = [], pulsos = [], entregas = [], estrelas = [];
  var proximoPedido = 1.5, contador = 42, vezAgente = 0;
  var tmp = { x: 0, y: 0, z: 0, s: 1 };

  // ---------- utilidades ----------
  function semente(s) {
    return function () {
      s |= 0; s = s + 0x6D2B79F5 | 0;
      var t = Math.imul(s ^ s >>> 15, 1 | s);
      t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
      return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
  }
  var sorteio = semente(20261211);
  function limitar(v, a, b) { return v < a ? a : v > b ? b : v; }
  function suave(t) { t = limitar(t, 0, 1); return t * t * (3 - 2 * t); }
  function saltar(t) { t = limitar(t, 0, 1); var c = 1.70158; var u = t - 1; return 1 + (c + 1) * u * u * u + c * u * u; }
  function rgba(hex, a) {
    var n = parseInt(hex.slice(1), 16);
    return 'rgba(' + (n >> 16) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function retArred(x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  // Rotação global (parallax) + perspectiva
  function projetar(x, y, z, o) {
    var x3 = x * cosGY + z * sinGY;
    var z3 = -x * sinGY + z * cosGY;
    var y4 = y * cosGX - z3 * sinGX;
    var z4 = y * sinGX + z3 * cosGX;
    var s = FOCO / (FOCO + z4);
    o.x = cx + x3 * s; o.y = cy + y4 * s; o.z = z4; o.s = s;
    return o;
  }
  // Ponto local de uma órbita inclinada (antes da rotação global)
  function pontoOrbita(a, ang, o) {
    var r = a.r * R;
    var x0 = r * Math.cos(ang), z0 = r * Math.sin(ang);
    var y1 = -z0 * a.sinI, z1 = z0 * a.cosI;
    o.x = x0 * a.cosG - y1 * a.sinG;
    o.y = x0 * a.sinG + y1 * a.cosG;
    o.z = z1;
    return o;
  }

  // ---------- layout ----------
  function medir() {
    DPR = Math.min(window.devicePixelRatio || 1, 2);
    W = window.innerWidth; H = window.innerHeight;
    canvas.width = Math.round(W * DPR); canvas.height = Math.round(H * DPR);
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
    celular = W <= 860;
    var ret = elLado.getBoundingClientRect();
    var topo, base;
    if (celular) {
      topo = ret.top + 6; base = ret.bottom - 42;
    } else {
      topo = 40;
      base = elChamada ? elChamada.getBoundingClientRect().top - 24 : H - 200;
    }
    var meiaAltura = Math.max(90, (base - topo) / 2);
    cx = ret.left + ret.width / 2;
    cy = topo + meiaAltura;
    R = Math.max(90, Math.min(ret.width * (celular ? 0.42 : 0.44), (meiaAltura - 34) / 0.72));
    RN = Math.max(24, R * 0.165);
    FOCO = R * 4;
    AGENTES.forEach(function (a) {
      a.sinI = Math.sin(a.incl); a.cosI = Math.cos(a.incl);
      a.sinG = Math.sin(a.giro); a.cosG = Math.cos(a.giro);
    });
    if (!estrelas.length) {
      var rs = semente(7);
      for (var i = 0; i < 230; i++) {
        estrelas.push({ x: rs() * 1.2 - 0.1, y: rs() * 1.2 - 0.1, z: 0.15 + rs() * 0.85, r: 0.4 + rs() * 1.3, f: rs() * TAU, cor: rs() < 0.12 });
      }
    }
  }

  // ---------- simulação ----------
  function novoPedido(indice, forcarCartao) {
    contador++;
    pedidos.push({
      ag: indice, p: 0, dur: 1.7 + sorteio() * 0.9, lado: sorteio() < 0.5 ? -1 : 1,
      cartao: forcarCartao || contador % 3 === 0, num: contador, hx: [], hy: [], x: 0, y: 0, z: 0, s: 1
    });
  }

  function chegou(p) {
    var a = AGENTES[p.ag];
    pulsos.push({ t: 0, cor: a.cor });
    clarao = 1;
    if (p.cartao) {
      entregas.push({ t: 0, num: p.num });
      if (entregas.length > 3) entregas.shift();
      atualizarTicker(p.num, a);
    }
  }

  function atualizarTicker(num, a) {
    if (!elTicker) return;
    elTickerId.textContent = 'PED-' + ('000000' + (num + 1)).slice(-6);
    elTickerTexto.textContent = SITUACOES[num % SITUACOES.length] + ' · ' + CLIENTES[num % CLIENTES.length];
    elTicker.classList.remove('troca');
    void elTicker.offsetWidth;
    elTicker.classList.add('troca');
  }

  function atualizar(dt) {
    relogio += dt;
    impulso += (alvoImpulso - impulso) * Math.min(1, dt * 3);
    var dts = dt * (1 + impulso * 3.5);
    tempo += dts;
    intro += dt;
    clarao = Math.max(0, clarao - dt * 2.2);

    // parallax: mouse/giroscópio; sem entrada recente, movimento automático
    if (relogio - ultimaEntrada > 3) {
      alvoX = Math.sin(relogio * 0.23) * 0.55;
      alvoY = Math.cos(relogio * 0.17) * 0.4;
    }
    var k = Math.min(1, dt * 2.5);
    parX += (alvoX - parX) * k; parY += (alvoY - parY) * k;
    gY = parX * 0.30; gX = -0.10 + parY * 0.20;
    cosGY = Math.cos(gY); sinGY = Math.sin(gY); cosGX = Math.cos(gX); sinGX = Math.sin(gX);

    var i, j, a;
    for (i = 0; i < AGENTES.length; i++) {
      a = AGENTES[i];
      a.ang = a.fase + tempo * a.vel;
      a.batida = Math.max(0, a.batida - dt * 3);
      pontoOrbita(a, a.ang, tmp);
      a.lx = tmp.x; a.ly = tmp.y; a.lz = tmp.z;
      projetar(tmp.x, tmp.y, tmp.z, tmp);
      a.px = tmp.x; a.py = tmp.y; a.pz = tmp.z; a.ps = tmp.s;
      for (j = 0; j <= N_SEG; j++) {
        pontoOrbita(a, j / N_SEG * TAU, tmp);
        projetar(tmp.x, tmp.y, tmp.z, tmp);
        a.ox[j] = tmp.x; a.oy[j] = tmp.y; a.oz[j] = tmp.z;
      }
    }

    // novos pedidos
    if (intro > 1.5) {
      proximoPedido -= dts;
      if (proximoPedido <= 0) {
        vezAgente = (vezAgente + 1 + (sorteio() < 0.35 ? 1 : 0)) % AGENTES.length;
        novoPedido(vezAgente, false);
        AGENTES[vezAgente].batida = 1;
        proximoPedido = 0.45 + sorteio() * 0.55;
      }
    }

    for (i = pedidos.length - 1; i >= 0; i--) {
      var p = pedidos[i];
      p.p += dts / p.dur;
      if (p.p >= 1) { chegou(p); pedidos.splice(i, 1); continue; }
      a = AGENTES[p.ag];
      var e = p.p * p.p * (3 - 2 * p.p);
      var m = 1 - e;
      var arco = Math.sin(Math.PI * p.p) * R * 0.20 * p.lado;
      projetar(a.lx * m, a.ly * m - Math.abs(arco) * 0.9, a.lz * m + arco, p);
      p.hx.push(p.x); p.hy.push(p.y);
      if (p.hx.length > 20) { p.hx.shift(); p.hy.shift(); }
    }
    for (i = pulsos.length - 1; i >= 0; i--) { pulsos[i].t += dt * 1.1; if (pulsos[i].t >= 1) pulsos.splice(i, 1); }
    for (i = entregas.length - 1; i >= 0; i--) { entregas[i].t += dt / 1.9; if (entregas[i].t >= 1) entregas.splice(i, 1); }
  }

  // ---------- desenho ----------
  function desenharEstrelas() {
    for (var i = 0; i < estrelas.length; i++) {
      var s = estrelas[i];
      var x = s.x * W + parX * s.z * -46 + Math.sin(relogio * 0.05 + s.f) * 6 * s.z;
      var y = s.y * H + parY * s.z * -34;
      var brilho = (0.25 + 0.75 * (0.5 + 0.5 * Math.sin(relogio * (0.6 + s.z) + s.f))) * (0.25 + s.z * 0.6);
      ctx.fillStyle = s.cor ? rgba(tema.a1, brilho) : 'rgba(' + tema.estrela + ',' + brilho * 0.8 + ')';
      ctx.beginPath();
      ctx.arc(x, y, s.r * (0.5 + s.z * 0.7), 0, TAU);
      ctx.fill();
    }
  }

  function icone(tipo, t) {
    ctx.lineWidth = Math.max(1.4, t * 0.085);
    ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    ctx.strokeStyle = '#fff'; ctx.fillStyle = '#fff';
    var u = t * 0.5;
    ctx.beginPath();
    if (tipo === 'trafego') {
      ctx.moveTo(-0.58 * u, 0.36 * u); ctx.lineTo(-0.16 * u, -0.04 * u); ctx.lineTo(0.12 * u, 0.2 * u); ctx.lineTo(0.56 * u, -0.34 * u);
      ctx.moveTo(0.2 * u, -0.38 * u); ctx.lineTo(0.58 * u, -0.38 * u); ctx.lineTo(0.58 * u, 0);
      ctx.stroke();
    } else if (tipo === 'criativos') {
      ctx.arc(0, 0, 0.52 * u, 0.5, TAU - 0.35);
      ctx.quadraticCurveTo(0.2 * u, 0.02 * u, 0.36 * u, 0.3 * u);
      ctx.stroke();
      ctx.beginPath(); ctx.arc(-0.24 * u, -0.06 * u, 0.075 * u, 0, TAU); ctx.fill();
      ctx.beginPath(); ctx.arc(0, -0.27 * u, 0.075 * u, 0, TAU); ctx.fill();
      ctx.beginPath(); ctx.arc(-0.14 * u, 0.22 * u, 0.075 * u, 0, TAU); ctx.fill();
    } else if (tipo === 'dev') {
      ctx.moveTo(-0.26 * u, -0.34 * u); ctx.lineTo(-0.6 * u, 0); ctx.lineTo(-0.26 * u, 0.34 * u);
      ctx.moveTo(0.26 * u, -0.34 * u); ctx.lineTo(0.6 * u, 0); ctx.lineTo(0.26 * u, 0.34 * u);
      ctx.moveTo(0.1 * u, -0.48 * u); ctx.lineTo(-0.1 * u, 0.48 * u);
      ctx.stroke();
    } else {
      retArred(-0.34 * u, -0.6 * u, 0.68 * u, 1.2 * u, 0.16 * u);
      ctx.stroke();
      ctx.beginPath(); ctx.moveTo(-0.1 * u, 0.38 * u); ctx.lineTo(0.1 * u, 0.38 * u); ctx.stroke();
    }
  }

  function desenharOrbita(a, i, tras) {
    var fr = suave((intro - 0.15 - i * 0.22) / 1.0);
    if (fr <= 0) return;
    var limite = Math.floor(fr * N_SEG), j, aberto = false;
    ctx.beginPath();
    for (j = 0; j < limite; j++) {
      var zm = (a.oz[j] + a.oz[j + 1]) * 0.5;
      if ((zm > 0) === tras) {
        if (!aberto) { ctx.moveTo(a.ox[j], a.oy[j]); aberto = true; }
        ctx.lineTo(a.ox[j + 1], a.oy[j + 1]);
      } else { aberto = false; }
    }
    ctx.lineWidth = 1;
    ctx.strokeStyle = 'rgba(' + tema.linha + ',' + (tras ? 0.13 : 0.30) + ')';
    ctx.stroke();
    // ponta luminosa enquanto a órbita se desenha
    if (fr < 1 && limite > 0 && (a.oz[limite] > 0) === tras) {
      ctx.fillStyle = tema.a1;
      ctx.shadowColor = tema.a1; ctx.shadowBlur = 12;
      ctx.beginPath(); ctx.arc(a.ox[limite], a.oy[limite], 2.2, 0, TAU); ctx.fill();
      ctx.shadowBlur = 0;
    }
  }

  // rastro colorido atrás do agente, ao longo da órbita
  function desenharRastroOrbita(a, i, tras) {
    var entrada = suave((intro - 0.75 - i * 0.25) / 0.5);
    if (entrada <= 0) return;
    var n = 18, arco = 1.25, j, x0 = 0, y0 = 0;
    ctx.lineCap = 'round';
    for (j = 0; j <= n; j++) {
      var f = j / n;
      pontoOrbita(a, a.ang - arco * (1 - f), tmp);
      projetar(tmp.x, tmp.y, tmp.z, tmp);
      if (j > 0 && (tmp.z > 0) === tras) {
        ctx.strokeStyle = rgba(a.cor, f * f * (tras ? 0.4 : 0.85) * entrada);
        ctx.lineWidth = (0.6 + f * 2.2) * tmp.s;
        ctx.beginPath(); ctx.moveTo(x0, y0); ctx.lineTo(tmp.x, tmp.y); ctx.stroke();
      }
      x0 = tmp.x; y0 = tmp.y;
    }
  }

  function desenharAgente(a, i) {
    var entrada = saltar((intro - 0.75 - i * 0.25) / 0.6);
    if (intro < 0.75 + i * 0.25) return;
    var prof = limitar((a.ps - 0.8) / 0.52, 0, 1);            // 0 = fundo, 1 = frente
    var base = limitar(R * 0.2, 34, 62);
    var t = base * a.ps * entrada * (1 + a.batida * 0.12);
    var x = a.px, y = a.py, m = t / 2;

    ctx.save();
    ctx.translate(x, y);
    ctx.globalAlpha = Math.min(1, entrada) * (0.55 + 0.45 * prof);
    // brilho
    var g = ctx.createRadialGradient(0, 0, m * 0.4, 0, 0, t * 1.5);
    g.addColorStop(0, rgba(a.cor, 0.30 + 0.25 * prof + a.batida * 0.3));
    g.addColorStop(1, rgba(a.cor, 0));
    ctx.fillStyle = g;
    ctx.beginPath(); ctx.arc(0, 0, t * 1.5, 0, TAU); ctx.fill();
    // avatar quadrado arredondado com gradiente
    var gr = ctx.createLinearGradient(-m, -m, m, m);
    gr.addColorStop(0, a.claro); gr.addColorStop(1, a.cor);
    retArred(-m, -m, t, t, t * 0.28);
    ctx.fillStyle = gr; ctx.fill();
    ctx.lineWidth = 1; ctx.strokeStyle = 'rgba(255,255,255,.35)'; ctx.stroke();
    icone(a.icone, t);
    // escurece quem está atrás
    if (prof < 1) {
      retArred(-m - 1, -m - 1, t + 2, t + 2, t * 0.28);
      ctx.globalAlpha = Math.min(1, entrada) * (1 - prof) * 0.6;
      ctx.fillStyle = tema.bg; ctx.fill();
    }
    ctx.restore();

    // etiqueta com o nome (só quem está na frente)
    var visivel = suave((prof - 0.38) / 0.3) * suave((intro - 1.2 - i * 0.25) / 0.5);
    if (visivel > 0.02) {
      var texto = celular ? a.curto : a.nome;
      var tam = celular ? 10.5 : 12;
      ctx.font = '600 ' + tam + 'px ' + FONTE;
      var larg = ctx.measureText(texto).width + 22;
      var ly = y + m + 8, alt = tam + 10;
      ctx.globalAlpha = visivel;
      retArred(x - larg / 2, ly, larg, alt, alt / 2);
      ctx.fillStyle = 'rgba(' + tema.painel + ',.82)'; ctx.fill();
      ctx.strokeStyle = rgba(a.cor, 0.5); ctx.lineWidth = 1; ctx.stroke();
      ctx.fillStyle = a.cor;
      ctx.beginPath(); ctx.arc(x - larg / 2 + 9, ly + alt / 2, 2.5, 0, TAU); ctx.fill();
      ctx.fillStyle = tema.texto; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
      ctx.fillText(texto, x - larg / 2 + 16, ly + alt / 2 + 0.5);
      ctx.globalAlpha = 1;
    }
  }

  function desenharPedido(p) {
    var a = AGENTES[p.ag], n = p.hx.length, j;
    var some = 1 - suave((p.p - 0.86) / 0.14) * 0.6;
    ctx.lineCap = 'round';
    ctx.globalCompositeOperation = 'lighter';
    for (j = 1; j < n; j++) {
      var f = j / n;
      ctx.strokeStyle = rgba(a.cor, f * f * 0.75 * some);
      ctx.lineWidth = (0.5 + f * 3) * p.s;
      ctx.beginPath(); ctx.moveTo(p.hx[j - 1], p.hy[j - 1]); ctx.lineTo(p.hx[j], p.hy[j]); ctx.stroke();
    }
    var rr = 9 * p.s;
    var g = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, rr);
    g.addColorStop(0, 'rgba(255,255,255,' + 0.95 * some + ')');
    g.addColorStop(0.3, rgba(a.claro, 0.8 * some));
    g.addColorStop(1, rgba(a.cor, 0));
    ctx.fillStyle = g;
    ctx.beginPath(); ctx.arc(p.x, p.y, rr, 0, TAU); ctx.fill();
    ctx.globalCompositeOperation = 'source-over';

    if (p.cartao) {
      var al = suave(p.p * 5) * (1 - suave((p.p - 0.7) / 0.25));
      if (al > 0.02) {
        var tam = celular ? 9 : 10.5;
        var texto = 'PED-' + ('000000' + p.num).slice(-6);
        ctx.font = '700 ' + tam + 'px ' + MONO;
        var larg = ctx.measureText(texto).width + 14, alt = tam + 9;
        var bx = p.x + 10, by = p.y - alt - 8;
        if (bx + larg > W - 6) bx = p.x - larg - 10;
        ctx.globalAlpha = al;
        retArred(bx, by, larg, alt, 6);
        ctx.fillStyle = 'rgba(' + tema.painel + ',.9)'; ctx.fill();
        ctx.strokeStyle = rgba(a.cor, 0.7); ctx.lineWidth = 1; ctx.stroke();
        ctx.fillStyle = tema.texto; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
        ctx.fillText(texto, bx + 7, by + alt / 2 + 0.5);
        ctx.globalAlpha = 1;
      }
    }
  }

  // anéis giroscópicos em volta do núcleo
  function desenharAnel(raio, rx, ry, cor, tras, esc) {
    var n = 56, j, cX = Math.cos(rx), sX = Math.sin(rx), cY = Math.cos(ry), sY = Math.sin(ry);
    var x0 = 0, y0 = 0, aberto = false;
    ctx.beginPath();
    for (j = 0; j <= n; j++) {
      var an = j / n * TAU;
      var x = raio * Math.cos(an), y = raio * Math.sin(an);
      var y1 = y * cX, z1 = y * sX;                       // inclina o anel…
      var x2 = x * cY - y1 * sY, y2 = x * sY + y1 * cY;   // …e faz a inclinação girar (nunca fica de perfil)
      projetar(x2 * esc, y2 * esc, z1 * esc, tmp);
      if (j > 0 && (tmp.z > 0) === tras) {
        if (!aberto) { ctx.moveTo(x0, y0); aberto = true; }
        ctx.lineTo(tmp.x, tmp.y);
      } else { aberto = false; }
      x0 = tmp.x; y0 = tmp.y;
    }
    ctx.lineWidth = tras ? 1.2 : 2;
    ctx.strokeStyle = rgba(cor, tras ? 0.28 : 0.9);
    if (!tras) { ctx.shadowColor = cor; ctx.shadowBlur = 10; }
    ctx.stroke();
    ctx.shadowBlur = 0;
  }
  function desenharAneis(tras, esc) {
    desenharAnel(RN * 1.45, 1.12 + Math.sin(tempo * 0.4) * 0.12, tempo * 0.6, tema.a1, tras, esc);
    desenharAnel(RN * 1.8, 1.0 + Math.cos(tempo * 0.3) * 0.12, -tempo * 0.42 + 2, tema.a3, tras, esc);
  }

  function desenharNucleo(esc) {
    var r = RN * esc * (1 + Math.sin(tempo * 2) * 0.02 + clarao * 0.07);
    if (r <= 0.5) return;
    var g = ctx.createRadialGradient(cx, cy, r * 0.5, cx, cy, r * 3.6);
    g.addColorStop(0, rgba(tema.a1, 0.38 + clarao * 0.3 + impulso * 0.2));
    g.addColorStop(0.4, rgba(tema.a2, 0.10 + clarao * 0.1));
    g.addColorStop(1, rgba(tema.a2, 0));
    ctx.fillStyle = g;
    ctx.beginPath(); ctx.arc(cx, cy, r * 3.6, 0, TAU); ctx.fill();

    var e = ctx.createRadialGradient(cx - r * 0.38, cy - r * 0.45, 0, cx, cy, r * 1.05);
    e.addColorStop(0, tema.nucleo); e.addColorStop(0.8, '#0a0b08'); e.addColorStop(1, '#000');
    ctx.fillStyle = e;
    ctx.beginPath(); ctx.arc(cx, cy, r, 0, TAU); ctx.fill();

    var b = ctx.createLinearGradient(cx - r, cy - r, cx + r, cy + r);
    b.addColorStop(0, tema.a1); b.addColorStop(1, tema.a2);
    ctx.strokeStyle = b; ctx.lineWidth = Math.max(2, r * 0.075);
    ctx.shadowColor = tema.a1; ctx.shadowBlur = 16 + clarao * 22;
    ctx.beginPath(); ctx.arc(cx, cy, r, 0, TAU); ctx.stroke();
    ctx.shadowBlur = 0;

    ctx.fillStyle = 'rgba(255,255,255,.05)';
    ctx.beginPath(); ctx.ellipse(cx - r * 0.3, cy - r * 0.62, r * 0.34, r * 0.13, -0.45, 0, TAU); ctx.fill();

    ctx.font = '800 ' + Math.round(r * 1.08) + 'px ' + FONTE;
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillStyle = '#fff';
    ctx.shadowColor = tema.a1; ctx.shadowBlur = 8 + clarao * 14;
    ctx.fillText('R', cx + r * 0.02, cy + r * 0.06);
    ctx.shadowBlur = 0;
  }

  function desenharPulsos() {
    var i;
    for (i = 0; i < pulsos.length; i++) {
      var p = pulsos[i], e = 1 - Math.pow(1 - p.t, 3);
      ctx.strokeStyle = rgba(p.cor, (1 - p.t) * 0.8);
      ctx.lineWidth = 2.5 * (1 - p.t) + 0.5;
      ctx.beginPath(); ctx.arc(cx, cy, RN * (1.05 + e * 2.3), 0, TAU); ctx.stroke();
    }
    for (i = 0; i < entregas.length; i++) {
      var en = entregas[i];
      var al = suave(en.t * 6) * (1 - suave((en.t - 0.65) / 0.35));
      var tam = celular ? 11 : 13;
      ctx.font = '800 ' + tam + 'px ' + FONTE;
      var texto = 'Entregue';
      var larg = ctx.measureText(texto).width + tam * 2.6, alt = tam + 13;
      var x = cx - larg / 2, y = cy - RN * 2.15 - alt - en.t * 34 - i * 2;
      ctx.globalAlpha = al;
      var g = ctx.createLinearGradient(x, y, x + larg, y + alt);
      g.addColorStop(0, tema.a1); g.addColorStop(1, tema.a2);
      ctx.shadowColor = tema.a1; ctx.shadowBlur = 18;
      retArred(x, y, larg, alt, alt / 2);
      ctx.fillStyle = g; ctx.fill();
      ctx.shadowBlur = 0;
      // ✓ desenhado à mão (não depende de fonte)
      var vx = x + tam * 0.95, vy = y + alt / 2;
      ctx.strokeStyle = tema.sobre; ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      ctx.beginPath();
      ctx.moveTo(vx - tam * 0.32, vy); ctx.lineTo(vx - tam * 0.08, vy + tam * 0.26); ctx.lineTo(vx + tam * 0.38, vy - tam * 0.28);
      ctx.stroke();
      ctx.fillStyle = tema.sobre; ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
      ctx.fillText(texto, x + tam * 1.7, y + alt / 2 + 0.5);
      ctx.globalAlpha = 1;
    }
  }

  var ordem = [0, 1, 2, 3];
  function passada(tras) {
    var i;
    for (i = 0; i < AGENTES.length; i++) desenharOrbita(AGENTES[i], i, tras);
    for (i = 0; i < AGENTES.length; i++) desenharRastroOrbita(AGENTES[i], i, tras);
    for (i = 0; i < pedidos.length; i++) if ((pedidos[i].z > 0) === tras) desenharPedido(pedidos[i]);
    for (i = 0; i < ordem.length; i++) {
      var a = AGENTES[ordem[i]];
      if ((a.pz > 0) === tras) desenharAgente(a, ordem[i]);
    }
  }

  function desenhar() {
    ctx.clearRect(0, 0, W, H);
    desenharEstrelas();
    ordem.sort(function (p, q) { return AGENTES[q].pz - AGENTES[p].pz; });
    var esc = saltar(intro / 0.7);
    passada(true);
    desenharAneis(true, esc);
    desenharNucleo(esc);
    desenharPulsos();
    desenharAneis(false, esc);
    passada(false);
  }

  // ---------- laço ----------
  function quadro(agora) {
    if (!rodando) return;
    var dt = Math.min(0.05, (agora - ultimo) / 1000);
    ultimo = agora;
    atualizar(dt);
    desenhar();
    raf = window.requestAnimationFrame(quadro);
  }
  function iniciar() {
    if (rodando || document.hidden || mqMenos.matches) return;
    rodando = true;
    ultimo = performance.now();
    raf = window.requestAnimationFrame(quadro);
  }
  function parar() { rodando = false; window.cancelAnimationFrame(raf); }

  // quadro parado para quem pede menos movimento: simula alguns segundos e desenha uma vez
  function quadroParado() {
    var i;
    if (intro < 10) { for (i = 0; i < 400; i++) atualizar(1 / 60); }
    else atualizar(0);
    desenhar();
  }
  function ligar() {
    parar();
    if (mqMenos.matches) quadroParado(); else iniciar();
  }

  // ---------- tema ----------
  function aplicarTema(nome, guardar) {
    if (!TEMAS[nome]) nome = 'escuro';
    tema = TEMAS[nome];
    raiz.setAttribute('data-tema', nome);
    document.getElementById('tema-nome').textContent = tema.nome;
    if (guardar) { try { window.localStorage.setItem('rotina_proto_tema', nome); } catch (e) { /* sem armazenamento */ } }
    if (mqMenos.matches && W) desenhar();
  }
  var temaSalvo = null;
  try { temaSalvo = window.localStorage.getItem('rotina_proto_tema'); } catch (e) { temaSalvo = null; }
  aplicarTema(temaSalvo || 'escuro', false);
  document.getElementById('tema').addEventListener('click', function () {
    aplicarTema(raiz.getAttribute('data-tema') === 'neon' ? 'escuro' : 'neon', true);
  });

  // ---------- entradas ----------
  window.addEventListener('pointermove', function (ev) {
    if (ev.pointerType === 'touch') return;
    alvoX = (ev.clientX / W) * 2 - 1;
    alvoY = (ev.clientY / H) * 2 - 1;
    ultimaEntrada = relogio;
  }, { passive: true });
  window.addEventListener('deviceorientation', function (ev) {
    if (ev.gamma === null || ev.beta === null) return;
    alvoX = limitar(ev.gamma / 28, -1, 1);
    alvoY = limitar((ev.beta - 45) / 28, -1, 1);
    ultimaEntrada = relogio;
  }, { passive: true });

  var esperaMedida = 0;
  window.addEventListener('resize', function () {
    window.clearTimeout(esperaMedida);
    esperaMedida = window.setTimeout(function () {
      medir();
      pedidos.forEach(function (p) { p.hx.length = 0; p.hy.length = 0; });
      if (mqMenos.matches) quadroParado();
    }, 80);
  });
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) parar(); else ligar();
  });
  if (mqMenos.addEventListener) mqMenos.addEventListener('change', ligar);

  // ---------- formulário de mentira ----------
  var form = document.getElementById('form');
  var botao = document.getElementById('entrar');
  var botaoTexto = document.getElementById('entrar-texto');
  var estado = document.getElementById('estado');
  var ocupado = false;
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (ocupado) return;
    ocupado = true;
    botao.disabled = true;
    botao.classList.add('entrando');
    botaoTexto.textContent = 'Entrando…';
    estado.classList.remove('ok');
    estado.textContent = 'Chamando os agentes…';
    alvoImpulso = 1;
    for (var i = 0; i < AGENTES.length; i++) { novoPedido(i, i === 0); AGENTES[i].batida = 1; }
    if (mqMenos.matches) quadroParado();
    window.setTimeout(function () {
      alvoImpulso = 0;
      ocupado = false;
      botao.disabled = false;
      botao.classList.remove('entrando');
      botaoTexto.textContent = 'Entrar';
      estado.classList.add('ok');
      estado.textContent = 'Tudo certo! Isto é um protótipo: nada foi enviado.';
      if (mqMenos.matches) quadroParado();
    }, 2400);
  });

  // ---------- partida ----------
  medir();
  ligar();
  window.addEventListener('load', function () {
    medir();
    if (mqMenos.matches) quadroParado();
  });
})();
