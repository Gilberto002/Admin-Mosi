# Carga para lentos — carga de stock desde el planograma

Pantalla guiada para cargar una unidad a partir del **planograma visual** que
manda operaciones, en vez de la plantilla tabular.

Entrada: `Máquinas` → botón **Carga para lentos** → `public/carga_planograma.php`.

## Por qué existe

El botón "Cargar stock" de siempre espera `plantilla_carga_stock`: una tabla con
un renglón por carril y el lote, la caducidad y la cantidad ya puestos. El
planograma no es eso: es el **dibujo** de la máquina (cada cabina un bloque de
columnas, cada charola un bloque de filas, cada carril una columna) y le faltan
justo los campos que el importador exige.

Esta pantalla saca del dibujo todo lo que se puede, marca en rojo lo que falta,
no deja avanzar hasta completarlo y al final entrega **el mismo Excel al mismo
importador**. No hay un segundo camino de carga que mantener.

## Los tres pasos

1. **Subir**: se elige la máquina principal y se sube el planograma. Se valida
   la ruta de inventario (sucursal real → virtual) antes de nada.
2. **Completar**: lote y caducidad **por producto** (obligatorios), y cantidad
   **por carril** (precargada a capacidad llena, editable, topada por la
   capacidad). El botón de avanzar está deshabilitado mientras falte un campo.
3. **Confirmar**: se dibuja la máquina carril por carril, con un color por
   medicamento y las unidades de cada uno, y se pide confirmación expresa antes
   de descontar inventario.

## Reglas que decidió el usuario (2026-12-21)

| Decisión | Qué implica |
|---|---|
| Cantidad = capacidad, editable | El carril llega propuesto a tope; se puede bajar, nunca subir. |
| Lote y caducidad obligatorios **por producto** | 2 campos por medicamento, no por carril. |
| Resolver por **código de barras** y **bloquear** si falta | No se adivina por nombre de sustancia. |
| Armar el Excel de plantilla y pasarlo al flujo actual | Un solo importador: `PlanimetriaImportador`. |

## Piezas

| Archivo | Qué hace |
|---|---|
| `src/import/ExcelPlanogramaReader.php` | Rejilla → carriles. `aplanar()` es pura y está probada. |
| `src/import/PlanogramaAnalizador.php` | Cruza contra el catálogo y contra la máquina real. |
| `src/import/PlanogramaExcelBuilder.php` | Carriles completados → Excel de plantilla. |
| `public/api/planograma_analizar.php` | Paso 1. **Solo lectura.** |
| `public/api/planograma_cargar.php` | Paso 3. **Escribe:** traspasos y descuento de inventario. |
| `public/carga_planograma.php` + `assets/js/carga_planograma.js` | La pantalla. |
| `tests/Import/PlanogramaReaderTest.php` | 13 comprobaciones del lector. |

El archivo subido se guarda en un temporal y su ruta queda en la sesión bajo un
token. **El paso 3 vuelve a leer ese archivo y a analizarlo**: del navegador
solo se aceptan lote, caducidad y cantidades, y las cantidades se topan contra
la capacidad real. La estructura nunca sale del cliente.

## Tres cosas que se encontraron con el archivo real

**1. Espacio duro en el código de barras.** `PLANOGRAMA CXC` trae códigos
terminados en `U+00A0` (bytes `C2 A0`), que `trim()` no quita. Sin limpiarlo se
perdían 2 de 126 carriles **en silencio**. Lo resuelve
`ExcelPlanogramaReader::limpiar()`, que quita también el espacio de ancho cero y
el BOM.

**2. La plantilla no trae la columna de capacidad.**
`plantilla_carga_stock(4).xlsx` tiene 13 columnas y ninguna es la capacidad del
carril, pero `ExcelPlanimetriaReader::validarColumnasRequeridas()` **exige**
"Capacidad máxima del carril". Esa plantilla, tal cual, se rechaza con
`ExcelColumnasFaltantesException`. Por eso `PlanogramaExcelBuilder` emite las 13
columnas **más** `Capacidad máxima`.

**3. El planograma pide un carril que no existe.** La cabina 2 del planograma
declara 7 charolas de 9 carriles (101-169), pero `CarrilesFisicos` tope la
extensión en **68** (`ULTIMO_EXTENSION`), así que el **169** no existe en la
plantilla física. Y en la copia local las esclavas tienen 53 carriles (6
charolas), con lo que 159 y 161-168 tampoco están dados de alta todavía.

La pantalla distingue los tres casos porque se arreglan distinto:

- `sin_cabina` — la unidad no tiene registrada esa extensión.
- `fuera_de_plantilla` — el número no existe ni en el máximo físico de la app.
  O el planograma está mal, o la plantilla de la app se quedó corta.
- `no_registrado` — el carril es posible pero esa máquina no lo tiene de alta.
  Se resuelve con **Aplicar plantilla física** en la ficha de la unidad.

## Al desplegar

- `composer install` tiene que haber corrido: la pantalla usa PhpSpreadsheet.
- No hace falta tocar la base: no se crea ni se altera ninguna tabla.
- El permiso es el mismo que el de cargar stock (`Auth::requireAdmin()`).
