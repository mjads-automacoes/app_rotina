<?php
/** @var Request $r @var array $usuario @var array $cliente @var array $notas @var array $tarefas @var string $gestor @var array $gestores @var string $hoje @var array $entregaveis @var array $contasPlataformas */
$contasPlataformas ??= ['meta_contas' => [], 'meta_paginas' => [], 'google_contas' => []];
$csrf = (string) $r->sessao->d['csrf'];
$rotuloDia = ['segunda' => 'Seg', 'terca' => 'Ter', 'quarta' => 'Qua', 'quinta' => 'Qui', 'sexta' => 'Sex'];
$rotuloTurno = ['manha' => '08h · Manhã', 'tarde' => '13h · Tarde', 'fechamento' => '17h · Fechamento'];
$plataformas = ['google' => 'Google Ads', 'meta' => 'Meta Ads'];
$admin = $usuario['papel'] === 'admin';
$c = $cliente;
$clickup = $c['clickup_dados'] ? (json_decode((string) $c['clickup_dados'], true) ?: []) : [];
?>
<header class="pagina-topo">
  <div class="cliente-titulo">
    <span class="avatar avatar-lg"><?= e(mb_strtoupper(mb_substr((string) $c['nome'], 0, 2))) ?></span>
    <div>
      <p class="muted migalha"><a href="/clientes">Clientes</a> / ficha</p>
      <div class="cliente-nome-linha">
        <h1 data-cliente-nome><?= e((string) $c['nome']) ?></h1>
        <form method="post" action="/clientes/<?= (int) $c['id'] ?>/excluir" class="form-lixeira">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button class="btn btn-icone btn-lixeira" type="submit" data-confirmar="Excluir o cliente <?= e((string) $c['nome']) ?>? As tarefas em aberto dele também serão apagadas." aria-label="Excluir cliente" title="Excluir cliente"><?= icone('lixeira') ?></button>
        </form>
      </div>
      <p class="muted"><?= $c['contato_nome'] !== '' ? e((string) $c['contato_nome']) . ' · ' : '' ?><span class="selo selo-<?= e((string) $c['status']) ?>"><?= e(array_column($situacoes, 'nome', 'id')[$c['status']] ?? ucfirst((string) $c['status'])) ?></span> · responsável: <?= e($gestor) ?></p>
    </div>
  </div>
  <div class="topo-acoes">
    <?php // "Onboarding feito" (mapa do dono, 02/12/2026): cria as tarefas do inicio para o gestor, a depender do entregavel
    $onb = $onboarding ?? null; ?>
    <?php if ($onb === null): ?>
      <form method="post" action="/clientes/<?= (int) $c['id'] ?>/onboarding">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <button class="btn btn-primario" type="submit" data-confirmar="Marcar o onboarding de <?= e((string) $c['nome']) ?> como feito? Serão criadas as tarefas Resolver acessos, Preparar kickoff, Solicitar criativo, Analisar cliente<?= Onboarding::caminhos((string) (array_column($entregaveis, 'nome', 'id')[$c['entregaveis'] ?? ''] ?? ''))['lp'] ? ' e Solicitar site' : '' ?> para o responsável.">✓ Onboarding feito</button>
      </form>
    <?php else: ?>
      <span class="onb-selo<?= empty($onb['concluido_em']) ? '' : ' is-ok' ?>" title="Onboarding marcado em <?= e(date('d/m/Y', (int) strtotime((string) $onb['feito_em']))) ?>">
        <?= empty($onb['concluido_em']) ? 'Onboarding feito · tarefas do início em andamento' : 'Onboarding concluído · cliente na rotina' ?>
      </span>
    <?php endif; ?>
  </div>
</header>

