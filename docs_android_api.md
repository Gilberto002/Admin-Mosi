# API Android Vending

> El flujo nuevo de alta, ubicacion, sucursales y carriles fisicos esta
> documentado en [`docs_android_activacion_v3.md`](docs_android_activacion_v3.md).
> Para activacion, Android debe usar `numero_serie`; `id_maquina` queda como
> identificador interno y compatibilidad con operaciones existentes.

Base URL:

```text
https://www.sybiml.com/php8/adminVending/public/api/
```

Header obligatorio:

```http
Authorization: Bearer {ANDROID_API_TOKEN}
Content-Type: application/json
```

Mientras no existan tokens por maquina, el servidor usa `ANDROID_API_TOKEN` del
archivo `.env`. Cuando se genere un token por maquina, ese token reemplaza al
global para esa maquina.

## Consultar receta

```http
POST /api/android_receta_consultar.php
```

```json
{
  "folio": "0009100032",
  "id_maquina": 12,
  "numero_serie": "ML-001"
}
```

Devuelve receta e `items[]` con `numero_carril`, `codigo_barras`,
`cantidad_solicitada`, `cantidad_entregada`, `cantidad_pendiente`, stock fisico
del carril, lote, caducidad, `precio` e `imagen_url` cuando el producto tenga
imagen cargada. Responde `409` y no permite surtir cuando la receta ya fue
entregada/fallida o cuando el stock fisico de carril y lotes es insuficiente.

## Carrito Android

El carrito real usa la tabla maestra existente `vendingm.productos` y stock por
carril. Las imagenes se administran en el panel web `Productos`.

Catalogo por maquina:

```http
GET /api/android_carrito_catalogo.php?id_maquina=12&numero_serie=ML-001
```

Si la app esta activada en una maestra y consulta una esclava, manda la maquina
destino en `id_maquina` y la activada en `id_maquina_auth`:

```http
GET /api/android_carrito_catalogo.php?id_maquina=13&id_maquina_auth=12&numero_serie_auth=ML-001
```

Listar maquinas disponibles:

```http
GET /api/android_carrito_maquinas.php?id_maquina=12&numero_serie=ML-001
```

Con token por maquina devuelve la unidad activada (maestra + esclavas). Con token
global y sin `id_maquina` devuelve la lista completa.

Crear receta desde carrito:

```http
POST /api/android_carrito_crear_receta.php
```

```json
{
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "request_id": "uuid-unico",
  "items": [
    {
      "id_producto": 10,
      "numero_carril": 5,
      "cantidad": 2
    }
  ],
  "nombre_paciente": "",
  "medico_solicita": ""
}
```

Este endpoint crea una receta pendiente; despues la app usa el flujo actual de
`android_receta_consultar`, `android_receta_iniciar` y
`android_receta_finalizar`. El stock se descuenta al confirmar finalizacion
del giro del motor, no al crear la receta ni al esperar la caida.

## Marcar receta en proceso

```http
POST /api/android_receta_iniciar.php
```

```json
{
  "folio": "0009100032",
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "request_id": "uuid-unico"
}
```

`request_id` es obligatorio. Debe ser unico para este evento y conservarse sin
cambios en todos sus reintentos. Antes de autorizar motores el servidor vuelve
a validar pertenencia, vigencia, estatus y stock fisico.

## Finalizar receta y descontar inventario

```http
POST /api/android_receta_finalizar.php
```

```json
{
  "folio": "0009100032",
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "request_id": "uuid-unico",
  "items": [
    {
      "id_maquina": 12,
      "numero_carril": 5,
      "cantidad_entregada": 1
    }
  ]
}
```

El inventario se descuenta exclusivamente aqui, inmediatamente despues de que
la app ejecute y dé por completado el giro del motor. No se espera confirmacion
de caida. `cantidad_entregada` representa la cantidad acumulada de giros
completados por carril: si antes giro 1 vez y despues gira otra, la app envia 2. El servidor calcula
`delta = cantidad_nueva - cantidad_anterior`, por lo que un reintento identico
no vuelve a descontar. Cada evento nuevo usa otro `request_id`; sus reintentos
usan el mismo.

Para que la trazabilidad quede completa, la app debe enviar en `items` todos
los medicamentos de la receta, incluso los que terminaron con
`cantidad_entregada: 0`. Cada item debe incluir `id_maquina` y
`numero_carril`; no debe enviar solo un total global. El nombre del paciente y
el numero de receta ya se toman de la receta consultada, por lo que no se deben
inventar ni duplicar en este endpoint. La respuesta devuelve el estatus final
de la receta (`Entregada` o `Parcial`) y los movimientos de inventario creados.

## Reportar error

```http
POST /api/android_error_surtido.php
```

