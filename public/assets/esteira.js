// Esteiras (mapa do dono, 02/12/2026): quadro da Esteira de Social Media (aba Designer) / Video Maker.
// Arrastar o cartao muda a coluna; clicar abre a gaveta com responsavel, dia, link e observacao.
(function () {
  "use strict";

  const raiz = document.getElementById("esteira");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const tipo = raiz.dataset.tipo;
  const admin = raiz.dataset.papel === "admin";
  const DIAS = [["segunda", "Seg"], ["terca", "Ter"], ["quarta", "Qua"], ["quinta", "Qui"], ["sexta", "Sex"]];
  const nomeDia = (d) => (DIAS.find((x) => x[0] === d) || [0, "sem dia"])[1];
  const state = { cartoes: [], colunas: [], pessoas: [], arrastando: null };
  const ui = { quadro: $("esteiraQuadro"), hoje: $("esteiraHoje"), pessoa: $("esteiraPessoa"), gaveta: $("gaveta"), fundo: $("gavetaFundo") };
  const url = "/api/esteira/" + tipo;

  async function carregar() {
    try {
      const r = await chamar("GET", url + (ui.pessoa && ui.pessoa.value ? "?responsavel=" + ui.pessoa.value : ""), undefined, { silencioso: true });
      Object.assign(state, { cartoes: r.cartoes, colunas: r.colunas, pessoas: r.pessoas });
      desenhar();
    } catch (e) { toast(e.message, true); }
  }

  const ultima = () => state.colunas[state.colunas.length - 1].id;

  function cartao(c) {
    const col = state.colunas.find((x) => x.id === c.coluna) || {};
    return el("button", { type: "button", class: "cartao cliente-card esteira-card" + (c.dia === raiz.dataset.hoje ? " is-hoje" : ""), draggable: "true", "data-id": c.id, "data-coluna": c.coluna }, [
      el("strong", { class: "cliente-nome", text: c.cliente_nome }),
      el("span", { class: "esteira-linha" }, [
        c.rebranding ? el("span", { class: "esteira-selo is-rebranding", text: "Re-Branding" }) : null,
        el("span", { class: "esteira-selo", text: nomeDia(c.dia) }),
        c.link ? el("span", { class: "esteira-selo is-link", title: c.link, text: "🔗 link" }) : null,
      ]),
      el("span", { class: "muted esteira-resp", text: c.responsavel_nome || "Sem responsável" }),
    ]);
  }

  function desenhar() {
    // de hoje: os clientes do dia (que nao estao na ultima coluna)
    const hoje = state.cartoes.filter((c) => c.dia === raiz.dataset.hoje && c.coluna !== ultima());
    ui.hoje.replaceChildren(el("h2", { text: "Hoje" + (raiz.dataset.hoje ? " · " + nomeDia(raiz.dataset.hoje) : "") }),
      hoje.length ? el("div", { class: "esteira-hoje-lista" }, hoje.map((c) => el("button", { type: "button", class: "esteira-hoje-item", "data-id": c.id }, [el("strong", { text: c.cliente_nome }), el("small", { text: (state.colunas.find((x) => x.id === c.coluna) || {}).nome || c.coluna })])))
        : el("p", { class: "muted", text: raiz.dataset.hoje ? "Nenhum cliente pendente hoje." : "Fim de semana." }));
    ui.quadro.replaceChildren(...state.colunas.map((col) => {
      const lista = state.cartoes.filter((c) => c.coluna === col.id);
      const sec = el("section", { class: "kanban-coluna esteira-coluna", "data-coluna": col.id }, [
        el("header", { class: "kanban-topo" }, [el("span", { class: "kanban-ponto" }), el("strong", { text: col.nome }), el("span", { class: "kanban-qtd", text: String(lista.length) })]),
        el("div", { class: "kanban-cartoes", "data-soltar": "" }, lista.length ? lista.map(cartao) : [el("p", { class: "kanban-vazio muted", text: "Arraste um cliente para cá" })]),
      ]);
      sec.style.setProperty("--col", col.cor);
      return sec;
    }));
  }

  // ---- arrastar entre colunas
  ui.quadro.addEventListener("dragstart", (ev) => { const c = ev.target.closest(".esteira-card"); if (!c) return; state.arrastando = c; c.classList.add("is-arrastando"); ev.dataTransfer.effectAllowed = "move"; ev.dataTransfer.setData("text/plain", c.dataset.id); });
  ui.quadro.addEventListener("dragend", () => { if (state.arrastando) state.arrastando.classList.remove("is-arrastando"); state.arrastando = null; ui.quadro.querySelectorAll(".is-alvo").forEach((n) => n.classList.remove("is-alvo")); });
  ui.quadro.addEventListener("dragover", (ev) => { const col = ev.target.closest(".esteira-coluna"); if (!col || !state.arrastando) return; ev.preventDefault(); ui.quadro.querySelectorAll(".is-alvo").forEach((n) => n !== col && n.classList.remove("is-alvo")); col.classList.add("is-alvo"); });
  ui.quadro.addEventListener("drop", async (ev) => {
    const col = ev.target.closest(".esteira-coluna");
    if (!col || !state.arrastando) return;
    ev.preventDefault();
    const id = parseInt(state.arrastando.dataset.id, 10);
    const c = state.cartoes.find((x) => x.id === id);
    if (!c || c.coluna === col.dataset.coluna) return;
    const antes = c.coluna;
    c.coluna = col.dataset.coluna;
    if (tipo === "social" && c.coluna === "aprovado") c.rebranding = false;
    desenhar();
    try { await chamar("POST", url + "/" + id + "/mover", { coluna: c.coluna }, { silencioso: true }); }
    catch (e) { c.coluna = antes; desenhar(); toast(e.message, true); }
  });

  // ---- gaveta do cliente
  const fechar = () => { ui.gaveta.hidden = true; ui.fundo.hidden = true; };
  ui.fundo.addEventListener("click", fechar);
  document.addEventListener("keydown", (ev) => { if (ev.key === "Escape" && !ui.gaveta.hidden) fechar(); });
  function abrir(id) {
    const c = state.cartoes.find((x) => x.id === id);
    if (!c) return;
    const opcoes = (sel, itens, valor) => { sel.replaceChildren(...itens.map(([v, t]) => el("option", { value: String(v), text: t }))); sel.value = String(valor); return sel; };
    const resp = opcoes(el("select", { name: "responsavel_id", disabled: !admin }), [["", "Sem responsável"], ...state.pessoas.map((p) => [p.id, p.nome])], c.responsavel_id || "");
    const dia = opcoes(el("select", { name: "dia" }), [["", "Sem dia"], ...DIAS], c.dia);
    const link = el("input", { type: "url", name: "link", value: c.link, placeholder: tipo === "video" ? "Link do material gravado" : "Link das artes (Drive, Canva...)" });
    const obs = el("textarea", { name: "observacao", rows: "4", placeholder: "Observação" });
    obs.value = c.observacao;
    const salvar = el("button", { type: "submit", class: "btn btn-primario", text: "Salvar" });
    const form = el("form", { class: "esteira-form" }, [
      el("label", {}, [el("span", { text: "Responsável" }), resp]),
      el("label", {}, [el("span", { text: "Dia na rotina" }), dia]),
      el("label", {}, [el("span", { text: "Link" }), link]),
      el("label", {}, [el("span", { text: "Observação" }), obs]),
      salvar,
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const dados = { dia: dia.value, link: link.value, observacao: obs.value };
      if (admin) dados.responsavel_id = resp.value;
      try { await chamar("POST", url + "/" + c.id, dados); toast("Salvo."); fechar(); carregar(); } catch (e) { toast(e.message, true); }
    });
    const tirar = admin ? el("button", { type: "button", class: "btn btn-perigo btn-mini", text: "Tirar da esteira" }) : null;
    if (tirar) tirar.addEventListener("click", async () => {
      if (!(await confirmar("Tirar " + c.cliente_nome + " da esteira?", "Tirar", true))) return;
      try { await chamar("POST", url + "/" + c.id + "/excluir", {}); fechar(); carregar(); } catch (e) { toast(e.message, true); }
    });
    const fecharBtn = el("button", { type: "button", class: "btn btn-icone", "aria-label": "Fechar", text: "✕" });
    fecharBtn.addEventListener("click", fechar);
    ui.gaveta.replaceChildren(
      el("div", { class: "gaveta-topo" }, [el("h2", { text: c.cliente_nome }), fecharBtn]),
      el("p", { class: "muted" }, [el("a", { href: "/clientes/" + c.cliente_id, text: "Abrir ficha do cliente" })]),
      form, tirar,
    );
    ui.gaveta.hidden = false;
    ui.fundo.hidden = false;
  }
  raiz.addEventListener("click", (ev) => {
    const alvo = ev.target.closest(".esteira-card, .esteira-hoje-item");
    if (alvo) abrir(parseInt(alvo.dataset.id, 10));
  });

  if (ui.pessoa) ui.pessoa.addEventListener("change", carregar);
  const puxar = $("esteiraPuxar");
  if (puxar) puxar.addEventListener("click", async () => {
    try { const r = await chamar("POST", url + "/puxar", {}); toast(r.adicionados + " cliente(s) entraram na esteira."); puxar.remove(); carregar(); } catch (e) { toast(e.message, true); }
  });

  carregar();
})();
