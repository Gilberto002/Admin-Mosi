<?php
// src/Import/PlanogramaAnalizador.php
// Cruza los carriles leidos del planograma contra vendingm.productos y arma
// el panorama que consume la pantalla de "Carga para lentos": que se pudo
// resolver solo y que tiene que teclear el usuario.
//
// Regla de identidad (decision del usuario 2026-12-21): el producto se
// resuelve UNICAMENTE por codigo de barras. Si un codigo no esta en el
// catalogo, la carga se BLOQUEA; no se adivina por nombre de sustancia.
// El motivo es real y medido: en el planograma CXC, 8 de 20 sustancias
// existen en el catalogo pero con OTRO codigo de barras (otra presentacion
// o laboratorio). Emparejarlas por nombre cargaria la maquina con un SKU
// distinto del que dice el planograma. Lo que si se hace es mostrar esos
// candidatos para que la persona vea por que no cuadra y lo corrija en el
// catalogo.
declare(strict_types=1);

namespace App\Import;

use App\Maquinas\CarrilesFisicos;
use PDO;

final class PlanogramaAnalizador
{
    /** Cuantos candidatos por sustancia se muestran como pista. */
    private const MAX_CANDIDATOS = 4;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param list<array<string,mixed>> $carriles salida de ExcelPlanogramaReader
     * @return array<string,mixed>
     */
    public function analizar(array $carriles, string $numeroSerie): array
    {
        $maquina  = $this->resolverUnidad($numeroSerie);
        $carriles = $this->marcarCarriles($carriles, $maquina);
        $productos = $this->agruparPorProducto($carriles);

        foreach ($productos as &$producto) {
            $catalogo = $this->buscarPorCodigoBarras($producto['codigo_barras']);

            if ($catalogo !== null) {
                $producto['estado']      = 'ok';
                $producto['id_producto'] = (int) $catalogo['id_producto'];
                $producto['nombre']      = (string) ($catalogo['nombre'] ?? '');
                $producto['clave']       = (string) ($catalogo['clave'] ?? '');
                // La presentacion del catalogo manda sobre la del planograma:
                // el catalogo es el que alimenta la etiqueta de la maquina.
                $producto['presentacion_catalogo'] = (string) ($catalogo['presentacion'] ?? '');
                $producto['nombre_comercial']      = (string) ($catalogo['nombre_comercial'] ?? '');
                $producto['sustancia_catalogo']    = (string) ($catalogo['sustancia_activa'] ?? '');
                // Un producto dado de baja que entra a una maquina es raro
                // pero no imposible: se avisa, no se bloquea.
                $producto['activo']     = (int) ($catalogo['activo'] ?? 1) === 1;
                $producto['candidatos'] = [];
                continue;
            }

            $producto['estado']                = 'sin_catalogo';
            $producto['id_producto']           = null;
            $producto['nombre']                = '';
            $producto['clave']                 = '';
            $producto['presentacion_catalogo'] = '';
            $producto['nombre_comercial']      = '';
            $producto['sustancia_catalogo']    = '';
            $producto['activo']                = true;
            $producto['candidatos']            = $this->candidatosPorSustancia(
                $producto['sustancia_activa']
            );
        }
        unset($producto);

        // Orden: primero lo que bloquea, para que salte a la vista.
        usort($productos, static function (array $a, array $b): int {
            $peso = static fn(array $p): int => $p['estado'] === 'sin_catalogo' ? 0 : 1;

            return [$peso($a), -$a['carriles']] <=> [$peso($b), -$b['carriles']];
        });

        $bloqueados = array_values(array_filter(
            $productos,
            static fn(array $p): bool => $p['estado'] === 'sin_catalogo'
        ));

        $carrilesMalos = array_values(array_filter(
            $carriles,
            static fn(array $c): bool => $c['estado_carril'] !== 'ok'
        ));

        return [
            'unidad'    => $maquina,
            'carriles'  => $carriles,
            'productos' => array_values($productos),
            'resumen'   => [
                'total_carriles'       => count($carriles),
                'total_productos'      => count($productos),
                'productos_ok'         => count($productos) - count($bloqueados),
                'productos_bloqueados' => count($bloqueados),
                'unidades_propuestas'  => array_sum(array_map(
                    static fn(array $c): int => (int) $c['capacidad_slot'],
                    $carriles
                )),
                'cabinas'              => array_values(array_unique(array_map(
                    static fn(array $c): int => (int) $c['cabina'],
                    $carriles
                ))),
                'carriles_invalidos'   => count($carrilesMalos),
            ],
            // Lo que la persona tiene que completar si o si, para que la
            // pantalla no tenga que deducirlo del estado de cada campo.
            'pendientes' => [
                'por_producto' => ['numero_lote', 'fecha_caducidad'],
                'bloquea_alta' => array_map(
                    static fn(array $p): string => (string) $p['codigo_barras'],
                    $bloqueados
                ),
                'carriles_bloquean' => array_map(
                    static fn(array $c): array => [
                        'cabina'    => (int) $c['cabina'],
                        'ubicacion' => (string) $c['ubicacion_carril'],
                        'estado'    => (string) $c['estado_carril'],
                        'motivo'    => (string) $c['motivo_carril'],
                    ],
                    $carrilesMalos
                ),
            ],
        ];
    }

