<?php /** @var Request $r @var array $usuario @var array $contas */ ?>
<section id="automacoes" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-eu-nome="<?= e((string) $usuario['nome']) ?>">
  <header class="pagina-topo">
    <div>
      <h1>Automações</h1>
      <p class="muted">“Quando acontecer X, faça Y”. Cada conta tem as próprias: mudar ou excluir aqui não mexe nas outras contas.</p>
    </div>
    <div class="topo-acoes">
      <?php // cada conta tem as proprias automacoes (pedido do dono 01/12/2026): o admin escolhe de qual conta esta vendo ?>
      <?php if ($usuario['papel'] === 'admin' && $contas !== []): ?>
        <label class="auto-conta">Automações de
          <select id="autoConta"><?php foreach ($contas as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $usuario['id'] ? ' selected' : '' ?>><?= e((string) $c['nome']) ?></option><?php endforeach; ?></select>
        </label>
        <details class="auto-copiar">
          <summary class="btn btn-contorno">Copiar de outra conta</summary>
          <div class="auto-copiar-painel">
            <label>Copiar todas as automações de
              <select id="autoCopiarDe"><?php foreach ($contas as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e((string) $c['nome']) ?></option><?php endforeach; ?></select>
            </label>
            <button class="btn btn-primario btn-mini" type="button" id="autoCopiar">Copiar para esta conta</button>
          </div>
        </details>
      <?php endif; ?>
      <?php if ($usuario['papel'] === 'admin'): ?>
        <button class="btn btn-primario" type="button" id="autoNova"><?= icone('mais') ?> Nova automação</button>
      <?php endif; ?>
    </div>
  </header>
  <?php if ($usuario['papel'] !== 'admin'): ?>
    <div class="aviso aviso-info">Estas são as suas automações. Só o administrador cria e edita.</div>
  <?php endif; ?>

  <div id="autoLista" class="auto-lista" aria-live="polite"></div>

  <div class="gaveta-fundo" id="gavetaFundo" hidden></div>
  <aside class="gaveta gaveta-larga" id="gaveta" hidden aria-label="Editar automação"></aside>
</section>
