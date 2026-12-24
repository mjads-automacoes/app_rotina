// Visao geral (24/12/2026): filtro sem precisar do botao e a dica dos graficos (mouse, toque e teclado).
(function () {
  "use strict";
  const form = document.querySelector(".pn-filtros");
  if (form) {
    form.classList.add("com-js"); // esconde o "Aplicar"
    form.addEventListener("change", () => form.requestSubmit());
  }
  const dica = document.createElement("div");
  dica.className = "gr-dica";
  dica.hidden = true;
  dica.setAttribute("aria-hidden", "true"); // o leitor de tela ja le o aria-label da barra
  document.body.appendChild(dica);
  const mostrar = (alvo) => {
    dica.textContent = alvo.dataset.dica;
    dica.hidden = false;
    const a = alvo.getBoundingClientRect(), d = dica.getBoundingClientRect();
    const x = Math.min(Math.max(8, a.left + a.width / 2 - d.width / 2), document.documentElement.clientWidth - d.width - 8);
    const y = a.top - d.height - 8;
    dica.style.setProperty("left", x + "px");
    dica.style.setProperty("top", (y < 8 ? a.bottom + 8 : y) + "px");
  };
  const esconder = () => { dica.hidden = true; };
  const alvoDe = (e) => (e.target.closest ? e.target.closest("[data-dica]") : null);
  ["pointerover", "focusin"].forEach((t) => document.addEventListener(t, (e) => { const a = alvoDe(e); if (a) mostrar(a); else if (t === "pointerover") esconder(); }));
  document.addEventListener("focusout", esconder);
  window.addEventListener("scroll", esconder, { capture: true, passive: true });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") esconder(); });
})();
