// Ficha do cliente, secao "Para os agentes" (pedido do dono 30/11/2026):
// - contas do Meta e do Google Ads e paginas do Facebook/Instagram puxadas das integracoes: menu com pesquisa por nome;
// - cores da marca clicaveis (paleta + cor livre).
// Os valores vao para um campo escondido e o salvamento automatico da ficha cuida do resto (eventos input/change).
(function () {
  "use strict";

  const { el, chamar, toast } = window.Rotina;

  // conta de anuncios Meta escolhida: a pagina e o Instagram que ela usa entram sozinhos em "Paginas" (pedido do dono 30/11/2026)
  async function puxarPaginas(conta) {
    try {
      const r = await chamar("GET", "/api/plataformas/meta/paginas?conta=" + encodeURIComponent(conta));
      if (!r.paginas.length) { toast("Essa conta de anúncios não tem página vinculada no Meta."); return; }
      const caixa = document.querySelector("[data-busca-varias]");
      if (caixa) { caixa.dispatchEvent(new CustomEvent("busca-adicionar", { detail: r.paginas })); }
      else {
        const campo = document.querySelector("input[name=meta_paginas]");
        if (!campo) return;
        const atuais = campo.value.split(/\s*;\s*/).filter(Boolean);
        r.paginas.forEach((p) => { if (!atuais.includes(p.valor)) atuais.push(p.valor); });
        campo.value = atuais.join("; ");
        avisar(campo);
      }
      toast("Página e Instagram da conta vinculados: " + r.paginas.map((p) => p.nome + (p.extra.startsWith("@") ? " " + p.extra : "")).join(", "));
    } catch (e) {
      toast(e.message, true);
    }
  }
  const normal = (t) => String(t || "").toLocaleLowerCase("pt-BR").normalize("NFD").replace(/[̀-ͯ]/g, "");
  const avisar = (campo) => { campo.dispatchEvent(new Event("input", { bubbles: true })); campo.dispatchEvent(new Event("change", { bubbles: true })); };

  // ---------- menu com pesquisa (uma conta, ou varias paginas) ----------
  document.querySelectorAll("[data-busca]").forEach((caixa) => {
    const campo = caixa.querySelector("input[type=hidden]");
    const opcoes = JSON.parse(caixa.dataset.opcoes || "[]");
    const multi = caixa.hasAttribute("data-busca-varias");
    const valores = () => (multi ? campo.value.split(/\s*;\s*/).filter(Boolean) : campo.value ? [campo.value] : []);
    const guardar = (lista) => { campo.value = multi ? lista.join("; ") : (lista[0] || ""); avisar(campo); desenhar(); };
    const rotuloDe = (v) => { const o = opcoes.find((x) => x.valor === v); return o ? o : { nome: v, extra: "não encontrada na integração" }; };

    const topo = el("div", { class: "busca-topo" });
    const painel = el("div", { class: "busca-painel", hidden: true });
    const pesquisa = el("input", { type: "search", class: "busca-pesquisa", placeholder: "Pesquisar pelo nome…", autocomplete: "off", "data-sem-emoji": "" });
    const lista = el("div", { class: "busca-lista", role: "listbox" });
    painel.append(pesquisa, lista);
    caixa.append(topo, painel);

    function desenhar() {
      const vs = valores();
      if (multi) {
        topo.replaceChildren(...vs.map((v) => {
          const o = rotuloDe(v);
          return el("span", { class: "busca-chip", title: v }, [el("span", { text: o.nome }), o.extra ? el("small", { text: o.extra }) : null,
            el("button", { type: "button", class: "busca-tirar", "data-tirar": v, "aria-label": "Tirar " + o.nome, text: "×" })]);
        }), el("button", { type: "button", class: "busca-abrir busca-mais", text: "+ Página" }));
      } else {
        const o = vs.length ? rotuloDe(vs[0]) : null;
        topo.replaceChildren(el("button", { type: "button", class: "busca-abrir busca-atual" + (o ? "" : " is-vazio") }, o
          ? [el("span", { class: "busca-nome", text: o.nome }), el("small", { text: o.extra || vs[0] })]
          : [el("span", { class: "busca-nome", text: "Escolher conta…" })]));
      }
    }

    function filtrar() {
      const q = normal(pesquisa.value);
      const vs = valores();
      const achados = opcoes.filter((o) => !q || normal(o.nome + " " + o.extra + " " + o.valor).includes(q)).slice(0, 60);
      const itens = achados.map((o) => el("button", { type: "button", class: "busca-op" + (vs.includes(o.valor) ? " is-sel" : ""), "data-valor": o.valor, role: "option" },
        [el("span", { text: o.nome }), el("small", { text: o.extra })]));
      if (!multi && vs.length) itens.unshift(el("button", { type: "button", class: "busca-op busca-limpar", "data-valor": "" }, [el("span", { text: "Nenhuma (tirar a vinculação)" })]));
      lista.replaceChildren(...(itens.length ? itens : [el("p", { class: "busca-nada", text: "Nada encontrado." })]));
    }

    const abrir = (sim) => {
      painel.hidden = !sim;
      caixa.classList.toggle("is-aberta", sim);
      if (sim) { pesquisa.value = ""; filtrar(); pesquisa.focus(); }
    };

    caixa.addEventListener("click", (ev) => {
      const tirar = ev.target.closest("[data-tirar]");
      if (tirar) return guardar(valores().filter((v) => v !== tirar.dataset.tirar));
      if (ev.target.closest(".busca-abrir")) return abrir(painel.hidden);
      const op = ev.target.closest(".busca-op");
      if (!op) return;
      const v = op.dataset.valor;
      if (multi) { const vs = valores(); guardar(vs.includes(v) ? vs.filter((x) => x !== v) : [...vs, v]); filtrar(); pesquisa.focus(); }
      else { guardar(v ? [v] : []); abrir(false); if (v && campo.name === "meta_conta_id") puxarPaginas(v); }
    });
    pesquisa.addEventListener("input", (ev) => { ev.stopPropagation(); filtrar(); });
    pesquisa.addEventListener("change", (ev) => ev.stopPropagation());
    pesquisa.addEventListener("keydown", (ev) => {
      if (ev.key === "Escape") { abrir(false); ev.preventDefault(); }
      if (ev.key === "Enter") { ev.preventDefault(); const primeiro = lista.querySelector(".busca-op:not(.busca-limpar)"); if (primeiro) primeiro.click(); }
    });
    document.addEventListener("click", (ev) => { if (!painel.hidden && !caixa.contains(ev.target)) abrir(false); });
    // paginas vindas da conta de anuncios: entram nas opcoes e na escolha, sem tirar as que ja estavam
    caixa.addEventListener("busca-adicionar", (ev) => {
      const vs = valores();
      ev.detail.forEach((p) => { if (!opcoes.some((o) => o.valor === p.valor)) opcoes.push(p); if (!vs.includes(p.valor)) vs.push(p.valor); });
      guardar(vs);
    });
    desenhar();
  });

  // ---------- cores da marca ----------
  // paleta so com cores RGB puras (canais 00/80/FF) e um painel mais claro (pedido do dono 01/12/2026)
  const GRUPOS_CORES = [
    ["Básicas", ["#ff0000", "#ff8000", "#ffff00", "#00ff00", "#00ffff", "#0000ff", "#8000ff", "#ff00ff"]],
    ["Escuras", ["#800000", "#804000", "#808000", "#008000", "#008080", "#000080", "#400080", "#800080"]],
    ["Neutras", ["#000000", "#404040", "#808080", "#c0c0c0", "#ffffff"]],
  ];
  const hexValido = (t) => {
    let v = String(t || "").trim().toLowerCase().replace(/^#?/, "#");
    if (/^#[0-9a-f]{3}$/.test(v)) v = "#" + v.slice(1).split("").map((c) => c + c).join("");
    return /^#[0-9a-f]{6}$/.test(v) ? v : null;
  };
  document.querySelectorAll("[data-cores-marca]").forEach((caixa) => {
    const campo = caixa.querySelector("input[type=hidden]");
    const lista = () => campo.value.split(/\s*,\s*/).filter(Boolean);
    const guardar = (l) => { campo.value = l.join(", "); avisar(campo); desenhar(); };
    const escolhidas = el("div", { class: "cores-escolhidas" });
    const paleta = el("div", { class: "cores-paleta", hidden: true, role: "dialog", "aria-label": "Escolher cores da marca" });
    const livre = el("input", { type: "color", class: "cores-livre-input", value: "#ff0000", title: "Abrir o seletor de cor", "aria-label": "Abrir o seletor de cor" });
    const amostra = el("label", { class: "cores-amostra", title: "Abrir o seletor de cor", cor: "#ff0000" }, [livre]);
    const hex = el("input", { type: "text", class: "cores-hex", value: "#ff0000", maxlength: "7", spellcheck: "false", autocomplete: "off", "aria-label": "Código da cor (#RRGGBB)", "data-sem-emoji": "" });
    const botaoAdd = el("button", { type: "button", class: "btn btn-primario btn-mini cores-add", text: "Adicionar" });
    paleta.append(
      el("div", { class: "cores-cabeca" }, [el("strong", { text: "Cores da marca" }), el("button", { type: "button", class: "cores-fechar", "data-cores-fechar": "", "aria-label": "Fechar", text: "×" })]),
      ...GRUPOS_CORES.map(([nome, cores]) => el("div", { class: "cores-grupo" }, [el("span", { class: "cores-grupo-nome", text: nome }),
        el("div", { class: "cores-grade" }, cores.map((c) => el("button", { type: "button", class: "cor-op", "data-cor-op": c, title: c.toUpperCase(), "aria-label": "Cor " + c, cor: c })))])),
      el("div", { class: "cores-grupo" }, [el("span", { class: "cores-grupo-nome", text: "Outra cor" }), el("div", { class: "cores-outra" }, [amostra, hex, botaoAdd])]),
    );
    caixa.append(escolhidas, paleta);

    const mostrarLivre = (v) => { amostra.style.background = v; livre.value = v; hex.value = v; hex.classList.remove("is-erro"); };

    function desenhar() {
      const l = lista();
      escolhidas.replaceChildren(...l.map((c) => {
        const ehHex = /^#[0-9a-f]{6}$/i.test(c);
        return el("button", { type: "button", class: "cor-chip" + (ehHex ? " is-bola" : ""), "data-cor-tirar": c, title: c + " (clique para tirar)", "aria-label": "Tirar " + c }, ehHex ? [el("span", { class: "cor-bola", cor: c }), el("span", { class: "cor-x", text: "×" })] : [el("span", { text: c }), el("span", { class: "cor-x", text: "×" })]);
      }), el("button", { type: "button", class: "cor-adicionar", "data-cores-abrir": "", text: l.length ? "+" : "Escolher cores" }));
      paleta.querySelectorAll("[data-cor-op]").forEach((b) => b.classList.toggle("is-sel", l.includes(b.dataset.corOp)));
    }
    const adicionarLivre = () => {
      const v = hexValido(hex.value);
      if (!v) { hex.classList.add("is-erro"); hex.focus(); return; }
      mostrarLivre(v);
      if (!lista().includes(v)) guardar([...lista(), v]);
    };

    caixa.addEventListener("click", (ev) => {
      if (ev.target.closest("[data-cores-abrir]")) { paleta.hidden = !paleta.hidden; return; }
      if (ev.target.closest("[data-cores-fechar]")) { paleta.hidden = true; return; }
      if (ev.target === botaoAdd) return adicionarLivre();
      const tirar = ev.target.closest("[data-cor-tirar]");
      if (tirar) return guardar(lista().filter((c) => c !== tirar.dataset.corTirar));
      const op = ev.target.closest("[data-cor-op]");
      if (op) { const c = op.dataset.corOp; const l = lista(); guardar(l.includes(c) ? l.filter((x) => x !== c) : [...l, c]); }
    });
    // o seletor do navegador so mostra a cor; "Adicionar" (ou Enter) guarda
    [livre, hex].forEach((n) => ["input", "change"].forEach((t) => n.addEventListener(t, (ev) => ev.stopPropagation())));
    livre.addEventListener("input", () => mostrarLivre(livre.value.toLowerCase()));
    hex.addEventListener("input", () => { const v = hexValido(hex.value); hex.classList.toggle("is-erro", !v && hex.value.length >= 4); if (v) { amostra.style.background = v; livre.value = v; } });
    hex.addEventListener("keydown", (ev) => { if (ev.key === "Enter") { ev.preventDefault(); adicionarLivre(); } if (ev.key === "Escape") paleta.hidden = true; });
    document.addEventListener("click", (ev) => { if (!paleta.hidden && !caixa.contains(ev.target)) paleta.hidden = true; });
    desenhar();
  });
  // ---------- acompanhamento (campos da Rotina do ClickUp), salva na hora (02/12/2026) ----------
  const acomp = document.querySelector("[data-acomp-cliente]");
  if (acomp) acomp.addEventListener("change", async (ev) => {
    const sel = ev.target.closest("[data-acomp]");
    if (!sel) return;
    ev.stopPropagation();
    try {
      await chamar("POST", "/api/clientes/" + acomp.dataset.acompCliente + "/acompanhamento", { campo: sel.dataset.acomp, valor: sel.value }, { silencioso: true });
      sel.closest(".acomp-campo").dataset.valor = sel.value;
      toast("Salvo.");
    } catch (e) { toast(e.message, true); }
  });
})();
