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
  const state = { gestor: "", resumo: null, mes: "", pedido: 0, pedidoExtrato: 0 };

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
      falta, base, selos.length ? el("div", { class: "metas-selos" }, selos) : null, contadores, degraus,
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

  // admin: seletor de participante; a URL acompanha (?gestor=) para recarregar no mesmo
  if (ui.gestor) {
    state.gestor = ui.gestor.value;
    ui.gestor.addEventListener("change", () => {
      state.gestor = ui.gestor.value;
      const url = new URL(window.location.href);
      url.searchParams.set("gestor", state.gestor);
      window.history.replaceState(null, "", url);
      carregar();
    });
  } else {
    state.gestor = raiz.dataset.eu || raiz.dataset.gestor || "";
  }
  carregar();
})();
