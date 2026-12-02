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

  raiz.addEventListener("click", (ev) => {
    const b = ev.target.closest("[data-onb]");
    if (!b) return;
    const card = b.closest(".onb-card");
    if (b.dataset.onb === "feito") feito(card); else agendar(card);
  });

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
