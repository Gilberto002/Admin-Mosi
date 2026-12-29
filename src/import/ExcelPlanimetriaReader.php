<?php
// src/Import/ExcelPlanimetriaReader.php
declare(strict_types=1);

namespace App\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

final class ExcelPlanimetriaReader
{
    // Alias aceptados por columna, ya normalizados (ver normalizarEncabezado):
    // minusculas, sin acentos, sin guiones/guion_bajo. Los encabezados
    // "oficiales" de siempre (Código Barras, Nombre, UBICACIÓN, etc.) siguen
    // funcionando tal cual -- esto solo agrega tolerancia a mayusculas,
    // acentos, guiones/espacios y algunos sinonimos razonables, para que un
    // Excel con encabezados ligeramente distintos no rompa la columna en
    // silencio. Decision del usuario 2026-09-09 (carga de stock mas flexible).
    private const ALIAS = [
        'codigo_barras'    => ['codigo barras', 'codigo de barras', 'cod barras', 'codigo', 'barcode', 'upc'],
        // "clave" agregado 2026-09-09: Clave del Cuadro Basico/CIS (formato
        // 'NNN.NNN.NNNN.NN') -- pasa a ser la llave de identidad del
        // catalogo de vendingm.productos (ver CatalogoUpserter), no solo un
        // dato mas de catalogo.
        'clave'            => ['clave', 'clave salud', 'clave de salud', 'clave cbciss', 'clave cuadro basico'],
        // "descripcion" agregado 2026-09-09: el layout real recibido usa
        // "DESCRIPCIÓN" como el nombre del producto (no hay columna aparte
        // de nombre comercial en ese archivo).
        'nombre'           => ['nombre', 'nombre generico', 'producto', 'descripcion'],
        'nombre_comercial' => ['nombre comercial', 'comercial'],
        'sustancia_activa' => ['sustancia activa', 'sustancia'],
        'ubicacion_carril' => ['ubicacion', 'carril', 'numero carril', 'no carril', 'num carril'],
        'cabina'           => ['cabina'],
        'exhibicion'       => ['exhibicion'],
        'grupo'            => ['grupo'],
        'uso_terapeutico'  => ['uso terapeutico'],
        // 2026-12-03: los respaldos reales de MOSI exportan con el nombre de
        // la columna de la base ("st_Lote", "dt_Fecha Caducidad",
        // "dt_FechaCaducidad"). normalizar() convierte el guion bajo en
        // espacio, asi que llegan aqui como "st lote" / "dt fecha caducidad"
        // y no matcheaban nada. NO son columnas requeridas, asi que no
        // tronaban: caian a su valor por defecto EN SILENCIO y el lote y la
        // caducidad se perdian -- justo los dos datos de los que depende el
        // FIFO del traspaso.
        'numero_lote'      => ['lote', 'numero lote', 'no lote', 'num lote', 'st lote', 'stlote'],
        'fecha_caducidad'  => ['fecha caducidad', 'caducidad', 'fecha de caducidad',
                               'dt fecha caducidad', 'dt fechacaducidad', 'fechacaducidad'],
        // "stock" agregado 2026-09-09: mismo layout real, la columna de
        // cantidad se llama "STOCK".
        // 2026-12-03: "STOCK ACTUAL" (Atizapan, Tepeapulco) y "stock MOSI"
        // (Coroneo). El alias era 'stock' a secas y ninguno de los tres
        // archivos reales lo escribe asi, de modo que la columna de cantidad
        // se daba por FALTANTE y el archivo entero se rechazaba.
        'cantidad'         => ['cantidad', 'cant', 'stock', 'stock actual',
                               'existencia'],
        // 2026-12-28: "stock MOSI" NO son las piezas de la fila: es el TOTAL
        // del carril. En el carril 005 de Tepeapulco hay tres lotes de 2 y las
        // tres filas dicen 6; leerlo fila por fila cargaria 18. Por eso tiene
        // clave propia y solo sirve de comprobacion contra la suma de
        // 'cantidad'. Si el archivo NO trae columna de cantidad (los respaldos
        // de Coroneo, un lote por carril), esta hace de cantidad:
        // ver promoverTotalCarrilSiNoHayCantidad().
        'total_carril'     => ['stock mosi', 'stock actual mosi'],
    ];

