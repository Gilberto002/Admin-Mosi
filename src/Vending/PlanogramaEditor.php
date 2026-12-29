<?php
// src/Vending/PlanogramaEditor.php
//
// LA CUENTA DEL EDITOR DE PLANOGRAMA: que pasa cuando se arrastra un
// medicamento de la sucursal a un carril, o un carril sobre otro.
//
// PURA A PROPOSITO, sin base de datos: decide que medicamento dispensa cada
// carril y que piezas se devuelven a la sucursal. Equivocarse aqui deja
// existencias contadas bajo el medicamento que no es -- la cabina entrega
// una cosa y el inventario dice otra --, y eso no falla en ninguna parte: se
// descubre contando a mano.
//
// LAS TRES REGLAS, tal como se pidieron el 22/12/2026:
//
//   1. Carril vacio  -> se carga el medicamento, sin mas.
//   2. Carril ocupado por OTRO medicamento (distinto UPC / clave de salud)
//      -> el que lo ocupaba vuelve al listado de la sucursal, con sus piezas.
//   3. Cambio entre carriles -> se aplica.
//
// Y DESDE EL 23/12/2026, los arrastres desde la sucursal tambien CARGAN:
// el carril se surte con lo maximo que se pueda, que es lo que quepa o lo
// que la sucursal pueda mover, lo que sea menor. Antes el carril quedaba
// asignado y vacio, y soltar sobre un carril que ya dispensaba ese mismo
// medicamento era un error que mandaba a otra pantalla a hacer justo eso.
// Ahora ese caso es una REPOSICION: no cambia el planograma, solo las
// piezas. Los lotes concretos los elige el traspaso por caducidad, al
// aplicar -- aqui solo se cuentan piezas.
//
// La 3 se interpreta como INTERCAMBIO, no como mudanza: los dos carriles se
// cambian el medicamento y los lotes viajan con el suyo. Asi ninguna pieza
// sale de la maquina por mover dos carriles de sitio, que es lo que el
// usuario ya habia pedido ("un swipe entre carriles... sin caer en vaciar
// por merma"). La regla 2 es la unica que saca piezas, y solo cuando el
// medicamento entra desde la sucursal.
//
// Un carril vacio es el que no tiene piezas, no el que no existe: a un hueco
// sin carril dado de alta no se le puede asignar nada sin crearlo, y crear
// carriles es calibracion, no planograma.

declare(strict_types=1);

namespace App\Vending;

