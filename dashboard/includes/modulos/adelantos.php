<?php
/**
 * includes/modulos/adelantos.php
 * Módulo independiente de Adelanto de dinero por proyecto.
 * Permite llevar el control diario de un presupuesto entregado por adelantado
 * (ej: $5,000 para nómina y gastos de un proyecto específico) sin alterar
 * las cifras generales del Dashboard, Gastos, Nómina ni Reportes.
 */

declare(strict_types=1);

$adelantos = obtenerAdelantosProyectos($pdo);
$clientesDirectorio = obtenerContactos($pdo, 'cliente');

// Determinar el proyecto seleccionado (GET ?id=... o el primero activo)
$idSeleccionado = (int) ($_GET['id'] ?? 0);
if ($idSeleccionado <= 0 && !empty($adelantos)) {
    $idSeleccionado = (int) $adelantos[0]['id'];
}
$adelantoActual = $idSeleccionado > 0 ? obtenerAdelantoConMovimientos($pdo, $idSeleccionado) : null;
if (!$adelantoActual && !empty($adelantos)) {
    $adelantoActual = obtenerAdelantoConMovimientos($pdo, (int) $adelantos[0]['id']);
}

// KPIs globales de adelantos activos
$activos = array_filter($adelantos, fn($a) => $a['estado'] === 'activo');
$totalFondosActivos = count($activos);
$totalRecibidoActivos = array_sum(array_column($activos, 'total_recibido'));
$totalGastadoActivos = array_sum(array_column($activos, 'total_egresos'));
$totalDisponibleActivos = array_sum(array_column($activos, 'saldo_disponible'));

$categoriasAdelanto = [
    'Nómina',
    'Materiales',
    'Contratistas',
    'Herramientas',
    'Transporte',
    'Alimentación',
    'Permisos / Servicios',
    'Otros gastos',
];

ob_start();
?>
<div class="flex items-start justify-between flex-wrap gap-3 mb-5">
    <div class="min-w-0">
        <p class="etiqueta-mono">Control independiente por proyecto</p>
        <h2 class="font-display text-xl font-semibold mt-1">Adelanto de dinero</h2>
        <p class="text-xs mt-1" style="color:var(--color-ink-soft)">
            Administra fondos entregados por clientes para cubrir nómina y gastos diarios de un proyecto sin afectar tus reportes generales.
        </p>
    </div>
    <button type="button" onclick="abrirModalAdelanto()" class="btn-modal-confirmar">
        + Nuevo adelanto de proyecto
    </button>
</div>

<!-- Tarjetas resumen globales (solo fondos activos) -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 md:gap-4 mb-6">
    <div class="tarjeta tarjeta-cifra">
        <p class="etiqueta">Proyectos activos</p>
        <p class="valor" style="font-size:1.6rem"><?= $totalFondosActivos ?></p>
    </div>
    <div class="tarjeta tarjeta-cifra">
        <p class="etiqueta">Adelantos recibidos</p>
        <p class="valor" style="font-size:1.4rem"><?= htmlspecialchars(formatearMonto($totalRecibidoActivos)) ?></p>
    </div>
    <div class="tarjeta tarjeta-cifra gastos">
        <p class="etiqueta">Total ejecutado</p>
        <p class="valor" style="font-size:1.4rem"><?= htmlspecialchars(formatearMonto($totalGastadoActivos)) ?></p>
    </div>
    <div class="tarjeta tarjeta-cifra <?= $totalDisponibleActivos > 0 ? 'ingresos' : 'gastos' ?>">
        <p class="etiqueta">Saldo disponible</p>
        <p class="valor" style="font-size:1.4rem"><?= htmlspecialchars(formatearMonto($totalDisponibleActivos)) ?></p>
    </div>
</div>

<?php if (empty($adelantos)): ?>
    <div class="tarjeta text-center py-12" style="padding:2.5rem 1.5rem">
        <p class="text-2xl mb-2">💼</p>
        <h3 class="font-display text-lg font-semibold mb-1">Aún no hay adelantos registrados</h3>
        <p class="text-xs max-w-md mx-auto mb-5" style="color:var(--color-ink-soft)">
            Cuando un cliente te entregue un monto por adelantado (ej. $5,000 para cubrir nómina y gastos de su obra), créalo aquí para ir descontando cada gasto diario y ver cuánto te queda disponible.
        </p>
        <button type="button" onclick="abrirModalAdelanto()" class="btn-modal-confirmar">
            + Registrar primer adelanto
        </button>
    </div>
