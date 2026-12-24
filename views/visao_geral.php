<?php
/** @var Request $r @var array $usuario @var array $vg @var array $painel */
// Visao geral (pedido do dono 01/12/2026): resumo simples do que cada pessoa esta fazendo ou deixando de fazer hoje.
$agora = new DateTimeImmutable($vg['agora']);
$res = $vg['resumo'];
$pct = $res['hoje_total'] > 0 ? (int) round($res['hoje_feitos'] * 100 / $res['hoje_total']) : 0;
$souAdmin = $usuario['papel'] === 'admin';
$dias = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
$situacoes = [
    'atrasado' => ['Atrasado', 'is-ruim'],
    'parado' => ['Não começou', 'is-alerta'],
    'andamento' => ['Em andamento', 'is-andamento'],
    'em_dia' => ['Tudo feito', 'is-bom'],
    'sem_tarefas' => ['Sem tarefas hoje', 'is-neutro'],
];
$quando = static function (?string $q) use ($agora): string {
    if ($q === null) {
        return 'nenhuma ainda';
    }
    $d = (new DateTimeImmutable($q))->setTimezone($agora->getTimezone());
    $dias = (int) $agora->setTime(0, 0)->diff($d->setTime(0, 0))->format('%r%a');

    return match (true) {
        $dias === 0 => 'hoje às ' . $d->format('H:i'),
        $dias === -1 => 'ontem às ' . $d->format('H:i'),
        default => $d->format('d/m') . ' (há ' . abs($dias) . ' dias)',
    };
};
$iniciais = static function (string $nome): string {
    $partes = array_values(array_filter(preg_split('/\s+/', trim((string) preg_replace('/[^\p{L}\s]/u', '', $nome))) ?: [])) ?: ['?'];

    return mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr((string) end($partes), 0, 1) : mb_substr($partes[0], 1, 1)));
};
$mesesNomes = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$nomeMes = static fn (string $m): string => $mesesNomes[(int) substr($m, 5)] . ' de ' . substr($m, 0, 4);
$cores = ['#ec4899', '#3b82f6', '#14b8a6', '#f59e0b', '#8b5cf6', '#ef4444', '#22c55e', '#06b6d4'];
?>
<header class="pagina-topo vg-topo">
  <div>
    <h1>Visão geral</h1>
    <p class="muted">Hoje, <?= e($dias[(int) $agora->format('w')]) ?> <?= e($agora->format('d/m')) ?> · atualizado às <?= e($agora->format('H:i')) ?></p>
  </div>
  <form class="pn-filtros" method="get" action="/visao-geral">
    <label><select name="mes" aria-label="Mês"><?php foreach ($painel['meses'] as $m): ?><option value="<?= e($m) ?>"<?= $m === $painel['mes'] ? ' selected' : '' ?>><?= e($nomeMes($m)) ?></option><?php endforeach; ?></select></label>
    <label><select name="gestor" aria-label="Gestor"><option value="">Todos os gestores</option><?php foreach ($painel['gestores'] as $g): ?><option value="<?= (int) $g['id'] ?>"<?= (int) $g['id'] === $painel['gestor'] ? ' selected' : '' ?>><?= e($g['nome']) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-contorno btn-mini" type="submit">Aplicar</button>
  </form>
</header>

<?php require __DIR__ . '/_painel.php'; ?>

<h2 class="pn-secao">Equipe hoje</h2>

<section class="vg-resumo" aria-label="Resumo do dia">
  <div class="vg-numero">
    <span class="vg-rotulo">Feito hoje</span>
    <strong><?= (int) $res['hoje_feitos'] ?><small> de <?= (int) $res['hoje_total'] ?></small></strong>
    <progress class="vg-barra" max="100" value="<?= $pct ?>"><?= $pct ?>%</progress>
  </div>
  <div class="vg-numero<?= $res['parados'] > 0 ? ' is-alerta' : '' ?>">
    <span class="vg-rotulo">Clientes não começados</span>
    <strong><?= (int) $res['parados'] ?></strong>
    <small class="muted">dos clientes de hoje</small>
  </div>
  <div class="vg-numero<?= $res['atrasadas'] > 0 ? ' is-ruim' : '' ?>">
    <span class="vg-rotulo">Tarefas atrasadas</span>
    <strong><?= (int) $res['atrasadas'] ?></strong>
    <small class="muted">prazo já passou</small>
  </div>
  <div class="vg-numero is-bom">
    <span class="vg-rotulo">Concluídas na semana</span>
    <strong><?= (int) $res['semana'] ?></strong>
    <small class="muted">desde segunda</small>
  </div>
