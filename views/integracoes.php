<?php
/** @var Request $r @var array $usuario @var bool $conectado @var array $listas @var string $erro @var array $gestores @var array $agentesMcp @var ?array $chaveNova @var array $personagens @var bool $importou @var array $deTeste */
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
$abrirClickup = $erro !== '' || $listas !== [] || !$conectado || !$importou || $deTeste !== [];
$abrirOpenclaw = is_array($chaveNova) || !($agentesMcp[0]['ativa'] ?? false);
$ativosMcp = count(array_filter($agentesMcp, static fn (array $a): bool => $a['ativa']));
?>
<div class="integ-lista">
  <details class="integ-bloco" id="clickup" <?= $abrirClickup ? 'open' : '' ?>>
    <summary class="integ-cab">
      <span class="integracao-logo" aria-hidden="true">CU</span>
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
    <?php if ($deTeste !== []): ?>
      <div class="integ-passo">
        <h3><span class="integ-num">3</span> Limpar clientes de teste</h3>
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
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </details>
<?php endif; ?>
</div>