```json
{
  "folio": "0009100032",
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "numero_carril": 5,
  "codigo_barras": "7501234567890",
  "codigo_error": "MOTOR_TIMEOUT",
  "mensaje": "El motor no completo el giro",
  "request_id": "uuid-unico",
  "marcar_receta_fallida": true
}
```

Si ningun motor completo un giro, se envia este error con
`marcar_receta_fallida=true`. Si ya se completo al menos un giro, no se marca
fallida: se llama `android_receta_finalizar.php` con la cantidad acumulada de
giros completados y la receta queda `4 = Parcial`. El servidor protege esta
regla y no permite convertir en fallida una receta que ya tenga stock
descontado.

## Configuracion de maquina

Este endpoint se usa en la activacion inicial de una instalacion Android.
La app captura `numero_serie`; no debe pedir `id_maquina`, correo, contraseña ni
sesión de técnico. El servidor valida que la serie esté preregistrada y devuelve
la configuración que debe guardarse localmente. La confirmación completa se
documenta en `docs_android_activacion_v3.md`.

```http
POST /api/android_maquina_config.php
```

```json
{
  "numero_serie": "ML-001"
}
```

Respuesta:

```json
{
  "ok": true,
  "data": {
    "id_maquina": 12,
    "numero_serie": "ML-001",
    "rol_maquina": 1,
    "rol": 1,
    "id_maquina_padre": null,
    "numero_carriles": 69,
    "carriles": [
      {
        "numero_carril": 1,
        "id_producto": 100,
        "cantidad_actual": 8,
        "producto_nombre": "Producto",
        "codigo_barras": "7501234567890",
        "numero_lote": "L-001",
        "fecha_caducidad": "2026-12-31"
      }
    ],
    "parametros": {
      "config_version": 2,
      "fecha_servidor": "2026-08-06T12:00:00-06:00"
    },
    "branding": {
      "activo": true,
      "logo_url": "https://www.sybiml.com/php8/adminVending/public/uploads/branding/logo_x.png",
      "video_url": "https://www.sybiml.com/php8/adminVending/public/uploads/branding/video_x.mp4",
      "colores": {
        "primario": "#2CD9BE",
        "secundario": "#121A21",
        "acento": "#E4AC4F"
      }
    }
  }
}
```

Si `branding` viene como `null`, o si alguna URL/color viene en `null`, la app
debe conservar sus valores por defecto para ese recurso. Este bloque se devuelve
durante la activacion inicial de la maquina; la app puede guardar localmente las
URLs/colores y refrescarlos cada vez que vuelva a ejecutar la activacion o
sincronizacion de configuracion.

## Telemetria

```http
POST /api/android_telemetria.php
```

```json
{
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "request_id": "uuid-unico",
  "app_version": "1.0.0",
  "battery_level": 95,
  "network_type": "wifi",
  "signal_strength": -55
}
```

Si la telemetria viene de cola offline, mandar `request_id` para evitar
duplicados al reintentar.

## Logs tecnicos de la maquina

El servidor conserva automaticamente solo los 50 logs mas recientes de cada
maquina. El envio admite lotes de 1 a 50 elementos y usa el mismo token de
maquina que los demas endpoints Android.

```http
POST /api/android_logs.php
Authorization: Bearer TOKEN_DE_LA_MAQUINA
Content-Type: application/json
```

```json
{
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "logs": [
    {
      "evento_id": "8cb9ec0a-842b-4c56-a68d-e83dc0961cb7",
      "nivel": "error",
      "categoria": "dispensador",
      "mensaje": "El motor no confirmo el giro",
      "fecha": "2026-12-07T13:42:18-06:00",
      "contexto": {
        "carril": 14,
        "intento": 2,
        "codigo_error": "MOTOR_TIMEOUT"
      }
    }
  ]
}
```

Campos por log:

| Campo | Requerido | Regla |
| --- | --- | --- |
| `evento_id` | Si | UUID o identificador estable, maximo 120 caracteres |
| `nivel` | No | `debug`, `info`, `warning`, `error` o `critical`; por defecto `info` |
| `mensaje` | Si | Texto de hasta 1000 caracteres, sin datos sensibles |
| `fecha` | No | Fecha del dispositivo en ISO 8601, idealmente con zona horaria |
| `categoria` | No | Modulo que origino el log, hasta 80 caracteres |
| `contexto` | No | Objeto JSON con datos tecnicos; maximo 8000 bytes |

`evento_id` debe generarse una sola vez al crear el log y conservarse en todos
los reintentos. El servidor ignora duplicados de la misma maquina. La app debe
guardar los logs en una cola local, enviarlos del mas antiguo al mas reciente y
borrarlos localmente solo cuando reciba `ok: true`.

Respuesta:

```json
{
  "ok": true,
  "data": {
    "recibidos": 1,
    "guardados": 1,
    "duplicados": 0,
    "limite_por_maquina": 50
  }
}
```

