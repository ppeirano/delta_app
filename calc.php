<?php

/**
 * Aproximación de la función de distribución acumulada normal estándar.
 * Abramowitz & Stegun, fórmula 26.2.17 (precisión ~1.5e-7).
 */
function normCDF(float $x): float {
    if ($x < -10) return 0.0;
    if ($x > 10) return 1.0;

    $a1 = 0.254829592;
    $a2 = -0.284496736;
    $a3 = 1.421413741;
    $a4 = -1.453152027;
    $a5 = 1.061405429;
    $p  = 0.3275911;

    $sign = ($x < 0) ? -1 : 1;
    $x = abs($x);
    $t = 1.0 / (1.0 + $p * $x);
    $y = 1.0 - ((((($a5 * $t + $a4) * $t) + $a3) * $t + $a2) * $t + $a1) * $t * exp(-$x * $x / 2.0);

    return 0.5 * (1.0 + $sign * $y);
}

/**
 * Inversa de la normal estándar (aproximación de Beasley-Springer-Moro).
 */
function normInv(float $p): float {
    if ($p <= 0) return -10.0;
    if ($p >= 1) return 10.0;

    $a = [
        -3.969683028665376e+01,  2.209460984245205e+02,
        -2.759285104469687e+02,  1.383577518672690e+02,
        -3.066479806614716e+01,  2.506628277459239e+00,
    ];
    $b = [
        -5.447609879822406e+01,  1.615858368580409e+02,
        -1.556989798598866e+02,  6.680131188771972e+01,
        -1.328068155288572e+01,
    ];
    $c = [
        -7.784894002430293e-03, -3.223964580411365e-01,
        -2.400758277161838e+00, -2.549732539343734e+00,
         4.374664141464968e+00,  2.938163982698783e+00,
    ];
    $d = [
         7.784695709041462e-03,  3.224671290700398e-01,
         2.445134137142996e+00,  3.754408661907416e+00,
    ];

    $pLow  = 0.02425;
    $pHigh = 1 - $pLow;

    if ($p < $pLow) {
        $q = sqrt(-2 * log($p));
        return ((((($c[0]*$q+$c[1])*$q+$c[2])*$q+$c[3])*$q+$c[4])*$q+$c[5]) /
               (((($d[0]*$q+$d[1])*$q+$d[2])*$q+$d[3])*$q+1);
    } elseif ($p <= $pHigh) {
        $q = $p - 0.5;
        $r = $q * $q;
        return ((((($a[0]*$r+$a[1])*$r+$a[2])*$r+$a[3])*$r+$a[4])*$r+$a[5]) * $q /
               ((((($b[0]*$r+$b[1])*$r+$b[2])*$r+$b[3])*$r+$b[4])*$r+1);
    } else {
        $q = sqrt(-2 * log(1 - $p));
        return -((((($c[0]*$q+$c[1])*$q+$c[2])*$q+$c[3])*$q+$c[4])*$q+$c[5]) /
                (((($d[0]*$q+$d[1])*$q+$d[2])*$q+$d[3])*$q+1);
    }
}

/**
 * Calcula la volatilidad histórica anualizada a partir de precios de cierre.
 */
function calcVolatilidad(array $precios): float {
    $n = count($precios);
    if ($n < 3) {
        throw new RuntimeException("Se necesitan al menos 3 precios para calcular volatilidad");
    }

    $retornos = [];
    for ($i = 1; $i < $n; $i++) {
        if ($precios[$i - 1] <= 0) continue;
        $retornos[] = log($precios[$i] / $precios[$i - 1]);
    }

    $nRet = count($retornos);
    if ($nRet < 2) {
        throw new RuntimeException("Datos insuficientes para calcular volatilidad");
    }

    $mean = array_sum($retornos) / $nRet;
    $sumSq = 0.0;
    foreach ($retornos as $r) {
        $sumSq += ($r - $mean) ** 2;
    }
    $volDiaria = sqrt($sumSq / ($nRet - 1));

    return $volDiaria * sqrt(252);
}

/**
 * Probabilidad de que el precio supere el strike al vencimiento.
 * P(S_T > K) = 1 - N(d2)
 */
function calcProbSuperarStrike(float $S0, float $K, float $sigma, float $T): float {
    if ($T <= 0 || $sigma <= 0) return ($S0 > $K) ? 1.0 : 0.0;

    $d2 = (log($S0 / $K) + (-0.5 * $sigma * $sigma) * $T) / ($sigma * sqrt($T));
    return 1.0 - normCDF($d2);
}

/**
 * Calcula percentiles del precio futuro bajo distribución lognormal.
 * S_T = S0 * exp((-0.5*σ²)*T + σ*√T*z_p)
 */
