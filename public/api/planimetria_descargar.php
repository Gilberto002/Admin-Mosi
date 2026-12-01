<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;

Auth::requireLogin();
$id = filter_input(INPUT_GET, 'id_carga', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(422); exit('Carga invalida.'); }

$pdo = Connection::get();
$stmt = $pdo->prepare('SELECT * FROM vendingm.planimetria_cargas WHERE id_carga = :id');
$stmt->execute(['id' => $id]);
$carga = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$carga || !Auth::canAccessMachine($pdo, (int) $carga['id_maquina_principal'])) { http_response_code(404); exit('Archivo no encontrado.'); }
$rutaRelativa = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $carga['ruta_archivo']);
$ruta = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $rutaRelativa;
$raiz = realpath(dirname(__DIR__, 2) . '/storage/planimetrias');
$real = realpath($ruta);
if (!$raiz || !$real || !str_starts_with($real, $raiz . DIRECTORY_SEPARATOR) || !is_file($real)) { http_response_code(404); exit('Archivo no disponible.'); }
$nombre = preg_replace('/[\r\n"\\]+/', '_', (string) $carga['nombre_archivo_original']);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
readfile($real);
