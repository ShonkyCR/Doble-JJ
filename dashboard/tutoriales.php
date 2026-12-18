<?php
/**
 * tutoriales.php
 * Página dedicada y limpia con los 9 videos tutoriales del Dashboard
 * Administrativo. Se navega desde el sidebar en la misma pestaña,
 * muestra el ítem "Tutoriales" como activo y cada tarjeta abre YouTube
 * en una pestaña nueva (sin modal ni reproductor embebido).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$usuario = requerirLoginPagina();

$pdo = conectarDB();
asegurarEsquemaAuth($pdo);
asegurarTablasBaseDeDatos($pdo);
$config = obtenerConfiguracion($pdo);

$paginaActiva = 'tutoriales';

// Catálogo exacto de los 9 tutoriales (orden #1 → #9).
$tutoriales = [
    [
        'num' => 1,
        'imagen' => 'tuto1.PNG',
        'titulo' => 'Tutorial #1 | Dashboard Administrativo – Sesión introductoria y panel de control',
        'url' => 'https://youtu.be/0HlW9vfisPI?si=njz8K6bpLWUbuHLP',
    ],
    [
        'num' => 2,
        'imagen' => 'tuto2.PNG',
        'titulo' => 'Tutorial #2 | Dashboard Administrativo – Ingresos por clientes y control de facturas',
        'url' => 'https://youtu.be/ThViXj_huXw?si=qfSSXpDsMVfxNA5e',
    ],
    [
        'num' => 3,
        'imagen' => 'tuto3.PNG',
        'titulo' => 'Módulo 03 | Registro y Control de Gastos Empresariales | Dashboard Administrativo',
        'url' => 'https://youtu.be/v__NXzD_mFE?si=gnTWbj_CWd9az3KD',
    ],
    [
        'num' => 4,
        'imagen' => 'tuto4.PNG',
        'titulo' => 'Módulo 04 | Gestión y Control de Nómina Semanal | Dashboard Administrativo',
        'url' => 'https://youtu.be/n801jSX6qL4?si=ZqhPb69rrAhIHkpz',
    ],
    [
        'num' => 5,
        'imagen' => 'tuto5.PNG',
        'titulo' => 'Tutorial #5 | Registro y control de clientes y proveedores',
        'url' => 'https://youtu.be/-Qcek6n9iSY?si=l3U6CMtEDl4KJrk9',
    ],
    [
        'num' => 6,
        'imagen' => 'tuto6.PNG',
        'titulo' => 'Tutorial #6 | Adelanto de dinero y control financiero por proyecto -Dashboard Administrativo',
        'url' => 'https://youtu.be/WFJ1bB3WAR8?si=5lziHDhcMNLCQ3Vb',
    ],
    [
        'num' => 7,
        'imagen' => 'tuto7.PNG',
        'titulo' => 'Tutorial #7 | Reportes y Análisis Financiero del Negocio – Dashboard Administrativo',
        'url' => 'https://youtu.be/N7EUR0Ux_T0?si=vkx6AI6NM_yRYZIF',
    ],
    [
        'num' => 8,
        'imagen' => 'tuto8.PNG',
        'titulo' => 'Tutorial #8 | Recordatorios y gestión de tareas pendientes | Dashboard Administrativo',
        'url' => 'https://youtu.be/XJz3gudAos4?si=mBUUOPiAi9eq0tEX',
    ],
    [
        'num' => 9,
        'imagen' => 'tuto9.PNG',
        'titulo' => 'Tutorial #9 | Configuración inicial y personalización del negocio – Dashboard Administrativo',
        'url' => 'https://youtu.be/2h4sjytKgLQ?si=ZA2g6bMPyUTmEg_4',
    ],
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutoriales — <?= htmlspecialchars($config['nombre_negocio']) ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/favicon-32.png" />
    <link rel="icon" type="image/png" sizes="64x64" href="../img/favicon-64.png" />
    <link rel="icon" type="image/png" href="../img/Favicon.png" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
    <!-- Anti-FOUC: aplica el tema guardado antes de pintar -->
    <script>
        (function () {
            try {
                if (localStorage.getItem('tema_dashboard') === 'oscuro') {
                    document.documentElement.classList.add('tema-oscuro');
                }
            } catch (e) { }
        })();
    </script>
</head>

<body class="min-h-screen <?= $config['tema'] === 'oscuro' ? 'tema-oscuro' : '' ?>">

    <div class="app-shell" id="app-shell">
        <script>
            if (window.innerWidth >= 1024 && localStorage.getItem('sidebar_oculto_desktop') === 'true') {
                document.getElementById('app-shell').classList.add('sidebar-oculto');
            }
        </script>
        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <div class="contenido-principal">
            <header class="encabezado">
                <div class="px-3 py-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <button type="button" class="btn-toggle-sidebar" onclick="toggleSidebar()"
                                aria-label="Mostrar u ocultar menú lateral" title="Mostrar u ocultar menú lateral">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                                    <line x1="9" y1="3" x2="9" y2="21" />
                                </svg>
                            </button>
                            <h1 class="font-display text-lg font-semibold truncate">Tutoriales</h1>
                        </div>
                        <button type="button" data-tema-toggle class="btn-tema-toggle flex-shrink-0"
                            aria-label="Alternar tema" title="Alternar tema">
                            <svg class="icono-sun" viewBox="0 0 24 24" width="18" height="18" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="5" />
                                <line x1="12" y1="1" x2="12" y2="3" />
                                <line x1="12" y1="21" x2="12" y2="23" />
                                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64" />
                                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78" />
                                <line x1="1" y1="12" x2="3" y2="12" />
                                <line x1="21" y1="12" x2="23" y2="12" />
                                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36" />
                                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22" />
                            </svg>
                            <svg class="icono-moon" viewBox="0 0 24 24" width="18" height="18" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                            </svg>
                        </button>
                    </div>
                </div>
            </header>

            <main class="max-w-6xl mx-auto px-5 py-8 animar-entrada">
                <div class="pagina-tutoriales">
                    <div class="tuto-contenedor">

                        <header class="tuto-cabecera">
                            <div class="min-w-0">
                                <p class="tuto-eyebrow" data-en="Help center">Centro de ayuda</p>
                                <h2 class="tuto-titulo-principal" data-en="Administrative Dashboard Tutorials">
                                    Tutoriales del Dashboard Administrativo</h2>
                                <p class="tuto-subtitulo"
                                    data-en="Step-by-step guides to get the most out of your financial dashboard. Each video opens directly on YouTube.">
                                    Guías paso a paso para sacarle provecho a tu panel financiero.
                                </p>
                            </div>
                            <a href="index.php" class="tuto-volver" aria-label="Volver al dashboard">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M19 12H5" />
                                    <path d="m12 19-7-7 7-7" />
                                </svg>
                                <span data-en="Back to dashboard">Volver al dashboard</span>
                            </a>
                        </header>

                        <div class="tuto-grid">
                            <?php foreach ($tutoriales as $tutorial): ?>
                                <?php $rutaPortada = 'assets/img/tutoriales/' . $tutorial['imagen']; ?>
                                <a class="tuto-tarjeta" href="<?= htmlspecialchars($tutorial['url']) ?>" target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="<?= htmlspecialchars('Ver en YouTube: ' . $tutorial['titulo']) ?>">
                                    <span class="tuto-portada">
                                        <img src="<?= htmlspecialchars($rutaPortada) ?>"
                                            alt="<?= htmlspecialchars('Portada del Tutorial #' . (int) $tutorial['num']) ?>"
                                            loading="lazy" width="1672" height="941">
                                        <span class="tuto-play" aria-hidden="true">
                                            <svg viewBox="0 0 24 24">
                                                <path d="M8 5v14l11-7z" />
                                            </svg>
                                        </span>
                                        <span class="tuto-numero">#<?= (int) $tutorial['num'] ?></span>
                                    </span>
                                    <span class="tuto-info">
                                        <span class="tuto-titulo"><?= htmlspecialchars($tutorial['titulo']) ?></span>
                                        <span class="tuto-accion">
                                            <span data-en="Watch on YouTube">Ver en YouTube</span>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M14 4h6v6" />
                                                <path d="M10 14 20 4" />
                                                <path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5" />
                                            </svg>
                                        </span>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <p class="tuto-pie" data-en="9 tutorials · Opened in a new tab on YouTube">
                            9 tutoriales · El enlace te llevará al video en Youtube.
                        </p>

                    </div>
                </div>
            </main>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <div id="carga-pagina" class="carga-pagina" aria-hidden="true">
        <div class="carga-interior">
            <?php if (!empty($config['logo'])): ?>
                <img src="<?= htmlspecialchars($config['logo']) ?>" alt="" class="carga-logotipo">
            <?php else: ?>
                <span
                    class="carga-monograma"><?= htmlspecialchars(mb_strtoupper(mb_substr($config['nombre_negocio'] ?? 'P', 0, 1))) ?></span>
            <?php endif; ?>
            <p class="carga-nombre"><?= htmlspecialchars($config['nombre_negocio'] ?? 'Panel Financiero') ?></p>
            <div class="carga-barra"><span></span></div>
        </div>
    </div>

    <script src="assets/js/main.js"></script>
    <script>
        // Textos bilingües de la página (español por defecto), coherente con el dashboard.
        (function () {
            try {
                if (localStorage.getItem('idioma_dashboard') !== 'en') return;
                document.documentElement.lang = 'en';
                document.querySelectorAll('[data-en]').forEach(function (elemento) {
                    elemento.textContent = elemento.getAttribute('data-en');
                });
            } catch (e) { /* almacenamiento no disponible: se ignora */ }
        })();
    </script>
</body>

</html>