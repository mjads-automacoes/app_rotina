<?php
/** @var Request $r @var array $usuario @var array $usuarios @var array $qtdClientes @var array $qtdAbertas */
// Equipe em cartoes, uma pessoa por cartao (pedido do dono 30/11/2026): cada pessoa ativa tem a propria rotina.
$csrf = (string) $r->sessao->d['csrf'];
$senhaMin = (int) rotina_config('senha_min');
$cores = ['#ec4899', '#3b82f6', '#14b8a6', '#f59e0b', '#8b5cf6', '#ef4444', '#22c55e', '#06b6d4'];
$ativos = count(array_filter($usuarios, static fn (array $x): bool => (int) $x['ativo'] === 1));
usort($usuarios, static fn (array $a, array $b): int => [(int) $b['ativo'], $a['papel'] !== 'admin', mb_strtolower((string) $a['nome'])] <=> [(int) $a['ativo'], $b['papel'] !== 'admin', mb_strtolower((string) $b['nome'])]);
?>
<header class="pagina-topo equipe-topo">
  <div>
    <h1>Equipe</h1>
    <p class="muted"><?= count($usuarios) ?> pessoa(s) · <?= $ativos ?> com rotina ativa</p>
  </div>
</header>

<section class="equipe-grade" aria-label="Pessoas da equipe">
  <?php foreach ($usuarios as $x):
      $id = (int) $x['id'];
      $ativo = (int) $x['ativo'] === 1;
      $eu = $id === (int) $usuario['id'];
      $nome = (string) $x['nome'];
      $partes = preg_split('/\s+/', trim((string) preg_replace('/[^\p{L}\s]/u', '', $nome))) ?: [$nome];
      $partes = array_values(array_filter($partes)) ?: ['?'];
      $iniciais = mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr((string) end($partes), 0, 1) : mb_substr($partes[0], 1, 1)));
  ?>
    <article class="membro<?= $ativo ? '' : ' is-inativo' ?>" data-agente-cor="<?= e($cores[$id % count($cores)]) ?>">
      <div class="membro-topo">
        <span class="membro-avatar" aria-hidden="true"><?= e($iniciais) ?></span>
        <div class="membro-id">
          <strong class="membro-nome"><?= e($nome) ?></strong>
          <span class="membro-login">@<?= e((string) $x['email']) ?></span>
        </div>
        <span class="membro-papel <?= $x['papel'] === 'admin' ? 'is-admin' : '' ?>"><?= $x['papel'] === 'admin' ? 'Admin' : 'Gestor' ?></span>
      </div>

      <div class="membro-status">
        <?php if ($eu): ?><span class="membro-estado is-voce">● Você</span>
        <?php elseif ($ativo): ?><span class="membro-estado">● Ativo</span>
        <?php else: ?><span class="membro-estado is-off">● Desativado</span><?php endif; ?>
      </div>

      <?php $vistas = Auth::abasDe($x); ?>
        <div class="membro-abas-chips" title="Abas que pode ver"><?php foreach (Auth::abasPossiveis($x) as $chaveAba): $rotuloAba = Auth::ABAS[$chaveAba][0]; ?><span class="<?= in_array($chaveAba, $vistas, true) ? '' : 'is-off' ?>"><?= e($rotuloAba) ?></span><?php endforeach; ?></div>
      <dl class="membro-numeros">
        <div><dt>Clientes</dt><dd><?= (int) ($qtdClientes[$id] ?? 0) ?></dd></div>
        <div><dt>Pendentes</dt><dd><?= (int) ($qtdAbertas[$id] ?? 0) ?></dd></div>
      </dl>

      <div class="membro-acoes">
        <?php if ($ativo): ?><a class="btn btn-primario btn-mini" href="/?gestor=<?= $id ?>">Ver rotina</a><?php endif; ?>
        <details class="membro-editar">
          <summary class="btn btn-contorno btn-mini btn-icone-membro" title="Editar" aria-label="Editar <?= e($nome) ?>"><span class="so-fechado"><?= icone('lapis') ?></span><span class="so-aberto">✕</span></summary>
          <form method="post" action="/equipe/<?= $id ?>/editar" class="membro-editar-form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <label>Nome <input type="text" name="nome" value="<?= e($nome) ?>" maxlength="120" required></label>
            <label>Login (ou e-mail) <input type="text" name="email" value="<?= e((string) $x['email']) ?>" maxlength="120" autocapitalize="none" spellcheck="false" autocomplete="off" data-sem-emoji required></label>
            <?php if (!$eu): ?>
            <label>Nível de acesso
              <select name="papel"><option value="gestor"<?= $x['papel'] === 'gestor' ? ' selected' : '' ?>>Gestor</option><option value="admin"<?= $x['papel'] === 'admin' ? ' selected' : '' ?>>Administrador</option></select>
            </label>
            <?php endif; ?>
            <?php // abas que a pessoa ve (pedido do dono 01/12/2026), tambem para administradores; as proprias nao (evita se trancar para fora) ?>
            <fieldset class="membro-abas">
              <legend>Abas que pode ver</legend>
              <input type="hidden" name="abas_enviado" value="1">
              <?php $abasPessoa = Auth::abasDe($x); foreach (Auth::abasPossiveis($x) as $chaveAba): $rotuloAba = Auth::ABAS[$chaveAba][0]; ?>
                <?php $travada = $eu && $chaveAba === 'equipe'; ?>
                <label class="check"<?= $travada ? ' title="Fica sempre ligada no seu perfil, para você não perder o acesso"' : '' ?>><input type="checkbox" name="abas[]" value="<?= e($chaveAba) ?>" <?= in_array($chaveAba, $abasPessoa, true) || $travada ? 'checked' : '' ?><?= $travada ? ' disabled' : '' ?>> <?= e($rotuloAba) ?></label>
              <?php endforeach; ?>
              <small class="muted"><?= $eu ? 'No seu perfil, Equipe fica sempre ligada.' : 'Se mudar o nível de acesso, as abas voltam ao padrão do novo nível.' ?></small>
            </fieldset>
            <label>Nova senha <small>(deixe em branco para manter)</small> <input type="password" name="senha" minlength="<?= $senhaMin ?>" autocomplete="new-password" data-sem-emoji></label>
            <button class="btn btn-primario btn-mini" type="submit">Salvar</button>
          </form>
        </details>
        <?php if (!$eu): ?>
          <form method="post" action="/equipe/<?= $id ?>/ativo" class="membro-ativo">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="ativo" value="<?= $ativo ? '0' : '1' ?>">
            <?php if ($ativo): // lixeira = desativar (pedido do dono 01/12/2026) ?>
              <button class="btn btn-mini btn-perigo btn-icone-membro" type="submit" title="Desativar" aria-label="Desativar <?= e($nome) ?>" data-confirmar="Desativar <?= e($nome) ?>? A pessoa perde o acesso e a rotina dela para; os clientes ficam guardados."><?= icone('lixeira') ?></button>
            <?php else: ?>
              <button class="btn btn-mini btn-contorno" type="submit">Reativar</button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>

  <details class="membro membro-novo" <?= count($usuarios) <= 1 ? 'open' : '' ?>>
    <summary class="membro-novo-botao"><span class="membro-novo-mais" aria-hidden="true">+</span><span>Adicionar pessoa</span><small>Cada pessoa ganha a própria rotina</small></summary>
    <form method="post" action="/equipe" class="membro-novo-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <label>Nome <input type="text" name="nome" maxlength="120" required></label>
      <label>Login (ou e-mail) <input type="text" name="email" maxlength="120" autocapitalize="none" spellcheck="false" autocomplete="off" data-sem-emoji required></label>
      <label>Nível de acesso
        <select name="papel"><option value="gestor" selected>Gestor</option><option value="admin">Administrador</option></select>
      </label>
      <label>Senha inicial<?= $senhaMin > 1 ? ' (mínimo ' . $senhaMin . ')' : '' ?> <input type="password" name="senha" minlength="<?= $senhaMin ?>" autocomplete="new-password" data-sem-emoji required></label>
      <button class="btn btn-primario" type="submit">Adicionar</button>
    </form>
  </details>
</section>
