<?php
/** @var Request $r @var array $usuario @var array $lista @var array $gestores @var array $nomes @var array $situacoes */
$csrf = (string) $r->sessao->d['csrf'];
$rotuloDia = ['segunda' => 'Seg', 'terca' => 'Ter', 'quarta' => 'Qua', 'quinta' => 'Qui', 'sexta' => 'Sex'];
$rotuloTurno = ['manha' => '08h · Manhã', 'tarde' => '13h · Tarde', 'fechamento' => '17h · Fechamento'];
$admin = $usuario['papel'] === 'admin';
?>
<header class="pagina-topo">
  <div>
    <h1>Clientes</h1>
    <p class="muted">Ficha de cada cliente. Clientes com dia marcado entram na rotina automática, menos os <strong>Novos</strong> e <strong>Inativos</strong>.</p>
  </div>
  <div class="topo-acoes">
    <?php if ($lista !== []): ?>
      <div class="segmentado" role="tablist" aria-label="Visualização">
        <button type="button" class="seg is-ativo" data-vista-btn="quadro" role="tab">Quadro</button>
        <button type="button" class="seg" data-vista-btn="lista" role="tab">Lista</button>
      </div>
    <?php endif; ?>
    <?php if ($admin && $lista !== []):
        // filtro por gestor (pedido do dono 01/12/2026): so quem tem cliente
        // desligados da operacao ficam fora da contagem (estao ocultos)
        $porGestor = array_count_values(array_map(static fn (array $c): int => (int) $c['gestor_id'], array_filter($lista, static fn (array $c): bool => $c['status'] !== 'desligado'))); ?>
      <select id="clientesGestor" class="campo-curto" aria-label="Filtrar por gestor">
        <option value="">Todos os gestores</option>
        <?php foreach ($porGestor as $gid => $qtd): ?><option value="<?= (int) $gid ?>"><?= e($gid === 0 ? 'Sem responsável' : (string) ($nomes[$gid] ?? 'Sem nome')) ?> (<?= (int) $qtd ?>)</option><?php endforeach; ?>
      </select>
    <?php endif; ?>
    <label class="busca"><?= icone('busca') ?><input type="search" id="clientesBusca" placeholder="Buscar cliente" autocomplete="off"></label>
    <?php // "Desligado da operacao" fica oculto (pedido do dono 01/12/2026); este botao mostra/esconde
    $qtdDesligados = count(array_filter($lista, static fn (array $c): bool => $c['status'] === 'desligado')); ?>
    <?php if ($lista !== []): ?><button type="button" class="btn btn-contorno btn-mini clientes-ocultos" data-ver-ocultas aria-pressed="false" title="Clientes desligados da operação: fora da rotina e das automações">Desligados (<?= $qtdDesligados ?>)</button><?php endif; ?>
<details class="novo-cliente-mini" <?= $lista === [] ? 'open' : '' ?>>
    <summary class="btn btn-contorno btn-mini"><?= icone('mais') ?> Novo cliente</summary>
    <form method="post" action="/clientes" class="grade-form novo-cliente-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <label>Nome da Empresa <input type="text" name="nome" maxlength="120" required></label>
      <label>Nome do Contato <input type="text" name="contato_nome" maxlength="120"></label>
      <?= seletor_dias([]) ?>
      <label>Turno
        <select name="turno"><?php foreach ($rotuloTurno as $chave => $rotulo): ?><option value="<?= e($chave) ?>"><?= e($rotulo) ?></option><?php endforeach; ?></select>
      </label>
      <?php if ($admin): ?>
        <label>Responsável
          <select name="gestor_id"><?php foreach ($gestores as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) $g['id'] === (int) $usuario['id'] ? 'selected' : '' ?>><?= e((string) $g['nome']) ?></option><?php endforeach; ?></select>
        </label>
      <?php endif; ?>
      <div class="acoes"><button class="btn btn-primario" type="submit">Criar cliente</button></div>
    </form>
  </details>
  </div>
</header>



<?php if ($lista === []): ?>
  <p class="muted">Nenhum cliente ainda. Cadastre acima ou traga do ClickUp em <a href="/integracoes">Integrações</a>.</p>
