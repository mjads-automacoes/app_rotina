<?php
/** @var Request $r @var array $usuario @var bool $conectado @var array $listas @var string $erro @var array $gestores @var array $agentesMcp @var ?array $chaveNova @var array $personagens */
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
// blocos expansiveis (pedido do dono 30/11/2026): abertos so quando ha algo a fazer neles
$abrirClickup = $erro !== '' || $listas !== [];
$abrirOpenclaw = is_array($chaveNova);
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
      <p><span class="selo selo-ativo">Conectado</span> O token fica guardado criptografado e nunca é exibido de novo.</p>
      <?php if ($admin): ?>
        <form method="post" action="/integracoes/remover">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-contorno" type="submit" data-confirmar="Desconectar o ClickUp?">Desconectar</button>
        </form>
      <?php endif; ?>
    <?php elseif ($admin): ?>
      <form method="post" action="/integracoes/token" class="form-pilha">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>API Token pessoal <input type="password" name="token" placeholder="pk_..." autocomplete="new-password" required></label>
        <button class="btn btn-primario" type="submit">Conectar</button>
      </form>
    <?php else: ?>
      <p class="muted">Peça ao administrador para conectar o ClickUp.</p>
    <?php endif; ?>
    </div>
    <div class="integ-passo">
      <h3><span class="integ-num">2</span> Escolha a lista</h3>
    <?php if (!$conectado): ?>
      <p class="muted">Conecte primeiro.</p>
    <?php elseif ($listas === []): ?>
      <a class="btn btn-contorno" href="/integracoes?listas=1">Buscar minhas listas</a>
    <?php else: ?>
      <form method="post" action="/integracoes/executar" class="form-pilha">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label>Lista de clientes
          <select name="lista_id" required>
            <?php foreach ($listas as $l): ?><option value="<?= e((string) $l['id']) ?>"><?= e((string) $l['caminho']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <?php if ($admin): ?>
          <label>Importar para o gestor
            <select name="gestor_id"><?php foreach ($gestores as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) $g['id'] === (int) $usuario['id'] ? 'selected' : '' ?>><?= e((string) $g['nome']) ?></option><?php endforeach; ?></select>
          </label>
        <?php endif; ?>
        <button class="btn btn-primario" type="submit">Importar clientes</button>
      </form>
    <?php endif; ?>
    </div>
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
    <div class="integ-passo">
      <h3><span class="integ-num">2</span> Chaves dos agentes</h3>
    <?php if (is_array($chaveNova)): ?>
      <div class="aviso aviso-ok mcp-chave-nova" role="status">
        <strong>Chave nova de <?= e((string) ($agentesMcp[array_search($chaveNova['agente'], array_column($agentesMcp, 'agente'), true)]['nome'] ?? $chaveNova['agente'])) ?></strong>
        <span>Copie agora: ela não aparece de novo.</span>
        <div class="mcp-copiar"><code data-sem-emoji><?= e((string) $chaveNova['chave']) ?></code><button class="btn btn-primario btn-mini" type="button" data-copiar="<?= e((string) $chaveNova['chave']) ?>">Copiar chave</button></div>
      </div>
    <?php endif; ?>
    <ul class="mcp-agentes">
      <?php foreach ($agentesMcp as $a): $pers = $personagens[$a['agente']] ?? ($a['agente'] === Mcp::ESCRITORIO ? ['avatar' => '🏢', 'cor' => '#ff8a3d'] : ['avatar' => '🤖', 'cor' => '#8f99a3']); ?>
        <li class="mcp-agente<?= $a['agente'] === Mcp::ESCRITORIO ? ' mcp-geral' : '' ?>" data-agente-cor="<?= e($pers['cor']) ?>">
          <span class="mcp-avatar" aria-hidden="true"><?= e($pers['avatar']) ?></span>
          <span class="mcp-info">
            <strong><?= e($a['nome']) ?></strong>
            <?php if ($a['ativa']): ?>
              <small class="muted">Chave <?= e($a['prefixo']) ?> · <?= $a['ultimo_uso'] ? 'último acesso ' . e(date('d/m H:i', (int) strtotime((string) $a['ultimo_uso']))) : 'ainda não conectou' ?></small>
            <?php else: ?>
              <small class="muted">Sem chave</small>
            <?php endif; ?>
          </span>
          <?php if ($a['agente'] === Mcp::ESCRITORIO): ?>
            <span class="selo <?= $a['ativa'] && $a['ultimo_uso'] ? 'selo-ativo' : '' ?>"><?= $a['ativa'] ? ($a['ultimo_uso'] ? 'Conectado' : 'Aguardando') : 'Desligado' ?></span>
            <form method="post" action="/integracoes/agentes/<?= e($a['agente']) ?>/chave">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <button class="btn <?= $a['ativa'] ? 'btn-contorno' : 'btn-primario' ?> btn-mini" type="submit" <?= $a['ativa'] ? 'data-confirmar="Gerar uma chave geral nova? A atual para de funcionar."' : '' ?>><?= $a['ativa'] ? 'Trocar chave' : 'Gerar chave' ?></button>
            </form>
            <?php if ($a['ativa']): ?>
              <form method="post" action="/integracoes/agentes/<?= e($a['agente']) ?>/revogar">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button class="btn btn-contorno btn-mini" type="submit" data-confirmar="Revogar a chave geral? O Escritório perde o acesso na hora.">Revogar</button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <span class="selo <?= $a['ativa'] ? 'selo-ativo' : '' ?>"><?= $a['ativa'] ? 'Ativo' : 'Desligado' ?></span>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    </div>
  </details>
<?php endif; ?>
</div>
