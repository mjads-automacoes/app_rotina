<?php
/** @var array $pesquisa @var string $erro @var string $nota @var string $falta */
$meses = ['01' => 'janeiro', '02' => 'fevereiro', '03' => 'março', '04' => 'abril', '05' => 'maio', '06' => 'junho', '07' => 'julho', '08' => 'agosto', '09' => 'setembro', '10' => 'outubro', '11' => 'novembro', '12' => 'dezembro'];
[$ano, $mm] = explode('-', $pesquisa['mes']) + [1 => ''];
$mesExtenso = ($meses[$mm] ?? $pesquisa['mes']) . ' de ' . $ano;
?>
<div class="cartao form-centro pesquisa">
  <h1>Como está o seu Instagram com a MJ ADS?</h1>
<?php if ($pesquisa['respondida']): ?>
  <p class="pesquisa-obrigado" role="status">Obrigado! Sua resposta já chegou para a equipe.</p>
<?php else: ?>
  <p class="pesquisa-sub"><?= e($pesquisa['nome']) ?> · pesquisa de <?= e($mesExtenso) ?></p>
  <?php if ($erro !== ''): ?><div class="aviso aviso-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
  <form class="form-centro" method="post" action="/pesquisa/<?= e(basename(rtrim($r->caminho, "/"))) ?>">
    <fieldset class="pesquisa-notas">
      <legend>De 0 a 10, que nota você dá para o nosso trabalho de social media?</legend>
      <div class="pesquisa-botoes">
<?php for ($i = 0; $i <= 10; $i++): ?>
        <label class="pesquisa-nota"><input type="radio" name="nota" value="<?= $i ?>"<?= $nota === (string) $i ? ' checked' : '' ?>><span><?= $i ?></span></label>
<?php endfor; ?>
      </div>
    </fieldset>
    <label>O que falta para ser 10?
      <textarea name="falta" maxlength="1000" rows="5" placeholder="Pode falar à vontade: tipo de post, fotos, textos, cores, assuntos…"><?= e($falta) ?></textarea>
    </label>
    <p class="pesquisa-aviso">Obrigatório se a nota for menor que 10.</p>
    <button class="btn btn-primario" type="submit">Enviar</button>
  </form>
<?php endif; ?>
</div>
