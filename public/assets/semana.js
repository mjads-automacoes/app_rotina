// Minha semana (11/12/2026): o gestor monta a carteira de clientes por dia (segunda a sexta). Dados de GET /api/semana;
// as ações (+ Adicionar, Trocar, Tirar, Cliente saiu) vão para POST /api/semana/<ação>. Só entra cliente já cadastrado
// na aba Clientes. Tudo que vem do servidor entra por textContent (el(..., { text })).
(function () {
  "use strict";

  const raiz = document.getElementById("semana");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const ui = { resumo: $("semanaResumo"), gestor: $("semanaGestor"), erro: $("semanaErro"), semDia: $("semanaSemDia"), grade: $("semanaGrade") };
  const state = { dados: null, gestor: raiz.dataset.gestor || "" };

  const DIAS = ["segunda", "terca", "quarta", "quinta", "sexta"];
  const NOME = { segunda: "Segunda", terca: "Terça", quarta: "Quarta", quinta: "Quinta", sexta: "Sexta" };
  const CURTO = { segunda: "SEG", terca: "TER", quarta: "QUA", quinta: "QUI", sexta: "SEX" };
  const TURNO = { manha: "Manhã", tarde: "Tarde" };
  const VIRA_ATIVO = { novo: "Novo", inativo: "Inativo" };
  const AJUDA = "Não achou? Cadastre o cliente na aba Clientes primeiro.";
  const NOTA_TURNO = "O turno vale para todos os dias deste cliente.";

  const comGestor = (url) => url + (state.gestor ? (url.includes("?") ? "&" : "?") + "gestor=" + encodeURIComponent(state.gestor) : "");
  const na = (dia) => "na " + NOME[dia];

  // ---------- janela (mesmo visual do pop-up de confirmação) ----------
  function janela(titulo, corpo, rotuloOk, aoConfirmar) {
    const erro = el("p", { class: "semana-janela-erro", role: "alert", hidden: true });
    const ok = el("button", { class: "btn btn-primario", type: "button", "data-janela-ok": "", text: rotuloOk });
    const nao = el("button", { class: "btn btn-contorno", type: "button", text: "Cancelar" });
    const caixa = el("div", { class: "confirmar-caixa semana-janela", role: "dialog", "aria-modal": "true", "aria-label": titulo }, [
      el("h2", { class: "semana-janela-titulo", text: titulo }),
      ...corpo,
      erro,
      el("div", { class: "confirmar-botoes" }, [nao, ok]),
    ]);
    const fundo = el("div", { class: "confirmar-fundo" }, [caixa]);
    const fechar = () => { fundo.remove(); document.removeEventListener("keydown", tecla, true); };
    const tecla = (ev) => { if (ev.key === "Escape") { ev.preventDefault(); ev.stopPropagation(); fechar(); } };
    const mostrarErro = (msg) => { erro.textContent = msg; erro.hidden = !msg; };
    ok.addEventListener("click", async () => {
      mostrarErro("");
      ok.disabled = true;
      try {
        if (await aoConfirmar(mostrarErro) !== false) fechar();
      } finally {
        ok.disabled = false;
      }
    });
    nao.addEventListener("click", fechar);
    fundo.addEventListener("click", (ev) => { if (ev.target === fundo) fechar(); });
    document.addEventListener("keydown", tecla, true);
    document.body.append(fundo);
    return { ok, fechar, mostrarErro };
  }

  function escolhaTurno(nome, atual) {
    const opcao = (v) => el("label", { class: "semana-turno-opcao" }, [
      el("input", { type: "radio", name: nome, value: v, checked: v === atual }),
      el("span", { text: TURNO[v] }),
    ]);
    return el("fieldset", { class: "semana-turno" }, [
      el("legend", { text: "Turno" }),
      el("div", { class: "semana-turno-opcoes" }, [opcao("manha"), opcao("tarde")]),
      el("p", { class: "semana-nota muted", text: NOTA_TURNO }),
    ]);
  }
  const turnoEscolhido = (caixa, nome) => (caixa.querySelector("input[name=" + nome + "]:checked") || {}).value || "";

  // ---------- ações ----------
  function erroNoCartao(id, dia, msg) {
    document.querySelectorAll('.semana-card[data-cliente="' + id + '"]').forEach((c) => {
      if (dia && c.dataset.dia !== dia) return;
      const p = c.querySelector(".semana-card-erro");
      if (p) { p.textContent = msg; p.hidden = !msg; }
    });
  }

  async function adicionar(dia) {
    let lista;
    try {
      lista = (await chamar("GET", comGestor("/api/semana/candidatos?dia=" + encodeURIComponent(dia)))).clientes;
    } catch (e) {
      toast(e.message, true);
      return;
    }
    let escolhido = null;
    const busca = el("input", { type: "search", class: "semana-busca", id: "semanaBusca", placeholder: "Buscar cliente", "aria-label": "Buscar cliente", autocomplete: "off" });
    const opcoes = el("div", { class: "semana-opcoes", role: "listbox", "aria-label": "Clientes" });
    const vazio = el("p", { class: "semana-vazio muted", text: lista.length ? "Nenhum cliente com esse nome." : "Nenhum cliente seu para pôr neste dia.", hidden: lista.length > 0 });
    const aviso = el("p", { class: "semana-aviso", hidden: true });
    const turno = el("div", { class: "semana-turno-lugar" });
    const ajuda = el("p", { class: "semana-ajuda muted" }, ["Não achou? Cadastre o cliente na ", el("a", { href: "/clientes", text: "aba Clientes" }), " primeiro."]);
    const botoes = lista.map((c) => {
      const b = el("button", { class: "semana-opcao", type: "button", role: "option", "aria-selected": "false", "data-cliente": String(c.id), "data-busca": (c.nome + " " + c.empresa).toLowerCase() }, [
        el("span", { class: "semana-opcao-nome", text: c.nome }),
        c.empresa ? el("span", { class: "semana-opcao-empresa muted", text: c.empresa }) : null,
        VIRA_ATIVO[c.status] ? el("span", { class: "selo", text: VIRA_ATIVO[c.status] }) : null,
      ]);
      b.addEventListener("click", () => {
        escolhido = c;
        botoes.forEach((x) => { x.classList.toggle("is-escolhida", x === b); x.setAttribute("aria-selected", x === b ? "true" : "false"); });
        aviso.textContent = VIRA_ATIVO[c.status] ? c.nome + " está como " + VIRA_ATIVO[c.status] + " e vai virar Ativo ao entrar na semana." : "";
        aviso.hidden = !VIRA_ATIVO[c.status];
        turno.replaceChildren(escolhaTurno("turnoAdicionar", c.turno === "tarde" ? "tarde" : "manha"));
        j.ok.disabled = false;
      });
      return b;
    });
    opcoes.append(...botoes);
    busca.addEventListener("input", () => {
      const q = busca.value.trim().toLowerCase();
      let algum = false;
      botoes.forEach((b) => { const v = !q || b.dataset.busca.includes(q); b.hidden = !v; algum = algum || v; });
      vazio.hidden = lista.length > 0 && algum;
    });
    const j = janela("Adicionar " + na(dia), [busca, opcoes, vazio, ajuda, aviso, turno], "Adicionar", async (mostrarErro) => {
      if (!escolhido) { mostrarErro("Escolha um cliente."); return false; }
      try {
        await chamar("POST", "/api/semana/adicionar", { cliente_id: escolhido.id, dia, turno: turnoEscolhido(turno, "turnoAdicionar") });
      } catch (e) {
        mostrarErro(e.message);
        return false;
      }
      toast(escolhido.nome + " entrou " + na(dia) + ".");
      carregar();
      return true;
    });
    j.ok.disabled = true;
    busca.focus();
  }

  function trocar(c, dia) {
    // "Mesmo dia" (primeira opção) troca só o turno; os outros são os dias que o cliente ainda não tem
    const livres = DIAS.filter((d) => !c.dias.includes(d));
    const opcoes = [el("option", { value: dia, text: "Mesmo dia (" + NOME[dia] + "), só o turno" }), ...livres.map((d) => el("option", { value: d, text: NOME[d] }))];
    const sel = el("select", { class: "semana-para", name: "para_dia", "aria-label": "Novo dia" }, opcoes);
    if (livres.length) sel.value = livres[0];
    const turno = escolhaTurno("turnoTrocar", c.turno === "tarde" ? "tarde" : "manha");
    janela("Trocar " + c.nome + " de " + NOME[dia], [el("label", { class: "semana-rotulo", text: "Passar para" }), sel, turno], "Trocar", async (mostrarErro) => {
      const para = sel.value;
      const t = turnoEscolhido(turno, "turnoTrocar");
      try {
        if (para === dia) await chamar("POST", "/api/semana/turno", { cliente_id: c.id, turno: t });
        else await chamar("POST", "/api/semana/trocar", { cliente_id: c.id, de_dia: dia, para_dia: para, turno: t });
      } catch (e) {
        mostrarErro(e.message);
        erroNoCartao(c.id, dia, e.message);
        return false;
      }
      toast(para === dia ? c.nome + " passou para a " + TURNO[t].toLowerCase() + " (todos os dias)." : c.nome + " passou " + na(para) + ".");
      carregar();
      return true;
    });
    sel.focus();
  }

  async function tirar(c, dia) {
    if (!(await confirmar("Tirar " + c.nome + " da " + NOME[dia] + "? O cliente continua cadastrado.", "Tirar"))) return;
    try {
      await chamar("POST", "/api/semana/tirar", { cliente_id: c.id, dia });
    } catch (e) {
      erroNoCartao(c.id, dia, e.message);
      return;
    }
    toast(c.nome + " saiu da " + NOME[dia] + ".");
    carregar();
  }

  function saiu(c, dia) {
    const motivo = el("textarea", { class: "semana-motivo", name: "motivo", id: "semanaMotivo", maxlength: "200", rows: "3", placeholder: "Ex.: encerrou o contrato" });
    janela("Cliente saiu: " + c.nome, [
      el("p", { class: "semana-nota muted", text: "O cliente passa para Inativo e sai de todos os dias. Nada é apagado; ele pode voltar pelo + Adicionar." }),
      el("label", { class: "semana-rotulo", for: "semanaMotivo", text: "Motivo (obrigatório, até 200 caracteres)" }),
      motivo,
    ], "Confirmar saída", async (mostrarErro) => {
      const m = motivo.value.trim();
      if (!m) { mostrarErro("Informe o motivo da saída."); return false; }
      try {
        await chamar("POST", "/api/semana/saiu", { cliente_id: c.id, motivo: m });
      } catch (e) {
        mostrarErro(e.message);
        erroNoCartao(c.id, dia, e.message);
        return false;
      }
      toast(c.nome + " saiu da carteira.");
      carregar();
      return true;
    });
    motivo.focus();
  }

  // ---------- tela ----------
  function cartao(c, dia) {
    const acoes = dia
      ? [["trocar", "Trocar"], ["tirar", "Tirar"], ["saiu", "Cliente saiu"]]
      : [["saiu", "Cliente saiu"]];
    const card = el("article", { class: "semana-card" + (c.pronto ? "" : " falta-id"), "data-cliente": String(c.id), "data-dia": dia || "" }, [
      el("div", { class: "semana-card-topo" }, [
        el("strong", { class: "semana-card-nome", text: c.nome }),
        c.pronto ? el("span", { class: "semana-selo is-pronto", title: "Pronto para análise", "aria-label": "Pronto para análise", text: "✅" }) : null,
      ]),
      c.empresa ? el("p", { class: "semana-card-empresa muted", text: c.empresa }) : null,
      el("p", { class: "semana-card-turno muted", text: TURNO[c.turno] || "Sem turno" }),
      c.pronto ? null : el("p", { class: "semana-selo is-falta" }, [el("span", { text: "⚠️ falta ID da conta · " }), el("a", { href: "/clientes/" + c.id, text: "Editar" })]),
      el("p", { class: "semana-card-erro", role: "alert", hidden: true }),
      el("div", { class: "semana-card-acoes" }, acoes.map(([a, r]) => el("button", { class: "btn btn-pequeno btn-contorno", type: "button", "data-acao": a, text: r }))),
    ]);
    card.addEventListener("click", (ev) => {
      const b = ev.target.closest("button[data-acao]");
      if (!b) return;
      erroNoCartao(c.id, dia, "");
      if (b.dataset.acao === "trocar") trocar(c, dia);
      if (b.dataset.acao === "tirar") tirar(c, dia);
      if (b.dataset.acao === "saiu") saiu(c, dia);
    });
    return card;
  }

  function renderizar() {
    const d = state.dados;
    const ids = new Set();
    DIAS.forEach((dia) => (d.dias[dia] || []).forEach((c) => ids.add(c.id)));
    d.sem_dia.forEach((c) => ids.add(c.id));
    ui.resumo.textContent = d.gestor.nome + " · " + ids.size + (ids.size === 1 ? " cliente" : " clientes") + ". " + NOTA_TURNO;
    ui.semDia.replaceChildren(
      el("h2", { class: "semana-semdia-titulo", text: "Sem dia (" + d.sem_dia.length + ")" }),
      d.sem_dia.length
        ? el("div", { class: "semana-semdia-lista" }, d.sem_dia.map((c) => cartao(c, "")))
        : el("p", { class: "muted", text: "Todos os seus clientes têm dia." }),
    );
    const [a, m, dd] = (d.hoje || "").split("-").map(Number);
    const hoje = a ? DIAS[new Date(Date.UTC(a, m - 1, dd)).getUTCDay() - 1] : "";
    ui.grade.replaceChildren(...DIAS.map((dia) => {
      const lista = d.dias[dia] || [];
      const add = el("button", { class: "btn btn-pequeno btn-contorno semana-add", type: "button", "data-adicionar": dia, text: "+ Adicionar" });
      add.addEventListener("click", () => adicionar(dia));
      return el("section", { class: "cartao semana-coluna" + (dia === hoje ? " is-hoje" : ""), "data-dia": dia, "aria-label": NOME[dia] }, [
        el("header", { class: "semana-coluna-topo" }, [
          el("h2", { class: "semana-coluna-titulo", title: NOME[dia], text: CURTO[dia] }),
          el("span", { class: "semana-coluna-conta muted", text: String(lista.length) }),
        ]),
        el("div", { class: "semana-coluna-lista" }, lista.length ? lista.map((c) => cartao(c, dia)) : [el("p", { class: "semana-coluna-vazia muted", text: "Ninguém neste dia." })]),
        add,
      ]);
    }));
  }

  async function carregar() {
    try {
      state.dados = await chamar("GET", comGestor("/api/semana"));
      ui.erro.hidden = true;
      renderizar();
    } catch (e) {
      ui.erro.textContent = e.message;
      ui.erro.hidden = false;
      ui.grade.replaceChildren();
    }
  }

  // admin: seletor de gestor (mesma fonte da Análise do dia: quem tem a aba Rotina)
  async function montarSeletor() {
    if (!ui.gestor || raiz.dataset.papel !== "admin") return;
    try {
      const meta = await chamar("GET", "/api/meta", undefined, { silencioso: true });
      const atual = state.gestor || raiz.dataset.eu;
      const pessoas = meta.usuarios.filter((u) => u.rotina || String(u.id) === atual);
      ui.gestor.replaceChildren(...pessoas.map((u) => el("option", { value: String(u.id), text: u.nome })));
      ui.gestor.value = atual;
      ui.gestor.hidden = false;
      ui.gestor.addEventListener("change", () => {
        state.gestor = ui.gestor.value;
        const url = new URL(location.href);
        url.searchParams.set("gestor", state.gestor);
        history.replaceState(null, "", url.pathname + url.search);
        carregar();
      });
    } catch (e) { /* sem o seletor, a tela continua com a semana do próprio admin */ }
  }

  carregar();
  montarSeletor();
})();