<?php else: ?>
  <?php
  // kanban de clientes (pedido do dono, 24/11/2026): Novo, Ativo, Alerta e Churn; arrastar muda a situacao
  $nomeSit = array_column($situacoes, 'nome', 'id');
  $porSituacao = array_fill_keys(array_keys($nomeSit), []);
  foreach ($lista as $c) {
      $porSituacao[isset($nomeSit[$c['status']]) ? $c['status'] : array_key_first($nomeSit)][] = $c;
  }
  $diasDe = static fn (array $c): string => $c['dias'] === [] ? 'sem dia' : implode(' · ', array_map(static fn ($d) => $rotuloDia[$d] ?? $d, $c['dias']));
  $plataformas = static function (array $c): string {
      $h = '';
      foreach (['google', 'meta'] as $pl) {
          if (in_array($pl, $c['plataformas'], true)) {
              $h .= logo_plataforma($pl);
          }
      }

      return $h;
  };
  ?>
  <div id="clientesLista" data-csrf="<?= e($csrf) ?>" data-vista-salva="<?= e((string) json_encode($vistaSalva ?? ['vista' => 'quadro', 'recolhidas' => []])) ?>">
    <div class="kanban" id="clientesQuadro" data-vista="quadro" data-cores="<?= e(implode(',', array_unique([...Clientes::CORES_ENTREGAVEL, '#8f99a3', '#5f6670', '#f5a524', '#f0545a']))) ?>">
      <?php foreach ($situacoes as $s): $sit = $s['id']; ?>
        <section class="kanban-coluna kanban-<?= e($sit) ?>" data-situacao="<?= e($sit) ?>" data-col-cor="<?= e($s['cor']) ?>" data-rotina="<?= empty($s['rotina']) ? '0' : '1' ?>" aria-label="<?= e($s['nome']) ?>"<?= empty($s['oculta']) ? '' : ' data-oculta hidden' ?>>
          <header class="kanban-topo"><?php if ($admin): ?><span class="kanban-alca" title="Arraste para mudar a ordem das colunas" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span><?php endif; ?><span class="kanban-ponto"></span><strong><?= e($s['nome']) ?></strong><span class="kanban-qtd" data-qtd><?= count($porSituacao[$sit]) ?></span><?php if ($admin): ?><button class="kanban-menu-btn" type="button" data-coluna-menu title="Editar nome e cor" aria-label="Editar nome e cor da coluna"><i></i><i></i><i></i></button><?php endif; ?></header>
          <div class="kanban-cartoes" data-soltar>
            <?php foreach ($porSituacao[$sit] as $c): ?>
              <a class="cartao cliente-card" href="/clientes/<?= (int) $c['id'] ?>" draggable="true" data-id="<?= (int) $c['id'] ?>" data-gestor="<?= (int) $c['gestor_id'] ?>" data-nome="<?= e(mb_strtolower($c['nome'] . ' ' . $c['empresa'] . ' ' . $c['contato_nome'])) ?>">
                <strong class="cliente-nome"><?= e((string) $c['nome']) ?></strong>
                <span class="muted"><?= e($c['contato_nome'] !== '' ? $c['contato_nome'] : 'Sem contato') ?></span>
                <span class="cliente-card-rodape">
                  <span class="rodape-linha"><span><?= e($diasDe($c)) ?></span><span><?= e($rotuloTurno[$c['turno']] ?? '') ?></span></span>
                  <span class="rodape-linha"><span><?= e((string) ($nomes[$c['gestor_id']] ?? 'Sem responsável')) ?></span><span class="plats"><?= $plataformas($c) ?></span></span>
                </span>
              </a>
            <?php endforeach; ?>
            <p class="kanban-vazio muted">Arraste um cliente para cá</p>
          </div>
        </section>
      <?php endforeach; ?>
      <?php if ($admin): ?>
        <section class="kanban-nova" aria-label="Nova coluna">
          <button class="kanban-nova-botao" type="button" data-nova-coluna title="Nova coluna" aria-label="Nova coluna"><span class="kanban-nova-mais" aria-hidden="true"><?= icone('mais') ?></span><span>Nova coluna</span></button>
          <form class="kanban-nova-form" data-nova-coluna-form hidden>
            <input type="text" name="nome" maxlength="30" placeholder="Nome da coluna" autocomplete="off" data-sem-emoji required>
            <div class="kanban-nova-acoes"><button class="btn btn-primario btn-mini" type="submit">Criar</button><button class="btn btn-contorno btn-mini" type="button" data-nova-coluna-cancelar>Cancelar</button></div>
          </form>
        </section>
      <?php endif; ?>
    </div>

    <div class="tabela-clientes-caixa cartao" id="clientesTabela" data-vista="lista" hidden<?php if ($admin): ?> data-gestores="<?= e((string) json_encode(array_map(static fn (array $g): array => ['id' => (int) $g['id'], 'nome' => (string) $g['nome']], $gestores), JSON_UNESCAPED_UNICODE)) ?>"<?php endif; ?>>
      <template id="logosPlataformas"><span data-logo="google"><?= logo_plataforma('google') ?></span><span data-logo="meta"><?= logo_plataforma('meta') ?></span></template>
      <table class="tabela tabela-clientes">
        <thead><tr><th>Cliente</th><th>Contato</th><th>Situação</th><th>Dias</th><th>Turno</th><th>Responsável</th><th>Plataformas</th></tr></thead>
        <?php foreach ($situacoes as $s): $sit = $s['id']; ?>
          <tbody class="lista-grupo lista-<?= e($sit) ?>" data-situacao="<?= e($sit) ?>" data-col-cor="<?= e($s['cor']) ?>"<?= empty($s['oculta']) ? '' : ' data-oculta hidden' ?>>
            <tr class="lista-grupo-topo" tabindex="0" role="button" aria-expanded="true" title="Clique para recolher ou abrir o grupo"><th colspan="7"><span class="lista-grupo-seta" aria-hidden="true">▾</span><span class="lista-grupo-pilula"><span class="lista-grupo-icone" aria-hidden="true"></span><?= e($s['nome']) ?></span><span class="lista-grupo-qtd" data-qtd><?= count($porSituacao[$sit]) ?></span></th></tr>
            <?php foreach ($porSituacao[$sit] as $c): ?>
              <tr data-id="<?= (int) $c['id'] ?>" data-gestor="<?= (int) $c['gestor_id'] ?>" data-nome="<?= e(mb_strtolower($c['nome'] . ' ' . $c['empresa'] . ' ' . $c['contato_nome'])) ?>">
                <td class="lista-cliente-celula"><span class="lista-alca" title="Arraste para outro grupo para mudar a situação" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span><span class="lista-cliente-icone" aria-hidden="true"></span><a class="tabela-cliente" href="/clientes/<?= (int) $c['id'] ?>"><?= e((string) $c['nome']) ?></a></td>
                <td class="muted"><?= e($c['contato_nome'] !== '' ? $c['contato_nome'] : '—') ?></td>
                <td class="lista-editavel" data-campo="status" data-atual="<?= e((string) $c['status']) ?>"><span class="selo selo-<?= e((string) $c['status']) ?>" data-selo><?= e($c['status'] === 'desligado' ? 'Desligado' : ($nomeSit[$c['status']] ?? $c['status'])) ?></span></td>
                <td class="lista-editavel" data-campo="dias" data-atual="<?= e(implode(',', $c['dias'])) ?>" data-ordem="<?= $c['dias'] === [] ? 9 : (int) array_search($c['dias'][0], Rotina::DIAS, true) ?>" data-valores="<?= e($c['dias'] === [] ? 'sem dia' : implode('|', array_map(static fn ($d) => $rotuloDia[$d] ?? $d, $c['dias']))) ?>"><?= e($diasDe($c)) ?></td>
                <td class="lista-editavel" data-campo="turno" data-atual="<?= e((string) $c['turno']) ?>" data-ordem="<?= (int) array_search($c['turno'], Rotina::TURNOS, true) ?>"><?= e($rotuloTurno[$c['turno']] ?? '') ?></td>
                <td<?= $admin ? ' class="lista-editavel" data-campo="gestor" data-atual="' . (int) $c['gestor_id'] . '"' : '' ?>><?= e((string) ($nomes[$c['gestor_id']] ?? 'Sem responsável')) ?></td>
                <td class="lista-editavel" data-campo="plataformas" data-atual="<?= e(implode(',', $c['plataformas'])) ?>" data-valor="<?= e(implode(' · ', array_map(static fn (string $p): string => ['google' => 'Google Ads', 'meta' => 'Meta Ads'][$p], array_values(array_intersect(['google', 'meta'], $c['plataformas'])))) ?: 'Nenhuma') ?>" data-valores="<?= e(implode('|', array_map(static fn (string $p): string => ['google' => 'Google Ads', 'meta' => 'Meta Ads'][$p], array_values(array_intersect(['google', 'meta'], $c['plataformas'])))) ?: 'Nenhuma') ?>"><span class="plats"><?= $plataformas($c) ?></span></td>
              </tr>
            <?php endforeach; ?>
            <tr class="lista-vazio"><td colspan="7" class="muted">Nenhum cliente</td></tr>
          </tbody>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
<?php endif; ?>