final class PlanogramaEditor
{
    /**
     * Deriva el estado final a partir de los arrastres, en orden.
     *
     * Se simula arrastre por arrastre sobre una copia del estado: dos
     * arrastres seguidos sobre el mismo carril tienen que verse como lo que
     * son, y la unica forma de que el segundo sepa lo que hizo el primero es
     * llevar la cuenta.
     *
     * @param list<array<string,mixed>> $movimientos  del navegador
     * @param array<string,array<string,mixed>> $hoy  estado de los carriles
     * @param array<string,array<string,mixed>> $catalogo  sucursal, por codigo
     * @return array{carriles:list<array<string,mixed>>,devueltos:list<array<string,mixed>>,cargas:list<array<string,mixed>>,errores:list<array<string,mixed>>}
     */
    public static function derivar(array $movimientos, array $hoy, array $catalogo): array
    {
        $estado   = $hoy;          // copia que se va modificando
        $errores  = [];
        $devueltos = [];
        // Lo que a la sucursal le queda por mover de cada medicamento. Sin
        // llevar la cuenta, arrastrar el mismo medicamento a tres carriles
        // prometeria tres veces las mismas piezas.
        $pool     = [];

        foreach ($movimientos as $i => $mov) {
            $tipo = (string) ($mov['tipo'] ?? '');

            if ($tipo === 'sucursal') {
                [$estado, $devueltos, $pool, $error] =
                    self::desdeSucursal($mov, $estado, $catalogo, $devueltos, $pool);
            } elseif ($tipo === 'carril') {
                [$estado, $error] = self::entreCarriles($mov, $estado);
            } else {
                $error = 'Movimiento de tipo desconocido.';
            }

            if ($error !== null) {
                $errores[] = ['movimiento' => $i, 'motivo' => $error];
            }
        }

        // --- Lo que cambio de verdad, comparando contra el estado original.
        $carriles = [];
        foreach ($estado as $llave => $c) {
            $antes = $hoy[$llave] ?? null;
            if ($antes === null || (string) $antes['codigo_barras'] === (string) $c['codigo_barras']) {
                continue;          // este carril no cambio de medicamento
            }
            $carriles[] = [
                'llave'         => $llave,
                'numero_carril' => $c['numero_carril'] ?? null,
                'id_carril'     => $antes['id_carril'] ?? null,
                'sale'  => [
                    'codigo'      => (string) $antes['codigo_barras'],
                    'nombre'      => (string) $antes['nombre'],
                    'id_producto' => (int) ($antes['id_producto'] ?? 0),
                    'piezas'      => (int) ($antes['stock'] ?? 0),
                ],
                'entra' => [
                    'codigo' => (string) $c['codigo_barras'],
                    'nombre' => (string) $c['nombre'],
                    'clave'  => (string) ($c['clave'] ?? ''),
                ],
                // De donde viene el medicamento que entra: de otro carril
                // (sus lotes viajan) o de la sucursal (el carril arranca
                // vacio y se surte despues).
                'desde_carril'  => $c['desde_carril'] ?? null,
                // La LLAVE del carril de origen, no solo su numero: el
                // numero se repite entre cabinas si alguna vez cambia el
                // esquema de numeracion, y buscar por el daria el carril de
                // otra cabina sin que nada fallara.
                'desde_llave'   => $c['desde_llave'] ?? null,
                'piezas_viajan' => (int) ($c['piezas_viajan'] ?? 0),
            ];
        }

        // --- Lo que hay que surtir, del estado ya cerrado. Si un carril se
        // arrastro y despues se intercambio, lo pendiente esta donde acabo
        // su medicamento, que es donde el aplicador lo va a cargar.
        $cargas = [];
        foreach ($estado as $llave => $c) {
            $piezas = (int) ($c['cargado'] ?? 0);
            if ($piezas <= 0) {
                continue;
            }
            $cargas[] = [
                'llave'         => $llave,
                'numero_carril' => $c['numero_carril'] ?? null,
                'id_carril'     => $c['id_carril'] ?? null,
                'codigo'        => (string) $c['codigo_barras'],
                'nombre'        => (string) $c['nombre'],
                'id_producto'   => $c['id_producto'] ?? null,
                'piezas'        => $piezas,
                // Como queda el carril: lo que ya tenia mas lo que entra.
                'stock_final'   => (int) ($c['stock'] ?? 0),
                'capacidad'     => (int) ($c['capacidad'] ?? 0),
            ];
        }

        return ['carriles' => $carriles, 'devueltos' => $devueltos,
                'cargas' => $cargas, 'errores' => $errores];
    }

    /**
     * Regla 1 y 2: un medicamento de la sucursal cae en un carril.
     *
     * @return array{0:array<string,mixed>,1:list<array<string,mixed>>,2:array<string,int>,3:?string}
     */
    private static function desdeSucursal(array $mov, array $estado, array $catalogo, array $devueltos, array $pool): array
    {
        $llave  = (string) ($mov['carril'] ?? '');
        $codigo = trim((string) ($mov['codigo'] ?? ''));

        if (!isset($estado[$llave])) {
            return [$estado, $devueltos, $pool, 'Ese carril no existe en la maquina. Un hueco sin carril dado de alta se calibra antes, no se asigna aqui.'];
        }
        if ($codigo === '' || !isset($catalogo[$codigo])) {
            return [$estado, $devueltos, $pool, 'Ese medicamento no esta en el listado de la sucursal.'];
        }

        $c    = $estado[$llave];
        $hubo = (string) $c['codigo_barras'];

        // REPOSICION: el carril YA dispensa ese medicamento. No cambia el
        // planograma; lo unico que pasa es que se le cargan piezas. Antes
        // esto era un error que mandaba al usuario a otra pantalla para
        // hacer exactamente lo mismo.
        if ($hubo === $codigo) {
            [$estado, $pool, $piezas] = self::cargar($llave, $codigo, $estado, $catalogo, $pool);
            if ($piezas === 0) {
                return [$estado, $devueltos, $pool, self::porQueNoCabe($c, $codigo, $catalogo, $pool)];
            }
            return [$estado, $devueltos, $pool, null];
        }

        // Lo que se cargo en ESTE carril durante esta misma edicion no se
        // devuelve: se cancela. Esas piezas siguen en la sucursal -- nada se
        // ha aplicado todavia --, asi que devolverlas seria un viaje de ida
        // y vuelta de piezas que nunca se movieron, con su traspaso y su
        // correccion por nada.
        $cargado = (int) ($c['cargado'] ?? 0);
        if ($cargado > 0) {
            $pool[$hubo] = ($pool[$hubo] ?? 0) + $cargado;
        }

        // REGLA 2: lo que ocupaba el carril vuelve a la sucursal CON SUS
        // PIEZAS. Solo cuenta si de verdad tiene piezas: un carril vacio no
        // devuelve nada, y anotar una devolucion de cero seria ruido.
        $piezas = max(0, (int) ($c['stock'] ?? 0) - $cargado);
        if ($piezas > 0) {
            $devueltos[] = [
                'codigo'        => $hubo,
                'nombre'        => (string) $c['nombre'],
                'id_producto'   => (int) ($c['id_producto'] ?? 0),
                'piezas'        => $piezas,
                'numero_carril' => $c['numero_carril'] ?? null,
                'llave'         => $llave,
            ];
        }

        $nuevo = $catalogo[$codigo];
        $estado[$llave] = [
            'codigo_barras' => $codigo,
            'nombre'        => (string) ($nuevo['nombre'] ?? ''),
            'clave'         => (string) ($nuevo['clave'] ?? ''),
            'id_producto'   => $nuevo['id_producto'] ?? null,
            // Arranca vacio: lo que habia se devolvio. Lo que entre se
            // carga justo debajo, desde la sucursal.
            'stock'         => 0,
            'capacidad'     => (int) ($c['capacidad'] ?? 0),
            'id_carril'     => $c['id_carril'] ?? null,
            'numero_carril' => $c['numero_carril'] ?? null,
            'desde_carril'  => null,
            'desde_llave'   => null,
            'piezas_viajan' => 0,
            'lotes'         => [],
        ];

        // Asignar el carril y dejarlo vacio obligaba a ir a otra pantalla a
        // surtirlo. Se carga aqui mismo, con el traspaso de siempre. Que no
        // haya piezas NO es un error: el carril queda asignado y se surte
        // cuando llegue mercancia.
        [$estado, $pool, ] = self::cargar($llave, $codigo, $estado, $catalogo, $pool);

        return [$estado, $devueltos, $pool, null];
    }

