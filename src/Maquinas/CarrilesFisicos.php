<?php
declare(strict_types=1);

namespace App\Maquinas;

use PDO;

final class CarrilesFisicos
{
    /**
     * El carril mas alto que admite la PLANTILLA, no el de una unidad concreta.
     *
     * Lo constante en la numeracion es el ultimo digito: va de 1 a 9, los
     * multiplos de 10 no existen (charolas rotuladas 001-009, 011-019...).
     * Lo que NO es constante es cuantas charolas tiene el mueble: hay unidades
     * de seis, que llegan a 059, y de siete, que llegan a 069. Confirmado el
     * 2026-12-21 con el planograma de CXC (siete, el 069 ocupado) frente a la
     * foto de un mueble de seis.
     *
     * Por eso estos dos numeros son un SOBRE, no una verdad por maquina. Quien
     * dice cuantos carriles tiene una unidad es su propio registro: el
     * analizador cruza contra `carriles_registrados` y marca `no_registrado`
     * lo que no este. Bajar estas constantes para "ajustarlas" a un mueble de
     * seis tiraria los carriles 060-069 de los de siete.
     */
    public const ULTIMO_PRINCIPAL = 69;
    public const ULTIMO_EXTENSION = 68;

    /**
     * Cuantas cabinas admite la numeracion de carriles.
     *
     * No es un limite de producto: es el limite del ESQUEMA de numeracion.
     * El carril de la cabina N se escribe como (N-1)*100 + local, y los
     * planogramas y la plantilla lo traen con tres digitos: la cabina 10
     * ocupa 901-969, que todavia caben, y la 11 necesitaria cuatro digitos.
     * Subir de aqui obliga a cambiar la numeracion, no solo esta constante.
     *
     * El limite es del FORMATO, no de deducir la cabina: un lector que la
     * tomara de una columna del Excel en vez de calcularla seguiria sin poder
     * escribir la cabina 11 a tres digitos. Por eso la frontera se documenta
     * aqui y no en quien hace la aritmetica.
     *
     * Decision del usuario 2026-12-21: la carga de stock debe soportar N
     * maquinas asociadas, no dos. Antes esto estaba fijo en 3.
     */
    public const MAX_CABINAS = 10;

    /**
     * Capacidad fisica de la extension, por carril normalizado.
     *
     * Llega al 68 porque la extension medida tenia siete charolas. En una de
     * seis los carriles 61-68 sencillamente no se consultan: sobran entradas,
     * no falta ninguna. No recortar la tabla por eso.
     */
    private const CAPACIDADES_EXTENSION = [
        1 => 11, 2 => 11, 3 => 11, 4 => 11, 5 => 11, 6 => 11, 7 => 11, 8 => 15, 9 => 15,
        11 => 11, 12 => 11, 13 => 11, 14 => 11, 15 => 11, 16 => 11, 17 => 7, 18 => 15, 19 => 15,
        21 => 11, 22 => 11, 23 => 11, 24 => 11, 25 => 11, 26 => 7, 27 => 7, 28 => 7, 29 => 7,
        31 => 11, 32 => 11, 33 => 11, 34 => 11, 35 => 11, 36 => 7, 37 => 7, 38 => 7, 39 => 7,
        41 => 11, 42 => 11, 43 => 11, 44 => 11, 45 => 11, 46 => 11, 47 => 7, 48 => 15, 49 => 15,
        51 => 11, 52 => 11, 53 => 11, 54 => 11, 55 => 11, 56 => 11, 57 => 15, 58 => 15, 59 => 15,
        61 => 15, 62 => 15, 63 => 15, 64 => 15, 65 => 15, 66 => 15, 67 => 15, 68 => 15,
    ];

    public static function ultimoPorRol(int $rolMaquina): int
    {
        return $rolMaquina === 2 ? self::ULTIMO_EXTENSION : self::ULTIMO_PRINCIPAL;
    }

    public static function normalizarNumeroCabina(int $numero, int $cabina): ?int
    {
        $numero = self::numeroLocalCabina($numero, $cabina);
        if ($numero === null) {
            return null;
        }

        $ultimo = $cabina > 1 ? self::ULTIMO_EXTENSION : self::ULTIMO_PRINCIPAL;
        return self::esNumeroValido($numero, $ultimo) ? $numero : null;
    }

    /**
     * Convierte el slot del Excel al numero local aunque todavia no forme
     * parte de la plantilla conocida. Esto permite reportar, por ejemplo,
     * el slot 169 como carril 69 faltante de la primera extension y pedir
     * autorizacion antes de crearlo.
     */
    public static function numeroLocalCabina(int $numero, int $cabina): ?int
    {
        if ($cabina < 1 || $cabina > self::MAX_CABINAS) {
            return null;
        }

        if ($cabina > 1) {
            $desplazamiento = ($cabina - 1) * 100;
            if ($numero >= $desplazamiento + 1 && $numero <= $desplazamiento + 99) {
                $numero -= $desplazamiento;
            } elseif ($numero >= 100) {
                return null;
            }
        }

        return $numero > 0 && $numero <= 99 && $numero % 10 !== 0 ? $numero : null;
    }

    /**
     * Obtiene el primer carril de una etiqueta simple o combinada.
     * Algunos layouts usan "055/056" para un producto ancho; se registra
     * en el primer carril sin duplicar las piezas de stock.
     */
    public static function extraerNumeroCarril(string $valor): ?int
    {
        if (!preg_match('/^\s*(\d{1,3})(?:\s*\/\s*\d{1,3})*\s*$/', $valor, $coincidencia)) {
            return null;
        }

        $numero = (int) $coincidencia[1];
        return $numero > 0 ? $numero : null;
    }

