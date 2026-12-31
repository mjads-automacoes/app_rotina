<?php

declare(strict_types=1);

/** Monta os servicos ligados ao mesmo banco (uma unica instancia de cada). */
final class Nucleo
{
    public Auth $auth;
    public Clientes $clientes;
    public Listas $listas;
    public Tarefas $tarefas;
    public Automacoes $automacoes;
    public Repeticoes $repeticoes; // Tarefas que se repetem no Quadro (31/12/2026)
    public Rotina $rotina;
    public Importacao $importacao;
    public Pedidos $pedidos;
    public Mcp $mcp;
    public Plataformas $plataformas;
    public Onboarding $onboarding;
    public Esteira $esteira;
    public Sites $sites; // Esteira de Sites
    public PerfilGoogle $perfilGoogle; // Perfil da Empresa no Google (15/12/2026)
    public PerfilInstagram $perfilInstagram; // Perfil do Instagram (21/12/2026)
    public Analise $analise; // Análise do dia
    public Gravacoes $gravacoes; // Gravações com o videomaker
    public PesquisasSocial $pesquisas; // Pesquisa de satisfação do social media
    public Semana $semana; // Minha semana
    public Metas $metas; // Metas dos gestores
    public AgendaGoogle $agendaGoogle; // Google Agenda do videomaker
    public Painel $painel; // Painel da operação na Visão geral

    private function __construct(public PDO $pdo, ?callable $transporteGoogle = null, ?array $cfgGoogle = null)
    {
        $this->auth = new Auth($pdo);
        $this->clientes = new Clientes($pdo);
        $this->listas = new Listas($pdo);
        $this->tarefas = new Tarefas($pdo);
        $this->automacoes = new Automacoes($pdo, $this->tarefas, $this->clientes, $this->auth);
        $this->tarefas->definirAutomacoes($this->automacoes);
        $this->repeticoes = new Repeticoes($pdo, $this->tarefas, $this->auth);
        $this->automacoes->definirRepeticoes($this->repeticoes);
        $this->rotina = new Rotina($pdo, $this->tarefas, $this->automacoes);
        $this->importacao = new Importacao($pdo, $this->clientes);
        $this->pedidos = new Pedidos($pdo, $this->clientes);
        $this->plataformas = new Plataformas($pdo, $this->importacao);
        $this->esteira = new Esteira($pdo, $this->clientes);
        $this->sites = new Sites($pdo, $this->clientes);
        $this->perfilGoogle = new PerfilGoogle($pdo, $this->clientes);
        $this->perfilInstagram = new PerfilInstagram($pdo, $this->clientes);
        $this->onboarding = new Onboarding($pdo, $this->tarefas, $this->clientes, $this->esteira, $this->sites, $this->perfilGoogle, $this->perfilInstagram);
        $this->analise = new Analise($pdo); // Análise do dia
        $this->gravacoes = new Gravacoes($pdo, $this->esteira); // Gravações com o videomaker
        $this->pesquisas = new PesquisasSocial($pdo); // Pesquisa de satisfação do social media
        $this->semana = new Semana($pdo, $this->clientes); // Minha semana
        $this->metas = new Metas($pdo, $this->rotina, $this->clientes); // Metas dos gestores
        $this->painel = new Painel($pdo, $this->esteira, $this->sites, $this->perfilGoogle, $this->perfilInstagram); // Visão geral
        $this->agendaGoogle = new AgendaGoogle($pdo, $this->importacao, $this->gravacoes, $cfgGoogle ?? [
            'client_id' => (string) rotina_config('google_client_id'),
            'client_secret' => (string) rotina_config('google_client_secret'),
            'url_publica' => (string) rotina_config('url_publica'),
        ], $transporteGoogle);
        $this->mcp = new Mcp($pdo, $this->pedidos, $this->clientes, $this->importacao, $this->esteira, $this->analise, $this->gravacoes, $this->sites, $this->pesquisas, $this->semana, $this->perfilGoogle, $this->onboarding, $this->perfilInstagram); // Gravações e Sites: o Mcp recebe as classes
    }

    /** $transporteGoogle e $cfgGoogle: só os testes passam (transporte falso e config do Google). */
    public static function montar(PDO $pdo, ?callable $transporteGoogle = null, ?array $cfgGoogle = null): self
    {
        return new self($pdo, $transporteGoogle, $cfgGoogle);
    }

    /** Usuario "Sistema": quem age quando uma automacao roda. */
    public static function sistema(): array
    {
        return ['id' => null, 'nome' => 'Sistema', 'papel' => 'admin', 'sistema' => true];
    }
}
