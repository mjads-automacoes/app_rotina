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

  // ---- Quadro x Lista (lembra a escolha neste navegador)
  const mostrar = (vista) => {
    quadro.hidden = vista !== "quadro";
    tabela.hidden = vista !== "lista";
    botoes.forEach((b) => b.classList.toggle("is-ativo", b.dataset.vistaBtn === vista));
    try { localStorage.setItem("rotina_clientes_vista", vista); } catch (e) { /* sem armazenamento */ }
  };
  botoes.forEach((b) => b.addEventListener("click", () => mostrar(b.dataset.vistaBtn)));
  let salva = "quadro";
  try { salva = localStorage.getItem("rotina_clientes_vista") || "quadro"; } catch (e) { /* sem armazenamento */ }
  mostrar(salva === "lista" ? "lista" : "quadro");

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
  let recolhidas = [];
  try { recolhidas = JSON.parse(localStorage.getItem("rotina_colunas_recolhidas") || "[]"); } catch (e) { recolhidas = []; }
  const aplicarRecolhidas = () => quadro.querySelectorAll(".kanban-coluna").forEach((c) => {
    const sim = recolhidas.includes(c.dataset.situacao);
    c.classList.toggle("is-recolhida", sim);
    c.querySelector(".kanban-topo").setAttribute("aria-expanded", sim ? "false" : "true");
  });
  quadro.querySelectorAll(".kanban-topo").forEach((t) => { t.setAttribute("role", "button"); t.tabIndex = 0; t.title = "Clique para recolher ou abrir a coluna"; });
  const alternarColuna = (topo) => {
    const sit = topo.closest(".kanban-coluna").dataset.situacao;
    recolhidas = recolhidas.includes(sit) ? recolhidas.filter((x) => x !== sit) : [...recolhidas, sit];
    try { localStorage.setItem("rotina_colunas_recolhidas", JSON.stringify(recolhidas)); } catch (e) { /* sem armazenamento */ }
    aplicarRecolhidas();
  };
  quadro.addEventListener("click", (ev) => {
    const topo = ev.target.closest(".kanban-topo");
    if (topo && !ev.target.closest(".kanban-alca")) alternarColuna(topo);
  });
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
})();
