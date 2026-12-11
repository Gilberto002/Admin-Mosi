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
 * vive detras del NAT de la clinica y nadie la alcanza desde fuera. La unica
 * direccion que funciona es la contraria: la cabina pregunta, y el servidor le
 * contesta si alguien le dio permiso.
 *
 * De ahi la forma de esto. Lo que se guarda es un PERMISO con fecha de
 * caducidad -- "esta cabina puede pedir token hasta tal hora" -- y nada mas.
 *
 * Ese permiso vive en un archivo, NO en la base de datos. Dos razones, y la
 * primera manda: aqui no se cambia el esquema de nada. La segunda es que encaja:
 * un permiso de treinta minutos no es informacion que haya que conservar, y
 * perderlo en un despliegue no rompe nada -- se vuelve a autorizar y ya. Es el
 * mismo sitio y el mismo patron que usa DiagnosticoRed para su estado efimero.
 *
 * Tampoco se guarda ningun codigo ni token: el codigo se genera en el instante
 * de la entrega llamando a la activacion normal, viaja una sola vez por la
 * respuesta, y de el solo queda el hash que ya guardaba
 * telemedicina_mosi_tokens_activacion. Quien lea este archivo no se lleva nada
 * con lo que activar una cabina.
 *
 * La ventana se cierra sola de tres maneras: cuando caduca, cuando la cabina
 * consigue activarse de verdad (MosiApi::activar borra el archivo), o cuando un
 * administrador la cancela.
 *
 * Lo unico que se consulta en la base son lecturas sobre tablas que ya existian
 * -- la ficha de la cabina y sus tokens vivos -- y la escritura que ya hacia la
 * activacion manual al generar un codigo.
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
     * segundo codigo invalidaria el primero justo cuando el primero se usa.
     */
    private const SEGUNDOS_ENTRE_ENTREGAS = 15;

    /**
     * Donde viven las ventanas abiertas.
     *
     * Dentro del propio despliegue, para que la carpeta viaje con el y no haya
     * que crearla a mano en cada servidor.
     */
    private static function directorio(): string
    {
        $propio = dirname(__DIR__, 2) . '/storage/reactivacion';
        if ((is_dir($propio) || @mkdir($propio, 0775, true)) && is_writable($propio)) {
            return $propio;
        }

        // Si el despliegue quedo de solo lectura, el temporal del sistema sirve
        // igual: estos archivos no tienen que sobrevivir a nada.
        $temporal = sys_get_temp_dir() . '/mosi_reactivacion';
        if ((is_dir($temporal) || @mkdir($temporal, 0775, true)) && is_writable($temporal)) {
            return $temporal;
        }

        throw new RuntimeException('No se pudo preparar el directorio de reactivaciones.');
    }

    /**
     * El nombre del archivo se construye desde el id, nunca desde la serie.
     *
     * La serie la teclea una persona y llega tambien desde la cabina, asi que no
     * puede decidir una ruta. El id es un entero que sale de la base.
     */
    private static function ruta(int $idMosi): string
    {
        return self::directorio() . '/' . $idMosi . '.json';
    }

    /** Normaliza para comparar: ni los espacios ni las mayusculas distinguen una cabina de otra. */
    private static function clave(?string $valor): string
    {
        return strtoupper(trim((string) $valor));
    }

    /**
     * Lee el permiso de una cabina, o null si no hay ninguno vivo.
     *
     * Un archivo caducado se trata como si no existiera y se borra al pasar: asi
     * la carpeta no crece con ventanas que ya nadie va a usar.
     */
    private static function leer(int $idMosi): ?array
    {
        $ruta = self::ruta($idMosi);
        if (!is_file($ruta)) {
            return null;
        }
        $crudo = @file_get_contents($ruta);
        $datos = is_string($crudo) && trim($crudo) !== '' ? json_decode($crudo, true) : null;
        if (!is_array($datos) || !isset($datos['expira'])) {
            @unlink($ruta);
            return null;
        }
        if ((int) $datos['expira'] <= time()) {
            @unlink($ruta);
            return null;
        }
        return $datos;
    }

    private static function escribir(int $idMosi, array $datos): void
    {
        $json = json_encode($datos, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('No se pudo preparar la autorizacion.');
        }
        if (@file_put_contents(self::ruta($idMosi), $json, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar la autorizacion.');
        }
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
        if ($clienteEnFicha !== '' && self::clave($cliente) !== $clienteEnFicha) {
            throw new RuntimeException('El cliente no es el de esta MOSI.');
        }

        // El permiso se escribe antes de revocar. Si la revocacion falla, queda
        // una ventana abierta sin dano -- caduca sola -- mientras que al reves
        // la cabina se quedaria sin token y sin permiso para pedir otro, que es
        // exactamente la averia que esto viene a arreglar.
        // Sin el numero de serie a proposito. No se lee en ningun sitio -- la
        // entrega lo saca de la ficha -- y escribirlo convertia este archivo en
        // media llave: quien lo leyera sabria que cabina tiene ventana abierta
        // y con que serie pedir el codigo. Lo unico que queda aqui es un id y
        // unas fechas.
        self::escribir($idMosi, [
            'id_mosi' => $idMosi,
            'abierta' => time(),
            'expira' => time() + ($minutos * 60),
            'minutos' => $minutos,
            'usuario' => $usuario ?: null,
            'entregada' => null,
            'dispositivo' => null,
            'origen_ip' => null,
        ]);

        try {
            $pdo->prepare(
                "UPDATE vendingm.telemedicina_mosi_api_tokens
                 SET revocado = 1, fecha_revocacion = SYSDATETIME()
                 WHERE id_mosi = :id AND revocado = 0"
            )->execute(['id' => $idMosi]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Se abrio la ventana pero no se pudo revocar el token vigente: ' . $e->getMessage());
        }

        self::registrar(
            $pdo,
            $idMosi,
            'warning',
            'REACTIVACION_AUTORIZADA',
            sprintf('Reactivacion autorizada por %d minutos. Se revoco el token vigente.', $minutos)
        );

        return self::estado($pdo, $idMosi);
    }

    /** Cierra la ventana a mano, sin esperar a que caduque. */
    public static function cancelar(PDO $pdo, int $idMosi): array
    {
        @unlink(self::ruta($idMosi));
        self::registrar($pdo, $idMosi, 'info', 'REACTIVACION_CANCELADA', 'Se cancelo la autorizacion de reactivacion.');
        return self::estado($pdo, $idMosi);
    }

    /**
     * Lo que el panel necesita para pintar el apartado.
     *
     * `activada` mira los tokens, no el archivo: es la unica fuente que dice de
     * verdad si la cabina puede hablar con el servidor. Y va aparte en su try,
     * porque una ventana que no se puede leer no debe esconder el dato que mas
     * importa de los dos.
     */
    public static function estado(PDO $pdo, int $idMosi): array
    {
        $activada = null;
        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(1) FROM vendingm.telemedicina_mosi_api_tokens
                 WHERE id_mosi = :id AND revocado = 0"
            );
            $stmt->execute(['id' => $idMosi]);
            $activada = ((int) $stmt->fetchColumn()) > 0;
        } catch (\Throwable $e) {
            $activada = null;
        }

        $ventana = null;
        $escribible = true;
        try {
            $ventana = self::leer($idMosi);
        } catch (\Throwable $e) {
            $escribible = false;
        }

        if ($ventana === null) {
            return [
                'escribible' => $escribible,
                'activada' => $activada,
                'autorizada' => false,
                'expira' => null,
                'segundos_restantes' => null,
                'entregada' => null,
                'dispositivo' => null,
                'origen_ip' => null,
                'autorizada_por' => null,
            ];
        }

        return [
            'escribible' => true,
            'activada' => $activada,
            'autorizada' => true,
            'expira' => date('c', (int) $ventana['expira']),
            'segundos_restantes' => max(0, ((int) $ventana['expira']) - time()),
            'entregada' => $ventana['entregada'] ? date('c', (int) $ventana['entregada']) : null,
            'dispositivo' => $ventana['dispositivo'] ?? null,
            'origen_ip' => $ventana['origen_ip'] ?? null,
            'autorizada_por' => $ventana['usuario'] ?? null,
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
     * El codigo se crea aqui y ahora, con la misma funcion que usa la activacion
     * manual. No estaba guardado en ningun sitio antes de esta llamada y no
     * queda guardado despues.
     */
    public static function entregar(PDO $pdo, string $serie, array $dispositivo, ?string $ip): ?array
    {
        $fila = self::resolver($pdo, $serie, $dispositivo);
        if ($fila === null) {
            return null;
        }
        $idMosi = (int) $fila['id_mosi'];

        $ventana = self::leer($idMosi);
        if ($ventana === null) {
            return null;
        }
        // Freno anti-rafaga.
        if ($ventana['entregada'] !== null
            && (time() - (int) $ventana['entregada']) < self::SEGUNDOS_ENTRE_ENTREGAS) {
            return null;
        }

        // Se anota la entrega ANTES de generar el codigo. Si la generacion
        // falla, lo que queda escrito es un intento, no una entrega fantasma, y
        // el freno evita que un bucle de fallos genere codigos sin parar.
        $ventana['entregada'] = time();
        $ventana['dispositivo'] = self::recorte($dispositivo['device_id'] ?? null, 100);
        $ventana['origen_ip'] = self::recorte($ip, 64);
        self::escribir($idMosi, $ventana);

        $codigo = MosiApi::crearCodigoActivacion($pdo, $idMosi, 0, 1);
        self::registrar(
            $pdo,
            $idMosi,
            'info',
            'REACTIVACION_ENTREGADA',
            sprintf(
                'Se entrego un codigo de activacion a la cabina, reconocida por %s (dispositivo %s, IP %s).',
                (string) ($fila['origen'] ?? 'numero de serie'),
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
     * Averigua de que cabina se trata, por los tres caminos que pueden quedar.
     *
     * El primero es el numero de serie, y es el que funciona casi siempre. Los
     * otros dos existen por un caso real: una cabina reinstalada desde cero no
     * sabe su propia serie -- no esta en el almacen cifrado, ni en las
     * preferencias, ni queda respaldo -- y antes eso la dejaba fuera para
     * siempre, por mucho que un administrador abriera la ventana desde el
     * panel.
     *
     * Ninguno de los tres es una credencial, y no hacen falta que lo sean: lo
     * que decide si se entrega algo es que exista una ventana abierta para esa
     * cabina, que solo puede abrir un administrador confirmando serie y
     * cliente. Esto solo responde a "quien pregunta".
     *
     * Regla dura: si un identificador apunta a mas de una cabina no se elige
     * ninguna. El ANDROID_ID puede venir clonado en equipos con la misma
     * imagen de fabrica, y entregar el codigo de la cabina equivocada seria
     * peor que no entregar nada.
     *
     * Devuelve la fila de la ficha con una clave 'origen' que dice por donde se
     * la reconocio, para que quede en la huella.
     */
    private static function resolver(PDO $pdo, string $serie, array $dispositivo): ?array
    {
        $serieNormalizada = self::clave($serie);
        if ($serieNormalizada !== '') {
            // La serie se resuelve a un id contra la ficha. Hace falta el id
            // para saber que archivo mirar, y asi la serie nunca decide una
            // ruta.
            $stmt = $pdo->prepare(
                "SELECT id_mosi, numero_serie FROM vendingm.telemedicina_mosi
                 WHERE UPPER(LTRIM(RTRIM(numero_serie))) = :serie AND estatus <> 'baja'"
            );
            $stmt->execute(['serie' => $serieNormalizada]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($fila) {
                $fila['origen'] = 'numero de serie';
                return $fila;
            }
        }

        // El identificador que la cabina genero al activarse. Sobrevive al
        // borrado del token, que es el caso que trae aqui a casi todas.
        $deviceId = self::recorte($dispositivo['device_id'] ?? null, 100);
        if ($deviceId !== null && $deviceId !== '') {
            $stmt = $pdo->prepare(
                "SELECT id_mosi, numero_serie FROM vendingm.telemedicina_mosi
                 WHERE identificador_dispositivo = :dev AND estatus <> 'baja'"
            );
            $stmt->execute(['dev' => $deviceId]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($filas) === 1) {
                $filas[0]['origen'] = 'identificador de dispositivo';
                return $filas[0];
            }
        }

        // El ANDROID_ID, que sobrevive incluso a reinstalar la app. Se busca en
        // las activaciones pasadas, revocadas incluidas: lo que interesa no es
        // si el token vale, sino que equipo fisico es.
        $androidId = self::recorte($dispositivo['android_id'] ?? null, 100);
        if ($androidId !== null && $androidId !== '') {
            $stmt = $pdo->prepare(
                "SELECT DISTINCT m.id_mosi, m.numero_serie
                 FROM vendingm.telemedicina_mosi m
                 INNER JOIN vendingm.telemedicina_mosi_api_tokens t ON t.id_mosi = m.id_mosi
                 WHERE t.android_id = :aid AND m.estatus <> 'baja'"
            );
            $stmt->execute(['aid' => $androidId]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($filas) === 1) {
                $filas[0]['origen'] = 'Android ID de una activacion anterior';
                return $filas[0];
            }
        }

        return null;
    }

    /**
     * Apaga la ventana porque la cabina ya se activo. La llama MosiApi::activar.
     *
     * Sin esto la ventana seguiria abierta hasta caducar, y cada sondeo de la
     * cabina pediria un codigo que ya no necesita.
     */
    public static function cerrarPorActivacion(int $idMosi): void
    {
        try {
            @unlink(self::ruta($idMosi));
        } catch (\Throwable $e) {
            // Que no se caiga una activacion que ya salio bien por no poder
            // borrar un archivo. Caduca solo.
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

    /**
     * Deja la huella en el registro de eventos de la cabina.
     *
     * Es un INSERT en una tabla que ya existe y que esta hecha para esto: el
     * panel ya la llena desde la telemetria. No cambia nada del esquema. Si
     * falla, la operacion sigue: el registro es para auditar, no para bloquear.
     */
    private static function registrar(PDO $pdo, int $idMosi, string $nivel, string $codigo, string $mensaje): void
    {
        try {
            $pdo->prepare(
                "INSERT INTO vendingm.telemedicina_mosi_eventos (id_mosi, nivel, codigo, mensaje)
                 VALUES (:id, :nivel, :codigo, :mensaje)"
            )->execute(['id' => $idMosi, 'nivel' => $nivel, 'codigo' => $codigo, 'mensaje' => $mensaje]);
        } catch (\Throwable $e) {
            // Nada que hacer: auditar es util, bloquear no.
        }
    }
}
