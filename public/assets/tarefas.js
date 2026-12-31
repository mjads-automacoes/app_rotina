// Tarefas estilo ClickUp: vista Lista e Quadro (arrastar e soltar), filtros e gaveta de detalhes.
(function () {
  "use strict";

  const raiz = document.getElementById("tarefas");
  if (!raiz) return;
  const { el, toast, chamar, dataBR, iniciais } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const ui = { conteudo: $("tarefasConteudo"), gaveta: $("gaveta"), fundo: $("gavetaFundo"), busca: $("fBusca"), lista: $("fLista"), resp: $("fResponsavel"), prio: $("fPrioridade"), cliente: $("fCliente"), abertas: $("fAbertas"), ordenar: $("fOrdenar"), rapido: $("fRapido") };
  const TURNOS = { "": "Sem turno", manha: "08h · Manhã", tarde: "13h · Tarde", fechamento: "17h · Fechamento" };
  const state = { meta: null, tarefas: [], vista: "quadro", aberta: null, arrastando: null, rapido: "todas", pref: lerPref() };

  // como cada um ve o quadro (24/12/2026): ordenacao e colunas recolhidas, lembradas neste navegador
  function lerPref() {
    let p = null;
    try { p = JSON.parse(localStorage.getItem("rotina.quadro")); } catch (e) { /* bloqueado ou estragado: padrao */ }
    p = p && typeof p === "object" ? p : {};
    return { ordenar: ["minha", "prazo", "prioridade", "cliente"].includes(p.ordenar) ? p.ordenar : "minha", recolhidas: Array.isArray(p.recolhidas) ? p.recolhidas : [] };
  }
  function salvarPref(muda) {
    Object.assign(state.pref, muda);
    try { localStorage.setItem("rotina.quadro", JSON.stringify(state.pref)); } catch (e) { /* sem espaco: vale so agora */ }
  }
  const minhaOrdem = () => state.pref.ordenar === "minha";
  const chaveColuna = (nome) => (nome || "").toLocaleLowerCase("pt-BR");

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
    f.ordem = "quadro"; // a Lista, que segue por prazo, reordena na tela
    return f;
  }

  async function recarregar() {
    const vez = (state.vez = (state.vez || 0) + 1); // resposta atrasada de um pedido anterior nao passa por cima da nova
    try {
      const q = new URLSearchParams(filtros()).toString();
      const { tarefas } = await chamar("GET", "/api/tarefas" + (q ? "?" + q : ""));
      if (vez !== state.vez) return;
      state.tarefas = tarefas;
      // checklist do dia do gestor do filtro (coluna fixa a esquerda do Quadro, pedido do dono 02/12/2026)
      try {
        const g = ui.resp.value ? "&gestor=" + encodeURIComponent(ui.resp.value) : "";
        const r = await chamar("GET", "/api/rotina?data=" + encodeURIComponent(hoje()) + g, undefined, { silencioso: true });
        if (vez !== state.vez) return;
        const d = r.semana[hoje()];
        state.check = d ? ["manha", "tarde", "fechamento"].map((t) => [t, (d.turnos[t] || { checklist: [] }).checklist]) : [];
      } catch (e) { if (vez !== state.vez) return; state.check = null; }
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

  // poe a tarefa ao lado do cartao vizinho (e em outra coluna, com statusId); em erro, a tela volta ao que esta salvo
  // (desfazer: o cartao volta para a coluna de antes mesmo se a rede tiver caido de vez)
  async function posicionar(id, { antesDe, depoisDe, statusId }, desfazer) {
    try { await chamar("POST", "/api/tarefas/ordem", { tarefa_id: id, antes_de: antesDe || 0, depois_de: depoisDe || 0, status_id: statusId || 0 }, { silencioso: true }); }
    catch (e) { toast(e.message, true); if (desfazer) desfazer(); desenhar(); }
    await recarregar();
    if (state.aberta === id) abrir(id);
  }

  async function mudarStatus(id, statusId, desfazer) {
    try { await chamar("POST", "/api/tarefas/" + id + "/status", { status_id: statusId }, desfazer ? { silencioso: true } : undefined); await recarregar(); if (state.aberta === id) abrir(id); }
    catch (e) { toast(e.message, true); if (desfazer) desfazer(); desenhar(); await recarregar(); }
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
    const todas = ordenadas(state.tarefas, "prazo");

    if (l) l.status.forEach((s) => partes.push(...grupo(s.nome, s.cor, todas.filter((t) => t.status_id === s.id))));
    else state.meta.listas.forEach((x) => { const ts = todas.filter((t) => t.lista_id === x.id); if (ts.length) partes.push(...grupo(x.nome, x.cor, ts)); });
    if (!state.tarefas.length) partes.push(el("p", { class: "muted", text: "Nenhuma tarefa com esses filtros." }));
    ui.conteudo.replaceChildren(el("div", { class: "lista-tarefas" }, partes));
  }

  // "Minha ordem" ja vem pronta do servidor; as outras sao so desta tela
  function ordenadas(ts, modo = state.pref.ordenar) {
    const porPrazo = (a, b) => (a.prazo ? 0 : 1) - (b.prazo ? 0 : 1) || (a.prazo || "").localeCompare(b.prazo || "") || a.prioridade - b.prioridade || a.id - b.id;
    const modos = {
      prazo: porPrazo,
      prioridade: (a, b) => a.prioridade - b.prioridade || porPrazo(a, b),
      cliente: (a, b) => (a.cliente_nome ? 0 : 1) - (b.cliente_nome ? 0 : 1) || (a.cliente_nome || "").localeCompare(b.cliente_nome || "", "pt-BR") || porPrazo(a, b),
    };
    return modos[modo] ? [...ts].sort(modos[modo]) : ts;
  }
  function comDivisorias(ts) {
    const grupo = (t) => (!t.prazo ? "Sem prazo" : t.prazo < hoje() ? "Atrasadas" : t.prazo === hoje() ? "Hoje" : "Próximos dias");
    return ts.flatMap((t, i) => (i && grupo(ts[i - 1]) === grupo(t) ? [cartaoQuadro(t)] : [el("div", { class: "cq-divisoria", text: grupo(t) }), cartaoQuadro(t)]));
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
    const semChecklist = state.tarefas.filter((t) => !(t.cliente_id == null && t.turno));
    const rapidos = { todas: () => true, atrasadas: atrasada, hoje: (t) => t.prazo === hoje() };
    ui.rapido.querySelectorAll("[data-rapido]").forEach((b) => {
      b.setAttribute("aria-pressed", b.dataset.rapido === state.rapido ? "true" : "false");
      b.querySelector("b").textContent = String(semChecklist.filter(rapidos[b.dataset.rapido]).length);
    });
    const doQuadro = ordenadas(semChecklist.filter(rapidos[state.rapido]));
    // coluna marcada "so aparece com tarefas" some quando esta vazia (pedido do dono 02/12/2026)
    const visiveis = colunas.filter(({ s, casa }) => !s.so_com_tarefas || doQuadro.some(casa));
    const rolagem = (ui.conteudo.querySelector(".quadro") || {}).scrollLeft || 0; // redesenhar nao volta para a primeira coluna
    ui.conteudo.replaceChildren(el("div", { class: "quadro" }, [checklistDoDia(), ...visiveis.map(({ s, casa }) => {
      const ts = doQuadro.filter(casa);
      const recolhida = state.pref.recolhidas.includes(chaveColuna(s.nome));
      return el("div", { class: "coluna-quadro" + (recolhida ? " is-recolhida" : ""), "data-status": s.id, "data-status-nome": s.nome, "data-status-tipo": s.tipo }, [
        el("div", { class: "coluna-quadro-topo", role: "button", tabindex: "0", "aria-expanded": recolhida ? "false" : "true", title: "Clique para recolher ou abrir a coluna" }, [el("i", { class: "ponto", cor: s.cor }), el("span", { text: s.nome }), el("span", { class: "contagem", text: String(ts.length) })]),
        ...(state.pref.ordenar === "prazo" ? comDivisorias(ts) : ts.map(cartaoQuadro)),
        adicionarNaColuna(s),
      ]);
    })]));
    if (rolagem) ui.conteudo.querySelector(".quadro").scrollLeft = rolagem;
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
    const opcoes = el("button", { type: "button", class: "cq-menu-btn", "aria-label": "Opções da tarefa", "aria-haspopup": "menu", "aria-expanded": "false" }, [el("i"), el("i"), el("i")]);
    opcoes.addEventListener("click", (ev) => { ev.stopPropagation(); abrirMenu(t, opcoes); });
    return el("div", { class: "card-tarefa cq-card" + (atrasada(t) ? " is-atrasada" : ""), draggable: "true", "data-id": t.id, role: "button", tabindex: "0", title: titulo }, [
      el("div", { class: "tarefa-titulo cq-titulo", text: titulo }),
      cli || tags.length ? el("div", { class: "cq-info" }, [cli ? el("span", { class: "cq-cliente", text: cli }) : null, ...tags]) : null,
      el("div", { class: "cq-rodape" }, [responsavel(t), prioridade(t), prazo(t), t.repeticao_id ? el("span", { class: "cq-repete", title: "Esta tarefa se repete", "aria-label": "Esta tarefa se repete", role: "img", text: "🔁" }) : null, t.itens_total ? el("span", { class: "cq-itens", text: "☑ " + t.itens_feitos + "/" + t.itens_total }) : null, el("span", { class: "cq-espaco" }), certo]),
      opcoes,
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
    fecharMenu();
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
      const linha = el("div", { class: "item-check" + (i.feito ? " is-feito" : "") });
      // marca na hora (interface otimista, 31/12/2026); se o servidor recusar, desfaz e avisa
      cb.addEventListener("change", async () => {
        const feito = cb.checked;
        linha.classList.toggle("is-feito", feito);
        try { await chamar("POST", "/api/itens/" + i.id, { feito }, { silencioso: true }); await recarregar(); abrir(t.id); }
        catch (e) { cb.checked = !feito; linha.classList.toggle("is-feito", !feito); toast(e.message, true); }
      });
      const x = el("button", { class: "btn btn-icone btn-pequeno", type: "button", "aria-label": "Remover item", text: "✕" });
      x.addEventListener("click", async () => { try { await chamar("POST", "/api/itens/" + i.id + "/excluir", {}); await recarregar(); abrir(t.id); } catch (e) { toast(e.message, true); } });
      linha.append(cb, el("span", { class: "grow", text: i.texto }), x);
      return linha;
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
      blocoRepetir(t),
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

  // ---------- tarefas que se repetem (31/12/2026) ----------
  const DIAS_REP = [["segunda", "Seg"], ["terca", "Ter"], ["quarta", "Qua"], ["quinta", "Qui"], ["sexta", "Sex"]];
  const quandoRepete = (r) => DIAS_REP.filter(([d]) => r.dias.includes(d)).map(([, n]) => n).join(", ") + " às " + r.hora;
  // de quem sao: o gestor so ve as dele; o admin, as da pessoa escolhida no filtro do Quadro
  const donoRep = () => (state.meta.usuario.papel === "admin" && ui.resp.value ? ui.resp.value : String(state.meta.usuario.id));
  const carregarReps = async (dono) => (await chamar("GET", "/api/repeticoes?dono=" + encodeURIComponent(dono))).repeticoes;

  function diasEHora(r) {
    const caixas = DIAS_REP.map(([d, nome]) => { const cb = el("input", { type: "checkbox", value: d }); cb.checked = r.dias.includes(d); return el("label", { class: "check" }, [cb, nome]); });
    const hora = el("input", { type: "time", value: r.hora, required: "", "aria-label": "Hora" });
    return { no: el("div", { class: "rep-quando" }, [el("fieldset", { class: "dias" }, [el("legend", { text: "Repetir toda" }), ...caixas]), campo("Hora", hora)]),
      ler: () => ({ dias: caixas.map((c) => c.firstChild).filter((c) => c.checked).map((c) => c.value), hora: hora.value }) };
  }

  // dentro da tarefa: liga a repeticao ou mostra quando ela repete
  function blocoRepetir(t) {
    const caixa = el("div", { class: "rep-bloco" });
    if (t.cliente_id == null && t.turno) return caixa; // item do Checklist do dia: quem repete e a automacao
    if (t.repeticao_id) {
      const texto = el("span", { class: "grow", text: "🔁 Esta tarefa se repete" });
      const ver = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", text: "Mudar" });
      const minha = state.meta.usuario.papel === "admin" || t.responsavel_id === state.meta.usuario.id;
      const dono = String(t.responsavel_id || state.meta.usuario.id);
      ver.addEventListener("click", () => abrirRepeticoes(dono, t.repeticao_id));
      caixa.append(el("div", { class: "rep-linha" }, [texto, minha ? ver : null]));
      if (minha) carregarReps(dono).then((rs) => { const r = rs.find((x) => x.id === t.repeticao_id); if (r) texto.textContent = "🔁 " + quandoRepete(r) + (r.ativa ? "" : " (pausada)"); else ver.remove(); }).catch(() => {});
      return caixa;
    }
    const abrirForm = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", text: "🔁 Repetir" });
    abrirForm.addEventListener("click", () => {
      const q = diasEHora({ dias: [], hora: "08:00" });
      const form = el("form", { class: "form-pilha" }, [q.no, el("button", { type: "submit", class: "btn btn-primario btn-pequeno", text: "Salvar repetição" })]);
      form.addEventListener("submit", async (ev) => {
        ev.preventDefault();
        try { await chamar("POST", "/api/repeticoes", { tarefa_id: t.id, ...q.ler() }); toast("Pronto: a tarefa vai se repetir."); await recarregar(); await abrir(t.id); }
        catch (e) { toast(e.message, true); }
      });
      caixa.replaceChildren(form);
      form.querySelector("input").focus();
    });
    caixa.append(abrirForm);
    return caixa;
  }

  function painelRep(titulo, conteudo) {
    const x = el("button", { class: "btn btn-icone", type: "button", "aria-label": "Fechar", text: "✕" });
    x.addEventListener("click", fechar);
    ui.gaveta.replaceChildren(el("div", { class: "gaveta-topo" }, [el("h2", { text: titulo }), x]), ...conteudo);
    ui.gaveta.hidden = false; ui.fundo.hidden = false; state.aberta = null;
  }

  async function abrirRepeticoes(dono, editar) {
    let rs;
    try { rs = await carregarReps(dono); } catch (e) { toast(e.message, true); return; }
    const alvo = editar && rs.find((r) => r.id === editar);
    if (alvo) { formRepeticao(dono, alvo); return; }
    const eu = String(dono) === String(state.meta.usuario.id);
    const pessoa = state.meta.usuarios.find((u) => String(u.id) === String(dono));
    const agir = async (caminho, dados, aviso) => { try { await chamar("POST", "/api/repeticoes/" + caminho, dados); toast(aviso); await recarregar(); await abrirRepeticoes(dono); } catch (e) { toast(e.message, true); } };
    const nova = el("button", { type: "button", class: "btn btn-primario", text: "+ Nova repetição" });
    nova.addEventListener("click", () => formRepeticao(dono, null));
    painelRep(eu || !pessoa ? "Minhas repetições" : "Repetições de " + pessoa.nome, [
      el("p", { class: "muted", text: "A tarefa entra sozinha em A fazer no dia e na hora marcados. Se a anterior ainda estiver aberta, não cria outra igual." }), nova,
      el("div", { class: "rep-lista" }, rs.length ? rs.map((r) => {
        const muda = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", text: "Editar" });
        muda.addEventListener("click", () => formRepeticao(dono, r));
        const pausa = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", text: r.ativa ? "Pausar" : "Ligar" });
        pausa.addEventListener("click", () => agir(r.id + "/alternar", { ativa: !r.ativa }, r.ativa ? "Repetição pausada." : "Repetição ligada."));
        const tira = el("button", { type: "button", class: "btn btn-perigo btn-pequeno", text: "Excluir" });
        tira.addEventListener("click", async () => { if (await window.Rotina.confirmar("Excluir esta repetição? As tarefas já criadas ficam.")) agir(r.id + "/excluir", {}, "Repetição excluída."); });
        return el("div", { class: "rep-item" + (r.ativa ? "" : " is-pausada"), "data-rep": r.id }, [el("strong", { text: r.titulo }),
          el("small", { class: "muted", text: "🔁 " + quandoRepete(r) + (r.cliente_nome ? " · " + r.cliente_nome : "") }),
          el("small", { class: r.aviso ? "rep-aviso" : "muted", text: r.aviso || (r.ativa ? "Próxima: " + dataBR(r.proxima) : "Pausada") }),
          el("div", { class: "rep-acoes" }, [muda, pausa, tira])]);
      }) : [el("p", { class: "muted", text: "Nenhuma repetição ainda." })]),
    ]);
  }

  function formRepeticao(dono, r) {
    const base = r || { titulo: "", cliente_id: "", prioridade: 3, dias: [], hora: "08:00" };
    const titulo = el("input", { type: "text", maxlength: "200", value: base.titulo, placeholder: "Ex.: Pontos de contato" });
    const cliente = el("select"); selecionar(cliente, state.meta.clientes.map((c) => [c.id, c.nome]), "", "Sem cliente");
    if (base.cliente_id && ![...cliente.options].some((o) => o.value === String(base.cliente_id))) cliente.append(el("option", { value: String(base.cliente_id), text: base.cliente_nome || "Cliente" }));
    cliente.value = String(base.cliente_id || "");
    const prio = el("select"); selecionar(prio, state.meta.prioridades.map((p) => [p.id, p.nome]), base.prioridade);
    const q = diasEHora(base);
    const volta = el("button", { type: "button", class: "btn btn-contorno", text: "Voltar" });
    volta.addEventListener("click", () => abrirRepeticoes(dono));
    const form = el("form", { class: "form-pilha", id: "formRepeticao" }, [campo("Tarefa", titulo), q.no, el("div", { class: "grade-props" }, [campo("Cliente (opcional)", cliente), campo("Prioridade", prio)]),
      r ? el("p", { class: "muted", text: "A mudança vale para as próximas tarefas." }) : null, el("div", { class: "rep-acoes" }, [el("button", { type: "submit", class: "btn btn-primario", text: "Salvar" }), volta])]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const dados = { titulo: titulo.value, cliente_id: cliente.value, prioridade: prio.value, ...q.ler() };
      try {
        await chamar("POST", "/api/repeticoes" + (r ? "/" + r.id : ""), r ? dados : { ...dados, dono_id: dono, lista_id: state.meta.listas[0].id });
        toast("Repetição salva.");
        await abrirRepeticoes(dono);
      } catch (e) { toast(e.message, true); }
    });
    painelRep(r ? "Editar repetição" : "Nova repetição", [form]);
    titulo.focus();
  }
  $("abrirRepeticoes").addEventListener("click", () => { if (state.meta) abrirRepeticoes(donoRep()); });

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
  // a posicao vale (24/12/2026): uma linha mostra onde o cartao vai cair
  const marca = el("div", { class: "cq-marca", "aria-hidden": "true" });
  const cartaoArrastado = () => ui.conteudo.querySelector('.card-tarefa[data-id="' + state.arrastando + '"]'); // pelo id: a tela pode ter sido redesenhada no meio
  const outrosCartoes = (col) => [...col.querySelectorAll(".card-tarefa")].filter((c) => c !== cartaoArrastado());
  const vizinhoEm = (col, y) => outrosCartoes(col).find((c) => { const r = c.getBoundingClientRect(); return y < r.top + r.height / 2; }) || null;
  const idDe = (c) => (c ? parseInt(c.dataset.id, 10) : null);
  ui.conteudo.addEventListener("dragstart", (ev) => { const c = ev.target.closest(".card-tarefa"); if (c) { fecharMenu(); state.arrastando = parseInt(c.dataset.id, 10); c.classList.add("is-arrastando"); ev.dataTransfer.effectAllowed = "move"; ev.dataTransfer.setData("text/plain", c.dataset.id); } });
  ui.conteudo.addEventListener("dragend", () => { state.arrastando = null; marca.remove(); ui.conteudo.querySelectorAll(".is-arrastando, .is-alvo").forEach((n) => n.classList.remove("is-arrastando", "is-alvo")); });
  ui.conteudo.addEventListener("dragover", (ev) => {
    const col = ev.target.closest(".coluna-quadro[data-status]");
    if (!col || !state.arrastando) { marca.remove(); return; }
    ev.preventDefault();
    ui.conteudo.querySelectorAll(".is-alvo").forEach((n) => n.classList.remove("is-alvo"));
    col.classList.add("is-alvo");
    if (minhaOrdem() && !col.classList.contains("is-recolhida")) col.insertBefore(marca, vizinhoEm(col, ev.clientY) || col.querySelector(".coluna-quadro-rodape"));
    else marca.remove();
  });
  ui.conteudo.addEventListener("drop", (ev) => {
    const col = ev.target.closest(".coluna-quadro[data-status]");
    const t = state.tarefas.find((x) => x.id === state.arrastando);
    marca.remove();
    if (!col || !t) return;
    ev.preventDefault();
    const cartao = cartaoArrastado();
    const mesmaColuna = chaveColuna(t.status_nome) === chaveColuna(col.dataset.statusNome);
    if (mesmaColuna && !minhaOrdem()) { toast("Para arrumar a ordem, escolha Minha ordem."); return; }
    // o status da propria lista da tarefa com o mesmo nome (ou, se nao tiver, o primeiro do mesmo tipo)
    const daLista = listaPor(t.lista_id).status;
    const alvo = daLista.find((x) => x.id === parseInt(col.dataset.status, 10)) || daLista.find((x) => x.nome.toLocaleLowerCase("pt-BR") === (col.dataset.statusNome || "").toLocaleLowerCase("pt-BR")) || daLista.find((x) => x.tipo === col.dataset.statusTipo);
    if (!mesmaColuna && (!alvo || alvo.id === t.status_id)) return;
    if (mesmaColuna && col.classList.contains("is-recolhida")) return;
    const antes = { status_id: t.status_id, status_tipo: t.status_tipo, status_nome: t.status_nome };
    const desfazer = () => Object.assign(t, antes);
    if (!mesmaColuna) { t.status_id = alvo.id; t.status_tipo = alvo.tipo; t.status_nome = alvo.nome; }
    if (!minhaOrdem() || col.classList.contains("is-recolhida")) { // sem posicao na tela: entra na ordem automatica
      desenhar();
      mudarStatus(t.id, alvo.id, desfazer);
      return;
    }
    const outros = outrosCartoes(col);
    const abaixo = vizinhoEm(col, ev.clientY);
    const acima = abaixo ? outros[outros.indexOf(abaixo) - 1] : outros[outros.length - 1];
    if (mesmaColuna) {
      const todos = [...col.querySelectorAll(".card-tarefa")];
      if ((todos[todos.indexOf(cartao) + 1] || null) === abaixo) return; // soltou no mesmo lugar
    }
    if (cartao) col.insertBefore(cartao, abaixo || col.querySelector(".coluna-quadro-rodape"));
    posicionar(t.id, { antesDe: idDe(abaixo), depoisDe: idDe(acima), statusId: mesmaColuna ? null : alvo.id }, desfazer);
  });

  // ---- menu do cartao: a ordem sem arrastar (celular e teclado)
  let menuAberto = null;
  function fecharMenu(devolverFoco) {
    if (!menuAberto) return;
    const { menu, botao } = menuAberto;
    menuAberto = null;
    menu.remove();
    botao.setAttribute("aria-expanded", "false");
    if (devolverFoco) botao.focus();
  }
  function amanha() {
    // o dia de agora, nao o de quando a aba foi aberta
    const [a, m, d] = new Date().toLocaleDateString("sv-SE", { timeZone: "America/Sao_Paulo" }).split("-").map(Number);
    return new Date(Date.UTC(a, m - 1, d + 1)).toISOString().slice(0, 10);
  }
  function abrirMenu(t, botao) {
    const jaAberto = menuAberto && menuAberto.botao === botao;
    fecharMenu();
    if (jaAberto) return;
    const cartao = botao.closest(".card-tarefa");
    const cartoes = [...cartao.closest(".coluna-quadro").querySelectorAll(".card-tarefa")];
    const i = cartoes.indexOf(cartao);
    const itens = [];
    if (minhaOrdem() && t.status_tipo !== "fechado") {
      if (i > 0) itens.push(["Mover para o topo", () => posicionar(t.id, { antesDe: idDe(cartoes[0]) })], ["Subir", () => posicionar(t.id, { antesDe: idDe(cartoes[i - 1]) })]);
      if (i < cartoes.length - 1) itens.push(["Descer", () => posicionar(t.id, { depoisDe: idDe(cartoes[i + 1]) })], ["Mover para o fim", () => posicionar(t.id, { depoisDe: idDe(cartoes[cartoes.length - 1]) })]);
    }
    // so tarefa criada a mao: adiar uma automatica mexeria nos clientes do dia
    if (["manual", "repeticao"].includes(t.origem) && t.status_tipo !== "fechado" && (!t.prazo || t.prazo < amanha())) itens.push(["Adiar para amanhã", async () => {
      try { await chamar("POST", "/api/tarefas/" + t.id, { prazo: amanha() }); toast("Adiada para amanhã."); } catch (e) { toast(e.message, true); }
      await recarregar();
    }]);
    if (!itens.length) { toast(minhaOrdem() || t.status_tipo === "fechado" ? "Nada para mudar nesta tarefa." : "Para arrumar a ordem, escolha Minha ordem."); return; }
    const menu = el("div", { class: "cq-menu", role: "menu", "aria-label": "Opções da tarefa" }, itens.map(([texto, acao]) => {
      const b = el("button", { type: "button", role: "menuitem", text: texto });
      b.addEventListener("click", async () => {
        fecharMenu();
        await acao();
        // o cartao foi redesenhado: devolve o foco ao ⋮ dele, para seguir pelo teclado
        const novo = ui.conteudo.querySelector('.card-tarefa[data-id="' + t.id + '"] .cq-menu-btn');
        if (novo && document.activeElement === document.body) novo.focus({ preventScroll: true });
      });
      return b;
    }));
    menu.addEventListener("keydown", (ev) => {
      if (ev.key === "Escape" || ev.key === "Tab") { ev.stopPropagation(); fecharMenu(true); return; }
      if (ev.key !== "ArrowDown" && ev.key !== "ArrowUp") return;
      ev.preventDefault();
      const bs = [...menu.children];
      bs[(bs.indexOf(document.activeElement) + (ev.key === "ArrowDown" ? 1 : bs.length - 1)) % bs.length].focus();
    });
    document.body.append(menu); // no body: o cartao corta o que passa dele
    const r = botao.getBoundingClientRect();
    const cabeEmbaixo = r.bottom + 4 + menu.offsetHeight <= window.innerHeight - 8;
    menu.style.setProperty("left", Math.max(8, Math.min(r.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + "px");
    menu.style.setProperty("top", Math.max(8, cabeEmbaixo ? r.bottom + 4 : r.top - 4 - menu.offsetHeight) + "px");
    botao.setAttribute("aria-expanded", "true");
    menuAberto = { menu, botao };
    menu.firstChild.focus({ preventScroll: true });
  }
  document.addEventListener("pointerdown", (ev) => { if (menuAberto && !menuAberto.menu.contains(ev.target) && !menuAberto.botao.contains(ev.target)) fecharMenu(); });
  window.addEventListener("scroll", () => fecharMenu(), true);
  window.addEventListener("resize", () => fecharMenu());

  // ---- ordenar por, filtro rapido e colunas recolhidas
  ui.ordenar.value = state.pref.ordenar;
  ui.ordenar.dispatchEvent(new Event("change")); // o seletor visual (app.js) so le o valor no change
  ui.ordenar.addEventListener("change", () => { salvarPref({ ordenar: ui.ordenar.value }); desenhar(); });
  ui.rapido.addEventListener("click", (ev) => { const b = ev.target.closest("[data-rapido]"); if (b) { state.rapido = b.dataset.rapido; desenhar(); } });
  const recolher = (topo) => {
    const nome = chaveColuna(topo.closest(".coluna-quadro").dataset.statusNome);
    const r = state.pref.recolhidas;
    salvarPref({ recolhidas: r.includes(nome) ? r.filter((x) => x !== nome) : [...r, nome] });
    desenhar();
  };
  ui.conteudo.addEventListener("click", (ev) => { const topo = ev.target.closest(".coluna-quadro[data-status] > .coluna-quadro-topo"); if (topo) recolher(topo); });
  ui.conteudo.addEventListener("keydown", (ev) => {
    if ((ev.key !== "Enter" && ev.key !== " ") || !ev.target.matches(".coluna-quadro[data-status] > .coluna-quadro-topo")) return;
    ev.preventDefault();
    const nome = ev.target.closest(".coluna-quadro").dataset.statusNome;
    recolher(ev.target);
    const c = [...ui.conteudo.querySelectorAll(".coluna-quadro[data-status]")].find((x) => x.dataset.statusNome === nome);
    if (c) c.querySelector(".coluna-quadro-topo").focus();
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
