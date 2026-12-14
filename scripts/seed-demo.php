<?php

declare(strict_types=1);

// Dados de EXEMPLO para o preview local (nao use em producao). Idempotente: se ja existe usuario, nao faz nada.
// php -d extension=pdo_sqlite -d extension=sqlite3 scripts/seed-demo.php

require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = Db::padrao();
$n = Nucleo::montar($pdo);

if ($n->auth->total() > 0) {
    echo "Banco ja tem usuarios; nada a fazer.\n";
    exit(0);
}

$admin = $n->auth->buscar($n->auth->criar('Mateus (admin)', 'admin', '1', 'admin'));
$ana = $n->auth->buscar($n->auth->criar('Ana Souza', 'ana', '1', 'gestor'));

Demo::carregar($n, $admin, $ana);

// Metas dos gestores (14/12/2026): ligadas no exemplo, com o admin participando, a carteira de hoje e alguns pontos
// para a faixa do topo da Rotina mostrar XP, degrau aceso e o proximo pulsando
$agora = new DateTimeImmutable();
$n->metas->salvarRegras($admin, ['ligado' => true, 'admins_participantes' => [(int) $admin['id']]], $agora);
$n->metas->sincronizar($agora);
foreach ([[$admin, 600, 'Pedidos de criativo da semana'], [$admin, 500, 'Decisões na Análise do dia'], [$ana, 100, 'Pedidos de criativo da semana'], [$ana, 50, 'Decisões na Análise do dia']] as [$quem, $xp, $motivo]) {
    $n->metas->ajustar($admin, (int) $quem['id'], $xp, $motivo, $agora);
}

echo "Pronto: login admin (administrador) e login ana (gestora), senha 1\n";
