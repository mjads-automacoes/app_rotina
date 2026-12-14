// Metas dos gestores (14/12/2026): partes comuns da faixa da Rotina (rotina.js) e da aba Minhas metas (metas.js).
// Medalhas, números e a comemoração (#metasFesta) ao subir de degrau, igual nos dois lugares.
// Regra da festa: uma vez por degrau por mês por navegador (localStorage metas:degrau:<gestor>:<mes>, guarda o maior
// degrau já visto); a primeira visita do mês só guarda, sem festa. Com prefers-reduced-motion: só o cartão, sem confete.
(function () {
  "use strict";

  const { el } = window.Rotina;
  const MEDALHAS = { bronze: "🥉", prata: "🥈", ouro: "🥇", diamante: "💎" };
  const ORDEM = ["bronze", "prata", "ouro", "diamante"];
  const MESES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];
  const CORES_CONFETE = ["#f5c84c", "#b4c62e", "#d9e86a", "#7de3ff", "#ffffff", "#c98a4b", "#ff3ea5"];
  const calmo = () => !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  const numero = (x) => Math.round(Number(x) || 0).toLocaleString("pt-BR");
  const nomeMes = (mes) => { const [a, m] = String(mes || "").split("-"); return (MESES[Number(m) - 1] || mes) + (a ? " de " + a : ""); };
  const ler = (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } };
  const gravar = (k, v) => { try { localStorage.setItem(k, String(v)); } catch (e) { /* sem localStorage: só não comemora */ } };

  // degrau conquistado no mês = o maior com XP suficiente (mesmo "aguardando a base", que aparece no cartão)
  function conquistado(r) {
    const ok = (r && Array.isArray(r.degraus) ? r.degraus : []).filter((x) => x.atingido);
    return ok.length ? ok[ok.length - 1] : null;
  }

  let festa = null;
  let fechar = null;
  let foco = null; // quem tinha o foco antes da festa: volta para ele ao fechar
  function fecharFesta() {
    if (!festa || festa.hidden) return;
    festa.hidden = true;
    festa.querySelectorAll(".metas-conf").forEach((c) => c.remove());
    document.removeEventListener("keydown", fechar);
    const volta = foco;
    foco = null;
    if (volta && volta.isConnected && typeof volta.focus === "function") volta.focus({ preventScroll: true });
  }

  // tela cheia com a medalha e confete; clique (ou Esc) fecha
  function mostrarFesta(r, degrau) {
    if (!festa) {
      festa = el("div", { id: "metasFesta", class: "metas-festa", role: "dialog", "aria-modal": "true", "aria-labelledby": "metasFestaTitulo", tabindex: "-1", hidden: true });
      festa.addEventListener("click", fecharFesta);
      fechar = (ev) => { if (ev.key === "Escape") fecharFesta(); };
      document.body.append(festa);
    }
    const idx = ORDEM.indexOf(degrau.id);
    const prox = r.proximo && r.proximo.id !== degrau.id ? r.proximo : null;
    festa.className = "metas-festa is-" + degrau.id;
    festa.replaceChildren(el("div", { class: "metas-festa-cartao" }, [
      el("span", { class: "metas-festa-medalha", "aria-hidden": "true", text: MEDALHAS[degrau.id] || "🏅" }),
      el("h2", { id: "metasFestaTitulo", text: "Você chegou no " + degrau.nome.toUpperCase() + "!" }),
      el("p", { class: "metas-festa-info", text: numero(r.xp) + " XP em " + nomeMes(r.mes).split(" de ")[0] + (prox ? " · próximo: " + prox.nome + " " + (MEDALHAS[prox.id] || "") : idx === ORDEM.length - 1 ? " · o degrau mais alto!" : "") }),
      r.aguardando_base ? el("p", { class: "metas-festa-base", text: "Vale quando o obrigatório do mês chegar a " + r.base_minima + "%." }) : null,
      el("small", { class: "metas-festa-dica", text: "Toque para fechar" }),
    ]));
    if (!calmo()) {
      for (let i = 0; i < 90; i++) {
        const c = el("i", { class: "metas-conf", "aria-hidden": "true" });
        c.style.setProperty("--x", (Math.random() * 100).toFixed(1) + "vw");
        c.style.setProperty("--conf", CORES_CONFETE[i % CORES_CONFETE.length]);
        c.style.setProperty("--dur", (1.8 + Math.random() * 1.8).toFixed(2) + "s");
        c.style.setProperty("--atraso", (Math.random() * 0.5).toFixed(2) + "s");
        c.style.setProperty("--giro", (360 + Math.random() * 720).toFixed(0) + "deg");
        festa.append(c);
      }
    }
    if (festa.hidden) foco = document.activeElement !== document.body ? document.activeElement : null;
    festa.hidden = false;
    document.addEventListener("keydown", fechar);
    festa.focus({ preventScroll: true });
  }

  // confere a subida de degrau de um resumo; devolve true se comemorou. eu = quem está logado (só comemora o próprio)
  function checarDegrau(r, eu) {
    if (!r || !Array.isArray(r.degraus) || !r.gestor || !r.mes) return false;
    if (String(r.gestor.id) !== String(eu)) return false;
    const chave = "metas:degrau:" + r.gestor.id + ":" + r.mes;
    const visto = ler(chave);
    const atual = conquistado(r);
    const nivel = atual ? ORDEM.indexOf(atual.id) : -1;
    if (visto === null) { gravar(chave, atual ? atual.id : "nenhum"); return false; }
    if (nivel <= ORDEM.indexOf(visto)) return false; // igual ou caiu: guarda o maior já visto (não comemora de novo)
    gravar(chave, atual.id);
    mostrarFesta(r, atual);
    return true;
  }

  window.RotinaMetas = { MEDALHAS, ORDEM, calmo, numero, nomeMes, conquistado, checarDegrau, mostrarFesta };
})();
