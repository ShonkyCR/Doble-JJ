<?php
/**
 * includes/PdfReporte.php
 * Generador PDF 1.4 vectorial, sin dependencias externas (ni GD ni librerías).
 * Diseñado para reportes financieros claros y modernos: paleta de marca,
 * tarjetas KPI, tablas con zebra y gráficas de barras dibujadas en vectores.
 * Las tipografías Helvetica/Helvetica-Bold con WinAnsiEncoding soportan
 * correctamente los acentos y caracteres españoles (á, é, í, ó, ú, ñ, ¡, ¿).
 */

declare(strict_types=1);

final class PdfReporte
{
    private const ANCHO = 595.28;   // A4 en puntos
    private const ALTO = 841.89;
    private const MARGEN = 42.0;
    private const PIE = 52.0;

    /** @var array<int, string> */
    private array $paginas = [];
    private string $actual = '';
    private float $y = 0.0;
    private string $negocio = '';
    private string $periodo = '';

    /** Paleta de marca en RGB normalizado (0..1). */
    private const MARINO = [0.106, 0.227, 0.361];     // #1B3A5C
    private const MARINO_OSCURO = [0.071, 0.157, 0.247];
    private const DORADO = [0.788, 0.635, 0.153];     // #C9A227
    private const TINTA = [0.110, 0.153, 0.200];      // #1C2733
    private const GRIS = [0.392, 0.439, 0.490];       // #64707D
    private const LINEA = [0.882, 0.902, 0.925];      // #E1E6EC
    private const PAPEL = [0.953, 0.961, 0.973];      // #F3F5F8
    private const BLANCO = [1.0, 1.0, 1.0];
    private const TEAL = [0.051, 0.580, 0.533];       // #0D9488
    private const CORAL = [0.882, 0.114, 0.282];      // #E11D48
    private const VERDE = [0.184, 0.490, 0.353];      // #2F7D5A
    private const VERDE_BG = [0.890, 0.945, 0.918];
    private const ROJO_BG = [0.984, 0.906, 0.894];

    public function __construct(string $negocio, string $periodo)
    {
        $this->negocio = $negocio;
        $this->periodo = $periodo;
        $this->nuevaPagina(true);
    }

    public function nuevaPagina(bool $cabeceraCompleta = false): void
    {
        if ($this->actual !== '') {
            $this->paginas[] = $this->actual;
        }
        $this->actual = '';
        $this->y = 0.0;
        if ($cabeceraCompleta) {
            $this->dibujarCabecera(true);
        } else {
            $this->dibujarCabecera(false);
        }
    }

    public function y(): float
    {
        return $this->y;
    }

    public function establecerY(float $y): void
    {
        $this->y = $y;
    }

    public function asegurarEspacio(float $alto): void
    {
        if ($this->y + $alto > self::ALTO - self::PIE) {
            $this->nuevaPagina(false);
        }
    }

    private function py(float $desdeArriba): float
    {
        return self::ALTO - $desdeArriba;
    }

    /** @param array{0:float,1:float,2:float} $c */
    private function color(array $c): string
    {
        return sprintf('%.4f %.4f %.4f', $c[0], $c[1], $c[2]);
    }

    /** @param array{0:float,1:float,2:float} $c */
    public function rect(float $x, float $yTop, float $w, float $h, array $c): void
    {
        $this->actual .= $this->color($c) . ' rg '
            . sprintf('%.2f %.2f %.2f %.2f re f', $x, $this->py($yTop + $h), $w, $h) . "\n";
    }

    /** @param array{0:float,1:float,2:float} $c */
    public function borde(float $x, float $yTop, float $w, float $h, array $c, float $grosor = 0.6): void
    {
        $this->actual .= $this->color($c) . ' RG ' . sprintf('%.2f w ', $grosor)
            . sprintf('%.2f %.2f %.2f %.2f re S', $x, $this->py($yTop + $h), $w, $h) . "\n";
    }

