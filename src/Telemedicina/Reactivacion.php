<?php
declare(strict_types=1);

namespace App\Telemedicina;

use PDO;
use RuntimeException;

/**
 * Reactivacion de una cabina que perdio su token, autorizada desde el panel.
 *
 * El problema que resuelve: una MOSI sin token no puede llamar a ningun
 * endpoint autenticado, asi que el panel no le puede "mandar" nada -- la cabina
 * vive detras del NAT de la clinica y nadie la puede alcanzar desde fuera. La
 * unica direccion que funciona es la contraria: la cabina pregunta, y el
 * servidor le contesta si alguien le dio permiso.
 *
 * De ahi la forma de esto. Lo que se guarda en la base es un PERMISO con fecha
 * de caducidad -- "esta cabina puede pedir token hasta tal hora" -- y nada mas.
 * Aqui no hay ningun codigo ni token en claro guardado: el codigo se genera en
 * el instante de la entrega, viaja una sola vez por la respuesta, y la base solo
 * conserva su hash, igual que en la activacion normal. Si alguien lee esta tabla
 * no se lleva nada con lo que activar una cabina.
 *
 * La ventana se cierra sola de tres maneras: cuando caduca, cuando la cabina
 * consigue activarse de verdad (MosiApi::activar la apaga), o cuando un
 * administrador la cancela. Nunca se queda abierta "por si acaso".
 *
 * El modelo es el mismo que ya usan las maquinas de vending con
 * permitir_reactivacion, con tres cerrojos de mas que alli no existen: caduca,
 * exige que coincidan numero de serie Y cliente, y deja escrito desde que
 * dispositivo e IP se recogio.
 */
final class Reactivacion
{
    /** Por defecto la ventana dura media hora: lo que tarda un tecnico en mirar la cabina. */
    public const MINUTOS_POR_DEFECTO = 30;

    /** Tope duro. Una ventana de dias seria una puerta abierta, no una reparacion. */
    public const MINUTOS_MAXIMOS = 1440;

    /**
     * Entregas demasiado seguidas no se atienden.
     *
     * Cada entrega genera un codigo nuevo y revoca el anterior. Sin este freno,
     * dos procesos de la misma cabina preguntando a la vez podrian pisarse: el
     * segundo codigo invalidaria el primero justo cuando el primero se esta
     * usando.
     */
    private const SEGUNDOS_ENTRE_ENTREGAS = 15;

