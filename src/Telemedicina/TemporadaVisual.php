<?php

declare(strict_types=1);

namespace App\Telemedicina;

use PDO;
use Throwable;

/**
 * Temporada visual de una cabina: el adorno que pinta la MOSI en su pantalla de
 * inicio y de reposo.
 *
 * Es DECLARATIVO y por cabina, igual que [[LogosCliente]] y su logo de inicio, y
 * por el mismo motivo: no es una orden que se consuma una vez, es un estado que
 * la cabina debe reflejar mientras siga puesto. Viaja en el mismo latido
 * (mosi_orden_consultar.php), asi que un cambio llega al parque en unos 30 s sin
 * abrir otro canal.
 *
 * Se guarda en una columna de vendingm.telemedicina_mosi en vez de en una tabla
 * aparte: es un solo dato por cabina y asi lo lee la misma consulta que ya hace
 * el latido, sin un JOIN de mas en la ruta mas caliente del panel.
 *
 * Quien elige la temporada es una persona desde la ficha de la MOSI, y se queda
 * puesta hasta que la cambien: no hay rangos de fecha. Esa fue una decision
 * deliberada -- lo que se ve en el panel es lo que hay en la cabina, y nadie
 * descubre en enero que una fecha estaba mal escrita.
 */
final class TemporadaVisual
{
    /** Sin adorno. Es el valor por defecto y el unico que la cabina garantiza. */
    public const NINGUNA = 'ninguna';

    /**
     * Las temporadas que la cabina sabe pintar.
     *
     * Todas son el MISMO motor: cosas que caen de arriba abajo. Cambian la
     * figura, el color, el tamano y la velocidad, no el dibujo. Por eso anadir
     * una temporada es anadir un renglon aqui y su gemelo en la cabina, no
     * escribir otra animacion.
     *
     * La clave viaja en el JSON y queda guardada en la base: no se renombra sin
     * mirar antes que ninguna cabina vieja la siga esperando.
     */
    public const CATALOGO = [
        self::NINGUNA   => ['nombre' => 'Sin adorno',        'pista' => 'La pantalla de inicio, tal cual.'],
        'navidad'       => ['nombre' => 'Navidad',           'pista' => 'Copos de nieve cayendo despacio.'],
        'ano_nuevo'     => ['nombre' => 'Ano nuevo',         'pista' => 'Destellos dorados.'],
        'dia_muertos'   => ['nombre' => 'Dia de muertos',    'pista' => 'Petalos de cempasuchil.'],
        'patrio'        => ['nombre' => 'Fiestas patrias',    'pista' => 'Confeti verde, blanco y rojo.'],
        'san_valentin'  => ['nombre' => 'San Valentin',      'pista' => 'Corazones pequenos.'],
        'primavera'     => ['nombre' => 'Primavera',         'pista' => 'Petalos rosas.'],
    ];

    /**
     * Normaliza lo que llega de fuera. Devuelve null si no es una temporada del
     * catalogo, para que quien llama decida: el endpoint rechaza, y el latido
     * prefiere no mandar nada antes que mandar una clave que la cabina no sabra
     * pintar.
     */
    public static function valida(?string $clave): ?string
    {
        $c = strtolower(trim((string) $clave));
        return isset(self::CATALOGO[$c]) ? $c : null;
    }

    /**
     * Anade la columna si falta. Igual que AppActualizaciones::asegurarTablas,
     * corre en cada peticion y es idempotente: asi el despliegue es subir los
     * archivos, sin un script de base que alguien tenga que acordarse de correr.
     */
    public static function asegurarColumna(PDO $pdo): void
    {
        try {
            $pdo->exec(
                "IF COL_LENGTH('vendingm.telemedicina_mosi', 'temporada_visual') IS NULL
                    ALTER TABLE vendingm.telemedicina_mosi
                        ADD temporada_visual NVARCHAR(32) NULL;"
            );
        } catch (Throwable $e) {
            // Sin permiso de ALTER no se puede hacer nada aqui, pero tampoco debe
            // tumbar el latido: sin columna, columnaDisponible() dira que no y la
            // cabina simplemente no recibe temporada.
            error_log('[TemporadaVisual] No se pudo asegurar la columna: ' . $e->getMessage());
        }
    }

