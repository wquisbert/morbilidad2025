<?php
// Detectar dinámicamente logo.png en la carpeta raíz (con control de caché)
$logoUrl = null;
foreach (['logo.png', 'LOGO.png', 'Logo.png', 'logo.PNG'] as $posibleLogo) {
    $rutaLogo = __DIR__ . DIRECTORY_SEPARATOR . $posibleLogo;
    if (is_file($rutaLogo)) {
        $logoUrl = rawurlencode($posibleLogo) . '?v=' . filemtime($rutaLogo);
        break;
    }
}

// Detectar automáticamente si la carpeta raíz se llama MORBILIDAD o MORBILIDADES
$carpetaBase = 'MORBILIDAD';
foreach (['MORBILIDAD', 'MORBILIDADES'] as $base) {
    if (is_dir(__DIR__ . DIRECTORY_SEPARATOR . $base)) {
        $carpetaBase = $base;
        break;
    }
}

$hospitales = [
    'CLINICAS' => ['nombre' => 'Hospital de Clínicas', 'corto' => 'Clínicas', 'carpeta' => 'CLINICAS'],
    'MUJER'    => ['nombre' => 'Hospital de la Mujer', 'corto' => 'Mujer',    'carpeta' => 'MUJER'],
    'NORTE'    => ['nombre' => 'Hospital del Norte',   'corto' => 'Norte',    'carpeta' => 'NORTE'],
    'NINO'     => ['nombre' => 'Hospital del Niño',    'corto' => 'Niño',     'carpeta' => 'NIÑO']
];

$tipos = [
    'GENERAL'      => ['label' => 'Morbilidad General',          'corto' => 'General',      'carpeta' => 'GENERAL',      'icono' => 'fa-layer-group'],
    'ESPECIALIDAD' => ['label' => 'Morbilidad por Especialidad', 'corto' => 'Especialidad', 'carpeta' => 'ESPECIALIDAD', 'icono' => 'fa-stethoscope']
];

$meses = [
    1  => 'ENERO',      2  => 'FEBRERO',   3  => 'MARZO',
    4  => 'ABRIL',      5  => 'MAYO',      6  => 'JUNIO',
    7  => 'JULIO',      8  => 'AGOSTO',    9  => 'SEPTIEMBRE',
    10 => 'OCTUBRE',    11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
];

/**
 * Resuelve rutas en disco contemplando compatibilidad UTF-8 / ISO-8859-1 (ej. NIÑO)
 * y diferencias de mayúsculas/minúsculas.
 */
function resolverCarpeta($rutaBaseDisco, $nombreBuscado) {
    if (!is_dir($rutaBaseDisco)) return false;

    $directa = $rutaBaseDisco . DIRECTORY_SEPARATOR . $nombreBuscado;
    if (is_dir($directa)) {
        return ['disco' => $directa, 'real' => $nombreBuscado];
    }

    $iso = mb_convert_encoding($directa, 'ISO-8859-1', 'UTF-8');
    if (is_dir($iso)) {
        return ['disco' => $iso, 'real' => $nombreBuscado];
    }

    $buscadoUpper = mb_strtoupper($nombreBuscado, 'UTF-8');
    foreach (scandir($rutaBaseDisco) as $item) {
        if ($item === '.' || $item === '..') continue;
        $rutaItem = $rutaBaseDisco . DIRECTORY_SEPARATOR . $item;
        if (!is_dir($rutaItem)) continue;

        $itemUtf8 = mb_check_encoding($item, 'UTF-8')
            ? $item
            : mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1');

        if (mb_strtoupper($itemUtf8, 'UTF-8') === $buscadoUpper) {
            return ['disco' => $rutaItem, 'real' => $itemUtf8];
        }
    }

    return false;
}

/**
 * Escanea los PDFs dentro de una subcarpeta (GENERAL o ESPECIALIDAD)
 */
