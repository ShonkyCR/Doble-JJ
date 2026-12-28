<?php
/**
 * includes/reportes_excel.php
 * Generador de archivos .xlsx (Excel 2007+) sin dependencias externas.
 * Escribe un paquete OOXML válido usando ZipArchive (disponible en XAMPP y DreamHost).
 *
 * Hojas: Resumen, Por cliente, Nómina.
 * Requiere includes/reportes_datos.php (para formatearMontoExportacion).
 */

declare(strict_types=1);

/** Estilos del libro (índices de cellXfs en styles.xml). */
final class XlsxEstilos
{
    public const TEXTO = 0;
    public const TEXTO_ALTERNO = 1;
    public const TITULO = 2;
    public const SUBTITULO = 3;
    public const SECCION = 4;
    public const CABECERA = 5;
    public const MONEDA = 6;
    public const MONEDA_ALTERNA = 7;
    public const TOTAL_TEXTO = 8;
    public const TOTAL_MONEDA = 9;
    public const NOTA = 10;
    public const KPI_ETIQUETA = 11;
    public const KPI_VALOR = 12;
    public const PORCENTAJE = 13;
    public const PORCENTAJE_ALTERNO = 14;
    public const CENTRADO = 15;
    public const MONEDA_POSITIVA = 16;
    public const MONEDA_NEGATIVA = 17;
}

/** Representa una hoja de cálculo y serializa su XML. */
final class XlsxHoja
{
    /** @var array<int, array<int, array{r: string, s: int, xml: string}>> */
    private array $filas = [];
    /** @var array<int, float> */
    private array $anchos = [];
    /** @var array<int, string> */
    private array $fusiones = [];
    private ?string $congelar = null;
    private ?string $autofiltro = null;
    private int $cursor = 1;

    public function filaActual(): int
    {
        return $this->cursor;
    }

    public function avanzar(int $n = 1): void
    {
        $this->cursor += $n;
    }

    /** Escribe una celda en la fila actual. $valor puede ser string, int o float. */
    public function celda(int $col, string|int|float $valor, int $estilo = XlsxEstilos::TEXTO): void
    {
        $ref = self::letraColumna($col) . $this->cursor;
        if (is_int($valor) || is_float($valor)) {
            $xml = '<c r="' . $ref . '" s="' . $estilo . '"><v>' . rtrim(rtrim(number_format((float) $valor, 4, '.', ''), '0'), '.') . '</v></c>';
        } else {
            $xml = '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">'
                . self::xml($valor) . '</t></is></c>';
        }
        $this->filas[$this->cursor][$col] = ['r' => $ref, 's' => $estilo, 'xml' => $xml];
    }

    /**
     * Escribe una fila completa. Cada entrada puede ser [valor, estilo] o un escalar.
     * @param array<int, mixed> $celdas
     */
    public function fila(array $celdas, ?int $estiloPorDefecto = null): void
    {
        foreach (array_values($celdas) as $i => $entrada) {
            if (is_array($entrada)) {
                $valor = $entrada[0];
                $estilo = (int) ($entrada[1] ?? $estiloPorDefecto ?? XlsxEstilos::TEXTO);
            } else {
                $valor = $entrada;
                $estilo = $estiloPorDefecto ?? XlsxEstilos::TEXTO;
            }
            $this->celda($i + 1, $valor, $estilo);
        }
        $this->cursor++;
    }

    /** @param array<int, float> $anchos */
    public function anchos(array $anchos): void
    {
        $this->anchos = $anchos;
    }

    public function fusionar(int $colInicio, int $colFin): void
    {
        $this->fusiones[] = self::letraColumna($colInicio) . $this->cursor . ':' . self::letraColumna($colFin) . $this->cursor;
    }

    public function congelar(string $celda): void
    {
        $this->congelar = $celda;
    }

    public function autofiltro(string $rango): void
    {
        $this->autofiltro = $rango;
    }

