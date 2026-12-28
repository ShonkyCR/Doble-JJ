<?php
/**
 * includes/reportes_datos.php
 * Construye la información de Reportes en un único array para alimentar
 * tanto la exportación a Excel (.xlsx) como la exportación a PDF.
 * Usa las mismas funciones de negocio que includes/modulos/reportes.php
 * para que los archivos descargados coincidan con lo que se ve en pantalla.
 *
 * Requiere $pdo y las funciones de includes/functions.php.
 */

declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function obtenerDatosReporteExportacion(PDO $pdo, string $mes, ?int $clienteId, array $config): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $mes)) {
        $mes = date('Y-m');
    }

    $desdeMes = $mes . '-01';
    $hastaMes = date('Y-m-t', strtotime($desdeMes));
    $nombreMes = ucfirst(strftime_es($mes));

    $clienteNombre = null;
    if ($clienteId !== null && $clienteId > 0) {
        $stmt = $pdo->prepare(
            "SELECT nombre FROM contactos WHERE id = :id AND tipo = 'cliente' AND proyecto_finalizado = 0 LIMIT 1"
        );
        $stmt->execute([':id' => $clienteId]);
        $clienteNombre = $stmt->fetchColumn() ?: null;
        if ($clienteNombre === null) {
            $clienteId = null;
        }
    }

    // La planilla es gasto general: se sincroniza igual que en la vista cuando no hay filtro de cliente.
    if ($clienteId === null) {
        $mesesSync = [$mes, date('Y-m', strtotime($desdeMes . ' -1 month'))];
        for ($i = 0; $i < 6; $i++) {
            $mesesSync[] = date('Y-m', strtotime('first day of this month -' . $i . ' months'));
        }
        foreach (array_unique($mesesSync) as $mesSync) {
            sincronizarPagosPlanillaComoGastos($pdo, $mesSync);
        }
    }

    $comparativo = obtenerComparativoMensual($pdo, $mes, $clienteId);
    $serieMensual = obtenerSerieMensual($pdo, 6, $clienteId);
    $porCliente = totalesPorClienteEnMes($pdo, $mes, $clienteId);
    $gastosPorCategoria = obtenerTotalesPorCategoria($pdo, 'gasto', $desdeMes, $hastaMes, $clienteId);
    $ingresosPorCategoria = obtenerTotalesPorCategoria($pdo, 'ingreso', $desdeMes, $hastaMes, $clienteId);
    $desglosePlanilla = $clienteId === null ? desglosePlanillaEnMes($pdo, $mes) : null;

    // Serie de los últimos 6 meses (misma ventana que la vista de Reportes).
    $seriePorMes = [];
    foreach ($serieMensual as $fila) {
        $seriePorMes[(string) $fila['mes']] = $fila;
    }
    $serie = [];
    for ($i = 5; $i >= 0; $i--) {
        $claveMes = date('Y-m', strtotime('first day of this month -' . $i . ' months'));
        $filaMes = $seriePorMes[$claveMes] ?? null;
        $ingresos = $filaMes !== null ? (float) $filaMes['ingresos'] : 0.0;
        $gastos = $filaMes !== null ? (float) $filaMes['gastos'] : 0.0;
        $serie[] = [
            'clave' => $claveMes,
            'etiqueta' => ucfirst(nombreMesSolo((int) date('n', strtotime($claveMes . '-01')))),
            'ingresos' => $ingresos,
            'gastos' => $gastos,
            'utilidad' => $ingresos - $gastos,
            'margen' => $ingresos > 0 ? (($ingresos - $gastos) / $ingresos) * 100 : 0.0,
        ];
    }

    $categoriasGastos = prepararCategoriasExportacion($gastosPorCategoria);
    $categoriasIngresos = prepararCategoriasExportacion($ingresosPorCategoria);

    // Numeración de semanas de nómina sincronizada con el módulo de Nómina (igual que en la vista).
    $semanasPlanilla = [
        1 => ['numero' => 1, 'nombre' => 'Semana #1', 'total' => 0.0, 'pagos' => []],
        2 => ['numero' => 2, 'nombre' => 'Semana #2', 'total' => 0.0, 'pagos' => []],
        3 => ['numero' => 3, 'nombre' => 'Semana #3', 'total' => 0.0, 'pagos' => []],
        4 => ['numero' => 4, 'nombre' => 'Semana #4', 'total' => 0.0, 'pagos' => []],
        5 => ['numero' => 5, 'nombre' => 'Semana #5', 'total' => 0.0, 'pagos' => []],
    ];

    $mapaNominaSemana = [];
    $idxConfirmada = 1;
    if ($desglosePlanilla !== null) {
        foreach (obtenerNominasSemanalesMes($pdo, $mes) as $nomR) {
            if ($nomR['estado'] === 'confirmada') {
                $mapaNominaSemana[(int) $nomR['id']] = $idxConfirmada++;
            }
        }
    }

    $mapaFechaSemana = [];
    if ($desglosePlanilla !== null) {
        $fechasSinNomina = [];
        foreach ($desglosePlanilla['filas'] as $f) {
            if (empty($f['nomina_id']) || !isset($mapaNominaSemana[(int) $f['nomina_id']])) {
                $fechasSinNomina[(string) $f['fecha']] = true;
            }
        }
        ksort($fechasSinNomina);
        $idxFecha = $idxConfirmada;
        foreach (array_keys($fechasSinNomina) as $fFecha) {
            $mapaFechaSemana[$fFecha] = min(5, $idxFecha++);
        }
    }

    $obtenerSemanaFila = static function (array $fila) use ($mapaNominaSemana, $mapaFechaSemana): int {
        $nid = (int) ($fila['nomina_id'] ?? 0);
        if ($nid > 0 && isset($mapaNominaSemana[$nid])) {
            return min(5, max(1, $mapaNominaSemana[$nid]));
        }
        $fec = (string) ($fila['fecha'] ?? '');
        if (isset($mapaFechaSemana[$fec])) {
            return min(5, max(1, $mapaFechaSemana[$fec]));
        }
        $dia = (int) date('j', strtotime($fec ?: 'now'));
        return match (true) {
            $dia <= 7 => 1,
            $dia <= 14 => 2,
            $dia <= 21 => 3,
            $dia <= 28 => 4,
            default => 5,
        };
    };

    $planillaFilas = [];
    if ($desglosePlanilla !== null) {
        $hoy = date('Y-m-d');
        $etiquetasFrec = ['mes' => 'Mensual', 'quincena' => 'Quincenal', 'semana' => 'Semanal', 'hora' => 'Por hora'];
        foreach ($desglosePlanilla['filas'] as $filaP) {
            $sem = $obtenerSemanaFila($filaP);
            $semanasPlanilla[$sem]['total'] += (float) $filaP['monto'];
            $semanasPlanilla[$sem]['pagos'][] = $filaP;
            $planillaFilas[] = [
                'semana' => $sem,
                'fecha' => date('d/m/Y', strtotime((string) $filaP['fecha'])),
                'colaborador' => (string) ($filaP['colaborador'] !== '' ? $filaP['colaborador'] : '—'),
                'frecuencia' => $etiquetasFrec[(string) ($filaP['frecuencia_planilla'] ?? 'semana')] ?? 'Semanal',
                'detalle' => (string) ($filaP['descripcion'] ?? '—'),
                'monto' => (float) $filaP['monto'],
                'estado' => ((string) $filaP['fecha'] <= $hoy) ? 'Pagado (actual)' : 'Programado',
            ];
        }
        if ($semanasPlanilla[5]['total'] <= 0 && empty($semanasPlanilla[5]['pagos'])) {
            unset($semanasPlanilla[5]);
        }
    }

    $semanasResumen = [];
    foreach ($semanasPlanilla as $semData) {
        if ($semData['total'] > 0 || !empty($semData['pagos'])) {
            $semanasResumen[] = [
                'numero' => $semData['numero'],
                'nombre' => $semData['nombre'],
                'pagos' => count($semData['pagos']),
                'total' => $semData['total'],
            ];
        }
    }

    $semanasConPago = array_filter($semanasResumen, static fn(array $s): bool => $s['total'] > 0);
    if (!empty($semanasConPago)) {
        $promedioSemanal = array_sum(array_column($semanasConPago, 'total')) / count($semanasConPago);
        $totalReal = (float) ($desglosePlanilla['total'] ?? 0.0);
        $proyeccion = max($totalReal, $promedioSemanal * 4);
    } else {
        $proyeccion = (float) ($desglosePlanilla['total'] ?? 0.0);
    }

    $planillaActual = $desglosePlanilla !== null
        ? obtenerGastoPlanillaAcumuladoMes($pdo, $mes)
        : 0.0;

    $variacion = $comparativo['actual']['utilidad'] - $comparativo['anterior']['utilidad'];

    return [
        'negocio' => trim((string) ($config['nombre_negocio'] ?? 'Panel Financiero')),
        'moneda' => defined('MONEDA') ? (string) MONEDA : '$',
        'mes' => $mes,
        'nombre_mes' => $nombreMes,
        'cliente_id' => $clienteId,
        'cliente' => $clienteNombre,
        'generado' => date('d/m/Y') . ' a las ' . date('H:i'),
        'comparativo' => $comparativo,
        'variacion' => $variacion,
        'serie' => $serie,
        'por_cliente' => $porCliente,
        'categorias_gastos' => $categoriasGastos,
        'categorias_ingresos' => $categoriasIngresos,
        'planilla' => [
            'hay' => $desglosePlanilla !== null && $desglosePlanilla['pagos'] > 0,
            'pagos' => $desglosePlanilla !== null ? (int) $desglosePlanilla['pagos'] : 0,
            'actual' => $planillaActual,
            'proyeccion' => $proyeccion,
            'semanas' => $semanasResumen,
            'filas' => $planillaFilas,
        ],
    ];
}

/** Agrega el porcentaje sobre el total de cada tipo a las filas de categoría. */
function prepararCategoriasExportacion(array $filas): array
{
    $total = array_sum(array_map('floatval', array_column($filas, 'total')));
    return array_map(static function (array $f) use ($total): array {
        $monto = (float) $f['total'];
        return [
            'categoria' => (string) $f['categoria'],
            'total' => $monto,
            'porcentaje' => $total > 0 ? ($monto / $total) * 100 : 0.0,
        ];
    }, $filas);
}

/** Formatea un monto con la moneda configurada para celdas de texto / PDF. */
function formatearMontoExportacion(float $monto, string $moneda = '$'): string
{
    $valor = round($monto);
    return $moneda . ($valor < 0 ? '-' : '') . number_format(abs($valor), 0);
}

/** Formatea un porcentaje con un decimal. */
function formatearPorcentajeExportacion(float $porcentaje): string
{
    return number_format($porcentaje, 1, '.', ',') . '%';
}