<div class="ficha-grade">
  <section class="cartao">
    <div class="cartao-topo-linha">
      <h2>Dados do cliente</h2>
    </div>
    <form method="post" action="/clientes/<?= (int) $c['id'] ?>" class="grade-form" data-autosalvar="/api/clientes/<?= (int) $c['id'] ?>">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

      <h3 class="form-secao largo">Empresa e contato</h3>
      <label>Nome da Empresa <input type="text" name="nome" data-sem-emoji value="<?= e((string) $c['nome']) ?>" maxlength="120" required></label>
      <label>Nome do Contato <input type="text" name="contato_nome" data-sem-emoji value="<?= e((string) $c['contato_nome']) ?>" maxlength="120"></label>
      <label>Responsável
        <select name="gestor_id" <?= $admin ? '' : 'disabled' ?>><option value="" <?= (int) $c['gestor_id'] === 0 ? 'selected' : '' ?>>Sem responsável</option><?php foreach ($gestores as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) $g['id'] === (int) $c['gestor_id'] ? 'selected' : '' ?>><?= e((string) $g['nome']) ?></option><?php endforeach; ?></select>
      </label>
      <label>Telefone <input type="text" name="contato_telefone" data-sem-emoji value="<?= e((string) $c['contato_telefone']) ?>" maxlength="30"></label>
      <label>E-mail <input type="email" name="contato_email" value="<?= e((string) $c['contato_email']) ?>"></label>
      <label>Orçamento para Anúncios <input type="text" name="orcamento" data-sem-emoji value="<?= e((string) $c['orcamento']) ?>" maxlength="60" placeholder="Ex.: R$ 3.000/mês"></label>
      <?php /* "Site do Cliente" trocado por CNPJ | Cidade | Estado (pedido do dono, 24/11/2026); o site antigo continua guardado no banco */ ?>
      <label>CNPJ / CPF <input type="text" name="cnpj" data-sem-emoji value="<?= e((string) $c['cnpj']) ?>" maxlength="18" inputmode="numeric" placeholder="CNPJ ou CPF" data-cnpj autocomplete="off"></label>
      <label>Cidade <input type="text" name="cidade" data-sem-emoji value="<?= e((string) $c['cidade']) ?>" maxlength="80" placeholder="Ex.: Santos"></label>
      <label>Estado
        <select name="estado"><option value="">—</option><?php foreach (Clientes::UFS as $uf): ?><option value="<?= e($uf) ?>" <?= $c['estado'] === $uf ? 'selected' : '' ?>><?= e($uf) ?></option><?php endforeach; ?></select>
      </label>

      <h3 class="form-secao largo">Para os agentes</h3>
      <?php // dados que os formularios da aba Agentes ja trazem preenchidos, com o selo "da ficha" (27/11/2026) ?>
      <?php
      // contas puxadas das integracoes Meta e Google Ads (pedido do dono 30/11/2026): menu com pesquisa; sem integracao, campo de texto
      // pattern: o navegador marca o campo errado na hora, antes de salvar (validação na hora, 31/12/2026); o servidor confere de novo
      $busca = static function (string $nome, string $rotulo, array $lista, string $valor, string $placeholder, int $max, string $padrao = '', string $dica = ''): string {
          if ($lista === []) {
              $extra = $padrao !== '' ? ' pattern="' . e($padrao) . '" title="' . e($dica) . '"' : '';

              return '<label>' . e($rotulo) . ' <input type="text" name="' . e($nome) . '" data-sem-emoji value="' . e($valor) . '" maxlength="' . $max . '" placeholder="' . e($placeholder) . '"' . $extra . '></label>';
          }

          return '<div class="campo-rotulo">' . e($rotulo) . '<div class="busca" data-busca data-opcoes="' . e((string) json_encode($lista, JSON_UNESCAPED_UNICODE)) . '">'
              . '<input type="hidden" name="' . e($nome) . '" value="' . e($valor) . '"></div></div>';
      };
      ?>
      <?= $busca('meta_conta_id', 'Conta de anúncio Meta', array_map(static fn (array $a): array => ['valor' => $a['id'], 'nome' => $a['nome'], 'extra' => $a['id']], $contasPlataformas['meta_contas']), (string) $c['meta_conta_id'], 'act_123456789', 40, '\s*(?:[aA][cC][tT]_)?[0-9]{5,20}\s*', 'Só números (pode começar com act_).') ?>
      <?= $busca('google_ads_id', 'Conta do Google Ads', array_map(static fn (array $a): array => ['valor' => $a['id'], 'nome' => $a['nome'], 'extra' => $a['id']], $contasPlataformas['google_contas']), (string) $c['google_ads_id'], '123-456-7890', 20, '[^0-9]*(?:[0-9][^0-9]*){10}', 'O ID do Google Ads tem 10 números (ex.: 123-456-7890).') ?>
      <label>WhatsApp comercial <input type="text" name="whatsapp_comercial" data-sem-emoji value="<?= e((string) $c['whatsapp_comercial']) ?>" maxlength="30" placeholder="(18) 99999-0000" pattern="[^0-9]*(?:[0-9][^0-9]*){10,13}" title="Com DDD e número."></label>
      <?php if ($contasPlataformas['meta_paginas'] === []): ?>
        <label class="largo">Páginas do Facebook e Instagram <input type="text" name="meta_paginas" data-sem-emoji value="<?= e((string) $c['meta_paginas']) ?>" maxlength="1000" placeholder="facebook.com/… · @instagram"></label>
      <?php else: ?>
        <div class="campo-rotulo largo">Páginas do Facebook e Instagram
          <div class="busca busca-multi" data-busca data-busca-varias data-opcoes="<?= e((string) json_encode(array_map([Plataformas::class, 'opcaoPagina'], $contasPlataformas['meta_paginas']), JSON_UNESCAPED_UNICODE)) ?>">
            <input type="hidden" name="meta_paginas" value="<?= e((string) $c['meta_paginas']) ?>">
          </div>
        </div>
      <?php endif; ?>
      <label>Domínio do site <input type="text" name="dominio" data-sem-emoji value="<?= e((string) $c['dominio']) ?>" maxlength="120" placeholder="site.com.br" pattern="(?:[hH][tT][tT][pP][sS]?://)?(?:[a-zA-Z0-9\-]+\.)+[a-zA-Z]{2,}(?:/.*)?" title="Um domínio, ex.: site.com.br."></label>
      <?php // cores clicaveis (pedido do dono 30/11/2026): guardadas como "#rrggbb, #rrggbb" ?>
      <div class="campo-rotulo">Cores da marca
        <div class="cores-marca" data-cores-marca><input type="hidden" name="cores" value="<?= e((string) $c['cores']) ?>"></div>
      </div>
      <label>Logo (link do Drive) <input type="text" name="logo" data-sem-emoji value="<?= e((string) $c['logo']) ?>" maxlength="500" placeholder="https://drive.google.com/…"></label>
      <label class="largo">Endereço <input type="text" name="endereco" value="<?= e((string) $c['endereco']) ?>" maxlength="300" placeholder="Rua, número, bairro"></label>
      <label class="largo">Horário de atendimento <input type="text" name="horario" value="<?= e((string) $c['horario']) ?>" maxlength="200" placeholder="Seg a sex 8h às 18h · sáb 8h às 12h"></label>

      <?php // Plataformas | Entregavel, separados por uma linha (pedido do dono, 24/11/2026)
      $entregavelAtual = in_array($c['entregaveis'], array_column($entregaveis, 'id'), true) ? $c['entregaveis'] : ''; ?>
      <div class="largo plat-entregas">
        <div class="plat-entregas-col">
          <h3 class="form-secao">Plataformas</h3>
          <div class="plataformas">
            <input type="hidden" name="plataformas_enviado" value="1">
            <?php foreach ($plataformas as $chave => $rotulo): ?>
              <label class="plat">
                <input type="checkbox" name="plataformas[]" value="<?= e($chave) ?>" <?= in_array($chave, $c['plataformas'], true) ? 'checked' : '' ?>>
                <span class="plat-cartao"><?= logo_plataforma($chave) ?><span><?= e($rotulo) ?></span></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="plat-entregas-col plat-entregas-dir">
          <h3 class="form-secao">Entregáveis</h3>
          <?php // etiqueta colorida, como no ClickUp: escolher, e (admin) editar nome, cor, ordem, criar e excluir ?>
          <div class="entregavel" data-entregavel data-opcoes="<?= e((string) json_encode($entregaveis, JSON_UNESCAPED_UNICODE)) ?>" data-editar="<?= $usuario['papel'] === 'admin' ? '1' : '' ?>" data-cores="<?= e(implode(',', Clientes::CORES_ENTREGAVEL)) ?>">
            <input type="hidden" name="entregaveis" value="<?= e($entregavelAtual) ?>">
            <button type="button" class="entregavel-botao" data-entregavel-abrir aria-haspopup="listbox" aria-expanded="false"><span data-entregavel-atual>—</span></button>
          </div>
        </div>
      </div>

      <h3 class="form-secao largo">Rotina</h3>
      <?= seletor_dias($c['dias']) ?>
      <label>Turno
        <select name="turno"><?php foreach ($rotuloTurno as $chave => $rotulo): ?><option value="<?= e($chave) ?>" <?= $c['turno'] === $chave ? 'selected' : '' ?>><?= e($rotulo) ?></option><?php endforeach; ?></select>
      </label>
      <label>Situação
        <select name="status"><?php foreach ($situacoes as $s): ?><option value="<?= e($s['id']) ?>" <?= $c['status'] === $s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select>
      </label>

      <?php $temObs = trim((string) $c['observacoes']) !== ''; ?>
      <div class="form-secao largo obs-topo">
        <h3>Observações</h3>
        <div class="obs-barra" role="toolbar" aria-label="Formatar observações" data-obs-barra <?= $temObs ? 'hidden' : '' ?>>
          <button type="button" class="obs-fmt" data-formato="titulo" title="Título" aria-label="Título">#</button>
          <button type="button" class="obs-fmt obs-fmt-b" data-formato="negrito" title="Negrito" aria-label="Negrito">B</button>
          <button type="button" class="obs-fmt obs-fmt-i" data-formato="italico" title="Itálico" aria-label="Itálico">I</button>
          <button type="button" class="obs-fmt obs-fmt-u" data-formato="sublinhado" title="Sublinhado" aria-label="Sublinhado">U</button>
        </div>
      </div>
      <?php if ($temObs): ?>
        <div class="largo obs-ver" data-obs-ver>
          <div class="texto-rico recolhivel" data-recolher><?= texto_rico((string) $c['observacoes']) ?></div>
          <button class="btn btn-contorno btn-obs-editar" type="button" data-obs-editar>Editar observações</button>
        </div>
      <?php endif; ?>
      <label class="largo" data-obs-campo <?= $temObs ? 'hidden' : '' ?>><span class="sr-only">Observações</span><textarea name="observacoes" rows="<?= $temObs ? 14 : 4 ?>" maxlength="<?= Clientes::OBSERVACOES_MAX ?>"><?= e((string) $c['observacoes']) ?></textarea></label>
    </form>
  </section>

  <div class="coluna">
    <?php // acompanhamento do cliente, como os campos da Rotina no ClickUp (02/12/2026); salva na hora ?>
    <section class="cartao acomp" data-acomp-cliente="<?= (int) $c['id'] ?>">
      <h2>Acompanhamento</h2>
      <div class="acomp-grade">
        <?php foreach (Clientes::ACOMPANHAMENTO as $campo => [$rotulo, $opcoes]): $atual = (string) ($c['acomp_' . $campo] ?? ''); ?>
          <label class="acomp-campo acomp-<?= e($campo) ?>" data-valor="<?= e($atual) ?>"><span><?= e($rotulo) ?></span>
            <select data-acomp="<?= e($campo) ?>"><option value="">—</option><?php foreach ($opcoes as $v => $t): ?><option value="<?= e($v) ?>"<?= $v === $atual ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
          </label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Otimização volta para "Não feita" toda segunda e Alinhamento todo dia 1, sozinhos.</small>
    </section>
    <section class="cartao" data-ao-vivo="tarefas">
      <h2>Tarefas deste cliente</h2>
      <form method="post" action="/clientes/<?= (int) $c['id'] ?>/tarefas" class="tarefa-nova">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <label class="grow"><span class="sr-only">Nova tarefa</span><input type="text" name="titulo" maxlength="200" placeholder="Nova tarefa para este cliente…" required></label>
        <div class="calendario" data-calendario data-min="<?= e($hoje) ?>">
          <input type="hidden" name="prazo" value="">
          <button type="button" class="calendario-botao" data-cal-abrir aria-haspopup="dialog" aria-expanded="false" title="Prazo (opcional)"><?= icone('calendario') ?><span data-cal-texto>Prazo</span></button>
        </div>
        <button class="btn btn-primario" type="submit">Add +</button>
      </form>
      <?php if ($tarefas === []): ?>
        <p class="muted">Nenhuma tarefa ainda.</p>
      <?php else: ?>
        <ul class="lista-simples">
          <?php foreach (array_slice($tarefas, 0, 12) as $t): ?>
            <li class="tarefa-item">
              <span class="ponto" data-cor="<?= e((string) $t['status_cor']) ?>"></span>
              <?php // clicar na tarefa mostra os detalhes dela (pedido do dono, 24/11/2026) ?>
              <button type="button" class="grow tarefa-texto tarefa-abrir" data-tarefa-abrir aria-expanded="false">
                <span><?= e((string) $t['titulo']) ?></span>
                <small class="muted"><?= e((string) $t['status_nome']) ?><?= $t['prazo'] ? ' · ' . e(date('d/m', (int) strtotime((string) $t['prazo']))) : '' ?></small>
              </button>
              <form method="post" action="/clientes/<?= (int) $c['id'] ?>/tarefas/<?= (int) $t['id'] ?>/excluir" class="tarefa-excluir">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button class="btn btn-icone btn-excluir-tarefa" type="submit" data-confirmar="Excluir a tarefa &quot;<?= e((string) $t['titulo']) ?>&quot;?" aria-label="Excluir tarefa" title="Excluir tarefa">✕</button>
              </form>
              <div class="tarefa-detalhes" data-tarefa-detalhes hidden>
                <?php if (trim((string) $t['descricao']) !== ''): ?>
                  <div class="texto-rico"><?= texto_rico((string) $t['descricao']) ?></div>
                <?php else: ?>
                  <p class="muted">Sem detalhes escritos para esta tarefa.</p>
                <?php endif; ?>
                <dl class="tarefa-dados">
                  <dt>Status</dt><dd><?= e((string) $t['status_nome']) ?></dd>
                  <dt>Prazo</dt><dd><?= $t['prazo'] ? e(date('d/m/Y', (int) strtotime((string) $t['prazo']))) : 'Sem prazo' ?></dd>
                  <dt>Responsável</dt><dd><?= e((string) ($t['responsavel_nome'] ?? '') ?: '—') ?></dd>
                  <dt>Lista</dt><dd><?= e((string) ($t['lista_nome'] ?? '')) ?></dd>
                </dl>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="cartao" data-ao-vivo="notas">
      <h2>Notas</h2>
      <div class="notas-lista" data-notas-lista>
      <?php foreach ($notas as $nota): ?>
        <article class="nota" data-nota>
          <header class="nota-topo">
            <span><strong><?= e((string) $nota['autor']) ?></strong> <span class="muted"><?= e(date('d/m/Y H:i', (int) strtotime((string) $nota['criado_em']))) ?><?= $nota['origem'] === 'clickup' ? ' · do ClickUp' : '' ?></span></span>
            <?php if ($nota['minha']): ?>
              <span class="nota-acoes">
                <button type="button" class="btn btn-icone nota-btn" data-nota-editar title="Editar nota" aria-label="Editar nota"><?= icone('lapis') ?></button>
                <form method="post" action="/clientes/<?= (int) $c['id'] ?>/notas/<?= (int) $nota['id'] ?>/excluir">
                  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                  <button type="submit" class="btn btn-icone nota-btn nota-btn-excluir" data-confirmar="Excluir esta nota?" title="Excluir nota" aria-label="Excluir nota"><?= icone('lixeira') ?></button>
                </form>
              </span>
            <?php endif; ?>
          </header>
          <div class="texto-rico" data-nota-texto><?= texto_rico((string) $nota['texto']) ?></div>
          <?php if ($nota['minha']): ?>
            <form method="post" action="/clientes/<?= (int) $c['id'] ?>/notas/<?= (int) $nota['id'] ?>" class="nota-edicao" data-nota-form hidden>
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <textarea name="texto" rows="3" maxlength="<?= Clientes::NOTA_MAX ?>" required><?= e((string) $nota['texto']) ?></textarea>
              <span class="nota-edicao-botoes">
                <button type="button" class="btn btn-contorno btn-mini" data-nota-cancelar>Cancelar</button>
                <button type="submit" class="btn btn-primario btn-mini">Salvar</button>
              </span>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
      </div>
      <?php // notas em cima e o campo de nova nota embaixo, numa linha so, com o botao a direita (pedido do dono 30/11/2026) ?>
      <form method="post" action="/clientes/<?= (int) $c['id'] ?>/notas" class="nota-form nota-form-linha">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="text" name="texto" maxlength="<?= Clientes::NOTA_MAX ?>" placeholder="<?= empty($c['clickup_id']) ? 'Nova anotação…' : 'Nova anotação (vai também para o ClickUp)…' ?>" autocomplete="off" required>
        <button class="btn btn-primario" type="submit">Add +</button>
      </form>
    </section>

    <?php if ($clickup): ?>
        <?php
        // curtos em linha (rotulo | valor); textos longos (DADOS, ONBOARDING) em bloco, com as quebras de linha (pedido do dono 30/11/2026)
        $curtos = [['Status', (string) ($clickup['status'] ?? '')]];
        $longos = [];
        if (!empty($clickup['responsaveis'])) { $curtos[] = ['Responsáveis', implode(', ', (array) $clickup['responsaveis'])]; }
        if (!empty($clickup['tags'])) { $curtos[] = ['Etiquetas', implode(', ', (array) $clickup['tags'])]; }
        foreach ((array) ($clickup['campos'] ?? []) as $campo) {
            $v = trim((string) preg_replace("/\n\s*\n+/", "\n", (string) $campo['valor']));
            if (str_contains($v, "\n") || mb_strlen($v) > 60) { $longos[] = [(string) $campo['nome'], $v]; } else { $curtos[] = [(string) $campo['nome'], $v]; }
        }
        ?>
      <?php if ($longos !== []): ?>
      <section class="cartao">
        <h2>Dados do ClickUp</h2>
        <div class="clickup-dados">
          <?php // as linhas curtas (Status, Responsaveis, BM, Entregaveis, contrato, vendedor...) ficam ocultas, pedido do dono 30/11/2026 ?>
          <?php foreach ($longos as [$rot, $val]): ?>
            <div class="clickup-longo"><h3><?= e($rot) ?></h3><p><?= e($val) ?></p></div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
