// Clientes em Quadro (kanban: Novo, Ativo, Alerta, Churn) ou Lista. Arrastar um cartao muda a situacao do cliente.
// Pedido do dono, 24/11/2026. A situacao vai para o servidor pelo mesmo salvamento da ficha (POST /api/clientes/{id}).
(function () {
  "use strict";

  const raiz = document.getElementById("clientesLista");
  if (!raiz) return;
  const { toast, chamar, el } = window.Rotina;
  const quadro = document.getElementById("clientesQuadro");
  const tabela = document.getElementById("clientesTabela");
  // colunas vem do servidor (o admin cria e reordena): nome, cor e se entra na rotina
  const NOMES = {};
  const CORES = {};
  const NA_ROTINA = {};
  quadro.querySelectorAll(".kanban-coluna").forEach((c) => { NOMES[c.dataset.situacao] = c.getAttribute("aria-label"); CORES[c.dataset.situacao] = c.dataset.colCor; NA_ROTINA[c.dataset.situacao] = c.dataset.rotina === "1"; });
  const pintar = () => {
    document.querySelectorAll("[data-col-cor]").forEach((n) => n.style.setProperty("--col", n.dataset.colCor));
    tabela.querySelectorAll("[data-selo]").forEach((n) => { const sit = (n.className.match(/selo-(\S+)/) || [])[1]; if (CORES[sit]) n.style.setProperty("--col", CORES[sit]); });
  };
  pintar();
  const botoes = document.querySelectorAll("[data-vista-btn]");

  // ---- Quadro x Lista e colunas recolhidas: salvos na conta de cada pessoa (pedido do dono 30/11/2026)
  let vistaSalva = { vista: "quadro", recolhidas: [] };
  try { vistaSalva = JSON.parse(raiz.dataset.vistaSalva || "{}"); } catch (e) { /* padrao */ }
  const salvarVista = (mudanca) => { chamar("POST", "/api/clientes/vista", mudanca, { silencioso: true }).catch(() => {}); };
  const mostrar = (vista, salvar) => {
    quadro.hidden = vista !== "quadro";
    tabela.hidden = vista !== "lista";
    botoes.forEach((b) => b.classList.toggle("is-ativo", b.dataset.vistaBtn === vista));
    if (salvar) salvarVista({ vista });
  };
  botoes.forEach((b) => b.addEventListener("click", () => mostrar(b.dataset.vistaBtn, true)));
  mostrar(vistaSalva.vista === "lista" ? "lista" : "quadro", false);

  // ---- quadro com a altura da tela: cada coluna rola por dentro, a pagina nao (pedido do dono 30/11/2026)
  const ajustarAltura = () => {
    if (window.innerWidth <= 860) { quadro.style.removeProperty("--kanban-alto"); return; }
    const topo = quadro.getBoundingClientRect().top + window.scrollY;
    const conteudo = quadro.closest(".conteudo");
    const folga = conteudo ? parseFloat(getComputedStyle(conteudo).paddingBottom) || 0 : 0;
    quadro.style.setProperty("--kanban-alto", Math.max(320, window.innerHeight - topo - folga - 4) + "px");
  };
  ajustarAltura();
  window.addEventListener("resize", ajustarAltura);

  // ---- coluna recolhida na vertical ao clicar no cabecalho (pedido do dono 30/11/2026); lembrada neste navegador
  // area onde o cartao cai: a lista de cartoes, ou a coluna inteira quando ela esta recolhida
  const areaSoltar = (alvo) => alvo.closest("[data-soltar]") || (alvo.closest(".kanban-coluna.is-recolhida") || { querySelector: () => null }).querySelector("[data-soltar]");
  let recolhidas = Array.isArray(vistaSalva.recolhidas) ? vistaSalva.recolhidas : [];
  const aplicarRecolhidas = () => quadro.querySelectorAll(".kanban-coluna").forEach((c) => {
    const sim = recolhidas.includes(c.dataset.situacao);
    c.classList.toggle("is-recolhida", sim);
    c.querySelector(".kanban-topo").setAttribute("aria-expanded", sim ? "false" : "true");
  });
  quadro.querySelectorAll(".kanban-topo").forEach((t) => { t.setAttribute("role", "button"); t.tabIndex = 0; t.title = "Clique para recolher ou abrir a coluna"; });
  const alternarColuna = (topo) => {
    const sit = topo.closest(".kanban-coluna").dataset.situacao;
    recolhidas = recolhidas.includes(sit) ? recolhidas.filter((x) => x !== sit) : [...recolhidas, sit];
    salvarVista({ recolhidas });
    aplicarRecolhidas();
  };
  quadro.addEventListener("click", (ev) => {
    const topo = ev.target.closest(".kanban-topo");
    if (topo && !ev.target.closest(".kanban-alca, .kanban-menu-btn, .coluna-editor")) alternarColuna(topo);
  });

  // ---- editar nome e cor da coluna pelos 3 pontinhos (so admin), pedido do dono 01/12/2026
  const CORES_COLUNA = (quadro.dataset.cores || "").split(",").filter(Boolean);
  let editor = null;
  const fecharEditor = () => { if (editor) editor.remove(); editor = null; };
  quadro.addEventListener("click", (ev) => {
    const botao = ev.target.closest("[data-coluna-menu]");
    if (!botao) return;
    ev.preventDefault();
    const col = botao.closest(".kanban-coluna");
    if (editor && editor.parentNode === col.querySelector(".kanban-topo")) { fecharEditor(); return; }
    fecharEditor();
    const { el } = window.Rotina;
    let cor = col.dataset.colCor;
    const nome = el("input", { type: "text", value: col.getAttribute("aria-label"), maxlength: "30", "aria-label": "Nome da coluna", "data-sem-emoji": "" });
    const cores = el("div", { class: "coluna-editor-cores" }, CORES_COLUNA.map((c) => el("button", { type: "button", class: "cor-op" + (c === cor ? " is-sel" : ""), "data-cor": c, title: c, "aria-label": "Cor " + c, cor: c })));
    const salvar = el("button", { type: "button", class: "btn btn-primario btn-mini", text: "Salvar" });
    const cancelar = el("button", { type: "button", class: "btn btn-contorno btn-mini", text: "Cancelar" });
    editor = el("div", { class: "coluna-editor", role: "dialog", "aria-label": "Editar coluna" }, [el("span", { class: "coluna-editor-rotulo", text: "Nome" }), nome, el("span", { class: "coluna-editor-rotulo", text: "Cor" }), cores, el("div", { class: "coluna-editor-acoes" }, [cancelar, salvar])]);
    cores.addEventListener("click", (e) => { const b = e.target.closest("[data-cor]"); if (!b) return; cor = b.dataset.cor; cores.querySelectorAll(".cor-op").forEach((x) => x.classList.toggle("is-sel", x === b)); col.style.setProperty("--col", cor); });
    cancelar.addEventListener("click", () => { col.style.setProperty("--col", col.dataset.colCor); fecharEditor(); });
    const enviar = async () => {
      const sit = col.dataset.situacao;
      try {
        await chamar("POST", "/api/situacoes/" + encodeURIComponent(sit), { nome: nome.value, cor });
        col.setAttribute("aria-label", nome.value.trim());
        col.querySelector(".kanban-topo strong").textContent = nome.value.trim();
        col.dataset.colCor = cor;
        NOMES[sit] = nome.value.trim(); CORES[sit] = cor;
        const grupo = tabela.querySelector('.lista-grupo[data-situacao="' + sit + '"]');
        if (grupo) { grupo.dataset.colCor = cor; const pil = grupo.querySelector(".lista-grupo-pilula"); if (pil) pil.lastChild.textContent = nome.value.trim(); tabela.querySelectorAll(".selo-" + sit).forEach((x) => { x.textContent = nome.value.trim(); }); }
        pintar();
        fecharEditor();
        toast("Coluna atualizada.");
      } catch (e) { toast(e.message, true); }
    };
    salvar.addEventListener("click", enviar);
    nome.addEventListener("keydown", (e) => { if (e.key === "Enter") { e.preventDefault(); enviar(); } if (e.key === "Escape") cancelar.click(); });
    col.querySelector(".kanban-topo").append(editor);
    nome.focus(); nome.select();
  });
  document.addEventListener("click", (ev) => { if (editor && !ev.target.closest(".coluna-editor, [data-coluna-menu]")) { const col = editor.closest(".kanban-coluna"); if (col) col.style.setProperty("--col", col.dataset.colCor); fecharEditor(); } });
  quadro.addEventListener("keydown", (ev) => {
    const topo = ev.target.closest && ev.target.closest(".kanban-topo");
    if (topo && (ev.key === "Enter" || ev.key === " ")) { ev.preventDefault(); alternarColuna(topo); }
  });
  aplicarRecolhidas();

  // ---- contagem de cada coluna (respeita a busca)
  const contar = () => {
    quadro.querySelectorAll(".kanban-coluna").forEach((col) => { col.querySelector("[data-qtd]").textContent = col.querySelectorAll(".cliente-card:not([hidden])").length; });
    tabela.querySelectorAll(".lista-grupo").forEach((g) => {
      const n = g.querySelectorAll("tr[data-id]:not([hidden]):not(.fora-coluna)").length;
      g.querySelector("[data-qtd]").textContent = n;
      g.querySelector(".lista-vazio").hidden = n > 0;
    });
    const ocultos = document.querySelector("[data-ver-ocultas]");
    if (ocultos) ocultos.textContent = (ocultos.getAttribute("aria-pressed") === "true" ? "Esconder desligados (" : "Desligados (") + quadro.querySelectorAll(".kanban-coluna[data-oculta] .cliente-card").length + ")";
  };
  document.addEventListener("clientes-filtrados", contar);
  contar();

  // poe o cartao na coluna em ordem alfabetica
  const colocar = (cartao, area) => {
    const nome = cartao.querySelector(".cliente-nome").textContent.toLocaleLowerCase("pt-BR");
    const depois = [...area.querySelectorAll(".cliente-card")].find((c) => c !== cartao && c.querySelector(".cliente-nome").textContent.toLocaleLowerCase("pt-BR").localeCompare(nome, "pt-BR") > 0);
    area.insertBefore(cartao, depois || area.querySelector(".kanban-vazio"));
  };

  // ---- arrastar e soltar
  let arrastado = null;
  quadro.addEventListener("dragstart", (ev) => {
    const cartao = ev.target.closest(".cliente-card");
    if (!cartao) return;
    arrastado = cartao;
    cartao.classList.add("arrastando");
    ev.dataTransfer.effectAllowed = "move";
    ev.dataTransfer.setData("text/plain", cartao.dataset.id);
  });
  quadro.addEventListener("dragend", () => {
    if (arrastado) arrastado.classList.remove("arrastando");
    arrastado = null;
    quadro.querySelectorAll(".soltar-aqui").forEach((a) => a.classList.remove("soltar-aqui"));
  });
  quadro.addEventListener("dragover", (ev) => {
    const area = areaSoltar(ev.target);
    if (!area || !arrastado) return;
    ev.preventDefault();
    ev.dataTransfer.dropEffect = "move";
    quadro.querySelectorAll(".soltar-aqui").forEach((a) => { if (a !== area) a.classList.remove("soltar-aqui"); });
    area.classList.add("soltar-aqui");
  });
  quadro.addEventListener("dragleave", (ev) => {
    const area = areaSoltar(ev.target);
    if (area && !area.contains(ev.relatedTarget)) area.classList.remove("soltar-aqui");
  });
  quadro.addEventListener("drop", async (ev) => {
    const area = areaSoltar(ev.target);
    if (!area || !arrastado) return;
    ev.preventDefault();
    area.classList.remove("soltar-aqui");
    const cartao = arrastado;
    const origem = cartao.closest("[data-soltar]");
    const destino = area.closest(".kanban-coluna").dataset.situacao;
    if (origem === area) return;
    mover(cartao, area, destino, origem);
  });

  async function mover(cartao, area, destino, origem) {
    colocar(cartao, area);
    contar();
    const linha = tabela.querySelector('tr[data-id="' + cartao.dataset.id + '"]');
    const antes = origem.closest(".kanban-coluna").dataset.situacao;
    // na Lista, a linha muda de grupo (em ordem alfabetica) e o selo muda de cor
    const marcar = (sit) => {
      if (!linha) return;
      const selo = linha.querySelector("[data-selo]");
      selo.className = "selo selo-" + sit; selo.textContent = sit === "desligado" ? "Desligado" : NOMES[sit]; // no selo, so "Desligado" (pedido do dono 01/12/2026) selo.style.setProperty("--col", CORES[sit]);
      const grupo = tabela.querySelector('.lista-grupo[data-situacao="' + sit + '"]');
      const nome = linha.querySelector(".tabela-cliente").textContent.toLocaleLowerCase("pt-BR");
      const depois = [...grupo.querySelectorAll("tr[data-id]")].find((r) => r !== linha && r.querySelector(".tabela-cliente").textContent.toLocaleLowerCase("pt-BR").localeCompare(nome, "pt-BR") > 0);
      grupo.insertBefore(linha, depois || grupo.querySelector(".lista-vazio"));
      contar();
    };
    marcar(destino);
    try {
      await chamar("POST", "/api/clientes/" + cartao.dataset.id, { status: destino });
      toast(cartao.querySelector(".cliente-nome").textContent + " → " + NOMES[destino] + (NA_ROTINA[destino] && !NA_ROTINA[antes] ? " (entra na rotina)" : ""));
    } catch (e) {
      colocar(cartao, origem);
      contar();
      marcar(antes);
      toast(e.message, true);
    }
  }

  // ---- colunas: arrastar pelos 6 pontinhos muda a ordem (so admin, vale para todos); pedido do dono 30/11/2026
  let coluna = null;
  const ordemColunas = () => [...quadro.querySelectorAll(".kanban-coluna")].map((c) => c.dataset.situacao);
  let ordemAntes = null;
  quadro.addEventListener("pointerdown", (ev) => { const alca = ev.target.closest(".kanban-alca"); if (alca) alca.closest(".kanban-coluna").draggable = true; });
  quadro.addEventListener("pointerup", (ev) => { const c = ev.target.closest(".kanban-coluna"); if (c && !coluna) c.draggable = false; });
  quadro.addEventListener("dragstart", (ev) => {
    const c = ev.target.classList && ev.target.classList.contains("kanban-coluna") ? ev.target : null;
    if (!c) return;
    coluna = c;
    ordemAntes = ordemColunas();
    c.classList.add("coluna-arrastando");
    ev.dataTransfer.effectAllowed = "move";
    ev.dataTransfer.setData("text/plain", c.dataset.situacao);
  });
  quadro.addEventListener("dragover", (ev) => {
    if (!coluna) return;
    ev.preventDefault();
    ev.dataTransfer.dropEffect = "move";
    const outras = [...quadro.querySelectorAll(".kanban-coluna")].filter((c) => c !== coluna);
    const depois = outras.find((c) => ev.clientX < c.getBoundingClientRect().left + c.getBoundingClientRect().width / 2);
    const alvo = depois || quadro.querySelector(".kanban-nova");
    if (alvo && coluna.nextElementSibling !== alvo) quadro.insertBefore(coluna, alvo);
    else if (!alvo && quadro.lastElementChild !== coluna) quadro.appendChild(coluna);
  });
  quadro.addEventListener("drop", (ev) => { if (coluna) ev.preventDefault(); });
  quadro.addEventListener("dragend", async () => {
    if (!coluna) return;
    coluna.classList.remove("coluna-arrastando");
    coluna.draggable = false;
    coluna = null;
    const ordem = ordemColunas();
    if (JSON.stringify(ordem) === JSON.stringify(ordemAntes)) return;
    // a Lista acompanha a ordem do quadro
    ordem.forEach((sit) => { const g = tabela.querySelector('.lista-grupo[data-situacao="' + sit + '"]'); if (g) g.parentNode.appendChild(g); });
    try {
      await chamar("POST", "/api/situacoes/ordem", { ids: ordem });
    } catch (e) {
      toast(e.message, true);
    }
  });

  // ---- coluna nova (coluna fina no fim do quadro, so admin)
  const nova = quadro.querySelector(".kanban-nova");
  if (nova) {
    const form = nova.querySelector("[data-nova-coluna-form]");
    const abrir = (sim) => { nova.classList.toggle("is-aberta", sim); form.hidden = !sim; nova.querySelector("[data-nova-coluna]").hidden = sim; if (sim) { form.nome.focus({ preventScroll: true }); requestAnimationFrame(() => { quadro.scrollLeft = quadro.scrollWidth; }); } else form.reset(); };
    nova.querySelector("[data-nova-coluna]").addEventListener("click", () => abrir(true));
    nova.querySelector("[data-nova-coluna-cancelar]").addEventListener("click", () => abrir(false));
    form.addEventListener("keydown", (ev) => { if (ev.key === "Escape") abrir(false); });
    form.addEventListener("submit", async (ev) => {
      ev.preventDefault();
      try {
        await chamar("POST", "/api/situacoes", { nome: form.nome.value });
        window.location.reload();
      } catch (e) {
        toast(e.message, true);
      }
    });
  }

  // para testes e teclado: Rotina.moverCliente(id, situacao)
  window.Rotina.moverCliente = (id, sit) => {
    const cartao = quadro.querySelector('.cliente-card[data-id="' + id + '"]');
    const area = quadro.querySelector('.kanban-coluna[data-situacao="' + sit + '"] [data-soltar]');
    if (cartao && area && cartao.closest("[data-soltar]") !== area) return mover(cartao, area, sit, cartao.closest("[data-soltar]"));
    return Promise.resolve();
  };
  // Shift + rolar o mouse em cima do quadro desliza as colunas para o lado (pedido do dono 01/12/2026)
  const quadroRolagem = document.getElementById("clientesQuadro");
  if (quadroRolagem) quadroRolagem.addEventListener("wheel", (ev) => {
    if (!ev.shiftKey) return;
    const passo = Math.abs(ev.deltaX) > Math.abs(ev.deltaY) ? ev.deltaX : ev.deltaY;
    if (!passo) return;
    ev.preventDefault();
    quadroRolagem.scrollLeft += passo * (ev.deltaMode === 1 ? 40 : 1);
  }, { passive: false });
  // ---- "Desligado da operacao": coluna/grupo oculto; o botao "Desligados (N)" mostra e esconde (pedido do dono 01/12/2026)
  const botaoOcultas = document.querySelector("[data-ver-ocultas]");
  if (botaoOcultas) {
    const qtdOcultos = () => raiz.querySelectorAll('.kanban-coluna[data-oculta] .cliente-card').length;
    botaoOcultas.addEventListener("click", () => {
      const ver = botaoOcultas.getAttribute("aria-pressed") !== "true";
      botaoOcultas.setAttribute("aria-pressed", ver ? "true" : "false");
      raiz.querySelectorAll("[data-oculta]").forEach((n) => { n.hidden = !ver; });
      botaoOcultas.textContent = (ver ? "Esconder desligados (" : "Desligados (") + qtdOcultos() + ")";
    });

  }

  // ---- Lista: grupos recolhidos ao clicar no titulo (salvo na conta) e 6 pontinhos para arrastar o cliente
  // para outro grupo, mudando a situacao (pedido do dono 01/12/2026)
  if (tabela) {
    let listaRecolhidas = Array.isArray(vistaSalva.lista_recolhidas) ? vistaSalva.lista_recolhidas : [];
    const aplicarGrupos = () => tabela.querySelectorAll(".lista-grupo").forEach((g) => {
      const sim = listaRecolhidas.includes(g.dataset.situacao);
      g.classList.toggle("is-recolhido", sim);
      g.querySelector(".lista-grupo-topo").setAttribute("aria-expanded", sim ? "false" : "true");
    });
    const alternarGrupo = (g) => {
      const sit = g.dataset.situacao;
      listaRecolhidas = listaRecolhidas.includes(sit) ? listaRecolhidas.filter((x) => x !== sit) : [...listaRecolhidas, sit];
      aplicarGrupos();
      salvarVista({ lista_recolhidas: listaRecolhidas.length ? listaRecolhidas : "" });
    };
    tabela.addEventListener("click", (ev) => { const topo = ev.target.closest(".lista-grupo-topo"); if (topo) alternarGrupo(topo.closest(".lista-grupo")); });
    tabela.addEventListener("keydown", (ev) => { const topo = ev.target.closest && ev.target.closest(".lista-grupo-topo"); if (topo && (ev.key === "Enter" || ev.key === " ")) { ev.preventDefault(); alternarGrupo(topo.closest(".lista-grupo")); } });
    aplicarGrupos();

    let arrastada = null;
    tabela.addEventListener("pointerdown", (ev) => { const alca = ev.target.closest(".lista-alca"); if (alca) alca.closest("tr").draggable = true; });
    tabela.addEventListener("pointerup", (ev) => { const tr = ev.target.closest("tr[data-id]"); if (tr && !arrastada) tr.draggable = false; });
    tabela.addEventListener("dragstart", (ev) => {
      const tr = ev.target.closest && ev.target.closest("tr[data-id]");
      if (!tr || !tr.draggable) return;
      arrastada = tr;
      tr.classList.add("is-arrastando");
      ev.dataTransfer.effectAllowed = "move";
      ev.dataTransfer.setData("text/plain", tr.dataset.id);
    });
    const limparAlvo = () => tabela.querySelectorAll(".lista-grupo.is-alvo").forEach((g) => g.classList.remove("is-alvo"));
    tabela.addEventListener("dragover", (ev) => {
      if (!arrastada) return;
      const g = ev.target.closest(".lista-grupo");
      if (!g) return;
      ev.preventDefault();
      if (!g.classList.contains("is-alvo")) { limparAlvo(); g.classList.add("is-alvo"); }
    });
    tabela.addEventListener("drop", (ev) => {
      if (!arrastada) return;
      ev.preventDefault();
      const g = ev.target.closest(".lista-grupo");
      if (g && g !== arrastada.closest(".lista-grupo")) window.Rotina.moverCliente(arrastada.dataset.id, g.dataset.situacao);
    });
    tabela.addEventListener("dragend", () => { if (arrastada) { arrastada.classList.remove("is-arrastando"); arrastada.draggable = false; } arrastada = null; limparAlvo(); });
  }

  // ---- Lista: clicar em Dias ou Turno escolhe direto ali (pedido do dono 01/12/2026); salva na hora
  if (tabela) {
    const DIAS = [["segunda", "Seg"], ["terca", "Ter"], ["quarta", "Qua"], ["quinta", "Qui"], ["sexta", "Sex"]];
    const TURNOS = [["manha", "08h · Manhã"], ["tarde", "13h · Tarde"], ["fechamento", "17h · Fechamento"]];
    let caixa = null;
    const fechar = () => { if (caixa) { caixa.remove(); caixa = null; } };
    const textoDias = (lista) => (lista.length ? lista.map((d) => DIAS.find((x) => x[0] === d)[1]).join(" · ") : "sem dia");
    const mostrar = (td, valor) => {
      const tr = td.closest("tr");
      td.dataset.atual = valor;
      const card = quadro.querySelector('.cliente-card[data-id="' + tr.dataset.id + '"] .rodape-linha');
      if (td.dataset.campo === "dias") {
        const lista = valor ? valor.split(",") : [];
        td.textContent = textoDias(lista);
        td.dataset.valores = lista.length ? lista.map((d) => DIAS.find((x) => x[0] === d)[1]).join("|") : "sem dia";
        td.dataset.ordem = lista.length ? DIAS.findIndex((x) => x[0] === lista[0]) : 9;
        if (card) card.children[0].textContent = td.textContent;
      } else {
        td.textContent = (TURNOS.find((x) => x[0] === valor) || [0, ""])[1];
        td.dataset.ordem = Math.max(0, TURNOS.findIndex((x) => x[0] === valor));
        if (card) card.children[1].textContent = td.textContent;
      }
    };
    const PLATS = [["google", "Google Ads"], ["meta", "Meta Ads"]];
    const gestores = JSON.parse(tabela.dataset.gestores || "[]");
    const logos = document.getElementById("logosPlataformas");
    const logo = (p) => { const n = logos && logos.content.querySelector('[data-logo="' + p + '"]'); return n ? n.firstElementChild.cloneNode(true) : null; };
    const mostrarOutros = (td, valor) => {
      const tr = td.closest("tr");
      const card = quadro.querySelector('.cliente-card[data-id="' + tr.dataset.id + '"] .rodape-linha:nth-child(2)');
      td.dataset.atual = valor;
      if (td.dataset.campo === "gestor") {
        const g = gestores.find((x) => String(x.id) === valor);
        td.textContent = g ? g.nome : "Sem responsável";
        tr.dataset.gestor = valor || "0";
        const cartao = quadro.querySelector('.cliente-card[data-id="' + tr.dataset.id + '"]');
        if (cartao) cartao.dataset.gestor = tr.dataset.gestor;
        if (card) card.children[0].textContent = td.textContent;
      } else {
        const lista = valor.split(",").filter(Boolean);
        const vistas = PLATS.filter(([p]) => lista.includes(p));
        td.dataset.valor = vistas.map((x) => x[1]).join(" · ") || "Nenhuma";
        td.dataset.valores = vistas.map((x) => x[1]).join("|") || "Nenhuma";
        const plats = el("span", { class: "plats" }, vistas.map(([p]) => logo(p)));
        td.replaceChildren(plats);
        if (card && card.children[1]) card.children[1].replaceChildren(...vistas.map(([p]) => logo(p)));
      }
    };
    const salvarOutro = async (td, dados, valor) => {
      const antes = td.dataset.atual;
      mostrarOutros(td, valor);
      try { await chamar("POST", "/api/clientes/" + td.closest("tr").dataset.id, dados, { silencioso: true }); }
      catch (e) { mostrarOutros(td, antes); toast(e.message, true); }
    };
    const salvar = async (td, dados, valor) => {
      const antes = td.dataset.atual;
      mostrar(td, valor);
      try { await chamar("POST", "/api/clientes/" + td.closest("tr").dataset.id, dados, { silencioso: true }); }
      catch (e) { mostrar(td, antes); toast(e.message, true); }
    };
    tabela.addEventListener("click", (ev) => {
      const td = ev.target.closest("td.lista-editavel");
      if (!td || (caixa && caixa.contains(ev.target))) return;
      ev.stopPropagation();
      if (caixa && caixa.dataset.de === td.closest("tr").dataset.id + td.dataset.campo) return fechar();
      fechar();
      const campo = td.dataset.campo;
      const ehDias = campo === "dias";
      const atuais = (td.dataset.atual || "").split(",").filter(Boolean);
      const opcao = (texto, sel, fn, extra) => { const b = el("button", { type: "button", class: "lista-esc-op lista-esc-turno" + (sel ? " is-sel" : ""), "aria-pressed": sel ? "true" : "false" }, [extra || null, el("span", { text: texto })]); b.addEventListener("click", fn); return b; };
      const itens = campo === "status"
        ? Object.keys(NOMES).map((sit) => opcao(NOMES[sit], td.dataset.atual === sit, () => { fechar(); if (td.dataset.atual !== sit) { td.dataset.atual = sit; window.Rotina.moverCliente(td.closest("tr").dataset.id, sit); } }, el("span", { class: "lista-esc-bola", cor: CORES[sit] })))
        : campo === "gestor"
        ? [...gestores.map((g) => opcao(g.nome, td.dataset.atual === String(g.id), () => { fechar(); salvarOutro(td, { gestor_id: g.id }, String(g.id)); })),
            opcao("Sem responsável", td.dataset.atual === "0" || td.dataset.atual === "", () => { fechar(); salvarOutro(td, { gestor_id: "" }, "0"); })]
        : campo === "plataformas"
        ? PLATS.map(([p, nome]) => {
            const b = opcao(nome, atuais.includes(p), () => {
              const agora = (td.dataset.atual || "").split(",").filter(Boolean);
              const novas = agora.includes(p) ? agora.filter((x) => x !== p) : [...agora, p];
              b.classList.toggle("is-sel", novas.includes(p));
              salvarOutro(td, novas.length ? { plataformas: novas } : { plataformas_enviado: "1" }, novas.join(","));
            }, logo(p));
            return b;
          })
        : ehDias
        ? DIAS.map(([v, t]) => {
            const b = el("button", { type: "button", class: "lista-esc-op" + (atuais.includes(v) ? " is-sel" : ""), "aria-pressed": atuais.includes(v) ? "true" : "false", text: t });
            b.addEventListener("click", () => {
              const marcados = (td.dataset.atual || "").split(",").filter(Boolean);
              const novos = DIAS.map((d) => d[0]).filter((d) => (d === v ? !marcados.includes(d) : marcados.includes(d)));
              b.classList.toggle("is-sel", novos.includes(v));
              b.setAttribute("aria-pressed", novos.includes(v) ? "true" : "false");
              salvar(td, novos.length ? { dias: novos } : { dias_enviado: "1" }, novos.join(","));
            });
            return b;
          })
        : TURNOS.map(([v, t]) => {
            const b = el("button", { type: "button", class: "lista-esc-op lista-esc-turno" + (td.dataset.atual === v ? " is-sel" : ""), text: t });
            b.addEventListener("click", () => { salvar(td, { turno: v }, v); fechar(); });
            return b;
          });
      const titulo = { dias: "Dias da rotina (clique para marcar ou tirar)", turno: "Turno", status: "Situação", gestor: "Responsável", plataformas: "Plataformas (clique para marcar ou tirar)" }[campo];
      caixa = el("div", { class: "lista-esc" + (ehDias ? "" : " is-turno"), "data-de": td.closest("tr").dataset.id + campo, role: "dialog", "aria-label": titulo },
        [el("small", { class: "muted", text: titulo }), el("div", { class: "lista-esc-ops" }, itens)]);
      document.body.append(caixa);
      const r = td.getBoundingClientRect();
      caixa.style.top = Math.round(r.bottom + 4) + "px";
      caixa.style.left = Math.round(Math.min(r.left, window.innerWidth - caixa.offsetWidth - 12)) + "px";
    });
    document.addEventListener("click", (ev) => { if (caixa && !caixa.contains(ev.target)) fechar(); });
    document.addEventListener("keydown", (ev) => { if (ev.key === "Escape") fechar(); });
    document.addEventListener("scroll", (ev) => { if (caixa && !caixa.contains(ev.target)) fechar(); }, true);
  }

  // ---- Lista: clicar no titulo da coluna abre um filtro rapido (ordenar e escolher valores), pedido do dono 01/12/2026.
  // A ordem e o filtro valem dentro de cada situacao: as linhas nunca saem do grupo delas.
  if (tabela) {
    const cabecas = [...tabela.querySelectorAll("thead th")];
    const filtros = {}; // coluna -> Set de valores aceitos
    let ordem = null; // { col, dir }
    let painel = null;
    const linhas = () => [...tabela.querySelectorAll("tr[data-id]")];
    const valorDe = (tr, col) => { const td = tr.children[col]; if (!td) return "—"; return (td.dataset.valor || td.textContent).trim().replace(/\s+/g, " ") || "—"; };
    // celulas com varios valores (dias, plataformas): cada um vira uma opcao do filtro
    const valoresDe = (tr, col) => { const td = tr.children[col]; return td && td.dataset.valores ? td.dataset.valores.split("|") : [valorDe(tr, col)]; };
    const ORDEM_FIXA = ["Seg", "Ter", "Qua", "Qui", "Sex", "sem dia"];
    const ordemDoValor = (col) => { const m = new Map(); linhas().forEach((tr) => { const td = tr.children[col]; if (td && td.dataset.ordem !== undefined && !td.dataset.valores) { const v = valorDe(tr, col); m.set(v, Math.min(m.get(v) ?? 99, Number(td.dataset.ordem))); } }); return m; };
    const chaveOrdem = (tr, col) => { const td = tr.children[col]; return td && td.dataset.ordem !== undefined ? Number(td.dataset.ordem) : valorDe(tr, col).toLocaleLowerCase("pt-BR"); };

    const aplicar = () => {
      linhas().forEach((tr) => tr.classList.toggle("fora-coluna", Object.entries(filtros).some(([col, aceitos]) => !valoresDe(tr, Number(col)).some((v) => aceitos.has(v)))));
      if (ordem) tabela.querySelectorAll(".lista-grupo").forEach((g) => {
        const rs = [...g.querySelectorAll("tr[data-id]")];
        rs.sort((a, b) => {
          const x = chaveOrdem(a, ordem.col), y = chaveOrdem(b, ordem.col);
          const c = typeof x === "number" && typeof y === "number" ? x - y : String(x).localeCompare(String(y), "pt-BR");
          return (c || valorDe(a, 0).localeCompare(valorDe(b, 0), "pt-BR")) * ordem.dir;
        });
        const vazio = g.querySelector(".lista-vazio");
        rs.forEach((r) => g.insertBefore(r, vazio));
      });
      cabecas.forEach((th, col) => th.classList.toggle("is-filtrada", !!filtros[col] || (ordem && ordem.col === col)));
      document.dispatchEvent(new Event("clientes-filtrados"));
    };

    const fecharPainel = () => { if (painel) { painel.remove(); painel = null; } };
    const abrir = (th, col) => {
      if (painel && painel.dataset.col === String(col)) return fecharPainel();
      fecharPainel();
      const ranks = ordemDoValor(col);
      const rank = (v) => (ORDEM_FIXA.includes(v) ? ORDEM_FIXA.indexOf(v) : ranks.has(v) ? ranks.get(v) : null);
      const valores = [...new Set(linhas().flatMap((tr) => valoresDe(tr, col)))].sort((a, b) => (rank(a) !== null && rank(b) !== null ? rank(a) - rank(b) : a.localeCompare(b, "pt-BR")));
      const aceitos = filtros[col] || new Set(valores);
      const botao = (texto, fn, ativo) => { const b = el("button", { type: "button", class: "colf-ordem" + (ativo ? " is-sel" : ""), text: texto }); b.addEventListener("click", fn); return b; };
      const marcas = valores.map((v) => {
        const cx = el("input", { type: "checkbox", value: v });
        cx.checked = aceitos.has(v);
        cx.addEventListener("change", () => {
          const atual = filtros[col] || new Set(valores);
          cx.checked ? atual.add(v) : atual.delete(v);
          if (atual.size === valores.length) delete filtros[col]; else filtros[col] = atual;
          aplicar();
        });
        return el("label", { class: "colf-op" }, [cx, el("span", { text: v })]);
      });
      const busca = el("input", { type: "search", class: "colf-busca", placeholder: "Procurar…", "data-sem-emoji": "" });
      busca.addEventListener("input", () => { const q = busca.value.toLocaleLowerCase("pt-BR"); marcas.forEach((m) => { m.hidden = q !== "" && !m.textContent.toLocaleLowerCase("pt-BR").includes(q); }); });
      const todos = botao("Todos", () => { delete filtros[col]; marcas.forEach((m) => { m.firstChild.checked = true; }); aplicar(); });
      const nenhum = botao("Nenhum", () => { filtros[col] = new Set(); marcas.forEach((m) => { m.firstChild.checked = false; }); aplicar(); });
      const limpar = botao("Limpar filtro desta coluna", () => { delete filtros[col]; if (ordem && ordem.col === col) ordem = null; aplicar(); fecharPainel(); });
      painel = el("div", { class: "colf-painel", "data-col": String(col), role: "dialog", "aria-label": "Filtro da coluna " + th.textContent.trim() }, [
        el("div", { class: "colf-ordens" }, [
          botao("A → Z", () => { ordem = { col, dir: 1 }; aplicar(); fecharPainel(); }, ordem && ordem.col === col && ordem.dir === 1),
          botao("Z → A", () => { ordem = { col, dir: -1 }; aplicar(); fecharPainel(); }, ordem && ordem.col === col && ordem.dir === -1),
        ]),
        valores.length > 8 ? busca : null,
        el("div", { class: "colf-acoes" }, [todos, nenhum]),
        el("div", { class: "colf-lista" }, marcas),
        limpar,
        el("small", { class: "muted", text: "Vale dentro de cada situação." }),
      ]);
      // fica por cima de tudo (a tabela tem rolagem e cortaria o painel)
      document.body.append(painel);
      const r = th.getBoundingClientRect();
      painel.style.top = Math.round(r.bottom + 4) + "px";
      painel.style.left = Math.round(Math.min(r.left, window.innerWidth - painel.offsetWidth - 12)) + "px";
    };

    cabecas.forEach((th, col) => {
      const rotulo = th.textContent.trim();
      const b = el("button", { type: "button", class: "colf-btn", "aria-haspopup": "dialog", title: "Filtrar e ordenar " + rotulo }, [el("span", { text: rotulo }), el("span", { class: "colf-seta", "aria-hidden": "true", text: "▾" })]);
      b.addEventListener("click", (ev) => { ev.stopPropagation(); abrir(th, col); });
      th.replaceChildren(b);
      th.classList.add("colf-th");
    });
    document.addEventListener("click", (ev) => { if (painel && !painel.contains(ev.target)) fecharPainel(); });
    document.addEventListener("keydown", (ev) => { if (ev.key === "Escape") fecharPainel(); });
    window.addEventListener("resize", fecharPainel);
    document.addEventListener("scroll", (ev) => { if (painel && !painel.contains(ev.target)) fecharPainel(); }, true);
  }
})();
