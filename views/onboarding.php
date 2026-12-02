<?php
/** @var Request $r @var array $usuario @var array $quadro */
// Aba Onboarding (pedido do dono 02/12/2026): Agendar Onboarding -> Agendado -> Feito. Acoes no onboarding.js.
$colunas = [
    'agendar' => ['Agendar Onboarding', '#8f99a3', 'Clientes novos sem reunião marcada'],
    'agendado' => ['Agendado', '#3b82f6', 'Reunião marcada'],
    'feito' => ['Feito', '#2ecc71', 'Tarefas do início com o gestor (últimos 30 dias)'],
];
$quando = static fn (?string $d): string => $d === null ? '' : date(strlen($d) > 10 ? 'd/m · H:i' : 'd/m', (int) strtotime($d));
?>
<section id="onboarding">
  <header class="pagina-topo">
    <div>
      <h1>Onboarding</h1>
      <p class="muted">Arraste o cliente: <strong>Agendado</strong> pede a data da reunião; <strong>Feito</strong> cria as tarefas do início para o gestor (a depender do entregável) e coloca o cliente nas esteiras.</p>
    </div>
  </header>

  <div class="kanban esteira-quadro onb-quadro">
    <?php foreach ($colunas as $col => [$nome, $cor, $dica]): $itens = $quadro[$col]; ?>
      <section class="kanban-coluna esteira-coluna" data-coluna="<?= e($col) ?>" data-col-cor="<?= e($cor) ?>">
        <header class="kanban-topo"><span class="kanban-ponto"></span><strong><?= e($nome) ?></strong><span class="kanban-qtd"><?= count($itens) ?></span></header>
        <div class="kanban-cartoes">
          <?php foreach ($itens as $c): ?>
            <article class="cartao esteira-card onb-card" draggable="<?= $col === 'feito' ? 'false' : 'true' ?>" data-id="<?= (int) $c['id'] ?>" data-coluna="<?= e($col) ?>" data-nome="<?= e($c['nome']) ?>" data-data="<?= e((string) $c['data']) ?>">
              <a class="cliente-nome" href="/clientes/<?= (int) $c['id'] ?>"><?= e($c['nome']) ?></a>
              <span class="muted esteira-resp"><?= e($c['gestor']) ?></span>
              <?php if ($col === 'agendado'): ?>
                <span class="esteira-linha"><span class="esteira-selo is-link">📅 <?= e($quando($c['data'])) ?></span></span>
                <span class="onb-acoes"><button type="button" class="btn btn-contorno btn-mini" data-onb="agendar">Mudar data</button><button type="button" class="btn btn-primario btn-mini" data-onb="feito">✓ Feito</button></span>
              <?php elseif ($col === 'agendar'): ?>
                <span class="onb-acoes"><button type="button" class="btn btn-contorno btn-mini" data-onb="agendar">📅 Agendar</button></span>
              <?php else: ?>
                <span class="esteira-linha">
                  <span class="esteira-selo<?= $c['concluido'] ? ' is-link' : '' ?>"><?= $c['concluido'] ? '✓ Na rotina' : (int) $c['feitas'] . '/' . (int) $c['tarefas'] . ' tarefas' ?></span>
                  <span class="esteira-selo"><?= e($quando($c['feito_em'])) ?></span>
                </span>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
          <?php if ($itens === []): ?><p class="kanban-vazio muted"><?= e($dica) ?></p><?php endif; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
</section>
