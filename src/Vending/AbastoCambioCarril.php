<?php
// src/Vending/AbastoCambioCarril.php
// Que carriles cambian de medicamento segun el Excel, y si ese cambio se
// puede cerrar sin dar de baja nada.
//
// Es la cuenta sola: sin PDO, sin HTTP. Igual que AbastoExcelReparto, se
// separo para poder probarla, porque aqui se decide si unas piezas reales
// se mueven o no.
//
// EL PROBLEMA QUE RESUELVE. AsignadorCarriles reasigna el producto de un
// carril con un UPDATE a secas y nadie toca los lotes viejos: si el carril
// tenia 5 piezas de PARACETAMOL y pasa a IBUPROFENO, esas 5 quedan
// contadas dentro del carril de IBUPROFENO. El sistema sabe que eso no
// debe pasar -- maquina_vaciar_stock.php se niega a trabajar si encuentra
// un carril cuyo cantidad_actual no cuadra con la suma de sus lotes --,
// y la salida era vaciar la maquina entera, que registra CADA PIEZA COMO
// MERMA. Producto bueno dado de baja como perdida.
//
// LA REGLA. El peor caso real es un intercambio entre carriles: el
// medicamento no se va de la maquina, se muda. Eso el Excel lo dice solo,
// porque el medicamento que sale de un carril aparece en otro. Entonces:
//
//   - El carril esta vacio          -> se reasigna y ya, no hay piezas.
//   - El medicamento se muda        -> REUBICACION: sus piezas viajan al
//                                     carril donde el Excel lo pone.
//   - El medicamento se va y quedan
//     piezas dentro                 -> BLOQUEADO: se pide que el carril
//                                     quede vacio primero, con el nombre
//                                     del medicamento y cuantas piezas son.
//
// Asi se cubren las dos posibilidades sin mermar nada. Lo que no se pueda
// resolver con certeza se bloquea: no se adivina con inventario real.
declare(strict_types=1);

namespace App\Vending;

