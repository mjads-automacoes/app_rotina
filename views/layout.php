<?php
/** @var Request $r @var ?array $usuario @var ?array $flash @var string $ativo @var string $conteudo @var bool $embutido */
$embutido = $embutido ?? false;
$metasEscondida = $metasEscondida ?? false;
$churnPendente = (int) ($churnPendente ?? 0); // só admin recebe mais que zero (App::tela)
$app = (string) rotina_config('app_name');
$menu = [
    'Trabalho' => [
        // Visao geral (pedido do dono 01/12/2026): resumo do dia de todos os gestores; padrao so para administrador
        'visao_geral' => ['/visao-geral', 'Visão geral', 'painel'],
        'rotina' => ['/', 'Rotina', 'rotina'],
        // Análise do dia (escritório, 04/12/2026): análise e sugestões de cada cliente do dia
        'analise' => ['/analise', 'Análise do dia', 'busca'],
        // Onboarding (02/12/2026): Agendar -> Agendado -> Feito
        'onboarding' => ['/onboarding', 'Onboarding', 'calendario'],
        'clientes' => ['/clientes', 'Clientes', 'clientes'],
        'agentes' => ['/agentes', 'Agentes', 'robo'],
        // Esteira (02/12/2026): Social Media e Video Maker numa aba so
        'esteira' => ['/esteira', 'Esteira', 'lapis'],
        // Gravações com o videomaker (09/12/2026): grade de turnos, pedido do gestor e confirmação do Saulo
        'gravacoes' => ['/gravacoes', 'Gravações', 'video'],
        // Esteira de Sites (09/12/2026): site automático em até 7 dias, com os botões do gestor
        'sites' => ['/sites', 'Sites', 'elo'],
        // Perfil da Empresa no Google (15/12/2026): otimização pronta; o gestor aplica e confere
        'google' => ['/google', 'Perfil Google', 'busca'],
        // Perfil do Instagram (21/12/2026): bio, nome e links prontos; o gestor aplica e o escritório confere
        'instagram' => ['/instagram', 'Perfil Instagram', 'camera'],
        // Metas dos gestores (14/12/2026): XP, degraus e extrato; fica escondida do gestor enquanto as metas estiverem desligadas
        'metas' => ['/metas', 'Minhas metas', 'medalha'],
    ],
    'Sistema' => [
        'automacoes' => ['/automacoes', 'Automações', 'automacoes'],
        // Historico: saiu do menu em 19/11/2026 e foi apagado de vez em 23/11/2026, a pedido do dono
    ],
];

// Integracoes e Equipe: aparecem para quem tem a aba (gestor so se o admin liberar)
$menu['Sistema']['integracoes'] = ['/integracoes', 'Integrações', 'elo'];
$menu['Sistema']['equipe'] = ['/equipe', 'Equipe', 'equipe'];

// abas liberadas para a pessoa na Equipe (pedido do dono 01/12/2026): as outras saem do menu
if ($usuario !== null) {
    $liberadas = Auth::abasEfetivas($usuario);
    foreach ($menu as $grupo => $itens) {
        foreach (array_keys($itens) as $chave) {
            $semEsteira = $chave === 'esteira' && array_intersect(['designer', 'video_maker'], $liberadas) === [];
            if ($semEsteira || ($chave === 'metas' && $metasEscondida) || (isset(Auth::ABAS[$chave]) && !in_array($chave, $liberadas, true))) {
                unset($menu[$grupo][$chave]);
            }
        }
        if ($menu[$grupo] === []) {
            unset($menu[$grupo]);
        }
    }
}

// paginas publicas para o cliente (pesquisa): sem nome da ferramenta, sem tema e sem link interno
$publico = in_array($ativo, ['pesquisa', 'pesquisa-erro'], true);
$ativoMenu = $ativo === 'cliente' ? 'clientes' : (str_starts_with((string) $ativo, 'agentes') ? 'agentes' : $ativo);
$scriptsDaPagina = ['onboarding' => ['onboarding.js'], 'esteira' => ['esteira.js'], 'rotina' => ['metas-comum.js', 'rotina.js', 'tarefas.js'], 'automacoes' => ['automacoes.js'], 'clientes' => ['clientes.js'], 'cliente' => ['entregaveis.js', 'ficha-plataformas.js'], 'agentes-novo' => ['agentes.js']][$ativo] ?? [];
$scriptsDaPagina = $ativo === 'analise' ? ['analise.js'] : $scriptsDaPagina; // Análise do dia
$scriptsDaPagina = $ativo === 'gravacoes' ? ['gravacoes.js'] : $scriptsDaPagina; // Gravações
$scriptsDaPagina = $ativo === 'sites' ? ['sites.js'] : $scriptsDaPagina; // Esteira de Sites
$scriptsDaPagina = $ativo === 'google' ? ['google.js'] : $scriptsDaPagina; // Perfil Google
$scriptsDaPagina = $ativo === 'instagram' ? ['google.js'] : $scriptsDaPagina; // Perfil Instagram (mesma tela do Perfil Google)
$scriptsDaPagina = $ativo === 'metas' ? ['metas-comum.js', 'metas.js'] : $scriptsDaPagina; // Minhas metas (metas-comum.js: medalhas e festa, iguais na Rotina)
$scriptsDaPagina = $ativo === 'visao_geral' ? ['visao.js'] : $scriptsDaPagina; // Visão geral
$scriptsDaPagina = $ativo === 'semana' ? ['semana.js'] : $scriptsDaPagina; // Minha semana
$ativoMenu = $ativo === 'semana' ? 'rotina' : $ativoMenu; // Minha semana fica dentro da aba Rotina
?><!doctype html>
<html lang="pt-BR" data-tema="escuro">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="color-scheme" content="dark light">
  <title><?= $publico ? 'MJ ADS' : e($app) ?></title>
  <script src="<?= e(asset('theme.js')) ?>"></script>
  <link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php if ($publico): ?>
  <link rel="stylesheet" href="<?= e(asset('pesquisa.css')) ?>">
