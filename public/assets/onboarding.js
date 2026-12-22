// Aba Onboarding (pedido do dono 02/12/2026): Agendar Onboarding -> Agendado -> Feito.
(function () {
  "use strict";

  const raiz = document.getElementById("onboarding");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  raiz.querySelectorAll("[data-col-cor]").forEach((c) => c.style.setProperty("--col", c.dataset.colCor));

  async function feito(card) {
    if (!(await confirmar("Marcar o onboarding de " + card.dataset.nome + " como feito? Serão criadas as tarefas do início para o gestor e o cliente entra nas esteiras do entregável.", "Feito"))) return;
    try { const r = await chamar("POST", "/api/onboarding/" + card.dataset.id + "/feito", {}); toast("Onboarding feito: " + r.criadas.length + " tarefa(s) criada(s)."); location.reload(); }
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

  // ---- cartão de onboarding (16/12/2026): anotações da reunião, o que o escritório entendeu, o que falta e a boas-vindas
  const opcoes = JSON.parse((document.getElementById("onbOpcoes") || {}).textContent || "{}");
  const ui = { gaveta: document.getElementById("gaveta"), fundo: document.getElementById("gavetaFundo") };
  // dados da ficha que o escritório tira das anotações (22/12/2026): vão para a ficha do cliente no "Feito"
  const CAMPOS_FICHA = [["empresa", "Nome da empresa"], ["contato_nome", "Nome do contato"], ["contato_telefone", "Telefone"], ["contato_email", "E-mail"], ["cnpj", "CNPJ / CPF"],
    ["cidade", "Cidade"], ["estado", "Estado (sigla)"], ["endereco", "Endereço"], ["site", "Site"], ["dominio", "Domínio"], ["whatsapp_comercial", "WhatsApp comercial"],
    ["meta_conta_id", "Conta de anúncios Meta (ID)"], ["google_ads_id", "Conta Google Ads (ID)"], ["cores", "Cores da marca"], ["logo", "Logo (link)"], ["plataformas", "Plataformas"]];
  const CAMPOS = [["oferta", "Oferta e preço"], ["servicos", "Serviços"], ["publico", "Público"], ["diferenciais", "Diferenciais"], ["regiao", "Região atendida"],
    ["horario", "Horário de atendimento"], ["tom", "Tom de voz"], ["concorrentes", "Concorrentes"], ["objetivo", "Objetivo das campanhas"]];
  const CURTOS = [["drive", "Pasta no Drive (link)"], ["instagram", "Instagram"], ["whatsapp_comercial", "WhatsApp comercial"], ["dominio", "Site (domínio)"],
    ["meta_conta_id", "Conta de anúncios Meta (ID)"], ["google_ads_id", "Conta Google Ads (ID)"]];

  function fechar() { ui.gaveta.hidden = true; ui.fundo.hidden = true; ui.gaveta.replaceChildren(); history.replaceState(null, "", "/onboarding"); }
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
    const salvar = async (dados, aviso) => {
      try { await chamar("POST", "/api/onboarding/" + id + "/salvar", dados); toast(aviso); abrir(id); } catch (e) { toast(e.message, true); }
    };

    // bloco 1: anotações e campos curtos
    const notas = el("textarea", { rows: "12", placeholder: "Cole aqui as anotações ou a transcrição da reunião (Meet). O escritório lê e devolve o que entendeu.", value: c.notas });
    const curtos = CURTOS.map(([k, rot]) => [k, el("input", { type: "text", maxlength: "300", value: c[k] || "", "aria-label": rot }), rot]);
    const b1 = bloco("1. Anotações da reunião", [notas, el("div", { class: "grade-props" }, curtos.map(([, inp, rot]) => el("label", {}, [el("span", { text: rot }), inp]))),
      el("div", { class: "onb-acoes" }, [botao("Salvar anotações", "btn-primario", () => {
        const d = { notas: notas.value };
        curtos.forEach(([k, inp]) => { d[k] = inp.value; });
        salvar(d, "Salvo. O escritório lê em até ~10 minutos.");
      })])]);

    // bloco 2: o que o escritório entendeu
    const leitura = c.leitura;
    const aviso = !c.notas ? el("p", { class: "muted", text: "Cole as anotações da reunião e salve: o escritório lê em até ~10 minutos." })
      : c.lendo ? el("p", { class: "onb-lendo", text: "⏳ O escritório está lendo as anotações (até ~10 min)." }) : null;
    const editaveis = leitura ? [...CAMPOS, ...CAMPOS_FICHA].map(([k, rot]) => [k, el("textarea", { rows: CAMPOS_FICHA.some(([f]) => f === k) ? "1" : "2", value: (leitura.campos || {})[k] || "", "aria-label": rot }), rot]) : [];
    const rotulo = ([k, inp, rot]) => el("label", {}, [el("span", {}, [rot, (c.corrigidos || []).includes(k) ? el("span", { class: "esteira-selo is-link", text: " corrigido" }) : null]), inp]);
    const b2 = bloco("2. O que o escritório entendeu", [aviso,
      ...editaveis.slice(0, CAMPOS.length).map(rotulo),
      leitura ? el("h4", { class: "onb-subtitulo", text: "Para a ficha do cliente (preenche no \u201cFeito\u201d, só o que estiver vazio)" }) : null,
      leitura ? el("div", { class: "onb-ficha-grade" }, editaveis.slice(CAMPOS.length).map(rotulo)) : null,
      leitura ? el("div", { class: "onb-acoes" }, [botao("Salvar correções", "btn-contorno", () => {
        const campos = {};
        editaveis.forEach(([k, inp]) => { if (inp.value !== ((leitura.campos || {})[k] || "")) campos[k] = inp.value; });
        if (!Object.keys(campos).length) { toast("Nada mudou."); return; }
        salvar({ campos }, "Correções salvas.");
      })]) : null]);

    // bloco 3: o que falta e a boas-vindas
    const faltas = leitura ? (leitura.falta || []).map((f) => {
      const marca = el("input", { type: "checkbox" }); marca.checked = !!f.resolvido; marca.disabled = !!f.resolvido;
      const resp = el("input", { type: "text", maxlength: "1000", value: f.resposta || "", placeholder: "Resposta", disabled: !!f.resolvido });
      return { f, marca, resp, linha: el("div", { class: "onb-falta" + (f.resolvido ? " is-feito" : "") }, [el("label", { class: "check" }, [marca, el("span", { text: f.texto + (f.quem ? " · " + f.quem : "") })]), resp]) };
    }) : [];
    const copiar = botao("Copiar", "btn-contorno btn-mini", async () => {
      try { await navigator.clipboard.writeText(leitura.boas_vindas); toast("Boas-vindas copiada."); } catch (e) { toast("Não deu para copiar: selecione o texto.", true); }
    });
    const b3 = leitura ? bloco("3. O que falta", [
      faltas.length ? el("div", { class: "onb-faltas" }, faltas.map((x) => x.linha)) : el("p", { class: "muted", text: "Nada falta." }),
      faltas.some((x) => !x.f.resolvido) ? el("div", { class: "onb-acoes" }, [botao("Salvar respostas", "btn-contorno", () => {
        const lista = faltas.filter((x) => !x.f.resolvido && (x.marca.checked || x.resp.value.trim())).map((x) => ({ texto: x.f.texto, resposta: x.resp.value }));
        if (!lista.length) { toast("Marque ou responda um item.", true); return; }
        salvar({ falta_resolver: lista }, "Respostas salvas.");
      })]) : null,
      leitura.boas_vindas ? el("div", { class: "onb-boas" }, [el("div", { class: "gaveta-topo" }, [el("strong", { text: "Boas-vindas (a equipe manda no grupo do cliente)" }), copiar]), el("pre", { class: "onb-texto", text: leitura.boas_vindas })]) : null,
    ]) : null;

    const acoes = c.feito ? el("p", { class: "muted", text: "Onboarding feito: o cliente já está em Clientes." }) : el("div", { class: "onb-acoes" }, [botao("✓ Onboarding feito", "btn-primario", async () => {
      const msg = !c.leitura && c.notas ? "O escritório ainda não leu as anotações. Marcar assim mesmo?" : "Marcar o onboarding de " + c.nome + " como feito? Serão criadas as tarefas do início, a ficha do cliente é preenchida com as anotações, o cliente entra nas esteiras e aparece em Clientes.";
      if (!(await confirmar(msg, "Feito"))) return;
      try { const r = await chamar("POST", "/api/onboarding/" + id + "/feito", {}); toast("Onboarding feito: " + r.criadas.length + " tarefa(s) criada(s)."); location.href = "/onboarding"; } catch (e) { toast(e.message, true); }
    })]);

    mostrar([
      el("div", { class: "gaveta-topo" }, [el("h2", { text: c.nome }), botao("Fechar", "btn-contorno btn-mini", fechar)]),
      responsavel(c),
      el("p", { class: "muted", text: [(opcoes.gestores || []).length ? "" : c.gestor, c.entregavel, c.orcamento ? "Orçamento: " + c.orcamento : ""].filter(Boolean).join(" · ") }),
      b1, b2, b3, acoes,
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