final class AbastoCambioCarril
{
    /**
     * @param list<array<string,mixed>> $filas      salida de ExcelPlanimetriaReader::leer()
     * @param array<int,int>            $porCabina  cabina (1..N) => id_maquina
     * @param array<string,array{stock:int,capacidad:int,codigo_barras:string,nombre:string}> $hoy
     * @return array{cambios:list<array<string,mixed>>, estado:array<string,array<string,mixed>>}
     */
    public static function analizar(array $filas, array $porCabina, array $hoy): array
    {
        $excel   = self::productoPorCarril($filas, $porCabina, $hoy);
        $cambios = [];

        // --- Paso 1: que carriles cambian de medicamento.
        foreach ($hoy as $llave => $estado) {
            if (!isset($excel[$llave])) {
                continue;                        // el Excel no habla de este carril
            }
            $codigoExcel = $excel[$llave]['codigo'];
            $codigoHoy   = trim((string) $estado['codigo_barras']);
            if ($codigoExcel === '' || $codigoHoy === '' || $codigoExcel === $codigoHoy) {
                continue;                        // mismo medicamento, o no se puede comparar
            }

            [$cabina, $numero] = self::partirLlave($llave, $porCabina);
            $cambios[$llave] = [
                'llave'         => $llave,
                'cabina'        => $cabina,
                'numero_carril' => $numero,
                'sale'          => [
                    'codigo' => $codigoHoy,
                    'nombre' => (string) $estado['nombre'],
                    'piezas' => (int) $estado['stock'],
                ],
                'entra'         => [
                    'codigo'    => $codigoExcel,
                    'nombre'    => $excel[$llave]['nombre'],
                    'comercial' => $excel[$llave]['comercial'],
                    'clave'     => $excel[$llave]['clave'],
                    'sustancia' => $excel[$llave]['sustancia'],
                ],
                'tipo'          => 'vacio',
                'destino'       => null,
                'motivo'        => '',
            ];
        }

        // --- Paso 2: a donde va lo que sale de cada carril con piezas.
        foreach ($cambios as $llave => $c) {
            if ($c['sale']['piezas'] <= 0) {
                $cambios[$llave]['motivo'] = 'El carril esta vacio: se reasigna sin mover piezas.';
                continue;
            }

            $destino = self::destino($llave, $c['sale']['codigo'], $excel, $hoy);
            if ($destino === null) {
                $cambios[$llave]['tipo']   = 'bloqueado';
                $cambios[$llave]['motivo'] = $c['sale']['nombre'] . ' se va de la maquina y el carril todavia '
                    . 'tiene ' . $c['sale']['piezas'] . ' pieza(s). Retiralas antes de cargar: el Excel no dice '
                    . 'a donde van y aqui no se dan de baja piezas buenas.';
                continue;
            }
            if ($destino === '') {
                $cambios[$llave]['tipo']   = 'bloqueado';
                $cambios[$llave]['motivo'] = 'El Excel pone ' . $c['sale']['nombre'] . ' en mas de un carril nuevo, '
                    . 'asi que no se sabe a cual van estas ' . $c['sale']['piezas'] . ' pieza(s). '
                    . 'Dejalo en un solo carril o vacia este antes de cargar.';
                continue;
            }

            $cambios[$llave]['tipo']    = 'reubicacion';
            $cambios[$llave]['destino'] = self::ficha($destino, $porCabina);
        }

        // --- Paso 3: estado proyectado. Primero salen las piezas de todos
        // los carriles y despues entran, porque un intercambio mutuo deja
        // libre el destino solo despues de que su propio contenido salio.
        $estado = $hoy;
        foreach ($cambios as $llave => $c) {
            if ($c['tipo'] === 'reubicacion') {
                $estado[$llave]['stock'] -= $c['sale']['piezas'];
            }
        }
        foreach ($cambios as $llave => $c) {
            if ($c['tipo'] !== 'reubicacion') {
                continue;
            }
            $d = $c['destino']['llave'];
            $estado[$d]['stock'] += $c['sale']['piezas'];
        }

        // --- Paso 4: lo que llega tiene que caber. Si no cabe, la mudanza
        // no es posible y se bloquea en vez de desbordar el carril.
        foreach ($cambios as $llave => $c) {
            if ($c['tipo'] !== 'reubicacion') {
                continue;
            }
            $d   = $c['destino']['llave'];
            $cap = (int) $hoy[$d]['capacidad'];
            if ($cap > 0 && $estado[$d]['stock'] > $cap) {
                $cambios[$llave]['tipo']    = 'bloqueado';
                $cambios[$llave]['motivo']  = 'Las ' . $c['sale']['piezas'] . ' pieza(s) de ' . $c['sale']['nombre']
                    . ' no caben en el carril ' . $c['destino']['etiqueta'] . ' (quedaria en '
                    . $estado[$d]['stock'] . ' de ' . $cap . '). Retiralas antes de cargar.';
                $cambios[$llave]['destino'] = null;
                // Se deshace su parte del movimiento proyectado.
                $estado[$d]['stock']     -= $c['sale']['piezas'];
                $estado[$llave]['stock'] += $c['sale']['piezas'];
            }
        }

        // --- Paso 5: el medicamento nuevo solo se escribe en el estado
        // proyectado si el cambio se pudo cerrar. En los bloqueados se deja
        // el de hoy, y asi AbastoExcelReparto los descarta solo, sin que
        // haya que repetir aqui esa comprobacion.
        foreach ($cambios as $llave => $c) {
            if ($c['tipo'] === 'bloqueado') {
                continue;
            }
            $estado[$llave]['codigo_barras'] = $c['entra']['codigo'];
            $estado[$llave]['nombre']        = $c['entra']['nombre'] !== ''
                ? $c['entra']['nombre']
                : $estado[$llave]['nombre'];
        }
        foreach ($cambios as $c) {
            if ($c['tipo'] !== 'reubicacion') {
                continue;
            }
            $d = $c['destino']['llave'];
            // El destino se queda con el medicamento que acaba de recibir,
            // aunque su propio renglon del Excel no lo diga con codigo.
            $estado[$d]['codigo_barras'] = $c['sale']['codigo'];
            $estado[$d]['nombre']        = $c['sale']['nombre'];
        }

        return ['cambios' => array_values($cambios), 'estado' => $estado];
    }