    /** Si la columna no esta, nadie debe intentar leerla: el latido corre en SQL Server viejo. */
    public static function columnaDisponible(PDO $pdo): bool
    {
        try {
            $r = $pdo->query(
                "SELECT CASE WHEN COL_LENGTH('vendingm.telemedicina_mosi', 'temporada_visual') IS NULL THEN 0 ELSE 1 END"
            );
            return $r !== false && (bool) $r->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * La temporada de una cabina.
     *
     * Distingue DOS cosas que parecen la misma y no lo son:
     *
     *  - self::NINGUNA -> "esta cabina va sin adorno, apagalo". Es una decision
     *    de alguien, y la cabina tiene que obedecerla.
     *  - null -> "no lo se": falta la columna, no hay fila, o la base tropezo.
     *    La cabina debe QUEDARSE CON LO QUE TIENE guardado.
     *
     * Devolver null en los dos casos -- como hacia esta funcion al principio --
     * significaba que un ALTER sin permiso o un hipo de la base apagaba el
     * adorno en todo el parque, y nadie habria sabido por que. La memoria de la
     * cabina manda; el latido solo avisa de los cambios.
     */
    public static function de(PDO $pdo, int $idMosi): ?string
    {
        try {
            if (!self::columnaDisponible($pdo)) return null;

            $stmt = $pdo->prepare(
                'SELECT temporada_visual FROM vendingm.telemedicina_mosi WHERE id_mosi = :id'
            );
            $stmt->execute(['id' => $idMosi]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);

            // Sin fila no se sabe nada de esta cabina: mejor callar que apagar.
            if (!is_array($fila)) return null;

            // Columna en NULL es como asignar() guarda "ninguna", asi que es una
            // eleccion, no una ausencia. Una clave que ya no este en el catalogo
            // -- temporada retirada -- se trata igual: sin adorno.
            return self::valida($fila['temporada_visual'] ?? null) ?? self::NINGUNA;
        } catch (Throwable $e) {
            error_log('[TemporadaVisual] No se pudo leer la temporada: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Guarda la temporada de una cabina. "ninguna" se guarda como NULL: dejar la
     * cadena haria que un dia alguien la leyera como una temporada mas.
     *
     * @return bool false si la clave no esta en el catalogo.
     */
    public static function asignar(PDO $pdo, int $idMosi, ?string $clave): bool
    {
        $c = self::valida($clave);
        if ($c === null) return false;

        self::asegurarColumna($pdo);
        if (!self::columnaDisponible($pdo)) return false;

        $stmt = $pdo->prepare(
            'UPDATE vendingm.telemedicina_mosi SET temporada_visual = :t WHERE id_mosi = :id'
        );
        $stmt->execute(['t' => $c === self::NINGUNA ? null : $c, 'id' => $idMosi]);

        return true;
    }

    /**
     * Pone la misma temporada en TODAS las cabinas.
     *
     * Devuelve cuantas filas cambiaron, o null si ni siquiera se pudo escribir
     * (falta la columna y no hubo permiso para crearla). Se distingue a
     * proposito del 0: cero filas es un parque que ya estaba asi, y eso no es
     * un error que haya que gritar.
     */
    public static function asignarATodas(PDO $pdo, ?string $clave): ?int
    {
        $c = self::valida($clave);
        if ($c === null) return null;

        self::asegurarColumna($pdo);
        if (!self::columnaDisponible($pdo)) return null;

        // Solo las que no la tienen ya: asi el numero que se devuelve dice
        // cuantas cabinas van a cambiar de verdad, no cuantas hay.
        //
        // Son dos sentencias y no una con parametros repetidos a proposito: el
        // driver de SQL Server no admite el mismo nombre dos veces, y comparar
        // un parametro atado a NULL con IS NOT NULL le deja la inferencia de
        // tipo en el aire.
        if ($c === self::NINGUNA) {
            $stmt = $pdo->prepare(
                'UPDATE vendingm.telemedicina_mosi SET temporada_visual = NULL '
                . 'WHERE temporada_visual IS NOT NULL'
            );
            $stmt->execute();
        } else {
            $stmt = $pdo->prepare(
                'UPDATE vendingm.telemedicina_mosi SET temporada_visual = :t '
                . 'WHERE temporada_visual IS NULL OR temporada_visual <> :t2'
            );
            $stmt->execute(['t' => $c, 't2' => $c]);
        }

        return $stmt->rowCount();
    }
}
