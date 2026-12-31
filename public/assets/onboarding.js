// Aba Onboarding (pedido do dono 02/12/2026): Agendar Onboarding -> Agendado -> Feito.
(function () {
  "use strict";

  const raiz = document.getElementById("onboarding");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  raiz.querySelectorAll("[data-col-cor]").forEach((c) => c.style.setProperty("--col", c.dataset.colCor));

  // busca (31/12/2026): esconde os cartões que não batem com o nome (sem acento, maiúscula ou minúscula) e atualiza as contagens
  const busca = document.getElementById("onbBusca");
  const semAcento = (t) => (t || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
  if (busca) busca.addEventListener("input", () => {
    const q = semAcento(busca.value);
    raiz.querySelectorAll(".kanban-coluna").forEach((col) => {
      let n = 0;
      col.querySelectorAll(".onb-card").forEach((card) => { const ok = !q || semAcento(card.dataset.nome + " " + card.textContent).includes(q); card.hidden = !ok; if (ok) n++; });
      const qtd = col.querySelector(".kanban-qtd");
      if (qtd) qtd.textContent = n;
    });
  });

  // sem orçamento de anúncios (31/12/2026): em vez de só dar erro, pergunta o valor ali mesmo
  function pedirOrcamento(nome) {
    return new Promise((resolver) => {
      const campo = el("input", { type: "text", maxlength: "60", placeholder: "Ex.: R$ 1.500/mês", "aria-label": "Orçamento de anúncios" });
      const ok = el("button", { class: "btn btn-primario", type: "submit", text: "Salvar e concluir" });
      const nao = el("button", { class: "btn btn-contorno", type: "button", text: "Cancelar" });
      const caixa = el("form", { class: "confirmar-caixa", role: "dialog", "aria-modal": "true", "aria-label": "Orçamento de anúncios" }, [
        el("p", { class: "confirmar-texto", text: "Qual o orçamento de anúncios de " + nome + "? Ele não está no cartão nem nas anotações." }),
        campo, el("div", { class: "confirmar-botoes" }, [nao, ok]),
      ]);
      const fundo = el("div", { class: "confirmar-fundo" }, [caixa]);
      const fim = (v) => { fundo.remove(); resolver(v); };
      caixa.addEventListener("submit", (ev) => { ev.preventDefault(); if (!/[1-9]/.test(campo.value)) { toast("Informe o valor (ex.: R$ 1.500/mês).", true); campo.focus(); return; } fim(campo.value.trim()); });
      caixa.addEventListener("keydown", (ev) => { if (ev.key === "Escape") { ev.preventDefault(); fim(null); } });
      nao.addEventListener("click", () => fim(null));
      fundo.addEventListener("click", (ev) => { if (ev.target === fundo) fim(null); });
      document.body.append(fundo);
      campo.focus();
    });
  }

  // "Feito": se faltar só o orçamento, pergunta e tenta de novo
  async function concluirFeito(id, nome) {
    let corpo = {};
    for (;;) {
      try { return await chamar("POST", "/api/onboarding/" + id + "/feito", corpo); }
      catch (e) {
        if (!/orçamento/i.test(e.message) || corpo.orcamento) throw e;
        const valor = await pedirOrcamento(nome);
        if (!valor) return null;
        corpo = { orcamento: valor };
      }
    }
  }

  async function feito(card) {
    if (!(await confirmar("Marcar o onboarding de " + card.dataset.nome + " como feito? Serão criadas as tarefas do início para o gestor e o cliente entra nas esteiras do entregável.", "Feito"))) return;
    try { const r = await concluirFeito(card.dataset.id, card.dataset.nome); if (!r) return; toast("Onboarding feito: " + r.criadas.length + " tarefa(s) criada(s)."); location.reload(); }
    catch (e) { toast(e.message, true); }
  }

  function agendar(card) {
    if (card.querySelector(".onb-agendar")) return;
    const campo = el("input", { type: "datetime-local", value: card.dataset.data && card.dataset.data.length > 10 ? card.dataset.data : (card.dataset.data ? card.dataset.data + "T09:00" : ""), "aria-label": "Data e hora da reunião" });
    const salvar = el("button", { type: "submit", class: "btn btn-primario btn-mini", text: "Salvar" });
    const tirar = card.dataset.data ? el("button", { type: "button", class: "btn btn-contorno btn-mini", text: "Tirar data" }) : null;
    const form = el("form", { class: "onb-agendar" }, [campo, el("span", { class: "onb-acoes" }, [salvar, tirar])]);
    const enviar = async (data) => {
      try { await chamar("POST", "/api/onboarding/" + card.dataset.id + "/agendar", { data }); location.reload(); } catch (e) { toast(e.message, true); }
    };
    form.addEventListener("submit", (ev) => { ev.preventDefault(); if (!campo.value) { toast("Escolha a data da reunião.", true); return; } enviar(campo.value); });
    if (tirar) tirar.addEventListener("click", () => enviar(""));
    card.append(form);
    campo.focus();
  }

  // ---- cartão de onboarding: só as anotações da reunião (30/12/2026)
  const opcoes = JSON.parse((document.getElementById("onbOpcoes") || {}).textContent || "{}");
  const ui = { gaveta: document.getElementById("gaveta"), fundo: document.getElementById("gavetaFundo") };

  // anotações salvas sozinhas (31/12/2026): enquanto digita, ao sair do campo e ao fechar o cartão
  let pendente = null;
  async function gravarPendente() { const f = pendente; pendente = null; if (f) await f(); }
  function fechar() { gravarPendente(); ui.gaveta.hidden = true; ui.fundo.hidden = true; ui.gaveta.replaceChildren(); history.replaceState(null, "", "/onboarding"); }
  ui.fundo.addEventListener("click", fechar);
  document.addEventListener("keydown", (ev) => { if (ev.key === "Escape" && !ui.gaveta.hidden) fechar(); });
  function mostrar(filhos) { ui.gaveta.replaceChildren(...filhos.filter(Boolean)); ui.gaveta.hidden = false; ui.fundo.hidden = false; }
  const botao = (texto, cls, fn) => { const b = el("button", { type: "button", class: "btn " + cls, text: texto }); b.addEventListener("click", fn); return b; };
  const bloco = (titulo, filhos) => el("section", { class: "onb-bloco" }, [el("h3", { text: titulo }), ...filhos]);

  function novo() {
    const nome = el("input", { type: "text", maxlength: "120", required: true });
    const plano = el("select", { required: true }, [el("option", { value: "", text: "Escolha o plano" }), ...(opcoes.planos || []).map((x) => el("option", { value: x.id, text: x.nome }))]);
    const gestor = (opcoes.gestores || []).length ? el("select", {}, [el("option", { value: "", text: "Escolha o gestor" }), ...opcoes.gestores.map((x) => el("option", { value: String(x.id), text: x.nome }))]) : null;
    const orc = el("input", { type: "text", maxlength: "60", placeholder: "Ex.: R$ 1.500 por mês" });
    const notas = el("textarea", { rows: "6", placeholder: "Opcional: cole aqui as anotações ou a transcrição da reunião" });
    const form = el("form", { class: "onb-form" }, [
      el("label", {}, [el("span", { text: "Nome do cliente" }), nome]),
      gestor ? el("label", {}, [el("span", { text: "Gestor" }), gestor]) : null,
      el("label", {}, [el("span", { text: "Plano" }), plano]),
      el("label", {}, [el("span", { text: "Orçamento de anúncios" }), orc]),
      el("label", {}, [el("span", { text: "Anotações da reunião" }), notas]),
      el("div", { class: "onb-acoes" }, [el("button", { type: "submit", class: "btn btn-primario", text: "Criar cartão" })]),
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      try {
        const r = await chamar("POST", "/api/onboarding/novo", { nome: nome.value, entregaveis: plano.value, orcamento: orc.value, notas: notas.value, gestor_id: gestor ? gestor.value : "" });
        location.href = "/onboarding?cartao=" + r.id + (r.reaproveitado ? "&reaproveitado=1" : "");
      } catch (e) { toast(e.message, true); }
    });
    mostrar([el("div", { class: "gaveta-topo" }, [el("h2", { text: "Cliente novo" }), botao("Fechar", "btn-contorno btn-mini", fechar)]), form]);
    nome.focus();
  }

  // ---- link do webhook do ClickUp (22/12/2026, só admin): copiar e trocar
  async function webhook() {
    let caminho;
    try { caminho = (await chamar("GET", "/api/onboarding/webhook")).caminho; } catch (e) { toast(e.message, true); return; }
    const campo = el("input", { type: "text", readonly: true, value: location.origin + caminho, "aria-label": "Link do webhook", class: "onb-webhook-link" });
    const copiar = botao("Copiar link", "btn-primario", async () => {
      try { await navigator.clipboard.writeText(campo.value); toast("Link copiado."); } catch (e) { campo.select(); toast("Selecionei o link: copie com Ctrl+C.", true); }
    });
    const trocar = botao("Gerar link novo", "btn-contorno", async () => {
      if (!(await confirmar("Gerar um link novo? O link antigo para de funcionar e você precisa colar o novo no ClickUp.", "Gerar link novo"))) return;
      try { campo.value = location.origin + (await chamar("POST", "/api/onboarding/webhook", { novo: 1 })).caminho; toast("Link novo gerado."); } catch (e) { toast(e.message, true); }
    });
    mostrar([
      el("div", { class: "gaveta-topo" }, [el("h2", { text: "Webhook do ClickUp" }), botao("Fechar", "btn-contorno btn-mini", fechar)]),
      el("p", { class: "muted", text: "Cole este link no ClickUp. Cada cliente que ele mandar vira um cartão em “Agendar Onboarding”, com a descrição e os campos da tarefa nas anotações (o escritório lê como as anotações da reunião)." }),
      campo,
      el("div", { class: "onb-acoes" }, [copiar, trocar]),
      el("h3", { text: "Como ligar no ClickUp" }),
      el("ol", { class: "onb-passos" }, [
        el("li", { text: "Abra a lista dos clientes no ClickUp e clique em Automações (⚡)." }),
        el("li", { text: "Escolha o gatilho: “Quando uma tarefa é criada” (ou quando o status muda para o de cliente novo)." }),
        el("li", { text: "Na ação, escolha “Chamar webhook” e cole o link acima." }),
        el("li", { text: "Salve. Pronto: o próximo cliente já aparece aqui." }),
      ]),
      el("p", { class: "muted", text: "Gestor: vem do status ou do responsável da tarefa, quando o nome bate com alguém da Equipe; se não bater, o cartão fica “Sem responsável”. Plano, orçamento e contato vêm dos campos da tarefa. Cliente que já teve onboarding ou já está na rotina não é mexido. Não compartilhe o link: quem tiver ele consegue criar cartões." }),
    ]);
    campo.select();
  }

  // ---- menu ⋮ do cartão (22/12/2026): Editar e Excluir
  async function editar(card) {
    let c;
    try { c = (await chamar("GET", "/api/onboarding/" + card.dataset.id)).cartao; } catch (e) { toast(e.message, true); return; }
    const nome = el("input", { type: "text", maxlength: "120", required: true, value: c.nome });
    const plano = el("select", { required: true }, [el("option", { value: "", text: "Escolha o plano" }), ...(opcoes.planos || []).map((x) => el("option", { value: x.id, text: x.nome }))]);
    plano.value = c.entregaveis || "";
    const gestor = (opcoes.gestores || []).length ? el("select", {}, [el("option", { value: "", text: "Escolha o gestor" }), ...opcoes.gestores.map((x) => el("option", { value: String(x.id), text: x.nome }))]) : null;
    if (gestor) gestor.value = c.gestor_id ? String(c.gestor_id) : "";
    const orc = el("input", { type: "text", maxlength: "60", value: c.orcamento || "", placeholder: "Ex.: R$ 1.500 por mês" });
    const form = el("form", { class: "onb-form" }, [
      el("label", {}, [el("span", { text: "Nome do cliente" }), nome]),
      gestor ? el("label", {}, [el("span", { text: "Gestor" }), gestor]) : null,
      el("label", {}, [el("span", { text: "Plano" }), plano]),
      el("label", {}, [el("span", { text: "Orçamento de anúncios" }), orc]),
      el("div", { class: "onb-acoes" }, [el("button", { type: "submit", class: "btn btn-primario", text: "Salvar" })]),
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      try { await chamar("POST", "/api/onboarding/" + card.dataset.id + "/editar", { nome: nome.value, entregaveis: plano.value, orcamento: orc.value, gestor_id: gestor ? gestor.value : "" }); toast("Cartão salvo."); location.reload(); }
      catch (e) { toast(e.message, true); }
    });
    mostrar([el("div", { class: "gaveta-topo" }, [el("h2", { text: "Editar cartão" }), botao("Fechar", "btn-contorno btn-mini", fechar)]), form]);
    nome.focus();
  }

  async function excluir(card) {
    if (!(await confirmar("Excluir o cartão de " + card.dataset.nome + "? Se o cliente ainda for só “novo”, ele é apagado da Rotina junto com as tarefas em aberto. Se ele já existia antes (por exemplo, veio da esteira do social), só sai do Onboarding e continua em Clientes.", "Excluir"))) return;
    try {
      const r = await chamar("POST", "/api/onboarding/" + card.dataset.id + "/excluir", {});
      toast(r.resultado === "excluido" ? "Cartão excluído." : "Cartão tirado do Onboarding; o cliente continua em Clientes.");
      location.reload();
    } catch (e) { toast(e.message, true); }
  }

  async function voltar(card) {
    if (!(await confirmar("Voltar " + card.dataset.nome + " para \u201cAgendar Onboarding\u201d? As tarefas do início ainda em aberto são apagadas (as concluídas ficam) e o cliente sai das esteiras em que entrou pelo Feito. Quando marcar Feito de novo, tudo é criado outra vez.", "Voltar para Agendar"))) return;
    try { await chamar("POST", "/api/onboarding/" + card.dataset.id + "/voltar", {}); toast("Cliente de volta em Agendar Onboarding."); location.reload(); }
    catch (e) { toast(e.message, true); }
  }

  // responsável do cartão (22/12/2026, só admin): troca direto no cartão
  function responsavel(c) {
    if (!(opcoes.gestores || []).length) return null;
    const sel = el("select", { "aria-label": "Responsável" }, [el("option", { value: "", text: "Sem responsável" }), ...opcoes.gestores.map((x) => el("option", { value: String(x.id), text: x.nome }))]);
    sel.value = c.gestor_id ? String(c.gestor_id) : "";
    sel.addEventListener("change", async () => {
      if (!sel.value) { toast("Escolha o responsável.", true); sel.value = c.gestor_id ? String(c.gestor_id) : ""; return; }
      try {
        const r = await chamar("POST", "/api/onboarding/" + c.id + "/responsavel", { gestor_id: sel.value });
        c.gestor_id = r.cartao.gestor_id;
        toast("Responsável: " + r.cartao.gestor + (c.feito ? ". As tarefas do início em aberto passaram para ele." : "."));
        const card = raiz.querySelector('.onb-card[data-id="' + c.id + '"] .esteira-resp');
        if (card) card.textContent = r.cartao.gestor;
      } catch (e) { toast(e.message, true); sel.value = c.gestor_id ? String(c.gestor_id) : ""; }
    });
    return el("label", { class: "onb-responsavel" }, [el("span", { text: "Responsável" }), sel]);
  }

  async function abrir(id) {
    let c;
    try { c = (await chamar("GET", "/api/onboarding/" + id)).cartao; } catch (e) { toast(e.message, true); return; }
    history.replaceState(null, "", "/onboarding?cartao=" + id);

    // só as anotações da reunião (30/12/2026): no "Feito" o sistema lê tudo e preenche a ficha do cliente
    const notas = el("textarea", { rows: "16", placeholder: "Cole aqui as anotações da reunião, os dados do formulário ou a transcrição (Meet). No \u201cOnboarding feito\u201d, tudo vira a ficha do cliente.", value: c.notas });
    const situacao = el("p", { class: "muted onb-salvo", "aria-live": "polite", text: c.notas ? "Salvo automaticamente." : "Salva sozinho enquanto você escreve." });
    let salvo = c.notas || "";
    let espera = 0;
    const gravar = async () => {
      clearTimeout(espera);
      const texto = notas.value;
      if (texto === salvo) return;
      situacao.textContent = "Salvando…";
      try { await chamar("POST", "/api/onboarding/" + id + "/salvar", { notas: texto }); salvo = texto; situacao.textContent = notas.value === texto ? "Salvo automaticamente." : "Salvando…"; }
      catch (e) { situacao.textContent = "Não salvou: " + e.message; toast("As anotações não foram salvas: " + e.message, true); }
    };
    notas.addEventListener("input", () => { situacao.textContent = "Salvando…"; pendente = gravar; clearTimeout(espera); espera = setTimeout(() => gravarPendente(), 1000); });
    notas.addEventListener("blur", () => gravarPendente());
    const b1 = bloco("Anotações da reunião", [notas, situacao]);

    const acoes = c.feito ? el("p", { class: "muted", text: "Onboarding feito: o cliente já está em Clientes." }) : el("div", { class: "onb-acoes" }, [botao("✓ Onboarding feito", "btn-primario", async () => {
      if (!(await confirmar("Marcar o onboarding de " + c.nome + " como feito? A ficha do cliente é preenchida com as anotações, são criadas as tarefas do início, o cliente entra nas esteiras e aparece em Clientes.", "Feito"))) return;
      try {
        pendente = null; await gravar();
        if (notas.value !== salvo) return;
        const r = await concluirFeito(id, c.nome);
        if (!r) return;
        toast("Onboarding feito: " + r.criadas.length + " tarefa(s) criada(s)" + (r.ficha ? " e " + r.ficha + " campo(s) da ficha preenchido(s)." : "."));
        location.href = "/onboarding";
      } catch (e) { toast(e.message, true); }
    })]);

    mostrar([
      el("div", { class: "gaveta-topo" }, [el("h2", { text: c.nome }), botao("Fechar", "btn-contorno btn-mini", fechar)]),
      responsavel(c),
      el("p", { class: "muted", text: [(opcoes.gestores || []).length ? "" : c.gestor, c.entregavel, c.orcamento ? "Orçamento: " + c.orcamento : ""].filter(Boolean).join(" · ") }),
      b1, acoes,
    ]);
  }

  raiz.addEventListener("click", (ev) => {
    const b = ev.target.closest("[data-onb]");
    if (!b) return;
    if (b.dataset.onb === "novo") return novo();
    if (b.dataset.onb === "webhook") return webhook();
    const card = b.closest(".onb-card");
    const pontos = b.closest(".onb-pontos");
    if (pontos) pontos.open = false;
    if (b.dataset.onb === "editar") return editar(card);
    if (b.dataset.onb === "excluir") return excluir(card);
    if (b.dataset.onb === "voltar") return voltar(card);
    if (b.dataset.onb === "abrir") return abrir(card.dataset.id);
    if (b.dataset.onb === "feito") feito(card); else agendar(card);
  });
  // fecha o menu ⋮ ao clicar fora dele
  document.addEventListener("click", (ev) => { raiz.querySelectorAll(".onb-pontos[open]").forEach((d) => { if (!d.contains(ev.target)) d.open = false; }); });
  if (Number(raiz.dataset.abrir) > 0) {
    if (new URLSearchParams(location.search).get("reaproveitado")) toast("Esse cliente já existia na Rotina: usei o mesmo cadastro.");
    abrir(raiz.dataset.abrir);
  }

  // arrastar: para Agendado pede a data; para Feito marca como feito; de volta para Agendar tira a data
  let arrastando = null;
  raiz.addEventListener("dragstart", (ev) => { const c = ev.target.closest(".onb-card"); if (c && c.draggable) { arrastando = c; ev.dataTransfer.setData("text/plain", c.dataset.id); } });
  raiz.addEventListener("dragend", () => { arrastando = null; raiz.querySelectorAll(".is-alvo").forEach((n) => n.classList.remove("is-alvo")); });
  raiz.addEventListener("dragover", (ev) => { const col = ev.target.closest(".esteira-coluna"); if (col && arrastando) { ev.preventDefault(); raiz.querySelectorAll(".is-alvo").forEach((n) => n !== col && n.classList.remove("is-alvo")); col.classList.add("is-alvo"); } });
  raiz.addEventListener("drop", async (ev) => {
    const col = ev.target.closest(".esteira-coluna");
    if (!col || !arrastando || col.dataset.coluna === arrastando.dataset.coluna) return;
    ev.preventDefault();
    const card = arrastando;
    if (col.dataset.coluna === "feito") return feito(card);
    if (col.dataset.coluna === "agendado") { col.querySelector(".kanban-cartoes").prepend(card); return agendar(card); }
    try { await chamar("POST", "/api/onboarding/" + card.dataset.id + "/agendar", { data: "" }); location.reload(); } catch (e) { toast(e.message, true); }
  });
})();
