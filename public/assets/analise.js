// Análise do dia (escritório, 04/12/2026): o escritório publica a análise de cada cliente do dia pelo MCP; aqui o gestor
// vê, decide as sugestões pelos botões e confirma o orçamento. Dados de GET /api/analise. Tudo que vem do servidor entra
// por textContent (el(..., { text })). Campo de "dados" que não veio só esconde a linha. Chaves lidas: CONTEXTO, seção 14.
(function () {
  "use strict";

  const raiz = document.getElementById("analise");
  if (!raiz) return;
  const { el, toast, chamar } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const ui = { titulo: $("analiseTitulo"), resumo: $("analiseResumo"), atualizado: $("analiseAtualizado"), gestor: $("analiseGestor"), lista: $("analiseLista") };
  const state = { dados: null, gestor: raiz.dataset.gestor || "" };

  const NIVEL = { vermelho: ["🔴", "Vermelho"], amarelo: ["🟡", "Amarelo"], verde: ["🟢", "Verde"], cinza: ["⚪", "Sem nível"] };
  const ICONE = { otm: "🤖", criativo: "🎨", verba: "💰", manual: "✋" };
  const BOTOES = {
    otm: [["aprovar", "Aprovar", "btn-primario"], ["ignorar", "Ignorar", "btn-contorno"]],
    criativo: [["pedir", "Pedir criativo", "btn-primario"], ["ignorar", "Ignorar", "btn-contorno"]],
    verba: [["feito", "Já fiz", "btn-primario"], ["ignorar", "Ignorar", "btn-contorno"]],
    manual: [["feito", "Já fiz", "btn-primario"], ["ignorar", "Ignorar", "btn-contorno"]],
  };
  const ESTADO = { aprovada: "Aprovada", pedida: "Criativo pedido", feita: "Feita", ignorada: "Ignorada", executada: "Aprovada", falhou: "Aprovada" };
  const ORIGEM = { ficha: "valor da ficha, a confirmar", rotina: "orçamento cadastrado na Rotina", gasto30: "gasto de 30 dias" };
  const CHURN = { cancelar: ["🚨", "Falou em cancelar"], risco: ["⚠️", "Potencial churn"], satisfeito: ["🙂", "Cliente satisfeito"], neutro: ["😐", "Cliente neutro"] };
  const TERMOMETRO = { satisfeito: ["🙂", "Cliente satisfeito"], neutro: ["😐", "Cliente neutro"], risco: ["⚠️", "Cliente em risco"] };
  const QUER = { volume: "quer mais contatos", qualidade: "quer contatos que fecham", custo: "quer pagar menos por contato", outro: "outro pedido" };
  const SEMANA = ["Domingo", "Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado"];

  const obj = (v) => (v && typeof v === "object" && !Array.isArray(v) ? v : {});
  const txt = (v) => (typeof v === "string" && v.trim() !== "" ? v.trim() : "");
  const num = (v) => (typeof v === "number" && isFinite(v) ? v : typeof v === "string" && v.trim() !== "" && isFinite(Number(v)) ? Number(v) : null);
  const reais = (v) => { const n = num(v); return n === null ? "" : "R$ " + n.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  // "2026-12-04T09:12:00-03:00" -> "9h12" (hora da Rotina, como veio do servidor)
  const hora = (iso) => { const m = /T(\d{2}):(\d{2})/.exec(iso || ""); return m ? parseInt(m[1], 10) + "h" + m[2] : ""; };
  const diaDaSemana = (data) => { const [a, m, d] = data.split("-").map(Number); return new Date(Date.UTC(a, m - 1, d)).getUTCDay(); };
  const linha = (classe, texto) => (texto ? el("p", { class: classe, text: texto }) : null);

  // decisão aprovada/pedida sem resposta do escritório há mais de 30 min, no horário dele (seg a sáb, 8h às 21h)
  function aguardando(s) {
    if (!["aprovada", "pedida"].includes(s.estado) || s.tratada_em || !s.decidido_em) return false;
    const agora = state.dados.agora || "";
    const m = /^(\d{4}-\d{2}-\d{2})T(\d{2})/.exec(agora);
    if (!m || Date.parse(agora) - Date.parse(s.decidido_em) <= 30 * 60000) return false;
    const h = parseInt(m[2], 10);
    return diaDaSemana(m[1]) !== 0 && h >= 8 && h < 21;
  }

  // resultado que o escritório marcou: "executada: texto", "falhou: motivo" ou "registrada"
  function resultado(s) {
    if (!s.tratada_em) return null;
    const r = txt(s.resultado);
    const i = r.indexOf(":");
    const tipo = i >= 0 ? r.slice(0, i) : r;
    const resto = i >= 0 ? r.slice(i + 1).trim() : "";
    if (tipo === "falhou" || s.estado === "falhou") return el("p", { class: "analise-resultado is-erro", text: "⚠️ Não deu: " + (resto || "o escritório não conseguiu executar") });
    return el("p", { class: "analise-resultado is-ok", text: "✅ " + (tipo === "registrada" ? "Registrado" : "Feito") + " às " + hora(s.tratada_em) + (resto ? ": " + resto : "") });
  }

  // ---------- sugestões ----------
  function sugestao(a, s) {
    const decidida = s.estado !== "pendente";
    const plano = s.tipo === "verba" && Array.isArray(obj(s.dados).plano) ? s.dados.plano.map(obj).filter((p) => txt(p.nome) && num(p.de) !== null && num(p.para) !== null) : [];
    const botoes = decidida
      ? (!s.tratada_em ? [el("button", { class: "btn btn-contorno btn-pequeno", type: "button", "data-acao": "desfazer", text: "Desfazer" })] : [])
      : (BOTOES[s.tipo] || []).map(([acao, rotulo, classe]) => el("button", { class: "btn btn-pequeno " + classe, type: "button", "data-acao": acao, text: rotulo }));
    const linhaSug = el("div", { class: "analise-sug" + (decidida ? " is-decidida" : ""), "data-sugestao": s.id, "data-sugestao-tipo": s.tipo, "data-estado": s.estado }, [
      el("span", { class: "analise-sug-icone", "aria-hidden": "true", text: ICONE[s.tipo] || "•" }),
      el("div", { class: "analise-sug-corpo" }, [
        el("p", { class: "analise-sug-texto", text: s.texto }),
        plano.length ? el("p", { class: "analise-sug-plano muted", text: plano.map((p) => p.nome + ": " + reais(p.de) + " → " + reais(p.para) + "/dia").join(" · ") }) : null,
        decidida ? el("p", { class: "analise-sug-estado", text: (ESTADO[s.estado] || s.estado) + (s.decidido_por_nome ? " por " + s.decidido_por_nome : "") + (s.decidido_em ? " às " + hora(s.decidido_em) : "") }) : null,
        aguardando(s) ? el("p", { class: "analise-sug-espera", text: "⏳ aguardando o escritório desde " + hora(s.decidido_em) }) : null,
        resultado(s),
      ]),
      botoes.length ? el("div", { class: "analise-sug-acoes" }, botoes) : null,
    ]);
    linhaSug.addEventListener("click", (ev) => {
      const b = ev.target.closest("button[data-acao]");
      if (b) decidir(a, s, b.dataset.acao, linhaSug, b);
    });
    return linhaSug;
  }

  async function decidir(a, s, acao, linhaSug, botao) {
    linhaSug.querySelectorAll("button").forEach((b) => { b.disabled = true; });
    try {
      const r = await chamar("POST", "/api/analise/sugestoes/" + s.id + "/" + acao, {});
      const i = a.sugestoes.indexOf(s);
      if (i >= 0) a.sugestoes[i] = r.sugestao;
      if (acao === "pedir") {
        // o pedido segue a fila normal da Rotina: abre o formulário do agente de criativos já com cliente, tipo e o ângulo
        const angulo = txt(obj(s.dados).angulo) || s.texto;
        window.location.href = "/agentes/novo?agente=criativos&cliente=" + encodeURIComponent(a.cliente_id) + "&tipo=imagem&recado=" + encodeURIComponent(angulo);
        return;
      }
      linhaSug.replaceWith(sugestao(a, r.sugestao));
    } catch (e) {
      toast(e.message, true);
      if (botao.isConnected) linhaSug.querySelectorAll("button").forEach((b) => { b.disabled = false; });
    }
  }

  // ---------- orçamento ----------
  // número digitado ("1.234,56", "800", "12.5") -> número; vazio -> ""
  function lerNumero(v) {
    const t = String(v || "").trim().replace(/^R\$\s*/i, "");
    if (t === "") return "";
    const n = Number(t.includes(",") ? t.replace(/\./g, "").replace(",", ".") : t);
    return isFinite(n) ? n : NaN;
  }

  function orcamento(a, o) {
    const conf = obj(state.dados.orcamentos)[a.cliente_id];
    if (conf) {
      return el("div", { class: "analise-orc analise-orc-enviado" }, [
        el("p", { text: "✅ Orçamento confirmado" + (txt(obj(conf.confirmado_por).nome) ? " por " + conf.confirmado_por.nome : "") + (conf.confirmado_em ? " às " + hora(conf.confirmado_em) : "") + ": " + reais(conf.mensal) + "/mês." }),
        el("p", { class: "muted", text: "O escritório grava na ficha; a análise de amanhã já usa esse valor." }),
      ]);
    }
    const sug = obj(o.sugestao);
    const id = "orc" + a.cliente_id;
    const campo = (nome, rotulo, valor) => el("label", { class: "analise-orc-campo", for: id + nome }, [el("span", { text: rotulo }), el("input", { type: "text", id: id + nome, name: nome, inputmode: "decimal", autocomplete: "off", value: valor })]);
    const unidade = el("select", { id: id + "unidade", name: "unidade" }, [["mes", "mês"], ["semana", "semana"], ["dia", "dia"]].map(([v, r]) => el("option", { value: v, text: r })));
    const confirmar = el("button", { class: "btn btn-primario btn-pequeno", type: "submit", text: "Confirmar" });
    const form = el("form", { class: "analise-orc", novalidate: "" }, [
      num(sug.valor) !== null ? el("p", { class: "analise-orc-sugestao", text: "Sugestão: " + reais(sug.valor) + "/mês" + (ORIGEM[sug.origem] ? " (" + ORIGEM[sug.origem] + ")" : "") }) : null,
      el("div", { class: "analise-orc-linha" }, [
        campo("valor", "Orçamento R$", num(sug.valor) !== null ? String(sug.valor) : ""),
        el("label", { class: "analise-orc-campo", for: id + "unidade" }, [el("span", { text: "por" }), unidade]),
        campo("meta", "Meta R$", ""),
        campo("google", "Google R$", ""),
      ]),
      el("div", { class: "analise-orc-linha" }, [campo("meta_custo", "Meta de custo por resultado R$", ""), confirmar]),
    ]);
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      const f = (nome) => lerNumero(form.querySelector("[name=" + nome + "]").value);
      const corpo = { valor: f("valor"), unidade: unidade.value, meta: f("meta"), google: f("google"), meta_custo: f("meta_custo") };
      if (Object.values(corpo).some((v) => Number.isNaN(v))) return toast("Use só números nos valores (ex.: 800 ou 1.234,56).", true);
      if (corpo.valor === "" || corpo.valor <= 0) return toast("Informe o orçamento.", true);
      if (corpo.meta !== "" && corpo.google !== "" && Math.abs(corpo.meta + corpo.google - corpo.valor) > 0.01) return toast("Meta + Google precisa somar o valor total.", true);
      confirmar.disabled = true;
      try {
        await chamar("POST", "/api/analise/orcamento/" + a.cliente_id, corpo);
        toast("Orçamento confirmado. O escritório grava na ficha.");
        await carregar();
      } catch (e) {
        toast(e.message, true);
        confirmar.disabled = false;
      }
    });
    return form;
  }

  // ---------- relação com o cliente (dados.relacao) ----------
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

  function relacaoBloco(r) {
    const strs = (x) => (Array.isArray(x) ? x.map(txt).filter(Boolean) : []);
    const lista = (titulo, itens) => (itens.length ? el("div", { class: "analise-relacao-secao" }, [el("h4", { text: titulo }), el("ul", {}, itens.map((i) => el("li", { text: i })))]) : null);
    const mensagem = txt(r.mensagem);
    const area = el("div", { class: "analise-mensagem", text: mensagem });
    const botao = el("button", { type: "button", class: "btn", text: "Copiar" });
    botao.addEventListener("click", () => copiar(botao, mensagem, area));
    return el("section", { class: "analise-relacao" }, [
      el("h3", { text: "💬 Relação com o cliente" }),
      linha("analise-como", txt(r.como)),
      lista("Em aberto no grupo", strs(r.emAberto)),
      lista("Tratar hoje", strs(r.tratar)),
      mensagem ? el("div", { class: "analise-relacao-secao" }, [el("h4", { text: "Mensagem sugerida (você revisa e manda no grupo)" }), area, botao]) : null,
      lista("Plano de retenção", strs(r.plano)),
      txt(r.oportunidade) ? el("p", { class: "analise-oportunidade", text: "🚀 Oportunidade: " + txt(r.oportunidade) }) : null,
    ]);
  }

  // ---------- cartão do cliente ----------
  function cartao(a) {
    const d = obj(a.dados);
    const o = obj(d.orcamento);
    const v = obj(d.verba);
    const m = obj(d.meta);
    const l = obj(d.linhas);
    const semConfirmar = o.estado === "pendente" || o.estado === "sugerido";
    const [bola, nomeNivel] = NIVEL[a.nivel] || NIVEL.cinza;
    // o que o cliente sinalizou no grupo (dados.cliente, opcional): termômetro ao lado do nível + a 1ª evidência
    const c = obj(d.cliente);
    const rel = d.relacao && typeof d.relacao === "object" && !Array.isArray(d.relacao) && CHURN[d.relacao.churn] ? d.relacao : null;
    const churn = rel ? CHURN[rel.churn] : null;
    const termo = rel ? null : TERMOMETRO[c.termometro];
    const ev1 = obj(Array.isArray(c.evidencias) ? c.evidencias[0] : null);
    const dia = /^[0-9]{4}-([0-9]{2})-([0-9]{2})$/.exec(txt(ev1.data));
    const sinal = txt(ev1.frase)
      ? "O que o cliente sinalizou: " + (dia ? dia[2] + "/" + dia[1] + " " : "") + "“" + txt(ev1.frase) + "”" + (QUER[c.quer] ? " → " + QUER[c.quer] : "")
      : "";

    // verba do mês: barra + "R$ 410,00 de R$ 600,00 · 32% acima"; sem orçamento, só o gasto
    let verba = null;
    if (num(v.gasto) !== null) {
      const total = num(v.orcamento);
      const barra = total ? el("span", { class: "analise-barra", "aria-hidden": "true" }, [el("i", { class: "nivel-" + (NIVEL[v.nivel] ? v.nivel : "cinza") })]) : null;
      if (barra) barra.firstChild.style.width = Math.max(0, Math.min(100, (num(v.gasto) / total) * 100)) + "%";
      verba = el("div", { class: "analise-verba" }, [
        el("span", { class: "analise-rotulo", text: total ? "Verba do mês" : "Gasto do mês" }),
        barra,
        el("span", { text: reais(v.gasto) + (total ? " de " + reais(total) : "") + (txt(v.frase) ? " · " + txt(v.frase) : "") }),
      ]);
    }
    const ritmo = [num(v.verbaDiariaIdeal) !== null ? "Ideal: " + reais(v.verbaDiariaIdeal) + "/dia" : "", num(v.projecaoMes) !== null ? "projeção " + reais(v.projecaoMes) : ""].filter(Boolean).join(" · ");
    // meta: "(meta R$ 8,00 · categoria) 🟡 · ↑12% na semana"
    const metaAlvo = num(m.valor) !== null ? "(meta " + reais(m.valor) + (txt(m.origem) ? " · " + txt(m.origem) : "") + ")" : "";
    const metaLinha = [metaAlvo + (txt(m.selo) ? " " + txt(m.selo) : ""), txt(m.tendencia)].filter((x) => x.trim()).join(" · ");
    const custo = !txt(l.meta) && num(m.custo) !== null ? "Custo por resultado: " + reais(m.custo) : "";

    const topo = el("header", { class: "analise-cartao-topo" }, [
      el("h2", { text: a.cliente_nome }),
      o.estado === "pendente" ? el("span", { class: "analise-selo is-pendente", text: "💰 orçamento pendente" }) : null,
      churn ? el("span", { class: "analise-churn", title: churn[1], text: churn[0] }) : null,
      termo ? el("span", { class: "analise-termometro", title: termo[1], text: termo[0] }) : null,
      el("span", { class: "analise-nivel", title: nomeNivel, text: bola }),
    ]);
    const corpo = [
      verba,
      o.estado === "sugerido" ? linha("analise-aviso", "⚠️ orçamento não confirmado") : null,
      linha("analise-ritmo muted", ritmo),
      txt(l.meta) || custo ? el("p", { class: "analise-plataforma" }, [el("strong", { text: "Meta: " }), el("span", { text: txt(l.meta) || custo })]) : null,
      linha("analise-meta-alvo muted", metaLinha),
      txt(l.google) ? el("p", { class: "analise-plataforma" }, [el("strong", { text: "Google: " }), el("span", { text: txt(l.google) })]) : null,
      linha("analise-efeito muted", txt(d.efeito) ? "📈 " + txt(d.efeito) : ""),
      linha("analise-sinal muted", sinal),
    ];
    const sugs = a.sugestoes.length ? el("div", { class: "analise-sugs" }, [el("h3", { text: "Sugestões" }), ...a.sugestoes.map((s) => sugestao(a, s))]) : null;
    return el("article", { class: "cartao analise-cartao nivel-" + (NIVEL[a.nivel] ? a.nivel : "cinza"), id: "cliente-" + a.cliente_id }, [topo, ...corpo, sugs, rel ? relacaoBloco(rel) : null, semConfirmar ? orcamento(a, o) : null]);
  }

  // ordem: 🔴, 🟡, outros com sugestão, resto (dentro de cada grupo, a ordem do servidor: por nome)
  const churnDe = (a) => obj(obj(a.dados).relacao).churn;
  const peso = (a) => (churnDe(a) === "cancelar" ? -2 : churnDe(a) === "risco" ? -1 : a.nivel === "vermelho" ? 0 : a.nivel === "amarelo" ? 1 : a.sugestoes.length ? 2 : 3);

  function renderizar() {
    const dd = state.dados;
    const data = dd.data;
    const hoje = data === dd.hoje;
    ui.titulo.textContent = "Análise do dia · " + SEMANA[diaDaSemana(data)] + " " + data.slice(8, 10) + "/" + data.slice(5, 7);
    const analises = dd.analises;
    if (!analises.length) {
      ui.resumo.textContent = "";
      ui.atualizado.textContent = "";
      ui.lista.replaceChildren(el("div", { class: "cartao analise-vazio" }, [el("p", { text: hoje ? "A análise de hoje ainda não chegou (sai às 8h30)." : "Não há análise publicada neste dia." })]));
      return;
    }
    const conta = (n) => analises.filter((a) => a.nivel === n).length;
    const emChurn = analises.filter((a) => churnDe(a) === "cancelar" || churnDe(a) === "risco").length;
    ui.resumo.textContent = (hoje ? "Hoje: " : "Neste dia: ") + analises.length + (analises.length === 1 ? " cliente" : " clientes") + " · " + conta("vermelho") + " 🔴 · " + conta("amarelo") + " 🟡 · " + conta("verde") + " 🟢" + (emChurn ? " · " + emChurn + " em potencial churn" : "");
    const ultima = analises.map((a) => a.criado_em).sort().pop();
    ui.atualizado.textContent = ultima ? "Atualizado " + hora(ultima) : "";
    // cliente sem campanha ativa fica só na linha final, a não ser que tenha sugestão (senão a sugestão some da tela)
    // ou esteja em potencial churn (risco ou cancelar): o bloco da relação precisa aparecer
    const comCartao = (a) => a.campanha_ativa || a.sugestoes.length > 0 || churnDe(a) === "cancelar" || churnDe(a) === "risco";
    const ativos = analises.filter(comCartao).sort((x, y) => peso(x) - peso(y));
    const parados = analises.filter((a) => !comCartao(a)).map((a) => a.cliente_nome);
    ui.lista.replaceChildren(
      ...ativos.map(cartao),
      parados.length ? el("p", { class: "analise-sem-campanha muted", text: "Sem campanha ativa hoje: " + parados.join(", ") }) : null,
    );
    // veio pelo link "Ver análise" do cartão REVISAR CLIENTE: rola até o cliente
    const alvo = location.hash.length > 1 ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;
    if (alvo && !state.rolou) { state.rolou = true; alvo.scrollIntoView({ block: "start" }); alvo.classList.add("is-alvo"); }
  }

  async function carregar() {
    const q = "?data=" + encodeURIComponent(raiz.dataset.data) + (state.gestor ? "&gestor=" + encodeURIComponent(state.gestor) : "");
    try {
      state.dados = await chamar("GET", "/api/analise" + q);
      renderizar();
    } catch (e) {
      ui.lista.replaceChildren(el("p", { class: "aviso aviso-erro", role: "alert", text: e.message }));
    }
  }

  // admin: seletor de gestor (mesma fonte do filtro da Rotina: quem tem a aba Rotina)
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
        url.hash = "";
        history.replaceState(null, "", url.pathname + url.search);
        carregar();
      });
    } catch (e) { /* sem o seletor, a tela continua com o próprio admin */ }
  }

  carregar();
  montarSeletor();
})();
