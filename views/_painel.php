<?php
/** @var array $usuario @var array $painel @var callable $nomeMes */
// Painel da operacao (pedido do dono 24/12/2026): numeros, graficos e pendencias, acima de "Equipe hoje".
$cli = $painel['clientes'];
$mov = $painel['movimento'];
$ate = $painel['atencao'];
$pen = $painel['pendencias'];
$soc = $painel['social'];
$temChurn = $cli['desde'] !== null && $painel['mes'] >= $cli['desde'];
$curto = static fn (string $m): string => mb_strtolower(mb_substr($nomeMes($m), 0, 3)) . '/' . substr($m, 2, 2);
$dm = static fn (string $d): string => substr($d, 8, 2) . '/' . substr($d, 5, 2);
$dias = static fn (int $n): string => $n === 1 ? '1 dia' : $n . ' dias';
// link so para quem abre a pagina de destino: admin, ou quem tem a aba e e o dono do item (a esteira social e a mesma para todos)
$pode = static fn (string $aba, ?int $dono): bool => in_array($aba, $painel['abas'], true) && ($usuario['papel'] === 'admin' || $aba === 'designer' || ($aba !== 'metas' && $dono === (int) $usuario['id']));
$ligar = static fn (string $texto, string $aba, ?int $dono, string $url): string => $pode($aba, $dono) ? '<a href="' . e($url) . '">' . e($texto) . '</a>' : e($texto);
$cliente = static fn (array $c): string => $ligar($c['nome'], 'clientes', $c['gestor_id'], '/clientes/' . $c['cliente_id']);
$venc = static fn (int $n): string => $n === 1 ? '1 vencida' : $n . ' vencidas';
$legenda = static function (array $itens): string {
    return '<p class="gr-legenda">' . implode('', array_map(static fn (array $i): string => '<span><svg width="10" height="10" aria-hidden="true"><rect class="' . $i[1] . '" width="10" height="10" rx="2"/></svg>' . e($i[0]) . '</span>', $itens)) . '</p>';
};
$mesTxt = mb_strtolower($nomeMes($painel['mes']));
?>
<section class="pn-numeros" aria-label="Números da operação">
  <a class="vg-numero" href="#pn-movimento"><span class="vg-rotulo">Clientes ativos</span><strong><?= (int) $cli['ativos'] ?></strong><small class="muted">agora</small></a>
  <a class="vg-numero is-bom" href="#pn-movimento"><span class="vg-rotulo">Clientes novos</span><strong><?= (int) $cli['novos'] ?></strong><small class="muted">em <?= e($mesTxt) ?></small></a>
  <a class="vg-numero<?= $cli['churns'] > 0 ? ' is-ruim' : '' ?>" href="#pn-movimento"><span class="vg-rotulo">Churns</span><strong><?= $temChurn ? (int) $cli['churns'] : '—' ?></strong><small class="muted"><?= !$temChurn ? 'sem registro neste mês' : ($cli['churns_sem_motivo'] > 0 ? (int) $cli['churns_sem_motivo'] . ' sem motivo' : 'em ' . e($mesTxt)) ?></small></a>
  <a class="vg-numero<?= $ate['total'] > 0 ? ' is-alerta' : '' ?>" href="#pn-atencao"><span class="vg-rotulo">Em atenção</span><strong><?= (int) $ate['total'] ?></strong><small class="muted">agora</small></a>
  <a class="vg-numero<?= $pen['vencidas'] > 0 ? ' is-ruim' : '' ?>" href="#pn-pendencias"><span class="vg-rotulo">Pendências</span><strong><?= (int) $pen['total'] ?></strong><small class="muted"><?= $venc($pen['vencidas']) ?>, agora</small></a>
</section>

