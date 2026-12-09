<?php
/** @var Request $r @var array $usuario @var string $hoje */
// Esteira de Sites (site automático, 09/12/2026): todo cliente com LP no plano recebe o site em até 7 dias, já rastreado.
// A tela é montada pelo sites.js a partir de /api/sites. O escritório produz e move; o gestor decide pelos botões e responde as pendências.
?>
<section id="sites" class="sites" data-papel="<?= e((string) $usuario['papel']) ?>" data-hoje="<?= e($hoje) ?>">
  <header class="pagina-topo">
    <div>
      <h1>Sites</h1>
      <p class="muted">Todo cliente com site no plano recebe a landing page em até 7 dias, já rastreada. O escritório faz; você decide pelos botões e responde o que faltar.</p>
    </div>
    <label class="sites-todos">
      <input type="checkbox" id="sitesTodos"> <span>Mostrar "Não fazer"</span>
    </label>
  </header>

  <div class="sites-legenda muted" aria-hidden="true">
    <span class="sites-prazo is-verde">3+ dias</span>
    <span class="sites-prazo is-amarelo">até 2 dias</span>
    <span class="sites-prazo is-vermelho">atrasado</span>
    <span class="sites-prazo is-pausado">pausado (esperando dado ou cliente)</span>
  </div>

  <div id="sitesQuadro" class="kanban sites-quadro" aria-live="polite">
    <p class="muted">Carregando…</p>
  </div>
</section>
