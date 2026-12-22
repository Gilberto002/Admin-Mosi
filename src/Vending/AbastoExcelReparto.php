<?php
// src/Vending/AbastoExcelReparto.php
// Reparto de un Excel de carga de stock sobre lo que la maquina tiene HOY.
//
// Es la cuenta sola: sin PDO, sin HTTP, sin sesion. Recibe las filas ya
// leidas del Excel, el mapa cabina->maquina y el estado actual de los
// carriles, y devuelve renglon por renglon cuanto cabe y cuanto sobra.
// Se separo del endpoint para poder probarla: equivocarse aqui infla o
// pierde existencias, que es justo lo que nadie quiere al resurtir.
//
// La columna Stock del Excel son PIEZAS QUE LLEGAN, no el nivel al que
// debe quedar el carril: asi la lee LoteRegistrador, que suma sobre
// cantidad_actual. Por eso un carril que ya esta lleno no es un error de
// datos, es una caja que se regresa.
declare(strict_types=1);

namespace App\Vending;

final class AbastoExcelReparto
{
    /**
     * @param list<array<string,mixed>> $filas      salida de ExcelPlanimetriaReader::leer()
     * @param array<int,int>            $porCabina  cabina (1..N) => id_maquina
     * @param array<string,array{stock:int,capacidad:int,codigo_barras:string,nombre:string,lotes?:list<array{numero_lote:string,fecha_caducidad:string,cantidad:int}>}> $hoy
     *        indexado por "id_maquina:numero_carril"
     * @param bool $apartarRepetidos dejar FUERA de la carga los renglones cuyo
     *        lote ya esta en el carril. Por defecto NO: recargar el mismo lote
     *        es lo normal cuando el surtido se queda en la sucursal.
     * @return array{lineas:list<array<string,mixed>>, resumen:array<string,int>}
     */
    public static function repartir(
        array $filas,
        array $porCabina,
        array $hoy,
        bool $apartarRepetidos = false,
        ?array $upcMapeados = null,
        string $encabezadoCantidad = ''
    ): array
    {
        // Hueco que le va quedando a cada carril conforme se reparten los
        // renglones. Un carril puede venir en varios renglones (un lote por
        // renglon) y el espacio se consume entre ellos: sin este acumulado,
        // dos renglones de 10 sobre un carril con 12 libres dirian "caben
        // 10" las dos veces y la carga real se quedaria corta sin avisar.
        // VEREDICTO SOBRE EL ARCHIVO ENTERO, antes de repartir nada.
        //
        // La regla por renglon aparta los lotes que siguen dentro del carril,
        // pero no ve el caso peor: un respaldo TOMADO HACE DIAS. Desde que se
        // tomo, la maquina vendio; los lotes que se agotaron ya no coinciden
        // con nada y entran como si fueran entrega nueva. Son piezas ya
        // despachadas volviendo al inventario, y ningun renglon por si solo
        // delata que el archivo es viejo.
        //
        // Lo que si lo delata es el conjunto: medido el 21/12/2026,
        // PLANIMETRIA TEPEAPULCO-R.xlsx coincide con el contenido de la
        // maquina en 95 de 175 renglones. Una entrega real no se parece al
        // inventario que ya esta dentro; un respaldo es ese inventario.
        //
        // Se pide tambien un minimo absoluto de coincidencias: en una entrega
        // chica de 6 renglones, 2 que repitan lote dan 33% sin significar
        // nada. Un respaldo cubre la maquina entera.
        // LA SENAL EXACTA, antes que la estadistica: que columna trajo el
        // numero. "Stock" y "Stock Actual" son alias de la misma columna para
        // LEERLA, pero no dicen lo mismo:
        //
        //   plantilla_carga_stock  -> hoja "Stock",  columna M "Stock"
        //                             = piezas que llegan.
        //   * PLANIMETRIA.xlsx     -> hoja "STOCK-MOSI <sitio>-<fecha>",
        //                             columna J "Stock Actual"
        //                             = lo que la maquina YA TIENE.
        //
        // El segundo describe el contenido, no una entrega. Sumarlo a lo que
        // hay duplica el inventario. La practica establecida era vaciar la
        // maquina y volver a llenarla, y con la maquina en cero la suma da el
        // resultado correcto; cargarlo SIN vaciar -- que es justo lo que este
        // modulo viene a permitir -- no.
        $diceContenido = self::diceContenidoActual($encabezadoCantidad);

        [$porEstadistica, $coincidencias, $evaluables] =
            self::pareceRespaldo($filas, $porCabina, $hoy);

        $pareceRespaldo = $diceContenido || $porEstadistica;

        $libre    = [];
        $acumulado = [];   // lo que este Excel lleva metido en cada carril
        $porCarril = [];   // cuantos renglones trae el Excel para cada carril
        $lineas   = [];
        $carriles = [];
        $piezas   = 0;
        $sobran   = 0;
        $malas    = 0;
        $repetidos = 0;

        foreach ($filas as $i => $f) {
            $cabina    = (int) (($f['cabina'] ?? 1) ?: 1);
            $carril    = $f['numero_carril'] ?? null;
            $cantidad  = (int) ($f['cantidad'] ?? 0);
            $lote      = trim((string) ($f['numero_lote'] ?? ''));
            $caducidad = trim((string) ($f['fecha_caducidad'] ?? ''));
            $codigo    = trim((string) ($f['codigo_barras'] ?? ''));

            $linea = [
                // El numero de fila lo pone el lector, que es el unico que
                // sabe donde estaba el encabezado y que filas vacias salto.
                // El calculo de respaldo solo vale cuando el encabezado esta
                // en la primera fila y no hay huecos.
                'fila'            => (int) ($f['numero_fila'] ?? $i + 2),
                'cabina'          => $cabina,
                'ubicacion'       => (string) ($f['ubicacion_carril'] ?? ''),
                'numero_carril'   => $carril,
                'codigo_barras'   => $codigo,
                'nombre'          => (string) ($f['nombre'] ?? ''),
                'numero_lote'     => $lote,
                'fecha_caducidad' => $caducidad,
                'cantidad_excel'  => $cantidad,
                'id_maquina'      => null,
                'stock_hoy'       => null,
                'capacidad'       => null,
                'con_lotes'       => false,   // otro lote del mismo carril ya cargo arriba
                'cargar'          => 0,
                'sobra'           => 0,
                'queda'           => null,
                'producto_carril' => null,
                // El codigo que el carril tiene HOY. La carga se ejecuta con
                // este, no con el del Excel: el Excel puede venir sin codigo
                // y aun asi el carril sabe que dispensa.
                'codigo_carril'   => null,
                'estado'          => 'ok',
                'motivo'          => '',
                // El carril ya tiene este lote con esta caducidad. Un
                // respaldo del stock repite los lotes que estan dentro; una
                // entrega trae lotes nuevos. Ver la nota de $repetidos.
                'repetido'        => false,
            ];

            $motivo = self::revisar(
                $f, $porCabina, $hoy, $cabina, $carril, $cantidad, $lote, $caducidad, $upcMapeados
            );
            if ($motivo !== null) {
                $linea['estado'] = $motivo[0];
                $linea['motivo'] = $motivo[1];
                $malas++;
                $lineas[] = $linea;
                continue;
            }

            $llave  = $porCabina[$cabina] . ':' . $carril;
            $estado = $hoy[$llave];

            $linea['id_maquina']      = $porCabina[$cabina];
            $linea['stock_hoy']       = $estado['stock'];
            $linea['capacidad']       = $estado['capacidad'];
            $linea['producto_carril'] = $estado['nombre'];
            $linea['codigo_carril']   = $estado['codigo_barras'];

            // QUE EL LOTE SE REPITA NO ES UN PROBLEMA, Y POR DEFECTO NO
            // ESTORBA. Durante un rato lo trate como sospecha y lo deje fuera
            // de la carga; estaba mal, y el caso que lo rompe es cotidiano:
            // a la sucursal le dejan 50 piezas de un lote y en el carril caben
            // 15. Se cargan 15 y las otras 35 se quedan en la sucursal para
            // las vueltas siguientes -- todas con EL MISMO LOTE. Apartarlo por
            // repetirse hacia imposible la segunda vuelta, que es justamente
            // la que este modulo venia a facilitar.
            //
            // Se marca y se cuenta, para poder avisarlo; no se descuenta.
            // Quien mira la vista previa decide, y para eso esta
            // $apartarRepetidos, que por defecto viene en false.
            $linea['repetido'] = self::yaEstaEnElCarril($estado, $lote, $caducidad);

            // El archivo parece describir el contenido de la maquina y este
            // renglon NO coincide con lo que hay: si el archivo se saco hace
            // dias, es un lote que ya se vendio. Tambien se aparta solo si se
            // pide, por la misma razon que los repetidos: el aviso informa, la
            // decision es de quien surte.
            if ($pareceRespaldo && !$linea['repetido'] && $apartarRepetidos) {
                $linea['estado'] = 'respaldo';
                $linea['motivo'] = ($diceContenido
                        ? 'La columna de cantidad de este archivo es "' . $encabezadoCantidad
                          . '": dice lo que la maquina TIENE, no lo que llega. '
                        : 'Este archivo describe lo que la maquina ya tiene (' . $coincidencias
                          . ' de ' . $evaluables . ' renglones coinciden con su contenido actual). ')
                    . 'Este lote ya no esta en el carril: lo mas probable es que se haya vendido '
                    . 'desde que se saco el archivo, y cargarlo lo reviviria.';
                $lineas[] = $linea;
                continue;          // no consume hueco: no se esta cargando
            }

            if ($linea['repetido']) {
                $repetidos++;
                if ($apartarRepetidos) {
                    $linea['estado'] = 'repetido';
                    $linea['motivo'] = 'El carril ya tiene el lote ' . $lote . ' con esta caducidad. '
                        . ($diceContenido
                            ? 'Es lo esperable: la columna "' . $encabezadoCantidad . '" describe el '
                              . 'contenido de la maquina. Cargarlo lo duplicaria.'
                            : 'Si este Excel describe el stock y no una entrega, cargarlo duplicaria '
                              . 'lo que ya hay.');
                    $lineas[] = $linea;
                    continue;          // no consume hueco: no se esta cargando
                }
            }

            if (!array_key_exists($llave, $libre)) {
                // Capacidad cero = carril sin calibrar. LoteRegistrador la
                // fija con lo que entra, asi que aqui no se le pone tope.
                $libre[$llave] = $estado['capacidad'] > 0
                    ? max(0, $estado['capacidad'] - $estado['stock'])
                    : $cantidad;
            }

            $cabe = min($cantidad, $libre[$llave]);
            $libre[$llave] -= $cabe;

            // Lo que este Excel ya metio en ESTE carril en renglones
            // anteriores. Un carril con varios lotes es lo normal -- se
            // surtio el resto del medicamento con otro lote --, y sin esta
            // cuenta la columna "queda" retrocedia en cada renglon nuevo:
            // decia el stock de partida mas lo de ese renglon, ignorando
            // los de arriba. Tres lotes sobre un carril con 10 de 15 daban
            // 11, 14 y luego 10 otra vez.
            $porCarril[$llave] = ($porCarril[$llave] ?? 0) + 1;

            $yaCargado = $acumulado[$llave] ?? 0;
            $acumulado[$llave] = $yaCargado + $cabe;

            $linea['cargar']    = $cabe;
            $linea['sobra']     = $cantidad - $cabe;
            $linea['queda']     = $estado['stock'] + $acumulado[$llave];
            $linea['con_lotes'] = $yaCargado > 0;

            if ($cabe === 0) {
                $linea['estado'] = 'lleno';
                // Que el hueco lo hayan ocupado los lotes anteriores de este
                // mismo archivo NO es lo mismo que encontrar el carril lleno,
                // y el mensaje tiene que distinguirlo: antes decia "ya esta
                // lleno (10 de 15)", una frase que se contradice sola y manda
                // a buscar un error que no existe.
                $linea['motivo'] = $yaCargado > 0
                    ? 'Los lotes anteriores de este Excel ya ocuparon el hueco ('
                      . $yaCargado . ' pieza(s) sobre las ' . $estado['stock'] . ' que habia, de '
                      . $estado['capacidad'] . '); aqui ya no entra ninguna.'
                    : 'El carril ya esta lleno (' . $estado['stock'] . ' de '
                      . $estado['capacidad'] . '); no entra ninguna pieza.';
                $malas++;
            } elseif ($linea['sobra'] > 0) {
                $linea['estado'] = 'parcial';
                $linea['motivo'] = 'Solo caben ' . $cabe . ' de las ' . $cantidad
                    . '; sobran ' . $linea['sobra'] . ' pieza(s).'
                    . ($yaCargado > 0
                        ? ' El hueco ya lo habian usado ' . $yaCargado . ' pieza(s) de los lotes de arriba.'
                        : '');
            }

            $piezas += $cabe;
            $sobran += $linea['sobra'];
            if ($cabe > 0) {
                $carriles[$llave] = true;
            }
            $lineas[] = $linea;
        }

        return [
            'lineas'  => $lineas,
            'resumen' => [
                'filas'        => count($lineas),
                'carriles'     => count($carriles),
                // Cuantos carriles traen mas de un renglon. Es lo normal --
                // se surtio el resto del medicamento con otro lote -- pero
                // sin decirlo, ver la misma ubicacion tres veces parece un
                // error del archivo.
                'carriles_multilote' => count(array_filter($porCarril, static fn(int $n): bool => $n > 1)),
                'piezas'       => $piezas,
                'sobran'       => $sobran,
                'con_problema' => $malas,
                'repetidos'    => $repetidos,
                // El veredicto sobre el archivo entero, para que la pantalla
                // pueda decir POR QUE no carga nada en vez de solo no cargar.
                'parece_respaldo' => $pareceRespaldo,
                // De donde salio el veredicto: la columna (exacto) o la
                // proporcion de coincidencias (indicio). La pantalla lo dice
                // distinto, porque la confianza es distinta.
                'dice_contenido'  => $diceContenido,
                'columna_cantidad'=> $encabezadoCantidad,
                'coincidencias'   => $coincidencias,
                'evaluables'      => $evaluables,
            ],
        ];
    }

