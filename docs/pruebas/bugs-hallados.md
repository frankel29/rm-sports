# Bugs y hallazgos — RM Sports

Fecha: 2026-12-22 · Estado: **revisión de código + diagnóstico con datos de
producción (solo lectura).** El resto se confirma o se descarta con los casos de
[casos-de-prueba.md](casos-de-prueba.md). No se ha corregido nada todavía.

Gravedad: **Alta** = la familia ve datos equivocados o no puede trabajar ·
**Media** = falla en un caso concreto o rompe una regla de CLAUDE.md ·
**Baja** = raro o solo molesta.

| ID | Gravedad | Estado | Resumen | Test |
|---|---|---|---|---|
| BUG-01 | Alta | ✅ **Corregido** 2026-12-22 | Los exteriores no aparecían en "Productos". **Era la causa del caso reportado.** Ahora aparecen marcados "Conjunto en una funda". | CR-04 |
| BUG-02 | Media | ✅ **Corregido** 2026-12-22 | El stock podía cambiar según quién mirara. Ahora suma todos los movimientos de la talla. | CR-10 |
| BUG-03 | Media | ✅ **Corregido** 2026-12-22 | Precios, costos, tarifas e IVA se podían editar y borrar. Ahora no se editan; lo nuevo cierra lo anterior; solo se borra un error de hoy. | PRO-11, PRO-12, MAT-04, MAT-06, CFG-01 |
| BUG-04 | Alta | ✅ **Corregido** 2026-12-22 | El admin RM no podía guardar el Interior con medias GL. | LIN-04, CON-04 |
| BUG-05 | Baja | ✅ **Corregido** 2026-12-22 | "Quedan" desactualizado en la venta para un admin de línea. | CR-09, VEN-12 |
| BUG-06 | Media | ✅ **Corregido** 2026-12-22 | Borrar un material con historial daba error; ahora explica "desactívalo". | MAT-05 |
| BUG-07 | Baja | ✅ **Corregido** 2026-12-23 (estaba oculto por BUG-02; lo destapó la revisión 2) | "Piezas sin su par" se caía con piezas de otra línea. | LIN-08 |
| BUG-08 | Media | ✅ **Hecho** 2026-12-22 (aviso, sin bloquear) | Al abrir o guardar una talla, tipo de prenda o colegio que también usa la otra línea, sale un aviso. | DAT-04 |
| BUG-09 | Alta | ✅ Evitar y unir: **hechos** 2026-12-23 · ⏳ falta limpiar producción (plan-bug-09-10.md, parte C) | Colegios repetidos: Hermano Miguel ×2, Victoria Vásconez Cuvi ×4, Primero de Abril ×2, Ramón Barba Naranjo ×2, y productos escritos como colegio. | DAT-01 |
| BUG-10 | Media | ✅ Evitar y unir: **hechos** 2026-12-23 · ⏳ falta limpiar producción (parte C) | Tipos de prenda repetidos o con el nombre del colegio y guiones bajos. | DAT-02 |
| BUG-11 | Alta | ✅ **Hecho** 2026-12-22 (la herramienta); **falta poner los precios** | Productos tiene columna "Precio" (cuántas tallas faltan) y filtro "Solo los que les falta precio"; Conjuntos muestra "faltan N precios". Los precios los tiene que poner la familia. | DAT-03 |
| BUG-12 | Media | ✅ **Corregido** 2026-12-22 | La pestaña "Precios" de un material se rompía. | MAT-04 |

## Arreglos (2026-12-22)

| Bug | Qué se cambió |
|---|---|
| BUG-01 | `ModelosTable`: ya no oculta los productos con piezas; los marca "Conjunto en una funda". El test viejo que exigía lo contrario se actualizó. |
| BUG-02, BUG-05 | `FiltraPorResponsable` tiene `filtraLectura()`; `MovimientoInventario` y `MovimientoMaterial` devuelven `false`: se leen siempre desde su talla o su material, que ya están filtrados. La escritura sigue protegida (inmutables). |
| BUG-03 | Acción nueva `BorrarErrorDeHoy`: sin Editar; Borrar solo lo registrado hoy, y el anterior vuelve a quedar vigente. Costos de compra, IVA y tarifas pasan por su servicio (nuevo `TarifaManoObraService`), que cierra la vigencia anterior y rechaza fechas anteriores. Se quitaron las páginas Editar de IVA y tarifas. |
| BUG-04 | `KitForm`: el selector de piezas no usa el filtro de línea. |
| BUG-06 | `Material` usa `SeBorraSoloSinUso` con su motivo. |
| BUG-08 | `CatalogoCompartido` + trait `AvisaSiEsCompartido` en Editar talla, tipo de prenda y colegio. |
| BUG-11 | Columna y filtro en Productos; "faltan N precios" en Conjuntos (`ModelosTable::sinPrecioVigente()`). |
| BUG-12 | `money(..., decimalPlaces: 4)`. |

