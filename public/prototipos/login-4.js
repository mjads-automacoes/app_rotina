/* Rotina · Protótipo 4 · Esteira da agência (cena isométrica em Canvas 2D) */
(() => {
  'use strict';

  const TAU = Math.PI * 2;
  const FONTE = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

  const TEMAS = {
    escuro: {
      nome: 'Escuro',
      grade: 'rgba(180,198,46,0.13)',
      brilho: '180,198,46',
      esteiraTopo: '#20251c',
      esteiraPista: '#11140f',
      ladoE: '#0f120d',
      ladoD: '#090b08',
      linha: '#30372a',
      traco: '#2a3024',
      acento: '#b4c62e',
      acento2: '#c5d83a',
      sec: '#e9f59a',
      sobre: '#0b0d08',
      texto: '#f3f6ee',
      mudo: '#9aa392',
      painel: '13,15,12',
      estrutura: ['#2a3024', '#191d16', '#10130e'],
      cinza: '#262b22',
      cinza2: '#444c3c',
      cora: ['#c5d83a', '#f3f6ee', '#ff6b8b']
    },
    neon: {
      nome: 'Neon',
      grade: 'rgba(255,62,165,0.14)',
      brilho: '255,62,165',
      esteiraTopo: '#2a1a4d',
      esteiraPista: '#150c29',
      ladoE: '#170e2b',
      ladoD: '#0f0820',
      linha: '#3d2769',
      traco: '#34215c',
      acento: '#ff3ea5',
      acento2: '#ff8a3d',
      sec: '#22d3ee',
      sobre: '#1a0714',
      texto: '#f6efff',
      mudo: '#a99bc9',
      painel: '23,14,43',
      estrutura: ['#3a2566', '#22143f', '#160c2c'],
      cinza: '#261a42',
      cinza2: '#47346f',
      cora: ['#ff3ea5', '#ff8a3d', '#22d3ee']
    }
  };

  const PALETAS = [
    ['#3b82f6', '#22d3ee'],
    ['#ec4899', '#f59e0b'],
    ['#14b8a6', '#a3e635'],
    ['#f59e0b', '#ef4444'],
    ['#8b5cf6', '#ec4899'],
    ['#0ea5e9', '#6366f1']
  ];

  const AGENTES = [
    { cor: '#3b82f6', y: 2.2 },
    { cor: '#ec4899', y: 3.1 },
    { cor: '#14b8a6', y: 4.0 },
    { cor: '#f59e0b', y: 4.9 }
  ];
  const AG_X = 7.6;

  /* caminho da esteira (mundo): começa na frente e sobe em serpentina */
  const PTS = [[6, 6], [0, 6], [0, 3], [6, 3], [6, 0], [0, 0]];
  const SEGS = [];
  let COMP = 0;
  for (let i = 0; i < PTS.length - 1; i++) {
    const a = PTS[i], b = PTS[i + 1];
    const l = Math.abs(b[0] - a[0]) + Math.abs(b[1] - a[1]);
    SEGS.push({ a, b, l, ini: COMP, dx: (b[0] - a[0]) / l, dy: (b[1] - a[1]) / l });
    COMP += l;
  }
  const SEGS_ORD = SEGS.slice().sort((p, q) => (p.a[0] + p.a[1] + p.b[0] + p.b[1]) - (q.a[0] + q.a[1] + q.b[0] + q.b[1]));

  const HW = 0.6;      // meia largura da esteira
  const ZT = 0.34;     // altura do topo da esteira
  const BH = 0.4;      // meio lado do bloco
  const BE = 0.12;     // espessura do bloco
  const PASSO = 2;     // distância entre blocos
  const CICLO = 2.1;   // segundos por ciclo
  const ANDA = 0.5;    // fração do ciclo em movimento
  const N_BLOCOS = 12; // 24 / 2

  const EST = { scan: [2, 6], carimbo: [3, 3], agenda: [4, 0], fim: [0, 0], inicio: [6, 6] };

  const canvas = document.getElementById('cena');
  const ctx = canvas.getContext('2d');
  const raiz = document.documentElement;
  const cartao = document.getElementById('cartao');
  const form = document.getElementById('form-login');
  const botao = document.getElementById('botao-entrar');
  const botaoTexto = document.getElementById('botao-texto');
  const aviso = document.getElementById('aviso');
  const btTema = document.getElementById('trocar-tema');
  const btTemaTexto = document.getElementById('trocar-tema-texto');
  const mqReduz = window.matchMedia('(prefers-reduced-motion: reduce)');

  let tema = TEMAS.escuro;
  let W = 0, H = 0, dpr = 1, movel = false;
  let base = { s: 60, cx: 0, cy: 0 };
  let cam = { s: 60, ox: 0, oy: 0 };
  let reduz = mqReduz.matches;

  let ts = 0;            // tempo da simulação
  let tReal = 0;         // tempo real (flutuações)
  let intro = 0;         // 0..1
  let vel = 1, velAlvo = 1;
  let mx = 0, my = 0, mxAlvo = 0, myAlvo = 0;
  let raf = 0, ultimo = 0;
  let disparos = { c: -1, carimbo: false, pub: false, agenda: false };
  let proxPedido = 0.6, nPedido = 0;
  let flashFunil = 0;

  const cont = [
    { titulo: 'POSTS PUBLICADOS HOJE', v: 12, d: 0, pulso: 0 },
    { titulo: 'PEDIDOS DOS AGENTES', v: 34, d: 0, pulso: 0 },
    { titulo: 'CLIENTES ATENDIDOS', v: 18, d: 0, pulso: 0 }
  ];
  const coracoes = [];
  const pedidos = [];
  const avisosCena = [];

  /* ---------- utilidades ---------- */
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const sat = (v) => clamp(v, 0, 1);
  const suave = (t) => t * t * (3 - 2 * t);
  const saiCubica = (t) => 1 - Math.pow(1 - t, 3);
  const rnd = (n) => { const x = Math.sin(n * 127.1 + 311.7) * 43758.5453; return x - Math.floor(x); };

  function P(x, y, z) {
    return [cam.ox + (x - y) * cam.s, cam.oy + (x + y) * 0.5 * cam.s - (z || 0) * cam.s];
  }

  function pos(d) {
    if (d <= 0) return [PTS[0][0] + SEGS[0].dx * d, PTS[0][1] + SEGS[0].dy * d];
    for (let i = 0; i < SEGS.length; i++) {
      const g = SEGS[i];
      if (d <= g.ini + g.l) return [g.a[0] + g.dx * (d - g.ini), g.a[1] + g.dy * (d - g.ini)];
    }
    const u = PTS[PTS.length - 1];
    return [u[0], u[1]];
  }

  function quad(a, b, c, d, fill, stroke) {
    ctx.beginPath();
    ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(c[0], c[1]); ctx.lineTo(d[0], d[1]);
    ctx.closePath();
    if (fill) { ctx.fillStyle = fill; ctx.fill(); }
    if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = 1; ctx.stroke(); }
  }

  function caixa(x0, y0, z0, x1, y1, z1, cTopo, cE, cD, borda) {
    if (cE) quad(P(x0, y1, z1), P(x1, y1, z1), P(x1, y1, z0), P(x0, y1, z0), cE, borda);
    if (cD) quad(P(x1, y0, z1), P(x1, y1, z1), P(x1, y1, z0), P(x1, y0, z0), cD, borda);
    if (cTopo) quad(P(x0, y0, z1), P(x1, y0, z1), P(x1, y1, z1), P(x0, y1, z1), cTopo, borda);
  }

  /* desenha no plano do chão (unidades do mundo) */
  function plano(x, y, z, fn) {
    const p = P(x, y, z);
    ctx.save();
    ctx.transform(cam.s, 0.5 * cam.s, -cam.s, 0.5 * cam.s, p[0], p[1]);
    fn();
    ctx.restore();
  }

  function rr(x, y, w, h, r) {
    r = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function espacar(px) {
    if ('letterSpacing' in ctx) ctx.letterSpacing = px + 'px';
  }

  function brilho(a) { return 'rgba(' + tema.brilho + ',' + a + ')'; }
  function painelCor(a) { return 'rgba(' + tema.painel + ',' + a + ')'; }

  /* ---------- medidas ---------- */
  function medir() {
    W = window.innerWidth;
    H = window.innerHeight;
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    movel = W <= 860;
    const cr = cartao.getBoundingClientRect();
    let rx, ry, rw, rh;
    if (movel) {
      rx = 0; ry = 40; rw = W;
      rh = Math.max(250, cr.top + window.scrollY - ry - 4);
    } else {
      rx = 0; ry = 0; rw = Math.max(320, cr.left - 6); rh = H;
    }
    base.s = clamp(Math.min(rw / 15.6, rh / (movel ? 12.6 : 11.3)), 12, 84);
    base.cx = rx + rw / 2;
    base.cy = ry + rh / 2;
    base.dir = movel ? W : rw;
  }

  function camera() {
    const e = saiCubica(sat(intro));
    const zoom = 0.8 + 0.2 * e;
    cam.s = base.s * zoom;
    cam.ox = base.cx - mx * 12;
    cam.oy = base.cy - (movel ? 2.3 : 1.95) * cam.s - my * 8 + (1 - e) * 26;
  }

  /* ---------- peças da cena ---------- */
  function chao() {
    ctx.save();
    ctx.strokeStyle = tema.grade;
    ctx.lineWidth = 1;
    ctx.beginPath();
    for (let i = -4; i <= 11; i++) {
      let a = P(i, -4, 0), b = P(i, 11, 0);
      ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]);
      a = P(-4, i, 0); b = P(11, i, 0);
      ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]);
    }
    ctx.stroke();
    const c = P(3, 3, 0);
    const r = cam.s * 8.2;
    ctx.globalCompositeOperation = 'destination-in';
    let g = ctx.createRadialGradient(c[0], c[1], cam.s * 2, c[0], c[1], r);
    g.addColorStop(0, 'rgba(0,0,0,1)');
    g.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);
    ctx.globalCompositeOperation = 'source-over';
    g = ctx.createRadialGradient(c[0], c[1], 0, c[0], c[1], cam.s * 6.5);
    g.addColorStop(0, brilho(0.11));
    g.addColorStop(1, brilho(0));
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);
    ctx.restore();
  }

  function esteira(dist) {
    // laterais
    for (const g of SEGS_ORD) {
      const x0 = Math.min(g.a[0], g.b[0]) - HW, x1 = Math.max(g.a[0], g.b[0]) + HW;
      const y0 = Math.min(g.a[1], g.b[1]) - HW, y1 = Math.max(g.a[1], g.b[1]) + HW;
      caixa(x0, y0, 0, x1, y1, ZT, null, tema.ladoE, tema.ladoD, null);
    }
    // topo: um traço só, seguindo o caminho
    plano(0, 0, ZT, () => {
      const tracar = () => {
        ctx.beginPath();
        ctx.moveTo(PTS[0][0], PTS[0][1]);
        for (let i = 1; i < PTS.length; i++) ctx.lineTo(PTS[i][0], PTS[i][1]);
      };
      ctx.lineJoin = 'miter';
      ctx.lineCap = 'square';
      tracar(); ctx.lineWidth = HW * 2; ctx.strokeStyle = brilho(0.75); ctx.stroke();
      tracar(); ctx.lineWidth = HW * 2 - 0.07; ctx.strokeStyle = tema.esteiraTopo; ctx.stroke();
      tracar(); ctx.lineWidth = HW * 2 - 0.3; ctx.strokeStyle = tema.esteiraPista; ctx.stroke();
      ctx.lineCap = 'butt';
      tracar();
      ctx.lineWidth = HW * 2 - 0.3;
      ctx.setLineDash([0.05, 0.45]);
      ctx.lineDashOffset = -(dist % 0.5);
      ctx.strokeStyle = tema.traco;
      ctx.stroke();
      ctx.setLineDash([]);
    });
  }

  function plataformaFinal(w, parado) {
    const pulso = 0.5 + 0.5 * Math.sin(tReal * 3);
    plano(EST.fim[0], EST.fim[1], ZT + 0.005, () => {
      ctx.beginPath(); ctx.arc(0, 0, 0.52, 0, TAU);
      ctx.lineWidth = 0.035;
      ctx.strokeStyle = brilho(0.45 + 0.35 * pulso);
      ctx.stroke();
      ctx.save();
      ctx.rotate(tReal * 0.8);
      ctx.beginPath(); ctx.arc(0, 0, 0.4, 0, TAU);
      ctx.setLineDash([0.12, 0.12]);
      ctx.lineWidth = 0.025;
      ctx.strokeStyle = brilho(0.5);
      ctx.stroke();
      ctx.restore();
      if (parado) {
        const k = sat(w / 0.9);
        ctx.beginPath(); ctx.arc(0, 0, 0.3 + k * 0.7, 0, TAU);
        ctx.lineWidth = 0.05;
        ctx.strokeStyle = brilho((1 - k) * 0.9);
        ctx.stroke();
      }
    });
  }

  function arteBloco(id, recorte, aprovado, agendado) {
    const h = BH;
    ctx.fillStyle = tema.cinza;
    ctx.fillRect(-h, -h, 2 * h, 2 * h);
    ctx.fillStyle = tema.cinza2;
    ctx.fillRect(-0.26, -0.24, 0.3, 0.3);
    ctx.fillRect(-0.26, 0.16, 0.5, 0.05);
    ctx.fillRect(-0.26, 0.26, 0.32, 0.05);
    if (recorte < h) {
      const pal = PALETAS[((id % PALETAS.length) + PALETAS.length) % PALETAS.length];
      ctx.save();
      ctx.beginPath();
      ctx.rect(recorte, -h, h - recorte, 2 * h);
      ctx.clip();
      const g = ctx.createLinearGradient(-h, -h, h, h);
      g.addColorStop(0, pal[0]);
      g.addColorStop(1, pal[1]);
      ctx.fillStyle = g;
      ctx.fillRect(-h, -h, 2 * h, 2 * h);
      const v = rnd(id);
      ctx.fillStyle = 'rgba(255,255,255,0.88)';
      ctx.beginPath(); ctx.arc(-0.12 + v * 0.1, -0.13, 0.11, 0, TAU); ctx.fill();
      ctx.fillStyle = 'rgba(0,0,0,0.22)';
      ctx.beginPath();
      ctx.moveTo(-h, 0.14); ctx.lineTo(-0.05 + v * 0.2, -0.2); ctx.lineTo(h, 0.14);
      ctx.closePath(); ctx.fill();
      ctx.fillStyle = 'rgba(0,0,0,0.42)';
      ctx.fillRect(-h, 0.14, 2 * h, h - 0.14);
      ctx.fillStyle = 'rgba(255,255,255,0.9)';
      ctx.fillRect(-0.3, 0.2, 0.42, 0.045);
      ctx.fillStyle = 'rgba(255,255,255,0.5)';
      ctx.fillRect(-0.3, 0.29, 0.26, 0.04);
      ctx.restore();
    }
    ctx.lineWidth = 0.03;
    ctx.strokeStyle = 'rgba(255,255,255,0.28)';
    ctx.strokeRect(-h + 0.015, -h + 0.015, 2 * h - 0.03, 2 * h - 0.03);
    if (aprovado) {
      ctx.beginPath(); ctx.arc(0.24, -0.24, 0.11, 0, TAU);
      ctx.fillStyle = tema.acento2; ctx.fill();
      ctx.beginPath();
      ctx.moveTo(0.19, -0.24); ctx.lineTo(0.23, -0.2); ctx.lineTo(0.3, -0.28);
      ctx.lineWidth = 0.035; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      ctx.strokeStyle = tema.sobre; ctx.stroke();
    }
    if (agendado) {
      ctx.beginPath(); ctx.arc(0.0, -0.24, 0.09, 0, TAU);
      ctx.fillStyle = tema.sec; ctx.fill();
      ctx.beginPath();
      ctx.moveTo(0, -0.29); ctx.lineTo(0, -0.24); ctx.lineTo(0.04, -0.22);
      ctx.lineWidth = 0.025; ctx.strokeStyle = '#0b0d08'; ctx.stroke();
    }
  }

  function bloco(b) {
    const z0 = ZT + b.sobe;
    ctx.save();
    ctx.globalAlpha = b.alfa;
    caixa(b.x - BH, b.y - BH, z0, b.x + BH, b.y + BH, z0 + BE, null, '#0b0c0a', '#050605', null);
    plano(b.x, b.y, z0 + BE, () => arteBloco(b.id, b.recorte, b.aprovado, b.agendado));
    ctx.restore();
  }

  function pilar(x, y) {
    const e = tema.estrutura;
    caixa(x - 0.13, y - 0.11, 0, x + 0.13, y + 0.11, 1.5, e[0], e[1], e[2], null);
  }

  function viga(x, y) {
    const e = tema.estrutura;
    caixa(x - 0.11, y - 0.94, 1.44, x + 0.11, y + 0.94, 1.5, null, tema.acento, tema.acento2, null);
    caixa(x - 0.14, y - 0.97, 1.5, x + 0.14, y + 0.97, 1.72, e[0], e[1], e[2], null);
  }

  function frenteScan(w, parado) {
    const x = EST.scan[0], y = EST.scan[1];
    pilar(x, y + 0.85);
    viga(x, y);
    const sp = parado ? sat((w - 0.05) / 0.62) : 0;
    const cur = x + 0.55 - 1.1 * suave(sp);
    const forte = parado && sp < 1 ? 1 : 0.35;
    const a = P(cur, y - 0.56, ZT + 0.02), b = P(cur, y + 0.56, ZT + 0.02);
    const c = P(x, y + 0.5, 1.46), d = P(x, y - 0.5, 1.46);
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    const g = ctx.createLinearGradient(0, d[1], 0, b[1]);
    g.addColorStop(0, brilho(0.14 * forte));
    g.addColorStop(1, brilho(0.8 * forte));
    quad(a, b, c, d, g, null);
    ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]);
    ctx.lineWidth = 2.2; ctx.strokeStyle = brilho(0.95 * (0.4 + 0.6 * forte));
    ctx.shadowColor = tema.acento; ctx.shadowBlur = 12;
    ctx.stroke();
    ctx.restore();
  }

  function alturaCarimbo(w, parado) {
    if (!parado) return 1.14;
    let k;
    if (w < 0.12) k = 0;
    else if (w < 0.38) { k = (w - 0.12) / 0.26; k = k * k; }
    else if (w < 0.5) k = 1;
    else k = 1 - suave(sat((w - 0.5) / 0.35));
    return 1.14 - k * (1.14 - (ZT + BE + 0.015));
  }

  function frenteCarimbo(w, parado) {
    const x = EST.carimbo[0], y = EST.carimbo[1];
    const e = tema.estrutura;
    const hz = alturaCarimbo(w, parado);
    caixa(x - 0.06, y - 0.06, hz + 0.14, x + 0.06, y + 0.06, 1.5, null, e[1], e[2], null);
    caixa(x - 0.31, y - 0.31, hz, x + 0.31, y + 0.31, hz + 0.14, tema.acento2, tema.acento, e[1], null);
    pilar(x, y + 0.85);
    viga(x, y);
  }

  function frenteAgenda(w, parado) {
    const x = EST.agenda[0], y = EST.agenda[1];
    pilar(x, y + 0.85);
    viga(x, y);
    // relógio na face da viga
    const p = P(x + 0.14, y, 2.06);
    const ativo = parado ? Math.sin(Math.PI * sat(w)) : 0;
    ctx.save();
    ctx.transform(-cam.s, 0.5 * cam.s, 0, -cam.s, p[0], p[1]);
    ctx.beginPath(); ctx.arc(0, 0, 0.3, 0, TAU);
    ctx.fillStyle = painelCor(0.95); ctx.fill();
    ctx.lineWidth = 0.045; ctx.strokeStyle = tema.sec;
    ctx.shadowColor = tema.sec; ctx.shadowBlur = 6 + 14 * ativo;
    ctx.stroke();
    ctx.shadowBlur = 0;
    const ang = ts * 2.4;
    ctx.lineCap = 'round';
    ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(Math.cos(ang) * 0.2, Math.sin(ang) * 0.2);
    ctx.lineWidth = 0.04; ctx.strokeStyle = tema.texto; ctx.stroke();
    ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(Math.cos(ang / 12 + 1) * 0.13, Math.sin(ang / 12 + 1) * 0.13);
    ctx.stroke();
    ctx.restore();
    if (parado && w > 0.2 && w < 0.85) {
      const k = (w - 0.2) / 0.65;
      plano(x, y, ZT + BE + 0.02, () => {
        ctx.beginPath(); ctx.arc(0, 0, 0.3 + k * 0.5, 0, TAU);
        ctx.lineWidth = 0.05;
        ctx.globalAlpha = 1 - k;
        ctx.strokeStyle = tema.sec;
        ctx.stroke();
      });
    }
  }

  function funil() {
    const e = tema.estrutura;
    caixa(6.5, 5.3, 0, 7.7, 6.7, 1.25, e[0], e[1], e[2], null);
    plano(0, 0, 1.25, () => {
      ctx.fillStyle = '#000';
      ctx.fillRect(6.75, 5.55, 0.7, 0.9);
      ctx.lineWidth = 0.04;
      ctx.strokeStyle = brilho(0.55 + 0.45 * flashFunil);
      ctx.strokeRect(6.75, 5.55, 0.7, 0.9);
      if (flashFunil > 0.02) {
        ctx.fillStyle = brilho(0.5 * flashFunil);
        ctx.fillRect(6.75, 5.55, 0.7, 0.9);
      }
    });
    for (let i = 0; i < 3; i++) {
      const p = P(6.85 + i * 0.25, 6.7, 0.95);
      const on = (Math.floor(tReal * 2.5) + i) % 3 === 0;
      ctx.beginPath(); ctx.arc(p[0], p[1], Math.max(1.4, cam.s * 0.045), 0, TAU);
      ctx.fillStyle = on ? tema.acento2 : tema.linha;
      ctx.fill();
    }
    // faixa de luz na face direita
    quad(P(7.7, 5.5, 0.42), P(7.7, 6.5, 0.42), P(7.7, 6.5, 0.36), P(7.7, 5.5, 0.36), brilho(0.8), null);
  }

  function casulo(i) {
    const a = AGENTES[i], e = tema.estrutura;
    const x = AG_X, y = a.y;
    caixa(x - 0.28, y - 0.28, 0, x + 0.28, y + 0.28, 0.36, e[0], e[1], e[2], null);
    plano(x, y, 0.365, () => {
      ctx.fillStyle = a.cor;
      ctx.globalAlpha = 0.9;
      ctx.fillRect(-0.17, -0.17, 0.34, 0.34);
    });
    const p = P(x, y, 0.8 + Math.sin(tReal * 2 + i * 1.7) * 0.06);
    ctx.save();
    ctx.shadowColor = a.cor; ctx.shadowBlur = 14;
    ctx.beginPath(); ctx.arc(p[0], p[1], Math.max(2.5, cam.s * 0.11), 0, TAU);
    ctx.fillStyle = a.cor; ctx.fill();
    ctx.restore();
    ctx.beginPath(); ctx.arc(p[0] - cam.s * 0.03, p[1] - cam.s * 0.03, Math.max(1, cam.s * 0.035), 0, TAU);
    ctx.fillStyle = 'rgba(255,255,255,0.8)'; ctx.fill();
  }

  /* ---------- partículas ---------- */
  function coracao(x, y, r, cor, a) {
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(r, r);
    ctx.globalAlpha = a;
    ctx.beginPath();
    ctx.moveTo(0, 0.9);
    ctx.bezierCurveTo(-1.5, -0.1, -0.7, -1.15, 0, -0.4);
    ctx.bezierCurveTo(0.7, -1.15, 1.5, -0.1, 0, 0.9);
    ctx.fillStyle = cor;
    ctx.fill();
    ctx.restore();
  }

  function estourar(c) {
    for (let i = 0; i < 16; i++) {
      const r1 = rnd(c * 31 + i), r2 = rnd(c * 17 + i * 3.3), r3 = rnd(c * 7 + i * 9.1);
      coracoes.push({
        x: EST.fim[0], y: EST.fim[1], z: 1.5 + r3 * 0.9,
        vx: (r1 - 0.5) * 1.1, vy: (r2 - 0.5) * 1.1, vz: 0.6 + r3 * 1.1,
        t: 0, vida: 1.3 + r1 * 1.1,
        cor: tema.cora[i % 3], tam: 0.07 + r2 * 0.07,
        tipo: i < 9 ? 0 : 1, fase: r1 * TAU
      });
    }
  }

  function desenharCoracoes() {
    for (const h of coracoes) {
      const k = h.t / h.vida;
      const p = P(h.x, h.y, h.z);
      const a = Math.min(1, k * 6) * (1 - k * k);
      const x = p[0] + Math.sin(h.fase + h.t * 4) * cam.s * 0.08;
      if (h.tipo === 0) coracao(x, p[1], Math.max(3, cam.s * h.tam * 1.25), h.cor, a);
      else {
        ctx.globalAlpha = a;
        ctx.beginPath(); ctx.arc(x, p[1], Math.max(1.2, cam.s * h.tam * 0.35), 0, TAU);
        ctx.fillStyle = h.cor; ctx.fill();
        ctx.globalAlpha = 1;
      }
    }
  }

  function posPedido(q, k) {
    k = sat(k);
    const e = suave(k);
    return P(
      q.de[0] + (7.1 - q.de[0]) * e,
      q.de[1] + (6.0 - q.de[1]) * e,
      q.de[2] + (1.3 - q.de[2]) * e + Math.sin(Math.PI * k) * 1.5
    );
  }

  function desenharPedidos() {
    ctx.save();
    for (const q of pedidos) {
      const k = q.t / q.dur;
      for (let i = 5; i >= 0; i--) {
        const kk = k - i * 0.035;
        if (kk < 0) continue;
        const p = posPedido(q, kk);
        ctx.globalAlpha = (1 - i / 6) * 0.9;
        ctx.beginPath(); ctx.arc(p[0], p[1], Math.max(1.5, cam.s * 0.07 * (1 - i / 8)), 0, TAU);
        ctx.fillStyle = q.cor; ctx.fill();
      }
    }
    ctx.restore();
  }

  function pilula(txt, x, y, destaque) {
    const fs = movel ? 8.5 : 10.5;
    ctx.save();
    ctx.font = '700 ' + fs + 'px ' + FONTE;
    espacar(0.7);
    const tw = ctx.measureText(txt).width;
    const w = tw + 24, h = fs + 11;
    x = clamp(x, w / 2 + 4, W - w / 2 - 4);
    rr(x - w / 2, y - h / 2, w, h, h / 2);
    ctx.fillStyle = destaque ? tema.acento : painelCor(0.9);
    ctx.fill();
    ctx.lineWidth = 1;
    ctx.strokeStyle = destaque ? tema.acento2 : tema.linha;
    ctx.stroke();
    ctx.beginPath(); ctx.arc(x - w / 2 + 9, y, 2.6, 0, TAU);
    ctx.fillStyle = destaque ? tema.sobre : tema.acento;
    ctx.fill();
    ctx.textBaseline = 'middle';
    ctx.textAlign = 'left';
    ctx.fillStyle = destaque ? tema.sobre : tema.texto;
    ctx.fillText(txt, x - w / 2 + 16, y + 0.5);
    ctx.restore();
  }

  function desenharAvisos() {
    for (const a of avisosCena) {
      const k = a.t / a.vida;
      const p = P(a.x, a.y, a.z + k * 0.7);
      const fs = movel ? 9 : 12;
      const esc = k < 0.12 ? 1.5 - (k / 0.12) * 0.5 : 1;
      ctx.save();
      ctx.translate(p[0], p[1]);
      ctx.rotate(-0.12);
      ctx.scale(esc, esc);
      ctx.globalAlpha = k < 0.7 ? 1 : 1 - (k - 0.7) / 0.3;
      ctx.font = '800 ' + fs + 'px ' + FONTE;
      espacar(1);
      const tw = ctx.measureText(a.txt).width;
      const w = tw + 16, h = fs + 10;
      rr(-w / 2, -h / 2, w, h, 4);
      ctx.fillStyle = painelCor(0.92); ctx.fill();
      ctx.lineWidth = 1.6; ctx.strokeStyle = a.cor; ctx.stroke();
      ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillStyle = a.cor;
      ctx.fillText(a.txt, 0, 0.5);
      ctx.restore();
    }
  }

  function painel(i, ux, uy, lado) {
    const c = cont[i];
    const k = movel ? 0.68 : clamp(cam.s / 62, 0.85, 1.12);
    const flut = Math.sin(tReal * 1.1 + i * 2.1) * 5;
    ctx.save();
    ctx.font = '700 ' + (10.5 * k) + 'px ' + FONTE;
    espacar(0.8 * k);
    const tw = ctx.measureText(c.titulo).width;
    const w = Math.max(tw + 30 * k, 150 * k), h = 80 * k;
    let x = cam.ox + ux * cam.s - mx * 10;
    const y = cam.oy + uy * cam.s + flut - my * 8;
    x = clamp(x, w / 2 + 6, base.dir - w / 2 - 6);
    ctx.translate(x, y);
    ctx.transform(0.94, lado * 0.42, 0, 1, 0, 0);
    // sombra
    rr(-w / 2 + 8 * k, -h / 2 + 12 * k, w, h, 12 * k);
    ctx.fillStyle = 'rgba(0,0,0,0.35)'; ctx.fill();
    rr(-w / 2, -h / 2, w, h, 12 * k);
    ctx.fillStyle = painelCor(0.86); ctx.fill();
    ctx.lineWidth = 1; ctx.strokeStyle = tema.linha; ctx.stroke();
    // filete de destaque
    const g = ctx.createLinearGradient(-w / 2, 0, w / 2, 0);
    g.addColorStop(0, tema.acento2); g.addColorStop(1, tema.acento);
    ctx.fillStyle = g;
    rr(-w / 2 + 14 * k, -h / 2 - 1, 34 * k, 3, 1.5); ctx.fill();
    ctx.textBaseline = 'alphabetic'; ctx.textAlign = 'left';
    ctx.fillStyle = tema.mudo;
    ctx.fillText(c.titulo, -w / 2 + 15 * k, -h / 2 + 24 * k);
    // número
    const esc = 1 + c.pulso * 0.16;
    ctx.save();
    ctx.translate(-w / 2 + 15 * k, h / 2 - 16 * k);
    ctx.scale(esc, esc);
    espacar(0);
    ctx.font = '800 ' + (32 * k) + 'px ' + FONTE;
    ctx.fillStyle = tema.acento2;
    ctx.shadowColor = tema.acento; ctx.shadowBlur = 8 + 16 * c.pulso;
    const numero = String(Math.round(c.d));
    ctx.fillText(numero, 0, 0);
    const larguraNumero = ctx.measureText(numero).width;
    ctx.restore();
    // barrinhas
    for (let b = 0; b < 6; b++) {
      const bh = (6 + (0.5 + 0.5 * Math.sin(tReal * 1.4 + b * 1.3 + i * 2)) * 20) * k * (0.5 + b / 10);
      ctx.fillStyle = b === 5 ? tema.acento : brilho(0.3);
      ctx.fillRect(w / 2 - (52 - b * 7) * k - 8 * k, h / 2 - 14 * k - bh, 4.5 * k, bh);
    }
    if (c.pulso > 0.05) {
      ctx.font = '800 ' + (12 * k) + 'px ' + FONTE;
      ctx.fillStyle = tema.texto;
      ctx.globalAlpha = c.pulso;
      ctx.fillText('+1', -w / 2 + 21 * k + larguraNumero, h / 2 - 30 * k - (1 - c.pulso) * 8);
    }
    ctx.restore();
  }

  /* ---------- simulação ---------- */
  function estado() {
    const c = Math.floor(ts / CICLO);
    const u = ts / CICLO - c;
    const m = u < ANDA ? suave(u / ANDA) : 1;
    const parado = u >= ANDA;
    const w = parado ? (u - ANDA) / (1 - ANDA) : 0;
    return { c, u, m, parado, w };
  }

  function passo(dt) {
    tReal += dt;
    vel += (velAlvo - vel) * Math.min(1, dt * 3);
    ts += dt * vel;
    if (intro < 1) intro = Math.min(1, intro + dt / 2.2);
    mx += (mxAlvo - mx) * Math.min(1, dt * 4);
    my += (myAlvo - my) * Math.min(1, dt * 4);
    flashFunil *= Math.pow(0.02, dt);

    const e = estado();
    if (disparos.c !== e.c) disparos = { c: e.c, carimbo: false, pub: false, agenda: false };
    if (e.parado) {
      if (!disparos.carimbo && e.w >= 0.38) {
        disparos.carimbo = true;
        avisosCena.push({ txt: 'APROVADO', x: EST.carimbo[0], y: EST.carimbo[1], z: 2.4, t: 0, vida: 1.2, cor: tema.acento2 });
      }
      if (!disparos.pub && e.w >= 0.3) {
        disparos.pub = true;
        estourar(e.c);
        cont[0].v++; cont[0].pulso = 1;
        if (e.c % 4 === 3) { cont[2].v++; cont[2].pulso = 1; }
      }
    }

    proxPedido -= dt * vel;
    if (proxPedido <= 0) {
      const i = Math.floor(rnd(nPedido * 3.7 + 1) * 4) % 4;
      nPedido++;
      proxPedido = 0.9 + rnd(nPedido) * 0.9;
      pedidos.push({ de: [AG_X, AGENTES[i].y, 0.8], cor: AGENTES[i].cor, t: 0, dur: 0.95 });
    }
    for (let i = pedidos.length - 1; i >= 0; i--) {
      const q = pedidos[i];
      q.t += dt * Math.max(1, vel * 0.7);
      if (q.t >= q.dur) {
        pedidos.splice(i, 1);
        flashFunil = 1;
        cont[1].v++; cont[1].pulso = 1;
      }
    }
    for (let i = coracoes.length - 1; i >= 0; i--) {
      const h = coracoes[i];
      h.t += dt;
      h.x += h.vx * dt; h.y += h.vy * dt; h.z += h.vz * dt;
      h.vx *= 1 - dt * 1.2; h.vy *= 1 - dt * 1.2;
      if (h.t >= h.vida) coracoes.splice(i, 1);
    }
    for (let i = avisosCena.length - 1; i >= 0; i--) {
      avisosCena[i].t += dt;
      if (avisosCena[i].t >= avisosCena[i].vida) avisosCena.splice(i, 1);
    }
    const ki = saiCubica(sat(intro * 1.15));
    for (const c of cont) {
      const alvo = intro < 1 ? c.v * ki : c.v;
      c.d += (alvo - c.d) * Math.min(1, dt * 9);
      c.pulso = Math.max(0, c.pulso - dt * 1.6);
    }
  }

  function desenhar() {
    camera();
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, W, H);
    const e = estado();
    const dist = PASSO * (e.c + e.m);

    chao();

    if (movel) {
      painel(0, -4.9, -1.7, -1);
      painel(1, 4.9, -2.3, 1);
      painel(2, -4.9, 6.9, -1);
    } else {
      painel(0, -4.3, -0.9, -1);
      painel(1, 4.3, -2.35, 1);
      painel(2, -4.3, 6.1, -1);
    }

    esteira(dist);
    plataformaFinal(e.w, e.parado);

    // itens ordenados por profundidade
    const itens = [];
    itens.push({ p: EST.scan[0] + EST.scan[1] - 0.85, f: () => pilar(EST.scan[0], EST.scan[1] - 0.85) });
    itens.push({ p: EST.carimbo[0] + EST.carimbo[1] - 0.85, f: () => pilar(EST.carimbo[0], EST.carimbo[1] - 0.85) });
    itens.push({ p: EST.agenda[0] + EST.agenda[1] - 0.85, f: () => pilar(EST.agenda[0], EST.agenda[1] - 0.85) });
    itens.push({ p: EST.scan[0] + EST.scan[1] + 0.86, f: () => frenteScan(e.w, e.parado) });
    itens.push({ p: EST.carimbo[0] + EST.carimbo[1] + 0.86, f: () => frenteCarimbo(e.w, e.parado) });
    itens.push({ p: EST.agenda[0] + EST.agenda[1] + 0.86, f: () => frenteAgenda(e.w, e.parado) });
    itens.push({ p: 13.1, f: funil });
    for (let i = 0; i < AGENTES.length; i++) itens.push({ p: AG_X + AGENTES[i].y, f: () => casulo(i) });

    let subindo = null;
    for (let j = 0; j <= N_BLOCOS; j++) {
      const d = PASSO * (j - 1 + e.m);
      if (d < -0.95) continue;
      const xy = pos(d);
      const b = {
        id: e.c - j, x: xy[0], y: xy[1], sobe: 0,
        alfa: d < -0.5 ? sat((d + 0.95) / 0.45) : 1,
        recorte: BH, aprovado: false, agendado: false
      };
      if (j > 2) b.recorte = -BH;
      else if (j === 2 && e.parado) {
        const sp = sat((e.w - 0.05) / 0.62);
        b.recorte = clamp(0.55 - 1.1 * suave(sp), -BH, BH);
      }
      b.aprovado = j > 6 || (j === 6 && e.parado && e.w >= 0.38);
      b.agendado = j > 10 || (j === 10 && e.parado && e.w >= 0.45);
      if (j === N_BLOCOS && e.parado) {
        const k = suave(sat((e.w - 0.08) / 0.85));
        b.sobe = k * 2.3;
        b.alfa = 1 - sat((e.w - 0.6) / 0.38);
        subindo = b;
        continue;
      }
      itens.push({ p: b.x + b.y, f: () => bloco(b) });
    }
    itens.sort((a, b) => a.p - b.p);
    for (const it of itens) it.f();

    // coluna de luz + post publicado subindo
    if (e.parado) {
      const a = Math.sin(Math.PI * sat(e.w)) * 0.5;
      const p0 = P(EST.fim[0], EST.fim[1], ZT);
      const alt = cam.s * 3;
      ctx.save();
      ctx.globalCompositeOperation = 'lighter';
      const g = ctx.createLinearGradient(0, p0[1], 0, p0[1] - alt);
      g.addColorStop(0, brilho(a));
      g.addColorStop(1, brilho(0));
      ctx.fillStyle = g;
      ctx.beginPath();
      ctx.moveTo(p0[0] - cam.s * 0.5, p0[1]);
      ctx.lineTo(p0[0] + cam.s * 0.5, p0[1]);
      ctx.lineTo(p0[0] + cam.s * 0.75, p0[1] - alt);
      ctx.lineTo(p0[0] - cam.s * 0.75, p0[1] - alt);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
    }
    if (subindo && subindo.alfa > 0.01) bloco(subindo);

    desenharPedidos();
    desenharCoracoes();

    // rótulos das estações
    let p = P(7.1, 6, 1.25);
    pilula('A PRODUZIR', p[0], p[1] - 16, false);
    p = P(EST.scan[0], EST.scan[1], 1.72);
    pilula('EM PRODUÇÃO', p[0], p[1] - 15, false);
    p = P(EST.carimbo[0], EST.carimbo[1], 1.72);
    pilula('APROVAÇÃO', p[0], p[1] - 15, false);
    p = P(EST.agenda[0], EST.agenda[1], 2.4);
    pilula('AGENDADO', p[0], p[1] - 15, false);
    p = P(EST.fim[0], EST.fim[1], 0);
    pilula('PUBLICADO', p[0] - Math.max(cam.s * 1.55, 62), p[1] - cam.s * 0.5, true);
    p = P(8.7, 4.6, 0);
    pilula('AGENTES DE IA', p[0], p[1] + 4, false);

    desenharAvisos();
  }

  /* ---------- laço ---------- */
  function quadro(agora) {
    raf = requestAnimationFrame(quadro);
    const dt = Math.min(0.05, (agora - ultimo) / 1000 || 0);
    ultimo = agora;
    passo(dt);
    desenhar();
  }

  function quadroParado() {
    intro = 1;
    mx = my = mxAlvo = myAlvo = 0;
    for (const c of cont) { c.d = c.v; c.pulso = 0; }
    desenhar();
  }

  function iniciar() {
    cancelAnimationFrame(raf);
    raf = 0;
    if (reduz) {
      // cena montada, sem movimento
      ts = 0; tReal = 0;
      coracoes.length = 0; pedidos.length = 0; avisosCena.length = 0;
      const guarda = cont.map((c) => c.v);
      for (let i = 0; i < 77; i++) passo(0.05);
      cont.forEach((c, i) => { c.v = guarda[i]; });
      quadroParado();
      return;
    }
    if (document.hidden) return;
    ultimo = performance.now();
    raf = requestAnimationFrame(quadro);
  }

  /* ---------- tema ---------- */
  function aplicarTema(nome, guardar) {
    if (!TEMAS[nome]) nome = 'escuro';
    tema = TEMAS[nome];
    raiz.setAttribute('data-tema', nome);
    btTemaTexto.textContent = 'Tema: ' + tema.nome;
    btTema.setAttribute('aria-pressed', nome === 'neon' ? 'true' : 'false');
    for (const h of coracoes) h.cor = tema.cora[Math.floor(rnd(h.fase) * 3) % 3];
    if (guardar) { try { localStorage.setItem('rotina-prototipo-tema', nome); } catch (err) { /* sem armazenamento */ } }
    if (reduz) quadroParado();
  }

  /* ---------- eventos ---------- */
  let tEntrar1 = 0, tEntrar2 = 0;
  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    if (cartao.classList.contains('entrando')) return;
    clearTimeout(tEntrar1); clearTimeout(tEntrar2);
    cartao.classList.remove('pronto');
    cartao.classList.add('entrando');
    botao.disabled = true;
    botaoTexto.textContent = 'Entrando…';
    aviso.textContent = 'Ligando a esteira da agência…';
    velAlvo = 3.2;
    tEntrar1 = setTimeout(() => {
      cartao.classList.remove('entrando');
      cartao.classList.add('pronto');
      botaoTexto.textContent = 'Tudo pronto ✓';
      aviso.textContent = 'Isto é só um protótipo: nenhum dado foi enviado.';
      velAlvo = 1;
      tEntrar2 = setTimeout(() => {
        cartao.classList.remove('pronto');
        botao.disabled = false;
        botaoTexto.textContent = 'Entrar';
        aviso.textContent = '';
      }, 3200);
    }, 2400);
  });

  btTema.addEventListener('click', () => {
    aplicarTema(raiz.getAttribute('data-tema') === 'neon' ? 'escuro' : 'neon', true);
  });

  window.addEventListener('pointermove', (ev) => {
    if (reduz || ev.pointerType === 'touch') return;
    mxAlvo = (ev.clientX / W) * 2 - 1;
    myAlvo = (ev.clientY / H) * 2 - 1;
  }, { passive: true });

  document.addEventListener('pointerleave', () => { mxAlvo = 0; myAlvo = 0; });

  let tRedim = 0;
  window.addEventListener('resize', () => {
    clearTimeout(tRedim);
    tRedim = setTimeout(() => { medir(); if (reduz) quadroParado(); }, 60);
  });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { cancelAnimationFrame(raf); raf = 0; }
    else if (!reduz && !raf) { ultimo = performance.now(); raf = requestAnimationFrame(quadro); }
  });

  const aoMudarReduz = () => { reduz = mqReduz.matches; iniciar(); };
  if (mqReduz.addEventListener) mqReduz.addEventListener('change', aoMudarReduz);
  else if (mqReduz.addListener) mqReduz.addListener(aoMudarReduz);

  /* ---------- começo ---------- */
  let temaInicial = 'escuro';
  try { temaInicial = localStorage.getItem('rotina-prototipo-tema') || 'escuro'; } catch (err) { /* sem armazenamento */ }
  medir();
  aplicarTema(temaInicial, false);
  iniciar();
})();
