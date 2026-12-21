<?php

declare(strict_types=1);

/** Falta de permissao (HTTP 403). */
class AcessoNegado extends RuntimeException
{
}

function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Endereco de um arquivo de public/assets com a marca da versao (?v=...). Quando o arquivo muda, o endereco muda,
 * e o navegador e a Cloudflare buscam o novo em vez de usar a copia guardada (ate 4 horas).
 */
function asset(string $arquivo): string
{
    static $marcas = [];
    $arquivo = basename($arquivo);

    if (!isset($marcas[$arquivo])) {
        $caminho = dirname(__DIR__) . '/public/assets/' . $arquivo;
        $marcas[$arquivo] = is_file($caminho) ? substr((string) md5_file($caminho), 0, 10) : '';
    }

    return '/assets/' . $arquivo . ($marcas[$arquivo] !== '' ? '?v=' . $marcas[$arquivo] : '');
}

/**
 * Texto com formatacao simples (o markdown da descricao do ClickUp) em HTML seguro.
 * Tudo e escapado ANTES de formatar: so saem as tags criadas aqui. Links so http(s).
 * Entende: # titulos, **negrito**, *italico* / _italico_, ~~riscado~~, `codigo`, listas (-, *, 1.), > citacao, --- e [texto](url).
 */
function texto_rico(string $texto): string
{
    $linhas = preg_split('/\R/u', trim($texto)) ?: [];
    $html = '';
    $lista = '';
    $paragrafo = [];

    $fecharParagrafo = static function () use (&$paragrafo, &$html): void {
        if ($paragrafo !== []) {
            $html .= '<p>' . implode('<br>', $paragrafo) . '</p>';
            $paragrafo = [];
        }
    };
    $fecharLista = static function () use (&$lista, &$html): void {
        if ($lista !== '') {
            $html .= '</' . $lista . '>';
            $lista = '';
        }
    };

    foreach ($linhas as $linha) {
        $limpa = trim($linha);

        if ($limpa === '') {
            $fecharParagrafo();
            $fecharLista();
            continue;
        }

        if (preg_match('/^(#{1,6})\s+(.+)$/u', $limpa, $m)) {
            $fecharParagrafo();
            $fecharLista();
            $nivel = min(6, strlen($m[1]) + 2); // # vira h3: a ficha ja tem h1 e h2
            $html .= '<h' . $nivel . '>' . texto_rico_linha($m[2]) . '</h' . $nivel . '>';
            continue;
        }

        if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $limpa)) {
            $fecharParagrafo();
            $fecharLista();
            $html .= '<hr>';
            continue;
        }

        if (preg_match('/^(?:[-*+]\s+(?:\[[ xX]\]\s*)?|(\d+)[.)]\s+)(.*)$/u', $limpa, $m)) {
            $fecharParagrafo();
            $tipo = ($m[1] ?? '') !== '' ? 'ol' : 'ul';

            if ($lista !== $tipo) {
                $fecharLista();
                $html .= '<' . $tipo . '>';
                $lista = $tipo;
            }

            $html .= '<li>' . texto_rico_linha($m[2]) . '</li>';
            continue;
        }

        if (preg_match('/^>\s?(.*)$/u', $limpa, $m)) {
            $fecharParagrafo();
            $fecharLista();
            $html .= '<blockquote>' . texto_rico_linha($m[1]) . '</blockquote>';
            continue;
        }

        $fecharLista();
        $paragrafo[] = texto_rico_linha($limpa);
    }

    $fecharParagrafo();
    $fecharLista();

    return $html;
}

/** Formatacao dentro de uma linha. Escapa primeiro; depois troca as marcas por tags. */
function texto_rico_linha(string $linha): string
{
    $s = e($linha);
    $guardados = [];
    $guardar = static function (string $html) use (&$guardados): string {
        $guardados[] = $html;

        return "\x00" . (count($guardados) - 1) . "\x00";
    };
    // links e codigo saem do caminho antes do negrito/italico, para um "_" no endereco nao virar italico
    $s = (string) preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)"]+)\)/u', static fn (array $m): string => $guardar('<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>'), $s);
    $s = (string) preg_replace_callback('/`([^`]+)`/u', static fn (array $m): string => $guardar('<code>' . $m[1] . '</code>'), $s);
    $s = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
    $s = (string) preg_replace('/__(.+?)__/u', '<strong>$1</strong>', $s);
    $s = (string) preg_replace('/~~(.+?)~~/u', '<s>$1</s>', $s);
    $s = (string) preg_replace('/\+\+(.+?)\+\+/u', '<u>$1</u>', $s); // sublinhado (botao U das observacoes)
    $s = (string) preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $s);
    $s = (string) preg_replace('/(?<![\w])_(?!\s)(.+?)(?<!\s)_(?![\w])/u', '<em>$1</em>', $s);

    return (string) preg_replace_callback('/\x00(\d+)\x00/', static fn (array $m): string => $guardados[(int) $m[1]], $s);
}