function calcPercentiles(float $S0, float $sigma, float $T, array $percentiles): array {
    $result = [];
    foreach ($percentiles as $p) {
        $z = normInv($p / 100.0);
        $precio = $S0 * exp((-0.5 * $sigma * $sigma) * $T + $sigma * sqrt($T) * $z);
        $result[$p] = round($precio, 2);
    }
    return $result;
}

/**
 * Genera la curva de P&L del ratio write para un rango de precios.
 */
function calcPnLCurva(
    float $S0,
    float $K,
    int $cantAcciones,
    int $cantCalls,
    float $primaPorLote,
    int $puntos = 200
): array {
    $minPrecio = $S0 * 0.5;
    $maxPrecio = $S0 * 2.0;
    $step = ($maxPrecio - $minPrecio) / $puntos;

    $curva = [];
    for ($i = 0; $i <= $puntos; $i++) {
        $precio = $minPrecio + $step * $i;
        $pnl = calcPnLEnPrecio($precio, $S0, $K, $cantAcciones, $cantCalls, $primaPorLote);
        $curva[] = [
            'precio' => round($precio, 2),
            'pnlAcciones' => round($pnl['acciones'], 2),
            'pnlCalls' => round($pnl['calls'], 2),
            'pnlTotal' => round($pnl['total'], 2),
        ];
    }
    return $curva;
}

/**
 * Calcula el P&L en un precio futuro específico.
 */
function calcPnLEnPrecio(
    float $precioFuturo,
    float $S0,
    float $K,
    int $cantAcciones,
    int $cantCalls,
    float $primaPorLote
): array {
    $pnlAcciones = ($precioFuturo - $S0) * $cantAcciones;
    $pnlCalls = $primaPorLote * $cantCalls - max(0, $precioFuturo - $K) * $cantCalls * 100;
    return [
        'acciones' => $pnlAcciones,
        'calls' => $pnlCalls,
        'total' => $pnlAcciones + $pnlCalls,
    ];
}

/**
 * Breakeven superior: precio donde pnl_total = 0 (por encima del strike).
 * Resolución analítica cuando es posible, bisección como fallback.
 */
function calcBreakevenSuperior(
    float $K,
    int $cantAcciones,
    int $cantCalls,
    float $primaPorLote,
    float $S0
): ?float {
    // Ratio de calls descubiertos vs acciones
    $callsNeto = $cantCalls * 100 - $cantAcciones;

    if ($callsNeto <= 0) {
        // Posición cubierta o sobrecubierta: no hay breakeven superior (no hay pérdida ilimitada)
        return null;
    }

    // Analítico: para precio > K
    // pnl = (P - S0) * acciones + prima*calls - (P - K) * calls * 100
    // pnl = P*acciones - S0*acciones + prima*calls - P*calls*100 + K*calls*100
    // 0 = P*(acciones - calls*100) + (-S0*acciones + prima*calls + K*calls*100)
    // P = (S0*acciones - prima*calls - K*calls*100) / (acciones - calls*100)
    $numerador = $S0 * $cantAcciones - $primaPorLote * $cantCalls - $K * $cantCalls * 100;
    $denominador = $cantAcciones - $cantCalls * 100;

    if ($denominador == 0) return null;

    $breakeven = $numerador / $denominador;

    // Solo es válido si está por encima del strike
    if ($breakeven > $K) {
        return round($breakeven, 2);
    }

    return null;
}

/**
 * Máxima ganancia: ocurre cuando el precio futuro = strike.
 */
function calcMaxGanancia(
    float $K,
    float $S0,
    int $cantAcciones,
    int $cantCalls,
    float $primaPorLote
): float {
    $pnl = calcPnLEnPrecio($K, $S0, $K, $cantAcciones, $cantCalls, $primaPorLote);
    return round($pnl['total'], 2);
}

/**
 * Genera datos de distribución (densidad de probabilidad) para el gráfico.
 */
function calcDistribucion(float $S0, float $sigma, float $T, int $puntos = 100): array {
    if ($T <= 0 || $sigma <= 0) return [];

    $minPrecio = $S0 * 0.5;
    $maxPrecio = $S0 * 2.0;
    $step = ($maxPrecio - $minPrecio) / $puntos;

    $mu = log($S0) + (-0.5 * $sigma * $sigma) * $T;
    $sigmaT = $sigma * sqrt($T);

    $dist = [];
    for ($i = 0; $i <= $puntos; $i++) {
        $precio = $minPrecio + $step * $i;
        if ($precio <= 0) continue;
        // Densidad lognormal
        $d = (log($precio) - $mu) / $sigmaT;
        $densidad = exp(-0.5 * $d * $d) / ($precio * $sigmaT * sqrt(2 * M_PI));
        $dist[] = [
            'precio' => round($precio, 2),
            'densidad' => $densidad,
        ];
    }
    return $dist;
}
