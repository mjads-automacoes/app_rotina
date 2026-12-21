<?php
/** @var Request $r @var array $usuario @var string $hoje */
// Perfil do Instagram (21/12/2026): todo cliente novo recebe a bio, o nome, os links e os ajustes do perfil, já escritos pelo escritório.
// Mesma tela do Perfil Google (google.js), a partir de /api/instagram. O gestor copia cada item, aplica no Instagram, marca e clica Apliquei.
?>
<section id="instagram" class="sites google" data-perfil-api="/api/instagram" data-perfil-onde="Instagram" data-perfil-nome="Perfil Instagram" data-sem-marcar="antes" data-papel="<?= e((string) $usuario['papel']) ?>" data-hoje="<?= e($hoje) ?>">
  <header class="pagina-topo">
    <div>
      <h1>Perfil Instagram</h1>
      <p class="muted">Todo cliente novo tem o Instagram ajustado em até 3 dias úteis. O escritório escreve a bio, o nome e os links; você copia cada item, aplica no Instagram, marca o que fez e clica <strong>Apliquei</strong>. O escritório confere pela API e fecha o cartão quando tudo estiver marcado.</p>
    </div>
    <label class="sites-todos">
      <input type="checkbox" id="instagramTodos" data-todos> <span>Mostrar "Não fazer"</span>
    </label>
  </header>

  <div class="sites-legenda muted" aria-hidden="true">
    <span class="sites-prazo is-verde">3+ dias</span>
    <span class="sites-prazo is-amarelo">até 2 dias</span>
    <span class="sites-prazo is-vermelho">atrasado</span>
    <span class="sites-prazo is-pausado">pausado (falta acesso ao Instagram)</span>
  </div>

  <div id="instagramAdmin" class="google-admin" data-admin hidden></div>

  <div id="instagramQuadro" class="kanban sites-quadro" data-quadro aria-live="polite">
    <p class="muted">Carregando…</p>
  </div>
</section>
