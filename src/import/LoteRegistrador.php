<?php
// src/Import/LoteRegistrador.php
declare(strict_types=1);

namespace App\Import;

use App\Vending\TraspasoService;
use PDO;

final class LoteRegistrador
{
    /**
     * Capacidades establecidas AUTOMÁTICAMENTE en la ÚLTIMA llamada a
     * registrar() -- solo ocurre para carriles nunca calibrados
     * (capacidad_maxima = 0), ver bloque de capacidad dentro del método. Se
     * reinicia al inicio de cada registrar() -- PlanimetriaImportador llama
     * registrar() una vez por cabina y debe leer/mezclar esto justo después
     * de cada llamada, igual que ya hace con el valor de retorno
     * ($sinTraspaso).
     *
     * @var list<array{numero_carril:int|string, capacidad_anterior:int, capacidad_nueva:int}>
     */
    private array $capacidadAjustada = [];

    /**
     * Ampliaciones de capacidad_maxima PENDIENTES en la ÚLTIMA llamada a
     * registrar() -- carril ya calibrado que recibió una carga que lo
     * excede; la carga se limitó al espacio disponible (cantidad_pendiente
     * es lo que NO se cargó) y la ampliación queda pendiente de que un
     * administrador la autorice desde la pantalla de "Cargar stock" (ver
     * public/api/autorizar_capacidad_carril.php, que reusa este mismo
     * registrar() para completar la carga UNA VEZ que ya subió
     * capacidad_maxima). No se persiste en ninguna columna nueva -- solo
     * vive en este arreglo, de aquí pasa al JSON de respuesta, y de ahí
     * el propio formulario de autorización manda de vuelta los datos que
     * necesita (numero_lote/fecha_caducidad incluidos, para no perder la
     * trazabilidad del lote real). Mismo patrón de reinicio por llamada
     * que $capacidadAjustada.
     *
     * @var list<array{id_carril:int, numero_carril:int|string, id_producto:int, numero_lote:string, fecha_caducidad:?string, cantidad_pendiente:int, capacidad_actual:int, capacidad_propuesta:int}>
     */
    private array $capacidadPendiente = [];

    /**
     * Carriles que ya estaban EXACTAMENTE en su capacidad_maxima (cero
     * espacio disponible) cuando llegó una carga nueva. Se informa como
     * detalle de lo que pasó en esa carga.
     *
     * CAMBIO 2026-11-04: antes esto era un callejón sin salida -- se
     * informaba como "estado correcto, no hay nada que decidir" y la
     * cantidad simplemente no se cargaba. En la práctica es el caso MÁS
     * común, porque capacidad_maxima se auto-calibra con la PRIMERA carga
     * (rama $capacidadMaxima === 0 de abajo): si la primera vez entraron 4
     * piezas, el carril queda con capacidad 4 y lleno, y toda carga
     * posterior cae aquí y no carga nada sin que el operador vea por qué.
     * Ahora este caso también genera una entrada en $capacidadPendiente,
     * así que se puede autorizar la ampliación igual que el recorte
     * parcial. Cada carril lleno aparece en las dos listas: aquí como
     * detalle y allá como acción pendiente.
     *
     * @var list<array{numero_carril:int|string, id_producto:int, capacidad_maxima:int, cantidad_no_cargada:int}>
     */
    private array $carrilLleno = [];

    /**
     * Folios de traspaso del ERP (tbl_ReporteTraspasoSucursalSucursal) que
     * genero esta carga, uno por lote movido.
     *
     * Hasta 2026-12-03 el folio que devuelve TraspasoService::cargarStockFisico()
     * se descartaba: el traspaso quedaba registrado en el ERP pero su numero no
     * aparecia por ningun lado, ni en la respuesta de la carga ni en pantalla.
     * Como ademas ninguna pantalla del modulo de Pedidos/CEDIS lista estos
     * folios -- todas filtran por id_PedidoCedis1, y una carga de planimetria no
     * nace de un pedido --, el movimiento era invisible de principio a fin y se
     * leia como que el traspaso no se habia hecho.
     *
     * @var list<array{folio:int, numero_carril:int|string, id_producto:int, cantidad:int, completo:bool}>
     */
    private array $foliosTraspaso = [];