function escanearPdfs($rutaDisco, $segmentosUrl, $meses) {
    $porMes = [];
    foreach ($meses as $num => $nombre) {
        $porMes[$num] = [];
    }
    $otros = [];
    $total = 0;

    if ($rutaDisco === false || !is_dir($rutaDisco)) {
        return ['meses' => $porMes, 'otros' => $otros, 'total' => 0];
    }

    $urlPrefijo = implode('/', array_map('rawurlencode', $segmentosUrl));
    $elementos = scandir($rutaDisco);
    sort($elementos, SORT_NATURAL | SORT_FLAG_CASE);

    foreach ($elementos as $archivo) {
        if ($archivo === '.' || $archivo === '..') continue;
        if (strtolower(pathinfo($archivo, PATHINFO_EXTENSION)) !== 'pdf') continue;

        $archivoUtf8 = mb_check_encoding($archivo, 'UTF-8')
            ? $archivo
            : mb_convert_encoding($archivo, 'UTF-8', 'ISO-8859-1');

        $nombreSinExt = mb_strtoupper(pathinfo($archivoUtf8, PATHINFO_FILENAME), 'UTF-8');
        $rutaArchivoDisco = $rutaDisco . DIRECTORY_SEPARATOR . $archivo;

        $doc = [
            'archivo' => $archivoUtf8,
            'titulo'  => pathinfo($archivoUtf8, PATHINFO_FILENAME),
            'url'     => $urlPrefijo . '/' . rawurlencode($archivoUtf8),
            'tamano'  => round(filesize($rutaArchivoDisco) / 1024, 1) . ' KB'
        ];

        $asignado = false;
        foreach ($meses as $num => $nombreMes) {
            $numStr = str_pad((string)$num, 2, '0', STR_PAD_LEFT);
            $coincideNombre = strpos($nombreSinExt, $nombreMes) !== false;
            $coincideNumero = preg_match('/^' . $numStr . '(\b|_|-|\s|$)/', $nombreSinExt) === 1;

            if ($coincideNombre || $coincideNumero) {
                $porMes[$num][] = $doc;
                $asignado = true;
                break;
            }
        }

        if (!$asignado) {
            $otros[] = $doc;
        }
        $total++;
    }

    return ['meses' => $porMes, 'otros' => $otros, 'total' => $total];
}

// Construir catálogo completo: Hospital -> Tipo (GENERAL / ESPECIALIDAD) -> Meses
$catalogo = [];
$totalGlobal = 0;
$rutaBaseDisco = __DIR__ . DIRECTORY_SEPARATOR . $carpetaBase;

