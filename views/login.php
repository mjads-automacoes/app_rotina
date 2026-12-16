<?php
/** @var Request $r @var string $erro @var string $email @var ?array $flash */
// Tela de login "Esteira da agência" (protótipo 4, escolhido pelo dono em 11/12/2026).
// Página inteira, fora do layout: cena em canvas (assets/login.js) + cartão com o formulário real.
$app = (string) rotina_config('app_name');
$aviso = $erro !== '' ? ['erro', $erro] : ($flash ? [$flash['tipo'] === 'ok' ? 'ok' : 'erro', (string) $flash['msg']] : null);
?><!doctype html>
<html lang="pt-BR" data-tema="escuro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($app) ?> · Entrar</title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(asset('login.css')) ?>">
<script src="<?= e(asset('login.js')) ?>" defer></script>
</head>
<body>
<canvas id="cena" class="cena" aria-hidden="true"></canvas>
<div class="veu" aria-hidden="true"></div>

<header class="topo">
  <div class="chamada">
    <p class="chamada-olho">MJ ADS · Sistema interno</p>
    <p class="chamada-titulo">A agência funcionando<br>como uma máquina.</p>
  </div>
  <button type="button" id="trocar-tema" class="trocar-tema" aria-label="Alternar tema entre Escuro e Neon">
    <span class="trocar-tema-bolinha" aria-hidden="true"></span>
    <span id="trocar-tema-texto">Tema: Escuro</span>
  </button>
</header>

<main class="palco">
  <div id="cena-espaco" class="cena-espaco" aria-hidden="true"></div>

  <section id="cartao" class="cartao" aria-labelledby="cartao-titulo">
    <div class="cartao-barra" aria-hidden="true"></div>
    <div class="marca">
      <span class="logo" aria-hidden="true"><?= logo_rotina() ?></span>
      <div class="marca-textos">
        <h1 id="cartao-titulo" class="marca-nome"><?= e($app) ?> <span class="marca-ads">ADS</span></h1>
        <p class="marca-sub">Gestão diária de tarefas</p>
      </div>
    </div>

    <form id="form-login" class="form" method="post" action="/login">
      <input type="hidden" name="csrf" value="<?= e((string) $r->sessao->d['csrf']) ?>">
      <label class="campo">
        <span class="campo-rotulo">Login</span>
        <input id="campo-login" class="campo-entrada" type="text" name="email" placeholder="seu usuário" value="<?= e($email) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
      </label>
      <label class="campo">
        <span class="campo-rotulo">Senha</span>
        <input id="campo-senha" class="campo-entrada" type="password" name="senha" placeholder="••••••••" autocomplete="current-password" required>
      </label>
      <button id="botao-entrar" class="botao" type="submit">
        <span class="botao-giro" aria-hidden="true"></span>
        <span id="botao-texto">Entrar</span>
      </button>
      <p id="aviso" class="aviso<?= $aviso && $aviso[0] === 'erro' ? ' aviso-erro' : '' ?>" role="<?= $aviso && $aviso[0] === 'erro' ? 'alert' : 'status' ?>" aria-live="polite"><?= $aviso ? e($aviso[1]) : '' ?></p>
    </form>

    <div class="agentes" aria-label="Agentes de IA">
      <span class="agente agente-trafego"></span>
      <span class="agente agente-criativos"></span>
      <span class="agente agente-dev"></span>
      <span class="agente agente-social"></span>
      <span class="agentes-texto">4 agentes de IA da agência</span>
    </div>
  </section>
</main>
</body>
</html>