    /**
     * Interruptor "cargar sin mover el ERP" (2026-12-28, pedido del usuario).
     *
     * Por que existe: el operador mete fisicamente las cajas en la maquina,
     * pero el ERP dice que la sucursal no tiene existencia, asi que el
     * traspaso no se puede hacer y el carril queda en CERO. Resultado: el
     * medicamento esta dentro y la maquina no lo ve, que es el problema que
     * se reporto. El descuadre ya existe en fisico; esto lo hace visible en
     * vez de taparlo.
     *
     * Es seguro para la contabilidad porque la dispensacion NO toca el ERP:
     * SalidaRegistrador solo escribe vendingm (carriles, lotes,
     * movimientos_salida). Cargar sin traspaso no provoca doble descuento ni
     * negativos en el ERP: deja un sobrante por regularizar en la sucursal,
     * que queda anotado en $deudaErp.
     *
     * Apagado por defecto. Solo lo encienden los endpoints, y solo para
     * administradores.
     */
    private bool $sinMoverErp = false;

    /**
     * Piezas que se cargaron al carril sin respaldo en el ERP, con todo lo
     * necesario para regularizarlas despues.
     *
     * @var list<array<string, mixed>>
     */
    private array $deudaErp = [];

    public function __construct(private PDO $pdo) {}

