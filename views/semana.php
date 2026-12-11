<?php
/** @var Request $r @var array $usuario */
// Minha semana (11/12/2026): o gestor monta a carteira de clientes por dia (segunda a sexta). A tela é montada pelo semana.js
// a partir de /api/semana; só entra cliente já cadastrado na aba Clientes.
?>
<section id="semana" class="semana" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-gestor="<?= e((string) ($r->query['gestor'] ?? '')) ?>">
  <header class="pagina-topo semana-topo">
    <div>
      <h1 id="semanaTitulo">Minha semana</h1>
      <p class="muted" id="semanaResumo">O turno vale para todos os dias deste cliente.</p>
    </div>
    <div class="semana-topo-direita">
      <?php if ($usuario['papel'] === 'admin'): ?>
        <label class="sr-only" for="semanaGestor">Gestor</label>
        <select id="semanaGestor" class="campo-curto" hidden></select>
      <?php endif; ?>
      <a class="btn btn-contorno" href="/">Voltar para a Rotina</a>
    </div>
  </header>
  <div class="aviso aviso-erro" id="semanaErro" hidden role="alert"></div>
  <section class="cartao semana-semdia" id="semanaSemDia" aria-label="Sem dia"></section>
  <div class="semana-grade" id="semanaGrade" aria-live="polite">
    <p class="muted">Carregando…</p>
  </div>
</section>