<div class="pn-grade">
  <section class="cartao pn-quadro" id="pn-movimento">
    <h2>Entraram e saíram</h2>
    <?php if ($cli['meses'] === []): ?>
      <p class="muted">Ainda não há histórico de entrada e saída.</p>
    <?php else:
        $rot = array_map(static fn (array $m): string => $curto($m['mes']), $cli['meses']);
        $ser = [['nome' => 'Novos', 'classe' => 's1', 'valores' => array_column($cli['meses'], 'novos')], ['nome' => 'Churns', 'classe' => 's2', 'valores' => array_column($cli['meses'], 'churns')]]; ?>
      <p class="muted">por mês · histórico desde <?= e($curto($cli['desde'])) ?></p>
      <?= $legenda([['Novos', 's1'], ['Churns', 's2']]) ?>
      <?= Grafico::colunas($rot, $ser) ?>
      <?= Grafico::tabela('Mês', $rot, $ser) ?>
    <?php endif; ?>
    <?php if ($mov['novos'] !== [] || $mov['churns'] !== []): ?>
      <details class="pn-mais"><summary>Quem entrou e quem saiu em <?= e($mesTxt) ?></summary>
        <ul class="pn-lista">
          <?php foreach ($mov['churns'] as $c): ?><li><span><strong><?= $cliente($c) ?></strong><small>Saiu em <?= e($dm($c['dia'])) ?> · <?= e($c['gestor'] ?: 'sem gestor') ?><?= $c['motivo'] !== '' ? ' · ' . e($c['motivo']) : '' ?><?= $c['observacao'] !== '' ? ': ' . e($c['observacao']) : '' ?></small></span></li><?php endforeach; ?>
          <?php foreach ($mov['novos'] as $c): ?><li><span><strong><?= $cliente($c) ?></strong><small>Entrou em <?= e($dm($c['dia'])) ?> · <?= e($c['gestor'] ?: 'sem gestor') ?></small></span></li><?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
  </section>

  <section class="cartao pn-quadro" id="pn-atencao">
    <h2>Clientes em atenção</h2>
    <p class="muted">agora · última análise de cada cliente, até 7 dias atrás</p>
    <?php $sem = [['nome' => 'Vermelho', 'classe' => 'vermelho'], ['nome' => 'Amarelo', 'classe' => 'amarelo'], ['nome' => 'Verde', 'classe' => 'verde'], ['nome' => 'Sem leitura', 'classe' => 'sem_leitura']];
    $sem = array_map(static fn (array $s): array => $s + ['valor' => $ate['semaforo'][$s['classe']]], $sem); ?>
    <?= Grafico::faixa($sem) ?>
    <?= $legenda(array_map(static fn (array $s): array => [$s['nome'] . ' ' . $s['valor'], 'gr-' . $s['classe']], $sem)) ?>
    <?php if ($ate['lista'] === []): ?><p class="muted">Nenhum cliente em atenção.</p><?php else: ?>
      <ul class="pn-lista pn-rola" tabindex="0" aria-label="Clientes em atenção">
        <?php foreach ($ate['lista'] as $c): ?>
          <li><span><strong><?= $cliente($c) ?></strong><small><?= e($c['gestor'] ?: 'sem gestor') ?></small></span>
            <em><?= e(implode(' · ', array_filter([$c['motivo'] === 'alerta' ? 'Alerta' : '', $c['dias'] === null ? '' : ($c['dias'] === 0 ? 'vermelho hoje' : 'vermelho há ' . $dias($c['dias']))]))) ?></em></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="cartao pn-quadro" id="pn-agentes">
    <h2>Operação dos agentes</h2>
    <p class="muted">pedidos entregues em <?= e($mesTxt) ?></p>
    <?= Grafico::barras(array_map(static fn (string $id, array $a): array => ['nome' => Painel::AGENTES[$id], 'valor' => $a['entregas']], array_keys($painel['agentes']), $painel['agentes'])) ?>
    <table class="gr-tabela">
      <tr><th scope="col">Agora</th><th scope="col">Na fila</th><th scope="col">Produzindo</th><th scope="col">Espera a equipe</th></tr>
      <?php foreach ($painel['agentes'] as $id => $a): ?><tr><th scope="row"><?= e(Painel::AGENTES[$id]) ?></th><td><?= (int) $a['fila'] ?></td><td><?= (int) $a['produzindo'] ?></td><td><?= (int) $a['esperando'] ?></td></tr><?php endforeach; ?>
    </table>
  </section>

  <section class="cartao pn-quadro" id="pn-criativos">
    <h2>Criativos feitos por semana</h2>
    <?php $rot = array_map(static fn (array $s): string => $dm($s['semana']), $painel['criativos']);
    $ser = [['nome' => 'Imagem e outros', 'classe' => 's1', 'valores' => array_column($painel['criativos'], 'imagem')], ['nome' => 'Vídeo', 'classe' => 's2', 'valores' => array_column($painel['criativos'], 'video')]]; ?>
    <p class="muted">pedidos entregues em <?= e($mesTxt) ?>, pela semana que começa em</p>
    <?= $legenda([['Imagem e outros', 's1'], ['Vídeo', 's2']]) ?>
    <?= Grafico::colunas($rot, $ser, true) ?>
    <?= Grafico::tabela('Semana de', $rot, $ser) ?>
  </section>

  <section class="cartao pn-quadro" id="pn-social">
    <h2>Social media da semana</h2>
    <p class="muted">agora · clientes por etapa na esteira</p>
    <?= Grafico::barras(array_map(static fn (array $e): array => ['nome' => $e['nome'], 'valor' => $e['total']], $soc['etapas'])) ?>
    <p class="pn-nota"><?= $soc['nota'] === null ? '<span class="muted">Nenhuma nota de satisfação em ' . e($mesTxt) . '.</span>' : 'Satisfação em ' . e($mesTxt) . ': <strong>' . e(number_format($soc['nota'], 1, ',', '')) . '</strong> de 10 <span class="muted">(' . $soc['respostas'] . ($soc['respostas'] === 1 ? ' resposta)' : ' respostas)') . '</span>' ?></p>
  </section>

  <section class="cartao pn-quadro" id="pn-pendencias">
    <h2>Pendências, por quem resolve</h2>
    <p class="muted">agora · clique para abrir a lista</p>
    <?php foreach ($pen['grupos'] as $g): ?>
      <details class="pn-grupo" name="pn-grupo"<?= $g['total'] === 0 ? ' data-vazio' : '' ?>>
        <summary><span><?= e($g['nome']) ?></span><?php if ($g['vencidas'] > 0): ?><small class="pn-venceu"><?= $venc($g['vencidas']) ?></small><?php endif; ?><strong><?= (int) $g['total'] ?></strong></summary>
        <?php if ($g['total'] === 0): ?><p class="muted">Nada parado aqui.</p><?php else: ?>
          <ul class="pn-lista pn-rola" tabindex="0" aria-label="Pendências: <?= e($g['nome']) ?>">
            <?php foreach ($g['itens'] as $i): ?>
              <li><span><strong><?= $ligar($i['texto'], $i['aba'], $i['gestor_id'], $i['link']) ?></strong><small><?= e(implode(' · ', array_filter([$i['cliente'], $i['gestor']], static fn (string $x): bool => $x !== ''))) ?></small></span>
                <em class="<?= $i['vencida'] ? 'pn-venceu' : '' ?>"><?= $i['vencida'] ? 'venceu há ' . e($dias($i['dias'])) : ($i['dias'] === 0 ? 'de hoje' : 'há ' . e($dias($i['dias']))) ?></em></li>
            <?php endforeach; ?>
            <?php $resto = $g['total'] - array_sum(array_column($g['itens'], 'qtd')); if ($resto > 0): ?><li class="muted">e mais <?= (int) $resto ?></li><?php endif; ?>
          </ul>
        <?php endif; ?>
      </details>
    <?php endforeach; ?>
  </section>
</div>
