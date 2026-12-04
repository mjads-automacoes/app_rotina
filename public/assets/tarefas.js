// Tarefas estilo ClickUp: vista Lista e Quadro (arrastar e soltar), filtros e gaveta de detalhes.
(function () {
  "use strict";

  const raiz = document.getElementById("tarefas");
  if (!raiz) return;
  const { el, toast, chamar, dataBR, iniciais } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const ui = { conteudo: $("tarefasConteudo"), gaveta: $("gaveta"), fundo: $("gavetaFundo"), busca: $("fBusca"), lista: $("fLista"), resp: $("fResponsavel"), prio: $("fPrioridade"), cliente: $("fCliente"), abertas: $("fAbertas") };
  const TURNOS = { "": "Sem turno", manha: "08h · Manhã", tarde: "13h · Tarde", fechamento: "17h · Fechamento" };
  const state = { meta: null, tarefas: [], vista: "quadro", aberta: null, arrastando: null };

  const listaPor = (id) => state.meta.listas.find((l) => l.id === id);
  const hoje = () => state.meta.hoje;
  const atrasada = (t) => t.prazo && t.prazo < hoje() && t.status_tipo !== "fechado";

  function selecionar(sel, itens, valor, vazio) {
    sel.replaceChildren(...(vazio ? [el("option", { value: "", text: vazio })] : []), ...itens.map(([v, texto]) => el("option", { value: String(v), text: texto })));
    if (valor !== undefined && valor !== null) sel.value = String(valor);
  }

  // ---------- carga ----------
  async function iniciar() {
    state.meta = await chamar("GET", "/api/meta");
    selecionar(ui.lista, state.meta.listas.map((l) => [l.id, l.nome]), "", "Todas as listas");
    // sem a opcao vazia "Responsavel" (pedido do dono 02/12/2026): o quadro e sempre de uma pessoa
    // so quem tem a aba Rotina aparece no filtro (pedido do dono 02/12/2026)
    const comRotina = state.meta.usuarios.filter((u) => u.rotina);
    const doFiltro = comRotina.length ? comRotina : state.meta.usuarios;
    selecionar(ui.resp, doFiltro.map((u) => [u.id, u.nome]), "");
    selecionar(ui.prio, state.meta.prioridades.map((p) => [p.id, p.nome]), "", "Prioridade");
    selecionar(ui.cliente, state.meta.clientes.map((c) => [c.id, c.nome]), "", "Cliente");
    // nova Rotina (02/12/2026): abre nas tarefas do gestor que esta na Rotina (o escolhido no topo, ou quem entrou)
    const rotina = document.getElementById("rotina");
    const gestorSel = document.getElementById("rotinaGestor");
    const dono = gestorSel ? gestorSel.value : rotina ? rotina.dataset.eu : "";
    if (dono && doFiltro.some((u) => String(u.id) === String(dono))) ui.resp.value = String(dono);
    if (gestorSel) gestorSel.addEventListener("change", () => { if (ui.resp.value !== gestorSel.value) { ui.resp.value = gestorSel.value; ui.resp.dispatchEvent(new Event("change", { bubbles: true })); } });
    // a gamificacao do topo acompanha o responsavel escolhido no filtro
    ui.resp.addEventListener("change", () => { if (gestorSel && ui.resp.value && gestorSel.value !== ui.resp.value && [...gestorSel.options].some((o) => o.value === ui.resp.value)) { gestorSel.value = ui.resp.value; gestorSel.dispatchEvent(new Event("change", { bubbles: true })); } });
    await recarregar();
  }

  function filtros() {
    const f = {};
    if (ui.busca.value.trim()) f.busca = ui.busca.value.trim();
    if (ui.lista.value) f.lista_id = ui.lista.value;
    if (ui.resp.value) f.responsavel_id = ui.resp.value;
    if (ui.prio.value) f.prioridade = ui.prio.value;
    if (ui.cliente.value) f.cliente_id = ui.cliente.value;
    if (ui.abertas.checked) f.abertas = "1";
    return f;
  }

  async function recarregar() {
    try {
      const q = new URLSearchParams(filtros()).toString();
      state.tarefas = (await chamar("GET", "/api/tarefas" + (q ? "?" + q : ""))).tarefas;
      // checklist do dia do gestor do filtro (coluna fixa a esquerda do Quadro, pedido do dono 02/12/2026)
      try {
        const g = ui.resp.value ? "&gestor=" + encodeURIComponent(ui.resp.value) : "";
        const r = await chamar("GET", "/api/rotina?data=" + encodeURIComponent(hoje()) + g, undefined, { silencioso: true });
        const d = r.semana[hoje()];
        state.check = d ? ["manha", "tarde", "fechamento"].map((t) => [t, (d.turnos[t] || { checklist: [] }).checklist]) : [];
      } catch (e) { state.check = null; }
      desenhar();
    } catch (e) { toast(e.message, true); }
  }

  // ---------- pecas ----------
  function prioridade(t) { return el("span", { class: "prio prio-" + t.prioridade, text: t.prioridade_nome }); }
  function prazo(t) { return t.prazo ? el("span", { class: "prazo" + (atrasada(t) ? " atrasado" : ""), text: (atrasada(t) ? "Atrasada · " : "") + dataBR(t.prazo) }) : null; }
  function responsavel(t) { return t.responsavel_nome ? el("span", { class: "avatar", title: t.responsavel_nome, text: iniciais(t.responsavel_nome) }) : el("span", { class: "avatar", title: "Sem responsável", text: "–" }); }
  function etiquetas(t) { return (t.etiquetas || []).map((e) => el("span", { class: "etiqueta", cor: e.cor, text: e.nome })); }

  async function alternarFeita(t, evento) {
    evento.stopPropagation();
    const lista = listaPor(t.lista_id);
    const alvo = t.status_tipo === "fechado" ? lista.status.find((s) => s.tipo === "aberto") : lista.status.find((s) => s.tipo === "fechado");
    await mudarStatus(t.id, alvo.id);
  }

  async function mudarStatus(id, statusId) {
    try { await chamar("POST", "/api/tarefas/" + id + "/status", { status_id: statusId }); await recarregar(); if (state.aberta === id) abrir(id); }
    catch (e) { toast(e.message, true); await recarregar(); }
  }

  function linha(t) {
    const feita = t.status_tipo === "fechado";
    return el("div", { class: "tarefa-linha" + (feita ? " is-feita" : ""), role: "button", tabindex: "0", "data-id": t.id }, [
      el("button", { class: "ponto-status", type: "button", title: feita ? "Reabrir" : "Concluir", "aria-label": feita ? "Reabrir" : "Concluir", "data-concluir": t.id }, [el("span", { class: "rotina-check", text: feita ? "✓" : "" })]),
      el("div", { class: "grow" }, [el("div", { class: "tarefa-titulo", text: t.titulo }),
        el("div", { class: "tarefa-meta" }, [t.cliente_nome ? el("span", { text: t.cliente_nome }) : null, t.itens_total ? el("span", { text: "☑ " + t.itens_feitos + "/" + t.itens_total }) : null, ...etiquetas(t)])]),
      prioridade(t), prazo(t) || el("span"), responsavel(t),
    ]);
  }

  function grupo(titulo, cor, tarefas) {
    return [el("div", { class: "tarefa-grupo-topo" }, [el("i", { class: "ponto", cor: cor }), el("span", { text: titulo }), el("span", { class: "contagem", text: String(tarefas.length) })]),
      ...(tarefas.length ? tarefas.map(linha) : [el("p", { class: "muted", text: "Nada aqui." })])];
  }

  function vistaLista() {
    const l = ui.lista.value ? listaPor(parseInt(ui.lista.value, 10)) : null;
    const rapido = el("form", { class: "rapido", id: "rapido" }, [
      el("input", { type: "text", id: "rapidoTitulo", placeholder: "Adicionar tarefa e apertar Enter…", maxlength: "200", autocomplete: "off" }),
      el("select", { id: "rapidoLista", "aria-label": "Lista" }, state.meta.listas.map((x) => el("option", { value: String(x.id), text: x.nome }))),
      el("button", { class: "btn btn-primario", type: "submit" }, [el("span", { text: "Add +" })]),
    ]);
    const rl = rapido.querySelector("#rapidoLista");
    rl.value = String(l ? l.id : (state.meta.listas.find((x) => x.id !== 1) || state.meta.listas[0]).id);
    const partes = [rapido];

    if (l) l.status.forEach((s) => partes.push(...grupo(s.nome, s.cor, state.tarefas.filter((t) => t.status_id === s.id))));
    else state.meta.listas.forEach((x) => { const ts = state.tarefas.filter((t) => t.lista_id === x.id); if (ts.length) partes.push(...grupo(x.nome, x.cor, ts)); });
    if (!state.tarefas.length) partes.push(el("p", { class: "muted", text: "Nenhuma tarefa com esses filtros." }));
    ui.conteudo.replaceChildren(el("div", { class: "lista-tarefas" }, partes));
  }

  function vistaQuadro() {
    // "Todas as listas" (nova Rotina, 02/12/2026): uma coluna por nome de status, juntando as listas (A fazer, Em andamento,
    // Aguardando cliente, Concluido...); com uma lista escolhida, as colunas sao as dela
    const l = ui.lista.value ? listaPor(parseInt(ui.lista.value, 10)) : null;
    const colunas = l ? l.status.map((s) => ({ s, nome: s.nome, casa: (t) => t.status_id === s.id }))
      : (() => {
        const vistos = new Map();
        state.meta.listas.flatMap((x) => x.status).sort((a, b) => a.ordem - b.ordem)
          .forEach((s) => { const k = s.nome.toLocaleLowerCase("pt-BR"); if (!vistos.has(k)) vistos.set(k, s); });
        return [...vistos.values()].map((s) => ({ s, nome: s.nome, casa: (t) => (t.status_nome || "").toLocaleLowerCase("pt-BR") === s.nome.toLocaleLowerCase("pt-BR") }));
      })();
    // itens de checklist (sem cliente, com turno) ficam so no Checklist do dia, fora das colunas
    const doQuadro = state.tarefas.filter((t) => !(t.cliente_id == null && t.turno));
    // coluna marcada "so aparece com tarefas" some quando esta vazia (pedido do dono 02/12/2026)
    const visiveis = colunas.filter(({ s, casa }) => !s.so_com_tarefas || doQuadro.some(casa));
    ui.conteudo.replaceChildren(el("div", { class: "quadro" }, [checklistDoDia(), ...visiveis.map(({ s, casa }) => {
      const ts = doQuadro.filter(casa);
      return el("div", { class: "coluna-quadro", "data-status": s.id, "data-status-nome": s.nome, "data-status-tipo": s.tipo }, [
        el("div", { class: "coluna-quadro-topo" }, [el("i", { class: "ponto", cor: s.cor }), el("span", { text: s.nome }), el("span", { class: "contagem", text: String(ts.length) })]),
        ...ts.map(cartaoQuadro),
        adicionarNaColuna(s),
      ]);
    })]));
  }

  // Checklist do dia: simples, por turno, com caixinha para marcar (conclui/reabre na Rotina)
  function checklistDoDia() {
    const NOMES = { manha: "Manhã · 08h", tarde: "Tarde · 13h", fechamento: "Fechamento · 17h" };
    const grupos = (state.check || []).filter(([, itens]) => itens.length);
    const todos = grupos.flatMap(([, itens]) => itens);
    const feitos = todos.filter((i) => i.status_tipo === "fechado").length;
    const corpo = state.check === null ? [el("p", { class: "muted", text: "Não foi possível carregar o checklist." })]
      : !todos.length ? [el("p", { class: "muted", text: "Nenhum item de checklist hoje." })]
      : grupos.map(([t, itens]) => el("div", { class: "qc-turno" }, [
        el("h4", {}, [el("span", { text: NOMES[t] }), el("span", { class: "qc-turno-qtd", text: itens.filter((i) => i.status_tipo === "fechado").length + "/" + itens.length })]),
        ...itens.map((i) => {
          // botao de "certo" a direita, depois de uma linha divisoria (pedido do dono 02/12/2026), no lugar da caixinha
          const feito = i.status_tipo === "fechado";
          const certo = el("button", { type: "button", class: "qc-certo" + (feito ? " is-feito" : ""), "aria-pressed": feito ? "true" : "false", "aria-label": (feito ? "Desmarcar " : "Concluir ") + i.titulo, title: feito ? "Desmarcar" : "Concluir" });
          certo.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
          certo.addEventListener("click", async () => {
            const marcar = i.status_tipo !== "fechado";
            i.status_tipo = marcar ? "fechado" : "aberto";
            desenhar();
            try { await chamar("POST", "/api/rotina/" + (marcar ? "concluir" : "reabrir"), { tarefa_id: i.id }, { silencioso: true }); document.dispatchEvent(new Event("rotina-atualizar")); }
            catch (e) { toast(e.message, true); recarregar(); }
          });
          return el("div", { class: "qc-item" + (feito ? " is-feito" : "") }, [el("span", { class: "qc-texto", text: i.titulo }), el("span", { class: "qc-linha", "aria-hidden": "true" }), certo]);
        }),
      ]));
    const pct = todos.length ? Math.round(feitos * 100 / todos.length) : 0;
    const barra = el("progress", { class: "vg-barra", max: "100", value: String(pct) });
    return el("div", { class: "coluna-quadro quadro-checklist" }, [
      el("div", { class: "coluna-quadro-topo" }, [el("span", { text: "Checklist do dia" }), el("span", { class: "contagem qc-total", text: feitos + "/" + todos.length })]),
      el("div", { class: "qc-progresso" }, [barra, el("small", { text: pct + "% feito" })]),
      ...corpo,
    ]);
  }

  // cartao do Quadro padronizado e compacto (pedido do dono 02/12/2026): titulo em ate 2 linhas, cliente em 1 linha (so se o
  // titulo ja nao tiver o nome), e um rodape unico com prioridade, prazo, checklist e responsavel. A etiqueta "atrasada"
  // nao repete, o prazo vermelho ja diz.
  function cartaoQuadro(t) {
    const titulo = t.titulo || "";
    const cli = t.cliente_nome && !titulo.toLocaleLowerCase("pt-BR").includes(t.cliente_nome.toLocaleLowerCase("pt-BR")) ? t.cliente_nome : "";
    const tags = (t.etiquetas || []).filter((e) => !/atrasad/i.test(e.nome)).map((e) => el("span", { class: "etiqueta", cor: e.cor, text: e.nome }));
    // botao de concluir no canto do cartao (pedido do dono 02/12/2026); clicar de novo reabre
    const feita = t.status_tipo === "fechado";
    const certo = el("button", { type: "button", class: "qc-certo cq-certo" + (feita ? " is-feito" : ""), "data-concluir": t.id, "aria-label": feita ? "Reabrir tarefa" : "Concluir tarefa", title: feita ? "Reabrir" : "Concluir" });
    certo.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
    return el("div", { class: "card-tarefa cq-card" + (atrasada(t) ? " is-atrasada" : ""), draggable: "true", "data-id": t.id, role: "button", tabindex: "0", title: titulo }, [
      el("div", { class: "tarefa-titulo cq-titulo", text: titulo }),
      cli || tags.length ? el("div", { class: "cq-info" }, [cli ? el("span", { class: "cq-cliente", text: cli }) : null, ...tags]) : null,
      el("div", { class: "cq-rodape" }, [responsavel(t), prioridade(t), prazo(t), t.itens_total ? el("span", { class: "cq-itens", text: "☑ " + t.itens_feitos + "/" + t.itens_total }) : null, el("span", { class: "cq-espaco" }), certo]),
    ]);
  }

  // ---- Análise do dia (escritório, 04/12/2026): link "Ver análise" nos cartões REVISAR CLIENTE, só para quem tem a aba
  const cartaoQuadroSemAnalise = cartaoQuadro;
  cartaoQuadro = function (t) {
    const cartao = cartaoQuadroSemAnalise(t);
    if (!t.cliente_id || !/REVISAR CLIENTE/i.test(t.titulo || "") || !document.querySelector('.menu a[href="/analise"]')) return cartao;
    const link = el("a", { class: "ver-analise", href: "/analise#cliente-" + t.cliente_id, text: "Ver análise" });
    link.addEventListener("click", (ev) => ev.stopPropagation()); // abre a análise, não a gaveta da tarefa
    cartao.querySelector(".cq-titulo").after(link);
    return cartao;
  };

  // "+ Adicionar tarefa" no rodape de cada coluna, como no ClickUp (pedido do dono 02/12/2026): nasce nessa coluna,
  // com o responsavel e o cliente que estao no filtro
  function adicionarNaColuna(s) {
    const lista = state.meta.listas.find((l) => l.status.some((x) => x.id === s.id));
    const botao = el("button", { type: "button", class: "coluna-add", text: "+ Adicionar tarefa" });
    const titulo = el("input", { type: "text", maxlength: "200", placeholder: "Nome da tarefa e Enter", "aria-label": "Nome da tarefa" });
    const form = el("form", { class: "coluna-add-form", hidden: true }, [titulo]);
    botao.addEventListener("click", () => { botao.hidden = true; form.hidden = false; titulo.focus(); });
    titulo.addEventListener("keydown", (ev) => { if (ev.key === "Escape") { form.hidden = true; botao.hidden = false; } });
    titulo.addEventListener("blur", () => { if (!titulo.value.trim()) { form.hidden = true; botao.hidden = false; } });
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      if (!titulo.value.trim() || !lista) return;
      try {
        const r = await chamar("POST", "/api/tarefas", { titulo: titulo.value.trim(), lista_id: lista.id, responsavel_id: ui.resp.value, cliente_id: ui.cliente.value, prazo: hoje() });
        if (lista.status[0].id !== s.id) await chamar("POST", "/api/tarefas/" + r.id + "/status", { status_id: s.id }, { silencioso: true });
        toast("Tarefa criada.");
        await recarregar();
      } catch (e) { toast(e.message, true); }
    });
    return el("div", { class: "coluna-quadro-rodape" }, [botao, form]);
  }

  // ---- editar as colunas do Quadro (admin): nome, cor, tipo, ordem, nova e excluir (vale para todas as listas)
  const botaoColunas = $("quadroColunas");
  if (botaoColunas) botaoColunas.addEventListener("click", () => {
    const TIPOS = [["aberto", "A fazer"], ["andamento", "Andamento"], ["fechado", "Concluído"]];
    const linhas = el("div", { class: "esteira-col-lista" });
    const linha = (s) => {
      const nome = el("input", { type: "text", value: s.nome, maxlength: "40", "aria-label": "Nome da coluna", "data-sem-emoji": "" });
      const cor = el("input", { type: "color", value: s.cor || "#94a3b8", "aria-label": "Cor" });
      const tipo = el("select", { "aria-label": "Tipo", class: "quadro-col-tipo" }, TIPOS.map(([v, t]) => el("option", { value: v, text: t })));
      tipo.value = s.tipo || "andamento";
      const sobe = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Subir", text: "↑" });
      const desce = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Descer", text: "↓" });
      const tira = el("button", { type: "button", class: "btn btn-icone btn-mini", "aria-label": "Excluir coluna", text: "✕" });
      const so = el("input", { type: "checkbox", class: "quadro-col-so" });
      so.checked = !!s.so_com_tarefas;
      const soRot = el("label", { class: "quadro-col-so-rot", title: "A coluna só aparece no quadro quando tiver tarefa" }, [so, el("span", { text: "Só aparece com tarefas" })]);
      const l = el("div", { class: "esteira-col-linha quadro-col-linha", "data-antigo": s.nome || "" }, [cor, nome, tipo, sobe, desce, tira, soRot]);
      sobe.addEventListener("click", () => { if (l.previousElementSibling) linhas.insertBefore(l, l.previousElementSibling); });
      desce.addEventListener("click", () => { if (l.nextElementSibling) linhas.insertBefore(l.nextElementSibling, l); });
      tira.addEventListener("click", () => l.remove());
      return l;
    };
    const base = state.meta.listas[0] ? state.meta.listas[0].status : [];
    base.forEach((s) => linhas.append(linha(s)));
    const nova = el("button", { type: "button", class: "btn btn-contorno btn-mini", text: "+ Nova coluna" });
    nova.addEventListener("click", () => { const l = linha({ nome: "", cor: "#94a3b8", tipo: "andamento" }); l.dataset.antigo = ""; l.querySelector("input[type=text]").value = "Nova coluna"; linhas.append(l); });
    const salvar = el("button", { type: "button", class: "btn btn-primario", text: "Salvar colunas" });
    salvar.addEventListener("click", async () => {
      const colunas = [...linhas.children].map((l) => ({ nome_antigo: l.dataset.antigo, nome: l.querySelector("input[type=text]").value, cor: l.querySelector("input[type=color]").value, tipo: l.querySelector("select").value, so_com_tarefas: l.querySelector(".quadro-col-so").checked ? 1 : 0 }));
      try { const r = await chamar("POST", "/api/listas/colunas", { colunas }); state.meta.listas = r.listas; toast("Colunas salvas."); fechar(); await recarregar(); } catch (e) { toast(e.message, true); }
    });
    const x = el("button", { type: "button", class: "btn btn-icone", "aria-label": "Fechar", text: "✕" });
    x.addEventListener("click", fechar);
    ui.gaveta.replaceChildren(el("div", { class: "gaveta-topo" }, [el("h2", { text: "Colunas do Quadro" }), x]),
      el("p", { class: "muted", text: "Iguais às da Rotina no ClickUp. Renomeie, mude cor, tipo e ordem, crie ou exclua (só coluna sem tarefas). Vale para todas as listas." }),
      linhas, nova, salvar);
    ui.gaveta.hidden = false;
    ui.fundo.hidden = false;
  });

  // sem barra de rolagem: Shift + rolar o mouse em cima do quadro desliza as colunas para o lado (02/12/2026)
  ui.conteudo.addEventListener("wheel", (ev) => {
    const q = ev.target.closest(".quadro");
    if (!q || !ev.shiftKey) return;
    const passo = Math.abs(ev.deltaX) > Math.abs(ev.deltaY) ? ev.deltaX : ev.deltaY;
    if (!passo) return;
    ev.preventDefault();
    q.scrollLeft += passo * (ev.deltaMode === 1 ? 40 : 1);
  }, { passive: false });

  function desenhar() {
    // no Quadro, adicionar fica no rodape de cada coluna; o botao do topo so aparece na Lista
    const nova = $("tarefaNova");
    if (nova) nova.hidden = state.vista === "quadro";
    return state.vista === "quadro" ? vistaQuadro() : vistaLista();
  }

  // ---------- gaveta ----------
  function fechar() { ui.gaveta.hidden = true; ui.fundo.hidden = true; state.aberta = null; }

  function campo(rotulo, controle) { return el("label", {}, [el("span", { text: rotulo }), controle]); }

  async function abrir(id) {
    try {
      const t = (await chamar("GET", "/api/tarefas/" + id)).tarefa;
      state.aberta = id;
      renderGaveta(t);
    } catch (e) { toast(e.message, true); }
  }

  async function salvar(id, dados, recarregarGaveta) {
    try { await chamar("POST", "/api/tarefas/" + id, dados); await recarregar(); if (recarregarGaveta) await abrir(id); }
    catch (e) { toast(e.message, true); await abrir(id); }
  }

  function renderGaveta(t) {
    const lista = listaPor(t.lista_id);
    const selecao = (valores, atual, vazio) => { const s = el("select"); selecionar(s, valores, atual === null ? "" : atual, vazio); return s; };
    const titulo = el("input", { class: "titulo-input", type: "text", value: t.titulo, maxlength: "200", "aria-label": "Título" });
    titulo.addEventListener("change", () => salvar(t.id, { titulo: titulo.value }));
    const status = selecao(lista.status.map((s) => [s.id, s.nome]), t.status_id);
    status.addEventListener("change", () => mudarStatus(t.id, parseInt(status.value, 10)));
    const resp = selecao(state.meta.usuarios.map((u) => [u.id, u.nome]), t.responsavel_id, "Sem responsável");
    resp.addEventListener("change", () => salvar(t.id, { responsavel_id: resp.value }, true));
    const prio = selecao(state.meta.prioridades.map((p) => [p.id, p.nome]), t.prioridade);
    prio.addEventListener("change", () => salvar(t.id, { prioridade: prio.value }, true));
    const data = el("input", { type: "date", value: t.prazo || "" });
    data.addEventListener("change", () => salvar(t.id, { prazo: data.value }, true));
    const cliente = selecao(state.meta.clientes.map((c) => [c.id, c.nome]), t.cliente_id, "Sem cliente");
    cliente.addEventListener("change", () => salvar(t.id, { cliente_id: cliente.value }, true));
    const turno = selecao(Object.entries(TURNOS).filter(([k]) => k !== ""), t.turno || "", "Sem turno");
    turno.addEventListener("change", () => salvar(t.id, { turno: turno.value }, true));
    const etiqueta = el("input", { type: "text", value: (t.etiquetas || []).map((e) => e.nome).join(", "), placeholder: "separe por vírgula" });
    etiqueta.addEventListener("change", () => salvar(t.id, { etiquetas: etiqueta.value }, true));
    const descricao = el("textarea", { rows: "4", placeholder: "Descrição…" });
    descricao.value = t.descricao;
    descricao.addEventListener("change", () => salvar(t.id, { descricao: descricao.value }));

    const itens = el("div", {}, t.itens.map((i) => {
      const cb = el("input", { type: "checkbox", "aria-label": i.texto });
      cb.checked = i.feito;
      cb.addEventListener("change", async () => { try { await chamar("POST", "/api/itens/" + i.id, { feito: cb.checked }); await recarregar(); abrir(t.id); } catch (e) { toast(e.message, true); } });
      const x = el("button", { class: "btn btn-icone btn-pequeno", type: "button", "aria-label": "Remover item", text: "✕" });
      x.addEventListener("click", async () => { try { await chamar("POST", "/api/itens/" + i.id + "/excluir", {}); await recarregar(); abrir(t.id); } catch (e) { toast(e.message, true); } });
      return el("div", { class: "item-check" + (i.feito ? " is-feito" : "") }, [cb, el("span", { class: "grow", text: i.texto }), x]);
    }));
    const novoItem = el("form", { class: "linha-add" }, [el("input", { type: "text", placeholder: "Novo item do checklist", maxlength: "200" }), el("button", { class: "btn btn-contorno", type: "submit", text: "Add +" })]);
    novoItem.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const texto = novoItem.querySelector("input").value.trim();
      if (!texto) return;
      try { await chamar("POST", "/api/tarefas/" + t.id + "/itens", { texto }); await recarregar(); abrir(t.id); } catch (e) { toast(e.message, true); }
    });

    const comentario = el("form", { class: "linha-add" }, [el("input", { type: "text", placeholder: "Escreva um comentário…", maxlength: "2000" }), el("button", { class: "btn btn-primario", type: "submit", text: "Comentar" })]);
    comentario.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const texto = comentario.querySelector("input").value.trim();
      if (!texto) return;
      try { await chamar("POST", "/api/tarefas/" + t.id + "/comentarios", { texto }); abrir(t.id); } catch (e) { toast(e.message, true); }
    });

    const excluir = el("button", { class: "btn btn-perigo btn-pequeno", type: "button", text: "Excluir tarefa" });
    excluir.addEventListener("click", async () => {
      if (!(await window.Rotina.confirmar("Excluir esta tarefa?"))) return;
      try { await chamar("POST", "/api/tarefas/" + t.id + "/excluir", {}); fechar(); await recarregar(); } catch (e) { toast(e.message, true); }
    });
    const fecharBtn = el("button", { class: "btn btn-icone", type: "button", "aria-label": "Fechar", text: "✕" });
    fecharBtn.addEventListener("click", fechar);

    ui.gaveta.replaceChildren(
      el("div", { class: "gaveta-topo" }, [el("span", { class: "selo", text: lista.nome }), el("div", { class: "topo-acoes" }, [excluir, fecharBtn])]),
      titulo,
      el("div", { class: "grade-props" }, [campo("Status", status), campo("Responsável", resp), campo("Prioridade", prio), campo("Prazo", data), campo("Cliente", cliente), campo("Turno da rotina", turno)]),
      campo("Etiquetas", etiqueta),
      campo("Descrição", descricao),
      el("div", {}, [el("h2", { text: "Checklist" }), itens, novoItem]),
      el("div", {}, [el("h2", { text: "Atividade" }), ...t.atividades.map((a) => a.tipo === "comentario"
        ? el("div", { class: "atividade-comentario" }, [el("strong", { text: a.autor }), el("div", { text: a.texto })])
        : el("div", { class: "atividade" }, [el("i", { class: "ponto" }), el("div", {}, [el("span", { text: a.autor + " " + textoAtividade(a) }), el("br"), el("small", { text: a.criado_em.slice(8, 10) + "/" + a.criado_em.slice(5, 7) + " " + a.criado_em.slice(11, 16) })])])), comentario]),
    );
    ui.gaveta.hidden = false;
    ui.fundo.hidden = false;
  }

  function textoAtividade(a) {
    const rotulos = { criada: "criou a tarefa", status: "mudou o status:", prioridade: "mudou a prioridade:", prazo: "mudou o prazo:", responsavel: "mudou o responsável:", titulo: "renomeou:", descricao: "editou a descrição", cliente: "mudou o cliente:", turno: "mudou o turno:", etiquetas: "definiu as etiquetas:" };
    return (rotulos[a.tipo] || a.tipo) + (a.texto ? " " + a.texto : "");
  }

  // ---------- nova tarefa ----------
  function novaTarefa() {
    const titulo = el("input", { type: "text", maxlength: "200", placeholder: "O que precisa ser feito?", "aria-label": "Título" });
    const lista = el("select"); selecionar(lista, state.meta.listas.map((l) => [l.id, l.nome]), (state.meta.listas.find((l) => l.id !== 1) || state.meta.listas[0]).id);
    const resp = el("select"); selecionar(resp, state.meta.usuarios.map((u) => [u.id, u.nome]), state.meta.usuario.id, "Sem responsável");
    const prio = el("select"); selecionar(prio, state.meta.prioridades.map((p) => [p.id, p.nome]), 3);
    const data = el("input", { type: "date" });
    const cliente = el("select"); selecionar(cliente, state.meta.clientes.map((c) => [c.id, c.nome]), "", "Sem cliente");
    const criar = el("button", { class: "btn btn-primario", type: "submit", text: "Criar tarefa" });
    const fecharBtn = el("button", { class: "btn btn-icone", type: "button", "aria-label": "Fechar", text: "✕" });
    fecharBtn.addEventListener("click", fechar);
    const form = el("form", { class: "form-pilha" }, [campo("Título", titulo), el("div", { class: "grade-props" }, [campo("Lista", lista), campo("Responsável", resp), campo("Prioridade", prio), campo("Prazo", data), campo("Cliente", cliente)]), criar]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      try {
        const r = await chamar("POST", "/api/tarefas", { titulo: titulo.value, lista_id: lista.value, responsavel_id: resp.value, prioridade: prio.value, prazo: data.value, cliente_id: cliente.value });
        await recarregar(); abrir(r.id); toast("Tarefa criada.");
      } catch (e) { toast(e.message, true); }
    });
    ui.gaveta.replaceChildren(el("div", { class: "gaveta-topo" }, [el("h2", { text: "Nova tarefa" }), fecharBtn]), form);
    ui.gaveta.hidden = false; ui.fundo.hidden = false;
    titulo.focus();
  }

  // ---------- eventos ----------
  ui.conteudo.addEventListener("click", (ev) => {
    const concluir = ev.target.closest("[data-concluir]");
    if (concluir) { const t = state.tarefas.find((x) => x.id === parseInt(concluir.dataset.concluir, 10)); return t && alternarFeita(t, ev); }
    const alvo = ev.target.closest("[data-id]");
    if (alvo) abrir(parseInt(alvo.dataset.id, 10));
  });
  ui.conteudo.addEventListener("keydown", (ev) => { if ((ev.key === "Enter" || ev.key === " ") && ev.target.matches("[data-id]")) { ev.preventDefault(); abrir(parseInt(ev.target.dataset.id, 10)); } });
  ui.conteudo.addEventListener("submit", async (ev) => {
    if (ev.target.id !== "rapido") return;
    ev.preventDefault();
    const campoTitulo = $("rapidoTitulo");
    if (!campoTitulo.value.trim()) return;
    try { await chamar("POST", "/api/tarefas", { titulo: campoTitulo.value, lista_id: $("rapidoLista").value }); toast("Tarefa criada."); await recarregar(); $("rapidoTitulo") && $("rapidoTitulo").focus(); }
    catch (e) { toast(e.message, true); }
  });

  // arrastar e soltar no quadro
  ui.conteudo.addEventListener("dragstart", (ev) => { const c = ev.target.closest(".card-tarefa"); if (c) { state.arrastando = parseInt(c.dataset.id, 10); c.classList.add("is-arrastando"); ev.dataTransfer.effectAllowed = "move"; ev.dataTransfer.setData("text/plain", c.dataset.id); } });
  ui.conteudo.addEventListener("dragend", () => { state.arrastando = null; ui.conteudo.querySelectorAll(".is-arrastando, .is-alvo").forEach((n) => n.classList.remove("is-arrastando", "is-alvo")); });
  ui.conteudo.addEventListener("dragover", (ev) => { const col = ev.target.closest(".coluna-quadro[data-status]"); if (col && state.arrastando) { ev.preventDefault(); ui.conteudo.querySelectorAll(".is-alvo").forEach((n) => n.classList.remove("is-alvo")); col.classList.add("is-alvo"); } });
  ui.conteudo.addEventListener("drop", (ev) => {
    const col = ev.target.closest(".coluna-quadro");
    if (!col || !state.arrastando) return;
    ev.preventDefault();
    const t = state.tarefas.find((x) => x.id === state.arrastando);
    // o status da propria lista da tarefa com o mesmo nome (ou, se nao tiver, o primeiro do mesmo tipo)
    const daLista = listaPor(t.lista_id).status;
    const alvo = daLista.find((x) => x.id === parseInt(col.dataset.status, 10)) || daLista.find((x) => x.nome.toLocaleLowerCase("pt-BR") === (col.dataset.statusNome || "").toLocaleLowerCase("pt-BR")) || daLista.find((x) => x.tipo === col.dataset.statusTipo);
    if (t && alvo && t.status_id !== alvo.id) { t.status_id = alvo.id; t.status_tipo = alvo.tipo; t.status_nome = alvo.nome; desenhar(); mudarStatus(t.id, alvo.id); }
  });

  raiz.querySelectorAll("[data-vista]").forEach((b) => b.addEventListener("click", () => {
    state.vista = b.dataset.vista;
    raiz.querySelectorAll("[data-vista]").forEach((x) => x.classList.toggle("is-ativo", x === b));
    desenhar();
  }));
  [ui.lista, ui.resp, ui.prio, ui.cliente, ui.abertas].forEach((c) => c.addEventListener("change", recarregar));
  let espera = null;
  ui.busca.addEventListener("input", () => { clearTimeout(espera); espera = setTimeout(recarregar, 250); });
  $("tarefaNova").addEventListener("click", novaTarefa);
  ui.fundo.addEventListener("click", fechar);
  document.addEventListener("keydown", (ev) => { if (ev.key === "Escape" && !ui.gaveta.hidden) fechar(); });

  iniciar().catch((e) => toast(e.message, true));
})();
