<?php
declare(strict_types=1);

namespace App\Import;

use PDO;

final class PlanimetriaHistorial
{
    public function __construct(private PDO $pdo) {}

    public function asegurarEsquema(): void
    {
        $this->pdo->exec("
            IF OBJECT_ID('vendingm.planimetria_cargas', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.planimetria_cargas (
                    id_carga INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_planimetria_cargas PRIMARY KEY,
                    id_maquina_principal INT NOT NULL,
                    id_reabastecimiento INT NULL,
                    id_usuario INT NULL,
                    usuario_operador NVARCHAR(180) NOT NULL,
                    nombre_archivo_original NVARCHAR(255) NOT NULL,
                    ruta_archivo NVARCHAR(500) NULL,
                    hash_sha256 CHAR(64) NULL,
                    filas_leidas INT NOT NULL,
                    cantidad_esperada INT NOT NULL,
                    fecha_carga DATETIME2(0) NOT NULL CONSTRAINT DF_planimetria_cargas_fecha DEFAULT SYSDATETIME(),
                    CONSTRAINT FK_planimetria_cargas_maquina FOREIGN KEY (id_maquina_principal) REFERENCES vendingm.maquinas(id_maquina)
                );
                CREATE INDEX IX_planimetria_cargas_maquina_fecha
                    ON vendingm.planimetria_cargas (id_maquina_principal, fecha_carga DESC, id_carga DESC);
            END;

            IF OBJECT_ID('vendingm.planimetria_carga_detalle', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.planimetria_carga_detalle (
                    id_detalle BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_planimetria_carga_detalle PRIMARY KEY,
                    id_carga INT NOT NULL,
                    id_maquina INT NOT NULL,
                    numero_carril INT NOT NULL,
                    id_producto INT NULL,
                    codigo_barras NVARCHAR(50) NULL,
                    clave NVARCHAR(30) NULL,
                    producto NVARCHAR(255) NULL,
                    numero_lote NVARCHAR(50) NULL,
                    fecha_caducidad DATE NULL,
                    cantidad_esperada INT NOT NULL,
                    CONSTRAINT FK_planimetria_detalle_carga FOREIGN KEY (id_carga)
                        REFERENCES vendingm.planimetria_cargas(id_carga) ON DELETE CASCADE
                );
                CREATE INDEX IX_planimetria_detalle_carga_carril
                    ON vendingm.planimetria_carga_detalle (id_carga, id_maquina, numero_carril);
            END;
        ");
    }

    public function registrar(
        int $idReabastecimiento,
        int $idMaquinaPrincipal,
        ?int $idMaquinaEsclava,
        string $nombreArchivo,
        string $usuario,
        ?int $idUsuario,
        // 2026-12-21: mapa cabina -> id_maquina, para unidades de mas de dos
        // cabinas. Vacio = comportamiento de antes (1 principal, 2 esclava).
        array $maquinasPorCabina = []
    ): int {
        $stmt = $this->pdo->prepare(
            'SELECT codigo_barras, clave, nombre, ubicacion_carril, cabina, numero_lote,
                    fecha_caducidad, cantidad, id_producto
             FROM vendingm.staging_productos_excel
             WHERE id_reabastecimiento = :id AND procesado = 1 AND error_procesamiento IS NULL'
        );
        $stmt->execute(['id' => $idReabastecimiento]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $cantidadEsperada = array_sum(array_map(static fn(array $f): int => max(0, (int) $f['cantidad']), $filas));

        $ins = $this->pdo->prepare(
            'INSERT INTO vendingm.planimetria_cargas
                (id_maquina_principal, id_reabastecimiento, id_usuario, usuario_operador,
                 nombre_archivo_original, filas_leidas, cantidad_esperada)
             OUTPUT INSERTED.id_carga
             VALUES (:maquina, :reab, :usuario_id, :usuario, :archivo, :filas, :cantidad)'
        );
        $ins->execute([
            'maquina' => $idMaquinaPrincipal,
            'reab' => $idReabastecimiento,
            'usuario_id' => $idUsuario,
            'usuario' => mb_substr($usuario, 0, 180, 'UTF-8'),
            'archivo' => mb_substr($nombreArchivo, 0, 255, 'UTF-8'),
            'filas' => count($filas),
            'cantidad' => $cantidadEsperada,
        ]);
        $idCarga = (int) $ins->fetchColumn();

        $detalle = $this->pdo->prepare(
            'INSERT INTO vendingm.planimetria_carga_detalle
                (id_carga, id_maquina, numero_carril, id_producto, codigo_barras, clave,
                 producto, numero_lote, fecha_caducidad, cantidad_esperada)
             VALUES (:carga, :maquina, :carril, :producto_id, :codigo, :clave,
                     :producto, :lote, :caducidad, :cantidad)'
        );
        foreach ($filas as $fila) {
            $cabina = (int) ($fila['cabina'] ?? 1);
            $idMaquina = $maquinasPorCabina !== []
                ? ($maquinasPorCabina[$cabina] ?? null)
                : ($cabina === 2 ? $idMaquinaEsclava : $idMaquinaPrincipal);
            $textoCarril = trim((string) ($fila['ubicacion_carril'] ?? ''));
            if ($idMaquina === null || $textoCarril === '' || !ctype_digit($textoCarril)) continue;
            $numeroCarril = (int) $textoCarril;
            // 2026-12-21: generalizado a N cabinas, ver
            // ExcelPlanimetriaReader::convertirCarril().
            $desplazamiento = ($cabina - 1) * 100;
            if ($desplazamiento > 0 && $numeroCarril > $desplazamiento) {
                $numeroCarril -= $desplazamiento;
            }
            // 2026-12-21: los multiplos de 10 no existen en la maquina, ver
            // ExcelPlanimetriaReader::convertirCarril(). El snapshot no debe
            // registrar un carril que no existe.
            if ($numeroCarril <= 0 || $numeroCarril % 10 === 0) continue;

            $detalle->execute([
                'carga' => $idCarga,
                'maquina' => $idMaquina,
                'carril' => $numeroCarril,
                'producto_id' => $fila['id_producto'] !== null ? (int) $fila['id_producto'] : null,
                'codigo' => $fila['codigo_barras'] ?: null,
                'clave' => $fila['clave'] ?: null,
                'producto' => $fila['nombre'] ?: null,
                'lote' => $fila['numero_lote'] ?: null,
                'caducidad' => $fila['fecha_caducidad'] ?: null,
                'cantidad' => max(0, (int) $fila['cantidad']),
            ]);
        }
        return $idCarga;
    }

    public function guardarArchivo(int $idCarga, string $rutaTemporal, string $nombreOriginal): bool
    {
        $directorio = dirname(__DIR__, 2) . '/storage/planimetrias';
        if (!is_dir($directorio) && !mkdir($directorio, 0770, true) && !is_dir($directorio)) return false;
        $extension = strtolower((string) pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if (!in_array($extension, ['xlsx', 'xls'], true)) $extension = 'xlsx';
        $nombreGuardado = $idCarga . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $destino = $directorio . '/' . $nombreGuardado;
        if (!copy($rutaTemporal, $destino)) return false;
        $hash = hash_file('sha256', $destino);
        $stmt = $this->pdo->prepare(
            'UPDATE vendingm.planimetria_cargas SET ruta_archivo = :ruta, hash_sha256 = :hash WHERE id_carga = :id'
        );
        $stmt->execute(['ruta' => 'storage/planimetrias/' . $nombreGuardado, 'hash' => $hash, 'id' => $idCarga]);
        return true;
    }
}