    /**
     * Si el carril ya trae ese lote con esa caducidad entre los que tienen
     * piezas. Se comparan los dos: el numero de lote identifica el lote de
     * fabricacion y su caducidad viene con el, asi que coincidir en ambos es
     * el mismo lote. Comparar solo el numero daria falsos positivos entre
     * fabricantes que reutilizan numeracion.
     *
     * @param array<string,mixed> $estado
     */
    /**
     * Encabezados cuya columna dice lo que la maquina TIENE, no lo que llega.
     *
     * Son los mismos alias que ExcelPlanimetriaReader acepta para 'cantidad'
     * (ver su nota del 2026-12-03, que los documenta archivo por archivo);
     * aqui se separan los que describen contenido de los que describen
     * entrega. 'cantidad', 'cant' y 'stock' no estan: esos si son entrega.
     */
    private const ENCABEZADOS_DE_CONTENIDO = [
        'stock actual', 'stock mosi', 'stock actual mosi', 'existencia',
    ];

    private static function diceContenidoActual(string $encabezado): bool
    {
        $limpio = trim(mb_strtolower($encabezado));
        if ($limpio === '') { return false; }
        $limpio = str_replace(['_', '-'], ' ', $limpio);
        $limpio = preg_replace('/\s+/', ' ', $limpio) ?? $limpio;

        return in_array($limpio, self::ENCABEZADOS_DE_CONTENIDO, true);
    }

