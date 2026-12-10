// Gravações com o videomaker (09/12/2026): grade de turnos das próximas semanas, pedido do gestor, "Aguardando você" do videomaker
// (confirmar / recusar com motivo) e as próximas gravações (cancelar para quem pediu). Dados de GET /api/gravacoes/turnos e GET /api/gravacoes.
// Tudo que vem do servidor entra por textContent (el(..., { text })); links só viram <a> se começarem com http(s).
(function () {
  "use strict";

  const raiz = document.getElementById("gravacoes");
  if (!raiz) return;
  const { el, toast, chamar } = window.Rotina;
  const $ = (id) => document.getElementById(id);
  const ui = { lido: $("gravLido"), aviso: $("gravAviso"), aguardando: $("gravAguardando"), grade: $("gravGrade"), form: $("gravForm"), titulo: $("gravFormTitulo"), proximas: $("gravProximas"), dica: raiz.querySelector(".grav-dica") };
  const eu = parseInt(raiz.dataset.eu, 10);
  const FAIXAS = { conectado: "Agenda conectada. Os horários aparecem em até 5 minutos.", cancelado: "Conexão cancelada.", erro: "Não foi possível conectar. Tente de novo." };
  const admin = raiz.dataset.papel === "admin";
  const state = { turnos: [], clientes: [], lidoEm: null, desatualizada: true, videomaker: "", souVideomaker: false, google: null, hoje: raiz.dataset.hoje, gravacoes: [], escolhido: null, localAuto: "", clienteInicial: parseInt(raiz.dataset.cliente, 10) || 0, primeira: true };

  const DIAS = ["segunda", "terca", "quarta", "quinta", "sexta"];
  const DIA_CURTO = { segunda: "Seg", terca: "Ter", quarta: "Qua", quinta: "Qui", sexta: "Sex" };
  const SEMANA = ["Domingo", "Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado"];
  const TURNO = { manha: ["Manhã", "8h às 12h"], tarde: ["Tarde", "13h30 às 18h"] };
  const ESTADO = { aguardando: "Aguardando confirmação", confirmada: "Confirmada" };

  const dm = (data) => data.slice(8, 10) + "/" + data.slice(5, 7);
  const utc = (data) => { const [a, m, d] = data.split("-").map(Number); return new Date(Date.UTC(a, m - 1, d)); };
  const somar = (data, dias) => { const t = utc(data); t.setUTCDate(t.getUTCDate() + dias); return t.toISOString().slice(0, 10); };
  const segundaDe = (data) => somar(data, -((utc(data).getUTCDay() + 6) % 7));
  const quando = (g) => SEMANA[utc(g.data).getUTCDay()] + " " + dm(g.data) + " · " + (g.turno === "manha" ? "manhã" : "tarde");
  const primeiroNome = () => (state.videomaker || "").trim().split(/\s+/)[0] || "videomaker";
  const link = (url, rotulo) => (/^https?:\/\//i.test(url) ? el("a", { href: url, target: "_blank", rel: "noopener noreferrer", text: rotulo }) : el("span", { text: url }));

  // "2026-12-09T14:30:00-03:00" (ou em UTC) -> dia e hora de São Paulo
  function fusoSP(iso) {
    const d = new Date(iso);
    if (isNaN(d.getTime())) return null;
    const o = {};
    new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Sao_Paulo", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(d).forEach((p) => { o[p.type] = p.value; });
    return { data: o.year + "-" + o.month + "-" + o.day, hora: o.hour + ":" + o.minute };
  }

  async function carregar() {
    try {
      const [t, l] = await Promise.all([
        chamar("GET", "/api/gravacoes/turnos", undefined, { silencioso: true }),
        chamar("GET", "/api/gravacoes?de=" + encodeURIComponent(raiz.dataset.hoje), undefined, { silencioso: true }),
      ]);
      Object.assign(state, { turnos: t.turnos, clientes: t.clientes, lidoEm: t.lido_em, desatualizada: t.agenda_desatualizada, videomaker: t.videomaker || "", souVideomaker: t.sou_videomaker, google: t.google || null, hoje: t.hoje || state.hoje, gravacoes: l.gravacoes });
      if (state.escolhido && !state.turnos.some((x) => x.data === state.escolhido.data && x.turno === state.escolhido.turno && x.livre)) {
        fecharForm();
        toast("Esse turno acabou de ser pedido. Escolha outro.", true);
      }
      desenhar();
    } catch (e) { toast(e.message, true); ui.lido.textContent = "Não foi possível carregar as gravações."; }
  }

  function desenhar() {
    cabecalho();
    desenharGoogle();
    desenharGrade();
    desenharListas();
    if (state.primeira) {
      state.primeira = false;
      preencherCliente();
      const c = state.clientes.find((x) => x.id === state.clienteInicial);
      if (c) ui.dica.textContent = "Gravação para " + c.nome + ": clique num turno livre.";
    }
  }

  // ---------- conexão com o Google Agenda (o servidor só manda o estado para o videomaker e o admin) ----------
  function desenharGoogle() {
    const caixa = $("agenda-google");
    const g = state.google;
    const filhos = [];
    if (g && !g.configurado) {
      if (admin) filhos.push(el("p", { class: "muted", text: "Integração com o Google não configurada." }));
    } else if (g && g.situacao === "conectado") {
      const lido = g.sincronizado_em ? fusoSP(g.sincronizado_em) : null;
      filhos.push(el("p", { text: "Google Agenda conectado: " + (g.email || "conta Google") + (lido ? " · lida às " + lido.hora : "") }));
      filhos.push(el("button", { type: "button", class: "btn btn-contorno", "data-acao": "desconectar-google", text: "Desconectar" }));
    } else if (g) {
      const caiu = g.situacao === "expirada";
      filhos.push(el("p", { text: caiu ? "A conexão com o Google Agenda caiu." : state.souVideomaker ? "Conecte seu Google Agenda para a Rotina ver seus horários livres e marcar as gravações confirmadas." : "Google Agenda não conectado." }));
      if (state.souVideomaker) filhos.push(el("a", { class: "btn btn-primario", href: "/google/conectar", text: caiu ? "Reconectar" : "Conectar meu Google Agenda" }));
      else if (caiu) filhos.push(el("button", { type: "button", class: "btn btn-contorno", "data-acao": "desconectar-google", text: "Desconectar" }));
    }
    if (g && typeof g.erro === "string" && g.erro) filhos.push(el("p", { class: "muted", id: "google-erro", text: "Último erro da agenda: " + g.erro }));
    caixa.replaceChildren(...filhos);
    caixa.hidden = filhos.length === 0;
    const faixa = $("gravGoogleFaixa");
    const aviso = FAIXAS[new URLSearchParams(location.search).get("google")] || "";
    faixa.textContent = aviso;
    faixa.hidden = !aviso;
  }

  $("agenda-google").addEventListener("click", async (ev) => {
    const b = ev.target.closest("[data-acao=desconectar-google]");
    if (!b) return;
    if (!(await window.Rotina.confirmar("Desconectar o Google Agenda? A Rotina deixa de ver os horários livres e de marcar as gravações.", "Desconectar"))) return;
    try {
      await chamar("POST", "/api/google/desconectar", {});
      await carregar();
    } catch (e) { toast(e.message, true); }
  });

  function cabecalho() {
    const nome = primeiroNome();
    const lido = state.lidoEm ? fusoSP(state.lidoEm) : null;
    ui.lido.textContent = lido ? "Agenda do " + nome + " lida às " + lido.hora + (lido.data !== state.hoje ? " de " + dm(lido.data) : "") : "Agenda do " + nome + " ainda não foi lida.";
    ui.aviso.hidden = !state.desatualizada;
    ui.aviso.textContent = !state.desatualizada ? ""
      : lido ? "A agenda do Google não é atualizada desde " + (lido.data !== state.hoje ? dm(lido.data) + " às " : "") + lido.hora + ". O " + nome + " confirma antes de valer."
        : "A agenda do Google ainda não foi lida. O " + nome + " confirma antes de valer.";
  }

  // ---------- grade ----------
  function botaoTurno(t) {
    const g = t.gravacao;
    const estado = t.livre ? "livre" : t.motivo === "agenda" ? "agenda" : g.estado;
    const escolhido = state.escolhido && state.escolhido.data === t.data && state.escolhido.turno === t.turno;
    const rotulo = t.livre ? "livre" : estado === "agenda" ? "ocupado" : g.cliente_nome;
    const dica = t.livre ? "Pedir gravação neste turno" : estado === "agenda" ? "Ocupado na agenda do Google" : ESTADO[g.estado] + ": " + g.cliente_nome;
    return el("button", { type: "button", class: "grav-turno is-" + estado + (escolhido ? " is-escolhido" : ""), "data-data": t.data, "data-turno": t.turno, disabled: !t.livre, title: dica, "aria-pressed": t.livre ? String(!!escolhido) : false }, [
      el("span", { class: "grav-turno-nome", text: TURNO[t.turno][0] }),
      el("small", { class: "grav-turno-horas", text: TURNO[t.turno][1] }),
      el("span", { class: "grav-turno-estado", text: rotulo }),
    ]);
  }

  function desenharGrade() {
    const semanas = new Map();
    state.turnos.forEach((t) => {
      const seg = segundaDe(t.data);
      if (!semanas.has(seg)) semanas.set(seg, new Map());
      const dias = semanas.get(seg);
      if (!dias.has(t.data)) dias.set(t.data, []);
      dias.get(t.data).push(t);
    });
    ui.grade.replaceChildren(...[...semanas.entries()].map(([seg, dias]) => el("div", { class: "grav-semana" }, DIAS.map((nome, i) => {
      const data = somar(seg, i);
      const turnos = dias.get(data);
      if (!turnos) return el("div", { class: "grav-dia is-vazio", "aria-hidden": "true" });
      return el("div", { class: "grav-dia" + (data === state.hoje ? " is-hoje" : "") }, [
        el("strong", { class: "grav-dia-nome", text: DIA_CURTO[nome] + " " + dm(data) }),
        ...turnos.map(botaoTurno),
      ]);
    }))));
  }

  ui.grade.addEventListener("click", (ev) => {
    const b = ev.target.closest(".grav-turno.is-livre");
    if (b) abrirForm(b.dataset.data, b.dataset.turno);
  });

  // ---------- formulário do pedido ----------
  const campos = () => ui.form.elements;

  function abrirForm(data, turno) {
    state.escolhido = { data, turno };
    ui.titulo.textContent = "Pedir gravação · " + quando({ data, turno });
    ui.form.hidden = false;
    desenharGrade();
    if (ui.form.scrollIntoView) ui.form.scrollIntoView({ block: "nearest", behavior: "smooth" });
  }

  function fecharForm() {
    state.escolhido = null;
    ui.form.hidden = true;
    desenharGrade();
  }

  function preencherCliente() {
    const f = campos();
    f.cliente_id.replaceChildren(el("option", { value: "", text: state.clientes.length ? "Escolha o cliente" : "Você não tem clientes ativos" }), ...state.clientes.map((c) => el("option", { value: String(c.id), text: c.nome })));
    if (state.clientes.some((c) => c.id === state.clienteInicial)) {
      f.cliente_id.value = String(state.clienteInicial);
      escolherCliente();
    }
  }

  // o local acompanha o endereço do cliente, a menos que a pessoa já tenha escrito outro
  function escolherCliente() {
    const f = campos();
    const c = state.clientes.find((x) => String(x.id) === f.cliente_id.value);
    if (f.local.value === "" || f.local.value === state.localAuto) {
      state.localAuto = c ? c.endereco : "";
      f.local.value = state.localAuto;
    }
  }

  ui.form.addEventListener("change", (ev) => {
    const f = campos();
    if (ev.target === f.cliente_id) escolherCliente();
    if (ev.target === f.roteiro_escritorio) f.roteiro_link.disabled = f.roteiro_escritorio.checked;
  });

  ui.form.addEventListener("click", (ev) => { if (ev.target.closest("[data-acao=fechar-form]")) fecharForm(); });

  ui.form.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    const f = campos();
    const escritorio = f.roteiro_escritorio.checked;
    if (!state.escolhido) return toast("Escolha um turno livre na grade.", true);
    if (!f.cliente_id.value) return toast("Escolha o cliente.", true);
    if (!escritorio && f.roteiro_link.value.trim() === "") return toast("Informe o link do roteiro ou marque que o escritório faz o roteiro.", true);
    const corpo = {
      cliente_id: parseInt(f.cliente_id.value, 10), data: state.escolhido.data, turno: state.escolhido.turno,
      roteiro_link: escritorio ? "" : f.roteiro_link.value.trim(), roteiro_escritorio: escritorio, referencia_link: f.referencia_link.value.trim(),
      local: f.local.value.trim(), observacao: f.observacao.value.trim(),
    };
    const enviar = ui.form.querySelector("button[type=submit]");
    enviar.disabled = true;
    try {
      await chamar("POST", "/api/gravacoes", corpo);
      toast("Gravação pedida. O " + primeiroNome() + " recebe o aviso no privado.");
      f.roteiro_link.value = ""; f.roteiro_escritorio.checked = false; f.roteiro_link.disabled = false; f.referencia_link.value = ""; f.observacao.value = "";
      state.escolhido = null;
      ui.form.hidden = true;
      await carregar();
    } catch (e) {
      toast(e.message, true);
      carregar();
    } finally { enviar.disabled = false; }
  });

  // ---------- listas ----------
  function item(g, aguardandoVoce) {
    const podeCancelar = (admin || g.pedido_por.id === eu) && g.data >= state.hoje && ["aguardando", "confirmada"].includes(g.estado);
    const botoes = [];
    if (aguardandoVoce) {
      botoes.push(el("button", { class: "btn btn-primario btn-pequeno", type: "button", "data-acao": "confirmar", text: "Confirmar" }));
      botoes.push(el("button", { class: "btn btn-contorno btn-pequeno", type: "button", "data-acao": "recusar", text: "Recusar" }));
    } else if (podeCancelar) {
      botoes.push(el("button", { class: "btn btn-perigo btn-pequeno", type: "button", "data-acao": "cancelar", text: "Cancelar" }));
    }
    const roteiro = g.roteiro_link ? el("p", {}, [el("strong", { text: "Roteiro: " }), link(g.roteiro_link, "abrir roteiro")])
      : g.roteiro_estado === "a_fazer" ? el("p", { class: "grav-roteiro-pendente", text: "roteiro em produção pelo escritório" }) : null;
    const cartao = el("article", { class: "grav-item is-" + g.estado, "data-id": g.id }, [
      el("div", { class: "grav-item-topo" }, [
        el("strong", { class: "grav-item-cliente", text: g.cliente_nome }),
        el("span", { class: "grav-estado is-" + g.estado, text: ESTADO[g.estado] || g.estado }),
      ]),
      el("p", { class: "grav-item-quando", text: quando(g) }),
      el("p", { class: "muted", text: "Pedido por " + (g.pedido_por.nome || "a equipe") }),
      roteiro,
      g.referencia_link ? el("p", {}, [el("strong", { text: "Referência: " }), link(g.referencia_link, "abrir referência")]) : null,
      g.local ? el("p", {}, [el("strong", { text: "Local: " }), g.local]) : null,
      g.observacao ? el("p", {}, [el("strong", { text: "Observação: " }), g.observacao]) : null,
      botoes.length ? el("div", { class: "grav-item-acoes" }, botoes) : null,
    ]);
    cartao._gravacao = g;
    return cartao;
  }

  function desenharListas() {
    const vivas = state.gravacoes.filter((g) => ["aguardando", "confirmada"].includes(g.estado) && g.data >= state.hoje);
    ui.aguardando.closest("section").hidden = !state.souVideomaker;
    const pedidos = vivas.filter((g) => g.estado === "aguardando");
    ui.aguardando.replaceChildren(...(pedidos.length ? pedidos.map((g) => item(g, true)) : [el("p", { class: "muted", text: "Nenhum pedido esperando você." })]));
    ui.proximas.replaceChildren(...(vivas.length ? vivas.map((g) => item(g, false)) : [el("p", { class: "muted", text: "Nenhuma gravação marcada. Clique num turno livre da grade para pedir." })]));
  }

  // recusar e cancelar pedem o motivo antes de enviar
  function pedirMotivo(cartao, acao) {
    const g = cartao._gravacao;
    const acoes = cartao.querySelector(".grav-item-acoes");
    const original = [...acoes.children];
    const campo = el("input", { type: "text", name: "motivo", maxlength: "500", placeholder: acao === "recusar" ? "Motivo da recusa (obrigatório)" : "Motivo do cancelamento (obrigatório)", "aria-label": "Motivo", autocomplete: "off" });
    const enviar = el("button", { class: "btn btn-primario btn-pequeno", type: "button", "data-acao": "enviar-motivo", text: acao === "recusar" ? "Confirmar recusa" : "Cancelar gravação" });
    const voltar = el("button", { class: "btn btn-contorno btn-pequeno", type: "button", "data-acao": "cancelar-motivo", text: "Voltar" });
    const caixa = el("div", { class: "grav-motivo" }, [campo, el("div", { class: "grav-item-acoes" }, [enviar, voltar])]);
    acoes.replaceChildren(caixa);
    campo.focus();
    voltar.addEventListener("click", () => acoes.replaceChildren(...original));
    const mandar = async () => {
      const motivo = campo.value.trim();
      if (motivo === "") return toast("Informe o motivo.", true);
      enviar.disabled = true;
      try {
        await chamar("POST", "/api/gravacoes/" + g.id + "/" + acao, { motivo });
        toast(acao === "recusar" ? "Gravação recusada. Quem pediu recebe o aviso." : "Gravação cancelada.");
        await carregar();
      } catch (e) { toast(e.message, true); enviar.disabled = false; }
    };
    enviar.addEventListener("click", mandar);
    campo.addEventListener("keydown", (ev) => { if (ev.key === "Enter") { ev.preventDefault(); mandar(); } });
  }

  raiz.addEventListener("click", async (ev) => {
    const b = ev.target.closest(".grav-item button[data-acao]");
    if (!b) return;
    const cartao = b.closest(".grav-item");
    const acao = b.dataset.acao;
    if (acao === "recusar" || acao === "cancelar") return pedirMotivo(cartao, acao);
    if (acao !== "confirmar") return;
    b.disabled = true;
    try {
      await chamar("POST", "/api/gravacoes/" + cartao._gravacao.id + "/confirmar", {});
      toast("Gravação confirmada. Quem pediu recebe o aviso.");
      await carregar();
    } catch (e) { toast(e.message, true); b.disabled = false; }
  });

  carregar();
})();
