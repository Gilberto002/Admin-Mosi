<?php
// src/Import/PlanogramaExcelBuilder.php
// Convierte el planograma ya completado por la persona en el MISMO Excel que
// plantilla_carga_stock, para entregarselo a PlanimetriaImportador sin abrir
// un segundo camino de carga (decision del usuario 2026-12-21).
//
// OJO con una diferencia que no es obvia: plantilla_carga_stock(4).xlsx trae
// 13 columnas y NINGUNA es la capacidad del carril, pero
// ExcelPlanimetriaReader::validarColumnasRequeridas() EXIGE
// "Capacidad maxima del carril". Es decir, esa plantilla tal cual se rechaza
// con ExcelColumnasFaltantesException. Por eso aqui se emiten las 13 columnas
// de la plantilla MAS "Capacidad maxima": el lector ignora las columnas que
// no conoce, asi que la de mas no estorba, y sin ella no se puede cargar.
declare(strict_types=1);

namespace App\Import;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class PlanogramaExcelBuilder
{
    /**
     * Encabezados en el orden de plantilla_carga_stock(4).xlsx. El lector
     * resuelve por nombre (EncabezadoAlias), no por posicion, pero se respeta
     * el orden para que el archivo sea reconocible si alguien lo abre.
     */
    private const ENCABEZADOS = [
        'Código de barras',
        'Clave',
        'Descripción',
        'Nombre comercial',
        'Sustancia activa',
        'Ubicación',
        'Cabina',
        'Exhibición',
        'Grupo',
        'Uso terapéutico',
        'Lote',
        'Fecha de caducidad',
        'Stock',
        'Capacidad máxima',
    ];

    /**
     * @param list<array<string,mixed>> $carriles  con 'cantidad' ya definida
     * @param array<string, array<string,mixed>> $productosPorCodigo
     * @return string ruta del .xlsx generado (el llamador lo borra)
     */
    public function construir(array $carriles, array $productosPorCodigo): string
    {
        $libro = new Spreadsheet();
        $hoja  = $libro->getActiveSheet();
        $hoja->setTitle('Stock');

        foreach (self::ENCABEZADOS as $i => $titulo) {
            $hoja->setCellValueExplicit(
                [$i + 1, 1],
                $titulo,
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
        }

        $fila = 2;
        foreach ($carriles as $carril) {
            $codigo   = (string) $carril['codigo_barras'];
            $producto = $productosPorCodigo[$codigo] ?? [];

            $valores = [
                $codigo,
                (string) ($producto['clave'] ?? ''),
                (string) ($producto['nombre'] ?? ''),
                (string) ($producto['nombre_comercial'] ?? ''),
                (string) ($carril['sustancia_activa'] ?? ''),
                (string) $carril['ubicacion_carril'],
                (string) $carril['cabina'],
                '',                                        // Exhibicion: no viene en el planograma
                '',                                        // Grupo
                '',                                        // Uso terapeutico
                (string) ($producto['numero_lote'] ?? ''),
                (string) ($producto['fecha_caducidad'] ?? ''),
                (string) (int) $carril['cantidad'],
                (string) (int) $carril['capacidad_slot'],
            ];

            foreach ($valores as $i => $valor) {
                // TYPE_STRING en todo: el codigo de barras y la ubicacion
                // ("001") pierden los ceros a la izquierda si Excel los toma
                // por numeros, y el lector vuelve a convertir lo que necesita.
                $hoja->setCellValueExplicit(
                    [$i + 1, $fila],
                    $valor,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }
            $fila++;
        }

        $ruta = sys_get_temp_dir() . '/planograma_' . bin2hex(random_bytes(8)) . '.xlsx';
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        return $ruta;
    }
}
