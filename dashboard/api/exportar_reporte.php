<?php
/**
 * api/exportar_reporte.php
 * Descarga el Reportes del negocio en Excel (.xlsx) o PDF, respetando los
 * filtros de mes y cliente (proyecto activo) seleccionados en pantalla.
 *
 * Uso: exportar_reporte.php?formato=excel|pdf&mes=YYYY-MM&cliente=ID
 */

declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reportes_datos.php';
require_once __DIR__ . '/../includes/reportes_excel.php';
require_once __DIR__ . '/../includes/PdfReporte.php';

requerirLoginApiForm();

$formato = strtolower(trim((string) ($_GET['formato'] ?? '')));
if (!in_array($formato, ['excel', 'pdf'], true)) {
    http_response_code(400);
    die('Formato de exportación no válido. Usa excel o pdf.');
}

$mes = trim((string) ($_GET['mes'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $mes) || (int) substr($mes, 5, 2) < 1 || (int) substr($mes, 5, 2) > 12) {
    $mes = date('Y-m');
}

$clienteSolicitado = (int) ($_GET['cliente'] ?? 0);
$clienteId = $clienteSolicitado > 0 ? $clienteSolicitado : null;

try {
    $pdo = conectarDB();
    asegurarEsquemaAuth($pdo);
    $config = obtenerConfiguracion($pdo);
    $datos = obtenerDatosReporteExportacion($pdo, $mes, $clienteId, $config);

    if ($formato === 'excel') {
        $contenido = construirExcelReporte($datos);
        $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $extension = 'xlsx';
    } else {
        $contenido = construirPdfReporte($datos);
        $tipo = 'application/pdf';
        $extension = 'pdf';
    }

    // Nombre de archivo limpio y legible (ASCII para cabeceras HTTP).
    $prefijo = 'Reporte';
    if ($datos['cliente'] !== null) {
        $slugCliente = str_replace(
            ['Ñ', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'á', 'é', 'í', 'ó', 'ú', 'Ü', 'ü'],
            ['N', 'n', 'A', 'E', 'I', 'O', 'U', 'a', 'e', 'i', 'o', 'u', 'U', 'u'],
            $datos['cliente']
        );
        $slugCliente = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $slugCliente) ?? '', '_');
        if ($slugCliente !== '') {
            $prefijo .= '_' . substr($slugCliente, 0, 32);
        }
    }
    $nombreArchivo = $prefijo . '_' . $datos['mes'] . '.' . $extension;

    header('Content-Type: ' . $tipo);
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    echo $contenido;
    exit;
} catch (Throwable $e) {
    error_log('Exportar reporte: ' . $e->getMessage());
    http_response_code(500);
    die('No se pudo generar el archivo del reporte. Intenta de nuevo en unos momentos.');
}