    /**
     * Carga en el carril lo maximo que se pueda: lo que quepa y lo que la
     * sucursal todavia pueda mover, lo que sea menor.
     *
     * Las piezas que vuelven a la sucursal por la regla 2 NO se suman al
     * pool, aunque fisicamente esten de vuelta: la devolucion y la carga
     * ocurren en la misma transaccion, y la reserva de la sucursal se
     * calcula del lado del ERP. Prometer de menos aqui deja piezas sin
     * mover; prometer de mas deja una carga a medias con el usuario mirando
     * una cifra que no se cumplio.
     *
     * @return array{0:array<string,mixed>,1:array<string,int>,2:int}
     */
    private static function cargar(string $llave, string $codigo, array $estado, array $catalogo, array $pool): array
    {
        $c         = $estado[$llave];
        $capacidad = (int) ($c['capacidad'] ?? 0);
        $stock     = (int) ($c['stock'] ?? 0);
        $hueco     = max(0, $capacidad - $stock);

        if (!array_key_exists($codigo, $pool)) {
            $pool[$codigo] = max(0, (int) ($catalogo[$codigo]['movibles'] ?? 0));
        }

        $piezas = min($hueco, $pool[$codigo]);
        if ($piezas <= 0) {
            return [$estado, $pool, 0];
        }

        $pool[$codigo] -= $piezas;
        $estado[$llave]['stock']   = $stock + $piezas;
        // Lo pendiente de cargar se apunta EN EL CARRIL, no en una lista
        // aparte: asi sigue a su medicamento si despues se intercambian los
        // carriles, que es el orden en que lo aplica el aplicador (primero
        // mueve los lotes que ya estaban, despues carga). La lista se arma
        // al final, con el estado ya cerrado.
        $estado[$llave]['cargado'] = (int) ($c['cargado'] ?? 0) + $piezas;

        return [$estado, $pool, $piezas];
    }

    /**
     * Por que una reposicion no movio ni una pieza. Un "no se cargo nada"
     * a secas manda a adivinar entre dos causas muy distintas.
     *
     * @param array<string,mixed> $c
     * @param array<string,array<string,mixed>> $catalogo
     * @param array<string,int> $pool
     */
    private static function porQueNoCabe(array $c, string $codigo, array $catalogo, array $pool): string
    {
        $capacidad = (int) ($c['capacidad'] ?? 0);
        $stock     = (int) ($c['stock'] ?? 0);
        $carril    = $c['numero_carril'] ?? '?';

        if ($capacidad > 0 && $stock >= $capacidad) {
            return 'El carril ' . $carril . ' ya esta lleno (' . $stock . ' de ' . $capacidad . '): no cabe ni una pieza mas.';
        }
        if ($capacidad <= 0) {
            return 'El carril ' . $carril . ' no tiene capacidad dada de alta, asi que no se le puede cargar nada.';
        }

        $quedan = $pool[$codigo] ?? 0;
        $total  = (int) ($catalogo[$codigo]['movibles'] ?? 0);
        if ($quedan <= 0 && $total > 0) {
            return 'Las ' . $total . ' pieza(s) que la sucursal podia mover de ese medicamento ya estan repartidas en otros carriles de esta misma pantalla.';
        }

        return 'La sucursal no tiene piezas por mover de ese medicamento (el traspaso siempre le deja 1).';
    }