</section>

<section class="vg-grade" aria-label="Cada pessoa">
  <?php foreach ($vg['pessoas'] as $p):
      [$rotuloSit, $classeSit] = $situacoes[$p['situacao']];
      $pend = $p['pendencias'];
  ?>
    <article class="vg-pessoa <?= e($classeSit) ?>" data-agente-cor="<?= e($cores[$p['id'] % count($cores)]) ?>">
      <div class="vg-pessoa-topo">
        <span class="membro-avatar" aria-hidden="true"><?= e($iniciais($p['nome'])) ?></span>
        <div class="vg-pessoa-id">
          <strong><?= e($p['nome']) ?></strong>
          <small class="muted"><?= (int) $p['carteira'] ?> cliente(s) na carteira</small>
        </div>
        <span class="vg-pill <?= e($classeSit) ?>"><?= e($rotuloSit) ?></span>
      </div>

      <div class="vg-progresso">
        <div class="vg-progresso-txt"><span>Hoje</span><strong><?= $p['progresso'] === null ? '—' : (int) $p['progresso'] . '%' ?></strong></div>
        <progress class="vg-barra" max="100" value="<?= (int) ($p['progresso'] ?? 0) ?>"><?= (int) ($p['progresso'] ?? 0) ?>%</progress>
      </div>

      <dl class="vg-dados">
        <div><dt>Clientes do dia</dt><dd><?= (int) $p['clientes']['feitos'] ?>/<?= (int) $p['clientes']['total'] ?></dd></div>
        <div><dt>Em andamento</dt><dd><?= (int) $p['clientes']['andamento'] ?></dd></div>
        <div class="<?= $p['clientes']['parados'] > 0 ? 'is-alerta' : '' ?>"><dt>Não começados</dt><dd><?= (int) $p['clientes']['parados'] ?></dd></div>
        <div><dt>Checklist</dt><dd><?= (int) $p['checklist']['feitos'] ?>/<?= (int) $p['checklist']['total'] ?></dd></div>
        <div class="<?= $p['atrasadas'] > 0 ? 'is-ruim' : '' ?>"><dt>Atrasadas</dt><dd><?= (int) $p['atrasadas'] ?></dd></div>
        <div><dt>Na semana</dt><dd><?= (int) $p['semana'] ?></dd></div>
      </dl>

      <p class="vg-ultima muted">Última atividade: <?= e($quando($p['ultima'])) ?></p>

      <?php // a secao aparece sempre, para os blocos ficarem iguais (pedido do dono 01/12/2026) ?>
      <?php if ($pend === []): ?>
        <p class="vg-pendencias vg-nada">Nada faltando</p>
      <?php else: ?>
        <details class="vg-pendencias">
          <summary>O que está faltando (<?= count($pend) ?>)</summary>
          <ul>
            <?php foreach (array_slice($pend, 0, 15) as $x): ?>
              <li class="<?= $x['tipo'] === 'atrasada' ? 'is-ruim' : 'is-alerta' ?>">
                <span><?= e($x['texto']) ?><?= $x['detalhe'] !== '' && !str_contains(mb_strtolower($x['detalhe']), mb_strtolower($x['texto'])) ? ' <small class="muted">· ' . e($x['detalhe']) . '</small>' : '' ?></span>
                <small><?= $x['tipo'] === 'atrasada' ? 'atrasada desde ' . e(date('d/m', (int) strtotime($x['prazo']))) : 'não começou' ?></small>
              </li>
            <?php endforeach; ?>
            <?php if (count($pend) > 15): ?><li class="muted">e mais <?= count($pend) - 15 ?>…</li><?php endif; ?>
          </ul>
        </details>
      <?php endif; ?>

      <?php if ($souAdmin): ?><a class="btn btn-contorno btn-mini vg-ver" href="/?gestor=<?= (int) $p['id'] ?>">Ver rotina</a><?php else: ?><span class="vg-ver" aria-hidden="true"></span><?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>
