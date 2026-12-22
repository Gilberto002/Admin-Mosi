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
     * @return array{carriles:list<array<string,mixed>>,devueltos:list<array<string,mixed>>,errores:list<array<string,mixed>>}
     */
    public static function derivar(array $movimientos, array $hoy, array $catalogo): array
    {
        $estado   = $hoy;          // copia que se va modificando
        $errores  = [];
        $devueltos = [];

        foreach ($movimientos as $i => $mov) {
            $tipo = (string) ($mov['tipo'] ?? '');

            if ($tipo === 'sucursal') {
                [$estado, $devueltos, $error] = self::desdeSucursal($mov, $estado, $catalogo, $devueltos);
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

        return ['carriles' => $carriles, 'devueltos' => $devueltos, 'errores' => $errores];
    }

    /**
     * Regla 1 y 2: un medicamento de la sucursal cae en un carril.
     *
     * @return array{0:array<string,mixed>,1:list<array<string,mixed>>,2:?string}
     */
    private static function desdeSucursal(array $mov, array $estado, array $catalogo, array $devueltos): array
    {
        $llave  = (string) ($mov['carril'] ?? '');
        $codigo = trim((string) ($mov['codigo'] ?? ''));

        if (!isset($estado[$llave])) {
            return [$estado, $devueltos, 'Ese carril no existe en la maquina. Un hueco sin carril dado de alta se calibra antes, no se asigna aqui.'];
        }
        if ($codigo === '' || !isset($catalogo[$codigo])) {
            return [$estado, $devueltos, 'Ese medicamento no esta en el listado de la sucursal.'];
        }

        $c    = $estado[$llave];
        $hubo = (string) $c['codigo_barras'];

        if ($hubo === $codigo) {
            return [$estado, $devueltos, 'El carril ' . $c['numero_carril'] . ' ya dispensa ese medicamento. '
                . 'Para anadirle piezas se usa el abasto, no el planograma.'];
        }

        // REGLA 2: lo que ocupaba el carril vuelve a la sucursal CON SUS
        // PIEZAS. Solo cuenta si de verdad tiene piezas: un carril vacio no
        // devuelve nada, y anotar una devolucion de cero seria ruido.
        $piezas = (int) ($c['stock'] ?? 0);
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
            // El carril arranca SIN piezas: las que habia se devolvieron y
            // las del medicamento nuevo todavia estan en la sucursal. Se
            // surten con el abasto, que es quien hace el traspaso.
            'stock'         => 0,
            'capacidad'     => (int) ($c['capacidad'] ?? 0),
            'id_carril'     => $c['id_carril'] ?? null,
            'numero_carril' => $c['numero_carril'] ?? null,
            'desde_carril'  => null,
            'desde_llave'   => null,
            'piezas_viajan' => 0,
            'lotes'         => [],
        ];

        return [$estado, $devueltos, null];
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
            'capacidad'     => (int) ($a['capacidad'] ?? 0),
            'id_carril'     => $a['id_carril'] ?? null,
            'numero_carril' => $a['numero_carril'] ?? null,
            'desde_carril'  => $b['numero_carril'] ?? null,
            'desde_llave'   => $hacia,
            'piezas_viajan' => (int) ($b['stock'] ?? 0),
            'lotes'         => $b['lotes'] ?? [],
        ];
        $estado[$hacia] = [
            'codigo_barras' => (string) $a['codigo_barras'],
            'nombre'        => (string) $a['nombre'],
            'clave'         => (string) ($a['clave'] ?? ''),
            'id_producto'   => $a['id_producto'] ?? null,
            'stock'         => (int) ($a['stock'] ?? 0),
            'capacidad'     => (int) ($b['capacidad'] ?? 0),
            'id_carril'     => $b['id_carril'] ?? null,
            'numero_carril' => $b['numero_carril'] ?? null,
            'desde_carril'  => $a['numero_carril'] ?? null,
            'desde_llave'   => $desde,
            'piezas_viajan' => (int) ($a['stock'] ?? 0),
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
