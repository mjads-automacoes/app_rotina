<?php
/** @var Request $r @var array $usuario @var string $hoje */
// Gravações com o videomaker (09/12/2026): o gestor pede um turno, o videomaker confirma ou recusa. A tela é montada pelo gravacoes.js a partir de /api/gravacoes.
?>
<section id="gravacoes" class="gravacoes" data-papel="<?= e((string) $usuario['papel']) ?>" data-eu="<?= (int) $usuario['id'] ?>" data-hoje="<?= e($hoje) ?>" data-cliente="<?= (int) ($r->query['cliente'] ?? 0) ?>">
  <header class="pagina-topo">
    <div>
      <h1>Gravações</h1>
      <p class="muted" id="gravLido">Carregando…</p>
    </div>
    <div class="grav-legenda muted" aria-hidden="true">
      <span class="grav-bolinha is-livre"></span> livre
      <span class="grav-bolinha is-aguardando"></span> aguardando
      <span class="grav-bolinha is-confirmada"></span> confirmada
      <span class="grav-bolinha is-agenda"></span> ocupado
    </div>
  </header>

  <div id="gravGoogleFaixa" class="aviso aviso-info grav-aviso" role="status" hidden></div>
  <div id="agenda-google" class="agenda-google" hidden></div>

  <div id="gravAviso" class="aviso aviso-info grav-aviso" role="status" hidden></div>

  <section class="cartao grav-aguardando" hidden aria-labelledby="gravAguardandoTitulo">
    <h2 id="gravAguardandoTitulo">Aguardando você</h2>
    <div id="gravAguardando" class="grav-lista" aria-live="polite"></div>
  </section>

  <div class="grav-corpo">
    <section class="cartao grav-grade-caixa" aria-labelledby="gravGradeTitulo">
      <h2 id="gravGradeTitulo">Turnos das próximas semanas</h2>
      <p class="muted grav-dica">Clique num turno livre para pedir a gravação.</p>
      <div id="gravGrade" class="grav-grade" aria-live="polite"></div>
    </section>

    <form id="gravForm" class="cartao grav-form" hidden novalidate>
      <h2 id="gravFormTitulo">Pedir gravação</h2>
      <label>
        <span>Cliente</span>
        <select name="cliente_id" required></select>
      </label>
      <label>
        <span>Roteiro (link)</span>
        <input type="url" name="roteiro_link" placeholder="https://docs.google.com/…" autocomplete="off">
      </label>
      <label class="check"><input type="checkbox" name="roteiro_escritorio"> Escritório faz o roteiro</label>
      <label>
        <span>Referência (opcional)</span>
        <input type="url" name="referencia_link" placeholder="Link de um vídeo ou perfil de referência" autocomplete="off">
      </label>
      <label>
        <span>Local</span>
        <input type="text" name="local" maxlength="300" placeholder="Endereço da gravação" autocomplete="off">
      </label>
      <label>
        <span>Observação</span>
        <textarea name="observacao" rows="3" maxlength="1000" placeholder="Algo que o videomaker precisa saber"></textarea>
      </label>
      <div class="grav-form-acoes">
        <button class="btn btn-primario" type="submit">Pedir gravação</button>
        <button class="btn btn-contorno" type="button" data-acao="fechar-form">Fechar</button>
      </div>
    </form>
  </div>

  <section class="cartao" aria-labelledby="gravProximasTitulo">
    <h2 id="gravProximasTitulo">Próximas gravações</h2>
    <div id="gravProximas" class="grav-lista" aria-live="polite"><p class="muted">Carregando…</p></div>
  </section>
</section>
