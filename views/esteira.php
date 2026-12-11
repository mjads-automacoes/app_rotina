<?php
/** @var Request $r @var array $usuario @var string $tipo @var array $colunas @var array $pessoas @var array $faltando @var DateTimeImmutable $hoje @var array $avisos @var array $modelos */
$avisos ??= [];
$modelos ??= [];
// Esteira (mapa do dono, 02/12/2026): Social Media (aba Designer) ou Video Maker. O quadro e desenhado pelo esteira.js.
$admin = $usuario['papel'] === 'admin';
$titulo = 'Esteira';
$tipos ??= [$tipo];
$diaHoje = (int) $hoje->format('N') <= 5 ? Rotina::DIAS[(int) $hoje->format('N') - 1] : '';
?>
<section id="esteira" data-tipo="<?= e($tipo) ?>" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-hoje="<?= e($diaHoje) ?>" data-gravacoes="<?= in_array('gravacoes', Auth::abasDe($usuario), true) ? '1' : '0' ?>">
  <header class="pagina-topo">
    <div>
      <div class="titulo-abas">
        <h1><?= e($titulo) ?></h1>
        <?php if (count($tipos) > 1): ?>
          <nav class="segmentado" aria-label="Esteiras">
            <?php foreach ($tipos as $t): ?><a class="seg<?= $t === $tipo ? ' is-ativo' : '' ?>" href="/esteira?tipo=<?= e($t) ?>"><?= $t === 'social' ? 'Social Media' : 'Video Maker' ?></a><?php endforeach; ?>
          </nav>
        <?php endif; ?>
      </div>
      <p class="muted"><?= e(Esteira::TIPOS[$tipo]) ?><?= $tipo === 'social' ? ' · o post da semana de cada cliente; cliente novo leva o selo Re-Branding até o 1º "Publicado"; no dia do cliente, o post da semana passada vai para o histórico e o cartão recomeça em "A produzir"' : ' · ao mover para "Gravado" com o link do material, a próxima gravação fica marcada para 30 dias depois, com lembretes no grupo faltando 15, 10 e 5 dias' ?></p>
    </div>
    <div class="topo-acoes">
      <?php if ($admin || count($pessoas) > 1): ?>
        <select id="esteiraPessoa" class="campo-curto" aria-label="Responsável">
          <option value="">Todas as pessoas</option>
          <?php foreach ($pessoas as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e((string) $p['nome']) ?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
      <?php if (!empty($podeAdicionar)): ?>
        <button class="btn btn-primario" type="button" id="esteiraAdicionar">Adicionar cliente</button>
      <?php endif; ?>
      <?php if ($admin): ?>
        <button class="btn btn-contorno" type="button" id="esteiraColunas">Editar colunas</button>
      <?php endif; ?>
      <?php if ($admin && $faltando !== []): ?>
        <button class="btn btn-primario" type="button" id="esteiraPuxar" title="<?= e(implode(', ', array_column($faltando, 'nome'))) ?>">Puxar <?= count($faltando) ?> cliente(s) pelos entregáveis</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($admin && $pessoas === []): ?>
    <div class="aviso aviso-info">Ninguém da equipe tem a aba <strong><?= $tipo === 'social' ? 'Esteira · Social Media' : 'Esteira · Video Maker' ?></strong> liberada. Crie a conta do <?= $tipo === 'social' ? 'designer' : 'video maker' ?> na aba Equipe e marque essa aba para ela; os clientes passam a ser divididos entre essas pessoas.</div>
  <?php endif; ?>

  <section class="esteira-hoje cartao" id="esteiraHoje" aria-label="Clientes de hoje"></section>
  <div class="kanban esteira-quadro" id="esteiraQuadro" aria-live="polite"></div>

  <?php // avisos que o OpenClaw (chave geral do Escritorio) vai mandar no grupo do Video Maker ?>
  <?php if ($admin && $tipo === 'video'): ?>
    <details class="cartao esteira-avisos">
      <summary>Avisos para o grupo do Video Maker <span class="kanban-qtd"><?= count($avisos) ?></span></summary>
      <p class="muted">O OpenClaw da chave geral do Escritório busca estes avisos pelo MCP (ferramenta <code>listar_avisos</code>), manda no grupo e marca como enviados.</p>
      <?php if ($avisos === []): ?><p class="muted">Nenhum aviso esperando envio.</p><?php endif; ?>
      <form class="esteira-modelos" id="esteiraModelos">
        <label><span>Texto quando um cliente novo entra (use {cliente} e {dia})</span><textarea name="entrada" rows="2" maxlength="1000"><?= e((string) ($modelos['entrada'] ?? '')) ?></textarea></label>
        <label><span>Texto dos lembretes de 15, 10 e 5 dias (use {cliente}, {dias} e {data})</span><textarea name="lembrete" rows="2" maxlength="1000"><?= e((string) ($modelos['lembrete'] ?? '')) ?></textarea></label>
        <button class="btn btn-primario btn-mini" type="submit">Salvar textos</button>
      </form>
      <ul><?php foreach ($avisos as $a): ?><li><span><?= e($a['texto']) ?></span><small class="muted"><?= e(date('d/m H:i', (int) strtotime((string) $a['criado_em']))) ?></small></li><?php endforeach; ?></ul>
    </details>
  <?php endif; ?>

  <div class="gaveta-fundo" id="gavetaFundo" hidden></div>
  <aside class="gaveta" id="gaveta" hidden aria-label="Cliente na esteira"></aside>
</section>