    /**
     * Resuelve la unidad igual que PlanimetriaImportador -- mismas reglas y
     * mismos mensajes -- para que la pantalla falle aqui, con el Excel
     * todavia en la mano, y no a medio camino de la carga real.
     *
     * @return array<string,mixed>
     */
    private function resolverUnidad(string $numeroSerie): array
    {
        $numeroSerie = trim($numeroSerie);
        if ($numeroSerie === '') {
            throw new \RuntimeException('Falta el numero de serie de la maquina principal.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id_maquina, numero_serie, rol_maquina, id_sucursal_clinica
               FROM vendingm.maquinas WHERE numero_serie = :serial'
        );
        $stmt->execute(['serial' => $numeroSerie]);
        $maquina = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if ($maquina === false) {
            throw new \RuntimeException("Maquina con serial '{$numeroSerie}' no existe en vendingm.maquinas.");
        }
        if ((int) $maquina['rol_maquina'] !== 1) {
            throw new \RuntimeException('El serial dado corresponde a una maquina ESCLAVA. Usa el serial de la PRINCIPAL.');
        }
        if ((int) ($maquina['id_sucursal_clinica'] ?? 0) <= 0) {
            throw new \RuntimeException(
                'La maquina principal no tiene una sucursal vinculada. Edita la maquina y '
                . 'asigna su sucursal antes de cargar stock.'
            );
        }

        $idPrincipal = (int) $maquina['id_maquina'];

        $stmt = $this->pdo->prepare(
            'SELECT id_maquina, numero_serie FROM vendingm.maquinas
              WHERE id_maquina_padre = :padre AND rol_maquina = 2 AND id_estatus <> 3
              ORDER BY id_maquina'
        );
        $stmt->execute(['padre' => $idPrincipal]);
        $esclavas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        // Sin recorte: N extensiones (decision del usuario 2026-12-21).

        // cabina 1 = principal, 2 = primera esclava, 3 = segunda
        $porCabina = [1 => ['id_maquina' => $idPrincipal, 'numero_serie' => (string) $maquina['numero_serie']]];
        foreach ($esclavas as $i => $e) {
            $porCabina[$i + 2] = [
                'id_maquina'   => (int) $e['id_maquina'],
                'numero_serie' => (string) $e['numero_serie'],
            ];
        }

        foreach ($porCabina as $cabina => &$datos) {
            $datos['carriles_registrados'] = $this->carrilesRegistrados($datos['id_maquina']);
        }
        unset($datos);

        return [
            'numero_serie'        => (string) $maquina['numero_serie'],
            'id_maquina'          => $idPrincipal,
            'id_sucursal_clinica' => (int) $maquina['id_sucursal_clinica'],
            'cabinas'             => $porCabina,
        ];
    }

    /**
     * Numeros de carril que esa maquina tiene dados de alta. Es el unico dato
     * que dice de verdad en cuantos carriles se puede cargar: la plantilla
     * fisica de CarrilesFisicos es el maximo teorico, no lo que existe.
     *
     * @return list<int>
     */
    private function carrilesRegistrados(int $idMaquina): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT numero_carril FROM vendingm.carriles WHERE id_maquina = :id ORDER BY numero_carril'
        );
        $stmt->execute(['id' => $idMaquina]);
        $numeros = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $stmt->closeCursor();