    /** @param array{0:float,1:float,2:float} $c */
    public function linea(float $x1, float $y1, float $x2, float $y2, array $c, float $grosor = 0.6): void
    {
        $this->actual .= $this->color($c) . ' RG ' . sprintf('%.2f w ', $grosor)
            . sprintf('%.2f %.2f m %.2f %.2f l S', $x1, $this->py($y1), $x2, $this->py($y2)) . "\n";
    }

    /**
     * Escribe texto posicionado desde el borde superior.
     * $alinea: 'L' | 'C' | 'R'. Si $maxAncho > 0 recorta con "..." para no desbordar.
     *
     * @param array{0:float,1:float,2:float} $c
     */
    public function texto(
        float $x,
        float $yTop,
        string $txt,
        float $size = 9.0,
        bool $bold = false,
        array $c = self::TINTA,
        string $alinea = 'L',
        float $maxAncho = 0.0
    ): void {
        $txt = self::aWinAnsi($txt);
        if ($maxAncho > 0 && $this->anchoTexto($txt, $size, $bold) > $maxAncho) {
            while ($txt !== '' && $this->anchoTexto($txt . '...', $size, $bold) > $maxAncho) {
                $txt = mb_substr($txt, 0, -1, 'WINDOWS-1252');
            }
            $txt = rtrim($txt) . '...';
        }
        $ancho = $this->anchoTexto($txt, $size, $bold);
        $xTexto = match ($alinea) {
            'C' => $x - $ancho / 2,
            'R' => $x - $ancho,
            default => $x,
        };
        $this->actual .= 'BT ' . $this->color($c) . ' rg '
            . ($bold ? '/F2 ' : '/F1 ') . sprintf('%.2f Tf ', $size)
            . sprintf('1 0 0 1 %.2f %.2f Tm (', $xTexto, $this->py($yTop + $size * 0.85))
            . self::escapar($txt) . ") Tj ET\n";
    }

    private function dibujarCabecera(bool $completa): void
    {
        $ancho = self::ANCHO;
        if ($completa) {
            $this->rect(0, 0, $ancho, 122, self::MARINO);
            $this->rect(0, 122, $ancho, 4, self::DORADO);
            $this->texto(self::MARGEN, 22, mb_strtoupper($this->negocio, 'UTF-8'), 9, true, self::DORADO);
            $this->texto(self::MARGEN, 42, 'REPORTE FINANCIERO', 22, true, self::BLANCO);
            $this->texto(self::MARGEN, 76, $this->periodo, 11, false, [0.85, 0.89, 0.94]);
            $this->texto($ancho - self::MARGEN, 76, 'GENERADO: ' . date('d/m/Y'), 8.5, false, [0.75, 0.81, 0.88], 'R');
            $this->y = 142;
        } else {
            $this->rect(0, 0, $ancho, 52, self::MARINO);
            $this->rect(0, 52, $ancho, 3, self::DORADO);
            $this->texto(self::MARGEN, 19, mb_strtoupper($this->negocio, 'UTF-8'), 8.5, true, self::DORADO);
            $this->texto($ancho - self::MARGEN, 19, 'REPORTE FINANCIERO · ' . $this->periodo, 8.5, false, self::BLANCO, 'R');
            $this->y = 70;
        }
    }

    public function tituloSeccion(string $titulo, ?string $nota = null): void
    {
        $this->asegurarEspacio($nota !== null ? 48 : 34);
        $this->rect(self::MARGEN, $this->y + 2, 3, 14, self::DORADO);
        $this->texto(self::MARGEN + 10, $this->y, $titulo, 12, true, self::MARINO);
        $this->y += 20;
        if ($nota !== null) {
            $this->texto(self::MARGEN, $this->y, $nota, 8, false, self::GRIS);
            $this->y += 14;
        }
        $this->linea(self::MARGEN, $this->y, self::ANCHO - self::MARGEN, $this->y, self::LINEA, 0.7);
        $this->y += 12;
    }