    /**
     * Regla 3: dos carriles se intercambian el medicamento.
     *
     * Los lotes viajan con su medicamento, asi que ninguna pieza sale de la
     * maquina. Si el destino estaba vacio, el intercambio sigue siendo un
     * intercambio: el origen se queda con el medicamento del destino y cero
     * piezas, que es exactamente lo que habia alli.
     *
     * @return array{0:array<string,mixed>,1:?string}
     */
    private static function entreCarriles(array $mov, array $estado): array
    {
        $desde = (string) ($mov['desde'] ?? '');
        $hacia = (string) ($mov['hacia'] ?? '');

        if (!isset($estado[$desde], $estado[$hacia])) {
            return [$estado, 'Alguno de los dos carriles no existe en la maquina.'];
        }
        if ($desde === $hacia) {
            return [$estado, 'Origen y destino son el mismo carril.'];
        }

        $a = $estado[$desde];
        $b = $estado[$hacia];

        if ((string) $a['codigo_barras'] === (string) $b['codigo_barras']) {
            return [$estado, 'Los dos carriles dispensan el mismo medicamento; intercambiarlos no cambia nada.'];
        }

        $estado[$desde] = [
            'codigo_barras' => (string) $b['codigo_barras'],
            'nombre'        => (string) $b['nombre'],
            'clave'         => (string) ($b['clave'] ?? ''),
            'id_producto'   => $b['id_producto'] ?? null,
            'stock'         => (int) ($b['stock'] ?? 0),
            'cargado'       => (int) ($b['cargado'] ?? 0),
            'capacidad'     => (int) ($a['capacidad'] ?? 0),
            'id_carril'     => $a['id_carril'] ?? null,
            'numero_carril' => $a['numero_carril'] ?? null,
            'desde_carril'  => $b['numero_carril'] ?? null,
            'desde_llave'   => $hacia,
            // Solo viajan los lotes que YA estaban en la maquina. Lo
            // pendiente de cargar todavia esta en la sucursal: viaja la
            // intencion, no las piezas.
            'piezas_viajan' => max(0, (int) ($b['stock'] ?? 0) - (int) ($b['cargado'] ?? 0)),
            'lotes'         => $b['lotes'] ?? [],
        ];
        $estado[$hacia] = [
            'codigo_barras' => (string) $a['codigo_barras'],
            'nombre'        => (string) $a['nombre'],
            'clave'         => (string) ($a['clave'] ?? ''),
            'id_producto'   => $a['id_producto'] ?? null,
            'stock'         => (int) ($a['stock'] ?? 0),
            'cargado'       => (int) ($a['cargado'] ?? 0),
            'capacidad'     => (int) ($b['capacidad'] ?? 0),
            'id_carril'     => $b['id_carril'] ?? null,
            'numero_carril' => $b['numero_carril'] ?? null,
            'desde_carril'  => $a['numero_carril'] ?? null,
            'desde_llave'   => $desde,
            'piezas_viajan' => max(0, (int) ($a['stock'] ?? 0) - (int) ($a['cargado'] ?? 0)),
            'lotes'         => $a['lotes'] ?? [],
        ];

        return [$estado, null];
    }

    /**
     * Avisos que no impiden aplicar, pero que conviene leer antes.
     *
     * El que mas importa: un carril que se queda con mas piezas de las que
     * admite. Pasa al intercambiar un carril lleno de 20 con uno de 10, y
     * nada en la base de datos lo impide -- la cabina simplemente no puede
     * con ellas.
     *
     * @param list<array<string,mixed>> $carriles
     * @param array<string,array<string,mixed>> $hoy
     * @return list<string>
     */
    public static function avisos(array $carriles, array $hoy): array
    {
        $avisos = [];
        foreach ($carriles as $c) {
            $cap = (int) ($hoy[$c['llave']]['capacidad'] ?? 0);
            $van = (int) $c['piezas_viajan'];
            if ($cap > 0 && $van > $cap) {
                $avisos[] = 'El carril ' . $c['numero_carril'] . ' recibiria ' . $van
                    . ' pieza(s) y solo admite ' . $cap . '. Las piezas se mueven igual, pero el '
                    . 'carril quedaria por encima de su capacidad.';
            }
        }

        return $avisos;
    }
}
