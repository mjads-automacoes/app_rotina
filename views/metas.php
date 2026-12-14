<?php
/** @var Request $r @var array $usuario @var array $participantes */
// Minhas metas (14/12/2026): casca da tela. O metas.js monta tudo a partir de /api/metas/resumo, /extrato e /admin.
// Admin: ?gestor= escolhe o participante (mesmo padrão da Minha semana); sem ?gestor=, ele mesmo (se participa) ou o primeiro.
$escolhido = (int) ($r->query['gestor'] ?? $usuario['id']);
?>
<section id="metas" class="metas" data-papel="<?= e((string) $usuario['papel']) ?>" data-gestor="<?= (int) $usuario['id'] ?>" data-eu="<?= (int) $usuario['id'] ?>">
  <header class="pagina-topo">
    <div>
      <h1 id="metasTitulo">Minhas metas</h1>
      <p class="muted" id="metasResumo">Carregando…</p>
    </div>
<?php if ($usuario['papel'] === 'admin'): ?>
    <div>
      <label class="sr-only" for="metasGestor">Gestor</label>
      <select id="metasGestor" class="campo-curto">
<?php foreach ($participantes as $p): ?>
        <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $escolhido ? ' selected' : '' ?>><?= e((string) $p['nome']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
<?php endif; ?>
  </header>
  <div class="aviso aviso-erro" id="metasErro" hidden role="alert"></div>
  <div id="metasConteudo" aria-live="polite"></div>
<?php if ($usuario['papel'] === 'admin'): ?>
  <!-- Painel do admin das metas (Task 9): regras, equipe, churn e pedidos sem vínculo. Vazio até lá. -->
  <div id="metasAdmin" class="metas-admin"></div>
<?php endif; ?>
</section>