/** Icones de traco (24x24), herdam a cor do texto. */
function icone(string $nome): string
{
    static $i = [
        'rotina' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'tarefas' => '<rect x="3" y="4" width="5" height="16" rx="1.5"/><rect x="10" y="4" width="5" height="10" rx="1.5"/><rect x="17" y="4" width="4" height="13" rx="1.5"/>',
        'clientes' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'automacoes' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'lapis' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'robo' => '<rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4"/><circle cx="12" cy="3" r="1"/><circle cx="9" cy="14" r="1.2"/><circle cx="15" cy="14" r="1.2"/><path d="M2 13v3M22 13v3"/>',
        'calendario' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'elo' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'importar' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'equipe' => '<path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6z"/>',
        'conta' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'sol' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'lua' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'recolher' => '<rect x="3" y="3" width="18" height="18" rx="3"/><line x1="9" y1="3" x2="9" y2="21"/><polyline points="16 15 13 12 16 9"/>',
        'menu' => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'sair' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'lixeira' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'mais' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'busca' => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'camera' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/>',
        'painel' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'video' => '<rect x="2" y="6" width="14" height="12" rx="2"/><polygon points="22 8 16 12 22 16 22 8"/>',
        // Minhas metas (14/12/2026): medalha com fita
        'medalha' => '<circle cx="12" cy="8" r="6"/><polyline points="8.5 12.8 7 22 12 19 17 22 15.5 12.8"/>',
        'atualizar' => '<polyline points="23 4 23 10 17 10"/><path d="M20.5 15a9 9 0 1 1-2.1-9.4L23 10"/>',
    ];

    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($i[$nome] ?? '') . '</svg>';
}

/**
 * Logo da Rotina ADS (identidade enviada pelo dono 16/12/2026): calendario com o check e o arco.
 * As cores vem do tema (--logo-a/--logo-b no CSS); cada chamada usa um id proprio de gradiente
 * para nao sumir quando outra copia estiver escondida (display: none).
 */
function logo_rotina(string $classe = 'logo-rotina'): string
{
    static $n = 0;
    $id = 'lr' . (++$n);
    $g = 'url(#' . $id . ')';

    return '<svg class="' . e($classe) . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
        . '<defs><linearGradient id="' . $id . '" gradientUnits="userSpaceOnUse" x1="6" y1="12" x2="58" y2="52"><stop offset="0" class="lr-a"/><stop offset="1" class="lr-b"/></linearGradient></defs>'
        . '<g transform="rotate(-6 30 32)">'
        . '<rect x="8.5" y="15" width="38" height="33" rx="8.5" fill="none" stroke="' . $g . '" stroke-width="5.6"/>'
        . '<path d="M19.5 31.5l6.6 6.6L37.5 26.4" fill="none" stroke="' . $g . '" stroke-width="5.8" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<rect class="lr-anel" x="16" y="7" width="6" height="13" rx="3" fill="' . $g . '"/>'
        . '<rect class="lr-anel" x="24.5" y="7" width="6" height="13" rx="3" fill="' . $g . '"/>'
        . '<rect class="lr-anel" x="33" y="7" width="6" height="13" rx="3" fill="' . $g . '"/>'
        . '</g>'
        . '<path d="M10 57.5C31 59 52 48.5 57 34c2-5.8.2-10-3.6-12 1.4 3.4 1.5 7-.1 10.8C48.6 44 31.6 53.8 10 57.5z" fill="' . $g . '"/>'
        . '</svg>';
}