    /** Si la migracion de las columnas todavia no corrio en este servidor. */
    public static function disponible(PDO $pdo): bool
    {
        try {
            return (bool) $pdo->query(
                "SELECT CASE WHEN COL_LENGTH('vendingm.telemedicina_mosi', 'reactivacion_autorizada') IS NOT NULL
                    AND COL_LENGTH('vendingm.telemedicina_mosi', 'reactivacion_expira') IS NOT NULL
                    THEN 1 ELSE 0 END"
            )->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Normaliza para comparar: ni los espacios ni las mayusculas distinguen una cabina de otra. */
    private static function clave(?string $valor): string
    {
        return strtoupper(trim((string) $valor));
    }

    /**
     * Abre la ventana, despues de comprobar que serie y cliente son los de esa cabina.
     *
     * La comprobacion no es decorativa: el id_mosi llega del navegador, y si la
     * pantalla estuviera mostrando otra cabina de la que el administrador cree,
     * esto autorizaria la equivocada. Obligar a que coincidan los dos datos que
     * el administrador ve en pantalla cierra ese hueco.
     *
     * Tambien revoca el token vigente. Si la cabina sigue viva con un token que
     * funciona, reactivarla significa precisamente cambiarselo; dejar el viejo
     * activo dejaria dos tokens buenos para el mismo equipo.
     */
    public static function autorizar(
        PDO $pdo,
        int $idMosi,
        string $serie,
        ?string $cliente,
        int $minutos,
        int $usuario
    ): array {
        if (!self::disponible($pdo)) {
            throw new RuntimeException('Falta subir la migracion de reactivacion en este servidor.');
        }
        $minutos = max(5, min(self::MINUTOS_MAXIMOS, $minutos));

        $stmt = $pdo->prepare(
            "SELECT id_mosi, numero_serie, nombre, estatus, id_cliente_externo, cliente_nombre
             FROM vendingm.telemedicina_mosi WHERE id_mosi = :id"
        );
        $stmt->execute(['id' => $idMosi]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new RuntimeException('La MOSI no existe.');
        }
        if ((string) $fila['estatus'] === 'baja') {
            throw new RuntimeException('Esa MOSI esta dada de baja: no se puede reactivar.');
        }
        if (self::clave($serie) !== self::clave((string) $fila['numero_serie'])) {
            throw new RuntimeException('El numero de serie no es el de esta MOSI.');
        }

        $clienteEnFicha = self::clave($fila['id_cliente_externo'] ?? null);
        $clienteRecibido = self::clave($cliente);
        if ($clienteEnFicha !== '' && $clienteRecibido !== $clienteEnFicha) {
            throw new RuntimeException('El cliente no es el de esta MOSI.');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "UPDATE vendingm.telemedicina_mosi
                 SET reactivacion_autorizada = 1,
                     reactivacion_expira = DATEADD(minute, CAST(:minutos AS INT), SYSDATETIME()),
                     reactivacion_autorizada_por = :usuario,
                     reactivacion_entregada = NULL,
                     reactivacion_dispositivo = NULL,
                     reactivacion_origen_ip = NULL,
                     fecha_actualizacion = SYSDATETIME()
                 WHERE id_mosi = :id"
            )->execute(['minutos' => $minutos, 'usuario' => $usuario ?: null, 'id' => $idMosi]);

            $pdo->prepare(
                "UPDATE vendingm.telemedicina_mosi_api_tokens
                 SET revocado = 1, fecha_revocacion = SYSDATETIME()
                 WHERE id_mosi = :id AND revocado = 0"
            )->execute(['id' => $idMosi]);

            self::registrar(
                $pdo,
                $idMosi,
                'warning',
                'REACTIVACION_AUTORIZADA',
                sprintf('Reactivacion autorizada por %d minutos. Se revoco el token vigente.', $minutos)
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return self::estado($pdo, $idMosi);
    }

    /** Cierra la ventana a mano, sin esperar a que caduque. */
    public static function cancelar(PDO $pdo, int $idMosi): array
    {
        if (!self::disponible($pdo)) {
            throw new RuntimeException('Falta subir la migracion de reactivacion en este servidor.');
        }
        $pdo->prepare(
            "UPDATE vendingm.telemedicina_mosi
             SET reactivacion_autorizada = 0, reactivacion_expira = NULL, fecha_actualizacion = SYSDATETIME()
             WHERE id_mosi = :id"
        )->execute(['id' => $idMosi]);
        self::registrar($pdo, $idMosi, 'info', 'REACTIVACION_CANCELADA', 'Se cancelo la autorizacion de reactivacion.');
        return self::estado($pdo, $idMosi);
    }

    /**
     * Lo que el panel necesita para pintar el apartado.
     *
     * `activada` mira los tokens, no las columnas: es la unica fuente que dice
     * de verdad si la cabina puede hablar con el servidor.
     */
    public static function estado(PDO $pdo, int $idMosi): array
    {
        $base = [
            'disponible' => false,
            'activada' => null,
            'autorizada' => false,
            'expira' => null,
            'segundos_restantes' => null,
            'entregada' => null,
            'dispositivo' => null,
            'origen_ip' => null,
            'autorizada_por' => null,
        ];
        if (!self::disponible($pdo)) {
            return $base;
        }
        $base['disponible'] = true;

        $stmt = $pdo->prepare(
            "SELECT m.reactivacion_autorizada,
                    CONVERT(NVARCHAR(33), m.reactivacion_expira, 126) AS expira,
                    CASE WHEN m.reactivacion_expira IS NULL THEN NULL
                         ELSE DATEDIFF(second, SYSDATETIME(), m.reactivacion_expira) END AS restantes,
                    CONVERT(NVARCHAR(33), m.reactivacion_entregada, 126) AS entregada,
                    m.reactivacion_dispositivo, m.reactivacion_origen_ip, m.reactivacion_autorizada_por,
                    (SELECT COUNT(1) FROM vendingm.telemedicina_mosi_api_tokens t
                      WHERE t.id_mosi = m.id_mosi AND t.revocado = 0) AS tokens_vivos
             FROM vendingm.telemedicina_mosi m WHERE m.id_mosi = :id"
        );
        $stmt->execute(['id' => $idMosi]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return $base;
        }

        $restantes = $fila['restantes'] === null ? null : (int) $fila['restantes'];
        $viva = ((int) $fila['reactivacion_autorizada'] === 1) && $restantes !== null && $restantes > 0;

        return [
            'disponible' => true,
            'activada' => ((int) $fila['tokens_vivos']) > 0,
            'autorizada' => $viva,
            'expira' => $fila['expira'] ?: null,
            'segundos_restantes' => $viva ? $restantes : null,
            'entregada' => $fila['entregada'] ?: null,
            'dispositivo' => $fila['reactivacion_dispositivo'] ?: null,
            'origen_ip' => $fila['reactivacion_origen_ip'] ?: null,
            'autorizada_por' => $fila['reactivacion_autorizada_por'] === null
                ? null : (int) $fila['reactivacion_autorizada_por'],
        ];
    }

    /**
     * Lo que pide la cabina. Devuelve un codigo de activacion, o null.
     *
     * Devolver null tiene que ser indistinguible entre "esa serie no existe" y
     * "existe pero nadie autorizo nada". Si se diferenciaran, este endpoint --
     * que no lleva autenticacion, porque una cabina sin token no puede
     * autenticarse -- seria un buscador de numeros de serie validos.
     *
     * El codigo se crea aqui y ahora. No estaba guardado en ningun sitio antes
     * de esta llamada y no queda guardado despues: la base solo se lleva su
     * hash.
     */
    public static function entregar(PDO $pdo, string $serie, array $dispositivo, ?string $ip): ?array
    {
        // La serie se revisa antes de preguntar nada a la base: una peticion sin
        // serie no merece una consulta.
        $serieNormalizada = self::clave($serie);
        if ($serieNormalizada === '' || !self::disponible($pdo)) {
            return null;
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "SELECT id_mosi, numero_serie,
                        CASE WHEN reactivacion_entregada IS NULL THEN 99999
                             ELSE DATEDIFF(second, reactivacion_entregada, SYSDATETIME()) END AS desde_entrega
                 FROM vendingm.telemedicina_mosi WITH (UPDLOCK, ROWLOCK)
                 WHERE UPPER(LTRIM(RTRIM(numero_serie))) = :serie
                   AND estatus <> 'baja'
                   AND reactivacion_autorizada = 1
                   AND reactivacion_expira > SYSDATETIME()"
            );
            $stmt->execute(['serie' => $serieNormalizada]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fila || (int) $fila['desde_entrega'] < self::SEGUNDOS_ENTRE_ENTREGAS) {
                $pdo->rollBack();
                return null;
            }
            $idMosi = (int) $fila['id_mosi'];

            $pdo->prepare(
                "UPDATE vendingm.telemedicina_mosi
                 SET reactivacion_entregada = SYSDATETIME(),
                     reactivacion_dispositivo = :dispositivo,
                     reactivacion_origen_ip = :ip
                 WHERE id_mosi = :id"
            )->execute([
                'dispositivo' => self::recorte($dispositivo['device_id'] ?? null, 100),
                'ip' => self::recorte($ip, 64),
                'id' => $idMosi,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Fuera de la transaccion a proposito: crearCodigoActivacion abre la
        // suya. Si esto falla, la ventana sigue abierta y el siguiente sondeo
        // de la cabina lo vuelve a intentar.
        $codigo = MosiApi::crearCodigoActivacion($pdo, $idMosi, 0, 1);
        self::registrar(
            $pdo,
            $idMosi,
            'info',
            'REACTIVACION_ENTREGADA',
            sprintf(
                'Se entrego un codigo de activacion a la cabina (dispositivo %s, IP %s).',
                self::recorte($dispositivo['device_id'] ?? null, 40) ?: 'desconocido',
                self::recorte($ip, 45) ?: 'desconocida'
            )
        );

        return [
            'codigo_activacion' => $codigo['codigo_activacion'],
            'numero_serie' => (string) $fila['numero_serie'],
            'expira_en' => $codigo['expira_en'],
        ];
    }

    /**
     * Apaga la ventana porque la cabina ya se activo. La llama MosiApi::activar.
     *
     * Sin esto la ventana seguiria abierta hasta caducar, y cada sondeo de la
     * cabina pediria un codigo que ya no necesita.
     */
    public static function cerrarPorActivacion(PDO $pdo, int $idMosi): void
    {
        try {
            if (!self::disponible($pdo)) {
                return;
            }
            $pdo->prepare(
                "UPDATE vendingm.telemedicina_mosi
                 SET reactivacion_autorizada = 0, reactivacion_expira = NULL
                 WHERE id_mosi = :id AND reactivacion_autorizada = 1"
            )->execute(['id' => $idMosi]);
        } catch (\Throwable $e) {
            // Que no se caiga una activacion que ya salio bien por no poder
            // cerrar la ventana. Caduca sola.
        }
    }

    private static function recorte($valor, int $largo): ?string
    {
        if (!is_scalar($valor)) {
            return null;
        }
        $texto = trim(preg_replace('/[\x00-\x1f\x7f]/', '', (string) $valor) ?? '');
        if ($texto === '') {
            return null;
        }
        return mb_substr($texto, 0, $largo);
    }

    private static function registrar(PDO $pdo, int $idMosi, string $nivel, string $codigo, string $mensaje): void
    {
        try {
            $pdo->prepare(
                "INSERT INTO vendingm.telemedicina_mosi_eventos (id_mosi, nivel, codigo, mensaje)
                 VALUES (:id, :nivel, :codigo, :mensaje)"
            )->execute(['id' => $idMosi, 'nivel' => $nivel, 'codigo' => $codigo, 'mensaje' => $mensaje]);
        } catch (\Throwable $e) {
            // El registro es para auditar, no para bloquear la operacion.
        }
    }
}