## Estado del sistema

Endpoint para la pantalla tecnica de estado. Valida API, token e identidad de
maquina. Los contadores offline los calcula la app y los manda al servidor para
que la respuesta regrese una sola foto consolidada.

```http
POST /api/android_estado_sistema.php
```

```json
{
  "id_maquina": 12,
  "numero_serie": "ML-001",
  "app_version": "1.0.0",
  "recetas_pendientes_offline": 0,
  "recetas_iniciadas_pendientes_envio": 0,
  "finalizaciones_pendientes_envio": 0,
  "dispensaciones_pendientes_envio": 0,
  "errores_pendientes_envio": 0,
  "telemetria_pendiente_envio": 0
}
```

Respuesta:

```json
{
  "ok": true,
  "data": {
    "maquina": {
      "id_maquina": 12,
      "numero_serie": "ML-001",
      "rol_maquina": 1,
      "rol": 1,
      "rol_nombre": "principal",
      "numero_carriles": 69
    },
    "conexion": {
      "api_conectada": true,
      "token_valido": true,
      "token_maquina_configurado": false,
      "token_revocado": false,
      "ultima_sincronizacion": "2026-08-06 12:30:00",
      "server_time": "2026-08-06T12:31:00-06:00"
    },
    "operacion": {
      "recetas_pendientes_offline": 0,
      "recetas_iniciadas_pendientes_envio": 0,
      "finalizaciones_pendientes_envio": 0,
      "dispensaciones_pendientes_envio": 0,
      "errores_pendientes_envio": 0,
      "telemetria_pendiente_envio": 0,
      "ultimo_error": null,
      "app_version": "1.0.0",
      "ultima_telemetria": null
    }
  }
}
```

## Cola offline Android

La app debe guardar localmente cada evento antes de ejecutar la accion fisica o
antes de intentar enviarlo. Cada evento necesita un `request_id` estable,
generado una sola vez y reutilizado en todos los reintentos.

Eventos que debe guardar la app:

| Tipo local | Endpoint al sincronizar | Payload minimo |
| --- | --- | --- |
| `receta_iniciada` | `android_receta_iniciar.php` | `folio`, `id_maquina`, `numero_serie`, `request_id` |
| `receta_finalizada` | `android_receta_finalizar.php` | `folio`, `id_maquina`, `numero_serie`, `request_id`, `items[]` |
| `dispensacion` | `android_dispensacion.php` | `id_maquina`, `numero_serie`, `request_id`, `numero_carril` o `codigo_barras`, `cantidad` |
| `error_surtido` | `android_error_surtido.php` | `id_maquina`, `numero_serie`, `request_id`, `codigo_error`, `mensaje` |
| `telemetria` | `android_telemetria.php` | `id_maquina`, `numero_serie`, `request_id`, `app_version` |
| `logs` | `android_logs.php` | `id_maquina`, `numero_serie`, `logs[]` con `evento_id` y `mensaje` |

Reglas de sincronizacion:

1. Enviar primero `receta_iniciada`.
2. Enviar despues `receta_finalizada` o `error_surtido`, segun el resultado real.
3. Enviar `dispensacion` solo para dispensaciones independientes de receta.
4. Enviar `telemetria` y `logs` con menor prioridad; si fallan, permanecen en cola.
5. Borrar de la cola local solo cuando el servidor responda `ok: true`.
6. Si el servidor responde `meta.duplicado: true`, tratarlo como exito y borrar
   el evento local.
7. Si responde `401`, `403`, `404` o `422`, no reintentar en bucle; mostrarlo en
   estado tecnico porque requiere correccion de configuracion o payload.

## Administrar tokens por maquina

Requiere sesion web de administrador.

Listar:

```http
GET /api/android_tokens_maquina.php
```

Crear token nuevo y revocar los anteriores:

```http
POST /api/android_tokens_maquina.php
```

```json
{
  "accion": "crear",
  "id_maquina": 12
}
```

Revocar token activo:

```json
{
  "accion": "revocar",
  "id_maquina": 12
}
```

## Limpiar activacion Android

Para preparar maquinas que se van a activar desde la app nueva, no se deben
borrar registros de `vendingm.maquinas`, carriles, inventario ni recetas. Si
existen tokens Android previos y la app usara el token global durante esta
etapa, limpia solo `vendingm.api_tokens_maquina`.

Vista previa por maquina:

```bash
php scripts/limpiar_activacion_android.php --id-maquina=5
```

Confirmar limpieza por maquina:

```bash
php scripts/limpiar_activacion_android.php --id-maquina=5 --confirmar
```

Vista previa para todas:

```bash
php scripts/limpiar_activacion_android.php --todas
```

Confirmar limpieza para todas:

```bash
php scripts/limpiar_activacion_android.php --todas --confirmar
```
