// Clientes em Quadro (kanban: Novo, Ativo, Alerta, Churn) ou Lista. Arrastar um cartao muda a situacao do cliente.
// Pedido do dono, 24/11/2026. A situacao vai para o servidor pelo mesmo salvamento da ficha (POST /api/clientes/{id}).
(function () {
  "use strict";

  const raiz = document.getElementById("clientesLista");
  if (!raiz) return;
  const { toast, chamar } = window.Rotina;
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
      const n = g.querySelectorAll("tr[data-id]:not([hidden])").length;
      g.querySelector("[data-qtd]").textContent = n;
      g.querySelector(".lista-vazio").hidden = n > 0;
    });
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
      selo.className = "selo selo-" + sit; selo.textContent = NOMES[sit]; selo.style.setProperty("--col", CORES[sit]);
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
})();
