// Esteira de Sites (site automático, 09/12/2026): quadro por coluna, prazo colorido, links (prévia, ZIP, domínio), GTM e rastreamento,
// pendências com resposta no próprio cartão e os botões do gestor. Dados de GET /api/sites; ações em POST /api/sites/{id}/{acao}.
// Tudo que vem do servidor entra por textContent (el(..., { text })); links só viram <a> se começarem com http(s).
(function () {
  "use strict";

  const raiz = document.getElementById("sites");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  const quadro = document.getElementById("sitesQuadro");
  const todos = document.getElementById("sitesTodos");
  const state = { cartoes: [], colunas: [], abertos: new Set(), briefing: null };

  // botões por coluna (espelho de Sites::ACOES): [ação, rótulo, pede texto, pergunta]
  const BOTOES = {
    confirmar: [["fazer", "Fazer o site"], ["ja_tem_site", "Já tem site", "Onde está o site atual (link) ou por que não fazer?"]],
    na_fila: [["nao_fazer", "Não fazer", "Por que não fazer?"]],
    falta_dado: [["nao_fazer", "Não fazer", "Por que não fazer?"]],
    em_producao: [["nao_fazer", "Não fazer", "Por que não fazer?"]],
    previa: [["mandei_cliente", "Mandei ao cliente"], ["aprovado", "Aprovado"], ["pedir_ajuste", "Pedir ajuste", "O que mudar na página?"], ["publiquei", "Publiquei"], ["nao_fazer", "Não fazer", "Por que não fazer?"]],
    com_cliente: [["aprovado", "Aprovado"], ["pedir_ajuste", "Pedir ajuste", "O que mudar na página?"], ["publiquei", "Publiquei"], ["nao_fazer", "Não fazer", "Por que não fazer?"]],
    ajuste: [["nao_fazer", "Não fazer", "Por que não fazer?"]],
    aprovado: [["publiquei", "Publiquei"], ["pedir_ajuste", "Pedir ajuste", "O que mudar na página?"], ["nao_fazer", "Não fazer", "Por que não fazer?"]],
    publicado: [["nao_fazer", "Não fazer", "Por que não fazer?"]],
    entregue: [],
    nao_fazer: [["fazer", "Fazer o site"]],
  };
  // briefing do gestor (16/12/2026): espelho de Sites::BRIEFING_COLUNAS e BRIEFING_CAMPOS
  const BRIEFING_COLUNAS = ["confirmar", "na_fila", "falta_dado", "em_producao"];
  const BRIEFING = [
    ["o_que", "O que o cliente quer no site", "Serviços em destaque, oferta, tom da conversa…", 3],
    ["topo", "Topo do site (foto, frase, chamada)", "Ex.: foto da fachada com o dono, frase \"Seu carro pronto no mesmo dia\", botão do WhatsApp", 3],
    ["referencias", "Referências (links)", "Drive, Instagram, sites de que o cliente gosta (um por linha)", 2],
    ["gtm", "GTM do cliente", "GTM-XXXXXXX (se o cliente já tiver)", 0],
    ["outras", "Outras informações", "Qualquer coisa que ajude no site", 2],
  ];
  const RASTREIO = { verde: "🟢 Rastreando", amarelo: "🟡 Rastreamento parcial", vermelho: "🔴 Sem rastreamento" };

  const dm = (d) => (d ? d.slice(8, 10) + "/" + d.slice(5, 7) : "");
  const link = (url, rotulo) => (/^https?:\/\//i.test(url) ? el("a", { href: url, target: "_blank", rel: "noopener noreferrer", text: rotulo }) : el("span", { text: url }));

  async function carregar() {
    try {
      const r = await chamar("GET", "/api/sites" + (todos.checked ? "?todos=1" : ""), undefined, { silencioso: true });
      state.cartoes = r.cartoes;
      state.colunas = r.colunas;
      desenhar();
    } catch (e) { toast(e.message, true); quadro.replaceChildren(el("p", { class: "muted", text: "Não foi possível carregar os sites." })); }
  }

  function prazo(c) {
    if (!c.cor) return c.coluna === "entregue" ? el("span", { class: "sites-prazo is-verde", text: "Entregue" }) : null;
    const d = c.dias_restantes;
    const txt = c.cor === "pausado" ? "Pausado · prazo " + dm(c.prazo_atual)
      : d < 0 ? "Atrasado " + -d + (d === -1 ? " dia" : " dias") + " · " + dm(c.prazo_atual)
      : d === 0 ? "Vence hoje" : "Faltam " + d + (d === 1 ? " dia" : " dias") + " · " + dm(c.prazo_atual);
    return el("span", { class: "sites-prazo is-" + c.cor, text: txt });
  }

  async function agir(c, acao, rotulo, pergunta, caixa) {
    let texto = "";
    if (pergunta) {
      const campo = caixa.querySelector("textarea[data-acao='" + acao + "']");
      if (!campo) {
        const t = el("textarea", { rows: "3", "data-acao": acao, placeholder: pergunta, "aria-label": pergunta });
        const enviar = el("button", { class: "btn btn-primario btn-pequeno", type: "button", text: "Enviar" });
        enviar.addEventListener("click", () => agir(c, acao, rotulo, pergunta, caixa));
        caixa.append(el("div", { class: "sites-texto" }, [t, enviar]));
        t.focus();
        return;
      }
      texto = campo.value.trim();
      if (!texto) { toast(pergunta, true); campo.focus(); return; }
    } else if (!(await confirmar(rotulo + ": " + c.cliente_nome + "?", rotulo))) {
      return;
    }
    try {
      await chamar("POST", "/api/sites/" + c.id + "/" + acao, { texto });
      toast(rotulo + " · " + c.cliente_nome);
      carregar();
    } catch (e) { toast(e.message, true); }
  }

  async function responder(c, p, campo) {
    const texto = campo.value.trim();
    if (!texto) { toast("Escreva a resposta.", true); campo.focus(); return; }
    try {
      await chamar("POST", "/api/sites/" + c.id + "/responder_pendencia", { texto, pendencia: p.id });
      toast("Resposta enviada ao escritório.");
      carregar();
    } catch (e) { toast(e.message, true); }
  }

  function hora(iso) { return iso ? dm(iso.slice(0, 10)) + " " + iso.slice(11, 16) : ""; }

  // um formulário de briefing por vez; o que foi digitado sobrevive ao recarregamento do quadro
  function guardarBriefingAberto() {
    const f = quadro.querySelector("form.sites-briefing");
    if (!f) { state.briefing = null; return; }
    const valores = {};
    BRIEFING.forEach(([nome]) => { valores[nome] = f.elements[nome].value; });
    state.briefing = { id: Number(f.dataset.site), valores };
  }

  function formBriefing(c, caixa, valores, focar) {
    quadro.querySelectorAll("form.sites-briefing").forEach((f) => f.remove());
    const atual = valores || (c.extra || {}).briefing || {};
    const form = el("form", { class: "sites-briefing", "aria-label": "Briefing do gestor", "data-site": String(c.id) });
    BRIEFING.forEach(([nome, rotulo, dica, linhas]) => {
      const campo = linhas
        ? el("textarea", { name: nome, rows: String(linhas), maxlength: "5000", placeholder: dica })
        : el("input", { name: nome, type: "text", maxlength: "20", placeholder: dica, autocomplete: "off", spellcheck: "false" });
      campo.value = atual[nome] || "";
      form.append(el("label", {}, [el("span", { text: rotulo }), campo]));
    });
    const salvar = el("button", { class: "btn btn-primario btn-pequeno", type: "submit", text: "Salvar" });
    const cancelar = el("button", { class: "btn btn-contorno btn-pequeno", type: "button", text: "Cancelar" });
    cancelar.addEventListener("click", () => { state.briefing = null; form.remove(); });
    form.append(el("p", { class: "muted", text: "O escritório usa isso para montar o site. Pode salvar de novo até o site entrar em prévia." }), el("div", { class: "sites-acoes" }, [salvar, cancelar]));
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const dados = {};
      BRIEFING.forEach(([nome]) => { dados[nome] = form.elements[nome].value.trim(); });
      if (!Object.values(dados).some(Boolean)) { toast("Preencha pelo menos um campo.", true); return; }
      salvar.disabled = true;
      try {
        await chamar("POST", "/api/sites/" + c.id + "/briefing", dados);
        state.briefing = null;
        form.remove();
        toast("Briefing salvo · " + c.cliente_nome);
        carregar();
      } catch (e) { toast(e.message, true); salvar.disabled = false; }
    });
    caixa.after(form);
    state.briefing = { id: c.id, valores: null };
    if (focar) form.elements.o_que.focus();
  }

  function blocoBriefing(c, b) {
    const itens = BRIEFING.filter(([nome]) => b[nome]).map(([nome, rotulo]) => el("li", {}, [el("strong", { text: rotulo.replace(/ \(.*\)$/, "") + ": " }), el("span", { text: b[nome] })]));
    const d = el("details", { class: "sites-briefing-ver" }, [
      el("summary", { text: "📝 Briefing do gestor" + (b.quem ? " · " + b.quem : "") + (b.t ? " · " + hora(b.t) : "") }),
      el("ul", {}, itens),
    ]);
    const chave = "b" + c.id;
    if (state.abertos.has(chave)) d.open = true;
    d.addEventListener("toggle", () => { d.open ? state.abertos.add(chave) : state.abertos.delete(chave); });
    return d;
  }

  function cartao(c) {
    const x = c.extra || {};
    const links = [
      x.previa ? link(x.previa, "Prévia") : null,
      x.zip ? link(x.zip, "ZIP para a HostGator") : null,
      x.dominio || c.dominio_cliente ? el("span", { text: "🌐 " + (x.dominio || c.dominio_cliente) }) : null,
      x.briefing && x.briefing.gtm && x.briefing.gtm !== x.gtm ? el("span", { text: "GTM " + x.briefing.gtm + " (do gestor)" }) : (x.gtm ? el("span", { text: "GTM " + x.gtm }) : null),
      x.rastreamento ? el("span", { text: RASTREIO[x.rastreamento] || x.rastreamento }) : null,
    ].filter(Boolean);

    const pend = (x.pendencias || []).map((p) => {
      const item = el("li", { class: "sites-pendencia" }, [el("strong", { text: p.texto }), el("span", { class: "muted", text: " · " + (p.quem === "guilherme" ? "Guilherme" : "gestor") })]);
      if (p.resposta) {
        item.append(el("p", { class: "sites-resposta", text: "Sua resposta: " + p.resposta }));
      } else {
        const campo = el("textarea", { rows: "2", placeholder: "Responda aqui (ou mande o link do Drive)", "aria-label": "Resposta para: " + p.texto });
        const b = el("button", { class: "btn btn-contorno btn-pequeno", type: "button", text: "Responder" });
        b.addEventListener("click", () => responder(c, p, campo));
        item.append(el("div", { class: "sites-texto" }, [campo, b]));
      }
      return item;
    });

    const acoes = el("div", { class: "sites-acoes" });
    (BOTOES[c.coluna] || []).forEach(([acao, rotulo, pergunta]) => {
      const b = el("button", { class: "btn btn-pequeno " + (acao === "nao_fazer" || acao === "ja_tem_site" ? "btn-contorno" : "btn-primario"), type: "button", text: rotulo });
      b.addEventListener("click", () => agir(c, acao, rotulo, pergunta, acoes));
      acoes.append(b);
    });
    if (BRIEFING_COLUNAS.includes(c.coluna)) {
      const b = el("button", { class: "btn btn-pequeno btn-contorno", type: "button", text: x.briefing ? "Editar briefing" : "Incrementar pedido" });
      b.addEventListener("click", () => { if (!acoes.parentNode.querySelector("form.sites-briefing")) formBriefing(c, acoes, null, true); });
      acoes.prepend(b);
    }

    const linha = el("details", { class: "sites-linha" }, [el("summary", { text: "Linha do tempo" }),
      el("ol", {}, (x.linha || []).slice().reverse().map((l) => el("li", {}, [el("span", { class: "muted", text: dm(l.t.slice(0, 10)) + " " + l.t.slice(11, 16) + " · " + l.quem + " " }), el("span", { text: l.texto })])))]);
    if (state.abertos.has(c.id)) linha.open = true;
    linha.addEventListener("toggle", () => { linha.open ? state.abertos.add(c.id) : state.abertos.delete(c.id); });

    const art = el("article", { class: "cliente-card sites-cartao", "data-site": c.id }, [
      el("div", { class: "sites-cartao-topo" }, [el("strong", { text: c.cliente_nome }), prazo(c)]),
      el("p", { class: "muted", text: "Gestor: " + (c.gestor_nome || "sem gestor") }),
      c.aguardando_briefing ? el("p", { class: "sites-espera", text: "⏳ Aguardando briefing até " + hora(c.aguardar_briefing_ate) + " · depois o escritório começa só com a ficha" }) : null,
      x.briefing ? blocoBriefing(c, x.briefing) : null,
      links.length ? el("div", { class: "sites-links" }, links) : null,
      pend.length ? el("ul", { class: "sites-pendencias", "aria-label": "O que falta" }, pend) : null,
      acoes.childElementCount ? acoes : null,
      (x.linha || []).length ? linha : null,
    ]);
    // o recarregamento de 60 s não fecha o formulário aberto
    const aberto = state.briefing;
    if (aberto && aberto.id === c.id && BRIEFING_COLUNAS.includes(c.coluna)) setTimeout(() => { const cx = art.querySelector(".sites-acoes"); if (cx && art.isConnected && !art.querySelector("form.sites-briefing")) formBriefing(c, cx, aberto.valores, false); });
    return art;
  }

  function desenhar() {
    guardarBriefingAberto();
    const mostrar = state.colunas.filter((col) => col.id !== "nao_fazer" || todos.checked);
    quadro.style.gridTemplateColumns = "repeat(" + mostrar.length + ", minmax(250px, 1fr))";
    quadro.replaceChildren(...mostrar.map((col) => {
      const doCol = state.cartoes.filter((c) => c.coluna === col.id);
      const sec = el("section", { class: "kanban-coluna", "aria-label": col.nome }, [
        el("header", { class: "kanban-topo" }, [el("span", { class: "kanban-ponto" }), el("strong", { text: col.nome }), el("span", { class: "kanban-qtd", text: String(doCol.length) })]),
        el("div", { class: "kanban-cartoes" }, doCol.length ? doCol.map(cartao) : [el("p", { class: "kanban-vazio muted", text: "Nada aqui" })]),
      ]);
      sec.style.setProperty("--col", col.cor);
      return sec;
    }));
  }

  todos.addEventListener("change", carregar);
  carregar();
  setInterval(() => { if (!document.hidden && !quadro.querySelector("textarea:focus, input:focus")) carregar(); }, 60000);
})();