<?php else: ?>
    <!-- Selector visual de proyectos con adelanto -->
    <div class="mb-6">
        <p class="etiqueta mb-2">Selecciona un proyecto para ver o rebajar movimientos</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <?php foreach ($adelantos as $ad): ?>
                <?php
                    $seleccionado = $adelantoActual && ((int) $ad['id'] === (int) $adelantoActual['id']);
                    $saldoAd = (float) $ad['saldo_disponible'];
                    $pct = round((float) $ad['porcentaje_usado']);
                    $esCerrado = $ad['estado'] === 'cerrado';
                    $colorBarra = $saldoAd <= 0 ? 'var(--color-rojo)' : ($pct >= 80 ? 'var(--color-amarillo)' : 'var(--color-verde)');
                ?>
                <a href="modulo.php?p=adelantos&id=<?= (int) $ad['id'] ?>"
                   class="tarjeta block transition-all"
                   style="padding:1rem 1.15rem; text-decoration:none; border: 2px solid <?= $seleccionado ? 'var(--color-ink)' : 'var(--color-line)' ?>; opacity: <?= $esCerrado && !$seleccionado ? '0.72' : '1' ?>;">
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm truncate" style="color:var(--color-ink)">
                                <?= htmlspecialchars($ad['cliente_actual']) ?>
                            </p>
                            <?php if (!empty($ad['descripcion_proyecto'])): ?>
                                <p class="text-xs truncate" style="color:var(--color-ink-soft)">
                                    <?= htmlspecialchars($ad['descripcion_proyecto']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <span class="badge-tipo <?= $esCerrado ? '' : 'badge-ingreso' ?>"
                              style="<?= $esCerrado ? 'background:var(--color-gris-bg); color:var(--color-ink-soft);' : '' ?> flex-shrink:0;">
                            <?= $esCerrado ? 'Cerrado' : 'Activo' ?>
                        </span>
                    </div>

                    <div class="flex items-baseline justify-between gap-2 mb-1.5">
                        <span class="text-xs" style="color:var(--color-ink-soft)">Disponible:</span>
                        <strong class="font-mono text-base" style="color:<?= $saldoAd <= 0 ? 'var(--color-rojo)' : 'var(--color-verde)' ?>">
                            <?= htmlspecialchars(formatearMonto($saldoAd)) ?>
                        </strong>
                    </div>

                    <!-- Barra de consumo -->
                    <div class="w-full h-1.5 rounded-full overflow-hidden mb-1.5" style="background:var(--color-line)">
                        <div style="width:<?= $pct ?>%; height:100%; background:<?= $colorBarra ?>; transition:width 0.3s ease;"></div>
                    </div>

                    <div class="flex items-center justify-between text-[0.7rem] font-mono" style="color:var(--color-ink-soft)">
                        <span>Gastado: <?= htmlspecialchars(formatearMonto($ad['total_egresos'])) ?></span>
                        <span>De <?= htmlspecialchars(formatearMonto($ad['total_recibido'])) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($adelantoActual): ?>
        <?php
            $saldoRest = (float) $adelantoActual['saldo_disponible'];
            $pctUsado = round((float) $adelantoActual['porcentaje_usado']);
            $colorSaldo = $saldoRest <= 0 ? 'var(--color-rojo)' : ($pctUsado >= 80 ? 'var(--color-amarillo)' : 'var(--color-verde)');
        ?>
        <!-- Panel principal del proyecto seleccionado -->
        <div class="tarjeta mb-6" style="padding:1.35rem">
            <div class="flex items-start justify-between flex-wrap gap-3 pb-4 mb-5 border-b" style="border-color:var(--color-line)">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="etiqueta-mono font-mono text-xs uppercase" style="color:var(--color-gold)">Fondo asignado</span>
                        <span class="badge-tipo <?= $adelantoActual['estado'] === 'cerrado' ? '' : 'badge-ingreso' ?>"
                              style="<?= $adelantoActual['estado'] === 'cerrado' ? 'background:var(--color-gris-bg); color:var(--color-ink-soft);' : '' ?>">
                            <?= $adelantoActual['estado'] === 'cerrado' ? 'Cerrado' : 'Activo' ?>
                        </span>
                    </div>
                    <h3 class="font-display text-xl font-bold mt-1">
                        <?= htmlspecialchars($adelantoActual['cliente_actual']) ?>
                        <?php if (!empty($adelantoActual['descripcion_proyecto'])): ?>
                            <span class="font-normal text-base" style="color:var(--color-ink-soft)">· <?= htmlspecialchars($adelantoActual['descripcion_proyecto']) ?></span>
                        <?php endif; ?>
                    </h3>
                    <p class="text-xs mt-1" style="color:var(--color-ink-soft)">
                        Iniciado el <?= htmlspecialchars(formatearFechaRecordatorioEs($adelantoActual['fecha_inicio'])) ?>
                        · Adelanto inicial: <strong><?= htmlspecialchars(formatearMonto($adelantoActual['monto_inicial'])) ?></strong>
                        <?php if ($adelantoActual['total_abonos'] > 0): ?>
                            · Refuerzos: <strong>+<?= htmlspecialchars(formatearMonto($adelantoActual['total_abonos'])) ?></strong>
                        <?php endif; ?>
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" class="btn-editar"
                            onclick='abrirModalAdelanto(<?= json_encode($adelantoActual, JSON_HEX_APOS | JSON_HEX_TAG) ?>)'>
                        Editar proyecto
                    </button>
                    <form method="post" action="api/adelantos.php" class="inline"
                          onsubmit="return confirm('¿Eliminar este adelanto y todo su historial? No afectará tus reportes generales.');">
                        <input type="hidden" name="accion" value="eliminar_adelanto">
                        <input type="hidden" name="id" value="<?= (int) $adelantoActual['id'] ?>">
                        <button type="submit" class="btn-eliminar" title="Eliminar adelanto">✕</button>
                    </form>
                </div>
            </div>

            <!-- Indicadores numéricos + Barra visual del proyecto -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
                <div class="p-3.5 rounded-xl border" style="border-color:var(--color-line); background:var(--color-paper);">
                    <p class="text-[0.7rem] font-mono uppercase" style="color:var(--color-ink-soft)">Monto entregado</p>
                    <p class="font-mono text-xl font-bold mt-0.5" style="color:var(--color-ink)">
                        <?= htmlspecialchars(formatearMonto($adelantoActual['total_recibido'])) ?>
                    </p>
                </div>
                <div class="p-3.5 rounded-xl border" style="border-color:var(--color-line); background:var(--color-paper);">
                    <p class="text-[0.7rem] font-mono uppercase" style="color:var(--color-ink-soft)">Gastado a la fecha (<?= $pctUsado ?>%)</p>
                    <p class="font-mono text-xl font-bold mt-0.5" style="color:var(--color-rojo)">
                        -<?= htmlspecialchars(formatearMonto($adelantoActual['total_egresos'])) ?>
                    </p>
                </div>
                <div class="p-3.5 rounded-xl border" style="border-color:<?= $colorSaldo ?>; background:var(--color-paper);">
                    <p class="text-[0.7rem] font-mono uppercase" style="color:var(--color-ink-soft)">Saldo restante hoy</p>
                    <p class="font-mono text-2xl font-bold mt-0.5" style="color:<?= $colorSaldo ?>">
                        <?= htmlspecialchars(formatearMonto($saldoRest)) ?>
                    </p>
                </div>
            </div>

            <!-- Formulario rápido para rebajar gasto o sumar refuerzo diario -->
            <div class="p-4 rounded-xl border mb-6" style="border-color:var(--color-line); background:var(--color-paper);">
                <p class="etiqueta-mono font-mono text-xs uppercase mb-3" style="color:var(--color-gold)">
                    Registrar movimiento diario en este adelanto
                </p>
                <form method="post" action="api/adelantos.php" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <input type="hidden" name="accion" value="crear_movimiento">
                    <input type="hidden" name="adelanto_id" value="<?= (int) $adelantoActual['id'] ?>">

                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold block mb-1" for="mov-tipo-ad">Tipo</label>
                        <select name="tipo" id="mov-tipo-ad" class="campo-claro text-xs" onchange="actualizarBotonMovimientoAdelanto()">
                            <option value="egreso" selected>Gasto / Nómina (-)</option>
                            <option value="abono">Refuerzo / Abono (+)</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold block mb-1" for="mov-cat-ad">Concepto</label>
                        <select name="categoria" id="mov-cat-ad" class="campo-claro text-xs">
                            <?php foreach ($categoriasAdelanto as $catAd): ?>
                                <option value="<?= htmlspecialchars($catAd) ?>"><?= htmlspecialchars($catAd) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold block mb-1" for="mov-monto-ad">Monto ($) *</label>
                        <input type="number" step="any" min="1" inputmode="numeric" name="monto" id="mov-monto-ad"
                               required placeholder="0" class="campo-claro font-mono text-xs sin-spinners">
                    </div>

                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold block mb-1" for="mov-fecha-ad">Fecha *</label>
                        <input type="date" name="fecha" id="mov-fecha-ad" value="<?= date('Y-m-d') ?>"
                               required class="campo-claro font-mono text-xs">
                    </div>

                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold block mb-1" for="mov-desc-ad">Detalle</label>
                        <input type="text" name="descripcion" id="mov-desc-ad" maxlength="255"
                               placeholder="Ej: Pago viernes o cemento" class="campo-claro text-xs">
                    </div>

                    <div class="md:col-span-2">
                        <button type="submit" id="btn-submit-mov-ad" class="w-full btn-modal-confirmar py-2.5 text-xs">
                            - Rebajar monto
                        </button>
                    </div>
                </form>
            </div>

            <!-- Tabla diaria con saldo corrido -->
            <div>
                <h4 class="font-display text-base font-semibold mb-3">Historial diario del fondo</h4>
                <div class="overflow-x-auto rounded-xl" style="border:1px solid var(--color-line)">
                    <table class="tabla-modulo">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Concepto</th>
                                <th>Detalle</th>
                                <th class="text-right">Movimiento</th>
                                <th class="text-right">Saldo restante</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($adelantoActual['movimientos'] as $mov): ?>
                                <?php $esAbono = $mov['tipo'] === 'abono'; ?>
                                <tr>
                                    <td class="whitespace-nowrap font-mono text-xs">
                                        <?= htmlspecialchars(date('d/m/Y', strtotime($mov['fecha']))) ?>
                                    </td>
                                    <td>
                                        <span class="badge-tipo <?= $esAbono ? 'badge-ingreso' : 'badge-gasto' ?>">
                                            <?= htmlspecialchars($mov['categoria']) ?>
                                        </span>
                                    </td>
                                    <td style="color:var(--color-ink-soft)">
                                        <?= htmlspecialchars($mov['descripcion'] ?: '—') ?>
                                    </td>
                                    <td class="text-right font-mono font-semibold" style="color:<?= $esAbono ? 'var(--color-verde)' : 'var(--color-rojo)' ?>">
                                        <?= $esAbono ? '+' : '-' ?><?= htmlspecialchars(formatearMonto($mov['monto'])) ?>
                                    </td>
                                    <td class="text-right font-mono font-bold" style="color:<?= $mov['saldo_despues'] <= 0 ? 'var(--color-rojo)' : 'var(--color-ink)' ?>">
                                        <?= htmlspecialchars(formatearMonto($mov['saldo_despues'])) ?>
                                    </td>
                                    <td class="whitespace-nowrap text-right">
                                        <button type="button" class="btn-editar"
                                                onclick='abrirModalMovAdelanto(<?= json_encode($mov, JSON_HEX_APOS | JSON_HEX_TAG) ?>)'>
                                            Editar
                                        </button>
                                        <form method="post" action="api/adelantos.php" class="inline"
                                              onsubmit="return confirm('¿Eliminar este movimiento? El saldo disponible se recalculará automáticamente.');">
                                            <input type="hidden" name="accion" value="eliminar_movimiento">
                                            <input type="hidden" name="id" value="<?= (int) $mov['id'] ?>">
                                            <input type="hidden" name="adelanto_id" value="<?= (int) $adelantoActual['id'] ?>">
                                            <button type="submit" class="btn-eliminar" title="Eliminar">✕</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <!-- Fila base: entrega inicial del adelanto -->
                            <tr style="background:rgba(201, 162, 39, 0.05);">
                                <td class="whitespace-nowrap font-mono text-xs">
                                    <?= htmlspecialchars(date('d/m/Y', strtotime($adelantoActual['fecha_inicio']))) ?>
                                </td>
                                <td>
                                    <span class="badge-tipo badge-ingreso">Adelanto inicial</span>
                                </td>
                                <td style="color:var(--color-ink-soft)">
                                    Entrega inicial de <?= htmlspecialchars($adelantoActual['cliente_actual']) ?>
                                </td>
                                <td class="text-right font-mono font-semibold" style="color:var(--color-verde)">
                                    +<?= htmlspecialchars(formatearMonto($adelantoActual['monto_inicial'])) ?>
                                </td>
                                <td class="text-right font-mono font-bold" style="color:var(--color-ink)">
                                    <?= htmlspecialchars(formatearMonto($adelantoActual['monto_inicial'])) ?>
                                </td>
                                <td class="text-right text-xs" style="color:var(--color-ink-soft)">Base</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Modal Crear / Editar Adelanto de Proyecto -->
<div id="fondo-modal-adelanto" class="fondo-modal fixed inset-0 oculto z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-adelanto">
    <div class="fondo-modal-backdrop" onclick="cerrarModalAdelanto()"></div>
    <div class="modal-tarjeta w-full max-w-md">
        <div class="modal-header flex items-center justify-between px-6 py-4 border-b" style="border-color:var(--color-line); background:var(--color-paper-card);">
            <h3 id="titulo-modal-adelanto" class="font-display text-lg font-semibold">Nuevo adelanto de proyecto</h3>
            <button type="button" onclick="cerrarModalAdelanto()" class="modal-close text-2xl leading-none px-3 py-1 -mr-2" style="color:var(--color-ink-soft); line-height:1;" aria-label="Cerrar">&times;</button>
        </div>
        <div class="modal-body p-6">
            <form method="post" action="api/adelantos.php" id="form-adelanto-proyecto">
                <input type="hidden" name="accion" id="ad-accion" value="crear_adelanto">
                <input type="hidden" name="id" id="ad-id" value="">

                <div class="mb-3">
                    <label class="text-sm font-medium block mb-1" for="ad-contacto-id">Cliente / Proyecto *</label>
                    <select name="contacto_id" id="ad-contacto-id" class="campo-claro" onchange="sincronizarClienteAdelanto()">
                        <option value="0">— Escribir nombre manual —</option>
                        <?php foreach ($clientesDirectorio as $cli): ?>
                            <option value="<?= (int) $cli['id'] ?>" data-nombre="<?= htmlspecialchars($cli['nombre']) ?>">
                                <?= htmlspecialchars($cli['nombre']) ?><?= !empty($cli['proyecto_finalizado']) ? ' (Finalizado)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3" id="bloque-nombre-manual-ad">
                    <label class="text-sm font-medium block mb-1" for="ad-nombre-cliente">Nombre del cliente o proyecto *</label>
                    <input type="text" name="nombre_cliente" id="ad-nombre-cliente" maxlength="120"
                           placeholder="Ej: JUAN" class="campo-claro">
                </div>

                <div class="mb-3">
                    <label class="text-sm font-medium block mb-1" for="ad-descripcion">Trabajo o proyecto (opcional)</label>
                    <input type="text" name="descripcion_proyecto" id="ad-descripcion" maxlength="180"
                           placeholder="Ej: Remodelación oficina / Obra principal" class="campo-claro">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="text-sm font-medium block mb-1" for="ad-monto-inicial">Monto recibido ($) *</label>
                        <input type="number" step="any" min="1" inputmode="numeric" name="monto_inicial" id="ad-monto-inicial"
                               required placeholder="5000" class="campo-claro font-mono sin-spinners">
                    </div>
                    <div>
                        <label class="text-sm font-medium block mb-1" for="ad-fecha-inicio">Fecha de entrega *</label>
                        <input type="date" name="fecha_inicio" id="ad-fecha-inicio" value="<?= date('Y-m-d') ?>"
                               required class="campo-claro font-mono">
                    </div>
                </div>

                <div class="mb-5 hidden" id="bloque-estado-adelanto">
                    <label class="text-sm font-medium block mb-1" for="ad-estado">Estado del fondo</label>
                    <select name="estado" id="ad-estado" class="campo-claro">
                        <option value="activo">Activo</option>
                        <option value="cerrado">Cerrado (finalizado)</option>
                    </select>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="cerrarModalAdelanto()" class="btn-modal-cancelar">Cancelar</button>
                    <button type="submit" class="btn-modal-confirmar">Guardar adelanto</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Editar Movimiento Diario -->
<div id="fondo-modal-mov-adelanto" class="fondo-modal fixed inset-0 oculto z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-mov-ad">
    <div class="fondo-modal-backdrop" onclick="cerrarModalMovAdelanto()"></div>
    <div class="modal-tarjeta w-full max-w-md">
        <div class="modal-header flex items-center justify-between px-6 py-4 border-b" style="border-color:var(--color-line); background:var(--color-paper-card);">
            <h3 id="titulo-modal-mov-ad" class="font-display text-lg font-semibold">Editar movimiento</h3>
            <button type="button" onclick="cerrarModalMovAdelanto()" class="modal-close text-2xl leading-none px-3 py-1 -mr-2" style="color:var(--color-ink-soft); line-height:1;" aria-label="Cerrar">&times;</button>
        </div>
        <div class="modal-body p-6">
            <form method="post" action="api/adelantos.php">
                <input type="hidden" name="accion" value="editar_movimiento">
                <input type="hidden" name="id" id="edit-mov-ad-id" value="">
                <input type="hidden" name="adelanto_id" id="edit-mov-ad-padre" value="">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="text-sm font-medium block mb-1" for="edit-mov-ad-tipo">Tipo</label>
                        <select name="tipo" id="edit-mov-ad-tipo" class="campo-claro">
                            <option value="egreso">Gasto / Nómina (-)</option>
                            <option value="abono">Refuerzo / Abono (+)</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium block mb-1" for="edit-mov-ad-cat">Concepto</label>
                        <select name="categoria" id="edit-mov-ad-cat" class="campo-claro">
                            <?php foreach ($categoriasAdelanto as $catAd): ?>
                                <option value="<?= htmlspecialchars($catAd) ?>"><?= htmlspecialchars($catAd) ?></option>
                            <?php endforeach; ?>
                            <option value="Refuerzo de adelanto">Refuerzo de adelanto</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="text-sm font-medium block mb-1" for="edit-mov-ad-monto">Monto ($) *</label>
                        <input type="number" step="any" min="1" inputmode="numeric" name="monto" id="edit-mov-ad-monto"
                               required class="campo-claro font-mono sin-spinners">
                    </div>
                    <div>
                        <label class="text-sm font-medium block mb-1" for="edit-mov-ad-fecha">Fecha *</label>
                        <input type="date" name="fecha" id="edit-mov-ad-fecha" required class="campo-claro font-mono">
                    </div>
                </div>

                <div class="mb-5">
                    <label class="text-sm font-medium block mb-1" for="edit-mov-ad-desc">Detalle</label>
                    <input type="text" name="descripcion" id="edit-mov-ad-desc" maxlength="255" class="campo-claro">
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="cerrarModalMovAdelanto()" class="btn-modal-cancelar">Cancelar</button>
                    <button type="submit" class="btn-modal-confirmar">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function sincronizarClienteAdelanto() {
    const sel = document.getElementById('ad-contacto-id');
    const bloqueManual = document.getElementById('bloque-nombre-manual-ad');
    const inputManual = document.getElementById('ad-nombre-cliente');
    if (!sel || !bloqueManual || !inputManual) return;

    if (sel.value && sel.value !== '0') {
        const opt = sel.options[sel.selectedIndex];
        inputManual.value = opt ? (opt.dataset.nombre || '') : '';
        inputManual.required = false;
        bloqueManual.classList.add('hidden');
    } else {
        inputManual.required = true;
        bloqueManual.classList.remove('hidden');
    }
}

function abrirModalAdelanto(ad = null) {
    const fondo = document.getElementById('fondo-modal-adelanto');
    if (!fondo) return;

    const titulo = document.getElementById('titulo-modal-adelanto');
    const accion = document.getElementById('ad-accion');
    const idInput = document.getElementById('ad-id');
    const contactoSel = document.getElementById('ad-contacto-id');
    const nombreInput = document.getElementById('ad-nombre-cliente');
    const descInput = document.getElementById('ad-descripcion');
    const montoInput = document.getElementById('ad-monto-inicial');
    const fechaInput = document.getElementById('ad-fecha-inicio');
    const estadoSel = document.getElementById('ad-estado');
    const bloqueEstado = document.getElementById('bloque-estado-adelanto');

    if (ad) {
        titulo.textContent = 'Editar adelanto de proyecto';
        accion.value = 'editar_adelanto';
        idInput.value = ad.id;
        contactoSel.value = ad.contacto_id ? String(ad.contacto_id) : '0';
        nombreInput.value = ad.nombre_cliente || '';
        descInput.value = ad.descripcion_proyecto || '';
        montoInput.value = Math.round(Number(ad.monto_inicial || 0));
        fechaInput.value = ad.fecha_inicio || '';
        estadoSel.value = ad.estado || 'activo';
        bloqueEstado.classList.remove('hidden');
    } else {
        titulo.textContent = 'Nuevo adelanto de proyecto';
        accion.value = 'crear_adelanto';
        idInput.value = '';
        document.getElementById('form-adelanto-proyecto').reset();
        contactoSel.value = contactoSel.options.length > 1 ? contactoSel.options[1].value : '0';
        fechaInput.value = '<?= date('Y-m-d') ?>';
        bloqueEstado.classList.add('hidden');
    }

    sincronizarClienteAdelanto();
    fondo.classList.remove('oculto');
}

function cerrarModalAdelanto() {
    const fondo = document.getElementById('fondo-modal-adelanto');
    if (fondo) fondo.classList.add('oculto');
    if (typeof ocultarCarga === 'function') ocultarCarga();
}

function abrirModalMovAdelanto(mov) {
    const fondo = document.getElementById('fondo-modal-mov-adelanto');
    if (!fondo || !mov) return;

    document.getElementById('edit-mov-ad-id').value = mov.id || '';
    document.getElementById('edit-mov-ad-padre').value = mov.adelanto_id || '';
    document.getElementById('edit-mov-ad-tipo').value = mov.tipo || 'egreso';
    document.getElementById('edit-mov-ad-cat').value = mov.categoria || 'Otros gastos';
    document.getElementById('edit-mov-ad-monto').value = Math.round(Number(mov.monto || 0));
    document.getElementById('edit-mov-ad-fecha').value = mov.fecha || '';
    document.getElementById('edit-mov-ad-desc').value = mov.descripcion || '';

    fondo.classList.remove('oculto');
}

function cerrarModalMovAdelanto() {
    const fondo = document.getElementById('fondo-modal-mov-adelanto');
    if (fondo) fondo.classList.add('oculto');
    if (typeof ocultarCarga === 'function') ocultarCarga();
}

function actualizarBotonMovimientoAdelanto() {
    const tipo = document.getElementById('mov-tipo-ad');
    const cat = document.getElementById('mov-cat-ad');
    const btn = document.getElementById('btn-submit-mov-ad');
    if (!tipo || !btn) return;

    if (tipo.value === 'abono') {
        btn.textContent = '+ Sumar refuerzo';
        if (cat) {
            let optRef = Array.from(cat.options).find(o => o.value === 'Refuerzo de adelanto');
            if (!optRef) {
                optRef = new Option('Refuerzo de adelanto', 'Refuerzo de adelanto');
                cat.add(optRef);
            }
            cat.value = 'Refuerzo de adelanto';
        }
    } else {
        btn.textContent = '- Rebajar monto';
        if (cat && cat.value === 'Refuerzo de adelanto') {
            cat.selectedIndex = 0;
        }
    }
}
</script>
<?php
$contenidoModulo = ob_get_clean();