    /**
     * Encabezado crudo del que salio la columna de cantidad en el ultimo leer().
     *
     * No es un detalle cosmetico: "Stock" y "Stock Actual" son alias de la
     * misma columna para leer el numero, pero NO quieren decir lo mismo.
     * "Stock" (plantilla_carga_stock) son las piezas que llegan; "Stock
     * Actual" (los archivos de planimetria) es lo que la maquina YA TIENE.
     * Sumar lo segundo a lo que hay duplica el inventario, y por el numero
     * solo no se distingue. Quien cargue necesita saber cual de las dos leyo.
     */
    private string $encabezadoCantidad = '';

    public function encabezadoCantidad(): string
    {
        return $this->encabezadoCantidad;
    }

    /** @return array<int, array<string, mixed>> filas normalizadas */
    public function leer(string $rutaArchivo): array
    {
        $spreadsheet = IOFactory::load($rutaArchivo);
        $hoja = $spreadsheet->getActiveSheet();
        $filas = $hoja->toArray(null, true, true, false);

        // 2026-12-03: la fila de encabezados NO siempre es la primera. Los
        // respaldos reales de MOSI (Atizapan, Tepeapulco, Coroneo) traen
        // arriba una franja con una cifra suelta (576, 1365) y las demas
        // celdas vacias; el encabezado va en la fila 2. Leyendo $filas[0] a
        // ciegas, los encabezados salian todos vacios y el archivo se
        // rechazaba por "falta Codigo de barras o Clave, Nombre, Carril y
        // Cantidad" -- las cuatro a la vez, aunque el archivo las tuviera.
        $filaEncabezado = EncabezadoAlias::localizarFila($filas, self::ALIAS);
        $encabezadosCrudos = array_map(static fn($valor): string => trim((string) $valor), $filas[$filaEncabezado] ?? []);
        // Cada encabezado crudo se traduce a su clave canonica (ej. "Código
        // Barras" o "codigo_de_barras" -> "codigo_barras"); si no matchea
        // ningun alias conocido se deja tal cual (columna extra que
        // simplemente se ignora mas adelante, no rompe el resto).
        $encabezados = EncabezadoAlias::resolver($encabezadosCrudos, self::ALIAS);
        $encabezados = $this->promoverTotalCarrilSiNoHayCantidad($encabezados);
        $posCantidad = array_search('cantidad', $encabezados, true);
        $this->encabezadoCantidad = $posCantidad === false
            ? '' : trim((string) ($encabezadosCrudos[$posCantidad] ?? ''));
        $this->validarSinColumnasDuplicadas($encabezadosCrudos);
        $this->validarColumnasRequeridas($encabezados);
        $colFecha = array_search('fecha_caducidad', $encabezados, true);

        $datos = [];

        // Los datos empiezan DESPUES del encabezado, este donde este. Si el
        // encabezado esta en la fila 2, la franja de la fila 1 queda fuera
        // sola, sin necesidad de descartarla por separado.
        for ($i = $filaEncabezado + 1; $i < count($filas); $i++) {
            $fila = $filas[$i];
            if (empty(array_filter($fila))) {
                continue; // fila vacía
            }
            $registro = array_combine($encabezados, $fila);

            // La fecha se lee aparte, directo de la celda, porque toArray()
            // puede devolver el número serial de Excel en vez de una fecha
            // legible dependiendo del formato de la columna.
            $fechaCaducidad = null;
            if ($colFecha !== false) {
                $numeroFilaExcel = $i + 1; // toArray es 0-index, filas de Excel son 1-index
                $columnaLetra = Coordinate::stringFromColumnIndex($colFecha + 1);
                $celda = $hoja->getCell($columnaLetra . $numeroFilaExcel);
                $fechaCaducidad = $this->normalizarFecha($celda->getValue());
            }

            // 2026-12-21: el numero de fila REAL del Excel. Sin esto, quien
            // consuma el lector solo puede estimarlo contando los registros
            // devueltos, y eso falla en cuanto el encabezado no esta en la
            // primera fila (los respaldos de MOSI lo traen en la 2) o hay
            // filas vacias en medio, que aqui se saltan. El numero sirve
            // para ir a corregir el archivo: si apunta mal, estorba.
            $datos[] = $this->normalizarRegistro($registro, $fechaCaducidad)
                + ['numero_fila' => $i + 1];
        }

        return $datos;
    }

