<?php
/** @var Request $r @var array $usuario @var string $hoje */
// Análise do dia (escritório, 04/12/2026): a análise de cada cliente do dia vem do escritório (MCP); a tela é montada pelo analise.js.
$data = (string) ($r->query['data'] ?? $hoje);
?>
<section id="analise" class="analise" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-hoje="<?= e($hoje) ?>" data-data="<?= e($data) ?>" data-gestor="<?= e((string) ($r->query['gestor'] ?? '')) ?>">
  <header class="pagina-topo analise-topo">
    <div>
      <h1 id="analiseTitulo">Análise do dia</h1>
      <p class="muted" id="analiseResumo"></p>
    </div>
    <div class="analise-topo-direita">
      <?php if ($usuario['papel'] === 'admin'): ?>
        <label class="sr-only" for="analiseGestor">Gestor</label>
        <select id="analiseGestor" class="campo-curto" hidden></select>
      <?php endif; ?>
      <span class="muted analise-atualizado" id="analiseAtualizado"></span>
    </div>
  </header>
  <div id="analiseLista" class="analise-lista" aria-live="polite">
    <p class="muted">Carregando…</p>
  </div>
</section>
