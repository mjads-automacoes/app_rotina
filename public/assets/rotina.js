// Rotina do gestor (modo foco). Dados de /api/rotina; tudo otimista: a tela muda na hora e confirma no servidor.
// (Ao conferir um deploy, olhe so o HTML de /login: buscar o arquivo com o ?v= novo antes do deploy terminar faz a Cloudflare guardar a versao velha.)
(function () {
  "use strict";

  const raiz = document.getElementById("rotina");
  if (!raiz) return;
  const { el, toast, chamar, confirmar } = window.Rotina;

  const DIAS = { segunda: "Segunda", terca: "Terça", quarta: "Quarta", quinta: "Quinta", sexta: "Sexta" };
  const TURNOS = [["manha", "Manhã", "da manhã"], ["tarde", "Tarde", "da tarde"]];
  // o checklist tem tambem o Fechamento (pedido do dono, 19/11/2026); os clientes continuam so manha e tarde
  const TURNOS_CHECK = [...TURNOS, ["fechamento", "Fechamento", "do fechamento"]];
  const STATUS = { aberto: "A fazer", andamento: "Em andamento", fechado: "Concluído" };
  const $ = (id) => document.getElementById(id);
  const ui = { texto: $("rotinaProgressoTexto"), barra: $("rotinaBarra"), barraWrap: $("rotinaBarraWrap"), dias: $("rotinaDias"), erro: $("rotinaErro"),
    checklist: $("rotinaChecklist"), foco: $("rotinaFoco"), clientes: $("rotinaClientes"), gestor: $("rotinaGestor") };
  const state = { dados: null, data: null, turno: null, foco: null, nota: "", pendentes: 0, versao: 0, tarefasCliente: {}, checklistTodos: false, menuItem: null, cabMenu: null, cabCores: null, cabEditando: null, cabTexto: "", editando: null, editTexto: "", adicionando: false, addTexto: "", addTurno: null };

  // so existe a rotina de hoje: sem dia da semana para escolher (fim de semana = dia vazio)
  const VAZIO = { dia: "", turnos: { manha: { clientes: [], checklist: [] }, tarde: { clientes: [], checklist: [] }, fechamento: { clientes: [], checklist: [] } } };
  const dia = () => state.dados.semana[state.data] || VAZIO;
  const clientesDo = (turno, d) => ((d || dia()).turnos[turno] || { clientes: [] }).clientes;
  const checklistDo = (turno, d) => ((d || dia()).turnos[turno] || { checklist: [] }).checklist;
  const todosClientes = (d) => TURNOS.flatMap(([t]) => clientesDo(t, d));
  const tarefaPorId = (id) => {
    for (const d of Object.values(state.dados.semana)) for (const [t] of TURNOS_CHECK) for (const x of [...clientesDo(t, d), ...checklistDo(t, d)]) if (x.id === id) return x;
    return null;
  };

  function escolherInicio() {
    const datas = Object.keys(state.dados.semana);
    state.data = raiz.dataset.hoje;
    const hora = parseInt(raiz.dataset.hora || "9", 10);
    state.turno = hora >= 13 ? "tarde" : "manha";
  }

  // sem filtro de turno: o foco vai para o primeiro cliente pendente do dia (manha primeiro); o turno acompanha o cliente em foco
  function escolherFoco() {
    for (const [t] of TURNOS) {
      if (clientesDo(t).some((c) => c.id === state.foco)) { state.turno = t; return; }
    }
    const todos = TURNOS.flatMap(([t]) => clientesDo(t).map((c) => [t, c]));
    const proximo = todos.find(([, c]) => c.status_tipo !== "fechado") || todos[0];
    state.foco = proximo ? proximo[1].id : null;
    if (proximo) state.turno = proximo[0];
  }

  // ficha do cliente em janela (pop-up) sobre a Rotina; ao fechar, a Rotina recarrega para refletir o que mudou
  function abrirFicha(c) {
    const fechar = () => { fundo.remove(); document.removeEventListener("keydown", tecla); carregar(true); };
    const tecla = (ev) => { if (ev.key === "Escape") fechar(); };
    // lixeira ao lado do nome: exclui o cliente e as tarefas em aberto dele (as concluidas ficam, sem cliente) e fecha a janela
    const lixeira = el("button", { class: "btn btn-icone btn-lixeira", type: "button", "aria-label": "Excluir cliente", title: "Excluir cliente" });
    lixeira.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';
    lixeira.addEventListener("click", async () => {
      const nome = fundo.querySelector("[data-janela-nome]").textContent;
      if (!(await confirmar("Excluir o cliente " + nome + "? As tarefas em aberto dele também serão apagadas."))) return;
      try {
        await chamar("POST", "/api/clientes/" + c.cliente_id + "/excluir", {});
        toast("Cliente excluído.");
        state.foco = null;
        fechar();
      } catch (e) { toast(e.message, true); }
    });
    const fundo = el("div", { class: "janela-fundo" }, [
      el("div", { class: "janela", role: "dialog", "aria-modal": "true", "aria-label": "Ficha do cliente" }, [
        el("div", { class: "janela-topo" }, [
          el("div", { class: "janela-titulo" }, [el("strong", { "data-janela-nome": "", text: c.cliente_nome || c.titulo }), lixeira]),
          el("button", { class: "btn btn-icone", type: "button", "data-janela-fechar": "", "aria-label": "Fechar", text: "✕" }),
        ]),
        el("iframe", { class: "janela-quadro", src: "/clientes/" + c.cliente_id, title: "Ficha do cliente" }),
      ]),
    ]);
    fundo.querySelector("[data-janela-fechar]").addEventListener("click", fechar);
    fundo.addEventListener("mousedown", (ev) => { if (ev.target === fundo) fechar(); });
    document.addEventListener("keydown", tecla);
    document.body.append(fundo);
  }

  async function carregar(silencioso) {
    const gestor = ui.gestor ? "&gestor=" + encodeURIComponent(ui.gestor.value) : "";
    // uma acao feita enquanto a rotina carregava torna a resposta velha: descarta para nao desfazer o clique
    const versao = state.versao;
    try {
      const dados = await chamar("GET", "/api/rotina?data=" + encodeURIComponent(raiz.dataset.hoje) + gestor, undefined, { silencioso: silencioso });
      if (state.pendentes > 0 || versao !== state.versao) return;
      const primeira = state.dados === null;
      state.dados = dados;
      Object.values(state.tarefasCliente).forEach((x) => { x.velha = true; });
      ui.erro.hidden = true;
      if (primeira) escolherInicio();
      renderizar();
    } catch (e) {
      if (!silencioso) toast(e.message, true);
    }
  }

  // botao so com o icone de enviar (aviao de papel); o SVG e fixo, sem conteudo do usuario
  function iconeEnviar() {
    const b = el("button", { class: "btn btn-primario btn-enviar", type: "button", "data-acao": "nova-tarefa", title: "Criar tarefa", "aria-label": "Criar tarefa" });
    b.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>';
    return b;
  }

  // cria uma nova tarefa para o cliente em foco (prazo hoje); ela aparece na lista "Tarefas do cliente"
  async function criarTarefa(c, botao) {
    const titulo = state.nota.trim();
    if (!titulo) { toast("Escreva a tarefa antes de enviar.", true); return; }
    if (!c.cliente_id) return;
    botao.disabled = true;
    try {
      await chamar("POST", "/api/tarefas", { titulo, cliente_id: c.cliente_id, lista_id: 2, prazo: raiz.dataset.hoje });
      if (state.tarefasCliente[c.cliente_id]) state.tarefasCliente[c.cliente_id].velha = true;
      state.nota = "";
      toast("Tarefa criada.");
      renderizar();
      const campo = $("rotinaNota");
      if (campo) campo.focus();
    } catch (e) { toast(e.message, true); botao.disabled = false; }
  }

  async function acao(tarefa, tipo, rota, extra) {
    const anterior = tarefa.status_tipo;
    tarefa.status_tipo = tipo;
    tarefa.status_nome = STATUS[tipo];
    if (tipo === "fechado") state.foco = null;
    renderizar();
    state.versao++;
    state.pendentes++;
    try {
      await chamar("POST", "/api/rotina/" + rota, Object.assign({ tarefa_id: tarefa.id }, extra || {}));
    } catch (e) {
      tarefa.status_tipo = anterior;
      tarefa.status_nome = STATUS[anterior];
      toast(e.message, true);
      renderizar();
    } finally { state.pendentes--; carregar(true); carregarMetas(); } // busca de novo: traz o tempo de execucao atualizado (e os pontos das Metas)
  }

  // ---------- desenho ----------
  function topo() {
    const d = dia();
    const feitas = TURNOS_CHECK.reduce((s, [t]) => s + clientesDo(t, d).filter((c) => c.status_tipo === "fechado").length + checklistDo(t, d).filter((c) => c.status_tipo === "fechado").length, 0);
    const total = TURNOS_CHECK.reduce((s, [t]) => s + clientesDo(t, d).length + checklistDo(t, d).length, 0);
    const nome = { segunda: "Segunda-feira", terca: "Terça-feira", quarta: "Quarta-feira", quinta: "Quinta-feira", sexta: "Sexta-feira" }[d.dia] || "Hoje";
    // visual Premium (gamificado): anel de progresso e frase de incentivo; o XP do dia saiu (14/12/2026) e deu lugar a faixa das Metas
    const pct = total ? Math.round((feitas / total) * 100) : 0;
    const frase = !total ? "" : pct >= 100 ? "Dia completo 🏆" : pct >= 75 ? "Quase lá 💪" : pct >= 40 ? "Em ritmo 🔥" : pct > 0 ? "Aquecendo ⚡" : "Bora começar 🚀";
    const anel = el("span", { class: "gamer gamer-anel", title: pct + "% do dia", "aria-label": pct + "% do dia" });
    anel.innerHTML = '<svg viewBox="0 0 36 36" aria-hidden="true"><circle class="anel-fundo" cx="18" cy="18" r="15.5"/><circle class="anel-valor" cx="18" cy="18" r="15.5" stroke-dasharray="' + (pct * 0.974).toFixed(1) + ' 100"/></svg>';
    anel.append(el("b", { text: pct + "%" }));
    const completou = state.pctAnterior != null && state.pctAnterior < 100 && pct >= 100;
    state.pctAnterior = pct;
    const itens = [
      total ? anel : null,
      el("strong", { text: nome }), el("span", { class: "muted", text: state.data.slice(8, 10) + "/" + state.data.slice(5, 7) }),
      total ? el("span", { class: "rotina-data-sep", text: "|", "aria-hidden": "true" }) : null, total ? el("small", { text: feitas + " de " + total + " concluídos" }) : null,
      frase ? el("span", { class: "gamer gamer-frase", text: frase }) : null,
    ].filter(Boolean);
    // a faixa das Metas fica no fim e nao e recriada aqui (senao a barra e o "+XP" recomecariam a animacao a cada redesenho)
    const faixa = metas.faixa && metas.faixa.parentNode === ui.dias ? metas.faixa : null;
    [...ui.dias.childNodes].forEach((c) => { if (c !== faixa) c.remove(); });
    itens.forEach((x) => ui.dias.insertBefore(x, faixa));
    if (metas.faixa && !faixa) ui.dias.append(metas.faixa);
    if (completou) toast("🏆 Dia completo! Mandou bem.");
  }

  // ---------- Metas dos gestores (14/12/2026): faixa no topo com o XP do mes, o obrigatorio da semana e a escada de degraus ----------
  // Le /api/metas/resumo junto da Rotina, a cada 60 s e depois de cada conclusao. O ultimo ponto visto fica no navegador
  // (metas:visto:<gestor>): na primeira vez so grava; depois, cada ponto novo sobe como "+XP · motivo", um por vez.
  // medalhas, numeros e a comemoracao (#metasFesta) vem do metas-comum.js, o mesmo da aba Minhas metas
  const { MEDALHAS, calmo, numero, checarDegrau } = window.RotinaMetas;
  const POS_FIXA = [20, 45, 72, 96]; // sem carteira (limiares zerados), os degraus ficam espalhados
  const metas = { faixa: null, partes: null, dados: null, gestor: null, fila: [], tocando: false, pedido: 0, conta: 0, festejou: false };
  const gestorAtual = () => String((ui.gestor ? ui.gestor.value : raiz.dataset.eu) || "");
  const lerVisto = (chave) => { try { return localStorage.getItem(chave); } catch (e) { return null; } };
  const gravarVisto = (chave, v) => { try { localStorage.setItem(chave, String(v)); } catch (e) { /* navegador sem localStorage: so nao anima */ } };

  async function carregarMetas() {
    const g = gestorAtual();
    if (!g) return;
    const chave = "metas:visto:" + g;
    const visto = lerVisto(chave);
    const pedido = ++metas.pedido;
    let r;
    try {
      r = await chamar("GET", "/api/metas/resumo?gestor=" + encodeURIComponent(g) + (visto ? "&desde=" + encodeURIComponent(visto) : ""), undefined, { silencioso: true });
    } catch (e) { return; }
    if (pedido !== metas.pedido || g !== gestorAtual()) return; // chegou uma resposta mais nova (ou o admin trocou de gestor)
    // gestor com as metas desligadas recebe so { ligado: false }: sem faixa
    if (!r || !Array.isArray(r.degraus)) {
      metas.dados = null;
      if (metas.faixa) { metas.faixa.remove(); metas.faixa = null; metas.partes = null; }
      return;
    }
    const trocou = metas.gestor !== g;
    if (trocou) { metas.fila = []; metas.gestor = g; }
    const anterior = trocou ? null : metas.dados;
    metas.dados = r;
    gravarVisto(chave, r.ultimo_evento_id || 0);
    // subiu de degrau (o proprio gestor): a mesma festa da aba Minhas metas; o toast fica para quando nao houve festa
    metas.festejou = checarDegrau(r, raiz.dataset.eu);
    desenharFaixa(anterior);
    if (visto !== null && !calmo()) {
      metas.fila.push(...(r.novos || []).filter((x) => x.xp !== 0));
      tocarFila();
    }
  }

  function montarFaixa() {
    const fill = el("span", { class: "metas-fill" });
    // o "+XP" nasce na ponta da barra (dentro da escada) e sobe so ate o vao acima dela: nunca cobre o titulo do dia
    const ganhos = el("div", { class: "metas-ganhos", "aria-live": "polite" });
    const escada = el("div", { class: "metas-escada" }, [el("span", { class: "metas-trilho", "aria-hidden": "true" }, [fill]), ganhos]);
    const linha = el("div", { class: "metas-linha" });
    metas.partes = { fill, escada, linha, ganhos, nos: [] };
    return el("div", { id: "metasFaixa", class: "metas-faixa", role: "group", "aria-label": "Metas do mês" }, [linha, escada]);
  }

  function desenharFaixa(anterior) {
    const r = metas.dados;
    if (!metas.faixa) metas.faixa = montarFaixa();
    if (metas.faixa.parentNode !== ui.dias) ui.dias.append(metas.faixa);
    const p = metas.partes;
    metas.faixa.classList.toggle("is-desligada", !r.ligado);

    // linha: XP do mes, obrigatorio da semana, selos e avisos
    const base = Math.round(Number(r.base_semana) || 0);
    const xpNum = el("b", { text: numero(anterior ? anterior.xp : r.xp) });
    p.linha.replaceChildren(...[
      el("span", { class: "metas-xp", title: "XP somado no mês" }, [el("span", { text: "⚡ ", "aria-hidden": "true" }), xpNum, el("span", { text: " XP no mês" })]),
      r.sem_carteira ? null : el("span", { class: "metas-base" + (base >= r.base_minima ? " is-ok" : ""), title: "Mínimo para valer o degrau: " + r.base_minima + "%" },
        [el("span", { text: "Obrigatório da semana: " }), el("b", { text: base + "%" }), base >= r.base_minima ? el("span", { text: " ✅" }) : null].filter(Boolean)),
      r.teste ? el("span", { class: "metas-selo", text: "Temporada de teste" }) : null,
      !r.ligado ? el("span", { class: "metas-selo is-off", text: "Desligada para os gestores" }) : null,
      r.sem_carteira ? el("span", { class: "metas-aviso", text: "Sem clientes na carteira este mês" }) : null,
      r.aguardando_base ? el("span", { class: "metas-aviso", text: "Aguardando a base (mín. " + r.base_minima + "%)" }) : null,
    ].filter(Boolean));

    // sem clientes na carteira nao ha degrau a alcancar: so o aviso, sem a escada
    p.escada.hidden = !!r.sem_carteira;
    // escada: posicao de cada degrau proporcional ao limiar; a barra enche ate o XP do mes
    const max = Math.max(0, ...r.degraus.map((x) => x.xp));
    const pos = r.degraus.map((x, i) => (max > 0 ? Math.max(8, (x.xp / max) * 96) : POS_FIXA[i] || 96));
    const cheio = max > 0 ? Math.min(100, (r.xp / max) * 96) : 0;
    p.escada.style.setProperty("--p", Math.max(0, cheio).toFixed(1) + "%");
    while (p.nos.length < r.degraus.length) {
      const no = el("span", { class: "metas-degrau" }, [el("span", { class: "metas-medalha", "aria-hidden": "true" }), el("span", { class: "sr-only" }), el("small")]);
      p.escada.append(no);
      p.nos.push(no);
    }
    r.degraus.forEach((x, i) => {
      const no = p.nos[i];
      const prox = !!(r.proximo && r.proximo.id === x.id);
      const antes = anterior && anterior.degraus[i];
      no.className = "metas-degrau is-" + x.id + (x.atingido ? " is-ok" : "") + (prox ? " is-prox" : "");
      if (antes && !antes.atingido && x.atingido) {
        no.classList.add("is-subiu");
        if (!metas.festejou) toast(MEDALHAS[x.id] + " Você chegou no " + x.nome + "!");
      }
      no.style.setProperty("--pos", pos[i].toFixed(1) + "%");
      no.title = x.nome + " · " + numero(x.xp) + " XP" + (x.atingido ? " (atingido)" : prox ? " · faltam " + numero(r.proximo.falta) + " XP" : "");
      no.children[0].textContent = MEDALHAS[x.id] || "🏅";
      no.children[1].textContent = x.nome + (x.atingido ? " atingido" : "");
      // embaixo de cada degrau, o limiar; no ultimo atingido e no proximo, tambem o nome; no proximo, quanto falta
      const ultimoOk = x.atingido && !(r.degraus[i + 1] && r.degraus[i + 1].atingido);
      no.children[2].replaceChildren(...(ultimoOk || prox ? [el("span", { class: "metas-degrau-nome-curto", text: x.nome + " " })] : []), numero(x.xp),
        ...(prox && !r.sem_carteira ? [el("span", { class: "metas-falta", text: " · faltam " + numero(r.proximo.falta) })] : []));
    });
    p.nos.slice(r.degraus.length).forEach((no) => no.remove());
    p.nos.length = r.degraus.length;

    if (anterior && anterior.xp !== r.xp) contarXp(xpNum, anterior.xp, r.xp);
  }

  // o numero do XP corre do valor velho ao novo (sem animacao para quem pediu menos movimento)
  function contarXp(alvo, de, ate) {
    const minha = ++metas.conta;
    const pilula = alvo.closest(".metas-xp");
    if (calmo()) { alvo.textContent = numero(ate); return; }
    pilula.classList.remove("is-pulo"); void pilula.offsetWidth; pilula.classList.add("is-pulo");
    const t0 = performance.now();
    const passo = (t) => {
      if (minha !== metas.conta || !alvo.isConnected) return;
      const k = Math.min(1, Math.max(0, (t - t0) / 900));
      alvo.textContent = numero(de + (ate - de) * (1 - Math.pow(1 - k, 3)));
      if (k < 1) requestAnimationFrame(passo);
    };
    requestAnimationFrame(passo);
  }

  // cada ponto novo sobe acima da pilula de XP, um por vez
  function tocarFila() {
    if (metas.tocando || !metas.fila.length || !metas.partes) return;
    const x = metas.fila.shift();
    metas.tocando = true;
    const ganho = el("span", { class: "gamer gamer-ganho" + (x.xp < 0 ? " is-negativo" : ""), text: (x.xp > 0 ? "+" : "") + numero(x.xp) + " XP · " + x.motivo });
    metas.partes.ganhos.append(ganho);
    setTimeout(() => { ganho.remove(); metas.tocando = false; tocarFila(); }, 1900);
  }

  function checklist() {
    const todos = TURNOS_CHECK.flatMap(([t]) => checklistDo(t));
    const feitas = todos.filter((i) => i.status_tipo === "fechado").length;
    function itemEl(i) {
        const feito = i.status_tipo === "fechado";
        // pedido do dono: tres pontinhos (editar o nome) logo antes do botao de concluir, a direita
        if (state.editando === i.id) {
          return el("div", { class: "rotina-item is-editando", "data-item": i.id }, [
            el("input", { type: "text", id: "rotinaEditar", class: "rotina-editar-campo", maxlength: "200", value: state.editTexto, "aria-label": "Nome do item", autocomplete: "off" }),
            iconeBotao("btn btn-primario btn-mini btn-certo", "salvar-nome", "Salvar nome", '<polyline points="20 6 9 17 4 12"/>'),
            el("button", { class: "btn btn-contorno btn-mini", type: "button", "data-check": "cancelar", text: "Cancelar" }),
          ]);
        }
        return el("div", { class: "rotina-item" + (feito ? " is-feito" : "") + (i === proximo ? " is-proximo" : ""), "data-item": i.id }, [
          el("span", { class: "rotina-item-texto", text: i.titulo }),
          // tres pontinhos: abre o menu com Editar e Excluir (pedido do dono)
          el("span", { class: "rotina-mais-wrap" }, [
            iconeBotao("rotina-mais", "menu", "Mais opções", '<circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>'),
            state.menuItem === i.id ? el("span", { class: "rotina-menu", role: "menu" }, [
              el("button", { class: "rotina-menu-op", type: "button", role: "menuitem", "data-check": "editar", text: "Editar" }),
              el("button", { class: "rotina-menu-op is-perigo", type: "button", role: "menuitem", "data-check": "excluir", text: "Excluir" }),
            ]) : null,
          ].filter(Boolean)),
          el("button", { class: "rotina-concluir", type: "button", "data-check": "concluir", "aria-pressed": feito ? "true" : "false", title: feito ? "Desfazer" : "Concluir", text: feito ? "✓ Concluído" : "Concluir" }),
        ]);
    }
    // o checklist vai aparecendo aos poucos (pedido do dono, 27/11/2026): so o item da vez e, a direita, uma previa apagada
    // do seguinte; ao concluir, o feito some e o proximo entra. "Ver todos" mostra a lista inteira (com os feitos)
    const proximo = todos.find((i) => i.status_tipo !== "fechado");
    const pendentes = todos.filter((i) => i.status_tipo !== "fechado");
    const seguinte = pendentes[1] || null;
    const turnoDe = (i) => (TURNOS_CHECK.find(([t]) => checklistDo(t).includes(i)) || [null, ""])[1];
    const visivel = (i) => state.checklistTodos || i === proximo || i.id === state.editando;
    const grupos = TURNOS_CHECK.filter(([t]) => checklistDo(t).some(visivel)).map(([t, rotulo]) => el("div", { class: "rotina-grupo" }, [
      el("p", { class: "rotina-subtitulo", "data-turno": t, text: rotulo }),
      el("div", { class: "rotina-itens", role: "group", "aria-label": rotulo }, checklistDo(t).filter(visivel).map(itemEl)),
    ]));
    const hora = parseInt(raiz.dataset.hora || "9", 10);
    const adicionar = state.adicionando
      ? el("div", { class: "rotina-add-form" }, [
        el("input", { type: "text", id: "rotinaAddTexto", maxlength: "200", value: state.addTexto, placeholder: "Novo item do checklist", "aria-label": "Novo item do checklist", autocomplete: "off" }),
        el("select", { id: "rotinaAddTurno", "aria-label": "Turno" }, TURNOS_CHECK.map(([t, rotulo]) => el("option", { value: t, selected: (state.addTurno || (hora >= 13 ? "tarde" : "manha")) === t, text: rotulo }))),
        el("button", { class: "btn btn-primario btn-mini", type: "button", "data-check": "salvar-novo", text: "Salvar" }),
        el("button", { class: "btn btn-contorno btn-mini", type: "button", "data-check": "fechar-novo", text: "Cancelar" }),
      ])
      : null;
    // "Add +" fica no cabecalho, para o bloco terminar logo abaixo do item da vez (pedido do dono, 27/11/2026)
    const botaoAdd = el("button", { class: "btn btn-contorno btn-mini btn-add-cab", type: "button", "data-check": "abrir-novo", title: "Adicionar item ao checklist", text: "Add +" });
    const verTodos = todos.length > 1 || state.checklistTodos
      ? el("button", { class: "rotina-ver-todos", type: "button", "data-check": "ver-todos", text: state.checklistTodos ? "Recolher" : "Expandir" })
      : null;
    ui.checklist.replaceChildren(...[
      cabecalho("checklist", "h3", el("span", { class: "cab-extra" }, [botaoAdd, el("span", { class: "contagem", text: feitas + " de " + todos.length })])),
      ...(state.checklistTodos
        ? (grupos.length ? grupos : [el("p", { class: "muted", text: "Sem itens hoje." })])
        : proximo
          ? [el("div", { class: "check-foco" }, [
            // a animacao de entrada so toca quando o item da vez muda (nao a cada atualizacao de 15 s), pedido do dono 01/12/2026
            el("div", { class: "check-da-vez" + (state.checkDaVez !== proximo.id ? " is-novo" : "") }, [el("span", { class: "check-turno", text: turnoDe(proximo) }), itemEl(proximo)]),
            el("div", { class: "check-lado" }, [
              seguinte ? el("div", { class: "check-previa", "aria-hidden": "true" }, [el("span", { class: "check-turno", text: "Depois · " + turnoDe(seguinte) }), el("div", { class: "rotina-item" }, [el("span", { class: "rotina-item-texto", text: seguinte.titulo })])]) : null,
              verTodos,
            ].filter(Boolean)),
          ].filter(Boolean))]
          : [el("div", { class: "check-foco-fim" }, [el("p", { class: "check-pronto", text: todos.length ? "Tudo concluído 🏆" : "Sem itens hoje." }), verTodos].filter(Boolean))]),
      adicionar ? el("div", { class: "rotina-check-rodape" }, [adicionar]) : null,
      state.checklistTodos && verTodos ? el("div", { class: "rotina-check-rodape" }, [verTodos]) : null,
    ].filter(Boolean));
    state.checkDaVez = proximo ? proximo.id : null;
  }

  // cabecalhos "Checklist do dia" e "Clientes do dia": tres pontinhos para editar o nome e mudar a cor (pedido do dono, 24/11/2026)
  const CORES = [["turquesa", "Turquesa"], ["azul", "Azul"], ["verde", "Verde"], ["amarelo", "Amarelo"], ["laranja", "Laranja"], ["vermelho", "Vermelho"], ["rosa", "Rosa"], ["roxo", "Roxo"]];
  const PADRAO_CAB = { checklist: "Checklist do dia", clientes: "Clientes do dia", foco: "Em foco" };
  function cabecalho(bloco, tag, extra) {
    const cfg = ((state.dados && state.dados.cabecalhos) || {})[bloco] || { nome: PADRAO_CAB[bloco], cor: "turquesa" };
    const titulo = state.cabEditando === bloco
      ? el("span", { class: "cab-edicao" }, [
        el("input", { type: "text", id: "rotinaCabNome", maxlength: "40", value: state.cabTexto, "aria-label": "Nome do cabeçalho", autocomplete: "off" }),
        iconeBotao("btn btn-primario btn-mini btn-certo", "", "Salvar nome", '<polyline points="20 6 9 17 4 12"/>'),
      ])
      : el(tag, { text: cfg.nome });
    if (state.cabEditando === bloco) { const b = titulo.querySelector("button"); b.removeAttribute("data-check"); b.dataset.cab = "salvar-nome"; b.dataset.bloco = bloco; }
    const menu = state.cabMenu === bloco ? el("span", { class: "rotina-menu cab-menu", role: "menu" }, state.cabCores === bloco
      ? [el("span", { class: "cab-cores" }, CORES.map(([c, nome]) => el("button", { type: "button", class: "cab-cor cor-" + c + (cfg.cor === c ? " is-escolhida" : ""), "data-cab": "cor", "data-bloco": bloco, "data-cor": c, title: nome, "aria-label": nome })))]
      : [
        el("button", { class: "rotina-menu-op", type: "button", role: "menuitem", "data-cab": "editar", "data-bloco": bloco, text: "Editar nome" }),
        el("button", { class: "rotina-menu-op", type: "button", role: "menuitem", "data-cab": "cores", "data-bloco": bloco, text: "Mudar cor" }),
      ]) : null;
    const pontos = iconeBotao("rotina-mais", "", "Opções do cabeçalho", '<circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>');
    pontos.removeAttribute("data-check"); pontos.dataset.cab = "menu"; pontos.dataset.bloco = bloco;
    // a cor vale para o bloco inteiro: os cabecalhos de turno (Manha, Tarde, Fechamento) acompanham a do principal
    const cartao = bloco === "checklist" ? ui.checklist : ui.clientes;
    CORES.forEach(([c]) => cartao.classList.toggle("cor-" + c, c === cfg.cor));
    return el("div", { class: "cartao-topo rotina-cabecalho", "data-bloco": bloco }, [
      titulo,
      el("span", { class: "cab-direita" }, [extra, el("span", { class: "rotina-mais-wrap" }, [pontos, menu].filter(Boolean))].filter(Boolean)),
    ]);
  }

  // bloco "Em foco": tres pontinhos so com as cores (pedido do dono, 24/11/2026)
  function pontosFoco() {
    const cfg = ((state.dados && state.dados.cabecalhos) || {}).foco || { cor: "turquesa" };
    CORES.forEach(([c]) => ui.foco.classList.toggle("cor-" + c, c === cfg.cor));
    const pontos = iconeBotao("rotina-mais", "", "Mudar cor do bloco", '<circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>');
    pontos.removeAttribute("data-check"); pontos.dataset.cab = "menu"; pontos.dataset.bloco = "foco";
    const menu = state.cabMenu === "foco" ? el("span", { class: "rotina-menu cab-menu", role: "menu" }, [el("span", { class: "cab-cores" },
      CORES.map(([c, nome]) => el("button", { type: "button", class: "cab-cor cor-" + c + (cfg.cor === c ? " is-escolhida" : ""), "data-cab": "cor", "data-bloco": "foco", "data-cor": c, title: nome, "aria-label": nome })))]) : null;
    return el("span", { class: "rotina-mais-wrap foco-pontos" }, [pontos, menu].filter(Boolean));
  }

  async function salvarCabecalho(bloco, dados) {
    const antes = JSON.parse(JSON.stringify(state.dados.cabecalhos || {}));
    state.dados.cabecalhos = state.dados.cabecalhos || {};
    state.dados.cabecalhos[bloco] = Object.assign({ nome: PADRAO_CAB[bloco], cor: "turquesa" }, state.dados.cabecalhos[bloco], dados);
    renderizar();
    try { state.dados.cabecalhos = (await chamar("POST", "/api/rotina/cabecalho", Object.assign({ bloco }, dados))).cabecalhos; }
    catch (e) { state.dados.cabecalhos = antes; toast(e.message, true); renderizar(); }
  }

  // botao so de icone (SVG fixo do codigo, sem conteudo do usuario)
  function iconeBotao(classe, acao, rotulo, desenho) {
    const b = el("button", { class: classe, type: "button", "data-check": acao, title: rotulo, "aria-label": rotulo });
    b.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + desenho + '</svg>';
    return b;
  }

  async function salvarNome(tarefa) {
    const titulo = state.editTexto.trim();
    if (!titulo) { toast("Escreva o nome do item.", true); return; }
    const anterior = tarefa.titulo;
    tarefa.titulo = titulo;
    state.editando = null;
    renderizar();
    state.versao++;
    try { await chamar("POST", "/api/tarefas/" + tarefa.id, { titulo }); toast("Nome atualizado."); }
    catch (e) { tarefa.titulo = anterior; toast(e.message, true); renderizar(); }
  }

  async function excluirItem(tarefa) {
    if (!(await confirmar('Excluir o item "' + tarefa.titulo + '" do checklist?'))) { renderizar(); return; }
    for (const d of Object.values(state.dados.semana)) for (const [t] of TURNOS_CHECK) {
      const lista = checklistDo(t, d);
      const pos = lista.indexOf(tarefa);
      if (pos >= 0) lista.splice(pos, 1);
    }
    renderizar();
    state.versao++;
    try { await chamar("POST", "/api/tarefas/" + tarefa.id + "/excluir", {}); toast("Item excluído."); }
    catch (e) { toast(e.message, true); carregar(false); }
  }

  // pedido do dono (23/11/2026): conclui uma tarefa de hoje do cliente em foco; a proxima da lista passa para "Em andamento"
  // e o cliente so fica concluido quando todas as tarefas de hoje terminam. Muda na hora e confirma no servidor.
  async function concluirTarefaCliente(c, id) {
    const guardada = state.tarefasCliente[c.cliente_id];
    const hoje = guardada ? guardada.lista.filter((x) => x.prazo === raiz.dataset.hoje) : [];
    const t = hoje.find((x) => x.id === id);
    if (!t) return;
    t.status_tipo = "fechado"; t.status_nome = STATUS.fechado;
    const proxima = hoje.find((x) => x.status_tipo !== "fechado");
    if (proxima && proxima.status_tipo === "aberto") { proxima.status_tipo = "andamento"; proxima.status_nome = STATUS.andamento; }
    if (proxima) {
      if (id === c.id) c.analise_feita = true;
      c.status_tipo = "andamento"; c.status_nome = STATUS.andamento;
    } else {
      c.status_tipo = "fechado"; c.status_nome = STATUS.fechado; c.analise_feita = false;
      state.foco = null;
    }
    renderizar();
    state.versao++;
    state.pendentes++;
    try {
      await chamar("POST", "/api/rotina/concluir", { tarefa_id: id });
      if (proxima && proxima.status_tipo === "andamento" && proxima.id !== c.id) await chamar("POST", "/api/rotina/iniciar", { tarefa_id: proxima.id });
      toast(proxima ? "Tarefa concluída. Próxima: " + proxima.titulo : "Cliente concluído.");
    } catch (e) { toast(e.message, true); }
    finally {
      state.pendentes--;
      guardada.velha = true;
      carregar(true);
      carregarMetas();
    }
  }

  // detalhes da tarefa em pop-up no meio da tela; clicar fora (ou Esc) fecha e salva, escrito ou apagado (pedido do dono)
  function abrirDetalhe(c, id) {
    const t = ((state.tarefasCliente[c.cliente_id] || {}).lista || []).find((x) => x.id === id);
    if (!t) return;
    const campo = el("textarea", { id: "rotinaDetalhe", rows: "6", maxlength: "5000", placeholder: "Escreva os detalhes desta tarefa…", "aria-label": "Detalhes da tarefa", value: t.descricao || "" });
    const caixa = el("div", { class: "detalhe-caixa", role: "dialog", "aria-modal": "true", "aria-label": "Detalhes da tarefa" }, [
      el("strong", { class: "detalhe-titulo", text: t.titulo }),
      campo,
    ]);
    const fundo = el("div", { class: "detalhe-fundo" }, [caixa]);
    let fechado = false;
    const fechar = async () => {
      if (fechado) return;
      fechado = true;
      fundo.remove();
      document.removeEventListener("keydown", tecla, true);
      const novo = campo.value.trim();
      const antes = t.descricao || "";
      if (novo === antes) return;
      t.descricao = novo;
      renderizar();
      try { await chamar("POST", "/api/tarefas/" + id, { descricao: novo }); toast(novo ? "Detalhes salvos." : "Detalhes apagados."); }
      catch (e) { t.descricao = antes; toast(e.message, true); renderizar(); }
    };
    const tecla = (ev) => { if (ev.key === "Escape") { ev.preventDefault(); ev.stopPropagation(); fechar(); } };
    fundo.addEventListener("click", (ev) => { if (ev.target === fundo) fechar(); });
    document.addEventListener("keydown", tecla, true);
    document.body.append(fundo);
    campo.focus();
    campo.setSelectionRange(campo.value.length, campo.value.length);
  }

  async function salvarNovo(botao) {
    const titulo = state.addTexto.trim();
    const sel = $("rotinaAddTurno");
    const turno = sel ? sel.value : "manha";
    if (!titulo) { toast("Escreva o item antes de salvar.", true); return; }
    botao.disabled = true;
    try {
      await chamar("POST", "/api/tarefas", { titulo, lista_id: 1, prazo: raiz.dataset.hoje, turno, responsavel_id: state.dados.gestor_id });
      state.adicionando = false;
      state.addTexto = "";
      toast("Item adicionado ao checklist.");
      await carregar(false);
    } catch (e) { toast(e.message, true); botao.disabled = false; }
  }

  function foco() {
    const cliente = clientesDo(state.turno).find((c) => c.id === state.foco);
    if (!cliente) {
      const vazioDia = TURNOS_CHECK.every(([t]) => clientesDo(t).length + checklistDo(t).length === 0);
      const hoje = state.data === raiz.dataset.hoje;
      ui.foco.replaceChildren(el("div", { class: "rotina-vazio" }, [
        el("span", { class: "rotina-vazio-icone", text: vazioDia ? "📅" : "☕" }),
        el("strong", { text: vazioDia ? "Nada programado para este dia." : "Nenhum cliente hoje." }),
        vazioDia && hoje ? el("span", { text: "A rotina é criada pelas automações às 05:00. Se ainda não rodou, gere agora." }) : null,
        vazioDia && hoje ? el("button", { class: "btn btn-primario", type: "button", "data-acao": "gerar", text: "Gerar rotina de hoje" }) : null,
      ]));
      return;
    }
    const tipo = cliente.status_tipo;
    const principal = el("div", { class: "rotina-foco-principal" }, [
      el("span", { class: "rotina-selo" + (tipo === "fechado" ? " is-ok" : ""), text: tipo === "fechado" ? "CONCLUÍDO" : "EM FOCO" }),
      // formato fixo pedido pelo dono: selo, nome, status (cada um em sua linha), botoes; a nova tarefa fica no fim do bloco (30/11/2026)
      el("h2", { class: "rotina-foco-nome", text: cliente.cliente_nome || cliente.titulo }),
      el("div", { class: "rotina-foco-status" }, [el("span", { class: "pilula is-" + tipo, text: STATUS[tipo] || cliente.status_nome })]),
      el("div", { class: "rotina-foco-acoes" }, [
        el("button", { class: "btn btn-contorno", type: "button", "data-acao": "abrir-cliente", text: "Ver Mais" }),
        tipo === "aberto" ? el("button", { class: "btn btn-primario", type: "button", "data-acao": "iniciar", text: "Iniciar" }) : null,
        tipo === "fechado" ? el("button", { class: "btn btn-contorno", type: "button", "data-acao": "reabrir", text: "Reabrir" }) : null,
      ]),
    ].filter(Boolean));
    const lado = el("aside", { class: "rotina-foco-tarefas", "aria-label": "Tarefas do cliente" });
    principal.append(pontosFoco());
    const nova = el("div", { class: "rotina-foco-nota" }, [
      el("label", { for: "rotinaNota", text: "Nova tarefa" }),
      el("div", { class: "nota-linha" }, [
        el("input", { type: "text", id: "rotinaNota", maxlength: "200", value: state.nota, placeholder: "Ex.: revisar os criativos da campanha", autocomplete: "off" }),
        iconeEnviar(),
      ]),
    ]);
    ui.foco.replaceChildren(el("div", { class: "rotina-foco-corpo" }, [principal, lado, nova]));
    tarefasDoCliente(cliente, lado);
  }

  // ---- Análise do dia (escritório, 04/12/2026): link "Ver análise" no cliente em foco (cartão REVISAR CLIENTE), só para quem tem a aba
  const focoSemAnalise = foco;
  foco = function () {
    focoSemAnalise();
    const c = clientesDo(state.turno).find((x) => x.id === state.foco);
    const acoes = ui.foco.querySelector(".rotina-foco-acoes");
    if (!c || !c.cliente_id || !acoes || !/REVISAR CLIENTE/i.test(c.titulo || "") || !document.querySelector('.menu a[href="/analise"]')) return;
    const link = el("a", { class: "btn btn-contorno ver-analise", href: "/analise#cliente-" + c.cliente_id, text: "Ver análise" });
    const verMais = acoes.querySelector('[data-acao="abrir-cliente"]');
    if (verMais) verMais.after(link); else acoes.prepend(link); // o Iniciar continua na ponta direita
  };
  // lado direito do foco: as tarefas vinculadas ao cliente em foco, com o status de cada uma
  async function tarefasDoCliente(cliente, lado) {
    const titulo = () => el("h3", { text: "Tarefas do cliente" });
    // pedido do dono (23/11/2026): so as tarefas de hoje; cada uma com um botao de certo que so libera depois de "Iniciar"
    const liberado = cliente.status_tipo !== "aberto";
    // "Solicitar criativo/site" (onboarding, 02/12/2026): abre a ficha de pedido do agente certo, ja com o cliente escolhido
    const pedidoDe = (t) => {
      const agente = /^\s*solicitar criativo/i.test(t.titulo) ? "criativos" : /^\s*solicitar site/i.test(t.titulo) ? "dev_sites" : null;
      if (!agente || !cliente.cliente_id || t.status_tipo === "fechado") return null;
      return el("a", { class: "btn btn-contorno btn-mini rotina-tarefa-pedido", href: "/agentes/novo?agente=" + agente + "&cliente=" + cliente.cliente_id, title: "Abrir a ficha de pedido para o agente", text: "Abrir ficha" });
    };
    const desenhar = (todas) => {
      const lista = todas === null ? null : todas.filter((t) => t.prazo === raiz.dataset.hoje);
      const itens = lista === null ? [el("p", { class: "muted", text: "Carregando…" })]
        : lista.length === 0 ? [el("p", { class: "muted", text: "Nenhuma tarefa para hoje." })]
        : [el("ul", { class: "rotina-tarefas-lista" }, lista.map((t) => {
            // a tarefa em foco usa o status da tela (muda na hora ao iniciar/concluir)
            const st = t.id === cliente.id && !cliente.analise_feita ? { tipo: cliente.status_tipo, nome: STATUS[cliente.status_tipo] || cliente.status_nome } : { tipo: t.status_tipo, nome: t.status_nome };
            const feita = st.tipo === "fechado";
            const certo = el("button", { class: "rotina-tarefa-certo" + (feita ? " is-feita" : ""), type: "button", "data-acao": "concluir-tarefa", "data-tarefa": t.id,
              disabled: feita || !liberado, title: feita ? "Concluída" : liberado ? "Concluir tarefa" : "Clique em Iniciar para liberar", "aria-label": feita ? "Concluída" : "Concluir tarefa" });
            certo.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
            // botao de mais: detalhes da tarefa (guardados na descricao), pedido do dono 23/11/2026
            const mais = el("button", { class: "rotina-tarefa-mais", type: "button", "data-acao": "detalhe-tarefa", "data-tarefa": t.id, title: t.descricao ? "Editar detalhes" : "Adicionar detalhes", "aria-label": t.descricao ? "Editar detalhes" : "Adicionar detalhes" });
            mais.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="6" x2="12" y2="18"/><line x1="6" y1="12" x2="18" y2="12"/></svg>';
            return el("li", { class: "rotina-tarefa" + (t.id === cliente.id ? " is-foco" : "") + (feita ? " is-feita" : "") }, [
              el("span", { class: "rotina-tarefa-texto" }, [
                (() => {
                  // "Revisar Cliente - Nome": so a acao em caixa alta e negrito; o nome do cliente fica normal (pedido do dono 01/12/2026)
                  const i = t.titulo.indexOf(" - ");
                  return i > 0 ? el("span", {}, [el("span", { class: "rotina-tarefa-titulo", text: t.titulo.slice(0, i) }), el("span", { text: t.titulo.slice(i) })])
                    : el("span", { class: "rotina-tarefa-titulo", text: t.titulo });
                })(),
                t.prazo ? el("small", { class: "muted", text: t.prazo.slice(8, 10) + "/" + t.prazo.slice(5, 7) }) : null,
                t.descricao ? el("small", { class: "rotina-tarefa-detalhe", text: t.descricao }) : null,
              ].filter(Boolean)),
              el("span", { class: "rotina-tarefa-fim" }, [pedidoDe(t), mais, el("span", { class: "pilula is-" + st.tipo, text: st.nome }), certo].filter(Boolean)),
            ]);
          }))];
      const antiga = lado.querySelector(".rotina-tarefas-lista");
      const rolagem = antiga ? antiga.scrollTop : null;
      lado.replaceChildren(titulo(), ...itens);
      // mostra no maximo 3 tarefas; as demais aparecem rolando a lista (pedido do dono)
      const ul = lado.querySelector(".rotina-tarefas-lista");
      if (!ul || ul.children.length <= 3) return;
      ul.style.maxHeight = (ul.children[3].offsetTop - ul.children[0].offsetTop) + "px";
      const emFoco = ul.querySelector(".is-foco");
      ul.scrollTop = rolagem !== null ? rolagem : (emFoco ? emFoco.offsetTop - ul.children[0].offsetTop : 0);
    };
    if (!cliente.cliente_id) return desenhar([]);
    // mostra o que ja tem na hora e busca de novo quando a Rotina recarregou (sem piscar "Carregando…")
    const id = cliente.cliente_id;
    const guardada = state.tarefasCliente[id];
    desenhar(guardada ? guardada.lista : null);
    if (guardada && !guardada.velha) return;
    try {
      state.tarefasCliente[id] = { lista: (await chamar("GET", "/api/tarefas?cliente_id=" + id)).tarefas || [], velha: false };
    } catch (e) {
      if (!guardada && lado.isConnected) lado.replaceChildren(titulo(), el("p", { class: "muted", text: "Não foi possível carregar as tarefas." }));
      return;
    }
    if (lado.isConnected) desenhar(state.tarefasCliente[id].lista);
  }

  // 75 -> "1 min", 3900 -> "1h 05min"
  const duracao = (seg) => {
    const min = Math.max(0, Math.round(seg / 60));
    if (min < 1) return "< 1 min";
    if (min < 60) return min + " min";
    return Math.floor(min / 60) + "h " + String(min % 60).padStart(2, "0") + "min";
  };

  function clientes() {
    const partes = [cabecalho("clientes", "h2", null)];
    TURNOS.forEach(([t, rotulo]) => {
      const lista = clientesDo(t);
      partes.push(el("div", { class: "rotina-grupo", "data-grupo-turno": t }, [
        el("div", { class: "rotina-grupo-topo", "data-turno": t, text: rotulo }),
        ...(lista.length ? lista.map((c) => el("button", { class: "rotina-cliente" + (c.id === state.foco && t === state.turno ? " is-foco" : "") + (c.status_tipo === "fechado" ? " is-concluido" : ""), type: "button", "data-cliente": c.id, "data-turno": t }, [
          el("span", { class: "rotina-alca", title: "Arraste para mudar a ordem ou o período", "aria-hidden": "true" }, [el("i"), el("i"), el("i"), el("i"), el("i"), el("i")]),
          el("span", { class: "rotina-cliente-nome", text: c.cliente_nome || c.titulo }),
          c.outras > 0 ? el("span", { class: "rotina-cliente-mais", title: "Tarefas deste cliente hoje", text: "+" + c.outras + (c.outras > 1 ? " tarefas" : " tarefa") }) : null,
          // tempo de execucao (do Iniciar ate concluir; em andamento conta ate agora) e "OK" no lugar de "Concluido" (pedido do dono, 24/11/2026)
          c.tempo_seg != null ? el("span", { class: "rotina-cliente-tempo" + (c.status_tipo === "fechado" ? " is-ok" : ""), title: c.status_tipo === "fechado" ? "Tempo de execução" : "Em execução há", text: "⏱ " + duracao(c.tempo_seg) }) : null,
          el("span", { class: "rotina-cliente-status" }, [el("i", { class: "ponto", cor: c.status_tipo === "fechado" ? "var(--verde)" : c.status_tipo === "andamento" ? "var(--acento-2)" : "var(--muted)" }), el("span", { text: c.status_tipo === "fechado" ? "OK" : STATUS[c.status_tipo] })]),
        ])) : [el("p", { class: "rotina-cliente-vazio", text: "Sem clientes" })]),
      ]));
    });
    ui.clientes.replaceChildren(...partes);
  }

  function renderizar() {
    if (!state.dados || state.arrastando) return;
    escolherFoco();
    // quem estava sendo digitado continua com o cursor depois de redesenhar (a Rotina recarrega a cada minuto)
    const ativo = document.activeElement && ["rotinaNota", "rotinaEditar", "rotinaAddTexto", "rotinaCabNome"].includes(document.activeElement.id) ? document.activeElement.id : null;
    topo();
    checklist();
    foco();
    clientes();
    // menu dos tres pontinhos em lista: se nao couber embaixo dentro do bloco, abre para cima
    const menu = ui.checklist.querySelector(".rotina-menu");
    if (menu && menu.getBoundingClientRect().bottom > ui.checklist.getBoundingClientRect().bottom - 4) menu.classList.add("para-cima");
    if (ativo) { const campo = $(ativo); if (campo) { campo.focus(); campo.setSelectionRange(campo.value.length, campo.value.length); } }
  }

  // ---------- eventos ----------
  raiz.addEventListener("click", async (event) => {
    if (!state.dados) return;
    const ir = event.target.closest(".ir-turno");
    if (ir) { state.turno = ir.dataset.irTurno; state.foco = null; return renderizar(); }
    const turno = event.target.closest(".turno");
    if (turno) { state.turno = turno.dataset.turno; state.foco = null; return renderizar(); }
    const cli = event.target.closest(".rotina-cliente");
    if (cli) { state.turno = cli.dataset.turno; state.foco = parseInt(cli.dataset.cliente, 10); return renderizar(); }
    const cab = event.target.closest("[data-cab]");
    if (cab) {
      const bloco = cab.dataset.bloco;
      const tipo = cab.dataset.cab;
      if (tipo === "menu") { state.cabMenu = state.cabMenu === bloco ? null : bloco; state.cabCores = bloco === "foco" ? "foco" : null; return renderizar(); }
      if (tipo === "cores") { state.cabCores = bloco; return renderizar(); }
      state.cabMenu = null; state.cabCores = null;
      if (tipo === "editar") {
        state.cabEditando = bloco; state.cabTexto = ((state.dados.cabecalhos || {})[bloco] || {}).nome || PADRAO_CAB[bloco];
        renderizar(); const c = $("rotinaCabNome"); if (c) { c.focus(); c.select(); } return;
      }
      if (tipo === "cor") return salvarCabecalho(bloco, { cor: cab.dataset.cor });
      if (tipo === "salvar-nome") { const nome = state.cabTexto.trim(); if (!nome) { toast("Escreva o nome do cabeçalho.", true); return; } state.cabEditando = null; return salvarCabecalho(bloco, { nome }); }
      return;
    }
    if (state.cabMenu !== null) { state.cabMenu = null; state.cabCores = null; renderizar(); }
    const check = event.target.closest("[data-check]");
    // clique fora do menu dos tres pontinhos fecha o menu
    if (state.menuItem !== null && (!check || !["menu", "editar", "excluir"].includes(check.dataset.check))) { state.menuItem = null; renderizar(); }
    if (check) {
      const tipo = check.dataset.check;
      if (tipo === "ver-todos") { state.checklistTodos = !state.checklistTodos; return renderizar(); }
      if (tipo === "abrir-novo") { state.adicionando = true; renderizar(); const c = $("rotinaAddTexto"); if (c) c.focus(); return; }
      if (tipo === "fechar-novo") { state.adicionando = false; state.addTexto = ""; return renderizar(); }
      if (tipo === "salvar-novo") return salvarNovo(check);
      const item = check.closest(".rotina-item");
      const tarefa = item && tarefaPorId(parseInt(item.dataset.item, 10));
      if (!tarefa) return;
      if (tipo === "menu") { state.menuItem = state.menuItem === tarefa.id ? null : tarefa.id; return renderizar(); }
      state.menuItem = null;
      if (tipo === "excluir") return excluirItem(tarefa);
      if (tipo === "editar") { state.editando = tarefa.id; state.editTexto = tarefa.titulo; renderizar(); const c = $("rotinaEditar"); if (c) { c.focus(); c.select(); } return; }
      if (tipo === "cancelar") { state.editando = null; return renderizar(); }
      if (tipo === "salvar-nome") return salvarNome(tarefa);
      if (tipo === "concluir") return acao(tarefa, tarefa.status_tipo === "fechado" ? "aberto" : "fechado", tarefa.status_tipo === "fechado" ? "reabrir" : "concluir");
      return;
    }
    const botao = event.target.closest("[data-acao]");
    if (!botao) return;
    if (botao.dataset.acao === "gerar") {
      botao.disabled = true;
      try { await chamar("POST", "/api/rotina/gerar", {}); toast("Rotina de hoje gerada."); await carregar(false); } catch (e) { toast(e.message, true); botao.disabled = false; }
      return;
    }
    const c = clientesDo(state.turno).find((x) => x.id === state.foco);
    if (!c) return;
    if (botao.dataset.acao === "abrir-cliente") return abrirFicha(c);
    if (botao.dataset.acao === "nova-tarefa") return criarTarefa(c, botao);
    if (botao.dataset.acao === "concluir") { acao(c, "fechado", "concluir"); toast("Análise registrada."); }
    if (botao.dataset.acao === "detalhe-tarefa") return abrirDetalhe(c, parseInt(botao.dataset.tarefa, 10));
    if (botao.dataset.acao === "concluir-tarefa") return concluirTarefaCliente(c, parseInt(botao.dataset.tarefa, 10));
    if (botao.dataset.acao === "iniciar") acao(c, "andamento", "iniciar");
    if (botao.dataset.acao === "reabrir") acao(c, "aberto", "reabrir");
  });

  raiz.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && state.menuItem !== null) { state.menuItem = null; renderizar(); return; }
    if (event.key === "Escape" && state.cabMenu !== null) { state.cabMenu = null; state.cabCores = null; renderizar(); return; }
    if (event.target.id === "rotinaCabNome") {
      if (event.key === "Escape") { state.cabEditando = null; renderizar(); return; }
      if (event.key === "Enter") { event.preventDefault(); const b = raiz.querySelector('[data-cab="salvar-nome"]'); if (b) b.click(); }
      return;
    }
    if (event.target.id === "rotinaEditar" || event.target.id === "rotinaAddTexto") {
      const editar = event.target.id === "rotinaEditar";
      if (event.key === "Escape") { if (editar) state.editando = null; else { state.adicionando = false; state.addTexto = ""; } renderizar(); return; }
      if (event.key !== "Enter") return;
      event.preventDefault();
      if (editar) { const t = tarefaPorId(state.editando); if (t) salvarNome(t); } else { const b = raiz.querySelector('[data-check="salvar-novo"]'); if (b) salvarNovo(b); }
      return;
    }
    if (event.key !== "Enter" || event.target.id !== "rotinaNota") return;
    event.preventDefault();
    const c = clientesDo(state.turno).find((x) => x.id === state.foco);
    const botao = raiz.querySelector('[data-acao="nova-tarefa"]');
    if (c && botao) criarTarefa(c, botao);
  });
  raiz.addEventListener("input", (event) => {
    if (event.target.id === "rotinaNota") state.nota = event.target.value;
    if (event.target.id === "rotinaEditar") state.editTexto = event.target.value;
    if (event.target.id === "rotinaAddTexto") state.addTexto = event.target.value;
    if (event.target.id === "rotinaCabNome") state.cabTexto = event.target.value;
  });
  raiz.addEventListener("change", (event) => { if (event.target.id === "rotinaAddTurno") state.addTurno = event.target.value; });
  if (ui.gestor) ui.gestor.addEventListener("change", () => { state.dados = null; state.foco = null; carregar(false); carregarMetas(); });

  carregar(false);
  carregarMetas();
  // "tudo em tempo real" (pedido do dono, 24/11/2026): busca as mudancas a cada 15 segundos e na hora em que a ficha
  // aberta em janela salva algo; ao voltar para a aba, atualiza tambem
  // ---------- arrastar clientes pelos 6 pontinhos: muda a ordem e o periodo (Manha, Tarde, Fechamento) ----------
  const soltarLinha = () => { if (state.arrastando) { state.arrastando.classList.remove("arrastando"); state.arrastando.draggable = false; } state.arrastando = null; };
  ui.clientes.addEventListener("pointerdown", (ev) => { const alca = ev.target.closest(".rotina-alca"); if (alca) alca.closest(".rotina-cliente").draggable = true; });
  ui.clientes.addEventListener("pointerup", (ev) => { const linha = ev.target.closest(".rotina-cliente"); if (linha && !state.arrastando) linha.draggable = false; });
  ui.clientes.addEventListener("dragstart", (ev) => {
    const linha = ev.target.closest && ev.target.closest(".rotina-cliente");
    if (!linha || !linha.draggable) return ev.preventDefault();
    state.arrastando = linha;
    state.arrastoDe = linha.closest("[data-grupo-turno]").dataset.grupoTurno;
    state.arrastoOrdem = ordemAtual();
    linha.classList.add("arrastando");
    ev.dataTransfer.effectAllowed = "move";
    ev.dataTransfer.setData("text/plain", linha.dataset.cliente);
  });
  ui.clientes.addEventListener("dragover", (ev) => {
    const grupo = ev.target.closest("[data-grupo-turno]");
    const linha = state.arrastando;
    if (!grupo || !linha) return;
    ev.preventDefault();
    ev.dataTransfer.dropEffect = "move";
    const depois = [...grupo.querySelectorAll(".rotina-cliente")].find((x) => x !== linha && ev.clientY < x.getBoundingClientRect().top + x.getBoundingClientRect().height / 2);
    if (depois) { if (depois.previousElementSibling !== linha) grupo.insertBefore(linha, depois); }
    else if (grupo.lastElementChild !== linha) grupo.appendChild(linha);
  });
  ui.clientes.addEventListener("drop", (ev) => { if (state.arrastando) ev.preventDefault(); });
  ui.clientes.addEventListener("dragend", async () => {
    const linha = state.arrastando;
    if (!linha) return;
    const para = linha.closest("[data-grupo-turno]").dataset.grupoTurno;
    const de = state.arrastoDe;
    soltarLinha();
    const ordem = ordemAtual();
    if (JSON.stringify(ordem) === JSON.stringify(state.arrastoOrdem)) return;
    // a tela ja mostra a nova ordem: atualiza os dados na hora e grava no servidor
    const itens = {};
    TURNOS.forEach(([t]) => clientesDo(t).forEach((c) => { itens[c.id] = c; }));
    TURNOS.forEach(([t]) => { const d = dia().turnos[t]; if (d) d.clientes = ordem[t].map((id) => itens[id]).filter(Boolean); });
    state.versao++;
    state.pendentes++;
    renderizar();
    try {
      for (const t of new Set([de, para])) await chamar("POST", "/api/rotina/ordem", { turno: t, ids: ordem[t] });
    } catch (e) {
      toast(e.message, true);
    } finally {
      state.pendentes--;
    }
    carregar(true);
  });
  function ordemAtual() {
    const ordem = {};
    ui.clientes.querySelectorAll("[data-grupo-turno]").forEach((g) => { ordem[g.dataset.grupoTurno] = [...g.querySelectorAll(".rotina-cliente")].map((x) => parseInt(x.dataset.cliente, 10)); });
    return ordem;
  }

  setInterval(() => { if (!document.hidden) carregar(true); }, 15000);
  // o Quadro (tarefas.js) avisa quando marca um item: a gamificacao do topo atualiza na hora
  document.addEventListener("rotina-atualizar", () => { carregar(true); carregarMetas(); });
  // Metas: o resumo volta a cada 60 s (pontos que chegam pelo tick, como pedidos de criativo e decisoes da Analise)
  setInterval(() => { if (!document.hidden) carregarMetas(); }, 60000);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) carregar(true); });
  window.Rotina.recarregarRotina = () => carregar(true);
})();