<?php endif; ?>
</head>
<body class="<?= $embutido ? 'embutido' : ($usuario !== null ? 'com-menu' : 'sem-menu') ?>" data-csrf="<?= e((string) $r->sessao->d['csrf']) ?>">
<?php if ($usuario !== null && !$embutido): ?>
  <header class="topo-movel">
    <button class="btn btn-icone" type="button" data-menu-toggle aria-label="Abrir menu"><?= icone('menu') ?></button>
    <span class="marca"><?= logo_rotina('logo-rotina marca-logo-svg') ?><span><?= e($app) ?> <b class="marca-ads">ADS</b></span></span>
    <button class="btn btn-icone" type="button" data-theme-toggle aria-label="Trocar tema"><span class="prox-neon" title="Tema Neon">🌴</span><span class="so-escuro prox-claro"><?= icone('sol') ?></span><span class="so-claro"><?= icone('lua') ?></span></button>
  </header>
  <div class="cortina" data-menu-toggle></div>
  <aside class="menu" id="menu">
    <div class="marca menu-marca"><span class="marca-logo"><?= logo_rotina() ?></span><span class="menu-rotulo"><?= e($app) ?> <b class="marca-ads">ADS</b></span><button class="btn btn-icone menu-recolher" type="button" data-menu-recolher title="Recolher menu" aria-label="Recolher menu"><?= icone('recolher') ?></button></div>
    <nav aria-label="Principal">
      <?php foreach ($menu as $grupo => $itens): ?>
        <p class="menu-grupo"><?= e($grupo) ?></p>
        <?php foreach ($itens as $chave => [$href, $rotulo, $ic]): ?>
          <a href="<?= e($href) ?>" class="<?= $ativoMenu === $chave ? 'ativo' : '' ?>"><?= icone($ic) ?><span class="menu-rotulo"><?= e($rotulo) ?></span><?php if ($chave === 'metas' && $churnPendente > 0): ?><span class="metas-menu-selo" title="<?= $churnPendente ?> <?= $churnPendente === 1 ? 'churn para classificar' : 'churns para classificar' ?>"><?= $churnPendente ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="menu-rodape">
      <a class="usuario <?= $ativoMenu === 'conta' ? 'ativo' : '' ?>" href="/conta" title="Minha conta">
        <span class="avatar"><?= e(mb_strtoupper(mb_substr((string) $usuario['nome'], 0, 2))) ?></span>
        <span class="usuario-nome"><?= e((string) $usuario['nome']) ?><small><?= $usuario['papel'] === 'admin' ? 'Administrador' : 'Gestor' ?></small></span>
      </a>
      <div class="menu-acoes">
        <button class="btn btn-suave btn-icone" type="button" data-theme-toggle title="Trocar tema" aria-label="Trocar tema"><span class="prox-neon">🌴<span class="menu-rotulo"> Neon</span></span><span class="so-escuro prox-claro"><?= icone('sol') ?><span class="menu-rotulo"> Claro</span></span><span class="so-claro"><?= icone('lua') ?><span class="menu-rotulo"> Escuro</span></span></button>
        <form method="post" action="/logout">
          <input type="hidden" name="csrf" value="<?= e((string) $r->sessao->d['csrf']) ?>">
          <button class="btn btn-suave btn-icone" type="submit" title="Sair" aria-label="Sair"><?= icone('sair') ?><span class="menu-rotulo"> Sair</span></button>
        </form>
      </div>
    </div>
  </aside>
<?php endif; ?>
  <main class="conteudo">
    <?php if ($usuario === null && !$embutido && !$publico): ?>
      <div class="marca marca-centro"><span class="marca-logo"><?= logo_rotina() ?></span><span><?= e($app) ?> <b class="marca-ads">ADS</b></span></div>
      <div class="login-tema"><button class="btn btn-icone" type="button" data-theme-toggle aria-label="Trocar tema"><span class="prox-neon" title="Tema Neon">🌴</span><span class="so-escuro prox-claro"><?= icone('sol') ?></span><span class="so-claro"><?= icone('lua') ?></span></button></div>
    <?php endif; ?>
    <?php if ($flash): ?><div class="aviso aviso-<?= $flash['tipo'] === 'ok' ? 'ok' : 'erro' ?>" data-notificacao="<?= $flash['tipo'] === 'ok' ? 'ok' : 'erro' ?>" role="status"><?= e((string) $flash['msg']) ?></div><?php endif; ?>
    <?= $conteudo ?>
  </main>
  <script src="<?= e(asset('app.js')) ?>"></script>
<?php foreach ($scriptsDaPagina as $js): ?>
  <script src="<?= e(asset($js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
