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
  const state = { cartoes: [], colunas: [], pessoas: [], semana: "", passada: [], planos: [], arrastando: null, dia: raiz.dataset.hoje || "segunda" };
  const ui = { quadro: $("esteiraQuadro"), hoje: $("esteiraHoje"), pessoa: $("esteiraPessoa"), gaveta: $("gaveta"), fundo: $("gavetaFundo") };
  const url = "/api/esteira/" + tipo;
  // Gravações (09/12/2026): no Video Maker, quem tem a aba Gravações vê "Marcar gravação" no cartão do cliente
  const comGravar = tipo === "video" && raiz.dataset.gravacoes === "1";

  async function carregar() {
    try {
      const r = await chamar("GET", url + (ui.pessoa && ui.pessoa.value ? "?responsavel=" + ui.pessoa.value : ""), undefined, { silencioso: true });
      Object.assign(state, { cartoes: r.cartoes, colunas: r.colunas, pessoas: r.pessoas, semana: r.semana || "", passada: r.passada || [], planos: r.planos_social || [] });
      desenhar();
    } catch (e) { toast(e.message, true); }
  }

  const ultima = () => state.colunas[state.colunas.length - 1].id;

  // Social (10/12/2026): grupo de cada etapa (selo colorido), "Atrasado" (dia ja passou e o post nao saiu da producao)
  // e "Parado há N h" (aguardando aprovacao ha mais de 24 h, regra do escritorio)
  const GRUPOS = [
    ["fazer", "A fazer", ["a_produzir"]], ["produzindo", "Produzindo", ["em_producao"]], ["falta", "Falta dado", ["falta_dado"]],
    ["aguardando", "Aguardando aprovação", ["aprovacao", "com_cliente"]], ["ajuste", "Em ajuste", ["ajuste"]],
    ["pronto", "Pronto", ["agendado", "publicado"]], ["cancelado", "Cancelado", ["cancelado"]],
  ];
  const ENTREGUE = ["aprovacao", "com_cliente", "ajuste", "agendado", "publicado"];
  const idxDia = (d) => DIAS.findIndex((x) => x[0] === d);
  const ddmm = (iso) => (iso ? iso.slice(8, 10) + "/" + iso.slice(5, 7) : "");
  const arteUrl = (id, v) => "/api/esteira/social/arte/" + id + "?v=" + encodeURIComponent(v || "");
  function indicadores(c) {
    const g = GRUPOS.find((x) => x[2].includes(c.coluna)) || null;
    const hoje = idxDia(raiz.dataset.hoje);
    const atrasado = !!g && ["fazer", "produzindo", "falta", "ajuste"].includes(g[0]) && hoje >= 0 && idxDia(c.dia) >= 0 && idxDia(c.dia) < hoje;
    const horas = g && g[0] === "aguardando" && c.etapa_em ? (Date.now() - new Date(c.etapa_em).getTime()) / 3600000 : 0;
    return { g, atrasado, parado: horas > 24 ? Math.floor(horas) : 0 };
  }
  const miniatura = (c, classe) => c.arte_id
    ? el("img", { class: classe, src: arteUrl(c.arte_id, c.arte_v), alt: "Arte de " + c.cliente_nome, loading: "lazy", draggable: "false" })
    : el("div", { class: classe + " is-vazia", text: "Sem arte ainda" });

  function cartao(c) {
    if (tipo === "social") return cartaoSocial(c);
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

  function cartaoSocial(c) {
    const { g, atrasado, parado } = indicadores(c);
    const falta = g && g[0] === "falta" ? (c.observacao || "").split("\n")[0].trim() : "";
    return el("button", { type: "button", class: "cartao cliente-card esteira-card" + (c.dia === raiz.dataset.hoje ? " is-hoje" : ""), draggable: c.pode_editar === false ? "false" : "true", "data-id": c.id, "data-coluna": c.coluna }, [
      miniatura(c, "esteira-mini"),
      el("strong", { class: "cliente-nome", text: c.cliente_nome }),
      el("span", { class: "esteira-linha" }, [
        g ? el("span", { class: "esteira-selo is-" + g[0], text: g[1] }) : null,
        atrasado ? el("span", { class: "esteira-selo is-atrasado", text: "Atrasado" }) : null,
        parado ? el("span", { class: "esteira-selo is-parado", title: "Aprovação leva até 24 h", text: "Parado há " + parado + " h" }) : null,
      ]),
      falta ? el("span", { class: "esteira-falta", title: falta, text: falta }) : null,
      el("span", { class: "esteira-linha" }, [
        c.rebranding ? el("span", { class: "esteira-selo is-rebranding", text: "Re-Branding" }) : null,
        el("span", { class: "esteira-selo", text: nomeDia(c.dia) }),
        c.link ? el("span", { class: "esteira-selo is-link", title: c.link, text: "🔗 link" }) : null,
      ]),
      el("span", { class: "muted esteira-resp", text: c.responsavel_nome || "Sem responsável" }),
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
    const ind = doDia.map(indicadores);
    const chip = (classe, nome, qtd) => el("span", { class: "esteira-chip is-" + classe + (qtd ? "" : " is-zero") }, [el("strong", { text: String(qtd) }), " " + nome]);
    const passada = state.passada.length ? el("details", { class: "esteira-passada" }, [
      el("summary", { text: "⚠️ " + state.passada.length + " post(s) da semana passada não foram publicados" }),
      el("ul", {}, state.passada.map((p) => el("li", { text: p.cliente_nome + " · " + nomeDia(p.dia) + " · " + p.etapa_nome }))),
    ]) : null;
    ui.hoje.replaceChildren(
      el("div", { class: "esteira-faixa" }, [
        el("h2", { text: "Semana de " + ddmm(state.semana) }),
        el("div", { class: "esteira-dias segmentado", role: "tablist", "aria-label": "Dia" }, DIAS.map(([d, t]) => {
          const doD = state.cartoes.filter((c) => c.dia === d);
          const feitos = doD.filter((c) => ENTREGUE.includes(c.coluna)).length;
          const b = el("button", { type: "button", class: "seg" + (d === state.dia ? " is-ativo" : ""), role: "tab", "aria-selected": d === state.dia ? "true" : "false", title: feitos + " de " + doD.length + " entregue(s)" }, [
            el("span", { text: t + (d === raiz.dataset.hoje ? " · hoje" : "") }), el("small", { class: "esteira-dia-qtd", text: feitos + "/" + doD.length }),
          ]);
          b.addEventListener("click", () => { state.dia = d; desenhar(); });
          return b;
        })),
      ]),
      el("div", { class: "esteira-chips", "aria-label": "Resumo de " + nomeDia(state.dia) }, [
        ...GRUPOS.map(([id, nome]) => chip(id, nome, ind.filter((x) => x.g && x.g[0] === id).length)),
        chip("atrasado", "Atrasados", ind.filter((x) => x.atrasado).length),
      ]),
      passada || "",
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
    // Social Media: quem so acompanha (cartao de outra pessoa) ve a gaveta sem poder salvar
    if (c.pode_editar === false) {
      form.querySelectorAll("input, select, textarea").forEach((x) => { x.disabled = true; });
      salvar.replaceWith(el("p", { class: "muted", text: "Só visualização: este cliente é de " + (c.responsavel_nome || "outra pessoa") + "." }));
    }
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
    // Social (10/12/2026): arte grande no topo, legenda so leitura e as semanas anteriores
    let social = [];
    if (tipo === "social") {
      const semanas = el("ul", { class: "esteira-semanas" }, [el("li", { class: "muted", text: "Carregando…" })]);
      social = [
        c.arte_id ? el("a", { class: "esteira-arte-link", href: arteUrl(c.arte_id, c.arte_v), target: "_blank", rel: "noopener", title: "Abrir a arte em nova aba" }, [miniatura(c, "esteira-arte")]) : miniatura(c, "esteira-arte"),
        el("div", { class: "esteira-legenda" }, [el("strong", { text: "Legenda" }), c.observacao ? el("p", { class: "esteira-legenda-texto", text: c.observacao }) : el("p", { class: "muted", text: "Sem legenda ainda." })]),
        el("section", { class: "esteira-historico" }, [el("h3", { text: "Semanas anteriores" }), semanas]),
      ];
      chamar("GET", url + "/" + c.id + "/historico", undefined, { silencioso: true }).then((r) => {
        if (!semanas.isConnected) return;
        semanas.replaceChildren(...(r.historico.length ? r.historico.map((h) => el("li", {}, [
          h.arte_id ? el("a", { href: arteUrl(h.arte_id, h.arte_v), target: "_blank", rel: "noopener" }, [miniatura({ arte_id: h.arte_id, arte_v: h.arte_v, cliente_nome: c.cliente_nome }, "esteira-semana-mini")]) : el("div", { class: "esteira-semana-mini is-vazia" }),
          el("span", { text: "Semana de " + ddmm(h.semana) }),
          el("span", { class: "muted", text: h.etapa_nome }),
        ])) : [el("li", { class: "muted", text: "Nenhuma semana anterior." })]));
      }).catch((e) => { if (semanas.isConnected) semanas.replaceChildren(el("li", { class: "muted", text: e.message })); });
    }
    ui.gaveta.replaceChildren(
      el("div", { class: "gaveta-topo" }, [el("h2", { text: c.cliente_nome }), fecharBtn]),
      ...social.slice(0, 1),
      el("p", { class: "muted" }, [el("a", { href: "/clientes/" + c.cliente_id, text: "Abrir ficha do cliente" })]),
      ...social.slice(1, 2), form, ...social.slice(2), tirar,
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

  // ---- Social (11/12/2026): quem cuida da esteira (o Pablo) busca um cliente que já existe ou cadastra um novo
  const DIA_LONGO = { segunda: "segunda", terca: "terça", quarta: "quarta", quinta: "quinta", sexta: "sexta" };
  async function entrou(r) {
    fechar();
    await carregar();
    const c = state.cartoes.find((x) => x.id === r.id);
    if (c && c.dia) { state.dia = c.dia; desenhar(); }
    toast(c && c.dia ? "Cliente na esteira de " + DIA_LONGO[c.dia] + "." : "Cliente na esteira.");
  }
  const seletorDia = (nome) => {
    const s = el("select", { name: nome, "aria-label": "Dia na rotina" }, [el("option", { value: "", text: "Dia mais vazio" }), ...DIAS.map(([d]) => el("option", { value: d, text: DIA_LONGO[d] }))]);
    s.value = state.dia;
    return s;
  };
  const botaoAdicionar = $("esteiraAdicionar");
  if (botaoAdicionar) botaoAdicionar.addEventListener("click", () => {
    // Buscar: lista ao digitar (a partir de 2 letras, 250 ms depois da última tecla)
    const busca = el("input", { type: "search", placeholder: "Nome do cliente", "aria-label": "Buscar cliente", autocomplete: "off" });
    const lista = el("ul", { class: "esteira-add-lista", "aria-live": "polite" });
    let espera = null;
    let pedido = 0;
    const listar = async () => {
      const q = busca.value.trim();
      const meu = ++pedido;
      if (q.length < 2) { lista.replaceChildren(); return; }
      try {
        const r = await chamar("GET", url + "/buscar?q=" + encodeURIComponent(q), undefined, { silencioso: true });
        if (meu !== pedido) return;
        lista.replaceChildren(...(r.clientes.length ? r.clientes.map((c) => {
          const dia = seletorDia("dia");
          const add = el("button", { type: "button", class: "btn btn-primario btn-mini", text: "Adicionar" });
          add.addEventListener("click", async () => {
            add.disabled = true;
            try { await entrou(await chamar("POST", url + "/adicionar", { cliente_id: c.id, dia: dia.value })); } catch (e) { add.disabled = false; toast(e.message, true); }
          });
          return el("li", { class: "esteira-add-item" }, [
            el("span", { class: "esteira-add-nome" }, [el("strong", { text: c.nome }), c.entregavel_nome ? el("small", { class: "muted", text: c.entregavel_nome }) : null]),
            dia, add,
          ]);
        }) : [el("li", { class: "muted", text: "Nenhum cliente fora da esteira com esse nome. Cadastre abaixo." })]));
      } catch (e) { if (meu === pedido) lista.replaceChildren(el("li", { class: "muted", text: e.message })); }
    };
    busca.addEventListener("input", () => { clearTimeout(espera); espera = setTimeout(listar, 250); });

    // Cadastrar novo: cliente sem gestor, com um plano que tem Social Media
    const nome = el("input", { type: "text", name: "nome", maxlength: "120", required: true, autocomplete: "off" });
    const plano = el("select", { name: "entregavel", required: true }, [el("option", { value: "", text: "Escolha o plano" }), ...state.planos.map((p) => el("option", { value: p.id, text: p.nome }))]);
    const dia = seletorDia("dia");
    const instagram = el("input", { type: "text", name: "instagram", maxlength: "80", placeholder: "@perfil", autocomplete: "off" });
    const drive = el("input", { type: "url", name: "drive", placeholder: "https://drive.google.com/…" });
    const cadastrar = el("button", { type: "submit", class: "btn btn-primario", text: "Cadastrar e pôr na esteira" });
    const form = el("form", { class: "esteira-form" }, [
      el("label", {}, [el("span", { text: "Nome do cliente" }), nome]),
      el("label", {}, [el("span", { text: "Plano" }), plano]),
      el("label", {}, [el("span", { text: "Dia na rotina" }), dia]),
      el("label", {}, [el("span", { text: "Instagram (opcional)" }), instagram]),
      el("label", {}, [el("span", { text: "Pasta no Drive (opcional)" }), drive]),
      cadastrar,
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      cadastrar.disabled = true;
      try { await entrou(await chamar("POST", url + "/cadastrar", { nome: nome.value, entregavel: plano.value, dia: dia.value, instagram: instagram.value, drive: drive.value })); }
      catch (e) { cadastrar.disabled = false; toast(e.message, true); }
    });

    const x = el("button", { type: "button", class: "btn btn-icone", "aria-label": "Fechar", text: "✕" });
    x.addEventListener("click", fechar);
    ui.gaveta.replaceChildren(
      el("div", { class: "gaveta-topo" }, [el("h2", { text: "Adicionar cliente" }), x]),
      el("section", { class: "esteira-add" }, [el("h3", { text: "Buscar" }), el("p", { class: "muted", text: "Cliente que já está na Rotina e ainda não está na esteira. Entra com o selo Re-Branding." }), busca, lista]),
      el("section", { class: "esteira-add" }, [el("h3", { text: "Cadastrar novo" }), el("p", { class: "muted", text: "Cliente que ainda não está na Rotina. Fica sem gestor até o administrador escolher." }), form]),
    );
    ui.gaveta.hidden = false;
    ui.fundo.hidden = false;
    busca.focus();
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
