<?php
// src/Import/PlanimetriaImportador.php
declare(strict_types=1);

namespace App\Import;

use App\Catalogo\ProductoCatalogo;
use App\Maquinas\CarrilesFisicos;
use App\Vending\TraspasoService;
use PDO;

/**
 * Orquesta el flujo completo de importación de planimetría/stock desde un
 * Excel para una máquina principal (y su esclava, si tiene). Es usado tanto
 * por el script de consola (scripts/importar_planimetria.php) como por el
 * endpoint web (public/api/maquina_importar_stock.php), para no duplicar
 * la lógica en dos lugares.
 */
final class PlanimetriaImportador
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{
     *   id_reabastecimiento:int,
     *   id_maquina_principal:int,
     *   id_maquina_esclava:?int,
     *   filas_leidas:int,
     *   no_asignados:array,
     *   carriles:array,
     *   sin_fecha:array,
     *   sin_carril:array,
     *   sin_traspaso:array,
     *   folios_traspaso:array,
     *   errores:array
     * }
     */
    public function importar(
        string $rutaExcel,
        string $numeroSerialPrincipal,
        string $usuario = 'sistema',
        ?int $idOperador = null,
        ?string $nombreArchivoOriginal = null,
        ?int $idUsuario = null,
        // 2026-12-28: carga el carril aunque la sucursal no tenga existencia
        // en el ERP, y anota la diferencia como deuda. Solo lo encienden los
        // endpoints, y solo para administradores.
        bool $sinMoverErp = false
    ): array
    {
        if (!file_exists($rutaExcel)) {
            throw new \RuntimeException("Archivo no encontrado: {$rutaExcel}");
        }

        // Asegura que "clave" (Cuadro Básico/CIS) exista en vendingm.productos
        // y en el staging antes de leer/escribir nada -- decisión del
        // usuario 2026-09-09 (clave pasa a ser la llave de identidad del
        // catálogo, ver CatalogoUpserter).
        ProductoCatalogo::asegurarColumnas($this->pdo);
        (new StagingLoader($this->pdo))->asegurarColumnas();
        $historial = new PlanimetriaHistorial($this->pdo);
        $historial->asegurarEsquema();
        $nombreArchivoOriginal = trim((string) ($nombreArchivoOriginal ?: basename($rutaExcel)));

        // 1. Resolver máquina principal y su esclava (si existe)
        $stmt = $this->pdo->prepare(
            'SELECT id_maquina, rol_maquina, id_sucursal_clinica FROM vendingm.maquinas WHERE numero_serie = :serial'
        );
        $stmt->execute(['serial' => $numeroSerialPrincipal]);
        $maquina = $stmt->fetch();

        if (!$maquina) {
            throw new \RuntimeException("Máquina con serial '{$numeroSerialPrincipal}' no existe en vendingm.maquinas.");
        }
        if ((int) $maquina['rol_maquina'] !== 1) {
            throw new \RuntimeException('El serial dado corresponde a una máquina ESCLAVA. Usa el serial de la PRINCIPAL.');
        }
        $idMaquinaPrincipal = (int) $maquina['id_maquina'];
        $idSucursalOrigen = (int) ($maquina['id_sucursal_clinica'] ?? 0);
        if ($idSucursalOrigen <= 0) {
            throw new \RuntimeException('La máquina principal no tiene una sucursal vinculada. Edita la máquina y asigna su sucursal antes de cargar stock.');
        }
        // Cargar stock es un traspaso real DIRECTO desde la sucursal (un
        // solo salto, sin sucursal virtual intermedia -- confirmado con el
        // usuario 2026-08-27), así que no hace falta pre-validar que exista
        // una sucursal virtual configurada.
        $idOperador = $idOperador ?: TraspasoService::ID_OPERADOR_VENDING;

        // 2026-12-21: antes esto era un fetchColumn(), o sea UNA sola
        // secundaria, y el mapa cabina->maquina era el literal
        // [1 => principal, 2 => esclava]. El parque ya tiene una unidad de
        // tres cabinas y el diseno de la base la soporta (varias filas con
        // el mismo id_maquina_padre), asi que las filas de la cabina 3 no
        // tenian maquina a donde ir: se perdian sin error.
        //
        // La cabina N es la N-1 esima secundaria POR ORDEN DE ALTA
        // (id_maquina ascendente), que es el unico criterio estable que hay
        // en vendingm.maquinas -- no existe una columna que declare la
        // posicion. El Excel sigue mandando: su columna Cabina dice 1, 2,
        // 3..., y aqui solo se traduce ese numero a una maquina.
        // Si alguna vez el orden fisico no coincide con el de alta, hace
        // falta esa columna; mientras tanto el alta es el orden.
        $stmt = $this->pdo->prepare(
            'SELECT id_maquina FROM vendingm.maquinas
              WHERE id_maquina_padre = :padre AND rol_maquina = 2
              ORDER BY id_maquina'
        );
        $stmt->execute(['padre' => $idMaquinaPrincipal]);
        $secundarias = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));

        // cabina 1 = principal, cabina 2 = primera secundaria, y asi.
        $maquinasPorCabina = [1 => $idMaquinaPrincipal];
        foreach ($secundarias as $i => $idSecundaria) {
            $maquinasPorCabina[$i + 2] = $idSecundaria;
        }

        // Se conserva para el valor de retorno y para la cabecera del
        // historial, que siguen hablando de "la esclava" en singular.
        $idMaquinaEsclava = $secundarias[0] ?? null;

        // 1.5 Verificar POR ADELANTADO que no haya un inventario cíclico
        // abierto. Antes esto solo se comprobaba dentro del primer traspaso
        // real, o sea en la fila N y con staging/catálogo/carriles ya
        // escritos; y si todas las cantidades venían en 0 no se comprobaba
        // nunca, porque esas filas se descartan antes de llegar al traspaso.
        // Caso real 2026-11-04: el admin veía "no carga la cantidad" sin
        // ningún error, y recién al reintentar con cantidades buenas salía
        // el mensaje del cíclico. Mejor fallar aquí, antes de tocar nada.
        TraspasoService::verificarCargaStockPosible($this->pdo, $idSucursalOrigen);

        // 2. Leer Excel
        $reader = new ExcelPlanimetriaReader();
        $filas = $reader->leer($rutaExcel);
        if (count($filas) === 0) {
            throw new \RuntimeException('El Excel no tiene filas válidas.');
        }

        // 2.5 Red de seguridad: un archivo donde NINGUNA fila trae cantidad
        // es un archivo mal armado, no una carga vacía legítima. Sin esto,
        // LoteRegistrador descarta fila por fila con "Cantidad inválida en
        // el Excel" y el endpoint responde ok:true -- el admin ve la carga
        // como exitosa y el stock en cero. El guard de columnas duplicadas
        // de ExcelPlanimetriaReader ya cubre la causa conocida
        // ("CANTIDAD" + "STOCK"); esto atrapa cualquier otra (celdas de
        // texto, columna correcta pero vacía, etc.).
        $totalCantidad = 0;
        foreach ($filas as $f) {
            $totalCantidad += (int) ($f['cantidad'] ?? 0);
        }
        if ($totalCantidad <= 0) {
            throw new \RuntimeException(
                'El Excel se leyó (' . count($filas) . ' filas) pero ninguna trae cantidad mayor a cero. '
                . 'Revisa la columna Cantidad/Stock: que tenga números (no texto) y que no haya dos columnas '
                . 'de cantidad en el mismo archivo. No se cargó nada.'
            );
        }

        // 2.6 Cuadre por carril: "stock MOSI" declara el total del carril y
        // 'Stock Actual' trae las piezas de cada lote. Si la suma de los lotes
        // no llega al total declarado, al Excel le falta un lote y ese carril
        // quedara corto en sistema con producto dentro de la maquina -- que es
        // justo el problema que se reporto. NO bloquea: se avisa y el resto
        // del archivo carga igual (decision del usuario, 2026-12-28).
        $descuadres = self::detectarDescuadres($filas);

        // 3. Staging
        // 3-7. Todo lo que escribe en BD se ejecuta en una sola transacción
        // -- LoteRegistrador::registrar() (paso 6) necesita una transacción
        // ya abierta para poder usar SAVE TRANSACTION por lote (savepoint
        // para no perder el resto del lote si un solo producto falla). Sin
        // esta transacción exterior, SAVE TRANSACTION truena con "Cannot
        // issue SAVE TRANSACTION when there is no active transaction".
        $this->pdo->beginTransaction();
        try {
            $loader = new StagingLoader($this->pdo);
            $idReabastecimiento = $loader->crearReabastecimiento($nombreArchivoOriginal, $usuario);
            $loader->insertarFilas($idReabastecimiento, $filas);

            // 4. Upsert a catálogo de productos
            $idCategoriaDef = $this->obtenerOCrearCategoriaSinClasificar();
            $upserter = new CatalogoUpserter($this->pdo);
            $upserter->procesar($idReabastecimiento, $idCategoriaDef);

            // 4.5 Ajustar cuántos carriles tiene la máquina a lo que declara
            // esta planimetría: si trae más, se agregan; si trae menos, se
            // retiran. Va ANTES del paso 5 porque un carril recién agregado
            // tiene que existir para que AsignadorCarriles pueda asignarle
            // producto; si se hiciera después, toda la ampliación saldría
            // reportada como "no asignado" en la misma carga que la creó.
            $reconciliacion = (new ReconciliadorCarriles($this->pdo))->reconciliar(
                $filas,
                $maquinasPorCabina
            );

            // 5. Asignar carriles (vendingm.carriles.id_producto) desde staging.
            // Se llama una vez por cabina: cabina=1 para la principal, cabina=2
            // para la esclava (si existe). AsignadorCarriles::asignar() aplica
            // internamente el -100 al numero_carril cuando cabina=2.
            $asignador = new AsignadorCarriles($this->pdo);
            $noAsignados = [];
            foreach ($maquinasPorCabina as $cabina => $idMaquina) {
                $noAsignados = array_merge(
                    $noAsignados,
                    $asignador->asignar($idReabastecimiento, $idMaquina, (int) $cabina)
                );
            }

            // 6. Registrar lotes (cantidad_actual + fecha_caducidad reales).
            // Igual que en el paso 5, se procesa por separado cada cabina para
            // poder aplicar la conversión de numero_carril de la esclava y para
            // seguir reportando sin_fecha / sin_carril de cada una.
            $registrador = new LoteRegistrador($this->pdo);
            $registrador->cargarSinMoverErp($sinMoverErp);
            $deudaErp = [];
            $sinFecha = [];
            $sinCarril = [];
            $sinTraspaso = [];
            $capacidadAjustada = [];
            $capacidadPendiente = [];
            $carrilLleno = [];
            $foliosTraspaso = [];

            foreach ($maquinasPorCabina as $cabina => $idMaquina) {
                if ($idMaquina === null) {
                    continue;
                }

                [$lotesConFecha, $sinFechaC] = $this->separarLotesSinFecha(
                    $this->construirLotesDesdeStaging($idReabastecimiento, $cabina),
                    $cabina
                );
                [$lotesConCarril, $sinCarrilC] = $this->separarLotesSinCarril($lotesConFecha, $idMaquina);

                $sinTraspaso = array_merge(
                    $sinTraspaso,
                    $registrador->registrar($idMaquina, $idReabastecimiento, $lotesConCarril, $idSucursalOrigen, $idOperador)
                );
                // Ajustes de capacidad_maxima auto-calibrados en ESTA llamada
                // (ver LoteRegistrador::registrar()) -- hay que leerlos justo
                // aquí, antes de la siguiente iteración del foreach (cabina
                // esclava), porque registrar() los reinicia en cada llamada.
                $capacidadAjustada = array_merge($capacidadAjustada, $registrador->obtenerCapacidadAjustada());
                $capacidadPendiente = array_merge($capacidadPendiente, $registrador->obtenerCapacidadPendiente());
                $carrilLleno = array_merge($carrilLleno, $registrador->obtenerCarrilLleno());
                $foliosTraspaso = array_merge($foliosTraspaso, $registrador->obtenerFoliosTraspaso());
                $deudaErp = array_merge($deudaErp, $registrador->obtenerDeudaErp());

                $sinFecha = array_merge($sinFecha, $sinFechaC);
                $sinCarril = array_merge($sinCarril, $sinCarrilC);
            }

            // 6.5 Actualizar fecha de último mantenimiento/carga (todas las cabinas)
            $idsAActualizar = array_filter($maquinasPorCabina);
            $stmtFecha = $this->pdo->prepare(
                'UPDATE vendingm.maquinas SET fecha_ultimo_mantenimiento = SYSDATETIME() WHERE id_maquina = :id'
            );
            foreach ($idsAActualizar as $id) {
                $stmtFecha->execute(['id' => $id]);
            }

            // 7. Errores reportados en staging
            $stmt = $this->pdo->prepare(
                'SELECT id_staging, codigo_barras, error_procesamiento
                 FROM vendingm.staging_productos_excel
                 WHERE id_reabastecimiento = :idr AND error_procesamiento IS NOT NULL'
            );
            $stmt->execute(['idr' => $idReabastecimiento]);
            $errores = $stmt->fetchAll();

            // Snapshot inmutable de lo que el Excel esperaba por carril. Es
            // la base para comparar después contra el stock vivo.
            $idCargaPlanimetria = $historial->registrar(
                $idReabastecimiento,
                $idMaquinaPrincipal,
                $idMaquinaEsclava,
                $nombreArchivoOriginal,
                $usuario,
                $idUsuario,
                $maquinasPorCabina
            );

            $this->pdo->commit();
        } catch (\Throwable $e) {
            // El driver SQL Server de esta conexión corre con XACT_ABORT ON
            // de forma implícita: un error SQL genuino ya tumbó la
            // transacción del lado del motor antes de llegar aquí, aunque
            // $this->pdo->inTransaction() (que solo refleja el estado del
            // lado de PHP) todavía diga true. Intentar rollBack() en ese
            // caso lanza una SEGUNDA excepción ("There is no active
            // transaction") que tapa la real -- se descarta esa segunda
            // excepción a propósito y se relanza siempre la original.
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorado: la transacción ya no existía del lado del
                    // motor. $e (la excepción original) es la que importa.
                }
            }
            throw $e;
        }

        return [
            'id_reabastecimiento'  => $idReabastecimiento,
            'id_carga_planimetria' => $idCargaPlanimetria,
            'id_maquina_principal' => $idMaquinaPrincipal,
            'id_maquina_esclava'   => $idMaquinaEsclava,
            'filas_leidas'         => count($filas),
            'no_asignados'         => $noAsignados,
            // Altas/bajas de carriles aplicadas por esta carga -- ver
            // ReconciliadorCarriles.
            'carriles'             => $reconciliacion,
            'sin_fecha'            => $sinFecha,
            'sin_carril'           => $sinCarril,
            'sin_traspaso'         => $sinTraspaso,
            // Carriles donde la suma de los lotes no coincide con el total que
            // el Excel declara en "stock MOSI" -- ver detectarDescuadres().
            'descuadres'           => $descuadres,
            // Piezas cargadas al carril sin respaldo en el ERP (interruptor
            // "sin mover el ERP") -- ver LoteRegistrador::$deudaErp.
            'deuda_erp'            => $deudaErp,
            'capacidad_ajustada'   => $capacidadAjustada,
            'capacidad_pendiente'  => $capacidadPendiente,
            'carril_lleno'         => $carrilLleno,
            // Folios del ERP generados por esta carga -- ver
            // LoteRegistrador::$foliosTraspaso.
            'folios_traspaso'      => $foliosTraspaso,
            'errores'              => $errores,
        ];
    }

    /**
     * Compara, carril por carril, la suma de las piezas de cada lote
     * ('cantidad', columna "Stock Actual") contra el total que el Excel
     * declara para ese carril ('total_carril', columna "stock MOSI").
     *
     * Solo mira los carriles donde el Excel declara un total: si la columna no
     * viene, no hay nada contra que comparar y el carril no se reporta.
     *
     * Caso real (Tepeapulco, 2026-12-28): el carril 025 traia un solo lote de
     * 4 piezas y declaraba 8. Faltaba un lote en el archivo.
     *
     * @param array<int, array<string, mixed>> $filas
     * @return list<array<string, mixed>>
     */
    private static function detectarDescuadres(array $filas): array
    {
        $porCarril = [];

        foreach ($filas as $f) {
            $declarado = $f['total_carril'] ?? null;
            if ($declarado === null) {
                continue;
            }
            $cabina    = (int) ($f['cabina'] ?? 1);
            $ubicacion = trim((string) ($f['ubicacion_carril'] ?? ''));
            if ($ubicacion === '') {
                continue;
            }
            $llave = $cabina . '|' . $ubicacion;

            if (!isset($porCarril[$llave])) {
                $porCarril[$llave] = [
                    'cabina'             => $cabina,
                    'ubicacion_carril'   => $ubicacion,
                    'nombre'             => trim((string) ($f['nombre'] ?? '')),
                    'codigo_barras'      => trim((string) ($f['codigo_barras'] ?? '')),
                    'total_declarado'    => (int) $declarado,
                    'suma_lotes'         => 0,
                    'lotes'              => 0,
                    'total_inconsistente' => false,
                ];
            } elseif ((int) $declarado !== $porCarril[$llave]['total_declarado']) {
                // Dos filas del mismo carril declaran totales distintos: el
                // archivo se contradice a si mismo y hay que mirarlo igual.
                $porCarril[$llave]['total_inconsistente'] = true;
            }

            $porCarril[$llave]['suma_lotes'] += (int) ($f['cantidad'] ?? 0);
            $porCarril[$llave]['lotes']++;
        }

        $descuadres = [];
        foreach ($porCarril as $c) {
            if (!$c['total_inconsistente'] && $c['suma_lotes'] === $c['total_declarado']) {
                continue;
            }
            $c['diferencia'] = $c['total_declarado'] - $c['suma_lotes'];
            $descuadres[] = $c;
        }

        return $descuadres;
    }

    /**
     * Arma el arreglo de lotes esperado por LoteRegistrador::registrar()
     * a partir de staging ya procesado sin error. Usa directamente
     * s.id_producto (lo que CatalogoUpserter::procesar() ya resolvió por
     * clave o por codigo_barras y guardó en staging) -- ya no vuelve a
     * cruzar por codigo_barras contra vendingm.productos, porque eso
     * fallaba para filas sin codigo_barras (Excel "solo stock" que confía
     * en la clave). Decisión del usuario 2026-09-09. Filtra por cabina
     * (1=principal, 2=esclava).
     *
     * @return array<int, array{codigo_barras:string, id_producto:int, numero_carril_raw:string, numero_lote:string, fecha_caducidad:?string, cantidad:int}>
     */
    private function construirLotesDesdeStaging(int $idReabastecimiento, int $cabina): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.codigo_barras, s.ubicacion_carril, s.numero_lote, s.fecha_caducidad, s.cantidad, s.id_producto
             FROM vendingm.staging_productos_excel s
             WHERE s.id_reabastecimiento = :idr
               AND s.procesado = 1
               AND s.error_procesamiento IS NULL
               AND s.id_producto IS NOT NULL
               AND s.cabina = :cabina'
        );
        $stmt->execute(['idr' => $idReabastecimiento, 'cabina' => $cabina]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(fn (array $f) => [
            'codigo_barras'     => $f['codigo_barras'],
            'id_producto'       => (int) $f['id_producto'],
            'numero_carril_raw' => (string) $f['ubicacion_carril'],
            'numero_lote'       => $f['numero_lote'],
            'fecha_caducidad'   => $f['fecha_caducidad'] ?: null,
            'cantidad'          => (int) $f['cantidad'],
        ], $filas);
    }

    /**
     * Separa las filas sin fecha_caducidad válida (LoteRegistrador no las
     * puede insertar) del resto, ya con numero_carril convertido a int.
     * Si cabina=2, aplica el -100 correspondiente a los carriles de la
     * esclava (101-158 -> 1-58).
     *
     * @return array{0: array, 1: array} [lotesConFecha, sinFecha]
     */
    private function separarLotesSinFecha(array $filas, int $cabina): array
    {
        $lotes = [];
        $sinFecha = [];

        foreach ($filas as $f) {
            if (empty($f['fecha_caducidad'])) {
                $sinFecha[] = ['codigo_barras' => $f['codigo_barras']];
                continue;
            }

            // No usar filter_var(FILTER_VALIDATE_INT) aquí: rechaza strings
            // con cero a la izquierda (ej. "001") por ambigüedad con
            // notación octal -- exactamente el formato real de los
            // carriles en el Excel, rechazaba el 100% de las filas. Mismo
            // criterio que ExcelPlanimetriaReader::convertirCarril()/
            // AsignadorCarriles::asignar(). Bug real detectado 2026-09-10.
            $textoCarril = trim((string) $f['numero_carril_raw']);
            $numeroCarril = ($textoCarril !== '' && ctype_digit($textoCarril)) ? (int) $textoCarril : false;
            if ($numeroCarril === false || $numeroCarril <= 0) {
                // Sin carril numérico interpretable: se reporta junto con
                // "sin_carril" más adelante (mismo criterio que AsignadorCarriles).
                $lotes[] = $f + ['numero_carril' => null];
                continue;
            }

            if ($cabina === 2 && $numeroCarril > 58) {
                $numeroCarril -= 100;
            }

            if (!CarrilesFisicos::esNumeroValido($numeroCarril, PHP_INT_MAX)) {
                $lotes[] = $f + ['numero_carril' => null];
                continue;
            }

            $lotes[] = $f + ['numero_carril' => $numeroCarril];
        }

        return [$lotes, $sinFecha];
    }

    /**
     * Verifica contra vendingm.carriles cuáles numero_carril existen
     * realmente para $idMaquina, ya que LoteRegistrador::registrar()
     * descarta en silencio (continue) los que no encuentra.
     *
     * @return array{0: array, 1: array} [lotesListosParaRegistrar, sinCarril]
     */
    private function separarLotesSinCarril(array $lotes, int $idMaquina): array
    {
        $numeros = array_unique(array_filter(array_column($lotes, 'numero_carril'), fn ($n) => $n !== null));

        $existentes = [];
        if ($numeros) {
            $placeholders = implode(',', array_fill(0, count($numeros), '?'));
            $stmt = $this->pdo->prepare(
                "SELECT numero_carril FROM vendingm.carriles WHERE id_maquina = ? AND numero_carril IN ({$placeholders})"
            );
            $stmt->execute(array_merge([$idMaquina], array_values($numeros)));
            $existentes = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        }

        $listos = [];
        $sinCarril = [];

        foreach ($lotes as $l) {
            if ($l['numero_carril'] !== null && isset($existentes[$l['numero_carril']])) {
                $listos[] = [
                    'numero_carril'   => $l['numero_carril'],
                    'id_producto'     => $l['id_producto'],
                    'numero_lote'     => $l['numero_lote'],
                    'fecha_caducidad' => $l['fecha_caducidad'],
                    'cantidad'        => $l['cantidad'],
                ];
            } else {
                $sinCarril[] = [
                    'id_producto'   => $l['id_producto'],
                    'numero_carril' => $l['numero_carril'] ?? $l['numero_carril_raw'],
                ];
            }
        }

        return [$listos, $sinCarril];
    }

    /**
     * Busca la categoría "Sin clasificar" por nombre; si no existe, la crea.
     */
    private function obtenerOCrearCategoriaSinClasificar(): int
    {
        $nombre = 'Sin clasificar';

        $stmt = $this->pdo->prepare(
            'SELECT id_categoria FROM vendingm.categorias_producto WHERE nombre = :nombre'
        );
        $stmt->execute(['nombre' => $nombre]);
        $id = $stmt->fetchColumn();

        if ($id !== false) {
            return (int) $id;
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO vendingm.categorias_producto
             (nombre, requiere_receta, es_control_especial, activo)
             OUTPUT INSERTED.id_categoria
             VALUES (:nombre, 0, 0, 1)'
        );
        $ins->execute(['nombre' => $nombre]);
        return (int) $ins->fetchColumn();
    }
}