    /**
     * @param array<int, array{etiqueta: string, valor: string, color: array{0:float,1:float,2:float}}> $tarjetas
     */
    public function tarjetasKpi(array $tarjetas): void
    {
        $n = count($tarjetas);
        if ($n === 0) {
            return;
        }
        $this->asegurarEspacio(66);
        $gap = 10;
        $anchoTotal = self::ANCHO - 2 * self::MARGEN;
        $anchoTarjeta = ($anchoTotal - $gap * ($n - 1)) / $n;
        foreach ($tarjetas as $i => $t) {
            $x = self::MARGEN + $i * ($anchoTarjeta + $gap);
            $this->rect($x, $this->y, $anchoTarjeta, 56, self::PAPEL);
            $this->rect($x, $this->y, 3.5, 56, $t['color']);
            $this->texto($x + 11, $this->y + 11, mb_strtoupper($t['etiqueta'], 'UTF-8'), 7.2, true, self::GRIS, 'L', $anchoTarjeta - 16);
            $this->texto($x + 11, $this->y + 28, $t['valor'], 15, true, self::TINTA, 'L', $anchoTarjeta - 16);
        }
        $this->y += 68;
    }

    /**
     * Tabla con encabezado repetido en cada página y filas zebra.
     *
     * @param array<int, string> $cabeceras
     * @param array<int, array<int, string>> $filas
     * @param array<int, string> $alineaciones 'L' | 'R' | 'C'
     * @param array<int, float> $anchos
     * @param array<int, string>|null $totales
     */
    public function tabla(array $cabeceras, array $filas, array $alineaciones, array $anchos, ?array $totales = null): void
    {
        $altoFila = 19;
        $altoCab = 22;
        $totalAncho = array_sum($anchos);
        if ($totalAncho <= 0) {
            return;
        }

        $dibujarCabecera = function () use ($cabeceras, $alineaciones, $anchos, $altoCab): void {
            $this->rect(self::MARGEN, $this->y, array_sum($anchos), $altoCab, self::MARINO);
            $x = self::MARGEN;
            foreach ($cabeceras as $i => $cab) {
                $w = $anchos[$i] ?? 0;
                $pad = ($alineaciones[$i] ?? 'L') === 'R' ? 7 : 6;
                $xTexto = $alineaciones[$i] === 'R' ? $x + $w - $pad : ($alineaciones[$i] === 'C' ? $x + $w / 2 : $x + $pad);
                $this->texto($xTexto, $this->y + 6, mb_strtoupper($cab, 'UTF-8'), 7.4, true, self::BLANCO, $alineaciones[$i] ?? 'L', $w - 10);
                $x += $w;
            }
            $this->y += $altoCab;
        };

        $this->asegurarEspacio($altoCab + $altoFila);
        $dibujarCabecera();

        foreach ($filas as $idx => $fila) {
            if ($this->y + $altoFila > self::ALTO - self::PIE) {
                $this->nuevaPagina(false);
                $dibujarCabecera();
            }
            if ($idx % 2 === 1) {
                $this->rect(self::MARGEN, $this->y, $totalAncho, $altoFila, self::PAPEL);
            }
            $x = self::MARGEN;
            foreach ($fila as $i => $valor) {
                $w = $anchos[$i] ?? 0;
                $alinea = $alineaciones[$i] ?? 'L';
                $pad = $alinea === 'R' ? 7 : 6;
                $xTexto = $alinea === 'R' ? $x + $w - $pad : ($alinea === 'C' ? $x + $w / 2 : $x + $pad);
                $this->texto($xTexto, $this->y + 5.5, (string) $valor, 8.2, false, self::TINTA, $alinea, $w - 10);
                $x += $w;
            }
            $this->linea(self::MARGEN, $this->y + $altoFila, self::MARGEN + $totalAncho, $this->y + $altoFila, self::LINEA, 0.4);
            $this->y += $altoFila;
        }

        if ($totales !== null) {
            $this->asegurarEspacio($altoFila + 4);
            $this->rect(self::MARGEN, $this->y, $totalAncho, $altoFila + 2, [0.882, 0.933, 0.945]);
            $x = self::MARGEN;
            foreach ($totales as $i => $valor) {
                $w = $anchos[$i] ?? 0;
                $alinea = $alineaciones[$i] ?? 'L';
                $pad = $alinea === 'R' ? 7 : 6;
                $xTexto = $alinea === 'R' ? $x + $w - $pad : ($alinea === 'C' ? $x + $w / 2 : $x + $pad);
                $this->texto($xTexto, $this->y + 6, (string) $valor, 8.5, true, self::MARINO, $alinea, $w - 10);
                $x += $w;
            }
            $this->y += $altoFila + 6;
        } else {
            $this->y += 6;
        }
    }

