<?php

declare(strict_types=1);

require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Clientes.php';
require_once __DIR__ . '/Listas.php';
require_once __DIR__ . '/Tarefas.php';
require_once __DIR__ . '/Automacoes.php';
require_once __DIR__ . '/Rotina.php';
require_once __DIR__ . '/Repeticoes.php'; // Tarefas que se repetem no Quadro (31/12/2026)
require_once __DIR__ . '/Importacao.php';
require_once __DIR__ . '/Pedidos.php';
require_once __DIR__ . '/Esteira.php';
require_once __DIR__ . '/Sites.php'; // Esteira de Sites
require_once __DIR__ . '/PerfilEsteira.php'; // base das esteiras de perfil (21/12/2026)
require_once __DIR__ . '/PerfilGoogle.php'; // Perfil da Empresa no Google (15/12/2026)
require_once __DIR__ . '/PerfilInstagram.php'; // Perfil do Instagram (21/12/2026)
require_once __DIR__ . '/Onboarding.php';
require_once __DIR__ . '/Mcp.php';
require_once __DIR__ . '/Plataformas.php';
require_once __DIR__ . '/Analise.php'; // Análise do dia
require_once __DIR__ . '/Gravacoes.php'; // Gravações com o videomaker
require_once __DIR__ . '/PesquisasSocial.php'; // Pesquisa de satisfação do social media
require_once __DIR__ . '/Semana.php'; // Minha semana
require_once __DIR__ . '/Metas.php'; // Metas dos gestores
require_once __DIR__ . '/AgendaGoogle.php'; // Google Agenda do videomaker
require_once __DIR__ . '/Grafico.php'; // Gráficos em SVG (24/12/2026)
require_once __DIR__ . '/Painel.php'; // Painel da operação na Visão geral (24/12/2026)
require_once __DIR__ . '/Nucleo.php';
require_once __DIR__ . '/Demo.php';
require_once __DIR__ . '/App.php';

function rotina_config(string $chave = ''): mixed
{
    static $cfg = null;
    $cfg ??= require __DIR__ . '/config.php';

    return $chave === '' ? $cfg : ($cfg[$chave] ?? null);
}

date_default_timezone_set((string) rotina_config('timezone'));
