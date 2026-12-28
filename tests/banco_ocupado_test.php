<?php

declare(strict_types=1);

// Banco ocupado (28/12/2026): ler uma linha e gravar em seguida, enquanto outro processo grava, tem de esperar a vez
// (busy_timeout). Antes, a leitura ficava aberta e o SQLite devolvia "database is locked" na hora: o /mcp dava erro 500.

t('gravar logo depois de ler espera a vez quando outro processo esta gravando', function (): void {
    $dir = sys_get_temp_dir() . '/rotina-ocupado-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $arq = $dir . '/b.sqlite';
    $pdo = Db::open($arq);
    $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT)');
    $pdo->exec("INSERT INTO t (v) VALUES ('a'), ('b')");

    $script = $dir . '/outro.php';
    file_put_contents($script, '<?php require ' . var_export(dirname(__DIR__) . '/src/Db.php', true) . ';
        $p = Db::open(' . var_export($arq, true) . '); $p->exec("BEGIN IMMEDIATE"); $p->exec("UPDATE t SET v = \'outro\' WHERE id = 2");
        echo "travou\n"; usleep(700000); $p->exec("COMMIT");');

    foreach (['fetch', 'fetchColumn'] as $modo) {
        $ext = extension_loaded('pdo_sqlite') && php_ini_loaded_file() === false ? ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3'] : [];
        $proc = proc_open([PHP_BINARY, ...$ext, $script], [1 => ['pipe', 'w']], $canos);
        eq('travou', trim((string) fgets($canos[1])), 'o outro processo segurou o banco');

        $st = $pdo->prepare('SELECT id, v FROM t WHERE id >= ? ORDER BY id');
        $st->execute([1]);
        ok($st->{$modo}() !== false, 'leu a linha');
        $pdo->prepare('UPDATE t SET v = ? WHERE id = 1')->execute([$modo]); // antes: "database is locked"
        proc_close($proc);
        eq($modo, $pdo->query('SELECT v FROM t WHERE id = 1')->fetchColumn(), 'gravou depois de esperar');
    }

    unset($st, $pdo);
    array_map('unlink', glob($dir . '/*') ?: []);
    rmdir($dir);
});
