<?php
/** @var Request $r @var array $usuario @var string $hoje */
// Perfil da Empresa no Google (15/12/2026): todo cliente novo recebe a otimização do perfil, já escrita pelo escritório.
// A tela é montada pelo google.js a partir de /api/google. O gestor copia cada item, aplica no Google, marca o que fez e confirma.
?>
<section id="google" class="sites google" data-perfil-api="/api/google" data-perfil-onde="Google" data-perfil-nome="Perfil Google" data-perfil-modo="1" data-papel="<?= e((string) $usuario['papel']) ?>" data-hoje="<?= e($hoje) ?>">
  <header class="pagina-topo">
    <div>
      <h1>Perfil Google</h1>
      <p class="muted">Todo cliente novo tem o Perfil da Empresa no Google otimizado em até 3 dias úteis. O escritório escreve; você copia cada item, aplica no Google, marca o que fez e clica <strong>Apliquei</strong> e depois <strong>Conferi</strong>.</p>
    </div>
    <label class="sites-todos">
      <input type="checkbox" id="googleTodos" data-todos> <span>Mostrar "Não fazer"</span>
    </label>
  </header>

  <div class="sites-legenda muted" aria-hidden="true">
    <span class="sites-prazo is-verde">3+ dias</span>
    <span class="sites-prazo is-amarelo">até 2 dias</span>
    <span class="sites-prazo is-vermelho">atrasado</span>
    <span class="sites-prazo is-pausado">pausado (falta acesso ao perfil)</span>
  </div>

  <div id="googleAdmin" class="google-admin" data-admin hidden></div>

  <div id="googleQuadro" class="kanban sites-quadro" data-quadro aria-live="polite">
    <p class="muted">Carregando…</p>
  </div>
</section>
