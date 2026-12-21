// Perfil da Empresa no Google (15/12/2026) e Perfil do Instagram (21/12/2026, mesma tela): quadro por coluna, prazo colorido, a proposta do escritório item a item (Copiar + caixinha
// de feito), pendências com resposta no cartão e os botões do gestor. Dados de GET <data-perfil-api>; ações em POST <data-perfil-api>/{id}/{acao}.
// A <section data-perfil-api> diz a API, onde se aplica (Google/Instagram), o nome da aba e os itens só de leitura (data-sem-marcar).
// Tudo que vem do servidor entra por textContent (el(..., { text })).
(function () {
  "use strict";

  const raiz = document.querySelector("section[data-perfil-api]");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;
  const API = raiz.dataset.perfilApi;
  const ONDE = raiz.dataset.perfilOnde || "Google";
  const NOME = raiz.dataset.perfilNome || "Perfil Google";
  const SEM_MARCAR = (raiz.dataset.semMarcar || "").split(",").filter(Boolean);
  const quadro = raiz.querySelector("[data-quadro]");
  const todos = raiz.querySelector("[data-todos]");
  const admin = raiz.querySelector("[data-admin]");
  const state = { cartoes: [], colunas: [], fora: [], abertos: new Set() };

  // botões por coluna (espelho de PerfilEsteira::ACOES): [ação, rótulo, pergunta se pede texto]
  const NAO = ["nao_fazer", "Não fazer", "Por que não fazer (cliente sem perfil, perfil de terceiro…)?"];
  const BOTOES = {
    na_fila: [NAO],
    falta_acesso: [NAO],
    proposta: [["apliquei", "Apliquei no " + ONDE], NAO],
    aplicando: [["conferi", "Conferi"], NAO],
    otimizado: [],
    nao_fazer: [],
  };

  const dm = (d) => (d ? d.slice(8, 10) + "/" + d.slice(5, 7) : "");

  async function carregar() {
    try {
      const r = await chamar("GET", API + (todos.checked ? "?todos=1" : ""), undefined, { silencioso: true });
      state.cartoes = r.cartoes;
      state.colunas = r.colunas;
      state.fora = r.fora || [];
      desenhar();
    } catch (e) { toast(e.message, true); quadro.replaceChildren(el("p", { class: "muted", text: "Não foi possível carregar os perfis." })); }
  }

  function prazo(c) {
    if (!c.cor) return c.coluna === "otimizado" ? el("span", { class: "sites-prazo is-verde", text: "Otimizado" }) : null;
    const d = c.dias_restantes;
    const txt = c.cor === "pausado" ? "Pausado · prazo " + dm(c.prazo_atual)
      : d < 0 ? "Atrasado " + -d + (d === -1 ? " dia" : " dias") + " · " + dm(c.prazo_atual)
      : d === 0 ? "Vence hoje" : "Faltam " + d + (d === 1 ? " dia" : " dias") + " · " + dm(c.prazo_atual);
    return el("span", { class: "sites-prazo is-" + c.cor, text: txt });
  }

  function copiar(botao, texto, area) {
    const voltar = () => setTimeout(() => { botao.textContent = "Copiar"; }, 2000);
    const falhou = () => {
      const sel = window.getSelection();
      if (sel) { const r = document.createRange(); r.selectNodeContents(area); sel.removeAllRanges(); sel.addRange(r); }
      botao.textContent = "Selecione e copie";
      voltar();
    };
    try {
      if (!navigator.clipboard || !navigator.clipboard.writeText) return falhou();
      Promise.resolve(navigator.clipboard.writeText(texto)).then(() => { botao.textContent = "Copiado ✓"; voltar(); }, falhou);
    } catch (e) { falhou(); }
  }

  async function post(c, acao, corpo, aviso) {
    try {
      await chamar("POST", API + "/" + c.id + "/" + acao, corpo);
      if (aviso) toast(aviso);
      carregar();
    } catch (e) { toast(e.message, true); carregar(); }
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
    post(c, acao, { texto }, rotulo + " · " + c.cliente_nome);
  }

  function item(c, i) {
    const area = el("p", { class: "google-item-texto", text: i.texto });
    const b = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", text: "Copiar" });
    b.addEventListener("click", () => copiar(b, i.texto, area));
    if (SEM_MARCAR.includes(i.id)) { // só leitura (ex.: "Como está hoje" do Instagram): sem caixinha de feito
      return el("li", { class: "google-item is-leitura", "data-item": i.id }, [
        el("div", { class: "google-item-topo" }, [el("span", { class: "google-item-titulo", text: i.titulo }), b]),
        el("span", { class: "google-modo", text: "só leitura: como o perfil estava antes" }),
        area,
      ]);
    }
    const marca = el("input", { type: "checkbox", "aria-label": "Feito: " + i.titulo });
    marca.checked = !!i.feito;
    marca.disabled = !["proposta", "aplicando"].includes(c.coluna);
    marca.addEventListener("change", () => post(c, "marcar_item", { alvo: i.id }));
    return el("li", { class: "google-item" + (i.feito ? " is-feito" : ""), "data-item": i.id }, [
      el("div", { class: "google-item-topo" }, [el("label", {}, [marca, el("span", { text: i.titulo })]), b]),
      i.modo === "manual" && raiz.dataset.perfilModo ? el("span", { class: "google-modo", text: "✋ só manual: faça direto no " + ONDE }) : null,
      area,
    ]);
  }

  function cartao(c) {
    const x = c.extra || {};
    const itens = x.proposta || [];
    const marcaveis = itens.filter((i) => !SEM_MARCAR.includes(i.id));
    const feitos = marcaveis.filter((i) => i.feito).length;

    const pend = (x.pendencias || []).map((p) => {
      const li = el("li", { class: "sites-pendencia" }, [el("strong", { text: p.texto }), el("span", { class: "muted", text: " · " + (p.quem === "guilherme" ? "Guilherme" : "gestor") })]);
      if (p.resposta) {
        li.append(el("p", { class: "sites-resposta", text: "Sua resposta: " + p.resposta }));
      } else {
        const campo = el("textarea", { rows: "2", placeholder: "Responda aqui", "aria-label": "Resposta para: " + p.texto });
        const b = el("button", { class: "btn btn-contorno btn-pequeno", type: "button", text: "Responder" });
        b.addEventListener("click", () => {
          const texto = campo.value.trim();
          if (!texto) { toast("Escreva a resposta.", true); campo.focus(); return; }
          post(c, "responder_pendencia", { texto, alvo: p.id }, "Resposta enviada ao escritório.");
        });
        li.append(el("div", { class: "sites-texto" }, [campo, b]));
      }
      return li;
    });

    const acoes = el("div", { class: "sites-acoes" });
    (BOTOES[c.coluna] || []).forEach(([acao, rotulo, pergunta]) => {
      const b = el("button", { class: "btn btn-pequeno " + (acao === "nao_fazer" ? "btn-contorno" : "btn-primario"), type: "button", text: rotulo });
      b.addEventListener("click", () => agir(c, acao, rotulo, pergunta, acoes));
      acoes.append(b);
    });

    const proposta = el("details", { class: "sites-linha google-proposta" }, [
      el("summary", { text: "Otimização · " + feitos + " de " + marcaveis.length + " feitos" }),
      el("ul", { class: "google-itens", "aria-label": "Itens da otimização" }, itens.map((i) => item(c, i))),
    ]);
    const chave = "p" + c.id;
    if (state.abertos.has(chave) || (c.coluna === "proposta" && !state.abertos.has("f" + chave))) proposta.open = true;
    proposta.addEventListener("toggle", () => {
      if (proposta.open) { state.abertos.add(chave); state.abertos.delete("f" + chave); } else { state.abertos.delete(chave); state.abertos.add("f" + chave); }
    });

    const linha = el("details", { class: "sites-linha" }, [el("summary", { text: "Linha do tempo" }),
      el("ol", {}, (x.linha || []).slice().reverse().map((l) => el("li", {}, [el("span", { class: "muted", text: dm(l.t.slice(0, 10)) + " " + l.t.slice(11, 16) + " · " + l.quem + " " }), el("span", { text: l.texto })])))]);
    if (state.abertos.has(c.id)) linha.open = true;
    linha.addEventListener("toggle", () => { linha.open ? state.abertos.add(c.id) : state.abertos.delete(c.id); });

    return el("article", { class: "cliente-card sites-cartao", "data-perfil": c.id }, [
      el("div", { class: "sites-cartao-topo" }, [el("strong", { text: c.cliente_nome }), prazo(c)]),
      el("p", { class: "muted", text: "Gestor: " + (c.gestor_nome || "sem gestor") }),
      itens.length ? proposta : null,
      pend.length ? el("ul", { class: "sites-pendencias", "aria-label": "O que falta" }, pend) : null,
      acoes.childElementCount ? acoes : null,
      (x.linha || []).length ? linha : null,
    ]);
  }

  function desenharAdmin() {
    if (raiz.dataset.papel !== "admin" || !state.fora.length) { admin.hidden = true; return; }
    const sel = el("select", { "aria-label": "Cliente antigo para pôr na esteira" }, [el("option", { value: "", text: "Cliente antigo…" }),
      ...state.fora.map((c) => el("option", { value: String(c.id), text: c.nome }))]);
    const b = el("button", { type: "button", class: "btn btn-contorno btn-pequeno", "data-por-na-esteira": "1", text: "Pôr na esteira" });
    b.addEventListener("click", async () => {
      if (!sel.value) { toast("Escolha o cliente.", true); return; }
      try {
        await chamar("POST", API + "/por_na_esteira", { cliente_id: Number(sel.value) });
        toast("Cliente na fila do " + NOME + ".");
        carregar();
      } catch (e) { toast(e.message, true); }
    });
    admin.replaceChildren(el("span", { class: "muted", text: "Só clientes novos entram sozinhos." }), sel, b);
    admin.hidden = false;
  }

  function desenhar() {
    desenharAdmin();
    const mostrar = state.colunas.filter((col) => col.id !== "nao_fazer" || todos.checked);
    quadro.style.gridTemplateColumns = "repeat(" + mostrar.length + ", minmax(260px, 1fr))";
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
  setInterval(() => { if (!document.hidden && !quadro.querySelector("textarea:focus")) carregar(); }, 60000);
})();
