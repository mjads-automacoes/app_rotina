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
  // Social Media mostra so os clientes do dia (pedido do dono 02/12/2026); Seg a Sex troca o dia, comecando em hoje
  const state = { cartoes: [], colunas: [], pessoas: [], arrastando: null, dia: raiz.dataset.hoje || "segunda" };
  const ui = { quadro: $("esteiraQuadro"), hoje: $("esteiraHoje"), pessoa: $("esteiraPessoa"), gaveta: $("gaveta"), fundo: $("gavetaFundo") };
  const url = "/api/esteira/" + tipo;
  // Gravações (09/12/2026): no Video Maker, quem tem a aba Gravações vê "Marcar gravação" no cartão do cliente
  const comGravar = tipo === "video" && raiz.dataset.gravacoes === "1";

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
    // Gravações: com o botão dentro, o cartão vira um div com papel de botão (botão dentro de botão não vale em HTML)
    return el(comGravar ? "div" : "button", { type: comGravar ? false : "button", role: comGravar ? "button" : false, tabindex: comGravar ? "0" : false, class: "cartao cliente-card esteira-card" + (c.dia === raiz.dataset.hoje ? " is-hoje" : ""), draggable: "true", "data-id": c.id, "data-coluna": c.coluna }, [
      el("strong", { class: "cliente-nome", text: c.cliente_nome }),
      el("span", { class: "esteira-linha" }, [
        c.rebranding ? el("span", { class: "esteira-selo is-rebranding", text: "Re-Branding" }) : null,
        el("span", { class: "esteira-selo", text: nomeDia(c.dia) }),
        c.link ? el("span", { class: "esteira-selo is-link", title: c.link, text: "🔗 link" }) : null,
        c.proxima_data ? el("span", { class: "esteira-selo", title: "Próxima gravação", text: "🎬 " + c.proxima_data.slice(8, 10) + "/" + c.proxima_data.slice(5, 7) }) : null,
      ]),
      el("span", { class: "muted esteira-resp", text: c.responsavel_nome || "Sem responsável" }),
      comGravar ? el("a", { class: "btn btn-contorno btn-mini esteira-gravar", href: "/gravacoes?cliente=" + c.cliente_id, draggable: "false", text: "Marcar gravação" }) : null,
    ]);
  }

  function desenhar() {
    if (tipo === "social") return desenharDoDia();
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

  // Social Media (igual ao Kanban · Social Media do ClickUp, mas so o dia escolhido): botoes Seg a Sex + colunas das etapas
  function desenharDoDia() {
    const doDia = state.cartoes.filter((c) => c.dia === state.dia);
    ui.hoje.replaceChildren(
      el("div", { class: "esteira-dias segmentado", role: "tablist", "aria-label": "Dia" }, DIAS.map(([d, t]) => {
        const qtd = state.cartoes.filter((c) => c.dia === d).length;
        const b = el("button", { type: "button", class: "seg" + (d === state.dia ? " is-ativo" : ""), role: "tab", "aria-selected": d === state.dia ? "true" : "false" }, [
          el("span", { text: t + (d === raiz.dataset.hoje ? " · hoje" : "") }), el("small", { class: "esteira-dia-qtd", text: String(qtd) }),
        ]);
        b.addEventListener("click", () => { state.dia = d; desenhar(); });
        return b;
      })),
      el("small", { class: "muted", text: doDia.length + " cliente(s) de " + nomeDia(state.dia) + (state.cartoes.some((c) => !c.dia) ? " · " + state.cartoes.filter((c) => !c.dia).length + " sem dia (abra o cliente e escolha o dia)" : "") }),
    );
    ui.quadro.replaceChildren(...state.colunas.map((col) => {
      const lista = doDia.filter((c) => c.coluna === col.id);
      const sec = el("section", { class: "kanban-coluna esteira-coluna", "data-coluna": col.id }, [
        el("header", { class: "kanban-topo" }, [el("span", { class: "kanban-ponto" }), el("strong", { text: col.nome }), el("span", { class: "kanban-qtd", text: String(lista.length) })]),
        el("div", { class: "kanban-cartoes", "data-soltar": "" }, lista.length ? lista.map(cartao) : [el("p", { class: "kanban-vazio muted", text: "—" })]),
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
    if (tipo === "social" && c.coluna === "publicado") c.rebranding = false;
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
    const proxima = el("input", { type: "date", name: "proxima_data", value: c.proxima_data || "" });
    const obs = el("textarea", { name: "observacao", rows: "4", placeholder: "Observação" });
    obs.value = c.observacao;
    const salvar = el("button", { type: "submit", class: "btn btn-primario", text: "Salvar" });
    const form = el("form", { class: "esteira-form" }, [
      el("label", {}, [el("span", { text: "Responsável" }), resp]),
      el("label", {}, [el("span", { text: "Dia na rotina" }), dia]),
      el("label", {}, [el("span", { text: "Link" }), link]),
      tipo === "video" ? el("label", {}, [el("span", { text: "Próxima gravação" }), proxima]) : null,
      el("label", {}, [el("span", { text: "Observação" }), obs]),
      salvar,
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const dados = { dia: dia.value, link: link.value, observacao: obs.value };
      if (tipo === "video") dados.proxima_data = proxima.value;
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
    if (ev.target.closest(".esteira-gravar")) return; // Gravações: o botão leva para /gravacoes, não abre a gaveta
    const alvo = ev.target.closest(".esteira-card, .esteira-hoje-item");
    if (alvo) abrir(parseInt(alvo.dataset.id, 10));
  });
  // Gravações: o cartão em div abre a gaveta também pelo teclado
  raiz.addEventListener("keydown", (ev) => {
    const c = ev.target.closest("div.esteira-card");
    if (c && ev.target === c && (ev.key === "Enter" || ev.key === " ")) { ev.preventDefault(); abrir(parseInt(c.dataset.id, 10)); }
  });

  // ---- colunas editaveis (so Video Maker, admin): nome, cor, ordem, criar e excluir
  const botaoColunas = $("esteiraColunas");
  if (botaoColunas) botaoColunas.addEventListener("click", () => {
    const linhas = el("div", { class: "esteira-col-lista" });
    const linha = (c) => {
      const nome = el("input", { type: "text", value: c.nome, maxlength: "30", "aria-label": "Nome da coluna", "data-sem-emoji": "" });
      const cor = el("input", { type: "color", value: c.cor || "#8f99a3", "aria-label": "Cor" });
      const sobe = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Subir", text: "↑" });
      const desce = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Descer", text: "↓" });
      const tira = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Excluir coluna", text: "✕" });
      const l = el("div", { class: "esteira-col-linha", "data-id": c.id || "" }, [cor, nome, sobe, desce, tira]);
      sobe.addEventListener("click", () => { if (l.previousElementSibling) linhas.insertBefore(l, l.previousElementSibling); });
      desce.addEventListener("click", () => { if (l.nextElementSibling) linhas.insertBefore(l.nextElementSibling, l); });
      tira.addEventListener("click", () => l.remove());
      return l;
    };
    state.colunas.forEach((c) => linhas.append(linha(c)));
    const nova = el("button", { type: "button", class: "btn btn-contorno btn-mini", text: "+ Nova coluna" });
    nova.addEventListener("click", () => linhas.append(linha({ id: "", nome: "Nova coluna", cor: "#8f99a3" })));
    const salvar = el("button", { type: "button", class: "btn btn-primario", text: "Salvar colunas" });
    salvar.addEventListener("click", async () => {
      const colunas = [...linhas.children].map((l) => ({ id: l.dataset.id, nome: l.querySelector("input[type=text]").value, cor: l.querySelector("input[type=color]").value }));
      try { await chamar("POST", url + "/colunas", { colunas }); toast("Colunas salvas."); fechar(); carregar(); } catch (e) { toast(e.message, true); }
    });
    const x = el("button", { type: "button", class: "btn btn-icone", "aria-label": "Fechar", text: "✕" });
    x.addEventListener("click", fechar);
    ui.gaveta.replaceChildren(el("div", { class: "gaveta-topo" }, [el("h2", { text: tipo === "video" ? "Colunas do Video Maker" : "Colunas do Social Media" }), x]),
      el("p", { class: "muted", text: tipo === "video" ? "Renomeie, mude a cor e a ordem. Só dá para excluir coluna vazia. A coluna que era \"Gravado\" continua pedindo o link e marcando a próxima gravação, mesmo com outro nome." : "Renomeie, mude a cor e a ordem. Só dá para excluir coluna vazia. A primeira coluna é onde o post da semana começa; a coluna \"Publicado\" tira o selo Re-Branding e, na semana seguinte, volta o cliente para a primeira coluna (mesmo renomeada)." }),
      linhas, nova, salvar);
    ui.gaveta.hidden = false;
    ui.fundo.hidden = false;
  });

  const modelos = $("esteiraModelos");
  if (modelos) modelos.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    try { await chamar("POST", url + "/modelos", { entrada: modelos.entrada.value, lembrete: modelos.lembrete.value }); toast("Textos dos avisos salvos."); } catch (e) { toast(e.message, true); }
  });

  if (ui.pessoa) ui.pessoa.addEventListener("change", carregar);
  const puxar = $("esteiraPuxar");
  if (puxar) puxar.addEventListener("click", async () => {
    try { const r = await chamar("POST", url + "/puxar", {}); toast(r.adicionados + " cliente(s) entraram na esteira."); puxar.remove(); carregar(); } catch (e) { toast(e.message, true); }
  });

  carregar();
})();