/** Logos coloridas das plataformas de anuncio (so Google e Meta). */
function logo_plataforma(string $chave): string
{
    // logo do ClickUp (pedido do dono 30/11/2026): arco de baixo roxo-azul e a seta de cima rosa-amarelo
    if ($chave === 'clickup') {
        return '<svg class="logo-plat" viewBox="0 0 24 24" aria-hidden="true"><defs><linearGradient id="cu-arco" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8930fd"/><stop offset="1" stop-color="#49ccf9"/></linearGradient><linearGradient id="cu-seta" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ff02f0"/><stop offset="1" stop-color="#ffc800"/></linearGradient></defs><path fill="url(#cu-arco)" d="M2 18.4l3.7-2.8c2 2.6 4.1 3.8 6.3 3.8s4.2-1.2 6.1-3.7l3.8 2.7C19.1 22.1 15.8 24 12 24s-7.1-1.9-10-5.6z"/><path fill="url(#cu-seta)" d="M12 6.1 5.4 11.8 2.3 8.2 12 0l9.6 8.2-3.1 3.6z"/></svg>';
    }

    if ($chave === 'google') {
        return '<svg class="logo-plat" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3l5.7-5.7C34 6.1 29.3 4 24 4 13 4 4 13 4 24s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.700 15.100 19 12 24 12c3.100 0 5.800 1.200 8 3l5.700-5.700C34 6.100 29.300 4 24 4 16.300 4 9.700 8.300 6.300 14.700z"/><path fill="#4CAF50" d="M24 44c5.200 0 9.900-2 13.400-5.200l-6.200-5.200C29.200 35.100 26.700 36 24 36c-5.200 0-9.600-3.300-11.300-7.900l-6.500 5C9.500 39.600 16.200 44 24 44z"/><path fill="#1976D2" d="M43.600 20.100H42V20H24v8h11.300c-.8 2.200-2.200 4.200-4.100 5.600l6.200 5.200C37 39.200 44 34 44 24c0-1.300-.1-2.600-.4-3.900z"/></svg>';
    }

    if ($chave === 'meta') {
        return '<svg class="logo-plat" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 12c-1.800-2.600-3.400-4.500-5.400-4.500C4.400 7.500 3 9.500 3 12s1.400 4.500 3.600 4.500c2 0 3.600-1.900 5.400-4.500zm0 0c1.800 2.600 3.400 4.500 5.400 4.500 2.200 0 3.600-2 3.600-4.500s-1.400-4.500-3.600-4.500c-2 0-3.600 1.900-5.400 4.500z" stroke="#0A7CFF" stroke-width="2.300" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

    return '';
}

/** Menu de selecao dos dias da rotina (varias opcoes). */
function seletor_dias(array $marcados): string
{
    $dias = ['segunda' => 'Segunda-feira', 'terca' => 'Terça-feira', 'quarta' => 'Quarta-feira', 'quinta' => 'Quinta-feira', 'sexta' => 'Sexta-feira'];
    $curto = ['segunda' => 'Seg', 'terca' => 'Ter', 'quarta' => 'Qua', 'quinta' => 'Qui', 'sexta' => 'Sex'];
    $sel = array_values(array_filter(array_keys($dias), static fn (string $d): bool => in_array($d, $marcados, true)));
    $rotulo = count($sel) === 0 ? 'Selecione os dias' : (count($sel) === 5 ? 'Segunda a sexta' : implode(', ', array_map(static fn (string $d): string => $curto[$d], $sel)));
    $h = '<div class="campo-multi"><span class="campo-rotulo">Dias da rotina</span><details class="multi" data-multi><summary><span data-multi-rotulo>' . e($rotulo) . '</span></summary><div class="multi-lista"><input type="hidden" name="dias_enviado" value="1">';

    foreach ($dias as $chave => $nome) {
        $h .= '<label class="check"><input type="checkbox" name="dias[]" value="' . e($chave) . '" data-curto="' . e($curto[$chave]) . '"' . (in_array($chave, $sel, true) ? ' checked' : '') . '> ' . e($nome) . '</label>';
    }

    return $h . '</div></details></div>';
}

/** Sessao em memoria (nos testes) ou ligada a $_SESSION (index.php). */
final class Sessao
{
    public array $d = [];
    public int $renovacoes = 0;

    public function __construct(private bool $nativa = false)
    {
    }

    /** Novo id de sessao (contra fixacao de sessao) ao entrar e sair. */
    public function renovar(): void
    {
        $this->renovacoes++;

        if ($this->nativa && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}

final class Request
{
    public array $headers = [];

    public function __construct(
        public string $metodo,
        public string $caminho,
        public array $query,
        public array $post,
        array $headers,
        public string $ip,
        public Sessao $sessao,
    ) {
        foreach ($headers as $k => $v) {
            $this->headers[strtolower((string) $k)] = (string) $v;
        }
    }

    public function header(string $nome): string
    {
        return $this->headers[strtolower($nome)] ?? '';
    }
}

final class Response
{
    public function __construct(public int $status = 200, public array $headers = [], public string $body = '')
    {
    }

    public static function html(string $corpo, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'text/html; charset=utf-8'], $corpo);
    }

    public static function json(array $dados, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'], (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function redirect(string $para): self
    {
        return new self(302, ['Location' => $para], '');
    }
}

final class View
{
    public static function render(string $nome, array $vars = []): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require dirname(__DIR__) . '/views/' . $nome . '.php';

        return (string) ob_get_clean();
    }
}