    public function aXml(): string
    {
        $cols = '';
        if ($this->anchos) {
            $cols = '<cols>';
            foreach ($this->anchos as $idx => $ancho) {
                $n = $idx + 1;
                $cols .= '<col min="' . $n . '" max="' . $n . '" width="' . number_format($ancho, 2, '.', '') . '" customWidth="1"/>';
            }
            $cols .= '</cols>';
        }

        $sheetData = '';
        ksort($this->filas);
        foreach ($this->filas as $num => $celdas) {
            ksort($celdas);
            $sheetData .= '<row r="' . $num . '">';
            foreach ($celdas as $c) {
                $sheetData .= $c['xml'];
            }
            $sheetData .= '</row>';
        }

        $vistas = '<sheetViews><sheetView workbookViewId="0" showGridLines="0">';
        if ($this->congelar !== null) {
            [$col, $row] = self::separarRef($this->congelar);
            $vistas .= '<pane xSplit="' . $col . '" ySplit="' . $row . '" topLeftCell="' . $this->congelar
                . '" activePane="bottomRight" state="frozen"/>';
        }
        $vistas .= '</sheetView></sheetViews>';

        $fusionesXml = '';
        if ($this->fusiones) {
            $fusionesXml = '<mergeCells count="' . count($this->fusiones) . '">';
            foreach ($this->fusiones as $r) {
                $fusionesXml .= '<mergeCell ref="' . $r . '"/>';
            }
            $fusionesXml .= '</mergeCells>';
        }

        $filtroXml = $this->autofiltro !== null ? '<autoFilter ref="' . $this->autofiltro . '"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $vistas
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . $cols
            . $sheetData
            . $fusionesXml
            . $filtroXml
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '</worksheet>';
    }

    public static function xml(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function letraColumna(int $col): string
    {
        $letra = '';
        while ($col > 0) {
            $resto = ($col - 1) % 26;
            $letra = chr(65 + $resto) . $letra;
            $col = intdiv($col - 1, 26);
        }
        return $letra;
    }

    private static function separarRef(string $ref): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
        $col = 0;
        for ($i = 0; $i < strlen($m[1] ?? 'A'); $i++) {
            $col = $col * 26 + (ord($m[1][$i]) - 64);
        }
        return [$col, (int) ($m[2] ?? 1)];
    }
}

/** Construye el archivo .xlsx completo a partir del array de datos del reporte. */
function construirExcelReporte(array $datos): string
{
    $moneda = (string) $datos['moneda'];
    $hojaResumen = construirHojaResumenExcel($datos, $moneda);
    $hojaClientes = construirHojaClientesExcel($datos, $moneda);
    $hojaNomina = construirHojaNominaExcel($datos, $moneda);

    $tmp = tempnam(sys_get_temp_dir(), 'dj_xlsx_');
    if ($tmp === false) {
        throw new RuntimeException('No se pudo crear el archivo temporal para Excel.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tmp);
        throw new RuntimeException('No se pudo empaquetar el archivo Excel.');
    }

    $zip->addFromString('[Content_Types].xml', xmlContenidosExcel(3));
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>');
    $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
        . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
        . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . XlsxHoja::xml('Reporte financiero · ' . $datos['nombre_mes']) . '</dc:title>'
        . '<dc:creator>' . XlsxHoja::xml($datos['negocio']) . '</dc:creator>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
        . '</cp:coreProperties>');
    $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
        . '<Application>DoubleJ Panel Financiero</Application></Properties>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>'
        . '<sheet name="Resumen" sheetId="1" r:id="rId1"/>'
        . '<sheet name="Por cliente" sheetId="2" r:id="rId2"/>'
        . '<sheet name="Nómina" sheetId="3" r:id="rId3"/>'
        . '</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>'
        . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/styles.xml', xmlEstilosExcel($moneda));
    $zip->addFromString('xl/worksheets/sheet1.xml', $hojaResumen->aXml());
    $zip->addFromString('xl/worksheets/sheet2.xml', $hojaClientes->aXml());
    $zip->addFromString('xl/worksheets/sheet3.xml', $hojaNomina->aXml());
    $zip->close();

    $contenido = file_get_contents($tmp);
    @unlink($tmp);
    if ($contenido === false) {
        throw new RuntimeException('No se pudo leer el archivo Excel generado.');
    }
    return $contenido;
}

function xmlContenidosExcel(int $hojas): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
    for ($i = 1; $i <= $hojas; $i++) {
        $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    return $xml . '</Types>';
}

