<?php /** @var Request $r @var array $usuario @var array $gestores @var DateTimeImmutable $hoje */ ?>
<section id="rotina" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-hoje="<?= e($hoje->format('Y-m-d')) ?>" data-hora="<?= e($hoje->format('G')) ?>">
<div id="painelRotina" hidden>
  <header class="pagina-topo">
    <div class="titulo-abas">
      <h1>Rotina</h1>
      <?php if ($usuario['papel'] === 'admin'): ?>
        <label class="sr-only" for="rotinaGestor">Gestor</label>
        <select id="rotinaGestor" class="campo-curto">
          <?php foreach ($gestores as $g): ?>
            <option value="<?= (int) $g['id'] ?>" <?= (int) $g['id'] === (int) ($r->query['gestor'] ?? $usuario['id']) ? 'selected' : '' ?>><?= e((string) $g['nome']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      
    </div>
  </header>

  <div class="aviso aviso-erro" id="rotinaErro" hidden role="alert"></div>

  <div class="rotina-grade" id="rotinaGrade">
    <?php // 27/11/2026, a pedido do dono: Checklist em cima (largura toda); embaixo Clientes do dia (esquerda) e o cliente em foco + tarefas (direita) ?>
    <section class="cartao rotina-checklist" id="rotinaChecklist" aria-label="Checklist do dia"></section>
    <aside class="cartao rotina-clientes" id="rotinaClientes" aria-label="Clientes do dia"></aside>
    <section class="cartao rotina-foco" id="rotinaFoco" aria-live="polite"></section>
  </div>
</div>

<div id="tarefas">
  <header class="pagina-topo">
    <?php // "Quadro | Lista" saiu (pedido do dono 02/12/2026); no lugar, a gamificacao do dia (anel, concluidos, XP e frase) ?>
    <div class="rotina-controles">
      <div class="rotina-data" id="rotinaDias" aria-label="Progresso do dia"></div>
    </div>
    <?php // Minha semana (11/12/2026): o gestor monta a carteira de clientes por dia ?>
    <a class="btn btn-contorno" href="/semana" id="abrirSemana">Minha semana</a>
    <?php // tarefas que se repetem (31/12/2026): cada um programa as proprias por dia e hora ?>
    <button class="btn btn-contorno" type="button" id="abrirRepeticoes">Minhas repetições</button>
    <?php if ($usuario['papel'] === 'admin'): ?><button class="btn btn-contorno" type="button" id="quadroColunas">Editar colunas</button><?php endif; ?>
    <div class="topo-acoes" hidden>
      <div class="segmentado" role="tablist" aria-label="Visualização">
        <button type="button" class="seg is-ativo" data-vista="quadro" role="tab">Quadro</button>
        <button type="button" class="seg" data-vista="lista" role="tab">Lista</button>
      </div>
      <button class="btn btn-primario" type="button" id="tarefaNova"><?= icone('mais') ?> Nova tarefa</button>
    </div>
  </header>

  <div class="filtros-barra" id="filtros">
    <label class="busca"><?= icone('busca') ?><input type="search" id="fBusca" placeholder="Buscar tarefa ou cliente" autocomplete="off"></label>
    <select id="fLista" aria-label="Lista"></select>
    <select id="fResponsavel" aria-label="Responsável"><option value="">Responsável</option></select>
    <select id="fPrioridade" aria-label="Prioridade"><option value="">Prioridade</option></select>
    <select id="fCliente" aria-label="Cliente"><option value="">Cliente</option></select>
    <label class="cq-ordenar"><span>Ordenar por</span>
      <select id="fOrdenar" aria-label="Ordenar por"><option value="minha">Minha ordem</option><option value="prazo">Prazo</option><option value="prioridade">Prioridade</option><option value="cliente">Cliente</option></select>
    </label>
    <div class="cq-rapidos" id="fRapido" role="group" aria-label="Filtro rápido">
      <button type="button" data-rapido="todas" aria-pressed="true">Todas <b>0</b></button>
      <button type="button" data-rapido="atrasadas" aria-pressed="false">Atrasadas <b>0</b></button>
      <button type="button" data-rapido="hoje" aria-pressed="false">Hoje <b>0</b></button>
    </div>
    <?php // "So abertas" saiu da tela (pedido do dono 02/12/2026): o quadro mostra sempre so as abertas ?>
    <label class="check" hidden><input type="checkbox" id="fAbertas" checked> Só abertas</label>
  </div>

  <div id="tarefasConteudo" aria-live="polite"></div>

  <div class="gaveta-fundo" id="gavetaFundo" hidden></div>
  <aside class="gaveta" id="gaveta" hidden aria-label="Detalhes da tarefa"></aside>
</div>

</section>