    public function cargarSinMoverErp(bool $activo = true): void
    {
        $this->sinMoverErp = $activo;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function obtenerDeudaErp(): array
    {
        return $this->deudaErp;
    }

    /**
     * @return list<array{numero_carril:int|string, capacidad_anterior:int, capacidad_nueva:int}>
     */
    public function obtenerCapacidadAjustada(): array
    {
        return $this->capacidadAjustada;
    }

    /**
     * @return list<array{id_carril:int, numero_carril:int|string, id_producto:int, numero_lote:string, fecha_caducidad:?string, cantidad_pendiente:int, capacidad_actual:int, capacidad_propuesta:int}>
     */
    public function obtenerCapacidadPendiente(): array
    {
        return $this->capacidadPendiente;
    }

    /**
     * @return list<array{numero_carril:int|string, id_producto:int, capacidad_maxima:int, cantidad_no_cargada:int}>
     */
    public function obtenerCarrilLleno(): array
    {
        return $this->carrilLleno;
    }

    /**
     * @return list<array{folio:int, numero_carril:int|string, id_producto:int, cantidad:int, completo:bool}>
     */
    public function obtenerFoliosTraspaso(): array
    {
        return $this->foliosTraspaso;
    }

    /**
     * Registra cada lote en vendingm.lotes/carriles como un traspaso real
     * desde $idSucursalOrigen (App\Vending\TraspasoService), no como un
     * reabastecimiento "de la nada" -- cierra la brecha de trazabilidad que
     * antes solo cubría resurtir_carril.php (Intecco): cargar stock a una
     * máquina vendingm, ya sea por Excel o por el ajuste manual de
     * Resurtir, descuenta el inventario real de una sucursal.
     *
     * El llamador es responsable de validar por adelantado (antes de leer
     * el Excel completo) que $idSucursalOrigen exista con
     * TraspasoService::verificarSucursalConfigurada() -- aquí solo se
     * valida por fila, para no tumbar el resto del lote si un producto en
     * particular no tiene mapeo a UPC o no hay existencia suficiente.
     *
     * @param array $lotes cada item: ['numero_carril'=>int,'id_producto'=>int,'numero_lote'=>string,'fecha_caducidad'=>string Y-m-d,'cantidad'=>int]
     * @return list<array{numero_carril:int|string, id_producto:int, motivo:string}> filas que NO se pudieron traspasar (y por lo tanto no se cargaron)
     */
    /**
     * $lotesDeSucursal: anotar en el carril los lotes REALES que el traspaso
     * movio, en vez del lote que venia en el Excel.
     *
     * Lo usa el abasto por Excel desde el 22/12/2026, donde el Excel ya no
     * aporta ni cantidad ni lote. Por defecto viene en false para no cambiar
     * el camino del planograma sin pedirlo -- pero OJO: ese camino tiene el
     * mismo desajuste (el ERP mueve un lote por caducidad y el carril anota
     * el del Excel), y como la dispensacion ordena por caducidad, puede
     * entregar primero el que no toca. Queda apuntado.
     */
    public function registrar(int $idMaquina, int $idReabastecimiento, array $lotes, int $idSucursalOrigen, int $idOperador, bool $lotesDeSucursal = false): array
    {
        $this->capacidadAjustada = [];
        $this->capacidadPendiente = [];
        $this->carrilLleno = [];
        $this->foliosTraspaso = [];
        // Se reinicia igual que los demas acumuladores: el importador la
        // recoge dentro del foreach de cabinas, antes de la siguiente llamada.
        $this->deudaErp = [];
        $sinTraspaso = [];

        foreach ($lotes as $l) {
            $stmt = $this->pdo->prepare(
                'SELECT id_carril FROM vendingm.carriles WHERE id_maquina = :m AND numero_carril = :c'
            );
            $stmt->execute(['m' => $idMaquina, 'c' => $l['numero_carril']]);
            $idCarril = $stmt->fetchColumn();
            if (!$idCarril) {
                continue;
            }
            $idCarril = (int) $idCarril;

            $stmtProd = $this->pdo->prepare('SELECT codigo_barras FROM vendingm.productos WHERE id_producto = :id');
            $stmtProd->execute(['id' => $l['id_producto']]);
            $codigoBarras = (string) $stmtProd->fetchColumn();

            $idProductoAlmacen = $codigoBarras !== ''
                ? TraspasoService::resolverIdProductoAlmacenPorUpc($this->pdo, $codigoBarras)
                : null;

            if ($idProductoAlmacen === null) {
                $sinTraspaso[] = [
                    'numero_carril' => $l['numero_carril'],
                    'id_producto' => $l['id_producto'],
                    'motivo' => 'El producto no tiene un código de barras mapeado al catálogo de almacén (UPC)',
                ];
                continue;
            }

            // Cantidad inválida (vacía, 0 o negativa) se descarta ANTES de
            // llamar a cargarStockFisico() -- ese método lanza
            // InvalidArgumentException si cantidad <= 0, y como el resto de
            // este bucle se deja propagar sin capturar (ver comentario de
            // abajo, por el XACT_ABORT del driver), una sola fila con
            // cantidad mala tumbaba TODO el archivo completo en vez de
            // reportarse como error de esa fila nada más. Esta validación es
            // puro PHP, antes de tocar la base de datos, así que es segura
            // de "atajar" sin arriesgar enmascarar un error real de SQL.
            $cantidadSolicitada = (int) $l['cantidad'];
            if ($cantidadSolicitada <= 0) {
                $sinTraspaso[] = [
                    'numero_carril' => $l['numero_carril'],
                    'id_producto' => $l['id_producto'],
                    'motivo' => 'Cantidad inválida en el Excel (vacía, cero o negativa) -- fila omitida',
                ];
                continue;
            }

            // Capacidad física del carril (vendingm.carriles.capacidad_maxima)
            // -- la carga NUNCA se bloquea, pero ampliar capacidad_maxima sí
            // requiere autorización explícita de un administrador (decisión
            // del usuario 2026-09-10, revisando el primer intento -- que
            // subía capacidad_maxima automáticamente -- para que la edición
            // "se mantenga en espera"). Dos casos, misma relectura FRESCA
            // aquí (no desde el SELECT de arriba, porque una fila ANTERIOR
            // de este mismo Excel puede haber cargado ya a este mismo
            // carril -- caso real visto en producción 2026-09-10):
            //   1. Carril nunca calibrado (capacidad_maxima = 0, el default
            //      de la columna): no hay nada previo que "sobrescribir",
            //      así que la primera carga real SÍ establece la capacidad
            //      máxima directamente, sin autorización (ver
            //      obtenerCapacidadAjustada()).
            //   2. Carril ya calibrado, cero espacio disponible (ya está
            //      EXACTAMENTE en su capacidad_maxima): esto es un estado
            //      esperado/correcto, no una discrepancia -- se informa
            //      nada más (ver obtenerCarrilLleno()), sin pedir
            //      autorización.
            //   3. Carril ya calibrado, cabe ALGO pero no todo: aquí sí hay
            //      una discrepancia real entre lo declarado y lo que llegó
            //      -- la carga se LIMITA al espacio que sí cabe hoy y lo
            //      que no cupo queda pendiente (ver obtenerCapacidadPendiente())
            //      -- capacidad_maxima solo cambia, y lo pendiente solo se
            //      carga, cuando un administrador lo autoriza desde la
            //      pantalla de "Cargar stock"
            //      (public/api/autorizar_capacidad_carril.php).
            $stmtCarril = $this->pdo->prepare(
                'SELECT capacidad_maxima, cantidad_actual FROM vendingm.carriles WHERE id_carril = :id'
            );
            $stmtCarril->execute(['id' => $idCarril]);
            $estadoCarril = $stmtCarril->fetch(PDO::FETCH_ASSOC);
            $capacidadMaxima = (int) ($estadoCarril['capacidad_maxima'] ?? 0);
            $cantidadActualCarril = (int) ($estadoCarril['cantidad_actual'] ?? 0);

            if ($capacidadMaxima === 0) {
                $cantidadResultante = $cantidadActualCarril + $cantidadSolicitada;
                $updCap = $this->pdo->prepare(
                    'UPDATE vendingm.carriles SET capacidad_maxima = :cap WHERE id_carril = :id'
                );
                $updCap->execute(['cap' => $cantidadResultante, 'id' => $idCarril]);
                $this->capacidadAjustada[] = [
                    'numero_carril' => $l['numero_carril'],
                    'capacidad_anterior' => 0,
                    'capacidad_nueva' => $cantidadResultante,
                ];
            } else {
                $espacioDisponible = $capacidadMaxima - $cantidadActualCarril;

                if ($espacioDisponible <= 0) {
                    $this->carrilLleno[] = [
                        'numero_carril' => $l['numero_carril'],
                        'id_producto' => $l['id_producto'],
                        'capacidad_maxima' => $capacidadMaxima,
                        'cantidad_no_cargada' => $cantidadSolicitada,
                    ];
                    // Carril sin un solo hueco: se ofrece ampliar la
                    // capacidad para que quepa TODO lo que traía el Excel.
                    // Sin esto, la carga terminaba en silencio con cero
                    // piezas movidas (ver comentario de $carrilLleno).
                    $this->capacidadPendiente[] = [
                        'id_carril' => $idCarril,
                        'numero_carril' => $l['numero_carril'],
                        'id_producto' => $l['id_producto'],
                        'numero_lote' => $l['numero_lote'],
                        'fecha_caducidad' => $l['fecha_caducidad'],
                        'cantidad_pendiente' => $cantidadSolicitada,
                        'capacidad_actual' => $capacidadMaxima,
                        'capacidad_propuesta' => $capacidadMaxima + $cantidadSolicitada,
                    ];
                    continue;
                }

                if ($cantidadSolicitada > $espacioDisponible) {
                    $cantidadOriginal = $cantidadSolicitada;
                    $cantidadSolicitada = $espacioDisponible;
                    $cantidadPendiente = $cantidadOriginal - $cantidadSolicitada;

                    $this->capacidadPendiente[] = [
                        'id_carril' => $idCarril,
                        'numero_carril' => $l['numero_carril'],
                        'id_producto' => $l['id_producto'],
                        'numero_lote' => $l['numero_lote'],
                        'fecha_caducidad' => $l['fecha_caducidad'],
                        'cantidad_pendiente' => $cantidadPendiente,
                        'capacidad_actual' => $capacidadMaxima,
                        'capacidad_propuesta' => $capacidadMaxima + $cantidadPendiente,
                    ];
                    $sinTraspaso[] = [
                        'numero_carril' => $l['numero_carril'],
                        'id_producto' => $l['id_producto'],
                        'motivo' => "Cantidad limitada de {$cantidadOriginal} a {$cantidadSolicitada} (capacidad máxima actual: {$capacidadMaxima}) -- {$cantidadPendiente} unidad(es) pendientes de autorización",
                    ];
                }
            }

            // Cargar stock a vendingm es un traspaso real completo en una
            // sola llamada (ver comentario de clase de TraspasoService):
            // descuenta FIFO directo de la sucursal real Y acredita a su
            // sucursal virtual, sin depender de que esta última ya tenga
            // existencia previa.
            //
            // Sin SAVE TRANSACTION/ROLLBACK TRANSACTION a propósito (se
            // usó antes, pero no sirve con este driver): el driver SQL
            // Server que usa esta conexión corre con XACT_ABORT ON de
            // forma implícita, así que un error SQL genuino dentro de
            // cargarStockFisico() tumba TODA la transacción externa, no
            // solo un savepoint -- intentar "aislar" el fallo con un
            // ROLLBACK TRANSACTION ahí solo producía un segundo error
            // ("There is no active transaction") que tapaba el real. Por
            // eso "existencia insuficiente" NO lanza (ver
            // TraspasoService::cargarStockFisico(), devuelve
            // completo:false) -- solo una excepción genuina llega aquí, y
            // se deja propagar sin capturarla: aborta toda la carga con
            // el error real y claro, en vez de fingir que un lote se
            // puede recuperar cuando el motor de base de datos ya decidió
            // que no.
            $resultado = TraspasoService::cargarStockFisico(
                $this->pdo, $idProductoAlmacen, $cantidadSolicitada, $idSucursalOrigen, $idOperador,
                "Carga Excel: maquina {$idMaquina}, carril {$l['numero_carril']}, reabastecimiento {$idReabastecimiento}"
            );

            // El folio se guarda aunque el traspaso haya quedado incompleto:
            // el movimiento parcial existe en el ERP y tiene que poder
            // rastrearse igual.
            if (!empty($resultado['id_traspaso'])) {
                $this->foliosTraspaso[] = [
                    'folio'         => (int) $resultado['id_traspaso'],
                    'numero_carril' => $l['numero_carril'],
                    'id_producto'   => (int) $l['id_producto'],
                    'cantidad'      => (int) $resultado['cantidad_movida'],
                    'completo'      => (bool) $resultado['completo'],
                ];
            }

            $cantidadACargar = $resultado['cantidad_movida'];

            // Interruptor "sin mover el ERP": el traspaso no cubrio lo pedido
            // (ni una pieza, o solo una parte), pero el producto SI esta
            // fisicamente en la maquina. Se carga lo que el Excel pide --
            // nunca mas de lo que cabe, porque $cantidadSolicitada ya viene
            // recortada por la capacidad del carril -- y la diferencia queda
            // anotada como deuda con el ERP, con lote y caducidad, para poder
            // regularizarla. Ver $sinMoverErp.
            if ($this->sinMoverErp && $cantidadACargar < $cantidadSolicitada) {
                $this->deudaErp[] = [
                    'numero_carril'         => $l['numero_carril'],
                    'id_producto'           => (int) $l['id_producto'],
                    'codigo_barras'         => (string) ($l['codigo_barras'] ?? ''),
                    'numero_lote'           => (string) $l['numero_lote'],
                    'fecha_caducidad'       => $l['fecha_caducidad'],
                    'cantidad_cargada'      => (int) $cantidadSolicitada,
                    'cantidad_traspasada'   => (int) $cantidadACargar,
                    'cantidad_sin_respaldo' => (int) ($cantidadSolicitada - $cantidadACargar),
                ];
                $cantidadACargar = $cantidadSolicitada;
            }

            if ($cantidadACargar <= 0) {
                $sinTraspaso[] = [
                    'numero_carril' => $l['numero_carril'],
                    'id_producto' => $l['id_producto'],
                    'motivo' => 'Sin existencia en la sucursal para traspasar este producto',
                ];
                continue;
            }

            // Solo se carga a vendingm exactamente lo que sí se traspasó de
            // verdad (puede ser menos que lo solicitado si el traspaso
            // quedó incompleto) -- así el lote nunca refleja más stock del
            // que realmente salió de la sucursal.
            //
            // numero_lote se recorta al ancho REAL de la columna (ver
            // AnchoColumnas) -- este INSERT corre DESPUÉS de que
            // cargarStockFisico() ya ejecutó el traspaso real (descontó la
            // sucursal); si truena aquí sin protección, el XACT_ABORT
            // implícito del driver revierte TODA la transacción externa de
            // PlanimetriaImportador -- incluyendo traspasos de filas
            // anteriores que sí habían salido bien. Mismo bug (SQLSTATE
            // 22001) ya visto en CatalogoUpserter/StagingLoader, aquí
            // faltaba cubrirlo. Bug real detectado 2026-09-10.
            // QUE LOTES SE ANOTAN EN EL CARRIL.
            //
            // Con $lotesDeSucursal, los que el traspaso movio de verdad: su
            // numero y su caducidad reales, por orden de caducidad. Un
            // renglon puede quedar partido en varios, que es lo que la
            // sucursal entrego. Sin la opcion, el unico lote del Excel, como
            // siempre.
            $aAnotar = [];
            if ($lotesDeSucursal && !empty($resultado['lotes_movidos'])) {
                foreach ($resultado['lotes_movidos'] as $m) {
                    $aAnotar[] = [
                        'lote'      => (string) $m['lote'],
                        'caducidad' => (string) $m['caducidad'],
                        'cantidad'  => (int) $m['cantidad'],
                    ];
                }
            } else {
                $aAnotar[] = [
                    'lote'      => (string) $l['numero_lote'],
                    'caducidad' => (string) $l['fecha_caducidad'],
                    'cantidad'  => $cantidadACargar,
                ];
            }

            $ins = $this->pdo->prepare(
                'INSERT INTO vendingm.lotes
                (id_carril, id_producto, numero_lote, fecha_caducidad, cantidad_inicial, cantidad_actual, id_reabastecimiento)
                OUTPUT INSERTED.id_lote
                VALUES (:carril, :producto, :lote, :caducidad, :cantidadInicial, :cantidadActual, :idr)'
            );
            $idLote = 0;
            foreach ($aAnotar as $a) {
                if ($a['cantidad'] <= 0) {
                    continue;
                }
                $ins->execute([
                    'carril'          => $idCarril,
                    'producto'        => $l['id_producto'],
                    'lote'            => $this->limitarColumna('numero_lote', $a['lote'], 50),
                    'caducidad'       => $a['caducidad'],
                    'cantidadInicial' => $a['cantidad'],
                    'cantidadActual'  => $a['cantidad'],
                    'idr'             => $idReabastecimiento,
                ]);
                // SIEMPRE se consume el OUTPUT, aunque ya tengamos el id que
                // nos interesa: dejar un resultado sin leer hace que el
                // siguiente execute() del mismo statement truene con
                // "pending result set" en SQL Server. Se guarda el PRIMERO,
                // que es el de caducidad mas proxima (los lotes vienen en ese
                // orden) y por tanto el que deberia salir antes del carril.
                $nuevo = (int) $ins->fetchColumn();
                $ins->closeCursor();
                if ($idLote === 0) {
                    $idLote = $nuevo;
                }
            }

            $upd = $this->pdo->prepare(
                'UPDATE vendingm.carriles
                 SET cantidad_actual = cantidad_actual + :cant,
                     id_lote_actual = :idLote,
                     fecha_actualizacion = SYSDATETIME()
                 WHERE id_carril = :id'
            );
            $upd->execute(['cant' => $cantidadACargar, 'idLote' => $idLote, 'id' => $idCarril]);

            if (!$resultado['completo']) {
                $sinTraspaso[] = [
                    'numero_carril' => $l['numero_carril'],
                    'id_producto' => $l['id_producto'],
                    'motivo' => "Traspaso parcial: se cargaron {$cantidadACargar} de {$l['cantidad']} solicitadas (sin existencia suficiente en la sucursal)",
                ];
            }
        }

        return $sinTraspaso;
    }

    /**
     * Recorta $valor al ancho real de $columna en vendingm.lotes (leído de
     * INFORMATION_SCHEMA vía AnchoColumnas); si no se pudo leer el esquema
     * real, usa $maxCaracteresDefecto.
     */
    private function limitarColumna(string $columna, string $valor, int $maxCaracteresDefecto): string
    {
        $anchos = AnchoColumnas::obtener($this->pdo, 'vendingm', 'lotes');
        $max = $anchos[$columna] ?? $maxCaracteresDefecto;
        return mb_substr($valor, 0, $max, 'UTF-8');
    }
}
