# Galeria de logotipos del cliente: lo que hay que anadir a la API

El panel de MOSI (pestania **General** > *Logotipos del cliente*) necesita dos rutas
que **no existen** en la API de medical-life. Este documento las trae enteras porque
`APIRest/` no esta bajo control de versiones en ningun repositorio: se despliega a
mano, y sin esto el apartado de logotipos no funciona.

## Donde va

Archivo: `APIRest/Usuario_mosi/src/routes/usuariosWeb/usuariosWeb.php`

El bloque va **antes** de la linea:

```php
$app->get('/usuariosWeb/:id','getUsuarioWebPorId');
```

Eso no es un detalle de estilo. Esa ruta es comodin y se traga cualquier cosa que se
registre despues, asi que `/usuariosWeb/logosClienteArchivos` registrado detras nunca
se alcanzaria: entraria por `:id` con el valor "logosClienteArchivos".

> **No subas tu copia local de `usuariosWeb.php` encima de la de produccion.** Ese
> archivo tiene mas de 2,000 lineas y el arbol local puede ir por detras. Pega el
> bloque en la copia que ya esta en el servidor.

## Que anaden

| Ruta | Que hace |
|---|---|
| `GET /usuariosWeb/logosClienteArchivos?id_cliente=198` | Lista **todos** los archivos de `system/uploads/subrogados_logos/<id_cliente>/`, con URL, tipo, peso, fecha y en que ranura se usa cada uno. |
| `POST /usuariosWeb/logosClienteEliminar` (`id_cliente`, `archivo`) | Borra un archivo y limpia la columna `logoI`/`logoD`/`firma` que lo apuntara. |

Las dos heredan la validacion de `X-Api-Key` del hook global de `public/index.php`,
igual que el resto.

Nota sobre el borrado: deja la columna en `NULL` en lugar de dejarla apuntando a un
archivo que ya no existe. Una ranura vacia produce un PDF sin esa imagen; una ranura
que apunta a un archivo borrado produce un PDF roto, que es peor y mas dificil de
diagnosticar.

## El bloque