Tests: suite anterior 266 ✔; `tests/Feature/Hallazgos` 17 tests: 15 ✔, 2 ✘ (BUG-09 y BUG-10, pendientes del plan aparte).

**Para la guía de la familia:** un precio se corrige el mismo día con "Borrar (error de hoy)" y registrándolo de nuevo. Un error de un día anterior se corrige registrando un precio nuevo desde hoy.

## Resultado de los tests (2026-12-22)

`tests/Feature/Hallazgos/HallazgosTest.php` (grupo `hallazgos`): 12 tests, 1 pasa y 11 fallan.
Cada test describe el comportamiento correcto, así que el que falla confirma el bug.
La suite anterior (266 tests) sigue pasando completa. Para correrla sin los hallazgos:
`php vendor/bin/pest --exclude-group=hallazgos`.

## Diagnóstico con producción (2026-12-22, solo lectura)

- **Cuentas (CR-01):** las cuentas de administración RM tienen rol Administrador + Vendedor y línea **RM**. Correcto.
- **Exteriores (CR-02):** Hermano Miguel y La Salle tienen su Exterior con línea **RM**, activo y con sus 2 piezas (chompa + pantalón deportivos, también RM). Correcto.
- **Movimientos (CR-03):** ninguno tiene una línea distinta a la de su producto. BUG-02 no afecta los datos actuales.
- **Reproducción (copia local de producción, con una cuenta de administración RM):** ve los 2 exteriores y el mismo stock que el administrador general (las mismas cantidades talla por talla). Pero la lista **Productos** le muestra **0 exteriores**: solo chompas, pantalones, camiseta y pantaloneta. → **BUG-01 confirmado como causa.**

---

## BUG-01 — Los exteriores no aparecen en "Productos"

- **Dónde:** `app/Filament/Resources/Modelos/Tables/ModelosTable.php` (`->modifyQueryUsing(fn ($q) => $q->doesntHave('partes'))`).
- **Qué pasa:** todo producto que tiene piezas (exterior, terno caqui) se esconde de Productos a propósito y solo se ve en Conjuntos. Al buscar "Exterior" en Productos no aparece, para ningún usuario. Además, los filtros de Productos (colegio, línea, se fabrica/compra) se recuerdan entre visitas y pueden esconder más productos sin que se note.
- **Relación con el caso reportado:** es la explicación más probable de "con el administrador RM no veo los exteriores", si los buscaste en Productos.
- **Arreglo propuesto (no aplicado):** mostrarlos también en Productos con la etiqueta "conjunto en una funda", o poner arriba de Productos un aviso con enlace: "Los exteriores y ternos están en Conjuntos". Revisar si conviene no recordar los filtros.

## BUG-02 — El stock puede cambiar según quién mire

- **Dónde:** `MovimientoInventario` usa `FiltraPorResponsable`; `InventarioService::registrar()` copia la línea del producto al movimiento en el momento de registrarlo. Todo cálculo de stock (`stock()`, `stockPorSku()`, `kardex()`, `tieneInventarioInicial()`, `reversar()`) pasa por ese filtro.
- **Qué pasa:** si un producto se cargó con la línea equivocada (por ejemplo GL) y después se corrigió a RM, sus movimientos anteriores siguen siendo de GL. El admin RM ve el producto pero sin ese stock (puede ver 0 o negativos). El admin GL no ve el producto, pero sus movimientos siguen contando para él. El administrador general ve el número correcto. Contradice CLAUDE.md: "El stock NO se separa por responsable".
- **Relación con el caso reportado:** segunda explicación posible, si los exteriores sí aparecían pero sin cantidades. CR-03 lo confirma o lo descarta con una consulta de solo lectura.
- **Arreglo propuesto (no aplicado):** que el stock no dependa de la línea del movimiento (filtrar por la línea actual del producto del SKU, o calcular el stock sin el filtro). Los movimientos no se editan nunca (regla 6); si hay movimientos con la línea vieja, se decide contigo cómo tratarlos.

## BUG-03 — Precios, costos, tarifas e IVA se pueden editar y borrar

- **Dónde:**
  - `app/Filament/RelationManagers/PreciosVentaRelationManager.php`: botones Editar y Borrar sobre precios de venta ya registrados.
  - `app/Filament/Resources/Materials/RelationManagers/PreciosRelationManager.php`: igual con precios de materiales.
  - `app/Filament/Resources/Modelos/RelationManagers/CostosCompraRelationManager.php`: crea, edita y borra costos directo, sin cerrar la vigencia anterior (no usa `CostoCompraService`).
  - Tarifas de mano de obra e IVA: se crean, editan y borran directo, sin cerrar la vigencia anterior (`ConfiguracionIvaService` existe pero el formulario no lo usa).
