<?php

declare(strict_types=1);

namespace App\Gobierno;

use PDO;
use RuntimeException;

final class RecetasGobiernoClient
{
    private string $baseUrl;
    private string $email;
    private string $password;
    private int $timeout;

    public function __construct(private PDO $pdo)
    {
        $this->baseUrl = rtrim((string) ($_ENV['GOBIERNO_RECETAS_BASE_URL'] ?? ''), '/');
        $this->email = trim((string) ($_ENV['GOBIERNO_RECETAS_EMAIL'] ?? ''));
        $this->password = (string) ($_ENV['GOBIERNO_RECETAS_PASSWORD'] ?? '');
        $this->timeout = max(5, (int) ($_ENV['GOBIERNO_RECETAS_TIMEOUT_SECONDS'] ?? 20));

        if ($this->baseUrl === '' || $this->email === '' || $this->password === '') {
            throw new RuntimeException('Configura GOBIERNO_RECETAS_BASE_URL, GOBIERNO_RECETAS_EMAIL y GOBIERNO_RECETAS_PASSWORD.');
        }
    }

    public static function asegurarTablas(PDO $pdo): void
    {
        $pdo->exec("
            IF OBJECT_ID('vendingm.gobierno_recetas_token', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.gobierno_recetas_token (
                    id_token INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    access_token NVARCHAR(MAX) NOT NULL,
                    token_type NVARCHAR(40) NOT NULL,
                    expira_en DATETIME2 NOT NULL,
                    fecha_creacion DATETIME2 NOT NULL CONSTRAINT DF_gob_rec_token_fecha DEFAULT SYSDATETIME()
                );
                CREATE INDEX IX_gob_rec_token_expira ON vendingm.gobierno_recetas_token (expira_en DESC);
            END
        ");

        $pdo->exec("
            IF OBJECT_ID('vendingm.gobierno_recetas_eventos', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.gobierno_recetas_eventos (
                    id_evento INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    request_id NVARCHAR(120) NOT NULL,
                    tipo NVARCHAR(40) NOT NULL,
                    folio NVARCHAR(120) NULL,
                    receta_id NVARCHAR(80) NULL,
                    id_maquina INT NULL,
                    idempotency_key NVARCHAR(120) NOT NULL,
                    correlation_id NVARCHAR(120) NOT NULL,
                    payload_json NVARCHAR(MAX) NULL,
                    response_json NVARCHAR(MAX) NOT NULL,
                    fecha_creacion DATETIME2 NOT NULL CONSTRAINT DF_gob_rec_evento_fecha DEFAULT SYSDATETIME(),
                    CONSTRAINT UQ_gob_rec_eventos_request UNIQUE (request_id)
                );
            END
        ");
    }

    public function consultar(int|string $maquinaGobierno, string $folio, string $fechaNacimiento, string $idempotencyKey, string $correlationId): array
    {
        return $this->request('POST', '/api/receta/consulta', [
            'maquina' => is_numeric($maquinaGobierno) ? (int) $maquinaGobierno : (string) $maquinaGobierno,
            'folio' => $folio,
            'fecha_nacimiento' => $fechaNacimiento,
        ], $idempotencyKey, $correlationId);
    }

    public function registrar(int|string $maquinaGobierno, string $recetaId, array $medicamentos, string $idempotencyKey, string $correlationId, ?string $fechaRegistro = null): array
    {
        return $this->request('POST', '/api/receta/registro', [
            'maquina' => is_numeric($maquinaGobierno) ? (int) $maquinaGobierno : (string) $maquinaGobierno,
            'fecha_registro_maquina' => $fechaRegistro ?: date('c'),
            'receta_id' => $recetaId,
            'medicamentos_surtidos' => $medicamentos,
        ], $idempotencyKey, $correlationId);
    }

    public function eventoPrevio(string $requestId): ?array
    {
        if ($requestId === '') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT response_json FROM vendingm.gobierno_recetas_eventos WHERE request_id = :request_id');
        $stmt->execute(['request_id' => $requestId]);
        $json = $stmt->fetchColumn();
        if ($json === false) {
            return null;
        }
        $payload = json_decode((string) $json, true);
        if (!is_array($payload)) {
            return null;
        }
        $payload['meta']['duplicado'] = true;
        return $payload;
    }

    public function guardarEvento(string $requestId, string $tipo, ?string $folio, ?string $recetaId, ?int $idMaquina, string $idempotencyKey, string $correlationId, array $payload, array $response): void
    {
        if ($requestId === '') {
            return;
        }
        $stmt = $this->pdo->prepare(
            "INSERT INTO vendingm.gobierno_recetas_eventos
             (request_id, tipo, folio, receta_id, id_maquina, idempotency_key, correlation_id, payload_json, response_json)
             VALUES (:request_id, :tipo, :folio, :receta_id, :id_maquina, :idempotency_key, :correlation_id, :payload_json, :response_json)"
        );
        $stmt->execute([
            'request_id' => $requestId,
            'tipo' => $tipo,
            'folio' => $folio,
            'receta_id' => $recetaId,
            'id_maquina' => $idMaquina,
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $correlationId,
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'response_json' => json_encode($response, JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function token(): string
    {
        $stmt = $this->pdo->query("
            SELECT TOP 1 access_token
            FROM vendingm.gobierno_recetas_token
            WHERE expira_en > DATEADD(MINUTE, 5, SYSDATETIME())
            ORDER BY expira_en DESC
        ");
        $token = $stmt ? $stmt->fetchColumn() : false;
        if (is_string($token) && $token !== '') {
            return $token;
        }

        $login = $this->rawRequest('POST', '/api/auth/login', [
            'email' => $this->email,
            'password' => $this->password,
        ], []);

        $accessToken = trim((string) ($login['body']['access_token'] ?? ''));
        if ($accessToken === '') {
            throw new RuntimeException('El login de Gobierno no regreso access_token.');
        }

        $expiresIn = max(300, (int) ($login['body']['expires_in'] ?? 7200));
        $tokenType = trim((string) ($login['body']['token_type'] ?? 'bearer')) ?: 'bearer';
        $expiraEn = (new \DateTimeImmutable("+{$expiresIn} seconds"))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO vendingm.gobierno_recetas_token (access_token, token_type, expira_en)
            VALUES (:access_token, :token_type, :expira_en)
        ");
        $stmt->execute([
            'access_token' => $accessToken,
            'token_type' => $tokenType,
            'expira_en' => $expiraEn,
        ]);

        return $accessToken;
    }

    private function request(string $method, string $path, array $payload, string $idempotencyKey, string $correlationId): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->token(),
            'Idempotency-Key: ' . $idempotencyKey,
            'X-Correlation-ID: ' . $correlationId,
        ];

        $result = $this->rawRequest($method, $path, $payload, $headers);
        if ($result['status'] === 401) {
            $this->pdo->exec('DELETE FROM vendingm.gobierno_recetas_token');
            $headers[0] = 'Authorization: Bearer ' . $this->token();
            $result = $this->rawRequest($method, $path, $payload, $headers);
        }

        return $result;
    }

    private function rawRequest(string $method, string $path, array $payload, array $headers): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('La extension cURL de PHP es requerida para consumir el WS de Gobierno.');
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('No se pudo codificar JSON para Gobierno.');
        }

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => array_merge([
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ], $headers),
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
        ]);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($raw === false || $errno !== 0) {
            throw new RuntimeException('No se pudo conectar con Gobierno: ' . ($error ?: 'error de red'));
        }

        $body = json_decode((string) $raw, true);
        if (!is_array($body)) {
            throw new RuntimeException("Gobierno regreso una respuesta no JSON con HTTP {$status}.");
        }

        return ['status' => $status, 'body' => $body];
    }
}
