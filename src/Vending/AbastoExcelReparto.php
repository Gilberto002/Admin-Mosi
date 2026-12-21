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
     * @param array<string,array{stock:int,capacidad:int,codigo_barras:string,nombre:string}> $hoy
     *        indexado por "id_maquina:numero_carril"
     * @return array{lineas:list<array<string,mixed>>, resumen:array<string,int>}
     */
    public static function repartir(array $filas, array $porCabina, array $hoy): array
    {
        // Hueco que le va quedando a cada carril conforme se reparten los
        // renglones. Un carril puede venir en varios renglones (un lote por
        // renglon) y el espacio se consume entre ellos: sin este acumulado,
        // dos renglones de 10 sobre un carril con 12 libres dirian "caben
        // 10" las dos veces y la carga real se quedaria corta sin avisar.
        $libre    = [];
        $lineas   = [];
        $carriles = [];
        $piezas   = 0;
        $sobran   = 0;
        $malas    = 0;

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
            ];

            $motivo = self::revisar($f, $porCabina, $hoy, $cabina, $carril, $cantidad, $lote, $caducidad);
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

            if (!array_key_exists($llave, $libre)) {
                // Capacidad cero = carril sin calibrar. LoteRegistrador la
                // fija con lo que entra, asi que aqui no se le pone tope.
                $libre[$llave] = $estado['capacidad'] > 0
                    ? max(0, $estado['capacidad'] - $estado['stock'])
                    : $cantidad;
            }

            $cabe = min($cantidad, $libre[$llave]);
            $libre[$llave] -= $cabe;

            $linea['cargar'] = $cabe;
            $linea['sobra']  = $cantidad - $cabe;
            $linea['queda']  = $estado['stock'] + $cabe;

            if ($cabe === 0) {
                $linea['estado'] = 'lleno';
                $linea['motivo'] = 'El carril ya esta lleno (' . $estado['stock'] . ' de '
                    . $estado['capacidad'] . '); no entra ninguna pieza.';
                $malas++;
            } elseif ($linea['sobra'] > 0) {
                $linea['estado'] = 'parcial';
                $linea['motivo'] = 'Solo caben ' . $cabe . ' de las ' . $cantidad
                    . '; sobran ' . $linea['sobra'] . ' pieza(s).';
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
                'piezas'       => $piezas,
                'sobran'       => $sobran,
                'con_problema' => $malas,
            ],
        ];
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
        string $caducidad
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

        return null;
    }
}
