<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/iol_client.php';
require_once __DIR__ . '/calc.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        throw new RuntimeException('JSON de entrada inválido');
    }

    // Validar campos requeridos
    $required = ['ticker', 'mercado', 'cantAcciones', 'cantCalls', 'strike', 'primaPorLote', 'diasVencimiento'];
    foreach ($required as $field) {
        if (!isset($input[$field]) || $input[$field] === '') {
            throw new RuntimeException("Campo requerido: {$field}");
        }
    }

    $ticker = trim($input['ticker']);
    $mercado = trim($input['mercado']);
    $cantAcciones = (int)$input['cantAcciones'];
    $cantCalls = (int)$input['cantCalls'];
    $strike = (float)$input['strike'];
    $primaPorLote = (float)$input['primaPorLote'];
    $diasVencimiento = (int)$input['diasVencimiento'];

    // Validaciones de rango
    if ($cantAcciones <= 0) throw new RuntimeException('La cantidad de acciones debe ser positiva');
    if ($cantCalls <= 0) throw new RuntimeException('La cantidad de calls debe ser positiva');
    if ($strike <= 0) throw new RuntimeException('El strike debe ser positivo');
    if ($primaPorLote < 0) throw new RuntimeException('La prima no puede ser negativa');
    if ($diasVencimiento <= 0 || $diasVencimiento > 730) throw new RuntimeException('Días al vencimiento debe estar entre 1 y 730');

    // Obtener token automáticamente
    $token = getToken();
    $client = new IOLClient($token);

    // Precio actual
    $cotizacion = $client->getCotizacion($mercado, $ticker);
    $S0 = (float)($cotizacion['ultimoPrecio'] ?? 0);
    if ($S0 <= 0) {
        throw new RuntimeException('No se pudo obtener el precio actual del ticker');
    }

    // Histórico (~370 días calendario para cubrir ~252 hábiles)
    $hasta = date('Y-m-d');
    $desde = date('Y-m-d', strtotime('-370 days'));
    $historico = $client->getHistorico($mercado, $ticker, $desde, $hasta);

    // Extraer precios de cierre
    $precios = [];
    foreach ($historico as $dia) {
        $cierre = (float)($dia['ultimoPrecio'] ?? $dia['puntos'] ?? 0);
        if ($cierre > 0) {
            $precios[] = $cierre;
        }
    }

    if (count($precios) < 20) {
        throw new RuntimeException('Datos históricos insuficientes (se necesitan al menos 20 precios)');
    }

    // Cálculos
    $T = $diasVencimiento / 365.0;
    $volAnual = calcVolatilidad($precios);
    $probSuperar = calcProbSuperarStrike($S0, $strike, $volAnual, $T);
    $percentiles = calcPercentiles($S0, $volAnual, $T, [5, 10, 25, 50, 75, 90, 95]);
    $pnlCurva = calcPnLCurva($S0, $strike, $cantAcciones, $cantCalls, $primaPorLote);
    $breakevenSuperior = calcBreakevenSuperior($strike, $cantAcciones, $cantCalls, $primaPorLote, $S0);
    $maxGanancia = calcMaxGanancia($strike, $S0, $cantAcciones, $cantCalls, $primaPorLote);
    $primaTotal = $primaPorLote * $cantCalls;
    $distribucion = calcDistribucion($S0, $volAnual, $T);

    echo json_encode([
        'precioActual' => $S0,
        'volAnual' => round($volAnual * 100, 2),
        'probSuperarStrike' => round($probSuperar * 100, 2),
        'maxGanancia' => $maxGanancia,
        'breakevenSuperior' => $breakevenSuperior,
        'primaTotal' => $primaTotal,
        'strike' => $strike,
        'pnlCurva' => $pnlCurva,
        'percentiles' => $percentiles,
        'distribucion' => $distribucion,
    ]);

} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error interno del servidor']);
}
