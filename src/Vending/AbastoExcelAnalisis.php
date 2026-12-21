<?php
// src/Vending/AbastoExcelAnalisis.php
// Derivacion compartida del resurtido por Excel: lee el archivo, resuelve
// cabina -> maquina, consulta como esta la unidad HOY y corre las dos
// cuentas (cambios de carril y reparto de piezas).
//
// Vive aqui, y no dentro de un endpoint, porque la usan DOS: el que
// muestra la vista previa y el que aplica los cambios de carril. Si cada
// uno derivara lo suyo, podrian divergir y se aplicaria algo distinto de
// lo que la persona vio y confirmo.
//
// Por eso tambien el endpoint que aplica NO recibe el plan del navegador:
// recibe el mismo archivo y lo vuelve a derivar contra el estado del
// momento. Un plan de hace diez minutos, con la maquina ya movida por
// otra persona, no se aplica a ciegas.
declare(strict_types=1);

namespace App\Vending;

use App\Import\ExcelPlanimetriaReader;
use PDO;

final class AbastoExcelAnalisis
{
    /**
     * @return array{
     *   filas:list<array<string,mixed>>, porCabina:array<int,int>,
     *   hoy:array<string,array<string,mixed>>, estado:array<string,array<string,mixed>>,
     *   cambios:list<array<string,mixed>>, lineas:list<array<string,mixed>>,
     *   resumen:array<string,int>
     * }
     */
    public static function de(PDO $pdo, string $rutaExcel, int $idMaquina): array
    {
        $filas = (new ExcelPlanimetriaReader())->leer($rutaExcel);
        if ($filas === []) {
            throw new \RuntimeException(
                'El Excel no trae ninguna fila que se pueda leer. Usa la plantilla de carga de '
                . 'stock, con sus encabezados en la primera fila.'
            );
        }

        $porCabina = self::cabinas($pdo, $idMaquina);
        $hoy       = self::estadoActual($pdo, $porCabina);

        // Primero los cambios de carril: dejan el estado proyectado sobre el
        // que se reparte. Si se repartiera sobre el estado de hoy, un carril
        // que va a cambiar de medicamento se descartaria siempre.
        $cambio  = AbastoCambioCarril::analizar($filas, $porCabina, $hoy);
        $reparto = AbastoExcelReparto::repartir($filas, $porCabina, $cambio['estado']);

        return [
            'filas'     => $filas,
            'porCabina' => $porCabina,
            'hoy'       => $hoy,
            'estado'    => $cambio['estado'],
            'cambios'   => $cambio['cambios'],
            'lineas'    => $reparto['lineas'],
            'resumen'   => $reparto['resumen'],
        ];
    }

    /**
     * Cabina N -> maquina, por ORDEN DE ALTA (id_maquina ascendente), que es
     * el unico criterio estable en vendingm.maquinas. Mismo que usa
     * PlanimetriaImportador: si cambia alla, tiene que cambiar aqui.
     *
     * @return array<int,int>
     */
    public static function cabinas(PDO $pdo, int $idMaquina): array
    {
        $stmt = $pdo->prepare(
            'SELECT id_maquina FROM vendingm.maquinas
              WHERE id_maquina_padre = :padre AND rol_maquina = 2
              ORDER BY id_maquina'
        );
        $stmt->execute(['padre' => $idMaquina]);

        $porCabina = [1 => $idMaquina];
        foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $i => $idSec) {
            $porCabina[$i + 2] = $idSec;
        }

        return $porCabina;
    }

    /**
     * Como esta cada carril ahora mismo. Se excluyen los multiplos de 10,
     * que no existen en la maquina (misma regla que AbastoMaquinas y que el
     * lector del Excel).
     *
     * @param array<int,int> $porCabina
     * @return array<string,array{id_carril:int,id_producto:int,stock:int,capacidad:int,codigo_barras:string,nombre:string}>
     */
    public static function estadoActual(PDO $pdo, array $porCabina): array
    {
        $marcas = implode(',', array_fill(0, count($porCabina), '?'));
        $stmt   = $pdo->prepare(
            "SELECT ca.id_carril, ca.id_maquina, ca.numero_carril, ca.cantidad_actual,
                    CASE WHEN ca.capacidad_maxima > 0 THEN ca.capacidad_maxima ELSE 0 END AS capacidad,
                    p.id_producto, p.codigo_barras, p.nombre
               FROM vendingm.carriles ca
               INNER JOIN vendingm.productos p ON p.id_producto = ca.id_producto
              WHERE ca.id_maquina IN ({$marcas})
                AND ca.numero_carril % 10 <> 0"
        );
        $stmt->execute(array_values($porCabina));

        $hoy = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $hoy[(int) $c['id_maquina'] . ':' . (int) $c['numero_carril']] = [
                'id_carril'     => (int) $c['id_carril'],
                'id_producto'   => (int) $c['id_producto'],
                'stock'         => (int) $c['cantidad_actual'],
                'capacidad'     => (int) $c['capacidad'],
                'codigo_barras' => trim((string) $c['codigo_barras']),
                'nombre'        => trim((string) $c['nombre']),
            ];
        }

        return $hoy;
    }
}
