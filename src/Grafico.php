<?php

declare(strict_types=1);

/** Graficos em SVG feitos no servidor (24/12/2026): sem biblioteca, sem estilo embutido (CSP). As cores vem das classes no app.css. */
final class Grafico
{
    private const L = 360;
    private const A = 170;
    private const BASE = 146;
    private const TOPO = 20;

    /** Colunas lado a lado ou empilhadas. $series = [['nome', 'classe', 'valores']], um valor por rotulo. */
    public static function colunas(array $rotulos, array $series, bool $empilhado = false): string
    {
        $totais = $leitura = [];
        foreach ($rotulos as $i => $r) {
            $v = array_map(static fn (array $s): int => (int) ($s['valores'][$i] ?? 0), $series);
            $totais[] = $empilhado ? array_sum($v) : max([0, ...$v]);
            $leitura[] = $r . ': ' . implode(', ', array_map(static fn (array $s, int $n): string => $s['nome'] . ' ' . $n, $series, $v));
        }
        $max = max([1, ...$totais]);
        $altura = self::BASE - self::TOPO;
        $passo = self::L / max(1, count($rotulos));
        $qtd = $empilhado ? 1 : max(1, count($series));
        $larg = min(24.0, ($passo - 10) / $qtd - 2);
        $svg = '<line class="gr-base" x1="0" x2="' . self::L . '" y1="' . self::BASE . '" y2="' . self::BASE . '"/>';

        foreach (array_values($rotulos) as $i => $r) {
            $centro = $passo * ($i + 0.5);
            $x0 = $centro - ($qtd * $larg + ($qtd - 1) * 2) / 2;
            $y = (float) self::BASE;
            $visiveis = array_keys(array_filter($series, static fn (array $s): bool => (int) ($s['valores'][$i] ?? 0) > 0));

            foreach (array_values($series) as $k => $s) {
                $v = (int) ($s['valores'][$i] ?? 0);
                $x = $empilhado ? $x0 : $x0 + $k * ($larg + 2);
                if (!$empilhado) {
                    $svg .= self::texto($x + $larg / 2, self::BASE - $v / $max * $altura - 5, (string) $v, 'gr-valor');
                }
                if ($v <= 0) {
                    continue;
                }
                $h = max(2.0, $v / $max * $altura);
                $pe = $empilhado ? $y : (float) self::BASE;
                $folga = $empilhado && $pe < self::BASE ? 2.0 : 0.0; // 2 px entre as partes empilhadas
                $ponta = !$empilhado || $k === end($visiveis);
                $svg .= self::marca($r . ' · ' . $s['nome'] . ': ' . $v, self::coluna($x, $pe - $h, $larg, max(1.0, $h - $folga), $ponta ? 4.0 : 0.0, (string) $s['classe']));
                $y -= $h;
            }
            if ($empilhado) {
                $svg .= self::texto($centro, $y - 5, (string) $totais[$i], 'gr-valor');
            }
            $svg .= self::texto($centro, self::BASE + 17, (string) $r, 'gr-rotulo');
        }

        return '<svg class="gr-colunas" viewBox="0 0 ' . self::L . ' ' . self::A . '" role="group" aria-label="' . e(implode('; ', $leitura)) . '">' . $svg . '</svg>';
    }

    /** Lista de barras deitadas: nome, barra e numero. */
    public static function barras(array $itens): string
    {
        $max = max([1, ...array_map(static fn (array $i): int => (int) $i['valor'], $itens)]);
        $h = '';
        foreach ($itens as $i) {
            $v = (int) $i['valor'];
            $h .= '<li><span class="gr-nome">' . e((string) $i['nome']) . '</span><svg class="gr-barra" aria-hidden="true">'
                . ($v > 0 ? '<rect class="s1" width="' . self::n(max(1.0, $v / $max * 100)) . '%" height="12" rx="3" data-dica="' . e($i['nome'] . ': ' . $v) . '"/>' : '') . '</svg><strong>' . $v . '</strong></li>';
        }

        return '<ul class="gr-lista">' . $h . '</ul>';
    }

    /** Uma faixa dividida em partes (semaforo), com 2 px de folga entre elas. */
    public static function faixa(array $itens): string
    {
        $total = array_sum(array_map(static fn (array $i): int => (int) $i['valor'], $itens));
        $x = 0.0;
        $svg = '';
        foreach ($itens as $i) {
            if ((int) $i['valor'] <= 0) {
                continue;
            }
            $w = (int) $i['valor'] / $total * 100;
            $svg .= '<rect class="gr-' . e((string) $i['classe']) . '" x="' . self::n($x) . '%" width="' . self::n($w) . '%" height="14" data-dica="' . e($i['nome'] . ': ' . $i['valor']) . '"/>';
            if ($x > 0) {
                $svg .= '<rect class="gr-folga" x="' . self::n($x) . '%" width="2" height="14"/>';
            }
            $x += $w;
        }

        return '<svg class="gr-faixa" aria-hidden="true">' . $svg . '</svg>';
    }

    /** Os mesmos numeros do grafico, em tabela. */
    public static function tabela(string $titulo, array $rotulos, array $series): string
    {
        $h = '<tr><th scope="col">' . e($titulo) . '</th>' . implode('', array_map(static fn (array $s): string => '<th scope="col">' . e((string) $s['nome']) . '</th>', $series)) . '</tr>';
        foreach (array_values($rotulos) as $i => $r) {
            $h .= '<tr><th scope="row">' . e((string) $r) . '</th>' . implode('', array_map(static fn (array $s): string => '<td>' . (int) ($s['valores'][$i] ?? 0) . '</td>', $series)) . '</tr>';
        }

        return '<details class="pn-mais"><summary>Ver números</summary><table class="gr-tabela">' . $h . '</table></details>';
    }

    private static function marca(string $dica, string $forma): string
    {
        return '<g class="gr-marca" tabindex="0" role="img" aria-label="' . e($dica) . '" data-dica="' . e($dica) . '">' . $forma . '</g>';
    }

    /** Coluna com a ponta de cima arredondada e a base reta. */
    private static function coluna(float $x, float $y, float $l, float $h, float $raio, string $classe): string
    {
        $r = min($raio, $l / 2, $h);

        return '<path class="' . e($classe) . '" d="M' . self::n($x) . ' ' . self::n($y + $h) . 'v' . self::n($r - $h) . 'q0 ' . self::n(-$r) . ' ' . self::n($r) . ' ' . self::n(-$r)
            . 'h' . self::n($l - 2 * $r) . 'q' . self::n($r) . ' 0 ' . self::n($r) . ' ' . self::n($r) . 'v' . self::n($h - $r) . 'z"/>';
    }

    private static function texto(float $x, float $y, string $t, string $classe): string
    {
        return '<text class="' . $classe . '" x="' . self::n($x) . '" y="' . self::n($y) . '" text-anchor="middle">' . e($t) . '</text>';
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