    /**
     * Convierte el valor crudo de la celda de fecha a formato Y-m-d.
     * Acepta número serial de Excel, texto en d/m/Y, Y-m-d, o Y-m (año-mes
     * sin día, frecuente en planimetría: se toma el último día del mes).
     * Devuelve null si no se pudo interpretar (se reporta como error después).
     */
    private function normalizarFecha($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_numeric($valor)) {
            $dt = ExcelDate::excelToDateTimeObject((float) $valor);
            return $dt->format('Y-m-d');
        }

        $texto = trim((string) $valor);

        // Caso frecuente en planimetría: la fecha viene como "2026-09"
        // (año-mes, sin día). Se toma el día 1 de ese mes.
        //
        // 2026-12-21: hay que comprobar el mes. createFromFormat() NO
        // valida: desborda en silencio. Un "2028-27" tecleado mal (visto
        // en el respaldo real de Tepeapulco del 21/12) se convertía en
        // 2030-03-01 y entraba como una caducidad perfectamente válida
        // dos años más tarde. Eso mueve el FEFO: ese lote pasaba a ser el
        // último en salir, cuando debía ser de los primeros, y podía
        // llegar a dispensarse caducado. Mejor rechazar la fecha y que la
        // fila se reporte, que inventarle una.
        if (preg_match('/^(\d{4})-(\d{2})$/', $texto, $m)) {
            $anio = (int) $m[1];
            $mes  = (int) $m[2];
            if ($mes >= 1 && $mes <= 12 && checkdate($mes, 1, $anio)) {
                return sprintf('%04d-%02d-01', $anio, $mes);
            }

            return null;
        }

