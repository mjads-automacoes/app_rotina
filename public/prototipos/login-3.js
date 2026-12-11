/* Rotina · Protótipo 3 · Semana da rotina (sem dependências) */
(function () {
  'use strict';

  var DIAS = [
    { sig: 'SEG', nome: 'Segunda-feira', clientes: ['AUTO PEÇAS CENTRAL', 'CLÍNICA SORRISO', 'PADARIA BOM DIA', 'ÓTICA VISÃO', 'PET SHOP AMIGO'] },
    { sig: 'TER', nome: 'Terça-feira', clientes: ['ACADEMIA FORÇA TOTAL', 'IMOBILIÁRIA LAR NOVO', 'PIZZARIA DA PRAÇA', 'ESCOLA SABER'] },
    { sig: 'QUA', nome: 'Quarta-feira', clientes: ['MÓVEIS CASA BELA', 'FLORICULTURA JARDIM', 'ESTÉTICA BELA PELE', 'AUTO ESCOLA DIREÇÃO', 'MERCADO ECONOMIA', 'STUDIO PILATES VIVA'] },
    { sig: 'QUI', nome: 'Quinta-feira', clientes: ['DENTISTA DA FAMÍLIA', 'LOJA MODA VIVA', 'HAMBURGUERIA BRASA', 'ADVOCACIA CENTRO', 'ENERGIA SOLAR SUL'] },
    { sig: 'SEX', nome: 'Sexta-feira', clientes: ['BARBEARIA DO BAIRRO', 'RESTAURANTE SABOR CASEIRO', 'LOJA DE TINTAS COLORIR', 'CLÍNICA VET PATAS', 'PAPELARIA ESCOLAR'] }
  ];
  var TURNOS = [
    { nome: 'Manhã', hora: '08h', p: 0.16 },
    { nome: 'Tarde', hora: '13h', p: 0.5 },
    { nome: 'Fechamento', hora: '17h', p: 0.84 }
  ];
  var PALETAS = {
    lima: {
      fundo: '#050605', chao: [9, 11, 8],
      turnos: [[226, 236, 130], [197, 216, 58], [232, 160, 52]],
      grade: [180, 198, 46], gradeA: 0.16, gradeL: 1,
      horizonte: [197, 216, 58], estrela: [243, 246, 238], estrelaA: 0.28,
      rotulo: [154, 163, 146], vel: 0.55
    },
    neon: {
      fundo: '#0b0616', chao: [14, 7, 30],
      turnos: [[34, 211, 238], [255, 62, 165], [255, 138, 61]],
      grade: [255, 62, 165], gradeA: 0.5, gradeL: 1.4,
      horizonte: [34, 211, 238], estrela: [255, 255, 255], estrelaA: 0.55,
      rotulo: [169, 156, 199], vel: 1
    }
  };
  var PASSO = 72;
  var INTERVALO = 880;

  var raiz = document.documentElement;
  var canvas = document.getElementById('ceu');
  var ctx = canvas.getContext('2d');
  var cena = document.getElementById('cena');
  var prisma = document.getElementById('prisma');
  var caixaDias = document.getElementById('dias');
  var elHudDia = document.getElementById('hudDia');
  var elHudTurno = document.getElementById('hudTurno');
  var elHudPct = document.getElementById('hudPct');
  var elHudXp = document.getElementById('hudXp');
  var elAnel = document.getElementById('anelValor');
  var elTema = document.getElementById('tema');
  var elTemaTxt = document.getElementById('temaTxt');
  var elForm = document.getElementById('form');
  var elCartao = document.getElementById('cartao');
  var elEntrar = document.getElementById('entrar');
  var elEntrarTxt = document.getElementById('entrarTxt');
  var elAviso = document.getElementById('aviso');

  var mqReduz = window.matchMedia('(prefers-reduced-motion: reduce)');
  var reduz = mqReduz.matches;

  var tema = 'lima';
  try {
    if (window.localStorage.getItem('rotina-proto-tema') === 'neon') { tema = 'neon'; }
  } catch (e) { /* sem armazenamento: segue no padrão */ }

  /* ---------- estado ---------- */
  var hoje = new Date().getDay() - 1;            // 0 = Seg … 4 = Sex
  if (hoje < 0 || hoje > 4) { hoje = 0; }
  var k = hoje;                                  // índice contínuo da face à frente
  var ang = -PASSO * k;                          // rotação do prisma em graus
  var feitos = [];                               // tarefas concluídas por dia
  var xp = 0;
  var estado = 'intro';                          // intro | trabalho | festa | anim | arrasto | parado
  var tEstado = 0;
  var anim = null;
  var solP = 0.06, solA = 0, solAlvoP = 0.06, solAlvoA = 1;
  var turnoAtual = -1;
  var faces = [], botoes = [];
  var W = 0, H = 0, dpr = 1;
  var geo = { cx: 0, hy: 0, rx: 0, ry: 0, celular: false };
  var estrelas = [];
  var raf = 0, ultimo = 0, relogio = 0;
  var entrando = false;
  var balanco = 0;                               // leve vai-e-vem enquanto o dia está de frente

  function diaDe(i) { return ((i % 5) + 5) % 5; }
  function limita(v, a, b) { return v < a ? a : (v > b ? b : v); }
  function saiCubico(u) { return 1 - Math.pow(1 - u, 3); }
  function saiQuarta(u) { return 1 - Math.pow(1 - u, 4); }
  function entraSai(u) { return u < 0.5 ? 4 * u * u * u : 1 - Math.pow(-2 * u + 2, 3) / 2; }
  function pTarefa(i, n) { return 0.06 + 0.88 * (i + 0.5) / n; }
  function turnoDeP(p) { return p < 0.36 ? 0 : (p < 0.69 ? 1 : 2); }
  function rgba(c, a) { return 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + a + ')'; }
  function el(tag, classe, texto) {
    var e = document.createElement(tag);
    if (classe) { e.className = classe; }
    if (texto != null) { e.textContent = texto; }
    return e;
  }

  /* ---------- montagem do prisma ---------- */
  function montar() {
    DIAS.forEach(function (dia, d) {
      var n = dia.clientes.length;
      feitos[d] = d < hoje ? n : 0;
      if (d < hoje) { xp += 50; }

      var face = el('article', 'face');
      face.setAttribute('aria-label', dia.nome);
      var topo = el('header', 'face-topo');
      topo.appendChild(el('span', 'face-sig', dia.sig));
      var nome = el('span', 'face-nome');
      nome.appendChild(el('b', '', dia.nome));
      nome.appendChild(document.createTextNode(n + ' clientes do dia'));
      topo.appendChild(nome);
      var cont = el('span', 'face-cont', '0/' + n);
      topo.appendChild(cont);
      face.appendChild(topo);

      var lista = el('ul', 'tarefas');
      var linhas = dia.clientes.map(function (cliente, i) {
        var li = el('li', 'tarefa');
        li.appendChild(el('span', 'chk', '✓'));
        var txt = el('span', 'tarefa-txt');
        txt.appendChild(el('small', '', '❗REVISAR CLIENTE -'));
        txt.appendChild(el('b', '', cliente));
        li.appendChild(txt);
        li.appendChild(el('span', 'tarefa-hora', TURNOS[turnoDeP(pTarefa(i, n))].hora));
        lista.appendChild(li);
        return li;
      });
      face.appendChild(lista);

      var pe = el('footer', 'face-pe');
      var barra = el('span', 'barra');
      var fio = el('i');
      barra.appendChild(fio);
      pe.appendChild(barra);
      var status = el('span', 'face-status', '');
      pe.appendChild(status);
      face.appendChild(pe);
      face.appendChild(el('span', 'xp', '+50 XP'));

      prisma.appendChild(face);
      faces[d] = { face: face, linhas: linhas, cont: cont, fio: fio, status: status, frente: false, sombra: -1 };

      var b = el('button', 'dia', dia.sig);
      b.type = 'button';
      b.setAttribute('aria-label', 'Ver ' + dia.nome);
      b.addEventListener('click', function () { irParaDia(d); });
      caixaDias.appendChild(b);
      botoes[d] = b;
    });
    prisma.appendChild(el('div', 'tampa'));
  }

  function pintarDia(d) {
    var f = faces[d], n = f.linhas.length, c = feitos[d];
    var naFrente = diaDe(k) === d;
    f.linhas.forEach(function (li, i) {
      li.classList.toggle('ok', i < c);
      li.classList.toggle('vez', naFrente && i === c && estado !== 'parado');
    });
    f.cont.textContent = c + '/' + n;
    f.fio.style.transform = 'scaleX(' + (c / n) + ')';
    f.status.textContent = c >= n ? 'Dia concluído ✓' : (c === 0 ? 'A fazer' : 'Em andamento');
    f.face.classList.toggle('feito', c >= n);
    botoes[d].classList.toggle('feito', c >= n);
  }

  function pintarHud() {
    var d = diaDe(k), n = DIAS[d].clientes.length, c = feitos[d];
    var pct = Math.round(100 * c / n);
    elHudDia.textContent = DIAS[d].nome;
    elHudPct.textContent = pct + '%';
    elAnel.style.strokeDashoffset = String(94.25 * (1 - c / n));
    elHudXp.textContent = '+' + xp + ' XP';
    botoes.forEach(function (b, i) { b.classList.toggle('ativo', i === d); });
  }

  function pintarTudo() {
    for (var d = 0; d < 5; d++) { pintarDia(d); }
    pintarHud();
  }

  function zerarDia(d) {
    feitos[d] = 0;
    faces[d].face.classList.remove('festa');
    pintarDia(d);
  }

  /* ---------- rotação e luz ---------- */
  function aplicarAngulo() {
    var vis = ang + balanco * 5 * Math.sin(relogio * 0.0009);
    prisma.style.transform = 'rotateY(' + vis.toFixed(2) + 'deg)';
    for (var i = 0; i < 5; i++) {
      var rel = (vis + PASSO * i) % 360;
      if (rel > 180) { rel -= 360; }
      if (rel < -180) { rel += 360; }
      var luz = Math.cos(rel * Math.PI / 180);
      var sombra = Math.round(limita(0.62 * (1 - luz), 0, 0.8) * 50) / 50;
      var f = faces[i];
      if (sombra !== f.sombra) {
        f.sombra = sombra;
        f.face.style.setProperty('--sombra', String(sombra));
      }
      var frente = Math.abs(rel) < 18;
      if (frente !== f.frente) {
        f.frente = frente;
        f.face.classList.toggle('frente', frente);
      }
    }
  }

  function animar(para, dur, curva, fim) {
    if (reduz || dur <= 0) {
      ang = para;
      aplicarAngulo();
      anim = null;
      if (fim) { fim(); }
      pedirQuadro();
      return;
    }
    anim = { de: ang, para: para, dur: dur, t: 0, curva: curva, fim: fim };
    estado = 'anim';
  }

  function comecarTrabalho() {
    estado = reduz ? 'parado' : 'trabalho';
    tEstado = 0;
    solAlvoA = 1;
    pintarTudo();
  }

  function chegar(novoK, zerarOculto) {
    k = novoK;
    var d = diaDe(k);
    if (feitos[d] >= DIAS[d].clientes.length) { zerarDia(d); }
    if (zerarOculto) { zerarDia(diaDe(k + 2)); }
    comecarTrabalho();
  }

  function proximoDia() {
    var novoK = k + 1;
    solAlvoP = 1; solAlvoA = 0;
    zerarDia(diaDe(novoK));
    animar(-PASSO * novoK, 1150, entraSai, function () {
      solP = 0; chegar(novoK, true);
    });
  }

  function irParaDia(d) {
    if (entrando) { return; }
    var base = Math.round(-ang / PASSO), melhor = base;
    for (var o = -2; o <= 2; o++) {
      if (diaDe(base + o) === d) { melhor = base + o; break; }
    }
    if (melhor === k && estado !== 'anim') { return; }
    animar(-PASSO * melhor, 700, saiCubico, function () { chegar(melhor, false); });
  }

  /* ---------- sol e turnos ---------- */
  function atualizarTurno() {
    var t = turnoDeP(limita(solP, 0, 0.999));
    if (t === turnoAtual) { return; }
    turnoAtual = t;
    var c = PALETAS[tema].turnos[t];
    elHudTurno.textContent = TURNOS[t].nome + ' · ' + TURNOS[t].hora;
    raiz.style.setProperty('--turno', 'rgb(' + c[0] + ',' + c[1] + ',' + c[2] + ')');
  }

  function corDoSol(p) {
    var cs = PALETAS[tema].turnos;
    var u = limita((p - 0.16) / 0.68, 0, 1) * 2;
    var a = u < 1 ? cs[0] : cs[1], b = u < 1 ? cs[1] : cs[2];
    var f = u < 1 ? u : u - 1;
    return [
      Math.round(a[0] + (b[0] - a[0]) * f),
      Math.round(a[1] + (b[1] - a[1]) * f),
      Math.round(a[2] + (b[2] - a[2]) * f)
    ];
  }

  /* ---------- passo da simulação ---------- */
  function atualizar(dt) {
    relogio += dt;
    tEstado += dt;
    var d = diaDe(k), n = DIAS[d].clientes.length;

    if (estado === 'intro') {
      var u = Math.min(1, tEstado / 2100);
      ang = -PASSO * k + (1 - saiQuarta(u)) * 756;
      solAlvoP = 0.06; solAlvoA = 1;
      if (u >= 1) { ang = -PASSO * k; comecarTrabalho(); }
    } else if (estado === 'trabalho') {
      solAlvoP = 0.06 + 0.88 * Math.min(n, feitos[d] + Math.min(1, tEstado / INTERVALO) * 0.5) / n;
      solAlvoA = 1;
      if (tEstado >= INTERVALO) {
        tEstado = 0;
        feitos[d] = Math.min(n, feitos[d] + 1);
        if (feitos[d] >= n) {
          estado = 'festa';
          xp += 50;
          faces[d].face.classList.add('festa');
          elHudXp.classList.remove('pulso');
          void elHudXp.offsetWidth;
          elHudXp.classList.add('pulso');
        }
        pintarDia(d);
        pintarHud();
      }
    } else if (estado === 'festa') {
      solAlvoP = 0.94;
      if (tEstado >= 1700) {
        faces[d].face.classList.remove('festa');
        proximoDia();
      }
    } else if (estado === 'anim' && anim) {
      anim.t += dt;
      var v = Math.min(1, anim.t / anim.dur);
      ang = anim.de + (anim.para - anim.de) * anim.curva(v);
      if (v >= 1) {
        var fim = anim.fim;
        ang = anim.para;
        anim = null;
        estado = 'parado';
        if (fim) { fim(); }
      }
    }

    var querBalanco = (estado === 'trabalho' || estado === 'festa') && !reduz ? 1 : 0;
    balanco += (querBalanco - balanco) * Math.min(1, dt * 0.004);
    var s = Math.min(1, dt * 0.004);
    solP += (solAlvoP - solP) * s;
    solA += (solAlvoA - solA) * Math.min(1, dt * 0.006);
    atualizarTurno();
    aplicarAngulo();
  }

  /* ---------- fundo em canvas ---------- */
  function medir() {
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    W = window.innerWidth;
    H = window.innerHeight;
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    var r = cena.getBoundingClientRect();
    geo.celular = W <= 900;
    geo.cx = geo.celular ? W / 2 : r.left + r.width / 2;
    geo.hy = Math.min(H * 0.82, r.bottom + window.scrollY - (geo.celular ? 6 : 14));
    geo.rx = geo.celular ? W * 0.47 : Math.min(r.width * 0.54, 400);
    geo.ry = geo.hy - (geo.celular ? 58 : 64);
  }

  function criarEstrelas() {
    var semente = 7;
    function sorte() { semente = (semente * 16807) % 2147483647; return semente / 2147483647; }
    for (var i = 0; i < 70; i++) {
      estrelas.push({ x: sorte(), y: sorte(), r: 0.6 + sorte() * 1.1, f: sorte() * 6.28, v: 0.5 + sorte() });
    }
  }

  function desenhar() {
    var P = PALETAS[tema];
    var hy = geo.hy, cx = geo.cx;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.fillStyle = P.fundo;
    ctx.fillRect(0, 0, W, H);

    var cor = corDoSol(solP);
    var a = Math.PI * limita(solP, 0, 1);
    var sx = cx - geo.rx * Math.cos(a);
    var sy = hy - geo.ry * Math.sin(a);
    var i, g;

    /* luz do turno no céu */
    g = ctx.createRadialGradient(sx, sy, 0, sx, sy, Math.max(W, H) * 0.75);
    g.addColorStop(0, rgba(cor, 0.26 * solA));
    g.addColorStop(0.35, rgba(cor, 0.09 * solA));
    g.addColorStop(1, rgba(cor, 0));
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, hy);

    /* estrelas */
    for (i = 0; i < estrelas.length; i++) {
      var e = estrelas[i];
      var br = P.estrelaA * (0.45 + 0.55 * Math.sin(e.f + relogio * 0.0012 * e.v));
      ctx.fillStyle = rgba(P.estrela, br.toFixed(3));
      ctx.fillRect(e.x * W, e.y * hy * 0.92, e.r, e.r);
    }

    /* arco do sol */
    ctx.save();
    ctx.setLineDash([3, 9]);
    ctx.lineWidth = 1.2;
    ctx.strokeStyle = rgba(P.rotulo, 0.4);
    ctx.beginPath();
    ctx.ellipse(cx, hy, geo.rx, geo.ry, 0, Math.PI, Math.PI * 2);
    ctx.stroke();
    ctx.setLineDash([]);
    /* trecho já percorrido */
    ctx.lineWidth = 2;
    ctx.strokeStyle = rgba(cor, 0.75 * solA);
    ctx.beginPath();
    ctx.ellipse(cx, hy, geo.rx, geo.ry, 0, Math.PI, Math.PI + a);
    ctx.stroke();
    ctx.restore();

    /* marcos dos turnos */
    ctx.font = '700 ' + (geo.celular ? 10 : 11.5) + 'px system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
    ctx.textBaseline = 'middle';
    for (i = 0; i < 3; i++) {
      var ta = Math.PI * TURNOS[i].p;
      var mx = cx - geo.rx * Math.cos(ta), my = hy - geo.ry * Math.sin(ta);
      var ativo = i === turnoAtual, passou = solP >= TURNOS[i].p - 0.02;
      var ct = P.turnos[i];
      ctx.beginPath();
      ctx.arc(mx, my, ativo ? 5 : 4, 0, 6.2832);
      ctx.fillStyle = passou ? rgba(ct, 1) : P.fundo;
      ctx.fill();
      ctx.lineWidth = 1.5;
      ctx.strokeStyle = rgba(ct, passou ? 1 : 0.6);
      ctx.stroke();
      if (ativo) {
        ctx.beginPath();
        ctx.arc(mx, my, 10, 0, 6.2832);
        ctx.strokeStyle = rgba(ct, 0.35);
        ctx.stroke();
      }
      ctx.fillStyle = ativo ? rgba(ct, 1) : rgba(P.rotulo, 0.85);
      var rot = TURNOS[i].nome + ' · ' + TURNOS[i].hora;
      if (!geo.celular) {
        ctx.textAlign = 'center';
        ctx.fillText(rot, mx, my - 20);
      }
    }

    /* sol */
    if (solA > 0.01) {
      var raio = geo.celular ? 15 : 22;
      g = ctx.createRadialGradient(sx, sy, 0, sx, sy, raio * 5);
      g.addColorStop(0, rgba(cor, 0.55 * solA));
      g.addColorStop(0.3, rgba(cor, 0.16 * solA));
      g.addColorStop(1, rgba(cor, 0));
      ctx.fillStyle = g;
      ctx.fillRect(sx - raio * 5, sy - raio * 5, raio * 10, raio * 10);
      ctx.save();
      ctx.globalAlpha = solA;
      ctx.beginPath();
      ctx.arc(sx, sy, raio, 0, 6.2832);
      ctx.clip();
      g = ctx.createLinearGradient(0, sy - raio, 0, sy + raio);
      if (tema === 'neon') {
        g.addColorStop(0, '#ffd36b');
        g.addColorStop(0.5, rgba(cor, 1));
        g.addColorStop(1, '#ff3ea5');
      } else {
        g.addColorStop(0, '#f6ffb0');
        g.addColorStop(1, rgba(cor, 1));
      }
      ctx.fillStyle = g;
      ctx.fillRect(sx - raio, sy - raio, raio * 2, raio * 2);
      if (tema === 'neon') {
        ctx.fillStyle = P.fundo;
        for (i = 0; i < 4; i++) {
          ctx.fillRect(sx - raio, sy + raio * (0.12 + i * 0.24), raio * 2, raio * (0.05 + i * 0.025));
        }
      }
      ctx.restore();
    }

    /* chão */
    g = ctx.createLinearGradient(0, hy, 0, H);
    g.addColorStop(0, rgba([
      Math.round(P.chao[0] + cor[0] * 0.10 * solA),
      Math.round(P.chao[1] + cor[1] * 0.10 * solA),
      Math.round(P.chao[2] + cor[2] * 0.10 * solA)
    ], 1));
    g.addColorStop(1, P.fundo);
    ctx.fillStyle = g;
    ctx.fillRect(0, hy, W, H - hy);

    var fundoChao = H - hy;
    g = ctx.createLinearGradient(0, hy, 0, H);
    g.addColorStop(0, rgba(P.grade, 0));
    g.addColorStop(0.25, rgba(P.grade, P.gradeA * 0.6));
    g.addColorStop(1, rgba(P.grade, P.gradeA));
    ctx.strokeStyle = g;
    ctx.lineWidth = P.gradeL;
    ctx.beginPath();
    var passoX = Math.max(W * 0.085, 70);
    for (i = -34; i <= 34; i++) {
      ctx.moveTo(cx + i * passoX * 0.04, hy);
      ctx.lineTo(cx + i * passoX * 1.6, H);
    }
    ctx.stroke();

    var desloca = reduz ? 0 : (relogio * 0.00016 * P.vel) % 1;
    var LINHAS = 11;
    for (i = 0; i < LINHAS; i++) {
      var prof = (i + desloca) / LINHAS;
      var y = hy + fundoChao * Math.pow(prof, 2.3);
      ctx.strokeStyle = rgba(P.grade, (P.gradeA * (0.15 + 0.85 * prof)).toFixed(3));
      ctx.beginPath();
      ctx.moveTo(0, y);
      ctx.lineTo(W, y);
      ctx.stroke();
    }

    /* horizonte e reflexo do sol */
    g = ctx.createLinearGradient(0, 0, W, 0);
    g.addColorStop(0, rgba(P.horizonte, 0));
    g.addColorStop(0.5, rgba(P.horizonte, tema === 'neon' ? 0.9 : 0.5));
    g.addColorStop(1, rgba(P.horizonte, 0));
    ctx.fillStyle = g;
    ctx.fillRect(0, hy - 0.5, W, tema === 'neon' ? 1.5 : 1);

    g = ctx.createRadialGradient(sx, hy, 0, sx, hy, W * 0.36);
    g.addColorStop(0, rgba(cor, 0.2 * solA));
    g.addColorStop(1, rgba(cor, 0));
    ctx.save();
    ctx.translate(0, hy);
    ctx.scale(1, 0.32);
    ctx.translate(0, -hy);
    ctx.fillStyle = g;
    ctx.fillRect(sx - W * 0.36, hy - W * 0.36, W * 0.72, W * 0.72);
    ctx.restore();
  }

  /* ---------- laço ---------- */
  function quadro(agora) {
    raf = 0;
    var dt = ultimo ? Math.min(50, agora - ultimo) : 16;
    ultimo = agora;
    atualizar(dt);
    desenhar();
    if (!reduz || estado === 'anim') { raf = window.requestAnimationFrame(quadro); }
  }
  function ligar() {
    if (raf || document.hidden) { return; }
    ultimo = 0;
    raf = window.requestAnimationFrame(quadro);
  }
  function desligar() {
    if (raf) { window.cancelAnimationFrame(raf); raf = 0; }
  }
  function pedirQuadro() {
    if (reduz) {
      solP = solAlvoP; solA = solAlvoA;
      atualizarTurno();
      aplicarAngulo();
      desenhar();
    } else {
      ligar();
    }
  }

  /* ---------- arrastar ---------- */
  var arrasto = null;
  cena.addEventListener('pointerdown', function (ev) {
    if (entrando || (ev.pointerType === 'mouse' && ev.button !== 0)) { return; }
    arrasto = { id: ev.pointerId, x: ev.clientX, ang: ang, moveu: false };
    try { cena.setPointerCapture(ev.pointerId); } catch (e) { /* ok */ }
  });
  cena.addEventListener('pointermove', function (ev) {
    if (!arrasto || ev.pointerId !== arrasto.id) { return; }
    var dx = ev.clientX - arrasto.x;
    if (!arrasto.moveu) {
      if (Math.abs(dx) < 4) { return; }
      arrasto.moveu = true;
      anim = null;
      estado = 'arrasto';
      faces[diaDe(k)].face.classList.remove('festa');
      cena.classList.add('pegando');
    }
    ang = arrasto.ang + dx * (geo.celular ? 0.55 : 0.4);
    if (reduz) { aplicarAngulo(); }
  });
  function soltar(ev) {
    if (!arrasto || ev.pointerId !== arrasto.id) { return; }
    var moveu = arrasto.moveu;
    arrasto = null;
    cena.classList.remove('pegando');
    if (!moveu) { return; }
    var novoK = Math.round(-ang / PASSO);
    var mesmo = novoK === k;
    animar(-PASSO * novoK, 520, saiCubico, function () {
      if (mesmo && feitos[diaDe(k)] < DIAS[diaDe(k)].clientes.length) { comecarTrabalho(); }
      else { chegar(novoK, false); }
    });
  }
  cena.addEventListener('pointerup', soltar);
  cena.addEventListener('pointercancel', soltar);

  /* ---------- tema ---------- */
  function aplicarTema() {
    raiz.setAttribute('data-tema', tema);
    elTemaTxt.textContent = tema === 'neon' ? 'Neon' : 'Escuro';
    turnoAtual = -1;
    atualizarTurno();
    if (reduz) { desenhar(); }
  }
  elTema.addEventListener('click', function () {
    tema = tema === 'neon' ? 'lima' : 'neon';
    try { window.localStorage.setItem('rotina-proto-tema', tema); } catch (e) { /* ok */ }
    aplicarTema();
  });

  /* ---------- login de mentira ---------- */
  elForm.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (entrando) { return; }
    entrando = true;
    elCartao.classList.add('entrando');
    elEntrar.disabled = true;
    elEntrarTxt.textContent = 'Entrando…';
    elAviso.classList.remove('ok');
    elAviso.textContent = 'Preparando a sua semana…';
    faces.forEach(function (f) { f.face.classList.add('feito'); });

    function terminar() {
      elCartao.classList.remove('entrando');
      elEntrarTxt.textContent = 'Tudo pronto ✓';
      elAviso.classList.add('ok');
      elAviso.textContent = 'Protótipo: nenhum dado foi enviado.';
      window.setTimeout(function () {
        entrando = false;
        elEntrar.disabled = false;
        elEntrarTxt.textContent = 'Entrar';
        elAviso.classList.remove('ok');
        elAviso.textContent = 'MJ ADS · uso interno da equipe';
        pintarTudo();
        if (!reduz && estado === 'parado') { comecarTrabalho(); }
      }, 2400);
    }

    if (reduz) {
      window.setTimeout(terminar, 900);
    } else {
      var alvo = -PASSO * (Math.round(-ang / PASSO) + 10);
      animar(alvo, 2000, entraSai, function () {
        k = Math.round(-ang / PASSO);
        terminar();
      });
    }
  });

  /* ---------- início ---------- */
  function iniciar() {
    criarEstrelas();
    montar();
    raiz.setAttribute('data-tema', tema);
    elTemaTxt.textContent = tema === 'neon' ? 'Neon' : 'Escuro';
    medir();
    if (reduz) {
      feitos[hoje] = Math.min(3, DIAS[hoje].clientes.length - 1);
      estado = 'parado';
      solAlvoP = 0.06 + 0.88 * feitos[hoje] / DIAS[hoje].clientes.length;
      solAlvoA = 1;
      pintarTudo();
      pedirQuadro();
    } else {
      ang = -PASSO * k + 756;
      pintarTudo();
      aplicarAngulo();
      ligar();
    }
  }

  window.addEventListener('resize', function () { medir(); if (reduz) { desenhar(); } });
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { desligar(); } else if (!reduz) { ligar(); }
  });
  function trocouMovimento() {
    reduz = mqReduz.matches;
    if (reduz) { desligar(); anim = null; ang = -PASSO * k; estado = 'parado'; pintarTudo(); pedirQuadro(); }
    else { if (estado === 'parado') { comecarTrabalho(); } ligar(); }
  }
  if (mqReduz.addEventListener) { mqReduz.addEventListener('change', trocouMovimento); }
  else if (mqReduz.addListener) { mqReduz.addListener(trocouMovimento); }

  iniciar();
}());
