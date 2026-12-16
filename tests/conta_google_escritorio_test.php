<?php

declare(strict_types=1);

// Conta Google Ads gravada pelo escritório (16/12/2026): a ficha tinha a conta e a Rotina não.
// Preenche vazio; para trocar uma conta já preenchida precisa de "substituir".

function conta_google_mcp(Nucleo $n, string $agente, array $args): array
{
    return $n->mcp->mensagem(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'definir_conta_google', 'arguments' => $args]], $agente)['result'];
}

t('conta google: escritório preenche a conta vazia, no formato 123-456-7890', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'VENOM']);
    $r = conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '9432048380']);
    ok(empty($r['isError']), json_encode($r));
    eq(['', '943-204-8380'], [$r['structuredContent']['antes'], $r['structuredContent']['depois']]);
    eq('943-204-8380', $n->clientes->buscar($admin, $id)['google_ads_id']);
});

t('conta google: conta diferente já preenchida só troca com substituir; a mesma conta não muda nada', function (): void {
    [$n, $admin, $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'ELIAS']);
    conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '488-853-1486']);
    $r = conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '1111111111']);
    ok(($r['isError'] ?? false) && str_contains($r['content'][0]['text'], 'substituir'), json_encode($r));
    eq('488-853-1486', $n->clientes->buscar($admin, $id)['google_ads_id']);
    $mesma = conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '4888531486']);
    ok(empty($mesma['isError']) && $mesma['structuredContent']['mudou'] === false);
    conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '1111111111', 'substituir' => true]);
    eq('111-111-1111', $n->clientes->buscar($admin, $id)['google_ads_id']);
});

t('conta google: recusa número inválido, cliente inexistente e chave de agente', function (): void {
    [$n, , $ana] = nucleo_teste();
    $id = $n->clientes->criar($ana, ['nome' => 'X']);
    ok(conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => $id, 'google_ads_id' => '12345'])['isError'] ?? false);
    ok(conta_google_mcp($n, Mcp::ESCRITORIO, ['cliente_id' => 99999, 'google_ads_id' => '9432048380'])['isError'] ?? false);
    ok(conta_google_mcp($n, 'criativos', ['cliente_id' => $id, 'google_ads_id' => '9432048380'])['isError'] ?? false);
});
