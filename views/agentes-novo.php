<?php
/** @var Request $r @var array $usuario @var int $clienteInicial @var string $agenteInicial */
// Novo pedido: o formulario e montado pelo agentes.js a partir da especificacao (src/agentes-formularios.json).
// Análise do dia: "Pedir criativo" abre esta tela com ?tipo= e ?recado= (o ângulo da sugestão), preenchidos no primeiro desenho
$tipoInicial = is_string($r->query['tipo'] ?? null) ? $r->query['tipo'] : '';
$recadoInicial = is_string($r->query['recado'] ?? null) ? mb_substr($r->query['recado'], 0, 500) : '';
?>
<header class="pagina-topo">
  <div>
    <p class="muted"><a href="/agentes">Agentes</a> / novo pedido</p>
    <h1>Novo pedido</h1>
  </div>
</header>
<div id="pedidoNovo" class="pedido-novo" data-cliente="<?= (int) $clienteInicial ?>" data-agente="<?= e($agenteInicial) ?>" data-tipo="<?= e($tipoInicial) ?>" data-recado="<?= e($recadoInicial) ?>">
  <p class="muted">Carregando o formulário…</p>
</div>