    public static function capacidadExtension(int $numero): ?int
    {
        return self::CAPACIDADES_EXTENSION[$numero] ?? null;
    }
    public static function esNumeroValido(int $numero, int $ultimoNumero): bool
    {
        return $numero > 0 && $numero <= $ultimoNumero && $numero % 10 !== 0;
    }

    /** @return list<int> */
    public static function numerosHasta(int $ultimoNumero): array
    {
        $numeros = [];
        for ($numero = 1; $numero <= $ultimoNumero; $numero++) {
            if (self::esNumeroValido($numero, $ultimoNumero)) {
                $numeros[] = $numero;
            }
        }
        return $numeros;
    }

    public static function cantidadHasta(int $ultimoNumero): int
    {
        return count(self::numerosHasta($ultimoNumero));
    }

    public static function crearFaltantes(PDO $pdo, int $idMaquina, int $ultimoNumero): void
    {
        if ($ultimoNumero < 1) {
            return;
        }

        $sql = "
            ;WITH Numeros AS (
                SELECT 1 AS n
                UNION ALL
                SELECT n + 1 FROM Numeros WHERE n < :ultimo
            )
            INSERT INTO vendingm.carriles (id_maquina, numero_carril)
            SELECT :id_maquina, n
            FROM Numeros
            WHERE n % 10 <> 0
              AND NOT EXISTS (
                  SELECT 1 FROM vendingm.carriles c
                  WHERE c.id_maquina = :id_maquina_busqueda AND c.numero_carril = Numeros.n
              )
            OPTION (MAXRECURSION 500)
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'ultimo' => $ultimoNumero,
            'id_maquina' => $idMaquina,
            'id_maquina_busqueda' => $idMaquina,
        ]);
    }

    /**
     * Completa la septima charola y aplica la capacidad fisica sin reducirla
     * por debajo del stock que ya exista en un carril.
     *
     * @return list<int> carriles cuyo stock impidio aplicar la capacidad
     */
    public static function asegurarExtensionSieteCharolas(PDO $pdo, int $idMaquina): array
    {
        $stmtRol = $pdo->prepare('SELECT rol_maquina FROM vendingm.maquinas WHERE id_maquina = :id');
        $stmtRol->execute(['id' => $idMaquina]);
        $rolMaquina = (int) $stmtRol->fetchColumn();
        $stmtRol->closeCursor();
        if ($rolMaquina !== 2) {
            throw new \InvalidArgumentException("La maquina {$idMaquina} no es una extension.");
        }

        $pdo->prepare(
            'UPDATE vendingm.maquinas
             SET numero_carriles = :ultimo, fecha_actualizacion = SYSDATETIME()
             WHERE id_maquina = :id AND ISNULL(numero_carriles, 0) < :ultimo_validacion'
        )->execute([
            'ultimo' => self::ULTIMO_EXTENSION,
            'ultimo_validacion' => self::ULTIMO_EXTENSION,
            'id' => $idMaquina,
        ]);
        self::crearFaltantes($pdo, $idMaquina, self::ULTIMO_EXTENSION);

        $stmtStock = $pdo->prepare(
            'SELECT numero_carril, ISNULL(cantidad_actual, 0) AS cantidad_actual
             FROM vendingm.carriles
             WHERE id_maquina = :id AND numero_carril BETWEEN 1 AND :ultimo'
        );
        $stmtStock->execute(['id' => $idMaquina, 'ultimo' => self::ULTIMO_EXTENSION]);
        $stockPorCarril = [];
        foreach ($stmtStock->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $stockPorCarril[(int) $fila['numero_carril']] = (int) $fila['cantidad_actual'];
        }
        $stmtStock->closeCursor();

        $pendientes = [];
        $actualizar = $pdo->prepare(
            'UPDATE vendingm.carriles
             SET capacidad_maxima = :capacidad
             WHERE id_maquina = :id AND numero_carril = :numero'
        );
        foreach (self::CAPACIDADES_EXTENSION as $numero => $capacidad) {
            if (($stockPorCarril[$numero] ?? 0) > $capacidad) {
                $pendientes[] = $numero;
                continue;
            }
            $actualizar->execute([
                'capacidad' => $capacidad,
                'id' => $idMaquina,
                'numero' => $numero,
            ]);
        }
        return $pendientes;
    }

    public static function eliminarInvalidosVacios(PDO $pdo, ?int $idMaquina = null): int
    {
        $sql = "DELETE FROM vendingm.carriles
                WHERE numero_carril % 10 = 0
                  AND COALESCE(cantidad_actual, 0) = 0
                  AND id_producto IS NULL
                  AND id_lote_actual IS NULL";
        $params = [];
        if ($idMaquina !== null) {
            $sql .= ' AND id_maquina = :id_maquina';
            $params['id_maquina'] = $idMaquina;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function contarInvalidosConDatos(PDO $pdo, ?int $idMaquina = null): int
    {
        $sql = "SELECT COUNT(*) FROM vendingm.carriles
                WHERE numero_carril % 10 = 0
                  AND (COALESCE(cantidad_actual, 0) <> 0 OR id_producto IS NOT NULL OR id_lote_actual IS NOT NULL)";
        $params = [];
        if ($idMaquina !== null) {
            $sql .= ' AND id_maquina = :id_maquina';
            $params['id_maquina'] = $idMaquina;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
