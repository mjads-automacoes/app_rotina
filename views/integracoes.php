<?php
/** @var Request $r @var array $usuario @var bool $conectado @var array $listas @var string $erro @var array $gestores @var array $agentesMcp @var ?array $chaveNova @var array $personagens @var bool $importou @var array $deTeste @var ?array $divisao @var ?array $diasRotina @var ?array $vasculha @var int $incompletas @var array $nomesEquipe @var ?array $plataformas @var string $retornoGoogle */
$csrf = (string) $r->sessao->d['csrf'];
$admin = $usuario['papel'] === 'admin';
?>
<header class="pagina-topo">
  <div>
    <h1>Integrações</h1>
    <p class="muted">Conecte o Rotina a outros sistemas.</p>
  </div>
</header>

<?php if ($erro !== ''): ?><div class="aviso aviso-erro" data-notificacao="erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<?php if ($admin): ?>
  <?php
  $host = $r->header('host');
  $proto = $r->header('x-forwarded-proto') ?: (preg_match('/^(localhost|127\.)/', $host) ? 'http' : 'https');
  $urlMcp = $proto . '://' . $host . '/mcp';
  ?>
<?php endif; ?>

<?php
// blocos expansiveis (pedido do dono 30/11/2026): ficam abertos ate a configuracao estar completa
// ClickUp: conectado e com clientes ja importados; OpenClaw: chave geral gerada (e a chave nova ja vista)
$abrirClickup = $erro !== '' || $listas !== [] || !$conectado || !$importou || $deTeste !== [] || ($divisao['mudam'] ?? 0) > 0 || $diasRotina !== null || ($vasculha !== null && empty($vasculha['fim']));
$abrirOpenclaw = is_array($chaveNova) || !($agentesMcp[0]['ativa'] ?? false);
$ativosMcp = count(array_filter($agentesMcp, static fn (array $a): bool => $a['ativa']));
?>
<div class="integ-lista">
  <details class="integ-bloco" id="clickup" <?= $abrirClickup ? 'open' : '' ?>>
    <summary class="integ-cab">
      <span class="integracao-logo integracao-logo-plat" aria-hidden="true"><?= logo_plataforma('clickup') ?></span>
      <h2 class="grow">ClickUp</h2>
      <span class="selo <?= $conectado ? 'selo-ativo' : '' ?>"><?= $conectado ? 'Conectado' : 'Não conectado' ?></span>
      <span class="integ-seta" aria-hidden="true"></span>
    </summary>
    <div class="integ-passo">
      <h3><span class="integ-num">1</span> Conexão</h3>
    <?php if ($conectado): ?>
      <div class="integ-linha">
        <span class="integ-ok">Token salvo com segurança</span>
        <?php if ($admin): ?>
          <form method="post" action="/integracoes/remover">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Desconectar o ClickUp?">Desconectar</button>
          </form>
        <?php endif; ?>
      </div>
    <?php elseif ($admin): ?>
      <form method="post" action="/integracoes/token" class="integ-linha">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="password" name="token" placeholder="API Token pessoal (pk_...)" aria-label="API Token pessoal" autocomplete="new-password" data-sem-emoji required>
        <button class="btn btn-primario" type="submit">Conectar</button>
      </form>
    <?php else: ?>
      <p class="integ-vazio">Peça ao administrador para conectar.</p>
    <?php endif; ?>
    </div>
    <div class="integ-passo<?= $conectado ? '' : ' is-bloqueado' ?>">
      <h3><span class="integ-num">2</span> Importar clientes</h3>
    <?php if (!$conectado): ?>
      <p class="integ-vazio">Disponível depois de conectar.</p>
    <?php elseif ($listas === []): ?>
      <a class="btn btn-contorno" href="/integracoes?listas=1">Buscar minhas listas</a>
    <?php else: ?>
      <form method="post" action="/integracoes/executar" class="integ-campos">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>Lista
          <select name="lista_id" required>
            <?php foreach ($listas as $l): ?><option value="<?= e((string) $l['id']) ?>"><?= e((string) $l['caminho']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <button class="btn btn-primario" type="submit">Importar</button>
      </form>
    <?php endif; ?>
    </div>
    <?php if ($divisao !== null && $divisao['gestores'] !== []): ?>
      <div class="integ-passo">
        <h3><span class="integ-num">3</span> Gestores pelo status</h3>
        <ul class="integ-divisao">
          <?php foreach ($divisao['gestores'] as $g): ?>
            <li><span><strong><?= e($g['nome']) ?></strong> <small>status <?= e($g['status']) ?></small></span><span class="integ-qtd"><?= (int) $g['qtd'] ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($divisao['sem_gestor'] !== []): ?>
          <p class="integ-nota">Sem gestor com esse nome (ficam com o responsável atual): <?= e(implode(' · ', array_map(static fn (string $st, int $q): string => $st . ' ' . $q, array_keys($divisao['sem_gestor']), $divisao['sem_gestor']))) ?></p>
        <?php endif; ?>
        <form method="post" action="/integracoes/preencher" class="integ-linha">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <span class="integ-nota">Fichas: os campos vazios são preenchidos com DADOS, ONBOARDING e Entregáveis do ClickUp.</span>
          <button class="btn btn-contorno btn-mini" type="submit">Preencher fichas</button>
        </form>
        <?php if ($divisao['mudam'] > 0): ?>
          <form method="post" action="/integracoes/distribuir">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <button class="btn btn-primario" type="submit" data-confirmar="Passar <?= (int) $divisao['mudam'] ?> cliente(s) para o gestor do status deles no ClickUp?">Aplicar divisão (<?= (int) $divisao['mudam'] ?> mudam)</button>
          </form>
        <?php else: ?>
          <span class="integ-ok">Todos já estão com o gestor do status</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($admin && $conectado && $importou): $emAndamento = $vasculha !== null && empty($vasculha['fim']); ?>
      <div class="integ-passo" id="vasculha">
        <h3><span class="integ-num">⌕</span> Completar fichas pelo ClickUp todo</h3>
        <?php if ($emAndamento): $tot = max(1, count($vasculha['listas'])); ?>
          <div class="vasculha-barra" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $tot ?>" aria-valuenow="<?= (int) $vasculha['feitas'] ?>"><span data-largura="<?= (int) round($vasculha['feitas'] * 100 / $tot) ?>"></span></div>
          <p class="integ-nota">Lendo a lista <?= (int) $vasculha['feitas'] + 1 ?> de <?= $tot ?><?= isset($vasculha['listas'][$vasculha['feitas']]) ? ' (' . e((string) $vasculha['listas'][$vasculha['feitas']]['nome']) . ')' : '' ?> · <?= (int) $vasculha['preenchidos'] ?> campo(s) preenchido(s) até agora.<?= $vasculha['aviso'] !== '' ? ' ' . e($vasculha['aviso']) : '' ?></p>
          <form method="post" action="/integracoes/vasculhar" data-auto-enviar="<?= $vasculha['aviso'] !== '' ? 60000 : 800 ?>">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <button class="btn btn-contorno btn-mini" type="submit">Continuar agora</button>
          </form>
        <?php else: ?>
          <?php if ($vasculha !== null): ?>
            <p class="integ-nota">Última varredura (<?= e(date('d/m H:i', (int) strtotime((string) $vasculha['fim']))) ?>): <?= (int) $vasculha['preenchidos'] ?> campo(s) preenchido(s) em <?= count($vasculha['clientes']) ?> cliente(s), lendo <?= count($vasculha['listas']) ?> listas.</p>
          <?php endif; ?>
          <div class="integ-linha">
            <span class="integ-nota"><strong><?= (int) $incompletas ?></strong> cliente(s) com algum campo vazio. A varredura procura tarefas com o mesmo nome em todas as listas (MATEUS, Comercial, Operação, rotinas, churn...) e preenche só o que está vazio.</span>
            <form method="post" action="/integracoes/vasculhar">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="recomecar" value="1">
              <button class="btn btn-primario btn-mini" type="submit">Vasculhar o ClickUp</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($admin && $conectado && $importou): $rotDia = ['segunda' => 'Seg', 'terca' => 'Ter', 'quarta' => 'Qua', 'quinta' => 'Qui', 'sexta' => 'Sex']; ?>
      <div class="integ-passo" id="dias-rotina">
        <h3><span class="integ-num">⟳</span> Dias pelas automações do ClickUp</h3>
        <?php if ($diasRotina === null): ?>
          <div class="integ-linha">
            <span class="integ-nota">Lê as tarefas "Revisar Cliente" da última semana nas listas "Rotina …" e mostra os dias de cada cliente. Ao aplicar, o cliente fica com esses dias e com o gestor daquela Rotina.</span>
            <a class="btn btn-contorno btn-mini" href="/integracoes?dias=1#dias-rotina">Ver dias</a>
          </div>
        <?php elseif ($diasRotina['listas'] === []): ?>
          <p class="integ-vazio">Nenhuma tarefa "Revisar Cliente" entre <?= e($diasRotina['periodo'][0]) ?> e <?= e($diasRotina['periodo'][1]) ?>.</p>
        <?php else: ?>
          <p class="integ-nota">Semana de <?= e($diasRotina['periodo'][0]) ?> a <?= e($diasRotina['periodo'][1]) ?>.</p>
          <?php foreach ($diasRotina['listas'] as $l): ?>
            <details class="dias-lista">
              <summary>
                <strong><?= e($l['lista']) ?></strong>
                <small><?= $l['gestor_id'] !== null ? e((string) ($nomesEquipe[$l['gestor_id']] ?? '')) : 'sem gestor na Equipe' ?></small>
                <span class="dias-contagem"><?php foreach ($l['dias'] as $dia => $itens): ?><span title="<?= e($rotDia[$dia]) ?>"><?= e($rotDia[$dia]) ?> <b><?= count($itens) ?></b></span><?php endforeach; ?></span>
                <span class="integ-qtd"><?= (int) $l['total'] ?></span>
              </summary>
              <div class="dias-grade">
                <?php foreach ($l['dias'] as $dia => $itens): ?>
                  <div><h4><?= e($rotDia[$dia]) ?></h4>
                    <?php foreach ($itens as $it): ?><span class="dias-cliente<?= $it['cliente_id'] === null ? ' is-sem' : '' ?>" title="<?= $it['cliente_id'] === null ? 'Não achei esse cliente na Rotina' : '' ?>"><?= e($it['nome']) ?></span><?php endforeach; ?>
                    <?php if ($itens === []): ?><span class="dias-cliente is-vazio">—</span><?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endforeach; ?>
          <?php if ($diasRotina['sem_cliente'] !== []): ?>
            <p class="integ-nota">Sem cliente com esse nome na Rotina (ficam de fora): <?= e(implode(' · ', array_keys($diasRotina['sem_cliente']))) ?></p>
          <?php endif; ?>
          <?php if ($diasRotina['mudam'] > 0): ?>
            <form method="post" action="/integracoes/dias">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <button class="btn btn-primario" type="submit" data-confirmar="Trocar os dias e o responsável de <?= (int) $diasRotina['mudam'] ?> cliente(s) pelo que está nas Rotinas do ClickUp? Clientes que não aparecem lá ficam como estão.">Aplicar dias e gestores (<?= (int) $diasRotina['mudam'] ?> mudam)</button>
            </form>
          <?php else: ?>
            <span class="integ-ok">Os dias e os gestores já estão iguais aos do ClickUp</span>
          <?php endif; ?>
        <?php endif; ?>
        <?php // clientes que nao estao em nenhuma automacao do ClickUp: vao para os dias mais vazios do gestor (pedido do dono 01/12/2026) ?>
        <?php if (($diasFaltam ?? null) !== null): ?>
          <div class="dias-faltam" id="dias-faltam">
            <h4>Clientes ainda sem dia</h4>
            <?php if ($diasFaltam['total'] === 0): ?>
              <span class="integ-ok">Todos os clientes com responsável já têm dia</span>
            <?php else: ?>
              <p class="integ-nota">Não estão em nenhuma automação das Rotinas do ClickUp. Cada um vai para o dia em que o gestor dele tem menos clientes, seguindo a distribuição que já existe.</p>
              <?php foreach ($diasFaltam['gestores'] as $g): ?>
                <details class="dias-lista">
                  <summary>
                    <strong><?= e($g['nome']) ?></strong>
                    <small><?= count($g['novos']) ?> sem dia</small>
                    <span class="dias-contagem"><?php foreach ($g['depois'] as $dia => $qtd): ?><span title="antes <?= (int) $g['antes'][$dia] ?>"><?= e($rotDia[$dia]) ?> <b><?= (int) $g['antes'][$dia] ?>→<?= (int) $qtd ?></b></span><?php endforeach; ?></span>
                  </summary>
                  <div class="dias-grade">
                    <?php foreach (array_keys($g['depois']) as $dia): ?>
                      <div><h4><?= e($rotDia[$dia]) ?></h4>
                        <?php $deste = array_filter($g['novos'], static fn ($n) => $n['dia'] === $dia); foreach ($deste as $n): ?><span class="dias-cliente"><?= e($n['nome']) ?></span><?php endforeach; ?>
                        <?php if ($deste === []): ?><span class="dias-cliente is-vazio">—</span><?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </details>
              <?php endforeach; ?>
              <form method="post" action="/integracoes/dias-faltam">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button class="btn btn-primario" type="submit" data-confirmar="Dar dia para <?= (int) $diasFaltam['total'] ?> cliente(s) que estão sem dia, nos dias mais vazios de cada gestor?">Dar dia para <?= (int) $diasFaltam['total'] ?> cliente(s)</button>
              </form>
            <?php endif; ?>
            <?php if ($diasFaltam['sem_responsavel'] > 0): ?>
              <p class="integ-nota"><?= (int) $diasFaltam['sem_responsavel'] ?> cliente(s) sem responsável e sem dia ficam de fora: escolha o responsável deles primeiro (na Lista de Clientes, clicando em "Sem responsável").</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($deTeste !== []): ?>
      <div class="integ-passo">
        <h3><span class="integ-num"><?= $divisao !== null && $divisao['gestores'] !== [] ? 4 : 3 ?></span> Limpar clientes de teste</h3>
        <details class="integ-teste">
          <summary><?= count($deTeste) ?> cliente(s) não vieram do ClickUp</summary>
          <ul><?php foreach ($deTeste as $c): ?><li><?= e((string) $c['nome']) ?></li><?php endforeach; ?></ul>
        </details>
        <form method="post" action="/integracoes/limpar-teste">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-perigo" type="submit" data-confirmar="Remover <?= count($deTeste) ?> cliente(s) que não vieram do ClickUp? As tarefas em aberto deles vão junto. Não dá para desfazer.">Remover e deixar só os do ClickUp</button>
        </form>
      </div>
    <?php endif; ?>
  </details>

<?php if ($admin && $plataformas !== null): $pm = $plataformas['meta']; $pg = $plataformas['google'];
  $quando = $plataformas['atualizado_em'] ? date('d/m H:i', (int) strtotime((string) $plataformas['atualizado_em'])) : ''; ?>
  <details class="integ-bloco" id="meta" <?= !$pm['conectado'] ? 'open' : '' ?>>
    <summary class="integ-cab">
      <span class="integracao-logo integracao-logo-plat" aria-hidden="true"><?= logo_plataforma('meta') ?></span>
      <h2 class="grow">Meta</h2>
      <span class="selo <?= $pm['conectado'] ? 'selo-ativo' : '' ?>"><?= $pm['conectado'] ? 'Conectado' : 'Não conectado' ?></span>
      <span class="integ-seta" aria-hidden="true"></span>
    </summary>
    <div class="integ-passo">
      <h3><span class="integ-num">1</span> Token do usuário do sistema</h3>
    <?php if ($pm['conectado']): ?>
      <div class="integ-linha">
        <span class="integ-ok">Token salvo com segurança</span>
        <form method="post" action="/integracoes/meta/remover">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Desconectar o Meta? As contas somem dos menus da ficha (o que já foi vinculado continua).">Desconectar</button>
        </form>
      </div>
    <?php else: ?>
      <form method="post" action="/integracoes/meta/token" class="integ-linha">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="password" name="token" placeholder="System User Token (EAA...)" aria-label="System User Token" autocomplete="new-password" data-sem-emoji required>
        <button class="btn btn-primario" type="submit">Conectar</button>
      </form>
    <?php endif; ?>
    </div>
    <div class="integ-passo<?= $pm['conectado'] ? '' : ' is-bloqueado' ?>">
      <h3><span class="integ-num">2</span> Contas e páginas</h3>
    <?php if (!$pm['conectado']): ?>
      <p class="integ-vazio">Disponível depois de conectar.</p>
    <?php else: ?>
      <div class="integ-linha">
        <span class="integ-numeros"><strong><?= (int) $pm['contas'] ?></strong> conta(s) de anúncio · <strong><?= (int) $pm['paginas'] ?></strong> página(s)<?= $quando !== '' ? ' · ' . e($quando) : '' ?></span>
        <form method="post" action="/integracoes/plataformas/atualizar">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-contorno btn-mini" type="submit">Atualizar contas</button>
        </form>
      </div>
    <?php endif; ?>
    </div>
  </details>

  <details class="integ-bloco" id="google" <?= !$pg['app'] || !$pg['conectado'] || $pg['mccs'] === [] ? 'open' : '' ?>>
    <summary class="integ-cab">
      <span class="integracao-logo integracao-logo-plat" aria-hidden="true"><?= logo_plataforma('google') ?></span>
      <h2 class="grow">Google Ads</h2>
      <span class="selo <?= $pg['conectado'] && $pg['mccs'] !== [] ? 'selo-ativo' : '' ?>"><?= $pg['conectado'] && $pg['mccs'] !== [] ? 'Conectado' : 'Não conectado' ?></span>
      <span class="integ-seta" aria-hidden="true"></span>
    </summary>
    <div class="integ-passo">
      <h3><span class="integ-num">1</span> App do Google Cloud</h3>
    <?php if ($pg['app']): ?>
      <div class="integ-linha">
        <span class="integ-ok">App salvo · <?= e($pg['client_id']) ?></span>
        <form method="post" action="/integracoes/google/remover">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Desconectar o Google Ads? Saem o app, a autorização e as MCCs (o que já foi vinculado nos clientes continua).">Desconectar</button>
        </form>
      </div>
    <?php else: ?>
      <form method="post" action="/integracoes/google/app" class="integ-campos integ-campos-3">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>ID do cliente OAuth <input type="text" name="client_id" placeholder="...apps.googleusercontent.com" autocomplete="off" data-sem-emoji required></label>
        <label>Chave secreta <input type="password" name="client_secret" placeholder="GOCSPX-..." autocomplete="new-password" data-sem-emoji required></label>
        <button class="btn btn-primario" type="submit">Salvar</button>
      </form>
    <?php endif; ?>
      <div class="integ-dica">
        <span>URI de redirecionamento autorizado (cole no app do Google Cloud):</span>
        <div class="mcp-copiar"><code><?= e($retornoGoogle) ?></code><button class="btn btn-contorno btn-mini" type="button" data-copiar="<?= e($retornoGoogle) ?>">Copiar</button></div>
      </div>
    </div>
    <div class="integ-passo<?= $pg['app'] ? '' : ' is-bloqueado' ?>">
      <h3><span class="integ-num">2</span> Autorizar</h3>
    <?php if (!$pg['app']): ?>
      <p class="integ-vazio">Disponível depois de salvar o app.</p>
    <?php elseif ($pg['conectado']): ?>
      <div class="integ-linha">
        <span class="integ-ok">Acesso autorizado</span>
        <a class="btn btn-contorno btn-mini" href="/integracoes/google/autorizar">Autorizar de novo</a>
      </div>
    <?php else: ?>
      <a class="btn btn-primario" href="/integracoes/google/autorizar">Autorizar no Google</a>
    <?php endif; ?>
    </div>
    <div class="integ-passo<?= $pg['conectado'] ? '' : ' is-bloqueado' ?>">
      <h3><span class="integ-num">3</span> MCCs</h3>
    <?php if (!$pg['conectado']): ?>
      <p class="integ-vazio">Disponível depois de autorizar.</p>
    <?php else: ?>
      <?php if ($pg['mccs'] !== []): ?>
        <ul class="integ-mccs">
          <?php foreach ($pg['mccs'] as $m): ?>
            <li>
              <span><strong><?= e($m['id']) ?></strong><?= $m['nome'] !== '' ? ' · ' . e($m['nome']) : '' ?><?= $m['token_proprio'] ? ' <small class="integ-tag">token próprio</small>' : '' ?></span>
              <?php // developer token de cada MCC (pedido do dono 30/11/2026) ?>
              <details class="integ-mcc-token">
                <summary class="btn btn-contorno btn-mini">Token</summary>
                <form method="post" action="/integracoes/google/mcc" class="integ-linha">
                  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                  <input type="hidden" name="mcc" value="<?= e($m['id']) ?>">
                  <input type="hidden" name="nome" value="<?= e($m['nome']) ?>">
                  <input type="password" name="dev_token" placeholder="Developer token desta MCC" aria-label="Developer token da MCC <?= e($m['id']) ?>" autocomplete="new-password" data-sem-emoji required>
                  <button class="btn btn-primario btn-mini" type="submit">Salvar</button>
                </form>
              </details>
              <form method="post" action="/integracoes/google/mcc/remover">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="mcc" value="<?= e($m['id']) ?>">
                <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Remover a MCC <?= e($m['id']) ?>?">Remover</button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($pg['dev_token']): ?>
        <form method="post" action="/integracoes/google/sincronizar" class="integ-linha">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <span class="integ-ok">Developer token salvo</span>
          <button class="btn btn-contorno btn-mini" type="submit">Sincronizar MCCs</button>
        </form>
        <details class="integ-mcc-token">
          <summary class="btn btn-contorno btn-mini">Trocar token geral</summary>
          <form method="post" action="/integracoes/google/sincronizar" class="integ-linha">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="password" name="dev_token" placeholder="Novo developer token geral" aria-label="Novo developer token geral" autocomplete="new-password" data-sem-emoji required>
            <button class="btn btn-primario btn-mini" type="submit">Salvar e sincronizar</button>
          </form>
        </details>
      <?php else: ?>
        <form method="post" action="/integracoes/google/sincronizar" class="integ-linha">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="password" name="dev_token" placeholder="Developer token" aria-label="Developer token" autocomplete="new-password" data-sem-emoji required>
          <button class="btn btn-primario" type="submit">Sincronizar MCCs</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    </div>
    <?php if ($pg['conectado'] && $pg['mccs'] !== []): ?>
      <div class="integ-passo">
        <h3><span class="integ-num">4</span> Contas</h3>
        <div class="integ-linha">
          <span class="integ-numeros"><strong><?= (int) $pg['contas'] ?></strong> conta(s) do Google Ads<?= $quando !== '' ? ' · ' . e($quando) : '' ?></span>
          <form method="post" action="/integracoes/plataformas/atualizar">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <button class="btn btn-contorno btn-mini" type="submit">Atualizar contas</button>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </details>
  <?php if ($plataformas['erros'] !== []): ?>
    <div class="aviso aviso-erro integ-erros" role="alert"><?= e(implode(' · ', $plataformas['erros'])) ?></div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($admin): ?>
  <details class="integ-bloco" id="openclaw" <?= $abrirOpenclaw ? 'open' : '' ?>>
    <summary class="integ-cab">
      <span class="integracao-logo integracao-logo-oc" aria-hidden="true">🦞</span>
      <h2 class="grow">OpenClaw (agentes)</h2>
      <span class="selo <?= $ativosMcp > 0 ? 'selo-ativo' : '' ?>"><?= $ativosMcp > 0 ? 'Ativo' : 'Desligado' ?></span>
      <span class="integ-seta" aria-hidden="true"></span>
    </summary>
    <div class="integ-passo">
      <h3><span class="integ-num">1</span> Endereço do MCP</h3>
      <div class="mcp-copiar"><code><?= e($urlMcp) ?></code><button class="btn btn-contorno btn-mini" type="button" data-copiar="<?= e($urlMcp) ?>">Copiar</button></div>
    </div>
    <?php
    $geral = $agentesMcp[0];
    $acesso = static fn (array $a): string => $a['ultimo_uso'] ? 'Último acesso ' . date('d/m H:i', (int) strtotime((string) $a['ultimo_uso'])) : ($a['ativa'] ? 'Chave pronta, aguardando o agente' : 'Sem chave');
    ?>
    <div class="integ-passo">
      <h3><span class="integ-num">2</span> Chave geral do Escritório</h3>
    <?php if (is_array($chaveNova)): ?>
      <div class="aviso aviso-ok mcp-chave-nova" role="status">
        <strong>Chave nova: copie agora, ela não aparece de novo.</strong>
        <div class="mcp-copiar"><code data-sem-emoji><?= e((string) $chaveNova['chave']) ?></code><button class="btn btn-primario btn-mini" type="button" data-copiar="<?= e((string) $chaveNova['chave']) ?>">Copiar chave</button></div>
      </div>
    <?php endif; ?>
      <div class="mcp-geral-cartao" data-agente-cor="#ff8a3d">
        <span class="mcp-avatar" aria-hidden="true">🏢</span>
        <span class="mcp-info">
          <strong>Escritório</strong>
          <small class="muted"><?= $geral['ativa'] ? e($geral['prefixo']) . ' · ' : '' ?><?= e($acesso($geral)) ?></small>
        </span>
        <span class="selo <?= $geral['ativa'] && $geral['ultimo_uso'] ? 'selo-ativo' : '' ?>"><?= $geral['ativa'] ? ($geral['ultimo_uso'] ? 'Conectado' : 'Aguardando') : 'Desligado' ?></span>
        <div class="mcp-geral-acoes">
          <form method="post" action="/integracoes/agentes/<?= e(Mcp::ESCRITORIO) ?>/chave">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <button class="btn <?= $geral['ativa'] ? 'btn-contorno' : 'btn-primario' ?> btn-mini" type="submit" <?= $geral['ativa'] ? 'data-confirmar="Gerar uma chave geral nova? A atual para de funcionar."' : '' ?>><?= $geral['ativa'] ? 'Trocar chave' : 'Gerar chave' ?></button>
          </form>
          <?php if ($geral['ativa']): ?>
            <form method="post" action="/integracoes/agentes/<?= e(Mcp::ESCRITORIO) ?>/revogar">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Revogar a chave geral? O Escritório perde o acesso na hora.">Revogar</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="integ-passo">
      <h3><span class="integ-num">3</span> Agentes</h3>
      <ul class="mcp-agentes mcp-agentes-grade">
        <?php foreach (array_slice($agentesMcp, 1) as $a): $pers = $personagens[$a['agente']] ?? ['avatar' => '🤖', 'cor' => '#8f99a3']; ?>
          <li class="mcp-agente" data-agente-cor="<?= e($pers['cor']) ?>">
            <span class="mcp-avatar" aria-hidden="true"><?= e($pers['avatar']) ?></span>
            <span class="mcp-info">
              <strong><?= e($a['nome']) ?></strong>
              <small class="muted"><?= e($acesso($a)) ?></small>
            </span>
            <span class="selo <?= $a['ativa'] ? 'selo-ativo' : '' ?>"><?= $a['ativa'] ? 'Ativo' : 'Desligado' ?></span>
            <?php // copiar a chave do agente para colar no OpenClaw; gerar/trocar (pedido do dono 02/12/2026) ?>
            <span class="mcp-agente-acoes">
              <?php if ($a['ativa']): ?><button class="btn btn-primario btn-mini" type="button" data-ver-chave="<?= e($a['agente']) ?>">Copiar chave</button><?php endif; ?>
              <form method="post" action="/integracoes/agentes/<?= e($a['agente']) ?>/chave">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button class="btn btn-contorno btn-mini" type="submit" <?= $a['ativa'] ? 'data-confirmar="Gerar uma chave nova para ' . e($a['nome']) . '? A atual para de funcionar."' : '' ?>><?= $a['ativa'] ? 'Trocar chave' : 'Gerar chave' ?></button>
              </form>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </details>
<?php endif; ?>
</div>
