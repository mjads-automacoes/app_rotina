<?php
/** @var Request $r @var array $usuario @var array $org @var array $filtros @var array $esquema */
// Aba Agentes = organizador de demandas por setor (pedido do dono 09/12/2026): setores no topo, resumo, busca e o quadro por situacao.
// Na aba "Todos": tabela com uma linha por setor. Aprovar / pedir ajuste direto no cartao.
$csrf = (string) $r->sessao->d['csrf'];
$setor = $org['setor'];
$admin = $usuario['papel'] === 'admin';
$base = array_filter(array_intersect_key($filtros, array_flip(['setor', 'busca', 'atrasados', 'urgentes', 'por', 'ver'])), static fn ($v): bool => (string) $v !== '');
$url = static function (array $mudar = []) use ($base): string {
    $q = array_filter(array_merge($base, $mudar), static fn ($v): bool => $v !== null && (string) $v !== '');
    return '/agentes' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$aqui = $url();
$filtrando = array_diff_key($base, ['setor' => 1, 'ver' => 1]) !== [];
$ver = (string) ($filtros['ver'] ?? '');
$cor = static fn (string $a): string => (string) (Pedidos::PERSONAGENS[$a]['cor'] ?? '#8f99a3');
$totalAbertos = array_sum(array_column($org['setores'], 'abertos'));
$tituloPedido = static fn (array $p): string => $p['origem'] === 'whatsapp' && $p['tipo'] === 'outro' && ($p['campos']['descricao'] ?? '') !== ''
    ? mb_strimwidth((string) $p['campos']['descricao'], 0, 70, '…') : (string) $p['tipo_nome'];
$podeDecidir = static fn (array $p): bool => $admin || (int) ($p['aprovador_id'] ?? 0) === (int) $usuario['id'];

$cartao = static function (array $p, string $coluna) use ($csrf, $aqui, $tituloPedido, $podeDecidir, $setor): string {
    ob_start(); ?>
    <article class="org-cartao<?= $p['atrasado'] ? ' is-atrasado' : '' ?>">
      <a class="org-cartao-link" href="/agentes/<?= (int) $p['id'] ?>">
        <span class="org-cartao-topo">
          <span class="org-codigo"><?= e($p['codigo']) ?><?= $setor === '' ? ' · ' . e($p['agente_nome']) : '' ?></span>
          <?php if ($p['atrasado']): ?><span class="org-atraso">Atrasado <?= (int) $p['dias_atraso'] ?> dia<?= $p['dias_atraso'] === 1 ? '' : 's' ?></span>
          <?php elseif ($coluna === 'entregues'): ?><span class="org-prazo">Aprovado <?= e(date('d/m', (int) strtotime((string) $p['atualizado_em']))) ?></span>
          <?php else: ?><span class="org-prazo">Prazo <?= e(date('d/m', (int) strtotime((string) $p['prazo']))) ?></span><?php endif; ?>
        </span>
        <strong class="org-titulo"><?= e($tituloPedido($p)) ?><?= (string) $p['cliente_nome'] !== '' ? ' · ' . e((string) $p['cliente_nome']) : '' ?></strong>
        <span class="org-meta">
          <?php if ($coluna !== 'entregues'): ?><span class="org-prio prio-<?= e($p['prioridade']) ?>"><?= e(Pedidos::PRIORIDADES[$p['prioridade']] ?? $p['prioridade']) ?></span><?php endif; ?>
          <?php if ($p['origem'] === 'whatsapp'): ?><span class="pedido-whats">WhatsApp</span><?php endif; ?>
          <?php if ($coluna === 'agente' && $p['status'] === 'ajuste'): ?><span class="org-ajuste">Em ajuste</span><?php endif; ?>
          <span><?= e((string) ($p['solicitante_nome'] ?? '')) ?></span>
        </span>
      </a>
      <?php $vis = array_values(array_filter($p['midias'] ?? [], static fn (array $m): bool => $m['tipo'] !== 'arquivo')); if ($vis !== []): ?>
        <div class="org-midias" aria-label="<?= count($vis) ?> arquivo<?= count($vis) === 1 ? '' : 's' ?> da entrega">
          <?php foreach (array_slice($vis, 0, 3) as $m): ?>
            <button type="button" class="org-midia<?= $m['tipo'] === 'video' ? ' is-video' : '' ?>" <?= Pedidos::midiaAtributos($m) ?> title="Ver <?= e($m['nome']) ?>"><img class="midia-mini" src="<?= e($m['miniatura']) ?>" alt="<?= e($m['nome']) ?>" loading="lazy" referrerpolicy="no-referrer"></button>
          <?php endforeach; ?>
          <?php if (count($vis) > 3): ?><a class="org-midia-mais" href="/agentes/<?= (int) $p['id'] ?>">+<?= count($vis) - 3 ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($coluna === 'aprovar' && $podeDecidir($p)): ?>
        <div class="org-acoes">
          <form method="post" action="/agentes/<?= (int) $p['id'] ?>/aprovar">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="volta" value="<?= e($aqui) ?>">
            <button class="btn btn-mini org-aprovar" type="submit">✓ Aprovar</button>
          </form>
          <details class="org-ajuste-caixa">
            <summary class="btn btn-mini org-pedir-ajuste">Pedir ajuste</summary>
            <form method="post" action="/agentes/<?= (int) $p['id'] ?>/ajuste">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="volta" value="<?= e($aqui) ?>">
              <textarea name="texto" rows="2" placeholder="O que precisa mudar?" required></textarea>
              <button class="btn btn-mini btn-primario" type="submit">Enviar ajuste</button>
            </form>
          </details>
        </div>
      <?php endif; ?>
    </article>
    <?php return (string) ob_get_clean();
};
?>
<header class="pagina-topo">
  <div>
    <h1>Agentes</h1>
    <p class="muted">Organizador de demandas por setor</p>
  </div>
</header>

<nav class="org-setores" aria-label="Setores">
  <a class="org-setor<?= $setor === '' ? ' is-ativo' : '' ?>" data-agente-cor="#8b5cf6" href="<?= e($url(['setor' => null, 'ver' => null])) ?>">
    <span class="org-setor-avatar" aria-hidden="true">🗂️</span>
    <span class="org-setor-nome"><b>Todos</b><small><?= $totalAbertos ?> aberto<?= $totalAbertos === 1 ? '' : 's' ?></small></span>
    <span class="org-setor-qtd"><?= $totalAbertos ?></span>
  </a>
  <?php foreach ($esquema['agents'] as $chave => $a): $n = $org['setores'][$chave]['abertos'] ?? 0; ?>
    <a class="org-setor<?= $setor === $chave ? ' is-ativo' : '' ?>" data-agente-cor="<?= e($cor($chave)) ?>" href="<?= e($url(['setor' => $chave, 'ver' => null])) ?>">
      <span class="org-setor-avatar" aria-hidden="true"><?= e((string) (Pedidos::PERSONAGENS[$chave]['avatar'] ?? '🤖')) ?></span>
      <span class="org-setor-nome"><b><?= e((string) $a['label']) ?></b><small><?= $n ?> aberto<?= $n === 1 ? '' : 's' ?></small></span>
      <span class="org-setor-qtd"><?= $n ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<section class="org-resumo" aria-label="Resumo">
  <div class="org-num is-voce"><span>Precisa de você</span><strong><?= (int) $org['resumo']['voce'] ?></strong></div>
  <div class="org-num is-alerta"><span>Atrasados</span><strong><?= (int) $org['resumo']['atrasados'] ?></strong></div>
  <div class="org-num"><span>Na fila ou fazendo</span><strong><?= (int) $org['resumo']['agente'] ?></strong></div>
  <div class="org-num"><span>Entregues em 30 dias</span><strong><?= (int) $org['resumo']['entregues'] ?></strong></div>
  <a class="btn org-fazer" data-agente-cor="<?= e($setor !== '' ? $cor($setor) : '#8b5cf6') ?>" href="/agentes/novo<?= $setor !== '' ? '?agente=' . e($setor) : '' ?>">+ Fazer pedido<?= $setor !== '' ? ' para ' . e((string) $esquema['agents'][$setor]['label']) : '' ?></a>
</section>

<form method="get" action="/agentes" class="org-filtros">
  <?php if ($setor !== ''): ?><input type="hidden" name="setor" value="<?= e($setor) ?>"><?php endif; ?>
  <?php if ($ver !== ''): ?><input type="hidden" name="ver" value="<?= e($ver) ?>"><?php endif; ?>
  <?php foreach (['atrasados', 'urgentes'] as $k): if (!empty($filtros[$k])): ?><input type="hidden" name="<?= $k ?>" value="1"><?php endif; endforeach; ?>
  <input type="search" name="busca" value="<?= e((string) ($filtros['busca'] ?? '')) ?>" placeholder="Buscar cliente ou pedido" aria-label="Buscar cliente ou pedido">
  <a class="org-chip<?= !empty($filtros['atrasados']) ? ' is-ativo' : '' ?>" href="<?= e($url(['atrasados' => empty($filtros['atrasados']) ? '1' : null])) ?>">Só atrasados</a>
  <a class="org-chip<?= !empty($filtros['urgentes']) ? ' is-ativo' : '' ?>" href="<?= e($url(['urgentes' => empty($filtros['urgentes']) ? '1' : null])) ?>">Só urgentes</a>
  <select name="por" aria-label="Pedido por" data-enviar-ao-mudar>
    <option value="">Pedido por: todos</option>
    <?php foreach ($org['solicitantes'] as $nome): ?><option value="<?= e($nome) ?>"<?= ($filtros['por'] ?? '') === $nome ? ' selected' : '' ?>><?= e($nome) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-contorno" type="submit">Buscar</button>
  <?php if ($filtrando): ?><a class="org-limpar" href="<?= e($url(['busca' => null, 'atrasados' => null, 'urgentes' => null, 'por' => null])) ?>">Limpar filtros</a><?php endif; ?>
</form>

<?php if ($ver === 'entregues' || $ver === 'cancelados'): ?>
  <div class="org-lista-topo">
    <h2><?= $ver === 'entregues' ? 'Todos os entregues' : 'Cancelados' ?><?= $setor !== '' ? ' · ' . e((string) $esquema['agents'][$setor]['label']) : '' ?></h2>
    <a href="<?= e($url(['ver' => null])) ?>">← Voltar ao quadro</a>
  </div>
  <?php if ($org['lista'] === []): ?><p class="historico-vazio">Nenhum pedido aqui.</p>
  <?php else: ?><div class="org-lista"><?php foreach ($org['lista'] as $p): ?><?= $cartao($p, $ver === 'entregues' ? 'entregues' : 'cancelados') ?><?php endforeach; ?></div><?php endif; ?>

<?php elseif ($setor === ''): ?>
  <?php // aba Todos: uma linha por setor (resposta do dono: "tabela por setor") ?>
  <div class="org-tabela-caixa">
    <table class="org-tabela">
      <thead><tr><th>Setor</th><?php foreach (Pedidos::COLUNAS as $k => [$nomeCol]): ?><th class="<?= in_array($k, ['falta', 'aprovar'], true) ? 'is-voce' : '' ?>"><?= e($nomeCol) ?></th><?php endforeach; ?><th>Atrasados</th><th>Abertos</th></tr></thead>
      <tbody>
        <?php foreach ($esquema['agents'] as $chave => $a): $s = $org['setores'][$chave]; ?>
          <tr data-agente-cor="<?= e($cor($chave)) ?>">
            <th scope="row"><a href="<?= e($url(['setor' => $chave])) ?>"><span aria-hidden="true"><?= e((string) (Pedidos::PERSONAGENS[$chave]['avatar'] ?? '🤖')) ?></span> <?= e((string) $a['label']) ?></a></th>
            <?php foreach (array_keys(Pedidos::COLUNAS) as $k): ?><td class="<?= in_array($k, ['falta', 'aprovar'], true) && $s[$k] > 0 ? 'is-voce' : '' ?><?= $s[$k] === 0 ? ' is-zero' : '' ?>"><a href="<?= e($url(['setor' => $chave])) ?>#col-<?= $k ?>"><?= (int) $s[$k] ?></a></td><?php endforeach; ?>
            <td class="<?= $s['atrasados'] > 0 ? 'is-alerta' : 'is-zero' ?>"><a href="<?= e($url(['setor' => $chave, 'atrasados' => '1'])) ?>"><?= (int) $s['atrasados'] ?></a></td>
            <td class="org-total"><?= (int) $s['abertos'] ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="org-tabela-total"><th scope="row">Total</th>
          <?php foreach (array_keys(Pedidos::COLUNAS) as $k): ?><td><?= array_sum(array_column($org['setores'], $k)) ?></td><?php endforeach; ?>
          <td><?= array_sum(array_column($org['setores'], 'atrasados')) ?></td><td class="org-total"><?= $totalAbertos ?></td></tr>
      </tbody>
    </table>
  </div>
  <?php if ($filtrando): ?>
    <h2 class="org-subtitulo">Pedidos abertos encontrados (<?= count($org['lista']) ?>)</h2>
    <?php if ($org['lista'] === []): ?><p class="historico-vazio">Nenhum pedido aberto com esses filtros.</p>
    <?php else: ?><div class="org-lista"><?php foreach ($org['lista'] as $p): ?><?= $cartao($p, '') ?><?php endforeach; ?></div><?php endif; ?>
  <?php endif; ?>
  <p class="org-rodape"><a href="<?= e($url(['ver' => 'entregues'])) ?>">Ver todos os entregues</a> · <a href="<?= e($url(['ver' => 'cancelados'])) ?>">Cancelados</a></p>

<?php else: ?>
  <?php // quadro do setor: uma coluna por situacao; "Falta informacao" e "Para aprovacao" dependem de voce ?>
  <div class="org-quadro">
    <?php foreach (Pedidos::COLUNAS as $k => [$nomeCol]): $ps = $org['colunas'][$k]; $voce = in_array($k, ['falta', 'aprovar'], true); ?>
      <section class="org-coluna org-col-<?= $k ?><?= $voce ? ' is-voce' : '' ?>" id="col-<?= $k ?>">
        <h3><i aria-hidden="true"></i><?= e($nomeCol) ?><em><?= count($ps) ?></em></h3>
        <?php if ($k === 'falta'): ?><p class="org-dica">O agente está esperando a sua resposta</p><?php endif; ?>
        <?php if ($k === 'aprovar'): ?><p class="org-dica">Entregue pelo agente: aprove ou peça ajuste</p><?php endif; ?>
        <?php if ($ps === []): ?><p class="org-vazio"><?= $k === 'fila' ? 'Nada na fila' : '—' ?></p><?php endif; ?>
        <?php foreach (array_slice($ps, 0, 8) as $p): ?><?= $cartao($p, $k) ?><?php endforeach; ?>
        <?php if (count($ps) > 8): ?>
          <details class="org-mais"><summary>Ver mais <?= count($ps) - 8 ?></summary><?php foreach (array_slice($ps, 8) as $p): ?><?= $cartao($p, $k) ?><?php endforeach; ?></details>
        <?php endif; ?>
        <?php if ($k === 'entregues'): ?><a class="org-ver-todos" href="<?= e($url(['ver' => 'entregues'])) ?>">Ver todos os entregues →</a><?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <p class="org-rodape"><a href="<?= e($url(['ver' => 'cancelados'])) ?>">Cancelados (<?= (int) $org['cancelados'] ?>)</a></p>
<?php endif; ?>