    /** Coincidencias a partir de las cuales el archivo se juzga un respaldo. */
    public const RESPALDO_PROPORCION = 0.30;
    public const RESPALDO_MINIMO     = 10;

    /**
     * ?Este archivo describe lo que la maquina YA TIENE?
     *
     * @param list<array<string, mixed>> $filas
     * @param array<int|string, int>     $porCabina
     * @param array<string, array>       $hoy
     * @return array{0: bool, 1: int, 2: int} veredicto, coincidencias, evaluables
     */
    private static function pareceRespaldo(array $filas, array $porCabina, array $hoy): array
    {
        $coincidencias = 0;
        $evaluables    = 0;

        foreach ($filas as $f) {
            $cabina    = (int) (($f['cabina'] ?? 1) ?: 1);
            $carril    = $f['numero_carril'] ?? null;
            $lote      = trim((string) ($f['numero_lote'] ?? ''));
            $caducidad = trim((string) ($f['fecha_caducidad'] ?? ''));

            // Solo cuentan los renglones donde la comparacion es posible. Un
            // renglon sin carril o sin lote no puede coincidir ni dejar de
            // coincidir, y meterlo en el denominador diluiria el veredicto.
            if ($carril === null || $lote === '' || $caducidad === ''
                || !isset($porCabina[$cabina])) {
                continue;
            }
            $llave = $porCabina[$cabina] . ':' . (int) $carril;
            if (!isset($hoy[$llave])) { continue; }

            $evaluables++;
            if (self::yaEstaEnElCarril($hoy[$llave], $lote, $caducidad)) {
                $coincidencias++;
            }
        }

        $veredicto = $evaluables > 0
            && $coincidencias >= self::RESPALDO_MINIMO
            && ($coincidencias / $evaluables) >= self::RESPALDO_PROPORCION;

        return [$veredicto, $coincidencias, $evaluables];
    }

