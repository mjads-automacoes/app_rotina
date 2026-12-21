<?php

declare(strict_types=1);

/**
 * Perfil do Instagram (21/12/2026): todo cliente com onboarding feito recebe a bio, o nome, os links e os ajustes do perfil
 * prontos (base-conhecimento/padrao-perfil-instagram.md). Usa a tabela "esteira" com tipo = 'instagram'.
 * A API do Instagram só lê o perfil: quem aplica é o gestor, item a item; depois do Apliquei o escritório confere pela API.
 * "Otimizado" quer dizer perfil inteiro pronto: o escritório só põe lá com todos os itens marcados (o Conferi do gestor sempre vale).
 * O escritório nunca põe em "Não fazer" (cliente sem Instagram: pendência e "Falta acesso"; quem decide é o gestor).
 */
final class PerfilInstagram extends PerfilEsteira
{
    protected const TIPO = 'instagram';
    protected const NOME = 'Perfil Instagram';
    protected const PREFIXO_MCP = 'instagram';
    public const ITENS = ['antes', 'nome_perfil', 'bio', 'links', 'categoria', 'botoes_contato', 'destaques', 'foto_perfil'];
    /** Nada vai pela API: a do Instagram não edita perfil. */
    public const SO_MANUAL = self::ITENS;
    /** Só leitura ("como está hoje"): não tem caixinha de feito. */
    public const SEM_MARCAR = ['antes'];
    protected const ROTULO_APLIQUEI = 'Apliquei no Instagram';

    protected function motivoParaNaoOtimizar(array $extra): ?string
    {
        $faltam = array_column(array_filter($extra['proposta'], static fn (array $i): bool => !in_array($i['id'], static::SEM_MARCAR, true) && empty($i['feito'])), 'titulo');

        return $faltam === [] ? null : 'Faltam itens marcados: ' . implode(', ', $faltam) . '.';
    }
}
