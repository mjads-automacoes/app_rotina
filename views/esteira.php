<?php
/** @var Request $r @var array $usuario @var string $tipo @var array $colunas @var array $pessoas @var array $faltando @var DateTimeImmutable $hoje */
// Esteira (mapa do dono, 02/12/2026): Social Media (aba Designer) ou Video Maker. O quadro e desenhado pelo esteira.js.
$admin = $usuario['papel'] === 'admin';
$titulo = $tipo === 'social' ? 'Designer' : 'Video Maker';
$diaHoje = (int) $hoje->format('N') <= 5 ? Rotina::DIAS[(int) $hoje->format('N') - 1] : '';
?>
<section id="esteira" data-tipo="<?= e($tipo) ?>" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-hoje="<?= e($diaHoje) ?>">
  <header class="pagina-topo">
    <div>
      <h1><?= e($titulo) ?></h1>
      <p class="muted"><?= e(Esteira::TIPOS[$tipo]) ?><?= $tipo === 'social' ? ' · cliente novo começa em Re-Branding; toda semana, no dia do cliente, o aprovado volta para "A fazer"' : '' ?></p>
    </div>
    <div class="topo-acoes">
      <?php if ($admin || count($pessoas) > 1): ?>
        <select id="esteiraPessoa" class="campo-curto" aria-label="Responsável">
          <option value="">Todas as pessoas</option>
          <?php foreach ($pessoas as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e((string) $p['nome']) ?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
      <?php if ($admin && $faltando !== []): ?>
        <button class="btn btn-primario" type="button" id="esteiraPuxar" title="<?= e(implode(', ', array_column($faltando, 'nome'))) ?>">Puxar <?= count($faltando) ?> cliente(s) pelos entregáveis</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($admin && $pessoas === []): ?>
    <div class="aviso aviso-info">Ninguém da equipe tem a aba <strong><?= e($titulo) ?></strong> liberada. Crie a conta do <?= $tipo === 'social' ? 'designer' : 'video maker' ?> na aba Equipe e marque a aba <?= e($titulo) ?> para ela; os clientes passam a ser divididos entre essas pessoas.</div>
  <?php endif; ?>

  <section class="esteira-hoje cartao" id="esteiraHoje" aria-label="Clientes de hoje"></section>
  <div class="kanban esteira-quadro" id="esteiraQuadro" aria-live="polite"></div>

  <div class="gaveta-fundo" id="gavetaFundo" hidden></div>
  <aside class="gaveta" id="gaveta" hidden aria-label="Cliente na esteira"></aside>
</section>
