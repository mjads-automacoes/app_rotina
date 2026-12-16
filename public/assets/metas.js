// Minhas metas (14/12/2026, modelo B): medalhão do degrau com o anel até o próximo, base da semana e do mês, contadores,
// extrato do mês (inclusive os pontos que deram 0 e por quê) e os meses fechados. Dados de GET /api/metas/resumo e
// /api/metas/extrato. Ao subir de degrau, a festa (#metasFesta) do metas-comum.js, a mesma da faixa da Rotina.
// Admin: seletor de participante (?gestor=, como na Minha semana); o painel da Task 9 fica em #metasAdmin, abaixo.
(function () {
  "use strict";

  const raiz = document.getElementById("metas");
  if (!raiz) return;
  const { el, chamar } = window.Rotina;
  const { MEDALHAS, calmo, numero, nomeMes, conquistado, checarDegrau } = window.RotinaMetas;
  const $ = (id) => document.getElementById(id);
  const ui = { resumo: $("metasResumo"), gestor: $("metasGestor"), erro: $("metasErro"), conteudo: $("metasConteudo") };
  const state = { gestor: "", resumo: null, mes: "", pedido: 0, pedidoExtrato: 0, pedidoPlacar: 0, placarMes: "", baseMinima: 0 };

  // contadores: montados a partir do objeto "contadores" do resumo (a etapa 2 acrescenta áudios e conversas sem mexer no layout)
  const CONTADORES = {
    audios: ["🎙️", "áudios"], criativos: ["🎨", "criativos"], conversas: ["💬", "conversas"], decisoes: ["✅", "decisões"], churn: ["⚠️", "churn de operação"],
  };
  const TIPOS = {
    pedido_criativo: "Pedido de criativo", decisao_analise: "Decisão na Análise do dia", semana_100: "Semana 100%",
    churn_operacao: "Churn de operação", mes_sem_churn: "Mês sem churn", ajuste: "Ajuste", pedido_cancelado: "Pedido cancelado",
  };
  const CIRCUNF = 2 * Math.PI * 70;
  const SVG = "http://www.w3.org/2000/svg";
  const svg = (tag, attrs) => { const n = document.createElementNS(SVG, tag); Object.entries(attrs || {}).forEach(([k, v]) => n.setAttribute(k, v)); return n; };
  const pct = (x) => (Math.round((Number(x) || 0) * 10) / 10).toLocaleString("pt-BR") + "%";
  const maiuscula = (s) => s.charAt(0).toUpperCase() + s.slice(1);
  const dataBR = (d) => { const [, m, dd] = String(d || "").split("-"); return dd && m ? dd + "/" + m : String(d || ""); };
  // tipo sem rótulo: legível em vez do id cru ("tipo_novo" -> "Tipo novo")
  const nomeTipo = (t) => maiuscula(String(t || "").replace(/_/g, " "));
  const sinal = (xp) => (xp > 0 ? "+" : "") + numero(xp);

  function erro(msg) {
    ui.erro.textContent = msg || "";
    ui.erro.hidden = !msg;
  }

  async function carregar() {
    const g = state.gestor;
    if (!g) { ui.resumo.textContent = "Nenhum participante nas metas ainda."; ui.conteudo.replaceChildren(); return; }
    const pedido = ++state.pedido;
    let r;
    try {
      r = await chamar("GET", "/api/metas/resumo?gestor=" + encodeURIComponent(g));
    } catch (e) { if (pedido === state.pedido) erro(e.message); return; }
    if (pedido !== state.pedido) return;
    erro("");
    if (!r || !Array.isArray(r.degraus)) {
      ui.resumo.textContent = "As metas estão desligadas.";
      ui.conteudo.replaceChildren();
      return;
    }
    const trocou = !state.resumo || String(state.resumo.gestor.id) !== String(r.gestor.id);
    state.resumo = r;
    if (trocou || !state.mes) state.mes = r.mes;
    ui.resumo.textContent = r.gestor.nome + " · " + maiuscula(nomeMes(r.mes)) + (r.teste ? " · temporada de teste" : "");
    ui.conteudo.replaceChildren(medalhao(r), blocoExtrato(), blocoHistorico());
    checarDegrau(r, raiz.dataset.eu);
    carregarExtrato();
  }

  // ---------- medalhão: anel até o próximo degrau, medalha do degrau conquistado e as informações do mês ----------
  function medalhao(r) {
    const atual = conquistado(r);
    const prox = r.proximo ? r.degraus.find((x) => x.id === r.proximo.id) : null;
    const de = atual ? atual.xp : 0;
    const ate = prox ? prox.xp : de;
    const fracao = r.sem_carteira ? 0 : prox ? Math.max(0, Math.min(1, (r.xp - de) / Math.max(1, ate - de))) : atual ? 1 : 0;

    const grad = svg("linearGradient", { id: "metasAnelGrad", x1: "0", y1: "0", x2: "1", y2: "1" });
    grad.append(svg("stop", { offset: "0", class: "metas-anel-s1" }), svg("stop", { offset: "1", class: "metas-anel-s2" }));
    const defs = svg("defs"); defs.append(grad);
    const valor = svg("circle", { class: "metas-anel-v", cx: "80", cy: "80", r: "70" });
    valor.style.setProperty("stroke-dasharray", "0 " + CIRCUNF.toFixed(1));
    const desenho = svg("svg", { viewBox: "0 0 160 160", "aria-hidden": "true", focusable: "false" });
    desenho.append(defs, svg("circle", { class: "metas-anel-f", cx: "80", cy: "80", r: "70" }), valor);
    // o anel enche com transição (CSS); valor via CSSOM, permitido pela CSP
    const encher = () => valor.style.setProperty("stroke-dasharray", (CIRCUNF * fracao).toFixed(1) + " " + CIRCUNF.toFixed(1));
    if (calmo()) encher(); else requestAnimationFrame(() => requestAnimationFrame(encher));

    const estado = r.sem_carteira ? "Sem carteira" : !atual ? "Rumo ao Bronze" : r.aguardando_base ? "Conquistado · aguardando a base" : "Conquistado";
    const centro = el("div", { class: "metas-anel-centro" }, [
      atual ? el("span", { class: "metas-medalha-grande", "aria-hidden": "true", text: MEDALHAS[atual.id] || "🏅" }) : el("span", { class: "metas-medalha-vazia", "aria-hidden": "true" }),
      atual ? el("b", { class: "metas-degrau-nome", text: atual.nome }) : null,
      el("small", { text: estado }),
    ]);
    const anel = el("div", { class: "metas-anel", role: "img", "aria-label": (atual ? "Degrau " + atual.nome : "Sem degrau") + (prox ? ", " + Math.round(fracao * 100) + "% do caminho até o " + prox.nome : "") }, [desenho, centro]);

    // XP do mês corre de 0 até o valor (sem animação para quem pediu menos movimento)
    const xpNum = el("b", { text: calmo() ? numero(r.xp) : "0" });
    if (!calmo()) contar(xpNum, r.xp);
    const falta = r.sem_carteira ? el("div", { class: "metas-aviso", text: "Sem clientes na carteira este mês" })
      : prox ? el("div", { class: "metas-falta-linha" }, [el("span", { text: "Faltam " }), el("b", { text: numero(r.proximo.falta) + " XP" }), el("span", { text: " para o " + prox.nome + " " + (MEDALHAS[prox.id] || "") })])
        : el("div", { class: "metas-falta-linha is-topo", text: "Você está no topo: Diamante 💎" });
    const baseSem = Math.round(Number(r.base_semana) || 0);
    const baseMes = Number(r.base_mes) || 0;
    const base = el("div", { class: "metas-base-linha" }, [
      el("span", { text: "Obrigatório da semana: " }), el("b", { class: baseSem >= r.base_minima ? "is-ok" : "", text: baseSem + "%" }),
      el("span", { text: " · do mês: " }), el("b", { class: baseMes >= r.base_minima ? "is-ok" : "", text: pct(baseMes) }),
      el("span", { class: "muted", text: " (mínimo " + r.base_minima + "%)" }),
    ]);
    const selos = [
      r.teste ? el("span", { class: "metas-selo", text: "Temporada de teste" }) : null,
      !r.ligado ? el("span", { class: "metas-selo is-off", text: "Desligada para os gestores" }) : null,
      r.aguardando_base ? el("span", { class: "metas-aviso", text: "O degrau vale quando a base do mês chegar a " + r.base_minima + "%" }) : null,
    ].filter(Boolean);
    const contadores = el("div", { class: "metas-contadores" }, Object.entries(r.contadores || {}).map(([k, n]) => {
      const [ic, rotulo] = CONTADORES[k] || ["•", k];
      const ruim = k === "churn";
      return el("span", { class: "metas-cont" + (n > 0 ? (ruim ? " is-ruim" : " is-ok") : ""), "data-contador": k }, [el("span", { "aria-hidden": "true", text: ic + " " }), el("b", { text: numero(n) }), el("span", { text: " " + rotulo })]);
    }));
    // os quatro degraus do mês com o limiar de cada um
    const degraus = el("ol", { class: "metas-degraus", "aria-label": "Degraus do mês" }, r.degraus.map((x) => el("li", { class: "metas-degrau-chip is-" + x.id + (x.atingido ? " is-ok" : "") + (prox && prox.id === x.id ? " is-prox" : "") }, [
      el("span", { "aria-hidden": "true", text: MEDALHAS[x.id] || "🏅" }), el("span", { text: " " + x.nome + " " }), el("small", { text: numero(x.xp) + " XP" + (x.atingido ? " ✓" : "") }),
    ])));

    const info = el("div", { class: "metas-info" }, [
      el("div", {}, [el("span", { class: "metas-xp metas-xp-grande" }, [el("span", { "aria-hidden": "true", text: "⚡ " }), xpNum, el("span", { text: " XP no mês" })])]),
      falta, r.sem_carteira ? null : base, selos.length ? el("div", { class: "metas-selos" }, selos) : null, contadores, r.sem_carteira ? null : degraus,
    ]);
    return el("section", { class: "cartao metas-medalhao is-" + (atual ? atual.id : "nenhum"), "aria-label": "Degrau do mês" }, [el("div", { class: "metas-brilho", "aria-hidden": "true" }), anel, info]);
  }

  function contar(alvo, ate) {
    const t0 = performance.now();
    const passo = (t) => {
      if (!alvo.isConnected) return;
      const k = Math.min(1, Math.max(0, (t - t0) / 1100));
      alvo.textContent = numero(ate * (1 - Math.pow(1 - k, 3)));
      if (k < 1) requestAnimationFrame(passo);
    };
    requestAnimationFrame(passo);
  }

  // ---------- extrato do mês e meses fechados ----------
  function blocoExtrato() {
    const sel = el("select", { id: "metasMes", class: "campo-curto", "aria-label": "Mês do extrato" });
    sel.addEventListener("change", () => { state.mes = sel.value; carregarExtrato(); });
    return el("section", { class: "cartao metas-bloco" }, [
      el("div", { class: "metas-bloco-topo" }, [el("h2", { text: "Extrato" }), el("span", { class: "metas-total muted", id: "metasTotal" }), sel]),
      el("div", { id: "metasExtrato", class: "metas-extrato" }, [el("p", { class: "muted", text: "Carregando…" })]),
    ]);
  }

  function blocoHistorico() {
    return el("section", { class: "cartao metas-bloco" }, [el("h2", { text: "Meses fechados" }), el("div", { id: "metasHistorico", class: "metas-historico" })]);
  }

  async function carregarExtrato() {
    const pedido = ++state.pedidoExtrato;
    let d;
    try {
      d = await chamar("GET", "/api/metas/extrato?gestor=" + encodeURIComponent(state.gestor) + "&mes=" + encodeURIComponent(state.mes), undefined, { silencioso: true });
    } catch (e) { if (pedido === state.pedidoExtrato) erro(e.message); return; }
    if (pedido !== state.pedidoExtrato || !$("metasExtrato")) return;
    const historico = Array.isArray(d.historico) ? d.historico : [];
    desenharMeses(historico);
    desenharExtrato(Array.isArray(d.eventos) ? d.eventos : []);
    desenharHistorico(historico);
  }

  // meses com evento (o atual) ou fechados
  function desenharMeses(historico) {
    const sel = $("metasMes");
    const meses = [...new Set([state.resumo.mes, state.mes, ...historico.map((m) => m.mes)])].filter(Boolean).sort().reverse();
    sel.replaceChildren(...meses.map((m) => el("option", { value: m, text: maiuscula(nomeMes(m)) })));
    sel.value = state.mes;
  }

  function desenharExtrato(eventos) {
    const caixa = $("metasExtrato");
    const total = eventos.reduce((s, x) => s + (Number(x.xp) || 0), 0);
    $("metasTotal").textContent = eventos.length ? "Total: " + sinal(total) + " XP" : "";
    if (!eventos.length) { caixa.replaceChildren(el("p", { class: "muted metas-vazio", text: "Nenhum ponto neste mês ainda." })); return; }
    const linhas = eventos.map((x) => {
      const tipo = (TIPOS[x.tipo] || nomeTipo(x.tipo)) + (x.tipo === "ajuste" && x.autor_nome ? " · " + x.autor_nome : "");
      return el("tr", { class: x.xp === 0 ? "is-zero" : x.xp < 0 ? "is-neg" : "is-pos" }, [
        el("td", { "data-rotulo": "Data", text: dataBR(x.dia) }),
        el("td", { "data-rotulo": "Cliente", text: x.cliente_nome || "—" }),
        el("td", { "data-rotulo": "O que foi", text: tipo }),
        el("td", { class: "metas-ext-xp", "data-rotulo": "XP", text: sinal(x.xp) }),
        el("td", { class: "metas-ext-motivo", "data-rotulo": "Motivo", text: x.motivo || "" }),
      ]);
    });
    caixa.replaceChildren(el("table", { class: "metas-tabela" }, [
      el("thead", {}, [el("tr", {}, ["Data", "Cliente", "O que foi", "XP", "Motivo"].map((t) => el("th", { scope: "col", text: t })))]),
      el("tbody", {}, linhas),
    ]));
  }

  function desenharHistorico(historico) {
    const caixa = $("metasHistorico");
    if (!historico.length) { caixa.replaceChildren(el("p", { class: "muted metas-vazio", text: "Nenhum mês fechado ainda." })); return; }
    caixa.replaceChildren(el("ul", { class: "metas-hist-lista" }, historico.map((m) => el("li", { class: "metas-hist is-" + (m.degrau || "nenhum") }, [
      el("span", { class: "metas-hist-medalha", "aria-hidden": "true", text: MEDALHAS[m.degrau] || "·" }),
      el("div", { class: "metas-hist-texto" }, [
        el("b", { text: maiuscula(nomeMes(m.mes)) }),
        el("span", { text: (m.degrau ? maiuscula(m.degrau) : "Sem degrau") + " · " + numero(m.xp) + " XP · base " + pct(m.base_pct) }),
      ]),
      m.teste ? el("span", { class: "metas-selo", text: "teste" }) : null,
    ]))));
  }

  // ---------- painel do admin (Task 9): churn para classificar, equipe, pedidos sem vínculo, ajuste manual e regras ----------
  // Dados de GET /api/metas/admin. Churn, equipe e vínculos são redesenhados a cada ação; os formulários de ajuste e de
  // regras só quando são salvos (para não apagar o que o admin está digitando).
  const painel = $("metasAdmin");
  const NOMES_DEGRAUS = { bronze: "Bronze", prata: "Prata", ouro: "Ouro", diamante: "Diamante" };
  // [nome do campo, rótulo, dica, inteiro?]
  const CAMPOS_XP = [
    ["xp.pedido_criativo", "Pedido de criativo (XP)", "", true],
    ["xp.decisao_analise", "Decisão na Análise do dia (XP)", "", true],
    ["xp.semana_100", "Semana com 100% do obrigatório (XP)", "", true],
    ["xp.churn_operacao", "Churn de operação (XP)", "Zero ou negativo. Ex.: -500", true],
  ];
  const CAMPOS_LIMITES = [
    ["tetos.pedido_criativo_semana", "Máximo de criativos que pontuam por semana", "", true],
    ["tetos.decisao_analise_cliente_dia", "Máximo de decisões que pontuam por cliente por dia", "", true],
    ["base_minima_pct", "Base mínima do mês (%)", "O degrau só vale com a base do mês nesse nível", false],
    ["bonus_sem_churn_pct", "Bônus de mês sem churn (%)", "Sobre o XP do mês, quando não há churn de operação", false],
  ];
  const valorDe = (obj, caminho) => caminho.split(".").reduce((o, k) => (o == null ? o : o[k]), obj);

  function selo(n) {
    // o selo do item "Minhas metas" vem do servidor (layout.php, todas as páginas); aqui só acompanha a classificação
    document.querySelectorAll(".metas-menu-selo").forEach((s) => {
      if (n > 0) { s.textContent = String(n); s.title = n + (n === 1 ? " churn para classificar" : " churns para classificar"); } else s.remove();
    });
  }

  const caixaMsg = (id, tipo) => el("div", { class: "aviso aviso-" + tipo + " metas-adm-msg", id, hidden: true, role: tipo === "erro" ? "alert" : "status" });
  function msg(id, texto) {
    const n = $(id);
    if (!n) return;
    n.textContent = texto || "";
    n.hidden = !texto;
  }

  async function carregarAdmin(tudo) {
    let d;
    try {
      d = await chamar("GET", "/api/metas/admin", undefined, { silencioso: true });
    } catch (e) { erro(e.message); return; }
    state.admin = d;
    selo(d.pendencias.length);
    if (tudo || !$("metasRegras")) {
      painel.replaceChildren(
        el("section", { class: "cartao metas-bloco metas-adm", id: "metasChurn", "aria-label": "Churn para classificar" }),
        el("section", { class: "cartao metas-bloco metas-adm", id: "metasPlacar", "aria-label": "Placar do mês" }),
        el("section", { class: "cartao metas-bloco metas-adm", id: "metasVinculo", "aria-label": "Pedidos sem vínculo" }),
        blocoAjuste(d), blocoRegras(d.regras, d.participantes_possiveis),
      );
    }
    desenharChurn(d);
    state.baseMinima = d.regras.base_minima_pct;
    carregarPlacar(state.placarMes);
    desenharVinculo(d);
  }

  // ---------- churn para classificar ----------
  function desenharChurn(d) {
    const caixa = $("metasChurn");
    const lista = d.pendencias;
    const xp = Number(valorDe(d.regras, "xp.churn_operacao")) || 0;
    const topo = el("div", { class: "metas-bloco-topo" }, [el("h2", { text: "Churn para classificar" }), lista.length ? el("span", { class: "metas-conta", text: String(lista.length) }) : null]);
    if (!lista.length) { caixa.replaceChildren(topo, el("p", { class: "muted metas-vazio", text: "Nenhum churn esperando classificação." })); return; }
    const cartoes = lista.map((p) => {
      const obs = el("textarea", { name: "observacao", rows: "2", maxlength: "500", placeholder: "Ex.: cliente fechou a loja; atraso nas entregas…" });
      const botao = (motivo, texto, classe) => {
        const b = el("button", { type: "button", class: "btn btn-pequeno " + classe, "data-motivo": motivo, text: texto });
        b.addEventListener("click", () => classificar(p.id, motivo, obs.value, b));
        return b;
      };
      return el("article", { class: "metas-churn-cartao", "data-id": String(p.id) }, [
        el("div", { class: "metas-churn-cliente" }, [el("b", { text: p.cliente_nome }), el("span", { class: "muted", text: "Gestor: " + (p.gestor_nome || "sem gestor") + " · desde " + dataBR(p.desde) })]),
        el("p", { class: "metas-churn-pergunta", text: "Motivo do churn: comercial ou de operação?" }),
        el("label", {}, [el("span", { text: "Observação (opcional)" }), obs]),
        el("div", { class: "metas-churn-acoes" }, [botao("comercial", "Comercial", "btn-contorno"), botao("operacao", "De operação", "btn-perigo")]),
      ]);
    });
    caixa.replaceChildren(topo,
      el("p", { class: "muted metas-ajuda", text: "Comercial não mexe no XP. De operação tira " + numero(Math.abs(xp)) + " XP do gestor neste mês e o mês perde o bônus sem churn." }),
      caixaMsg("metasChurnErro", "erro"), el("div", { class: "metas-churn-lista" }, cartoes));
  }

  async function classificar(id, motivo, observacao, botao) {
    botao.disabled = true;
    try {
      await chamar("POST", "/api/metas/churn/" + id, { motivo, observacao });
    } catch (e) { botao.disabled = false; msg("metasChurnErro", e.message); return; }
    window.Rotina.toast(motivo === "operacao" ? "Churn de operação registrado." : "Churn comercial registrado.");
    await carregarAdmin();
    carregar();
  }

  // ---------- placar do mês (só admin): ranking por XP por cliente; clicar num nome abre o medalhão e o extrato ----------
  const POS_FIXA = [25, 50, 75, 96];
  const dec1 = (x) => (Math.round((Number(x) || 0) * 10) / 10).toLocaleString("pt-BR", { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const rotuloDegrau = (id) => (MEDALHAS[id] || "") + " " + (NOMES_DEGRAUS[id] || maiuscula(String(id)));

  // trilho com a barra até o XP e as 4 medalhas, na mesma linguagem da faixa da Rotina
  const so7 = (cond, itens) => (cond ? itens : []);

  function barraPlacar(l) {
    const max = Math.max(0, ...l.degraus.map((x) => x.xp));
    const pos = l.degraus.map((x, i) => (max > 0 ? Math.max(8, (x.xp / max) * 96) : POS_FIXA[i] || 96));
    const cheio = max > 0 ? Math.min(100, (l.xp / max) * 96) : 0;
    const barra = el("div", { class: "metas-placar-barra", role: "img", "aria-label": numero(l.xp) + " XP" + (l.proximo ? ", próximo degrau: " + l.proximo.nome : "") }, [
      el("span", { class: "metas-placar-trilho" }, [el("span", { class: "metas-placar-fill" })]),
    ]);
    barra.style.setProperty("--p", Math.max(0, cheio).toFixed(1) + "%");
    l.degraus.forEach((x, i) => {
      const no = el("span", { class: "metas-placar-no is-" + x.id + (x.atingido ? " is-ok" : ""), title: x.nome + " · " + numero(x.xp) + " XP" + (x.atingido ? " (atingido)" : ""), text: MEDALHAS[x.id] || "🏅" });
      no.style.setProperty("--pos", pos[i].toFixed(1) + "%");
      barra.append(no);
    });
    return barra;
  }

  function desenharPlacar(d) {
    const caixa = $("metasPlacar");
    const select = el("select", { id: "metasPlacarMes", "aria-label": "Mês do placar" }, d.meses.map((m) => el("option", { value: m, text: nomeMes(m) + (m === d.meses[0] ? " (atual)" : "") })));
    select.value = d.mes;
    select.addEventListener("change", () => carregarPlacar(select.value));
    const topo = el("div", { class: "metas-bloco-topo" }, [
      el("h2", { text: "Placar do mês" }),
      d.teste ? el("span", { class: "metas-selo", text: "temporada de teste" }) : null,
      el("span", { class: "muted metas-ajuda", text: "Ordem por XP por cliente. Clique num nome para ver o medalhão e o extrato." }),
      select,
    ]);
    const linhas = d.linhas;
    if (!linhas.length) { caixa.replaceChildren(topo, caixaMsg("metasPlacarErro", "erro"), el("p", { class: "muted metas-vazio", text: "Ninguém pontuou neste mês." })); return; }
    const minimo = Number(state.baseMinima) || 0;
    const podio = linhas.filter((l) => l.xp > 0).slice(0, 3);
    const medalhasPodio = ["🥇", "🥈", "🥉"];
    const blocoPodio = podio.length ? el("ol", { class: "metas-podio", "aria-label": "Pódio" }, podio.map((l, i) => el("li", { class: "metas-podio-item is-" + (i + 1) }, [
      el("span", { class: "metas-podio-medalha", "aria-hidden": "true", text: medalhasPodio[i] }),
      el("b", { text: l.nome }),
      el("span", { class: "metas-podio-valor", text: l.xp_por_cliente != null ? dec1(l.xp_por_cliente) + " XP por cliente" : numero(l.xp) + " XP" }),
    ]))) : null;
    const linhasTabela = linhas.map((l) => {
      const nome = el("button", { type: "button", class: "metas-equipe-nome", text: l.nome });
      nome.addEventListener("click", () => abrirGestor(l.id));
      const atual = String(l.id) === String(state.gestor);
      const comBarra = d.atual && l.carteira > 0 && l.degraus.length > 0;
      const c = l.contadores || {};
      const baixo = d.atual && l.base_semana != null && l.base_semana < minimo;
      return el("tr", { "data-gestor": String(l.id), class: atual ? "is-atual" : "" }, [
        el("td", { class: "metas-placar-pos", "data-rotulo": "Posição", text: l.posicao + "º" }),
        el("td", { "data-rotulo": "Gestor" }, [nome]),
        el("td", { class: "metas-num", "data-rotulo": "XP por cliente", text: l.xp_por_cliente != null ? dec1(l.xp_por_cliente) : "—" }),
        el("td", { class: "metas-num", "data-rotulo": "XP", text: numero(l.xp) + " XP" }),
        el("td", { class: "metas-placar-degrau", "data-rotulo": "Degrau" }, [
          el("span", { text: l.degrau ? rotuloDegrau(l.degrau) : l.degraus.some((x) => x.atingido) ? "Aguardando a base" : comBarra ? "Sem degrau ainda" : "—" }),
          comBarra ? barraPlacar(l) : null,
        ]),
        ...so7(d.atual, [el("td", { class: "metas-num" + (baixo ? " is-baixo" : ""), "data-rotulo": "Obrigatório da semana", text: l.base_semana != null ? pct(l.base_semana) : "—" })]),
        el("td", { class: "metas-num", "data-rotulo": "Obrigatório do mês", text: pct(l.base_mes) }),
        ...so7(d.atual, [el("td", { class: "metas-num", "data-rotulo": "Últimos 7 dias", text: l.ganho_7d != null ? "+" + numero(l.ganho_7d) : "—" })]),
        el("td", { class: "metas-placar-cont", "data-rotulo": "Contadores" }, [
          el("span", { title: "Criativos", text: "🎨 " + (c.criativos || 0) }), el("span", { title: "Decisões", text: "✅ " + (c.decisoes || 0) }), el("span", { title: "Churn de operação", text: "⚠️ " + (c.churn || 0) }),
        ]),
        el("td", { class: "metas-placar-pend metas-num" + (l.pendencias_churn > 0 ? " is-alerta" : ""), "data-rotulo": "Churn a classificar", text: String(l.pendencias_churn) }),
      ]);
    });
    const titulos = ["#", "Gestor", "XP por cliente", "XP", "Degrau", ...so7(d.atual, ["Obrigatório da semana"]), "Obrigatório do mês", ...so7(d.atual, ["Últimos 7 dias"]), "Contadores", "Churn a classificar"];
    const tabela = el("table", { class: "metas-equipe metas-placar-tabela" }, [
      el("thead", {}, [el("tr", {}, titulos.map((t) => el("th", { scope: "col", text: t })))]),
      el("tbody", {}, linhasTabela),
    ]);
    caixa.replaceChildren(topo, caixaMsg("metasPlacarErro", "erro"), blocoPodio, el("div", { class: "tabela-rolagem" }, [tabela]));
  }

  async function carregarPlacar(mes) {
    const eu = ++state.pedidoPlacar;
    let d;
    try {
      d = await chamar("GET", "/api/metas/placar" + (mes ? "?mes=" + encodeURIComponent(mes) : ""), undefined, { silencioso: true });
    } catch (e) {
      if (eu === state.pedidoPlacar) { if (!$("metasPlacarErro")) $("metasPlacar").append(caixaMsg("metasPlacarErro", "erro")); msg("metasPlacarErro", e.message); }
      return;
    }
    if (eu !== state.pedidoPlacar) return;
    state.placarMes = d.atual ? "" : d.mes;
    desenharPlacar(d);
  }

  function abrirGestor(id) {
    if (!ui.gestor) return;
    ui.gestor.value = String(id);
    ui.gestor.dispatchEvent(new Event("change"));
    raiz.scrollIntoView({ behavior: calmo() ? "auto" : "smooth", block: "start" });
  }

  // ---------- pedidos de criativo sem vínculo: escolher gestor e cliente ----------
  const opcoes = (lista, vazio) => [el("option", { value: "", text: vazio }), ...lista.map((x) => el("option", { value: String(x.id), text: x.nome }))];

  function desenharVinculo(d) {
    const caixa = $("metasVinculo");
    const topo = el("div", { class: "metas-bloco-topo" }, [el("h2", { text: "Pedidos sem vínculo" })]);
    if (!d.sem_vinculo.length) { caixa.replaceChildren(topo, el("p", { class: "muted metas-vazio", text: "Todos os pedidos de criativo têm gestor e cliente." })); return; }
    const clientes = Array.isArray(d.clientes) ? d.clientes : [];
    const itens = d.sem_vinculo.map((p) => {
      const gestor = el("select", { name: "gestor_id", "aria-label": "Gestor do pedido " + p.codigo }, opcoes(d.equipe, "Gestor…"));
      const cliente = el("select", { name: "cliente_id", "aria-label": "Cliente do pedido " + p.codigo }, opcoes(clientes, "Cliente…"));
      // escolhendo o gestor, os clientes dele vêm primeiro; escolhendo o cliente, o gestor dele é sugerido
      gestor.addEventListener("change", () => {
        const g = Number(gestor.value);
        const escolhido = cliente.value;
        const ordem = [...clientes].sort((a, b) => (b.gestor_id === g) - (a.gestor_id === g));
        cliente.replaceChildren(...opcoes(ordem, "Cliente…"));
        cliente.value = escolhido;
      });
      cliente.addEventListener("change", () => {
        const c = clientes.find((x) => String(x.id) === cliente.value);
        if (c && !gestor.value && d.equipe.some((g) => g.id === c.gestor_id)) gestor.value = String(c.gestor_id);
      });
      const botao = el("button", { type: "button", class: "btn btn-primario btn-pequeno", text: "Vincular" });
      botao.addEventListener("click", () => vincular(p.id, gestor.value, cliente.value, botao));
      return el("li", { class: "metas-vinculo-item", "data-id": String(p.id) }, [
        el("div", { class: "metas-vinculo-texto" }, [
          el("b", { text: p.codigo + " · " + (p.cliente_nome || "sem cliente") }),
          el("span", { class: "muted", text: dataBR(String(p.criado_em).slice(0, 10)) + (p.campos_resumo ? " · " + p.campos_resumo : "") }),
        ]),
        el("div", { class: "metas-vinculo-campos" }, [gestor, cliente, botao]),
      ]);
    });
    caixa.replaceChildren(topo,
      el("p", { class: "muted metas-ajuda", text: "Pedidos de criativo que chegaram sem gestor ou sem cliente não pontuam. Diga de quem é e o pedido passa a contar." }),
      caixaMsg("metasVinculoErro", "erro"), el("ul", { class: "metas-vinculo-lista" }, itens));
  }

  async function vincular(id, gestorId, clienteId, botao) {
    if (!gestorId || !clienteId) { msg("metasVinculoErro", "Escolha o gestor e o cliente do pedido."); return; }
    botao.disabled = true;
    try {
      await chamar("POST", "/api/metas/vincular/" + id, { gestor_id: Number(gestorId), cliente_id: Number(clienteId) });
    } catch (e) { botao.disabled = false; msg("metasVinculoErro", e.message); return; }
    window.Rotina.toast("Pedido vinculado. Ele pontua na próxima atualização das metas.");
    await carregarAdmin();
  }

  // ---------- ajuste manual de XP ----------
  function blocoAjuste(d) {
    const form = el("form", { id: "metasAjuste", class: "metas-ajuste", novalidate: true }, [
      el("label", {}, [el("span", { text: "Gestor" }), el("select", { name: "gestor_id" }, opcoes(d.equipe, "Escolha…"))]),
      el("label", {}, [el("span", { text: "XP (use - para tirar)" }), el("input", { type: "number", name: "xp", step: "1", inputmode: "numeric", placeholder: "Ex.: 50 ou -20" })]),
      el("label", { class: "metas-ajuste-motivo" }, [el("span", { text: "Motivo (aparece no extrato do gestor)" }), el("input", { type: "text", name: "motivo", maxlength: "200", placeholder: "Ex.: criativo contado em dobro" })]),
      el("div", { class: "metas-ajuste-acao" }, [el("button", { type: "submit", class: "btn btn-primario", text: "Lançar ajuste" })]),
    ]);
    // começa em "Escolha…" (não puxa o gestor do seletor do topo: evita dar XP para a pessoa errada)
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      msg("metasAjusteErro", ""); msg("metasAjusteOk", "");
      const f = form.elements;
      if (!f.gestor_id.value) { msg("metasAjusteErro", "Escolha o gestor."); return; }
      if (f.xp.value === "" || !Number.isInteger(Number(f.xp.value))) { msg("metasAjusteErro", "Escreva o XP como número inteiro (pode ser negativo)."); return; }
      const corpo = { gestor_id: Number(f.gestor_id.value), xp: Number(f.xp.value), motivo: f.motivo.value };
      try {
        await chamar("POST", "/api/metas/ajuste", corpo);
      } catch (e) { msg("metasAjusteErro", e.message); return; }
      const nome = (state.admin.equipe.find((g) => g.id === corpo.gestor_id) || {}).nome || "";
      msg("metasAjusteOk", "Ajuste lançado: " + sinal(corpo.xp) + " XP para " + nome + ".");
      f.xp.value = ""; f.motivo.value = "";
      await carregarAdmin();
      if (String(corpo.gestor_id) === String(state.gestor)) carregar();
    });
    return el("section", { class: "cartao metas-bloco metas-adm", "aria-label": "Ajuste manual de XP" }, [
      el("h2", { text: "Ajuste manual de XP" }),
      el("p", { class: "muted metas-ajuda", text: "Para corrigir ou premiar. O motivo é obrigatório e aparece no extrato do gestor." }),
      caixaMsg("metasAjusteErro", "erro"), caixaMsg("metasAjusteOk", "ok"), form,
    ]);
  }

  // ---------- regras ----------
  function campoNumero([nome, rotulo, dica, inteiro], regras) {
    const v = valorDe(regras, nome);
    return el("label", { class: "metas-regra" }, [
      el("span", { text: rotulo }),
      el("input", { type: "number", name: nome, step: inteiro ? "1" : "any", inputmode: inteiro ? "numeric" : "decimal", value: v == null ? "" : String(v) }),
      dica ? el("small", { class: "muted", text: dica }) : null,
    ]);
  }

  function blocoRegras(regras, possiveis) {
    const ligado = el("input", { type: "checkbox", name: "ligado", role: "switch", checked: !!regras.ligado });
    const exemplo = el("p", { class: "metas-exemplo", id: "metasExemplo", "aria-live": "polite" });
    const grupo = (titulo, filhos, classe) => el("fieldset", { class: "metas-regras-grupo" + (classe ? " " + classe : "") }, [el("legend", { text: titulo }), ...filhos]);
    const admins = possiveis.length
      ? possiveis.map((a) => el("label", { class: "check" }, [el("input", { type: "checkbox", name: "admins_participantes", value: String(a.id), checked: (regras.admins_participantes || []).map(Number).includes(Number(a.id)) }), el("span", { text: a.nome })]))
      : [el("p", { class: "muted", text: "Nenhum admin ativo." })];
    const form = el("form", { id: "metasRegras", class: "metas-regras", novalidate: true }, [
      el("p", { class: "aviso aviso-info metas-regras-aviso", text: "Mudanças valem daqui para frente." }),
      grupo("Liga e desliga", [
        el("label", { class: "check metas-chave" }, [ligado, el("span", { class: "metas-chave-texto" }, [el("b", { text: "Metas ligadas" }), el("small", { class: "muted", text: "Gestores veem a faixa e a aba Minhas metas" })])]),
        el("label", { class: "metas-regra" }, [el("span", { text: "Começa a valer em" }), el("input", { type: "date", name: "inicio", value: String(regras.inicio || "") }), el("small", { class: "muted", text: "Antes dessa data é temporada de teste" })]),
      ]),
      grupo("XP de cada ação", CAMPOS_XP.map((c) => campoNumero(c, regras))),
      grupo("Limites, base e bônus", CAMPOS_LIMITES.map((c) => campoNumero(c, regras))),
      grupo("Degraus: XP por cliente no mês", [
        ...Object.keys(NOMES_DEGRAUS).map((k) => campoNumero(["degraus." + k, (MEDALHAS[k] || "") + " " + NOMES_DEGRAUS[k] + " — XP por cliente no mês", "", false], regras)),
        exemplo,
      ]),
      grupo("Admins que também participam", admins, "metas-regras-admins"),
      caixaMsg("metasRegrasErro", "erro"), caixaMsg("metasRegrasOk", "ok"),
      el("div", { class: "metas-regras-acao" }, [el("button", { type: "submit", class: "btn btn-primario", text: "Salvar regras" })]),
    ]);
    const ouro = form.elements["degraus.ouro"];
    const atualizarExemplo = () => {
      const v = Number(ouro.value);
      exemplo.textContent = "Com 10 clientes, o Ouro fica em " + (ouro.value !== "" && Number.isFinite(v) ? numero(10 * v) : "—") + " XP";
    };
    ouro.addEventListener("input", atualizarExemplo);
    atualizarExemplo();
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      msg("metasRegrasErro", ""); msg("metasRegrasOk", "");
      const f = form.elements;
      // número vazio vai como texto vazio: o servidor recusa com a mensagem do campo
      const num = (nome) => (f[nome].value.trim() === "" ? "" : Number(f[nome].value));
      const corpo = {
        ligado: f.ligado.checked, inicio: f.inicio.value, xp: {}, tetos: {}, degraus: {},
        admins_participantes: [...form.querySelectorAll("input[name=admins_participantes]:checked")].map((c) => Number(c.value)),
      };
      [...CAMPOS_XP, ...CAMPOS_LIMITES].forEach(([nome]) => { const [g, k] = nome.split("."); if (k) corpo[g][k] = num(nome); else corpo[g] = num(nome); });
      Object.keys(NOMES_DEGRAUS).forEach((k) => { corpo.degraus[k] = num("degraus." + k); });
      const botao = form.querySelector("button[type=submit]");
      botao.disabled = true;
      try {
        await chamar("POST", "/api/metas/regras", corpo);
      } catch (e) { msg("metasRegrasErro", e.message); return; } finally { botao.disabled = false; }
      await carregarAdmin(true);
      msg("metasRegrasOk", "Regras salvas. Valem daqui para frente.");
      carregar();
    });
    return el("section", { class: "cartao metas-bloco metas-adm", "aria-label": "Regras das metas" }, [el("h2", { text: "Regras" }), form]);
  }

  // admin: seletor de participante; a URL acompanha (?gestor=) para recarregar no mesmo
  if (ui.gestor) {
    state.gestor = ui.gestor.value;
    ui.gestor.addEventListener("change", () => {
      state.gestor = ui.gestor.value;
      const url = new URL(window.location.href);
      url.searchParams.set("gestor", state.gestor);
      window.history.replaceState(null, "", url);
      carregar();
      document.querySelectorAll("#metasPlacar tr[data-gestor]").forEach((tr) => tr.classList.toggle("is-atual", tr.dataset.gestor === state.gestor));
    });
  } else {
    state.gestor = raiz.dataset.eu || raiz.dataset.gestor || "";
  }
  carregar();
  if (painel) carregarAdmin(true);
})();