    /** Gráfica de barras agrupadas (Ingresos vs Gastos) en vectores. */
    public function graficaBarras(array $serie, string $moneda): void
    {
        $alto = 132;
        $this->asegurarEspacio($alto + 34);
        $x0 = self::MARGEN + 34;
        $anchoGraf = self::ANCHO - 2 * self::MARGEN - 46;
        $baseY = $this->y + $alto - 18;
        $altoMax = $alto - 36;
        $max = 0.0;
        foreach ($serie as $f) {
            $max = max($max, $f['ingresos'], $f['gastos']);
        }
        if ($max <= 0.001) {
            $this->texto(self::MARGEN, $this->y + 4, 'Sin movimientos registrados en los últimos 6 meses.', 8.5, false, self::GRIS);
            $this->y += 26;
            return;
        }
        // Escala "redonda" hacia arriba
        $potencia = pow(10, floor(log10($max)));
        $maxEje = ceil($max / $potencia) * $potencia;
        if ($maxEje <= 0) {
            $maxEje = 1;
        }

        $this->linea($x0, $this->y + 8, $x0, $baseY, self::LINEA, 0.8);
        $this->linea($x0, $baseY, $x0 + $anchoGraf, $baseY, self::LINEA, 0.8);

        // Líneas de guía (25%, 50%, 75%, 100%)
        for ($k = 1; $k <= 4; $k++) {
            $gy = $baseY - ($altoMax * $k / 4);
            $this->linea($x0, $gy, $x0 + $anchoGraf, $gy, self::LINEA, 0.4);
            $this->texto($x0 - 5, $gy - 3, $moneda . number_format(round($maxEje * $k / 4), 0), 6.5, false, self::GRIS, 'R');
        }

        $n = max(1, count($serie));
        $paso = $anchoGraf / $n;
        $anchoBarra = min(22, $paso * 0.28);
        foreach ($serie as $i => $f) {
            $centro = $x0 + $paso * ($i + 0.5);
            $hIng = ($f['ingresos'] / $maxEje) * $altoMax;
            $hGas = ($f['gastos'] / $maxEje) * $altoMax;
            $this->rect($centro - $anchoBarra - 2, $baseY - $hIng, $anchoBarra, $hIng, self::TEAL);
            $this->rect($centro + 2, $baseY - $hGas, $anchoBarra, $hGas, self::CORAL);
            $this->texto($centro, $baseY + 4, $f['etiqueta'], 7.6, false, self::GRIS, 'C', $paso - 4);
        }

        // Leyenda
        $ly = $this->y + $alto - 4;
        $this->rect(self::ANCHO - self::MARGEN - 128, $ly + 1, 8, 8, self::TEAL);
        $this->texto(self::ANCHO - self::MARGEN - 116, $ly, 'Ingresos', 7.5, false, self::GRIS);
        $this->rect(self::ANCHO - self::MARGEN - 58, $ly + 1, 8, 8, self::CORAL);
        $this->texto(self::ANCHO - self::MARGEN - 46, $ly, 'Gastos', 7.5, false, self::GRIS);

        $this->y += $alto + 10;
    }

