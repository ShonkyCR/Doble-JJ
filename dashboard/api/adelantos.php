<?php
/**
 * api/adelantos.php
 * Procesa altas, ediciones y movimientos diarios de Adelantos de dinero por proyecto.
 * Totalmente aislado de transacciones, nómina general, facturas y reportes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$usuario = requerirLoginApiForm();
$pdo = conectarDB();
asegurarTablasAdelantos($pdo);

$accion = (string) ($_POST['accion'] ?? '');

function volverAdelantos(string $ok = '', string $error = '', int $adelantoId = 0): never
{
    $params = ['p' => 'adelantos'];
    if ($adelantoId > 0) {
        $params['id'] = $adelantoId;
    }
    if ($ok !== '') {
        $params['ok'] = $ok;
    }
    if ($error !== '') {
        $params['error'] = $error;
    }
    header('Location: ../modulo.php?' . http_build_query($params));
    exit;
}

try {
    if ($accion === 'crear_adelanto') {
        $contactoId = (int) ($_POST['contacto_id'] ?? 0);
        $nombreCliente = trim((string) ($_POST['nombre_cliente'] ?? ''));
        $montoInicial = (float) ($_POST['monto_inicial'] ?? 0);
        $fechaInicio = trim((string) ($_POST['fecha_inicio'] ?? date('Y-m-d')));

        if (($contactoId <= 0 && $nombreCliente === '') || $montoInicial <= 0) {
            volverAdelantos('', 'Selecciona un cliente/proyecto e ingresa un monto inicial mayor a cero.');
        }

        $nuevoId = insertarAdelantoProyecto($pdo, [
            'contacto_id'          => $contactoId > 0 ? $contactoId : null,
            'nombre_cliente'       => $nombreCliente,
            'descripcion_proyecto' => trim((string) ($_POST['descripcion_proyecto'] ?? '')),
            'monto_inicial'        => $montoInicial,
            'fecha_inicio'         => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) ? $fechaInicio : date('Y-m-d'),
            'estado'               => 'activo',
            'creado_por'           => $usuario['nombre'] ?? null,
        ]);

        volverAdelantos('Adelanto de proyecto creado.', '', $nuevoId);
    }

    if ($accion === 'editar_adelanto') {
        $id = (int) ($_POST['id'] ?? 0);
        $contactoId = (int) ($_POST['contacto_id'] ?? 0);
        $nombreCliente = trim((string) ($_POST['nombre_cliente'] ?? ''));
        $montoInicial = (float) ($_POST['monto_inicial'] ?? 0);
        $fechaInicio = trim((string) ($_POST['fecha_inicio'] ?? date('Y-m-d')));

        if ($id <= 0 || ($contactoId <= 0 && $nombreCliente === '') || $montoInicial < 0) {
            volverAdelantos('', 'Revisa los datos del adelanto.', $id);
        }

        actualizarAdelantoProyecto($pdo, $id, [
            'contacto_id'          => $contactoId > 0 ? $contactoId : null,
            'nombre_cliente'       => $nombreCliente,
            'descripcion_proyecto' => trim((string) ($_POST['descripcion_proyecto'] ?? '')),
            'monto_inicial'        => $montoInicial,
            'fecha_inicio'         => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) ? $fechaInicio : date('Y-m-d'),
            'estado'               => (string) ($_POST['estado'] ?? 'activo'),
        ]);

        volverAdelantos('Adelanto actualizado.', '', $id);
    }

    if ($accion === 'eliminar_adelanto') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            eliminarAdelantoProyecto($pdo, $id);
        }
        volverAdelantos('Adelanto de proyecto eliminado.');
    }

    if ($accion === 'crear_movimiento') {
        $adelantoId = (int) ($_POST['adelanto_id'] ?? 0);
        $monto = (float) ($_POST['monto'] ?? 0);
        $fecha = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));
        $tipo = (string) ($_POST['tipo'] ?? 'egreso');
        $categoria = trim((string) ($_POST['categoria'] ?? 'Gasto general'));

        if ($adelantoId <= 0 || $monto <= 0) {
            volverAdelantos('', 'Ingresa un monto válido mayor a cero.', $adelantoId);
        }

        insertarMovimientoAdelanto($pdo, [
            'adelanto_id' => $adelantoId,
            'tipo'        => $tipo,
            'categoria'   => $categoria,
            'monto'       => $monto,
            'fecha'       => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d'),
            'descripcion' => trim((string) ($_POST['descripcion'] ?? '')),
            'creado_por'  => $usuario['nombre'] ?? null,
        ]);

        $msg = $tipo === 'abono' ? 'Refuerzo sumado al adelanto.' : 'Gasto descontado del adelanto.';
        volverAdelantos($msg, '', $adelantoId);
    }

    if ($accion === 'editar_movimiento') {
        $id = (int) ($_POST['id'] ?? 0);
        $adelantoId = (int) ($_POST['adelanto_id'] ?? 0);
        $monto = (float) ($_POST['monto'] ?? 0);
        $fecha = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));

        if ($id <= 0 || $adelantoId <= 0 || $monto <= 0) {
            volverAdelantos('', 'Revisa los datos del movimiento.', $adelantoId);
        }

        actualizarMovimientoAdelanto($pdo, $id, [
            'tipo'        => (string) ($_POST['tipo'] ?? 'egreso'),
            'categoria'   => trim((string) ($_POST['categoria'] ?? 'Gasto general')),
            'monto'       => $monto,
            'fecha'       => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d'),
            'descripcion' => trim((string) ($_POST['descripcion'] ?? '')),
        ]);

        volverAdelantos('Movimiento actualizado.', '', $adelantoId);
    }

    if ($accion === 'eliminar_movimiento') {
        $id = (int) ($_POST['id'] ?? 0);
        $adelantoId = (int) ($_POST['adelanto_id'] ?? 0);
        if ($id > 0) {
            eliminarMovimientoAdelanto($pdo, $id);
        }
        volverAdelantos('Movimiento eliminado del adelanto.', '', $adelantoId);
    }

    volverAdelantos('', 'Acción no reconocida.');
} catch (Throwable $e) {
    volverAdelantos('', 'Ocurrió un error al procesar el adelanto.');
}
