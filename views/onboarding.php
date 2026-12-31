<?php
/** @var Request $r @var array $usuario @var array $quadro @var int $abrir @var array $planos @var array $gestores */
// Aba Onboarding (pedido do dono 02/12/2026): Agendar Onboarding -> Agendado -> Feito. Acoes no onboarding.js.
$colunas = [
    'agendar' => ['Agendar Onboarding', '#8f99a3', 'Clientes novos sem reunião marcada'],
    'agendado' => ['Agendado', '#3b82f6', 'Reunião marcada'],
    'feito' => ['Feito', '#2ecc71', 'Tarefas do início com o gestor (últimos 30 dias)'],
];
$quando = static fn (?string $d): string => $d === null ? '' : date(strlen($d) > 10 ? 'd/m · H:i' : 'd/m', (int) strtotime($d));
?>
<section id="onboarding" data-abrir="<?= (int) $abrir ?>" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>">
  <script type="application/json" id="onbOpcoes"><?= json_encode(['planos' => array_map(static fn (array $x): array => ['id' => (string) $x['id'], 'nome' => (string) $x['nome']], $planos),
      'gestores' => array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => (string) $x['nome']], $gestores)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <header class="pagina-topo">
    <div>
      <h1>Onboarding</h1>
      <p class="muted">Cliente novo entra aqui. Clique no cartão para colar as anotações da reunião: no <strong>Feito</strong>, elas preenchem a ficha do cliente. O Feito também cria as tarefas do início, coloca o cliente nas esteiras e ele aparece em Clientes.</p>
    </div>
    <div class="onb-topo-acoes">
      <button type="button" class="btn btn-primario" data-onb="novo">+ Cliente novo</button>
      <?php if ($usuario['papel'] === 'admin'): ?><button type="button" class="btn btn-contorno" data-onb="webhook" title="Link para o ClickUp mandar clientes novos direto para cá">🔗 Webhook do ClickUp</button><?php endif; ?>
      <label class="busca onb-busca"><?= icone('busca') ?><input type="search" id="onbBusca" placeholder="Buscar cliente" aria-label="Buscar cliente no Onboarding" autocomplete="off"></label>
    </div>
  </header>

  <div class="kanban esteira-quadro onb-quadro">
    <?php foreach ($colunas as $col => [$nome, $cor, $dica]): $itens = $quadro[$col]; ?>
      <section class="kanban-coluna esteira-coluna" data-coluna="<?= e($col) ?>" data-col-cor="<?= e($cor) ?>">
        <header class="kanban-topo"><span class="kanban-ponto"></span><strong><?= e($nome) ?></strong><span class="kanban-qtd"><?= count($itens) ?></span></header>
        <div class="kanban-cartoes">
          <?php foreach ($itens as $c): ?>
            <article class="cartao esteira-card onb-card" draggable="<?= $col === 'feito' ? 'false' : 'true' ?>" data-id="<?= (int) $c['id'] ?>" data-coluna="<?= e($col) ?>" data-nome="<?= e($c['nome']) ?>" data-data="<?= e((string) $c['data']) ?>">
              <?php if ($col === 'feito'): ?>
                <a class="cliente-nome onb-abrir" href="/clientes/<?= (int) $c['id'] ?>"><?= e($c['nome']) ?></a>
                <?php if ($usuario['papel'] === 'admin'): ?>
                <details class="onb-pontos">
                  <summary class="btn btn-icone btn-mini" title="Mais opções" aria-label="Mais opções de <?= e($c['nome']) ?>">⋮</summary>
                  <div class="onb-pontos-menu" role="menu">
                    <button type="button" role="menuitem" data-onb="voltar">↩️ Voltar para Agendar</button>
                  </div>
                </details>
                <?php endif; ?>
              <?php else: ?>
                <button type="button" class="cliente-nome onb-abrir" data-onb="abrir"><?= e($c['nome']) ?></button>
                <details class="onb-pontos">
                  <summary class="btn btn-icone btn-mini" title="Mais opções" aria-label="Mais opções de <?= e($c['nome']) ?>">⋮</summary>
                  <div class="onb-pontos-menu" role="menu">
                    <button type="button" role="menuitem" data-onb="editar">✏️ Editar</button>
                    <button type="button" role="menuitem" class="is-perigo" data-onb="excluir">🗑️ Excluir</button>
                  </div>
                </details>
              <?php endif; ?>
              <span class="muted esteira-resp"><?= e($c['gestor']) ?></span>
              <?php if (!empty($c['lendo'])): ?><span class="esteira-linha"><span class="esteira-selo">⏳ escritório lendo</span></span><?php endif; ?>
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
                <span class="onb-acoes"><button type="button" class="btn btn-contorno btn-mini" data-onb="abrir">Ver cartão</button></span>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
          <?php if ($itens === []): ?><p class="kanban-vazio muted"><?= e($dica) ?></p><?php endif; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
  <?php if ($abrir > 0): ?><span hidden data-abrir="<?= (int) $abrir ?>"></span><?php endif; ?>
  <div class="gaveta-fundo" id="gavetaFundo" hidden></div>
  <aside class="gaveta gaveta-larga" id="gaveta" hidden aria-label="Cartão de onboarding"></aside>
</section>