function xmlEstilosExcel(string $moneda): string
{
    $formatoMoneda = '"' . $moneda . '"#,##0.00;("' . $moneda . '"#,##0.00)';
    $f = XlsxHoja::xml($formatoMoneda);
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="2">'
        . '<numFmt numFmtId="164" formatCode="' . $f . '"/>'
        . '<numFmt numFmtId="165" formatCode="0.0&quot;%&quot;"/>'
        . '</numFmts>'
        . '<fonts count="8">'
        . '<font><sz val="11"/><color rgb="FF1C2733"/><name val="Calibri"/></font>'                              // 0 normal
        . '<font><b/><sz val="15"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'                          // 1 título
        . '<font><sz val="10"/><color rgb="FFD9E4F0"/><name val="Calibri"/></font>'                              // 2 subtítulo
        . '<font><b/><sz val="11"/><color rgb="FF1B3A5C"/><name val="Calibri"/></font>'                         // 3 sección
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'                          // 4 cabecera
        . '<font><b/><sz val="11"/><color rgb="FF1C2733"/><name val="Calibri"/></font>'                         // 5 total
        . '<font><i/><sz val="9"/><color rgb="FF64707D"/><name val="Calibri"/></font>'                           // 6 nota
        . '<font><b/><sz val="18"/><color rgb="FF1B3A5C"/><name val="Calibri"/></font>'                         // 7 KPI
        . '</fonts>'
        . '<fills count="8">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B3A5C"/><bgColor indexed="64"/></patternFill></fill>' // 2 marino
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3F5F8"/><bgColor indexed="64"/></patternFill></fill>' // 3 papel
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFC9A227"/><bgColor indexed="64"/></patternFill></fill>' // 4 dorado
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE1EEF1"/><bgColor indexed="64"/></patternFill></fill>' // 5 total
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE3F1EA"/><bgColor indexed="64"/></patternFill></fill>' // 6 verde
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFBE7E4"/><bgColor indexed="64"/></patternFill></fill>' // 7 rojo
        . '</fills>'
        . '<borders count="3">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFE1E6EC"/></bottom><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFE1E6EC"/></left><right style="thin"><color rgb="FFE1E6EC"/></right>'
        . '<top style="thin"><color rgb="FFE1E6EC"/></top><bottom style="thin"><color rgb="FFE1E6EC"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="18">'
        // 0 TEXTO
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 1 TEXTO_ALTERNO
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 2 TITULO
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 3 SUBTITULO
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 4 SECCION
        . '<xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 5 CABECERA
        . '<xf numFmtId="0" fontId="4" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="left"/></xf>'
        // 6 MONEDA
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 7 MONEDA_ALTERNA
        . '<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 8 TOTAL_TEXTO
        . '<xf numFmtId="0" fontId="5" fillId="5" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 9 TOTAL_MONEDA
        . '<xf numFmtId="164" fontId="5" fillId="5" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 10 NOTA
        . '<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 11 KPI_ETIQUETA
        . '<xf numFmtId="0" fontId="6" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        // 12 KPI_VALOR
        . '<xf numFmtId="164" fontId="7" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 13 PORCENTAJE
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 14 PORCENTAJE_ALTERNO
        . '<xf numFmtId="165" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 15 CENTRADO
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" horizontal="center"/></xf>'
        // 16 MONEDA_POSITIVA
        . '<xf numFmtId="164" fontId="5" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        // 17 MONEDA_NEGATIVA
        . '<xf numFmtId="164" fontId="5" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function construirHojaResumenExcel(array $d, string $moneda): XlsxHoja
{
    $h = new XlsxHoja();
    $h->anchos([30, 18, 18, 18, 16, 16]);

    $h->fila([[$d['negocio'], XlsxEstilos::TITULO]]);
    $h->fusionar(1, 6);
    $h->fila([['REPORTE FINANCIERO · ' . mb_strtoupper($d['nombre_mes'], 'UTF-8'), XlsxEstilos::SUBTITULO]]);
    $h->fusionar(1, 6);
    $h->fila([['Filtro: ' . ($d['cliente'] !== null ? 'Proyecto / cliente: ' . $d['cliente'] : 'Todos los proyectos activos')
        . '   ·   Generado: ' . $d['generado'], XlsxEstilos::NOTA]]);
    $h->fusionar(1, 6);
    $h->avanzar();

    // KPIs principales
    $h->fila([['Resumen del mes', XlsxEstilos::SECCION]]);
    $h->fusionar(1, 6);
    $actual = $d['comparativo']['actual'];
    $anterior = $d['comparativo']['anterior'];
    $kpis = [
        ['Ingresos', $actual['ingresos']],
        ['Gastos', $actual['gastos']],
        ['Utilidad', $actual['utilidad']],
        ['Mes anterior', $anterior['utilidad']],
        ['Variación', $d['variacion']],
        ['Margen', $actual['margen']],
    ];
    $etiquetas = [];
    $valores = [];
    foreach ($kpis as [$etiqueta, $valor]) {
        $etiquetas[] = [$etiqueta, XlsxEstilos::KPI_ETIQUETA];
        $esPorcentaje = $etiqueta === 'Margen';
        $estiloValor = $esPorcentaje
            ? XlsxEstilos::PORCENTAJE
            : ($etiqueta === 'Variación'
                ? ($valor >= 0 ? XlsxEstilos::MONEDA_POSITIVA : XlsxEstilos::MONEDA_NEGATIVA)
                : XlsxEstilos::KPI_VALOR);
        $valores[] = [$esPorcentaje ? round($valor, 1) : round($valor, 2), $estiloValor];
    }
    $h->fila($etiquetas);
    $h->fila($valores);
    $h->avanzar();

    // Serie de 6 meses
    $h->fila([['Evolución · últimos 6 meses', XlsxEstilos::SECCION]]);
    $h->fusionar(1, 5);
    $inicioSerie = $h->filaActual() + 1;
    $h->fila([['Mes', 'Ingresos', 'Gastos', 'Utilidad', 'Margen']], XlsxEstilos::CABECERA);
    foreach ($d['serie'] as $i => $f) {
        $alt = $i % 2 === 1;
        $h->fila([
            [$f['etiqueta'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [round($f['ingresos'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($f['gastos'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($f['utilidad'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($f['margen'], 1), $alt ? XlsxEstilos::PORCENTAJE_ALTERNO : XlsxEstilos::PORCENTAJE],
        ]);
    }
    $h->autofiltro('A' . $inicioSerie . ':E' . ($h->filaActual() - 1));
    $h->avanzar();

    // Categorías de gastos e ingresos (dos bloques claramente separados)
    foreach ([
        ['Gastos por categoría · ' . $d['nombre_mes'], $d['categorias_gastos']],
        ['Ingresos por categoría · ' . $d['nombre_mes'], $d['categorias_ingresos']],
    ] as [$titulo, $categorias]) {
        $h->fila([[$titulo, XlsxEstilos::SECCION]]);
        $h->fusionar(1, 3);
        $h->fila([['Categoría', 'Total', 'Participación']], XlsxEstilos::CABECERA);
        $suma = 0.0;
        foreach ($categorias as $i => $cat) {
            $suma += $cat['total'];
            $alt = $i % 2 === 1;
            $h->fila([
                [$cat['categoria'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
                [round($cat['total'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
                [round($cat['porcentaje'], 1), $alt ? XlsxEstilos::PORCENTAJE_ALTERNO : XlsxEstilos::PORCENTAJE],
            ]);
        }
        if ($categorias) {
            $h->fila([['Total', XlsxEstilos::TOTAL_TEXTO], [round($suma, 2), XlsxEstilos::TOTAL_MONEDA], [100.0, XlsxEstilos::PORCENTAJE]]);
        } else {
            $h->fila([['Sin movimientos en este mes', XlsxEstilos::NOTA]]);
        }
        $h->avanzar();
    }

    $h->fila([['Montos en ' . $moneda . ' USD. Los valores son numéricos y pueden editarse o sumarse directamente en Excel.', XlsxEstilos::NOTA]]);
    $h->fusionar(1, 6);
    return $h;
}

function construirHojaClientesExcel(array $d, string $moneda): XlsxHoja
{
    $h = new XlsxHoja();
    $h->anchos([36, 20, 20, 20, 16]);
    $h->fila([[$d['negocio'], XlsxEstilos::TITULO]]);
    $h->fusionar(1, 5);
    $h->fila([['INGRESOS Y GASTOS POR CLIENTE / PROYECTO · ' . mb_strtoupper($d['nombre_mes'], 'UTF-8'), XlsxEstilos::SUBTITULO]]);
    $h->fusionar(1, 5);
    $h->fila([[$d['cliente'] !== null ? 'Cliente filtrado: ' . $d['cliente'] : 'Todos los proyectos activos', XlsxEstilos::NOTA]]);
    $h->fusionar(1, 5);
    $h->avanzar();

    $inicio = $h->filaActual() + 1;
    $h->fila([['Cliente / proyecto', 'Ingresos', 'Gastos', 'Utilidad', 'Margen']], XlsxEstilos::CABECERA);
    $totIng = 0.0;
    $totGas = 0.0;
    foreach ($d['por_cliente'] as $i => $f) {
        $totIng += $f['ingresos'];
        $totGas += $f['gastos'];
        $margen = $f['ingresos'] > 0 ? ($f['utilidad'] / $f['ingresos']) * 100 : 0.0;
        $alt = $i % 2 === 1;
        $h->fila([
            [$f['cliente'] . ($f['cliente_id'] === null ? ' (sin ficha)' : ''), $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [round($f['ingresos'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($f['gastos'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($f['utilidad'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [round($margen, 1), $alt ? XlsxEstilos::PORCENTAJE_ALTERNO : XlsxEstilos::PORCENTAJE],
        ]);
    }
    if ($d['por_cliente']) {
        $util = $totIng - $totGas;
        $h->fila([
            ['Total general', XlsxEstilos::TOTAL_TEXTO],
            [round($totIng, 2), XlsxEstilos::TOTAL_MONEDA],
            [round($totGas, 2), XlsxEstilos::TOTAL_MONEDA],
            [round($util, 2), XlsxEstilos::TOTAL_MONEDA],
            [round($totIng > 0 ? ($util / $totIng) * 100 : 0.0, 1), XlsxEstilos::PORCENTAJE],
        ]);
        $h->autofiltro('A' . $inicio . ':E' . ($h->filaActual() - 2));
    } else {
        $h->fila([['No hay movimientos por cliente en ' . $d['nombre_mes'], XlsxEstilos::NOTA]]);
    }
    return $h;
}

function construirHojaNominaExcel(array $d, string $moneda): XlsxHoja
{
    $h = new XlsxHoja();
    $h->anchos([14, 14, 28, 16, 40, 18, 20]);
    $h->fila([[$d['negocio'], XlsxEstilos::TITULO]]);
    $h->fusionar(1, 7);
    $h->fila([['PAGOS DE NÓMINA · ' . mb_strtoupper($d['nombre_mes'], 'UTF-8'), XlsxEstilos::SUBTITULO]]);
    $h->fusionar(1, 7);
    $h->fila([['Los salarios entran como gastos generales de Nómina (no se asignan a un cliente).', XlsxEstilos::NOTA]]);
    $h->fusionar(1, 7);
    $h->avanzar();

    $p = $d['planilla'];
    if (!$p['hay']) {
        $h->fila([['No hay pagos de nómina registrados en ' . $d['nombre_mes'], XlsxEstilos::NOTA]]);
        return $h;
    }

    $h->fila([['Resumen de nómina', XlsxEstilos::SECCION]]);
    $h->fusionar(1, 7);
    $h->fila([
        ['Planilla actual', XlsxEstilos::KPI_ETIQUETA],
        [round($p['actual'], 2), XlsxEstilos::KPI_VALOR],
        ['Proyección mensual', XlsxEstilos::KPI_ETIQUETA],
        [round($p['proyeccion'], 2), XlsxEstilos::KPI_VALOR],
        ['Pagos', XlsxEstilos::KPI_ETIQUETA],
        [$p['pagos'], XlsxEstilos::CENTRADO],
        ['', XlsxEstilos::TEXTO],
    ]);

    $h->avanzar();
    $h->fila([['Resumen por semana', XlsxEstilos::SECCION]]);
    $h->fusionar(1, 7);
    $h->fila([['Semana', 'Pagos', 'Total']], XlsxEstilos::CABECERA);
    foreach ($p['semanas'] as $i => $s) {
        $alt = $i % 2 === 1;
        $h->fila([
            [$s['nombre'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [$s['pagos'], $alt ? XlsxEstilos::CENTRADO : XlsxEstilos::CENTRADO],
            [round($s['total'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
        ]);
    }
    $h->fila([['Total pagado', XlsxEstilos::TOTAL_TEXTO], [$p['pagos'], XlsxEstilos::TOTAL_TEXTO],
        [round(array_sum(array_column($p['semanas'], 'total')), 2), XlsxEstilos::TOTAL_MONEDA]]);
    $h->avanzar();

    $h->fila([['Desglose individual por colaborador', XlsxEstilos::SECCION]]);
    $h->fusionar(1, 7);
    $inicio = $h->filaActual() + 1;
    $h->fila([['Semana', 'Fecha', 'Colaborador', 'Frecuencia', 'Detalle', 'Monto', 'Estado']], XlsxEstilos::CABECERA);
    foreach ($p['filas'] as $i => $f) {
        $alt = $i % 2 === 1;
        $h->fila([
            ['Semana #' . $f['semana'], $alt ? XlsxEstilos::CENTRADO : XlsxEstilos::CENTRADO],
            [$f['fecha'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [$f['colaborador'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [$f['frecuencia'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [$f['detalle'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
            [round($f['monto'], 2), $alt ? XlsxEstilos::MONEDA_ALTERNA : XlsxEstilos::MONEDA],
            [$f['estado'], $alt ? XlsxEstilos::TEXTO_ALTERNO : XlsxEstilos::TEXTO],
        ]);
    }
    $h->autofiltro('A' . $inicio . ':G' . ($h->filaActual() - 1));
    return $h;
}