        return $numeros;
    }

    /**
     * Marca cada carril del planograma con su estado frente a la maquina
     * real. Tres cosas distintas pueden ir mal, y la pantalla las trata
     * distinto porque se arreglan distinto:
     *
     *  - sin_cabina        : el planograma trae una cabina que la unidad no
     *                        tiene registrada (falta dar de alta la extension).
     *  - fuera_de_plantilla: el numero no existe ni en el maximo fisico que
     *                        conoce la app (CarrilesFisicos). El planograma
     *                        esta mal, o la plantilla de la app se quedo corta.
     *  - no_registrado     : el numero es fisicamente posible pero esa maquina
     *                        no lo tiene dado de alta -- se resuelve con
     *                        "Aplicar plantilla fisica" en la ficha de la unidad.
     *
     * @param list<array<string,mixed>> $carriles
     * @param array<string,mixed> $maquina
     * @return list<array<string,mixed>>
     */
    private function marcarCarriles(array $carriles, array $maquina): array
    {
        foreach ($carriles as &$c) {
            $cabina = (int) $c['cabina'];
            $numero = (int) $c['numero_carril'];

            $c['estado_carril']  = 'ok';
            $c['motivo_carril']  = '';
            $c['numero_local']   = null;
            $c['id_maquina']     = null;

            if (!isset($maquina['cabinas'][$cabina])) {
                $c['estado_carril'] = 'sin_cabina';
                $c['motivo_carril'] = sprintf(
                    'El planograma usa la cabina %d, pero la unidad no tiene esa extension registrada.',
                    $cabina
                );
                continue;
            }

            $unidad = $maquina['cabinas'][$cabina];
            $local  = CarrilesFisicos::normalizarNumeroCabina($numero, $cabina);

            if ($local === null) {
                $maximo = $cabina > 1 ? CarrilesFisicos::ULTIMO_EXTENSION : CarrilesFisicos::ULTIMO_PRINCIPAL;
                $c['estado_carril'] = 'fuera_de_plantilla';
                $c['motivo_carril'] = sprintf(
                    'El carril %s no existe en la plantilla fisica: la cabina %d llega hasta el %d.',
                    $c['ubicacion_carril'],
                    $cabina,
                    ($cabina - 1) * 100 + $maximo
                );
                continue;
            }

            $c['numero_local'] = $local;
            $c['id_maquina']   = $unidad['id_maquina'];

            if (!in_array($local, $unidad['carriles_registrados'], true)) {
                $c['estado_carril'] = 'no_registrado';
                $c['motivo_carril'] = sprintf(
                    'La maquina %s no tiene dado de alta el carril %d. Aplica la plantilla fisica '
                    . 'a esa unidad antes de cargar.',
                    $unidad['numero_serie'],
                    $local
                );
            }
        }
        unset($c);

        return $carriles;
    }

    /**
     * Un renglon por producto distinto (por codigo de barras), con la cuenta
     * de carriles que ocupa y la capacidad sumada -- que es la cantidad
     * propuesta por omision (decision del usuario: precargar = capacidad).
     *
     * @param list<array<string,mixed>> $carriles
     * @return list<array<string,mixed>>
     */
    private function agruparPorProducto(array $carriles): array
    {
        $porCodigo = [];
        foreach ($carriles as $c) {
            $codigo = (string) $c['codigo_barras'];
            if (!isset($porCodigo[$codigo])) {
                $porCodigo[$codigo] = [
                    'codigo_barras'    => $codigo,
                    'sustancia_activa' => (string) $c['sustancia_activa'],
                    'presentacion'     => (string) $c['presentacion'],
                    'carriles'         => 0,
                    'capacidad_total'  => 0,
                    'ubicaciones'      => [],
                ];
            }
            $porCodigo[$codigo]['carriles']++;
            $porCodigo[$codigo]['capacidad_total'] += (int) $c['capacidad_slot'];
            $porCodigo[$codigo]['ubicaciones'][] = (string) $c['ubicacion_carril'];
        }

        return array_values($porCodigo);
    }

    /** @return array<string,mixed>|null */
    private function buscarPorCodigoBarras(string $codigo): ?array
    {
        $stmt = $this->pdo->prepare(
            // Sin clave_sus a proposito: esa columna no existe en todos los
            // entornos (falta en la copia de desarrollo) y aqui no se usa.
            'SELECT TOP 1 id_producto, codigo_barras, clave, nombre, nombre_comercial,
                    sustancia_activa, presentacion, activo
               FROM vendingm.productos
              WHERE codigo_barras = :codigo
              ORDER BY id_producto'
        );
        $stmt->execute(['codigo' => $codigo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        return $fila === false ? null : $fila;
    }

    /**
     * Productos del catalogo cuyo nombre empieza por la sustancia. NO se usan
     * para resolver nada: son solo la pista que explica el bloqueo ("existe,
     * pero con otro codigo").
     *
     * @return list<array<string,mixed>>
     */
    private function candidatosPorSustancia(string $sustancia): array
    {
        $sustancia = trim($sustancia);
        if ($sustancia === '') {
            return [];
        }

        // Primera palabra: "ÁCIDO ACETILSALICÍLICO" -> "ACIDO" daria mucho
        // ruido, asi que se usa la sustancia completa, sin acentos, como
        // prefijo. EncabezadoAlias::normalizar ya sabe quitar acentos.
        $prefijo = EncabezadoAlias::normalizar($sustancia);
        if ($prefijo === '') {
            return [];
        }

        $stmt = $this->pdo->prepare(
            // COLLATE ..._CI_AI: la base esta en CP1_CI_AS, que SI distingue
            // acentos, asi que sin esto "acido%" no encontraria
            // "ACIDO ACETILSALICILICO" ni "ÁCIDO...". Medido 2026-12-21.
            'SELECT TOP ' . self::MAX_CANDIDATOS . ' id_producto, codigo_barras, clave, nombre
               FROM vendingm.productos
              WHERE nombre COLLATE SQL_Latin1_General_CP1_CI_AI LIKE :prefijo
              ORDER BY id_producto'
        );
        $stmt->execute(['prefijo' => $prefijo . '%']);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        return array_map(static fn(array $f): array => [
            'id_producto'   => (int) $f['id_producto'],
            'codigo_barras' => (string) ($f['codigo_barras'] ?? ''),
            'clave'         => (string) ($f['clave'] ?? ''),
            'nombre'        => (string) ($f['nombre'] ?? ''),
        ], $filas);
    }
}