    private static function yaEstaEnElCarril(array $estado, string $lote, string $caducidad): bool
    {
        $clave = mb_strtolower(trim($lote));
        foreach (($estado['lotes'] ?? []) as $l) {
            if ((int) ($l['cantidad'] ?? 0) <= 0) {
                continue;              // lote agotado: es historia, no estorba
            }
            if (mb_strtolower(trim((string) ($l['numero_lote'] ?? ''))) === $clave
                && substr((string) ($l['fecha_caducidad'] ?? ''), 0, 10) === $caducidad) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lo que impide usar un renglon, o null si se puede repartir.
     *
     * @return array{0:string,1:string}|null
     */
    private static function revisar(
        array $f,
        array $porCabina,
        array $hoy,
        int $cabina,
        mixed $carril,
        int $cantidad,
        string $lote,
        string $caducidad,
        ?array $upcMapeados
    ): ?array {
        if ($carril === null || (int) $carril <= 0) {
            return ['sin_carril', 'La columna Ubicacion no se pudo interpretar como carril.'];
        }
        if (!isset($porCabina[$cabina])) {
            return ['cabina_inexistente', 'Esta unidad no tiene cabina ' . $cabina . '.'];
        }
        if ($cantidad <= 0) {
            return ['sin_cantidad', 'La columna Stock no trae piezas (debe ser un numero mayor a cero).'];
        }
        if ($lote === '') {
            return ['sin_lote', 'Falta el lote; sin el no se puede registrar la entrada.'];
        }
        if ($caducidad === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $caducidad) !== 1) {
            return ['sin_caducidad', 'Falta la fecha de caducidad o no se pudo leer.'];
        }

        $llave = $porCabina[$cabina] . ':' . (int) $carril;
        if (!isset($hoy[$llave])) {
            return ['sin_carril', 'La maquina no tiene ese carril dado de alta.'];
        }

        $codigo = trim((string) ($f['codigo_barras'] ?? ''));
        $enSitio = trim((string) $hoy[$llave]['codigo_barras']);
        if ($codigo !== '' && $enSitio !== '' && $codigo !== $enSitio) {
            return [
                'otro_producto',
                'Ese carril tiene hoy ' . $hoy[$llave]['nombre'] . ' (' . $enSitio . '). '
                . 'Cambiar el producto de un carril es cosa del planograma, no del resurtido.',
            ];
        }

        // El ultimo filtro, y el menos evidente: el traspaso real necesita el
        // id_UPC del catalogo de almacen, que NO es el catalogo de la vending.
        // Un codigo puede estar impecable en vendingm.productos y no tener
        // mapeo de almacen; entonces LoteRegistrador no lo traspasa y la carga
        // se detiene ahi. Vale mas saberlo ahora que a mitad del surtido.
        if ($upcMapeados !== null && $codigo !== '' && !isset($upcMapeados[$codigo])) {
            return [
                'sin_upc',
                'El codigo ' . $codigo . ' no esta mapeado al catalogo de almacen (UPC), '
                . 'asi que no se le puede hacer el traspaso de inventario. Hay que darlo '
                . 'de alta en cat_ProductosAlmacenMaster antes de surtir este carril.',
            ];
        }

        return null;
    }
}
