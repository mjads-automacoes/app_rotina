<?php

declare(strict_types=1);

/**
 * Perfil da Empresa no Google (Google Meu Negócio, 15/12/2026): todo cliente com onboarding feito recebe a otimização do perfil.
 * Usa a tabela "esteira" com tipo = 'google'. O escritório escreve a proposta (textos prontos, item a item) e move pelas
 * ferramentas da MCP; o gestor aplica no Google, marca os itens e confirma pelos botões (Apliquei, Conferi).
 * Prazo de 3 dias úteis a partir de "Na fila"; "Falta acesso" pausa (o perfil ainda não está com a agência).
 * Só clientes novos entram sozinhos; um cliente antigo entra pelo botão do administrador (decisão do Guilherme, 14/12/2026).
 * A lógica comum com o Perfil Instagram fica em PerfilEsteira (21/12/2026).
 */
final class PerfilGoogle extends PerfilEsteira
{
    protected const TIPO = 'google';
    protected const NOME = 'Perfil Google';
    protected const PREFIXO_MCP = 'google';
    /** Itens da proposta (base-conhecimento/padrao-perfil-google.md). Os três últimos nunca vão pela API. */
    public const ITENS = ['descricao', 'categorias_secundarias', 'servicos', 'horario', 'site_utm', 'atributos', 'nome', 'categoria_principal', 'endereco', 'fotos', 'modelo_respostas'];
    public const SO_MANUAL = ['nome', 'categoria_principal', 'endereco'];
    protected const ROTULO_APLIQUEI = 'Apliquei no Google';
}