- **Qué pasa:** se puede reescribir la historia de precios y costos, o dejar dos vigentes a la vez. Contradice la regla 9 ("Nunca sobrescribir"). Las ventas ya registradas guardan su propio precio, así que lo vendido no cambia; lo que se pierde es el historial que la fase 2 necesita.
- **Arreglo propuesto (no aplicado):** quitar Editar/Borrar de esas pestañas (dejar solo "Registrar nuevo") y que todos los formularios con vigencia pasen por su servicio.

## BUG-04 — Un admin RM podría no poder guardar el Interior

- **Dónde:** `app/Filament/Resources/Kits/Schemas/KitForm.php`: el selector de piezas usa la relación `modelo`, que se filtra por la línea del usuario.
- **Qué pasa (sospecha):** el Interior de RM lleva medias de GL. Al abrirlo como admin RM, la pieza GL no está entre las opciones: puede verse vacía y, al guardar, la validación podría rechazarla o quitarla. La pantalla Conjuntos sí deja abrir ese conjunto al admin RM, así que es un camino normal.
- **Arreglo propuesto (no aplicado):** cargar las opciones de piezas sin el filtro de línea (solo productos del mismo colegio) y conservar el resto de las protecciones.

## BUG-05 — "Quedan" desactualizado en la pantalla de venta para un admin de línea

- **Dónde:** `CatalogoVentaService::productos()`: la "versión" de la caché usa `MovimientoInventario::query()->max('id')`, que pasa por el filtro de línea (lo demás usa `withoutGlobalScopes()`).
- **Qué pasa:** un admin RM que vende ve una versión que no cambia cuando solo hay movimientos de GL. Puede ver el stock de productos GL atrasado hasta una hora. El cobro no se afecta (el precio y la salida se calculan en el momento).
- **Arreglo propuesto (no aplicado):** calcular esa versión sin el filtro de línea.

## BUG-06 — Borrar un material con historial muestra un error

- **Dónde:** `Material` no usa `SeBorraSoloSinUso`; la base impide borrar materiales con precios, movimientos o líneas de BOM (`restrictOnDelete`). La tabla y la edición tienen Borrar.
- **Qué pasa:** en vez de "desactívalo en vez de borrarlo" aparece una pantalla de error.
- **Arreglo propuesto (no aplicado):** agregar `SeBorraSoloSinUso` a `Material` con su motivo, como en productos y colegios.

## BUG-07 — "Piezas sin su par" se cae con piezas de otra línea (CORREGIDO 2026-12-23)

- **Actualización:** el primer test pasaba solo porque BUG-02 escondía el stock de la pieza de la otra línea. Al corregir BUG-02 apareció el error; se corrigió cargando las partes sin el filtro de línea.

- **Resultado del test:** la pantalla carga sin error con una pieza de la otra línea. Se deja el test como protección.

- **Dónde:** `PiezasSueltasService::sinSuPar()`: carga `parte` con el filtro de línea y usa `$p->parte->skus` sin comprobar que exista.
- **Qué pasa:** solo si un exterior de una línea tiene una pieza de la otra (hoy no debería pasar: el exterior es todo RM). La pantalla Inventario daría error para ese colegio.
- **Arreglo propuesto (no aplicado):** cargar las partes sin el filtro de línea, igual que en Conjuntos.

## BUG-08 — Catálogos compartidos editables por admins de línea

- **Dónde:** Colegios, Tipos de prenda y Tallas no tienen línea y no tienen protección por rol.
- **Qué pasa:** un admin RM puede renombrar la talla "40" o el tipo de prenda "Pantalón" y el cambio afecta también a GL. El formulario de tallas avisa, pero no lo impide.
- **Decisión (2026-12-22):** ambos (administrador general y de línea) pueden editar, pero al guardar un cambio sobre algo que también usa la otra línea debe salir un aviso. En principio no debería pasar; el aviso es la contingencia.

## BUG-12 — La pestaña "Precios" de un material se rompe

- **Dónde:** `app/Filament/Resources/Materials/RelationManagers/PreciosRelationManager.php`, línea 55: `->money('USD', decimals: 4)`. En esta versión de Filament el parámetro se llama `decimalPlaces`.
- **Qué pasa:** al abrir un material, la pestaña de precios da error ("Unknown named parameter $decimals"). Nadie puede ver ni registrar precios de materiales desde la pantalla.
- **Cómo se encontró:** al correr el test de BUG-03 para materiales. Ese test de BUG-03 no se puede evaluar hasta arreglar este.
- **Arreglo propuesto (no aplicado):** cambiar a `decimalPlaces: 4` (una palabra).