    /**
     * Dibuja una tabla compacta de categorías en una columna concreta, sin mover
     * el cursor principal (permite colocar dos tablas una al lado de la otra).
     * Devuelve la coordenada Y inferior ocupada por la columna.
     *
     * @param array<int, array{categoria: string, total: float, porcentaje: float}> $categorias
     */
    public function tablaCategoriasEnColumna(
        string $titulo,
        array $categorias,
        callable $fmt,
        callable $pct,
        float $x,
        float $yInicio,
        float $ancho
    ): float {
        $y = $yInicio;
        $this->rect($x, $y + 2, 3, 12, self::DORADO);
        $this->texto($x + 8, $y, $titulo, 9, true, self::MARINO, 'L', $ancho - 10);
        $y += 20;

        $anchoCat = $ancho * 0.52;
        $anchoTot = $ancho * 0.28;
        $anchoPor = $ancho - $anchoCat - $anchoTot;

        $this->rect($x, $y, $ancho, 20, self::MARINO);
        $this->texto($x + 6, $y + 6, 'CATEGORÍA', 7, true, self::BLANCO, 'L', $anchoCat - 10);
        $this->texto($x + $anchoCat + $anchoTot - 6, $y + 6, 'TOTAL', 7, true, self::BLANCO, 'R', $anchoTot - 10);
        $this->texto($x + $ancho - 6, $y + 6, '%', 7, true, self::BLANCO, 'R', $anchoPor - 10);
        $y += 20;

        $suma = 0.0;
        foreach ($categorias as $i => $cat) {
            $suma += $cat['total'];
            if ($i % 2 === 1) {
                $this->rect($x, $y, $ancho, 18, self::PAPEL);
            }
            $this->texto($x + 6, $y + 5, $cat['categoria'], 8, false, self::TINTA, 'L', $anchoCat - 10);
            $this->texto($x + $anchoCat + $anchoTot - 6, $y + 5, $fmt($cat['total']), 8, false, self::TINTA, 'R', $anchoTot - 10);
            $this->texto($x + $ancho - 6, $y + 5, $pct($cat['porcentaje']), 8, false, self::GRIS, 'R', $anchoPor - 10);
            $this->linea($x, $y + 18, $x + $ancho, $y + 18, self::LINEA, 0.4);
            $y += 18;
        }
        if (!$categorias) {
            $this->texto($x + 6, $y + 5, 'Sin movimientos', 8, false, self::GRIS);
            $y += 18;
        } else {
            $this->rect($x, $y, $ancho, 19, [0.882, 0.933, 0.945]);
            $this->texto($x + 6, $y + 5.5, 'Total', 8.2, true, self::MARINO, 'L', $anchoCat - 10);
            $this->texto($x + $anchoCat + $anchoTot - 6, $y + 5.5, $fmt($suma), 8.2, true, self::MARINO, 'R', $anchoTot - 10);
            $this->texto($x + $ancho - 6, $y + 5.5, '100,0%', 8.2, true, self::MARINO, 'R', $anchoPor - 10);
            $y += 19;
        }
        return $y;
    }

    public function nota(string $txt): void
    {
        $this->asegurarEspacio(18);
        $this->texto(self::MARGEN, $this->y, $txt, 7.8, false, self::GRIS);
        $this->y += 15;
    }