foreach ($hospitales as $claveHosp => $infoHosp) {
    $resHosp = resolverCarpeta($rutaBaseDisco, $infoHosp['carpeta']);
    $datosTipos = [];
    $totalHosp = 0;

    foreach ($tipos as $claveTipo => $infoTipo) {
        if ($resHosp !== false) {
            $resTipo = resolverCarpeta($resHosp['disco'], $infoTipo['carpeta']);
            if ($resTipo !== false) {
                $escaneo = escanearPdfs(
                    $resTipo['disco'],
                    [$carpetaBase, $resHosp['real'], $resTipo['real']],
                    $meses
                );
            } else {
                $escaneo = escanearPdfs(false, [], $meses);
            }
        } else {
            $escaneo = escanearPdfs(false, [], $meses);
        }

        $datosTipos[$claveTipo] = $escaneo;
        $totalHosp += $escaneo['total'];
    }

    $catalogo[$claveHosp] = [
        'nombre'  => $infoHosp['nombre'],
        'corto'   => $infoHosp['corto'],
        'carpeta' => $infoHosp['carpeta'],
        'total'   => $totalHosp,
        'tipos'   => $datosTipos
    ];
    $totalGlobal += $totalHosp;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SUISD / SEDES LA PAZ | Portal de Morbilidades</title>
    <?php if ($logoUrl): ?>
        <link rel="icon" type="image/png" href="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>

    <!-- Aplicar tema guardado antes del renderizado para evitar parpadeos -->
    <script>
        (function () {
            const guardado = localStorage.getItem('sedes_tema');
            const prefiereOscuro = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (guardado === 'dark' || (!guardado && prefiereOscuro)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        gold: {
                            50:  '#FCFBF6',
                            100: '#F6F1E2',
                            200: '#E9DEC0',
                            300: '#D8C38F',
                            400: '#C2A35C',
                            500: '#A6863F',
                            600: '#8C6E2E',
                            700: '#6F5623',
                            800: '#58441C',
                            900: '#453516'
                        }
                    }
                }
            }
        };
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body {
            background-color: #FCFBF6;
            background-image:
                radial-gradient(circle at 12% 10%, rgba(194, 163, 92, 0.14), transparent 38%),
                radial-gradient(circle at 88% 85%, rgba(166, 134, 63, 0.12), transparent 42%);
        }

        html.dark body {
            background-color: #110F0B;
            background-image:
                radial-gradient(circle at 12% 10%, rgba(194, 163, 92, 0.12), transparent 40%),
                radial-gradient(circle at 88% 85%, rgba(140, 110, 46, 0.10), transparent 45%);
        }

        /* Mosaico dinámico repetido del logo en diagonal */
        .logo-wallpaper {
            background-repeat: repeat;
            background-size: 118px auto;
            background-position: 0 0;
            transform: rotate(-14deg) scale(1.35);
            transform-origin: center center;
        }

        .custom-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: #F6F1E2; border-radius: 8px; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #C2A35C; border-radius: 8px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: #A6863F; }

        html.dark .custom-scroll::-webkit-scrollbar-track { background: #1C1913; }
        html.dark .custom-scroll::-webkit-scrollbar-thumb { background: #8C6E2E; }
        html.dark .custom-scroll::-webkit-scrollbar-thumb:hover { background: #C2A35C; }
    </style>
</head>
<body class="text-stone-800 dark:text-stone-100 antialiased min-h-screen flex flex-col relative transition-colors duration-300">

    <!-- Fondo Dinámico con Logo Repetido en Mosaico -->
    <?php if ($logoUrl): ?>
    <div class="fixed inset-0 pointer-events-none z-0 overflow-hidden select-none" aria-hidden="true">
        <div class="w-full h-full logo-wallpaper opacity-[0.055] dark:opacity-[0.075] dark:brightness-125 transition-opacity duration-300"
             style="background-image: url('<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>');">
        </div>
    </div>
    <?php endif; ?>

    <!-- Encabezado Institucional -->
    <header class="bg-white/90 dark:bg-stone-950/90 backdrop-blur-md border-b-2 border-gold-300 dark:border-gold-700/70 sticky top-0 z-30 shadow-sm transition-colors duration-300">
        <div class="h-1 w-full bg-gradient-to-r from-gold-400 via-gold-600 to-gold-400 dark:from-gold-700 dark:via-gold-500 dark:to-gold-700"></div>
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-2.5 sm:py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                <?php if ($logoUrl): ?>
                    <div class="shrink-0 bg-gradient-to-b from-white to-gold-50 dark:from-stone-900 dark:to-stone-800 border border-gold-300/80 dark:border-gold-700/60 rounded-2xl px-2.5 py-1.5 shadow-sm transition-colors">
                        <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>"
                             alt="Logo SEDES La Paz"
                             class="h-12 sm:h-16 w-auto object-contain">
                    </div>
                <?php else: ?>
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-gold-500 to-gold-700 text-white flex items-center justify-center shadow-md shrink-0">
                        <i class="fa-solid fa-file-medical text-xl"></i>
                    </div>
                <?php endif; ?>

                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 text-[10px] sm:text-[11px] font-extrabold uppercase tracking-[0.16em] text-gold-600 dark:text-gold-400">
                            <span class="w-1.5 h-1.5 rounded-full bg-gold-500"></span>
                            SUISD / SEDES LA PAZ
                        </span>
                    </div>
                    <h1 class="text-sm sm:text-xl font-extrabold tracking-tight text-gold-900 dark:text-gold-100 truncate">
                        PORTAL DE MORBILIDADES
                    </h1>
                    <p class="text-[11px] sm:text-xs font-medium text-gold-700/90 dark:text-stone-400 truncate">
                        Repositorio Dinámico General y por Especialidad • Enero a Diciembre
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <span class="hidden lg:inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-gold-50/95 dark:bg-stone-900 border border-gold-300/80 dark:border-gold-700/60 text-gold-900 dark:text-gold-300 text-xs font-bold">
                    <i class="fa-solid fa-file-pdf text-gold-600 dark:text-gold-400"></i>
                    <?= $totalGlobal ?> documentos
                </span>

                <!-- Botón Dinámico Modo Claro / Oscuro -->
                <button type="button" onclick="alternarTema()" id="btn-tema" title="Cambiar modo claro / oscuro"
                    class="inline-flex items-center gap-1.5 px-3 py-2 sm:py-1.5 rounded-xl bg-gold-50 hover:bg-gold-100 dark:bg-stone-900 dark:hover:bg-stone-800 border border-gold-300 dark:border-gold-700/70 text-gold-900 dark:text-gold-300 text-xs font-bold shadow-2xs transition cursor-pointer">
                    <i id="icono-tema" class="fa-solid fa-moon text-gold-600 dark:text-gold-400"></i>
                    <span id="texto-tema" class="hidden sm:inline">Modo Oscuro</span>
                </button>

                <button type="button" onclick="location.reload()" title="Volver a escanear carpetas"
                    class="inline-flex items-center gap-1.5 px-3 sm:px-3.5 py-2 sm:py-1.5 rounded-xl bg-gradient-to-r from-gold-500 to-gold-600 hover:from-gold-600 hover:to-gold-700 text-white text-xs font-semibold shadow-sm transition cursor-pointer">
                    <i class="fa-solid fa-rotate"></i>
                    <span class="hidden sm:inline">Actualizar</span>
                </button>
            </div>
        </div>
    </header>

    <!-- Contenido Principal -->
    <main class="relative z-10 max-w-7xl w-full mx-auto px-3 sm:px-6 lg:px-8 py-4 sm:py-6 flex-1 flex flex-col gap-4 sm:gap-5">

        <!-- Selector de Hospitales -->
        <section>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4" id="contenedor-hospitales"></div>
        </section>

        <!-- Barra de Nivel: General vs Especialidad -->
        <section class="bg-white/92 dark:bg-stone-900/90 backdrop-blur-sm rounded-2xl border border-gold-200 dark:border-gold-800/60 shadow-sm p-3 sm:px-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-colors">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-gradient-to-br from-gold-100 to-gold-200/70 dark:from-gold-900/60 dark:to-stone-800 border border-gold-300/60 dark:border-gold-700/60 text-gold-700 dark:text-gold-300 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-hospital-user text-base"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] uppercase font-bold tracking-wider text-gold-600 dark:text-gold-400">Establecimiento activo</p>
                    <h2 class="text-sm sm:text-base font-extrabold text-gold-900 dark:text-gold-100 truncate" id="barra-hospital-nombre">
                        Seleccione un hospital
                    </h2>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:flex items-center gap-1.5 bg-gold-50/90 dark:bg-stone-950/80 p-1.5 rounded-xl border border-gold-200 dark:border-gold-800/60 w-full sm:w-auto" id="selector-tipo"></div>
        </section>

        <!-- Área de Meses + Visor PDF -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6 flex-1">

            <!-- Panel Izquierdo: Meses -->
            <aside class="lg:col-span-4 xl:col-span-3 bg-white/92 dark:bg-stone-900/90 backdrop-blur-sm rounded-2xl border border-gold-200 dark:border-gold-800/60 shadow-sm p-3.5 sm:p-4 flex flex-col transition-colors">
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-gold-100 dark:border-stone-800">
                    <div>
                        <h3 class="text-xs font-extrabold text-gold-900 dark:text-gold-200 uppercase tracking-wide" id="titulo-panel-meses">
                            Morbilidad General
                        </h3>
                        <p class="text-[11px] text-stone-500 dark:text-stone-400">Seleccione un mes disponible</p>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-gold-100 dark:bg-gold-900/50 text-gold-800 dark:text-gold-300 border border-gold-300/70 dark:border-gold-700/60" id="contador-meses">
                        0 PDF
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-1 gap-2 overflow-y-auto custom-scroll pr-0.5 lg:max-h-[650px]" id="lista-meses"></div>
            </aside>

            <!-- Panel Derecho: Visor PDF -->
            <div class="lg:col-span-8 xl:col-span-9 bg-white/95 dark:bg-stone-900/95 backdrop-blur-sm rounded-2xl border border-gold-200 dark:border-gold-800/60 shadow-sm flex flex-col overflow-hidden min-h-[540px] lg:min-h-[670px] transition-colors" id="panel-visor">

                <!-- Barra de herramientas del visor -->
                <div class="bg-gradient-to-r from-gold-100/90 via-gold-50 to-white dark:from-stone-900 dark:via-stone-900/95 dark:to-stone-950 px-4 sm:px-5 py-3 border-b border-gold-200 dark:border-gold-800/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-gold-500 to-gold-600 text-white flex items-center justify-center shadow-2xs shrink-0">
                            <i class="fa-solid fa-file-pdf text-base"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span id="visor-badge" class="hidden text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-gold-500 text-white"></span>
                                <h3 class="text-sm font-bold text-gold-900 dark:text-gold-100 truncate" id="visor-titulo">
                                    Ningún documento seleccionado
                                </h3>
                            </div>
                            <p class="text-xs text-stone-500 dark:text-stone-400 truncate" id="visor-subtitulo">
                                Elija un hospital, nivel (General o Especialidad) y mes
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0" id="visor-acciones" style="display: none;">
                        <a id="btn-nueva-pestana" href="#" target="_blank"
                            class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-white dark:bg-stone-800 hover:bg-gold-50 dark:hover:bg-stone-700 border border-gold-300 dark:border-gold-700/70 text-gold-800 dark:text-gold-200 text-xs font-semibold transition">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir
                        </a>
                        <a id="btn-descargar" href="#" download
                            class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-gradient-to-r from-gold-500 to-gold-600 hover:from-gold-600 hover:to-gold-700 text-white text-xs font-semibold shadow-sm transition">
                            <i class="fa-solid fa-download"></i> Descargar
                        </a>
                        <button onclick="pantallaCompleta()"
                            class="hidden sm:inline-flex items-center justify-center px-3 py-1.5 rounded-xl bg-gold-900 hover:bg-gold-800 dark:bg-stone-800 dark:hover:bg-stone-700 border border-transparent dark:border-gold-700/60 text-white dark:text-gold-300 text-xs font-semibold transition cursor-pointer"
                            title="Pantalla completa">
                            <i class="fa-solid fa-expand"></i>
                        </button>
                    </div>
                </div>

                <!-- Contenedor del iframe / estado vacío -->
                <div class="relative flex-1 bg-gold-50/40 dark:bg-stone-950/70 flex items-center justify-center overflow-hidden">
                    <?php if ($logoUrl): ?>
                    <div class="absolute inset-0 pointer-events-none opacity-[0.045] dark:opacity-[0.07] dark:brightness-125 logo-wallpaper"
                         style="background-image: url('<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>');">
                    </div>
                    <?php endif; ?>

                    <div id="estado-vacio" class="relative z-10 text-center p-6 sm:p-10 max-w-md bg-white/85 dark:bg-stone-900/90 backdrop-blur-xs rounded-2xl border border-gold-200/80 dark:border-gold-800/60 shadow-sm m-4">
                        <?php if ($logoUrl): ?>
                            <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>"
                                 alt="SEDES La Paz"
                                 class="h-24 w-auto mx-auto mb-3 opacity-85 object-contain">
                        <?php else: ?>
                            <div class="w-20 h-20 mx-auto mb-4 rounded-2xl bg-gold-100 dark:bg-gold-900/40 text-gold-500 flex items-center justify-center">
                                <i class="fa-regular fa-folder-open text-4xl"></i>
                            </div>
                        <?php endif; ?>
                        <h4 class="text-base font-extrabold text-gold-900 dark:text-gold-100 mb-1">Sin documento en pantalla</h4>
                        <p class="text-sm text-stone-600 dark:text-stone-400" id="mensaje-vacio">
                            Selecciona un mes con archivo PDF disponible para visualizarlo aquí.
                        </p>
                    </div>

                    <iframe id="iframe-pdf" src="" class="relative z-10 w-full h-[70vh] lg:h-full lg:min-h-[610px] hidden border-0 bg-white"></iframe>
                </div>
            </div>
        </section>
    </main>

    <!-- Pie de página -->
    <footer class="relative z-10 border-t border-gold-200 dark:border-gold-800/60 bg-white/90 dark:bg-stone-950/90 backdrop-blur-sm py-3 px-4 text-center text-[11px] font-semibold text-gold-800 dark:text-gold-400 transition-colors">
        SUISD / SEDES LA PAZ • Portal de Morbilidades
    </footer>

    <script>
        const CATALOGO     = <?= json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const TIPOS        = <?= json_encode($tipos, JSON_UNESCAPED_UNICODE) ?>;
        const MESES        = <?= json_encode($meses, JSON_UNESCAPED_UNICODE) ?>;
        const CARPETA_BASE = <?= json_encode($carpetaBase, JSON_UNESCAPED_UNICODE) ?>;

        let hospitalActivo = Object.keys(CATALOGO)[0];
        let tipoActivo     = 'GENERAL';
        let mesActivo      = null;
        let urlActiva      = null;

        // ============================================================
        // GESTIÓN DINÁMICA DE MODO CLARO / OSCURO
        // ============================================================
        function actualizarBotonTema() {
            const esOscuro = document.documentElement.classList.contains('dark');
            const icono = document.getElementById('icono-tema');
            const texto = document.getElementById('texto-tema');

            if (esOscuro) {
                icono.className = 'fa-solid fa-sun text-amber-400';
                texto.textContent = 'Modo Claro';
            } else {
                icono.className = 'fa-solid fa-moon text-gold-600';
                texto.textContent = 'Modo Oscuro';
            }
        }

        function alternarTema() {
            const html = document.documentElement;
            const seraOscuro = !html.classList.contains('dark');
            html.classList.toggle('dark', seraOscuro);
            localStorage.setItem('sedes_tema', seraOscuro ? 'dark' : 'light');
            actualizarBotonTema();
        }

        function escaparHtml(texto) {
            const div = document.createElement('div');
            div.textContent = texto;
            return div.innerHTML;
        }

        function renderHospitales() {
            const contenedor = document.getElementById('contenedor-hospitales');
            contenedor.innerHTML = '';

            Object.entries(CATALOGO).forEach(([clave, hosp]) => {
                const activo = clave === hospitalActivo;
                const totalGen = hosp.tipos.GENERAL.total;
                const totalEsp = hosp.tipos.ESPECIALIDAD.total;
                const cobertura = Math.min(Math.round((hosp.total / 24) * 100), 100);

                const card = document.createElement('button');
                card.type = 'button';
                card.onclick = () => seleccionarHospital(clave);
                card.className = `group text-left p-3.5 sm:p-4 rounded-2xl border-2 transition-all duration-200 cursor-pointer ${
                    activo
                        ? 'bg-gradient-to-br from-gold-500 via-gold-600 to-gold-700 dark:from-gold-600 dark:via-gold-700 dark:to-gold-800 border-gold-600 dark:border-gold-400 text-white shadow-lg shadow-gold-400/35 dark:shadow-black/50 -translate-y-0.5'
                        : 'bg-white/92 dark:bg-stone-900/90 backdrop-blur-sm border-gold-200 dark:border-gold-800/60 hover:border-gold-400 dark:hover:border-gold-500 hover:bg-white dark:hover:bg-stone-900 hover:shadow-md text-stone-800 dark:text-stone-100 shadow-sm'
                }`;

                card.innerHTML = `
                    <div class="flex items-center justify-between gap-2 mb-2.5">
                        <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-105 ${
                            activo ? 'bg-white/20 text-white' : 'bg-gold-100 dark:bg-gold-900/50 text-gold-700 dark:text-gold-300'
                        }">
                            <i class="fa-solid fa-hospital text-sm sm:text-base"></i>
                        </span>
                        <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full ${
                            activo ? 'bg-white/20 text-white' : 'bg-gold-50 dark:bg-stone-800 text-gold-800 dark:text-gold-300 border border-gold-200 dark:border-gold-700/60'
                        }">
                            ${hosp.total} PDF
                        </span>
                    </div>
                    <h3 class="font-extrabold text-xs sm:text-sm tracking-tight mb-2.5 leading-snug">
                        <span class="sm:hidden">Hosp. ${escaparHtml(hosp.corto)}</span>
                        <span class="hidden sm:inline">${escaparHtml(hosp.nombre)}</span>
                    </h3>
                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] sm:text-[11px] font-semibold mb-2.5">
                        <span class="px-2 py-0.5 rounded-md ${
                            activo ? 'bg-white/15 text-gold-50' : 'bg-gold-50 dark:bg-stone-800/90 text-gold-800 dark:text-gold-200 border border-gold-200/70 dark:border-gold-800/60'
                        }">General: ${totalGen}</span>
                        <span class="px-2 py-0.5 rounded-md ${
                            activo ? 'bg-white/15 text-gold-50' : 'bg-gold-50 dark:bg-stone-800/90 text-gold-800 dark:text-gold-200 border border-gold-200/70 dark:border-gold-800/60'
                        }">Espec.: ${totalEsp}</span>
                    </div>
                    <div class="w-full h-1.5 rounded-full ${activo ? 'bg-white/25' : 'bg-gold-100 dark:bg-stone-800'} overflow-hidden">
                        <div class="h-full rounded-full ${activo ? 'bg-white' : 'bg-gold-500 dark:bg-gold-400'}" style="width: ${cobertura}%"></div>
                    </div>
                `;
                contenedor.appendChild(card);
            });
        }

        function renderSelectorTipo() {
            const hosp = CATALOGO[hospitalActivo];
            document.getElementById('barra-hospital-nombre').textContent = hosp.nombre;

            const contenedor = document.getElementById('selector-tipo');
            contenedor.innerHTML = '';

            Object.entries(TIPOS).forEach(([claveTipo, infoTipo]) => {
                const activo = claveTipo === tipoActivo;
                const cantidad = hosp.tipos[claveTipo].total;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.onclick = () => seleccionarTipo(claveTipo);
                btn.className = `inline-flex items-center justify-center gap-1.5 sm:gap-2 px-3 sm:px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer ${
                    activo
                        ? 'bg-gradient-to-r from-gold-500 to-gold-600 text-white shadow-sm'
                        : 'text-gold-800 dark:text-gold-300 hover:bg-gold-100/80 dark:hover:bg-stone-800'
                }`;

                btn.innerHTML = `
                    <i class="fa-solid ${infoTipo.icono}"></i>
                    <span class="sm:hidden">${escaparHtml(infoTipo.corto)}</span>
                    <span class="hidden sm:inline">${escaparHtml(infoTipo.label)}</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] ${
                        activo ? 'bg-white/25 text-white' : 'bg-gold-200/80 dark:bg-stone-800 text-gold-900 dark:text-gold-300'
                    }">${cantidad}</span>
                `;
                contenedor.appendChild(btn);
            });
        }

        function renderMeses() {
            const datosTipo = CATALOGO[hospitalActivo].tipos[tipoActivo];
            const lista = document.getElementById('lista-meses');

            document.getElementById('titulo-panel-meses').textContent = TIPOS[tipoActivo].label;
            document.getElementById('contador-meses').textContent = `${datosTipo.total} PDF`;
            lista.innerHTML = '';

            Object.entries(MESES).forEach(([num, nombreMes]) => {
                const docs = datosTipo.meses[num] || [];
                const tieneDocs = docs.length > 0;
                const esMesSeleccionado = String(mesActivo) === String(num);

                if (!tieneDocs) {
                    const div = document.createElement('div');
                    div.className = 'w-full flex items-center justify-between px-2.5 sm:px-3 py-2 rounded-xl border border-dashed border-stone-200 dark:border-stone-800 bg-stone-50/75 dark:bg-stone-950/50 text-stone-400 dark:text-stone-600 select-none';
                    div.innerHTML = `
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-md text-[11px] font-semibold flex items-center justify-center bg-stone-100 dark:bg-stone-900 text-stone-400 dark:text-stone-600 shrink-0">
                                ${String(num).padStart(2, '0')}
                            </span>
                            <span class="text-[11px] sm:text-xs font-medium truncate">${nombreMes}</span>
                        </div>
                        <span class="text-[9px] uppercase font-semibold text-stone-400 dark:text-stone-600 hidden sm:inline">Vacío</span>
                    `;
                    lista.appendChild(div);
                    return;
                }

                const bloque = document.createElement('div');
                bloque.className = docs.length > 1 && esMesSeleccionado
                    ? 'col-span-2 sm:col-span-3 lg:col-span-1 flex flex-col gap-1'
                    : 'flex flex-col gap-1';

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.onclick = () => abrirDocumento(docs[0], num, nombreMes, true);
                btn.className = `w-full flex items-center justify-between px-2.5 sm:px-3 py-2.5 rounded-xl border text-left transition-all cursor-pointer ${
                    esMesSeleccionado
                        ? 'bg-gradient-to-r from-gold-500 to-gold-600 border-gold-600 dark:border-gold-400 text-white font-bold shadow-sm'
                        : 'bg-white dark:bg-stone-900 border-gold-200 dark:border-gold-800/60 hover:bg-gold-50 dark:hover:bg-stone-800 hover:border-gold-400 dark:hover:border-gold-500 text-stone-700 dark:text-stone-200'
                }`;

                btn.innerHTML = `
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-md text-[11px] font-bold flex items-center justify-center shrink-0 ${
                            esMesSeleccionado ? 'bg-white/25 text-white' : 'bg-gold-100 dark:bg-gold-900/50 text-gold-700 dark:text-gold-300'
                        }">${String(num).padStart(2, '0')}</span>
                        <span class="text-[11px] sm:text-xs font-bold tracking-wide truncate">${nombreMes}</span>
                    </div>
                    <span class="text-[11px] flex items-center gap-1 shrink-0 ${
                        esMesSeleccionado ? 'text-white' : 'text-gold-600 dark:text-gold-400'
                    }">
                        ${docs.length > 1 ? `<span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-white/25">${docs.length}</span>` : ''}
                        <i class="fa-solid fa-file-pdf"></i>
                    </span>
                `;
                bloque.appendChild(btn);

                // Sublista cuando un mismo mes tiene varios PDFs
                if (docs.length > 1 && esMesSeleccionado) {
                    const sublista = document.createElement('div');
                    sublista.className = 'pl-3 flex flex-col gap-1 py-1';
                    docs.forEach(doc => {
                        const subActivo = doc.url === urlActiva;
                        const subBtn = document.createElement('button');
                        subBtn.type = 'button';
                        subBtn.onclick = () => abrirDocumento(doc, num, nombreMes, true);
                        subBtn.className = `w-full text-left px-3 py-1.5 rounded-lg text-xs border transition flex items-center justify-between gap-2 cursor-pointer ${
                            subActivo
                                ? 'bg-gold-100 dark:bg-gold-900/50 border-gold-400 dark:border-gold-500 text-gold-900 dark:text-gold-200 font-bold'
                                : 'bg-white dark:bg-stone-900 border-gold-100 dark:border-stone-800 hover:bg-gold-50 dark:hover:bg-stone-800 text-stone-600 dark:text-stone-300'
                        }`;
                        subBtn.innerHTML = `
                            <span class="truncate"><i class="fa-regular fa-file-pdf mr-1.5 text-gold-600 dark:text-gold-400"></i>${escaparHtml(doc.titulo)}</span>
                            <span class="text-[10px] text-stone-400 dark:text-stone-500 shrink-0">${doc.tamano}</span>
                        `;
                        sublista.appendChild(subBtn);
                    });
                    bloque.appendChild(sublista);
                }

                lista.appendChild(bloque);
            });

            // Documentos adicionales sin mes en el nombre
            if (datosTipo.otros.length > 0) {
                const separador = document.createElement('div');
                separador.className = 'col-span-2 sm:col-span-3 lg:col-span-1 pt-3 mt-1 border-t border-gold-100 dark:border-stone-800 text-[11px] font-bold uppercase tracking-wider text-gold-700 dark:text-gold-400';
                separador.textContent = 'Otros documentos';
                lista.appendChild(separador);

                datosTipo.otros.forEach(doc => {
                    const activo = doc.url === urlActiva;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.onclick = () => abrirDocumento(doc, 'OTRO', doc.titulo, true);
                    btn.className = `col-span-2 sm:col-span-3 lg:col-span-1 w-full flex items-center justify-between px-3 py-2 rounded-xl border text-left transition cursor-pointer ${
                        activo
                            ? 'bg-gradient-to-r from-gold-500 to-gold-600 border-gold-600 dark:border-gold-400 text-white font-bold'
                            : 'bg-white dark:bg-stone-900 border-gold-200 dark:border-gold-800/60 hover:bg-gold-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200'
                    }`;
                    btn.innerHTML = `
                        <span class="text-xs truncate"><i class="fa-solid fa-file-pdf mr-2 ${activo ? 'text-white' : 'text-gold-600 dark:text-gold-400'}"></i>${escaparHtml(doc.titulo)}</span>
                        <span class="text-[10px] opacity-80 shrink-0">${doc.tamano}</span>
                    `;
                    lista.appendChild(btn);
                });
            }
        }

        function seleccionarHospital(clave) {
            hospitalActivo = clave;
            renderHospitales();
            renderSelectorTipo();
            cargarPrimerDocumentoDisponible();
        }

        function seleccionarTipo(claveTipo) {
            tipoActivo = claveTipo;
            renderSelectorTipo();
            cargarPrimerDocumentoDisponible();
        }

        function cargarPrimerDocumentoDisponible() {
            const datosTipo = CATALOGO[hospitalActivo].tipos[tipoActivo];
            mesActivo = null;
            urlActiva = null;

            for (const [num, nombreMes] of Object.entries(MESES)) {
                if (datosTipo.meses[num] && datosTipo.meses[num].length > 0) {
                    abrirDocumento(datosTipo.meses[num][0], num, nombreMes, false);
                    return;
                }
            }

            if (datosTipo.otros.length > 0) {
                abrirDocumento(datosTipo.otros[0], 'OTRO', datosTipo.otros[0].titulo, false);
                return;
            }

            renderMeses();
            limpiarVisor();
        }

        function abrirDocumento(doc, numMes, etiquetaMes, scrollEnMovil) {
            const hosp = CATALOGO[hospitalActivo];
            mesActivo = numMes;
            urlActiva = doc.url;
            renderMeses();

            const badge = document.getElementById('visor-badge');
            badge.textContent = tipoActivo;
            badge.classList.remove('hidden');

            document.getElementById('visor-titulo').textContent = `${hosp.nombre} — ${etiquetaMes}`;
            document.getElementById('visor-subtitulo').textContent = `${doc.archivo} (${doc.tamano})`;

            document.getElementById('btn-nueva-pestana').href = doc.url;
            document.getElementById('btn-descargar').href = doc.url;
            document.getElementById('btn-descargar').download = doc.archivo;
            document.getElementById('visor-acciones').style.display = 'flex';

            document.getElementById('estado-vacio').classList.add('hidden');
            const iframe = document.getElementById('iframe-pdf');
            iframe.src = doc.url + '#view=FitH';
            iframe.classList.remove('hidden');

            if (scrollEnMovil && window.innerWidth < 1024) {
                document.getElementById('panel-visor').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function limpiarVisor() {
            const hosp = CATALOGO[hospitalActivo];
            document.getElementById('visor-badge').classList.add('hidden');
            document.getElementById('visor-titulo').textContent = 'Sin documentos en esta sección';
            document.getElementById('visor-subtitulo').textContent = `Ruta revisada: ${CARPETA_BASE}/${hosp.carpeta}/${tipoActivo}`;
            document.getElementById('mensaje-vacio').textContent = `No se encontraron archivos PDF dentro de ${CARPETA_BASE}/${hosp.carpeta}/${tipoActivo}.`;
            document.getElementById('visor-acciones').style.display = 'none';
            document.getElementById('iframe-pdf').classList.add('hidden');
            document.getElementById('iframe-pdf').src = '';
            document.getElementById('estado-vacio').classList.remove('hidden');
        }

        function pantallaCompleta() {
            const visor = document.getElementById('panel-visor');
            if (!document.fullscreenElement) {
                visor.requestFullscreen?.();
            } else {
                document.exitFullscreen?.();
            }
        }

        // Inicialización
        actualizarBotonTema();
        seleccionarHospital(hospitalActivo);
    </script>
</body>
</html>