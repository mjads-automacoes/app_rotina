<?php

declare(strict_types=1);

// Pedido de rastreamento da landing page pela aba Agentes (16/12/2026): antes só pelo WhatsApp.

t('rastreamento: o Gestor de Tráfego tem a opção com link, plataforma e códigos opcionais', function (): void {
    [$n] = nucleo_teste();
    $e = $n->pedidos->esquema();
    $f = $e['agents']['gestor_trafego']['forms']['rastreamento'] ?? null;
    ok($f !== null, 'tipo existe');
    eq('Rastreamento da landing page', $f['label']);
    eq(['link_lp', 'plataformas', 'codigo_google', 'codigo_gtm', 'observacao'], array_column($f['fields'], 'id'));
    eq(['link_lp', 'plataformas'], array_column(array_filter($f['fields'], static fn (array $c): bool => !empty($c['required'])), 'id'));
    ok(in_array('gestor_trafego.rastreamento', $e['min_lead_time']['same_day_types'], true), 'prazo no mesmo dia');
    eq($e['agents']['gestor_trafego']['forms']['outro']['fields'], $e['agents']['criativos']['forms']['outro']['fields']);
});

t('rastreamento: criar com link e plataforma vai para a fila; sem link é recusado', function (): void {
    [$n, , $ana] = nucleo_teste();
    $cli = $n->clientes->criar($ana, ['nome' => 'OFICINA']);
    $base = ['agente' => 'gestor_trafego', 'tipo' => 'rastreamento', 'cliente_id' => $cli, 'prioridade' => 'normal', 'prazo' => date('Y-m-d', strtotime('+1 day')),
        'campos' => ['link_lp' => 'https://oficina.com.br', 'plataformas' => ['google', 'meta'], 'codigo_google' => 'AW-123/abc']];
    $id = $n->pedidos->criar($ana, $base);
    $p = $n->pedidos->obter($ana, $id);
    eq(['a_fazer', 'Rastreamento da landing page', 'AW-123/abc'], [$p['status'], $p['tipo_nome'], $p['campos']['codigo_google']]);
    $sem = $base;
    unset($sem['campos']['link_lp']);
    lanca(fn () => $n->pedidos->criar($ana, $sem), 'Link da landing page');
});