        foreach (['d/m/Y', 'Y-m-d'] as $formato) {
            $dt = \DateTime::createFromFormat($formato, $texto);
            // Misma trampa: 'Y-m-d' acepta 2027-13-45 y lo desborda. Se
            // exige que al reformatear salga EXACTAMENTE lo que entró.
            if ($dt !== false && $dt->format($formato) === $texto) {
                return $dt->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * Rechaza el Excel si dos columnas distintas significan lo mismo.
     *
     * Bug real 2026-11-04: con "CANTIDAD" y "STOCK" en el mismo archivo
     * (las dos son alias de 'cantidad'), array_combine() en leer() se queda
     * con la ÚLTIMA. Si esa venía vacía, TODAS las cantidades entraban en 0
     * y la carga terminaba sin un solo error -- las filas se descartaban
     * calladas en LoteRegistrador ("Cantidad inválida en el Excel") y el
     * endpoint devolvía ok:true.
     *
     * Se rechaza en vez de elegir una: adivinar en silencio fue el bug.
     *
     * @param list<string> $encabezadosCrudos texto literal de la fila 1
     */
    private function validarSinColumnasDuplicadas(array $encabezadosCrudos): void
    {
        $colisiones = EncabezadoAlias::colisiones($encabezadosCrudos, self::ALIAS);
        if ($colisiones === []) {
            return;
        }

        $detalle = [];
        foreach ($colisiones as $canonico => $crudos) {
            $detalle[] = '"' . implode('" y "', $crudos) . '" (las ' . count($crudos) . ' significan ' . $canonico . ')';
        }

        throw new \RuntimeException(
            'El Excel tiene columnas repetidas que significan lo mismo: ' . implode('; ', $detalle)
            . '. Deja solo una de cada grupo (borra o renombra la otra) y vuelve a subirlo.'
        );
    }

    /**
     * Valida ANTES de leer ninguna fila que el Excel traiga (por su nombre
     * "oficial" o cualquier alias de self::ALIAS) las columnas que el resto
     * del flujo de "Cargar stock" necesita -- si falta alguna, el resto del
     * pipeline no tronaba, pero silenciosamente dejaba esos campos vacíos
     * en TODAS las filas (ver ExcelColumnasFaltantesException). "Código de
     * barras" y "Clave" se validan como grupo: basta con que exista una de
     * las dos (el Excel "solo stock" confía únicamente en clave).
     *
     * @param list<string> $encabezados ya traducidos a claves canónicas
     */
    private function validarColumnasRequeridas(array $encabezados): void
    {
        $faltantes = [];

        if (!in_array('codigo_barras', $encabezados, true) && !in_array('clave', $encabezados, true)) {
            $faltantes[] = 'Código de barras o Clave';
        }

        foreach ([
            'nombre'           => 'Nombre/Descripción',
            'ubicacion_carril' => 'Carril/Ubicación',
            'cantidad'         => 'Cantidad/Stock',
        ] as $clave => $etiqueta) {
            if (!in_array($clave, $encabezados, true)) {
                $faltantes[] = $etiqueta;
            }
        }

        if ($faltantes !== []) {
            throw new ExcelColumnasFaltantesException($faltantes);
        }
    }

    private function normalizarRegistro(array $r, ?string $fechaCaducidad): array
{
    // Claves canonicas (ya traducidas desde el encabezado real por
    // mapaAliasCanonico()/normalizarEncabezado() en leer()), no el texto
    // literal del encabezado -- así el Excel puede traer "Código Barras",
    // "codigo_de_barras" o "COD BARRAS" indistintamente.
    $cabina       = (int) trim((string)($r['cabina'] ?? 1));
    $ubicacionRaw = trim((string)($r['ubicacion_carril'] ?? ''));
    $carril       = $this->convertirCarril($ubicacionRaw, $cabina);

    return [
        'codigo_barras'     => trim((string)($r['codigo_barras'] ?? '')),
        'clave'             => trim((string)($r['clave'] ?? '')),
        'nombre'            => trim((string)($r['nombre'] ?? '')),
        'nombre_comercial'  => trim((string)($r['nombre_comercial'] ?? '')),
        'sustancia_activa'  => trim((string)($r['sustancia_activa'] ?? '')),
        'ubicacion_carril'  => $ubicacionRaw,   // se guarda tal cual vino, para trazabilidad/errores
        'cabina'            => $cabina,          // 1 = principal, 2 = esclava
        'numero_carril'     => $carril,          // ya normalizado (null si no se pudo interpretar)
        'exhibicion'        => trim((string)($r['exhibicion'] ?? '')),
        'grupo'             => trim((string)($r['grupo'] ?? '')),
        'uso_terapeutico'   => trim((string)($r['uso_terapeutico'] ?? '')),
        'numero_lote'       => trim((string)($r['numero_lote'] ?? '')),
        'fecha_caducidad'   => $fechaCaducidad,
        'cantidad'          => (int) trim((string)($r['cantidad'] ?? 0)),
        // Total que el Excel declara para el carril ("stock MOSI"), o null si
        // la columna no viene. No se carga: se compara contra la suma de
        // 'cantidad' de ese carril para cazar lotes que falten.
        'total_carril'      => isset($r['total_carril']) && trim((string) $r['total_carril']) !== ''
            ? (int) trim((string) $r['total_carril'])
            : null,
    ];
}

/**
 * "stock MOSI" es el TOTAL del carril, no las piezas de la fila, asi que
 * tiene clave propia y no se carga.
 *
 * Excepcion por compatibilidad: los respaldos de Coroneo (2026-12-03) traen
 * "stock MOSI" como UNICA columna de piezas, con un lote por carril, donde
 * total y cantidad coinciden. Si el archivo no trae ninguna columna de
 * cantidad, esa hace de cantidad, que es como se venia leyendo. Con las dos
 * presentes manda 'Stock Actual', que es el desglose por lote.
 *
 * @param list<string> $encabezados
 * @return list<string>
 */
private function promoverTotalCarrilSiNoHayCantidad(array $encabezados): array
{
    if (in_array('cantidad', $encabezados, true)) {
        return $encabezados;
    }
    $pos = array_search('total_carril', $encabezados, true);
    if ($pos === false) {
        return $encabezados;
    }
    $encabezados[$pos] = 'cantidad';
    return $encabezados;
}

/**
 * Cabina 1 (principal, 69 carriles): el número va tal cual (1-69).
 * Cabina 2 (esclava, 58 carriles): normalmente viene prefijado con 1
 * (101-158). Si detectamos ese prefijo lo quitamos (-100). Si ya viene
 * en rango 1-58 se deja igual.
 */
private function convertirCarril(string $ubicacionRaw, int $cabina): ?int
{
    $texto = trim($ubicacionRaw);
    // No usar filter_var(FILTER_VALIDATE_INT) aquí: rechaza strings con
    // cero a la izquierda (ej. "011") por ambigüedad con notación octal.
    if ($texto === '' || !ctype_digit($texto)) {
        return null;
    }
    $n = (int) $texto;
    // 2026-12-21: la regla era "if ($cabina === 2 && $n > 58) $n -= 100",
    // que solo contempla DOS cabinas. Hay una unidad de tres y el sistema
    // debe soportar N: la cabina 3 escribe sus carriles como 2xx y con la
    // regla vieja se quedaban en 201..268, numeros que ninguna maquina
    // tiene (la extension llega a 68), asi que la carga apuntaba a carriles
    // inexistentes SIN fallar. Ahora el desplazamiento se calcula de la
    // cabina, igual que CarrilesFisicos::numeroLocalCabina(): cabina 2
    // resta 100, cabina 3 resta 200, cabina N resta (N-1)*100.
    // La condicion "> desplazamiento" en vez de "> 58" ademas evita el
    // negativo que daba la regla vieja con una cabina 2 escrita en local
    // (059 -> -41).
    $desplazamiento = ($cabina - 1) * 100;
    if ($desplazamiento > 0 && $n > $desplazamiento) {
        $n -= $desplazamiento;
    }
    // 2026-12-21: los carriles multiplos de 10 NO EXISTEN en la maquina.
    // Confirmado por el usuario con una foto del mueble: las charolas van
    // 001-009, 011-019, 021-029, 031-039... nunca 010, 020 ni 030.
    // Lo constante es el ULTIMO DIGITO, que siempre va de 1 a 9; CUANTAS
    // charolas hay varia por unidad (se han visto de seis, hasta el 059, y
    // de siete, hasta el 069), asi que no se filtra por un tope de carril
    // aqui -- ese tope lo pone cada maquina con su numero_carriles. Hasta
    // hoy el lector los dejaba pasar y el producto se mandaba a un carril
    // inexistente: no fallaba, simplemente no llegaba. Se descarta DESPUES
    // de restar el desplazamiento, porque el que tiene que existir es el
    // numero local (110 de la cabina 2 es el 10, que tampoco existe).
    // Devolver null lo reporta como "sin carril", que es visible.
    if ($n % 10 === 0) {
        return null;
    }
    return $n;
}
}