    /** Serializa el PDF completo con sus pies de página y todos los objetos. */
    public function salida(): string
    {
        $this->paginas[] = $this->actual;
        $numPaginas = count($this->paginas);

        // Pie de página en cada hoja (ya se conoce el total de páginas)
        foreach ($this->paginas as $i => &$contenido) {
            $num = $i + 1;
            $contenido .= $this->color(self::LINEA) . ' RG 0.6 w '
                . sprintf('%.2f %.2f m %.2f %.2f l S', self::MARGEN, $this->py(self::ALTO - 36), self::ANCHO - self::MARGEN, $this->py(self::ALTO - 36)) . "\n";
            $yPie = $this->py(self::ALTO - 29 + 6.8);
            $contenido .= 'BT ' . $this->color(self::GRIS) . ' rg /F1 7.5 Tf '
                . sprintf('1 0 0 1 %.2f %.2f Tm (', self::MARGEN, $yPie)
                . self::escapar(self::aWinAnsi($this->negocio . '  |  ' . $this->periodo)) . ") Tj ET\n";
            $pieDer = 'Página ' . $num . ' de ' . $numPaginas;
            $anchoPie = $this->anchoTexto($pieDer, 7.5, false);
            $contenido .= 'BT ' . $this->color(self::GRIS) . ' rg /F1 7.5 Tf '
                . sprintf('1 0 0 1 %.2f %.2f Tm (', self::ANCHO - self::MARGEN - $anchoPie, $yPie)
                . self::escapar(self::aWinAnsi($pieDer)) . ") Tj ET\n";
        }
        unset($contenido);

        $objetos = [];
        $objetos[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];
        for ($i = 0; $i < $numPaginas; $i++) {
            $kids[] = (5 + 2 * $i) . ' 0 R';
        }
        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $numPaginas . ' >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        for ($i = 0; $i < $numPaginas; $i++) {
            $numPag = 5 + 2 * $i;
            $numCont = 6 + 2 * $i;
            $objetos[$numPag] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::ANCHO . ' ' . self::ALTO . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $numCont . ' 0 R >>';
            $stream = $this->paginas[$i];
            $objetos[$numCont] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        ksort($objetos);
        foreach ($objetos as $num => $cuerpo) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $cuerpo . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $total = count($objetos);
        $pdf .= "xref\n0 " . ($total + 1) . "\n0000000000 65535 f \n";
        for ($num = 1; $num <= $total; $num++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size " . ($total + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF\n";
        return $pdf;
    }

    /** Convierte UTF-8 a WinAnsi (Windows-1252), conservando acentos españoles y ñ. */
    private static function aWinAnsi(string $s): string
    {
        $convertido = @iconv('UTF-8', 'WINDOWS-1252//TRANSLIT//IGNORE', $s);
        if ($convertido === false) {
            $convertido = @iconv('UTF-8', 'WINDOWS-1252//IGNORE', $s) ?: '?';
        }
        // Algunos símbolos (p. ej. guion largo, check) no existen en WinAnsi: los dejamos legibles.
        $convertido = str_replace(["\x93", "\x94", "\x96", "\x97"], ['"', '"', '-', '-'], $convertido);
        return preg_replace('/[\x00-\x1F\x7F]/', ' ', $convertido) ?? '';
    }

    private static function escapar(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    /** Ancho aproximado en puntos usando las métricas de Helvetica ( AFM ). */
    private function anchoTexto(string $s, float $size, bool $bold): float
    {
        $unidades = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($s[$i]);
            $unidades += self::anchosHelvetica($ord, $bold);
        }
        return ($unidades / 1000) * $size;
    }

    private static function anchosHelvetica(int $ord, bool $bold): int
    {
        // Dígitos y símbolos comunes son idénticos en Helvetica regular y bold.
        if ($ord >= 48 && $ord <= 57) {
            return 556;
        }
        $reg = [
            32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
            40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
            58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556, 64 => 1015,
            65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722,
            73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778, 80 => 667,
            81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667,
            89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556, 96 => 333,
            97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
            104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556,
            111 => 556, 112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556,
            118 => 500, 119 => 722, 120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260,
            125 => 334, 126 => 584,
        ];
        if ($bold && $ord >= 65 && $ord <= 90) {
            $boldMay = [
                65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722,
                73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778, 80 => 667,
                81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667,
                89 => 667, 90 => 611,
            ];
            return $boldMay[$ord] ?? 667;
        }
        // Acentos y ñ en Windows-1252: se aproximan por su letra base.
        $base = $ord;
        if ($ord >= 192 && $ord <= 198) { $base = 65; }
        elseif ($ord === 199) { $base = 67; }
        elseif ($ord >= 200 && $ord <= 203) { $base = 69; }
        elseif ($ord >= 204 && $ord <= 207) { $base = 73; }
        elseif ($ord === 209) { $base = 78; }
        elseif ($ord >= 210 && $ord <= 214) { $base = 79; }
        elseif ($ord >= 217 && $ord <= 220) { $base = 85; }
        elseif ($ord >= 224 && $ord <= 230) { $base = 97; }
        elseif ($ord === 231) { $base = 99; }
        elseif ($ord >= 232 && $ord <= 235) { $base = 101; }
        elseif ($ord >= 236 && $ord <= 239) { $base = 105; }
        elseif ($ord === 241) { $base = 110; }
        elseif ($ord >= 242 && $ord <= 246) { $base = 111; }
        elseif ($ord >= 249 && $ord <= 252) { $base = 117; }
        elseif ($ord === 161 || $ord === 191) { $base = 33; }
        elseif ($ord === 183) { return 278; }
        return $reg[$base] ?? 556;
    }
}

/** Construye el PDF del reporte a partir del array de datos. */
function construirPdfReporte(array $d): string
{
    $moneda = (string) $d['moneda'];
    $filtro = $d['cliente'] !== null ? 'Proyecto: ' . $d['cliente'] : 'Todos los proyectos activos';
    $periodo = $d['nombre_mes'] . '  |  ' . $filtro;

    $pdf = new PdfReporte($d['negocio'], $periodo);
    $fmt = static fn(float $v): string => formatearMontoExportacion($v, $moneda);
    $pct = static fn(float $v): string => formatearPorcentajeExportacion($v);

    $actual = $d['comparativo']['actual'];
    $anterior = $d['comparativo']['anterior'];
    $variacion = $d['variacion'];

    // 1. Resumen ejecutivo
    $pdf->tituloSeccion('Resumen ejecutivo', $d['nombre_mes'] . '  ·  ' . $filtro . '  ·  Montos en ' . $moneda . ' USD');
    $pdf->tarjetasKpi([
        ['etiqueta' => 'Ingresos', 'valor' => $fmt($actual['ingresos']), 'color' => PdfReporteColor::TEAL],
        ['etiqueta' => 'Gastos', 'valor' => $fmt($actual['gastos']), 'color' => PdfReporteColor::CORAL],
        ['etiqueta' => 'Utilidad', 'valor' => $fmt($actual['utilidad']), 'color' => PdfReporteColor::MARINO],
        ['etiqueta' => 'Variación mensual', 'valor' => ($variacion >= 0 ? '+' : '') . $fmt($variacion), 'color' => $variacion >= 0 ? PdfReporteColor::VERDE : PdfReporteColor::CORAL],
    ]);
    $pdf->nota('Utilidad del mes anterior: ' . $fmt($anterior['utilidad'])
        . '   |   Margen del mes: ' . $pct($actual['margen'])
        . '   |   Generado: ' . $d['generado']);
    $pdf->establecerY($pdf->y() + 8);

    // 2. Evolución de los últimos 6 meses
    $pdf->tituloSeccion('Evolución de los últimos 6 meses');
    $pdf->graficaBarras($d['serie'], $moneda);
    $filasSerie = [];
    $totIng = 0.0;
    $totGas = 0.0;
    foreach ($d['serie'] as $f) {
        $totIng += $f['ingresos'];
        $totGas += $f['gastos'];
        $filasSerie[] = [$f['etiqueta'], $fmt($f['ingresos']), $fmt($f['gastos']), $fmt($f['utilidad']), $pct($f['margen'])];
    }
    $utilSerie = $totIng - $totGas;
    $pdf->tabla(
        ['Mes', 'Ingresos', 'Gastos', 'Utilidad', 'Margen'],
        $filasSerie,
        ['L', 'R', 'R', 'R', 'R'],
        [110, 105, 105, 105, 86.28],
        ['Total 6 meses', $fmt($totIng), $fmt($totGas), $fmt($utilSerie), $pct($totIng > 0 ? ($utilSerie / $totIng) * 100 : 0.0)]
    );
    $pdf->establecerY($pdf->y() + 8);

    // 3. Por cliente / proyecto
    $pdf->tituloSeccion(
        'Ingresos y gastos por cliente / proyecto',
        'Cada cliente representa un proyecto u obra; incluye facturas pagadas y gastos asignados.'
    );
    if ($d['por_cliente']) {
        $filasCliente = [];
        $ingCli = 0.0;
        $gasCli = 0.0;
        foreach ($d['por_cliente'] as $f) {
            $ingCli += $f['ingresos'];
            $gasCli += $f['gastos'];
            $filasCliente[] = [
                $f['cliente'] . ($f['cliente_id'] === null ? ' (sin ficha)' : ''),
                $fmt($f['ingresos']),
                $fmt($f['gastos']),
                $fmt($f['utilidad']),
                $pct($f['ingresos'] > 0 ? ($f['utilidad'] / $f['ingresos']) * 100 : 0.0),
            ];
        }
        $utilCli = $ingCli - $gasCli;
        $pdf->tabla(
            ['Cliente / proyecto', 'Ingresos', 'Gastos', 'Utilidad', 'Margen'],
            $filasCliente,
            ['L', 'R', 'R', 'R', 'R'],
            [200, 83, 83, 83, 62.28],
            ['Total general', $fmt($ingCli), $fmt($gasCli), $fmt($utilCli), $pct($ingCli > 0 ? ($utilCli / $ingCli) * 100 : 0.0)]
        );
    } else {
        $pdf->nota('No hay movimientos por cliente en ' . $d['nombre_mes'] . '.');
    }
    $pdf->establecerY($pdf->y() + 8);

    // 4. Categorías del mes (dos tablas en columnas)
    $colAncho = (595.28 - 2 * 42 - 14) / 2;
    $maxFilas = max(count($d['categorias_gastos']), count($d['categorias_ingresos']));
    $altoBloque = 28 + 20 + ($maxFilas + 1) * 18 + 10;
    $pdf->asegurarEspacio($altoBloque + 40);
    $pdf->tituloSeccion('Categorías del mes', $d['nombre_mes']);
    $pdf->asegurarEspacio($altoBloque);
    $yInicio = $pdf->y();
    $yGastos = $pdf->tablaCategoriasEnColumna('Gastos por categoría', $d['categorias_gastos'], $fmt, $pct, 42, $yInicio, $colAncho);
    $yIngresos = $pdf->tablaCategoriasEnColumna('Ingresos por categoría', $d['categorias_ingresos'], $fmt, $pct, 42 + $colAncho + 14, $yInicio, $colAncho);
    $pdf->establecerY(max($yGastos, $yIngresos) + 8);

    // 5. Nómina
    $p = $d['planilla'];
    if ($p['hay']) {
        $pdf->tituloSeccion('Pagos de nómina', 'Los salarios se registran como gastos generales de Nómina (sin cliente asignado).');
        $pdf->tarjetasKpi([
            ['etiqueta' => 'Planilla actual', 'valor' => $fmt($p['actual']), 'color' => PdfReporteColor::CORAL],
            ['etiqueta' => 'Proyección mensual', 'valor' => $fmt($p['proyeccion']), 'color' => PdfReporteColor::DORADO],
            ['etiqueta' => 'Pagos registrados', 'valor' => (string) $p['pagos'], 'color' => PdfReporteColor::MARINO],
        ]);
        if ($p['semanas']) {
            $filasSem = [];
            foreach ($p['semanas'] as $s) {
                $filasSem[] = [$s['nombre'], (string) $s['pagos'], $fmt($s['total'])];
            }
            $pdf->tabla(
                ['Semana', 'Pagos', 'Total'],
                $filasSem,
                ['L', 'C', 'R'],
                [200, 130, 181.28],
                ['Total', (string) $p['pagos'], $fmt(array_sum(array_column($p['semanas'], 'total')))]
            );
        }
        $pdf->tituloSeccion('Desglose individual por colaborador');
        $filasDet = [];
        foreach ($p['filas'] as $f) {
            $filasDet[] = [
                'Semana #' . $f['semana'],
                $f['fecha'],
                $f['colaborador'],
                $f['frecuencia'],
                $f['detalle'],
                $fmt($f['monto']),
            ];
        }
        $pdf->tabla(
            ['Semana', 'Fecha', 'Colaborador', 'Frecuencia', 'Detalle', 'Monto'],
            $filasDet,
            ['L', 'L', 'L', 'L', 'L', 'R'],
            [58, 62, 108, 70, 155, 58.28]
        );
    }

    $pdf->nota('Reporte generado automáticamente desde el Panel Financiero de ' . $d['negocio'] . '.');
    return $pdf->salida();
}

/** Paleta de colores expuesta para tarjetas KPI. */
final class PdfReporteColor
{
    public const TEAL = [0.051, 0.580, 0.533];
    public const CORAL = [0.882, 0.114, 0.282];
    public const MARINO = [0.106, 0.227, 0.361];
    public const DORADO = [0.788, 0.635, 0.153];
    public const VERDE = [0.184, 0.490, 0.353];
}