    /**
     * Medicamento que el Excel pone en cada carril. Si un carril viene en
     * varios renglones (un lote por renglon) manda el primero con codigo:
     * los lotes de un mismo carril son del mismo medicamento.
     *
     * @return array<string,array{codigo:string,nombre:string}>
     */
    private static function productoPorCarril(array $filas, array $porCabina, array $hoy): array
    {
        $excel = [];
        foreach ($filas as $f) {
            $cabina = (int) (($f['cabina'] ?? 1) ?: 1);
            $carril = $f['numero_carril'] ?? null;
            $codigo = trim((string) ($f['codigo_barras'] ?? ''));
            if ($carril === null || (int) $carril <= 0 || $codigo === '' || !isset($porCabina[$cabina])) {
                continue;
            }
            $llave = $porCabina[$cabina] . ':' . (int) $carril;
            if (!isset($hoy[$llave]) || isset($excel[$llave])) {
                continue;
            }
            // Se guardan tambien los datos de catalogo de la fila: si ese
            // codigo no existe en vendingm.productos, el alta se hace con
            // esto y no hay que pedirselos a nadie. Son los mismos campos
            // que usa CatalogoUpserter al cargar un planograma.
            $excel[$llave] = [
                'codigo'       => $codigo,
                'nombre'       => trim((string) ($f['nombre'] ?? '')),
                'comercial'    => trim((string) ($f['nombre_comercial'] ?? '')),
                'clave'        => trim((string) ($f['clave'] ?? '')),
                'sustancia'    => trim((string) ($f['sustancia_activa'] ?? '')),
            ];
        }

        return $excel;
    }

    /**
     * Carril al que se mudan las piezas que salen de $origen.
     *
     * null  = el medicamento no aparece en ningun otro carril del Excel.
     * ''    = aparece en mas de uno y no se puede elegir sin adivinar.
     *
     * @param array<string,array{codigo:string,nombre:string}> $excel
     */
    private static function destino(string $origen, string $codigo, array $excel, array $hoy): ?string
    {
        $candidatos = [];
        foreach ($excel as $llave => $p) {
            if ($llave !== $origen && $p['codigo'] === $codigo) {
                $candidatos[] = $llave;
            }
        }
        if ($candidatos === []) {
            return null;
        }
        if (count($candidatos) === 1) {
            return $candidatos[0];
        }

        // Varios candidatos: se prefiere el carril que HOY tiene otro
        // medicamento, que es el que de verdad se esta liberando para
        // recibirlo. Si asi tampoco queda uno solo, no se elige.
        $nuevos = array_values(array_filter(
            $candidatos,
            static fn(string $l): bool => trim((string) $hoy[$l]['codigo_barras']) !== $codigo
        ));

        return count($nuevos) === 1 ? $nuevos[0] : '';
    }

    /** @return array{0:int,1:int} [cabina, numero_carril] */
    private static function partirLlave(string $llave, array $porCabina): array
    {
        [$idMaquina, $numero] = array_map('intval', explode(':', $llave));
        $cabina = (int) (array_search($idMaquina, $porCabina, true) ?: 1);

        return [$cabina, $numero];
    }

    /** @return array{llave:string,cabina:int,numero_carril:int,etiqueta:string} */
    private static function ficha(string $llave, array $porCabina): array
    {
        [$cabina, $numero] = self::partirLlave($llave, $porCabina);
        $prefijo = $cabina === 1 ? 'M-' : ($cabina === 2 ? 'E-' : 'C' . $cabina . '-');

        return [
            'llave'         => $llave,
            'cabina'        => $cabina,
            'numero_carril' => $numero,
            'etiqueta'      => $prefijo . $numero,
        ];
    }
}