## BUG-09 — Colegios repetidos

- **Qué hay en producción:** 21 colegios. "Unidad Educativa Hermano Miguel" existe 2 veces (UEHM y UEHM2), "Victoria Vásconez Cuvi" 4 veces (UEVVC con el nombre corto y UEVVC2/3/4 con el largo), "Primero de Abril" 2 veces (UEPA y UEPA2), "Ramón Barba Naranjo" 2 veces (UERBN y UERBN2). Además hay "colegios" que en realidad son productos: "Falda Azul" (UEFA) y "Medidas Blancas" (UEMB, con las medias blancas adentro), y "Unidad genética" (genérico).
- **Por qué pasa:** el formulario de producto tiene un "+" para crear un colegio al vuelo, y nada impide crear uno con el mismo nombre (ni avisa si ya existe con el nombre corto o largo). Cada producto de Hermano Miguel cargado otro día terminó en UEHM2.
- **Efecto:** los productos de un mismo colegio quedan repartidos: en Inventario y en la pantalla de venta "Hermano Miguel" aparece dos veces con productos distintos en cada una.
- **Arreglo propuesto (no aplicado):** no permitir dos colegios con el mismo nombre (sin contar "Unidad Educativa", tildes ni mayúsculas), avisar "ya existe" en el alta rápida y una herramienta para **unir** colegios repetidos (mover sus productos al bueno y desactivar el repetido; no se borra nada usado).

## BUG-10 — Tipos de prenda repetidos o con nombres de colegio

- **Qué hay en producción:** 36 tipos de prenda. Repetidos: "Chompa del Diario" (CHOMPA_DIARIO y CHOMPA_DIARIO2), "Medias de Cultura Fisca" ×2. Con guion bajo, que la familia ve tal cual: "Chompa_deportiva", "Pantalon_deportivo", "Camiseta_deportiva". Con el colegio dentro: "Saco del Hermano Miguel", "Camisas del Ramon Barba Naranjo", "Medias del Primero de Abril"… En La Salle hay además dos productos de medias casi iguales (UELS-MEDIAS-BLANCA y UELS-MEDIAS-BLANCO).
- **Por qué pasa:** el mismo "+" del formulario de producto crea tipos de prenda sin revisar si ya existe uno igual, y no explica que el colegio ya va en el producto.
- **Arreglo propuesto (no aplicado):** nombre de tipo de prenda único, aviso "ya existe", ayuda en el campo ("Saco, no Saco del Hermano Miguel: el colegio ya lo eliges arriba") y la misma herramienta de unir.

## BUG-11 — Casi nada tiene precio

- **Qué hay en producción:** 17 precios para 347 tallas. Solo tienen precio el Exterior de La Salle (completo), las medias de La Salle y una talla suelta de otros tres productos. El **Exterior de Hermano Miguel tiene inventario y ninguna talla con precio**: en la pantalla de venta sale "no tiene precio. Avisa al administrador" y no se puede vender.
- **Por qué pasa:** no es un error del código, pero el sistema no avisa en ningún lado qué productos no tienen precio.
- **Arreglo propuesto (no aplicado):** en Productos y Conjuntos, una marca "sin precio" (o un filtro "Falta precio") y un aviso en Inventario. Incluirlo en la guía para la familia.

---

## Observaciones (no son bugs, pero conviene decidir)

1. **Lo anotado en "No había" no se ve en ninguna pantalla.** Se guarda bien, pero nadie de la familia puede consultarlo.
2. **Cualquier vendedor puede anular cualquier venta del día**, incluso las de otra persona. ¿Está bien así?
3. **`Formato::leerNumero("1.250")` se lee como 1,25**, no 1250. Con los precios actuales (menos de $100) es poco probable que alguien lo escriba así.
4. **`CostoCompraService` y `ConfiguracionIvaService` no rechazan fechas anteriores** a una ya registrada (los precios de venta y de materiales sí).
5. **`resources/views/welcome.blade.php` no se usa** (la raíz redirige). Se puede borrar.
6. **Los scripts de `deploy/` ya tenían una cabecera completa**: no se tocaron.
7. **La caja del 05/11/2026 sigue abierta** (las únicas 2 ventas fueron pruebas y están anuladas). Se cerrará sola, sin diferencias, con la próxima venta. No es un error.
8. **Hay una cuenta RM desactivada.** Confirmar si es a propósito.
9. **El Exterior de La Salle no tiene "de cuánto en cuánto"** (los demás exteriores tienen 2). Sus 9 tallas están bien, pero si se amplía el rango tomaría tallas que no van.