```php
// ─────────────────────────────────────────────────────────────────────────────
// Galeria de logos de un cliente: listar y borrar.
//
// La carpeta system/uploads/subrogados_logos/<id_cliente>/ ya era, de hecho, una
// galeria: cada subida deja un archivo nuevo y nunca se borra ninguno. Lo que no
// habia era forma de VERLA ni de limpiarla -- solo el GET de logosCliente, que
// devuelve los tres punteros (logoI/logoD/firma) y esconde todo lo demas.
//
// Estas dos rutas exponen la carpeta tal cual, para que el panel de MOSI pueda
// mostrar lo que el cliente tiene cargado, subir mas y quitar lo que sobra.
// Autorizacion: heredan la validacion global de X-Api-Key del hook de index.php.
//
// Van ANTES de /usuariosWeb/:id a proposito: esa ruta es comodin y se tragaria
// cualquier cosa que se registre despues.
// ─────────────────────────────────────────────────────────────────────────────

// Carpeta de logos de un cliente. Devuelve array(absoluta, relativa) o null.
function _logosCarpetaCliente($idCliente)
{
	$idCliente = (int) $idCliente;
	if ($idCliente <= 0) {
		return null;
	}
	// Desde APIRest/Usuario_mosi/src/routes/usuariosWeb/ hasta medical-life/
	// son 5 niveles -- misma cuenta que _logoSvgPorLado() y subirLogoCliente().
	$webRoot = realpath(dirname(__FILE__) . '/../../../../..');
	if ($webRoot === false) {
		return null;
	}
	$rel = 'system/uploads/subrogados_logos/' . $idCliente;
	$abs = $webRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
	return array('abs' => $abs, 'rel' => $rel);
}

// Nombre de archivo que ocupa hoy cada ranura, para poder avisar de que algo
// esta en uso antes de borrarlo. Devuelve array(archivo => array de ranuras).
function _logosEnUso($idCliente)
{
	$idCliente = (int) $idCliente;
	$uso = array();

	$apuntar = function ($archivo, $etiqueta) use (&$uso) {
		$archivo = trim((string) $archivo);
		if ($archivo === '') {
			return;
		}
		$base = basename(str_replace('\\', '/', $archivo));
		if ($base === '') {
			return;
		}
		if (!isset($uso[$base])) {
			$uso[$base] = array();
		}
		if (!in_array($etiqueta, $uso[$base], true)) {
			$uso[$base][] = $etiqueta;
		}
	};

	$query = "SELECT logoI, logoD, firma FROM logosCliente WHERE id_Cliente = " . $idCliente;
	$r = @mssql_query($query);
	if ($r && mssql_num_rows($r) > 0) {
		$fila = mssql_fetch_assoc($r);
		$apuntar($fila['logoI'], 'Logo izquierdo del PDF');
		$apuntar($fila['logoD'], 'Logo derecho del PDF');
		$apuntar($fila['firma'], 'Firma del PDF');
	}

	// El SVG de la carpeta GANA sobre la columna (ver _logoCampo), asi que el
	// que de verdad se ve en el PDF puede no ser el de la tabla.
	foreach (array('izquierdo' => 'Logo izquierdo del PDF', 'derecho' => 'Logo derecho del PDF') as $lado => $etiqueta) {
		$svg = _logoSvgPorLado($idCliente, $lado);
		if ($svg !== null) {
			$apuntar($svg['archivo'], $etiqueta);
		}
	}

	return $uso;
}

// GET /usuariosWeb/logosClienteArchivos?id_cliente=198
//
// Lista TODOS los archivos de imagen de la carpeta del cliente, no solo los
// tres que apunta la tabla. Cada entrada dice donde se usa, para que quien
// borre sepa lo que se lleva por delante.
$app->get('/usuariosWeb/logosClienteArchivos', 'getLogosClienteArchivos');
function getLogosClienteArchivos()
{
	header('Content-Type: application/json; charset=utf-8');
	try {
		$app = Slim::getInstance();
		$idCliente = (int) $app->request()->get('id_cliente');
		if ($idCliente <= 0) {
			echo json_encode(array("success" => false, "codigo" => "1", "mensaje" => "Falta id_cliente (obligatorio)"));
			return;
		}

		$carpeta = _logosCarpetaCliente($idCliente);
		if ($carpeta === null || !is_dir($carpeta['abs'])) {
			// Sin carpeta no es un error: es un cliente al que nadie le ha
			// subido nada todavia.
			echo json_encode(array(
				"success"  => true,
				"codigo"   => "0",
				"mensaje"  => "El cliente no tiene logos cargados",
				"archivos" => array()
			));
			return;
		}

		$enUso    = _logosEnUso($idCliente);
		$permitidas = array('svg', 'png', 'jpg', 'jpeg', 'webp');
		$entradas = @scandir($carpeta['abs']);
		if ($entradas === false) {
			$entradas = array();
		}

		$archivos = array();
		foreach ($entradas as $entrada) {
			if ($entrada === '.' || $entrada === '..') {
				continue;
			}
			$rutaAbs = $carpeta['abs'] . DIRECTORY_SEPARATOR . $entrada;
			if (!is_file($rutaAbs)) {
				continue;
			}
			$ext = strtolower(pathinfo($entrada, PATHINFO_EXTENSION));
			if (!in_array($ext, $permitidas, true)) {
				continue;
			}
			$fecha = @filemtime($rutaAbs);
			$archivos[] = array(
				"archivo"      => $entrada,
				"url"          => _logosUrlCompleta($carpeta['rel'] . '/' . $entrada),
				"tipo"         => $ext,
				"bytes"        => (int) @filesize($rutaAbs),
				"modificado"   => $fecha ? date('c', $fecha) : null,
				"modificado_ts" => $fecha ? (int) $fecha : 0,
				"usos"         => isset($enUso[$entrada]) ? $enUso[$entrada] : array()
			);
		}

		// El mas reciente primero: es casi siempre el que alguien viene a mirar.
		usort($archivos, function ($a, $b) {
			if ($a['modificado_ts'] === $b['modificado_ts']) {
				return strcmp($b['archivo'], $a['archivo']);
			}
			return $b['modificado_ts'] - $a['modificado_ts'];
		});

		echo json_encode(array(
			"success"  => true,
			"codigo"   => "0",
			"mensaje"  => "Consulta Exitosa",
			"idCliente" => $idCliente,
			"archivos" => $archivos
		));
	} catch (Exception $e) {
		echo json_encode(array("success" => false, "codigo" => "99", "mensaje" => "Excepcion: " . $e->getMessage()));
	}
}

// POST /usuariosWeb/logosClienteEliminar
//   id_cliente (int)  archivo (nombre a secas, sin ruta)
//
// Borra el archivo de la carpeta del cliente. Si ademas estaba apuntado por
// logoI/logoD/firma, se limpia la columna: dejarla apuntando a un archivo que
// ya no existe produce un encabezado roto en el PDF, que es peor que uno vacio.
//
// Quien llama decide: la respuesta de getLogosClienteArchivos ya trae 'usos',
// asi que el panel avisa antes. Aqui no se bloquea nada.
$app->post('/usuariosWeb/logosClienteEliminar', 'eliminarLogoCliente');
function eliminarLogoCliente()
{
	header('Content-Type: application/json; charset=utf-8');
	try {
		$idCliente = isset($_POST['id_cliente']) ? (int) $_POST['id_cliente'] : 0;
		$archivo   = isset($_POST['archivo']) ? (string) $_POST['archivo'] : '';

		if ($idCliente <= 0) {
			echo json_encode(array("success" => false, "codigo" => "1", "mensaje" => "Falta id_cliente (obligatorio)"));
			return;
		}

		// basename() y nada mas: el nombre viene de fuera y no tiene por que
		// poder salirse de la carpeta del cliente. Un '../..' aqui borraria
		// archivos del sitio.
		$archivo = basename(str_replace('\\', '/', trim($archivo)));
		if ($archivo === '' || $archivo === '.' || $archivo === '..') {
			echo json_encode(array("success" => false, "codigo" => "2", "mensaje" => "Falta el nombre del archivo"));
			return;
		}

		$carpeta = _logosCarpetaCliente($idCliente);
		if ($carpeta === null || !is_dir($carpeta['abs'])) {
			echo json_encode(array("success" => false, "codigo" => "3", "mensaje" => "El cliente no tiene carpeta de logos"));
			return;
		}

		$rutaAbs = $carpeta['abs'] . DIRECTORY_SEPARATOR . $archivo;
		if (!is_file($rutaAbs)) {
			// Ya no estaba. Para quien llamo el resultado es el mismo, asi que
			// no se trata como fallo.
			echo json_encode(array(
				"success" => true,
				"codigo"  => "0",
				"mensaje" => "El archivo ya no estaba",
				"archivo" => $archivo,
				"ranuras_limpiadas" => array()
			));
			return;
		}

		// Segundo cinturon: comprobar que la ruta resuelta sigue dentro de la
		// carpeta del cliente, por si un enlace simbolico apuntara fuera.
		$real       = realpath($rutaAbs);
		$realCarpeta = realpath($carpeta['abs']);
		if ($real === false || $realCarpeta === false || strpos($real, $realCarpeta) !== 0) {
			echo json_encode(array("success" => false, "codigo" => "4", "mensaje" => "Ruta de archivo no valida"));
			return;
		}

		if (!@unlink($real)) {
			echo json_encode(array("success" => false, "codigo" => "5", "mensaje" => "No se pudo borrar el archivo"));
			return;
		}

		// Limpiar las columnas que apuntaban a el.
		$limpiadas = array();
		$query = "SELECT logoI, logoD, firma FROM logosCliente WHERE id_Cliente = " . $idCliente;
		$r = @mssql_query($query);
		if ($r && mssql_num_rows($r) > 0) {
			$fila = mssql_fetch_assoc($r);
			$cols = array('logoI' => 'Logo izquierdo del PDF', 'logoD' => 'Logo derecho del PDF', 'firma' => 'Firma del PDF');
			foreach ($cols as $col => $etiqueta) {
				$valor = trim((string) $fila[$col]);
				if ($valor === '') {
					continue;
				}
				if (basename(str_replace('\\', '/', $valor)) !== $archivo) {
					continue;
				}
				@mssql_query("UPDATE logosCliente SET " . $col . " = NULL WHERE id_Cliente = " . $idCliente);
				$limpiadas[] = $etiqueta;
			}
		}

		echo json_encode(array(
			"success" => true,
			"codigo"  => "0",
			"mensaje" => "Archivo eliminado",
			"archivo" => $archivo,
			"ranuras_limpiadas" => $limpiadas
		));
	} catch (Exception $e) {
		echo json_encode(array("success" => false, "codigo" => "99", "mensaje" => "Excepcion: " . $e->getMessage()));
	}
}

```
