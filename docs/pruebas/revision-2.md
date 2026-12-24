# Revisión 2: bugs, seguridad y rendimiento antes de publicar

Fecha: 2026-12-23 · No se cambió código de la aplicación. Los arreglos esperan aprobación.

## Resumen

1. **Todavía no conviene publicar.** No hay hallazgos críticos, pero sí 9 de gravedad alta. Lo que ya existía sigue bien: los 294 tests anteriores pasan.
2. **Lo más urgente en datos:** dos personas que anulan la misma venta a la vez devuelven el stock dos veces (REV-01), y "Conteo inicial" en Productos deja mal el stock si ya hubo ventas (REV-02).
3. **Lo más urgente para la familia:** varias acciones normales terminan en pantalla de error (REV-03 a REV-05), y los colegios repetidos que ya existen no se pueden editar (REV-06).
4. **Permisos por rol y línea: bien.** Se recorrieron las páginas con cada cuenta y no se encontró cómo ver o cambiar datos de la otra línea. Falta actualizar Laravel y Filament, que tienen avisos de seguridad (REV-09).
5. **Rendimiento: suficiente.** Con 5.000 tallas y 100.000 movimientos, ninguna página medida pasó de 0,25 s en el computador local. Para vender hoy falta otra cosa: 339 de las 357 tallas que muestra la venta no tienen precio.

**Tests:** 401 en total; 343 pasan y 58 fallan. Los 58 son nuevos (`tests/Feature/Revision/`) y cada uno describe lo correcto, así que fallan a propósito hasta que se arregle el hallazgo.

## Estado de los arreglos (2026-12-23)

**Tanda 1 (antes de publicar): hecha.** REV-01, 02, 03, 04, 05, 06, 07, 09, 10, 11, 13, 14, 22, 24, 25, 26 y la decisión de REV-29.

| Hallazgo | Qué se hizo |
|---|---|
| REV-01, REV-24 | `lockForUpdate` de la venta al anular y de la talla al contar; migración `2026_12_23_100001` con índice único en `movimiento_reversado_id` (los dos kardex). |
| REV-02 | `registrarConteoInicial()` en los dos servicios de inventario: el stock queda igual a lo contado. |
| REV-03 | `AvisarSiFalla`: los errores de regla se muestran como aviso (precios, precios de material, crear tallas). |
| REV-04 | Precio de la pieza dentro del conjunto: carga la pieza sin filtro de línea, aviso en vez de error y "Borrar precio (error de hoy)". El administrador RM sí puede fijar el precio de las medias GL (decisión de negocio). |
| REV-05, REV-29 | La venta rechaza con un mensaje lo borrado o desactivado (decisión: avisar y no permitir). |
| REV-06, REV-22 | Las reglas de nombres solo se aplican si cambia el nombre; un colegio con el mismo nombre exacto que la prenda no bloquea. |
| REV-07 | `PrecioVenta` y `CostoCompra` no filtran la lectura por línea (`filtraLectura() = false`). |
| REV-09 | Laravel 13.49, Filament 5.12.7, Livewire 4.4.13, Symfony 8.2. Aviso de openspout aceptado en `composer.json` (`policy.advisories.ignore-id`, con el motivo). |
| REV-10, REV-11 | `BorrarErrorDeHoy`: también lo que todavía no empieza; el anterior vuelve a regir hasta el día antes del siguiente. |
| REV-13 | Unir: no hacia un colegio desactivado; conserva contacto y teléfono; limpia el nombre del conjunto; Unisex = sin género; choque de tarifas vigentes. |
| REV-14 | La tarifa de un admin de línea se cierra en su propia línea. |
| REV-25, REV-26 | Sin nombres ni cifras de negocio en los documentos; la IP sale del repositorio (`~/.rmsports-servidor`); se borra el temporal de Excel y se ignora `~$*`; el script de copia falla si `pg_restore` falla. |
| BUG-07 | Estaba oculto por BUG-02: las partes se cargan sin filtro de línea. |

Tests: 401; 366 pasan. Los 35 que fallan son de las tandas 2 y 3 (REV-12, 15–21, 23, 27, 28, 30, 32–34).

**REV-21 hecho (2026-12-23):** `NombreProducto` agrega color o género a los botones de Vender e Inventario cuando hay dos del mismo tipo en el colegio.

**Tanda 2 (después de publicar):** REV-12, 15, 16, 17, 18, 19, 20, 23, 27, 28, 30, 31, 32.
**Tanda 3 (cuando crezca el uso):** REV-33, 34, 35. **Datos:** REV-08 (cargar precios).

**Ojo:** la IP sigue en el historial de git (commits anteriores). El SSH solo acepta tu IP, así que el riesgo es bajo.

## Hallazgos

La evidencia "test" es un test que hoy falla en `tests/Feature/Revision/`: **P** = PreciosYVigencias, **C** = Catalogo, **V** = VentasEInventario, **R** = Rendimiento, **F** = CasosFaltantes.

### Alta

| ID | Tipo | Dónde | Qué pasa | Evidencia | Arreglo propuesto |
|---|---|---|---|---|---|
| REV-01 | bug | `VentaService.php:124`, `InventarioService.php:67` | Si dos personas anulan la misma venta en el mismo instante, los productos vuelven dos veces al inventario. | Dos procesos anularon las mismas 40 ventas a la vez: los dos recibieron "ok" en las 40 y quedaron 120 movimientos devueltos dos veces. Test F: KAR-02. | Bloquear la venta (`lockForUpdate`) y revisar su estado dentro de la transacción, más un índice único en `movimiento_reversado_id`. |
| REV-02 | bug | `ModelosTable.php:239`, `MaterialsTable.php:98` | "Conteo inicial" suma lo contado en vez de dejarlo como stock. Se venden 2, se cuentan 10 y queda 8. En materiales: ajuste de 5, se cuentan 12 y quedan 17. | Tests V: "Conteo inicial" (2). | Usar `registrarConteo`, como ya hace la pantalla Inventario. |
| REV-03 | bug | `PreciosVentaRelationManager.php:94`, `PreciosRelationManager.php:69`, `ModelosTable.php:321` | Registrar un segundo precio el mismo día (talla o material), o "Crear tallas que falten" con el rango al revés, termina en pantalla de error. | Tests P: "mismo día" (2). C: "rango al revés". | Atrapar el error y mostrar el mensaje, que ya está escrito. |
| REV-04 | bug | `PrecioVentaService.php:78`, `PreciosEnConjuntoRelationManager.php:61` | El administrador RM no puede poner ni corregir el precio de las medias (GL) dentro del Interior: siempre sale pantalla de error. El administrador general sí puede. Ese precio tampoco tiene "Borrar (error de hoy)". | Tests P: "precio de las medias" y "precio de una pieza del conjunto". | Cargar el producto de la pieza sin filtro de línea, atrapar el error y agregar el borrado del mismo día. |
| REV-05 | bug | `VentaService.php:226` y `:244` | Si se borra una talla que un vendedor tiene en su lista, su pantalla de venta queda en "No encontrado". La lista se guarda en la sesión, así que recargar no lo arregla. | Test V: VEN-10 (404). | Quitar de la lista lo que ya no existe y avisar. |
| REV-06 | adopción | `ColegioForm.php:63`, `PrendaForm.php:54` y `:62` | Un colegio repetido o un tipo de prenda con el colegio en el nombre no se puede guardar, ni para cambiar el teléfono o desactivarlo. | Tests C: "ya quedó repetido", "tipo de prenda antiguo". Datos reales: 3 pares de colegios repetidos y 8 de 36 tipos de prenda. | No aplicar la regla si el nombre no cambió. |
| REV-07 | bug | `PrecioVenta` (filtro por línea) | Al corregir la línea de un producto (GL → RM), el administrador RM deja de ver su precio. Si pone uno nuevo, quedan dos vigentes. | Tests P: "corregido de GL a RM" (2). Hoy hay 0 casos en la copia de producción. | Buscar el precio por el producto, no por la línea guardada en el precio. Revisar `CostoCompra`, que usa el mismo patrón (no probado). |
| REV-08 | adopción | Datos | De las 357 tallas que muestra la pantalla de venta (cada talla de conjunto cuenta aparte), 339 no tienen precio y no se pueden vender. | Recorrido con el volcado del 2026-12-22: 18 con precio, 339 sin precio. | Cargar precios antes de presentar la venta a la familia. "Falta precio" en Productos ya los lista. |
| REV-09 | seguridad | `composer.lock` | Laravel 13.33.0, Filament 5.9.0, Livewire 4.4.8 y Symfony tienen avisos publicados. El más cercano a este sistema: "Mounted action authorization can be bypassed" (Filament, corregido en 5.12.1), porque los permisos dependen de esas acciones. | `composer audit`. No se probó explotar ninguno. | Actualizar y volver a correr los tests. Hoy `composer update` se bloquea: Filament 5.12 exige `openspout` 4, que tiene otro aviso (archivos Excel maliciosos; solo el administrador general importa). Hay que aceptar ese aviso de forma explícita. |

### Media

| ID | Tipo | Dónde | Qué pasa | Evidencia | Arreglo propuesto |
|---|---|---|---|---|---|
| REV-10 | bug | `BorrarErrorDeHoy.php:59` | Con dos precios registrados hoy, borrar el primero deja dos vigentes. | Test P: "dos precios abiertos". | Permitir borrar solo el último de la serie. |
| REV-11 | bug | `BorrarErrorDeHoy.php:34` | Un precio mal escrito con fecha futura ya no se puede corregir al día siguiente: hay que esperar a que empiece. | Test P: "fecha futura". | Permitir borrar lo que todavía no empieza. |
| REV-12 | bug | `PrecioVentaService.php:107` | Un precio sin IVA se cobra con el IVA de cuando se registró, no con el de hoy: la pantalla muestra 11,50 y se cobra 11,20. | Test P: CFG-02. Hoy no afecta: 0 precios sin IVA y un solo IVA. | Usar siempre el IVA del día. |
| REV-13 | bug | `UnirCatalogoService.php:39-71`, `UnirCon.php:41` | "Unir con…" puede: esconder de la venta los productos si se queda el colegio desactivado; perder contacto y teléfono; dejar dos productos iguales (uno Unisex y otro sin género); dejar dos tarifas vigentes; dejar el nombre del colegio borrado en el conjunto. | Tests C: "al unir…", "unir con…", "unir colegios…" (5). Los 3 pares reales sí se unen sin error (ensayo deshecho). | Rechazar colegios desactivados, tratar vacío como Unisex, copiar los datos de contacto, revisar tarifas y limpiar el nombre. |
| REV-14 | bug | `TarifaManoObraService.php:29` | Si el administrador RM elige GL al registrar una tarifa, se guarda como RM sin cerrar la anterior: quedan dos vigentes. | Test C: "una tarifa que un administrador RM…". | Resolver primero la línea real. |
| REV-15 | bug | `EditTalla`, `EditResponsable`, `EditProveedor` | Borrar una talla o línea en uso da error de base de datos. Borrar una talla usada solo en costos de compra borra esos costos. Borrar un proveedor lo quita de productos y costos. | Tests C: "borrar…" (4). | Usar `SeBorraSoloSinUso` (regla 18). |
| REV-16 | bug | `SkuForm.php:30` | Se puede cambiar la talla de un registro con historial: su inventario pasa de la 34 a la 36. | Test C: "no deja cambiar de talla". | Bloquear producto y talla al editar. |
| REV-17 | adopción | Formularios de Productos y Conjuntos | Se puede crear dos veces el mismo producto o conjunto en un colegio, sin aviso. | Tests C: "crear dos veces" (2). | Avisar y no crear. |
| REV-18 | bug | `KitForm.php:50` | Un conjunto acepta piezas de otro colegio y luego no aparece en la venta. | Test C: "pieza de otro colegio". | Mostrar solo productos del colegio elegido. |
| REV-19 | bug | `VentaService.php:269` y `:455` | Un conjunto con precio propio, pero con piezas sin precio suelto, muestra 13,50 y no se deja vender. | Test V: "conjunto con precio propio". | Exigir precio suelto solo cuando se necesita para el reparto, o avisar qué falta. |
| REV-20 | bug | `CatalogoVentaService.php:74` | La pantalla de venta puede mostrar datos viejos hasta 1 hora: cambio de nombre de una prenda, talla borrada, o un precio que empieza a medianoche. Al cobrar sí se usa el precio correcto. | Tests V: "se entera al instante" (3). | Agregar a la versión la fecha, las prendas y tallas, y la cantidad de registros. |
| REV-21 | adopción | `CatalogoVentaService.php` | Dos sacos de distinto color o género salen con el mismo nombre en los botones: es fácil vender el equivocado. | Test V: "dos sacos". Hoy pasa en 2 casos reales. | Agregar color o género cuando el nombre se repite. |
| REV-22 | adopción | `NombresCatalogo.php:84` | Como existe un colegio llamado "Falda Azul" por error, no se puede crear el tipo de prenda "Falda Azul". | Test C: "mal creado". | Ignorar colegios desactivados y solo avisar si el nombre completo coincide. |
| REV-23 | bug | `UserForm.php:35` | Al editar un usuario, el correo se guarda con mayúsculas. PostgreSQL las distingue, así que puede fallar el ingreso o repetirse la cuenta. | Test C: "correo con mayúsculas" (comprueba lo guardado, no el ingreso). | Guardar siempre en minúsculas. |
| REV-24 | bug | `InventarioService.php:154` | Si dos personas guardan el conteo de la misma talla en el mismo instante, la corrección se aplica dos veces. | Dos procesos contaron lo mismo 40 veces: el final debía ser 1.039 y quedó 17. | Bloquear la talla durante el conteo. |
| REV-25 | seguridad | `deploy/copiar-produccion-a-local.sh`, `docs/pruebas/`, `docs/~$plantilla…xlsx` | El repositorio es público. El script trae la IP del servidor, que ya está publicada en `docs/guia-despliegue.md`. `bugs-hallados.md` nombra cuentas reales. El archivo temporal de Excel ya está subido. | Lectura de los archivos y `git ls-files`. | Quitar nombres y cifras antes de subir; borrar el temporal. |
| REV-26 | bug | `copiar-produccion-a-local.sh:44` | Si la restauración falla a medias, el script igual dice "Listo". | Lectura: el resultado que cuenta es el de `rm`, no el de `pg_restore`. No se ejecutó. | Guardar y revisar el resultado de `pg_restore`. |

### Baja

| ID | Tipo | Qué pasa | Evidencia | Arreglo propuesto |
|---|---|---|---|---|
| REV-27 | bug | El formulario acepta un precio de venta negativo. "1e5" escrito como precio se cobra como 100.000. | Tests P y V. | Mínimo y formato de precio. |
| REV-28 | bug | Error de base de datos o de PHP con cantidades enormes, con datos manipulados desde el navegador, con una talla que ya existe o con un material repetido en "Materiales que usa". No se guarda nada malo. | Tests V (4) y C (2). | Validar tope, tipo y repetidos. |
| REV-29 | bug | Un producto desactivado que ya estaba en la lista se puede cobrar. | Test V. | Decidir si se avisa o se bloquea. |
| REV-30 | bug | Una línea creada con la caja ya abierta no aparece en "Vendido hoy" ese día. | Test V. | Crear la fila que falte al vender. |
| REV-31 | bug | Si no hay ninguna caja abierta y dos vendedores hacen la primera venta a la vez, uno ve un error. No se duplica la caja. | Dos procesos a la vez: uno recibió "Unique violation". Con la caja de ayer abierta no pasa. | Reintentar al chocar. |
| REV-32 | adopción | No se reconocen como repetidos "Colegio…", "U. Educativa…" ni "Hno."; "U.E. La Salle" recibe el código UEUEL. | Tests C (4). | Agregar esas formas. |
| REV-33 | rendimiento | Las consultas crecen con las filas: Materiales (12 → 36 al pasar de 2 a 8 filas), pestaña Tallas (10 → 28), Tallas de productos (16 → 28), modales Precios y Conteo inicial, y los conjuntos en Vender. | Tests R (6). | Calcular stock y precio en una sola consulta por pantalla. |
| REV-34 | rendimiento | Cada movimiento de inventario deja una copia nueva del catálogo (unos 13 KB por colegio) en la tabla `cache`, y nada borra las vencidas. | Test R: 5 movimientos, 5 copias. | Una clave fija por colegio con la versión adentro. |
| REV-35 | bug | Correr los datos de ejemplo por segunda vez se detiene con error. No afecta a producción. | Solo lectura (`/code-review`); sin test. | Revisar si ya existe antes de crear. |

## Rendimiento medido

Base de prueba con 50 colegios, 500 productos, 5.000 tallas, 100.000 movimientos y 10.000 ventas. Se midió en el computador local, no en un servidor de 1 GB: los tiempos de producción serán mayores.

| Pantalla u operación | Consultas | Tiempo |
|---|---|---|
| Productos | 7 | 85 ms |
| Tallas de productos | 28 | 132 ms |
| Materiales | 44 | 190 ms |
| Tallas | 5 | 208 ms |
| Conjuntos / Inventario (sin colegio elegido) | 2 / 1 | 41 / 37 ms |
| Catálogo de venta, primera vez / en cada toque | 20 / 9 | 71 / 23 ms |
| Registrar una venta | 9 | 32 ms |
| Ventas de hoy (unas 100 ventas) | 9 | 108 ms |

La memoria llegó a 72 MB en un solo proceso.

**Índices propuestos:** `movimientos_inventario.movimiento_reversado_id` (único; baja de 12,6 a 0,04 ms y además cierra REV-01), `venta_lineas.venta_id` (de 1,5 a 0,1 ms) y `ventas.caja_id`. Con el volumen actual no son urgentes por velocidad.

## Cobertura de los casos de prueba

| Grupo | Casos A con test previo | Con test nuevo | Hoy falla |
|---|---|---|---|
| 1. Caso reportado | CR-04, 07, 08, 10 | CR-09 | — |
| 2. Cuentas | ACC-01 a 12 | — | — |
| 3. Líneas | LIN-02 a 06, 08 | LIN-01 (materiales y proveedores), LIN-07 (todas las páginas) | — |
| 4. Catálogo | CAT-01, 03, 04 | CAT-02, 05 | — |
| 5. Productos | PRO-01, 02, 04 a 08, 10 a 13 | PRO-03, 09 | — |
| 6. Conjuntos | CON-01 a 08 (de CON-08, solo borrar uno sin ventas) | CON-06 con el administrador RM | CON-06 (REV-04) |
| 7. Inventario | INV-01 a 06 | INV-04 (el 0 se ignora) | — |
| 8. Kardex | KAR-01 a 03 | KAR-04 | KAR-02 con dos personas a la vez (REV-01) |
| 9. Venta | VEN-01 a 07, 11 a 13 | VEN-08 | — |
| 10. Partes | PAR-01 a 06 | — | — |
| 11. Caja | CAJ-01 a 04 | CAJ-02 (sin motivo), CAJ-05 | — |
| 12. Cambio de talla | CAM-01 a 03 | CAM-04 | — |
| 13. No había | DEM-01 | DEM-02 | — |
| 14. Materiales | MAT-02, 04 a 06 | MAT-01, 03 | — |
| 15 y 16. Configuración | CFG-01, IMP-01 | CFG-02, CFG-03 | CFG-02 (REV-12), CFG-03 (REV-15) |
| 18. Datos | DAT-01 a 04 | — | — |

La columna "test previo" se armó por el nombre y tema de cada test, no volviendo a leer cada uno.

**Sin hacer:** los casos manuales (M) en el celular, entre ellos VEN-09, VEN-14, INV-07 y UX-01 a UX-04. No se abrió el navegador en esta revisión.

## Revisado y bien

- **Permisos:** administrador general, RM, GL, vendedor, taller y sin entrar, contra las páginas de lista, crear y editar del panel. Lo ajeno responde 403 o 404, o devuelve a vender.
- **Manipulación:** acciones ocultas o de la otra línea llamadas a mano, cantidades de otra línea, desarmar un producto ajeno, y rol o línea desde Mi perfil. Nada pasó.
- **HTML en nombres:** se muestra como texto en las pantallas probadas.
- **Dinero:** el reparto RM/GL sumó siempre el total en 24 combinaciones de precio y cantidad.
- **Caja:** las ventas de las 23:50 y las 00:10 quedan cada una en su día.
- **Dos vendedores a la vez:** 80 ventas simultáneas de la misma talla descontaron exactamente 80.
- **Datos reales:** con el volcado del 2026-12-22, 208 páginas cargaron con el administrador general y ninguna dio error con los de línea.
- **Solo por lectura:** enlaces firmados y de un solo uso, límite de intentos, CSRF, cabeceras, subida de archivos privada y sin SQL con datos pegados.

## Cómo repetirlo

- Tests nuevos: `php vendor/bin/pest --group=revision`. Todo: `php vendor/bin/pest`.
- La corrida final se hizo en 5 partes a la vez, cada una en su propia base; juntas son los 401 tests.
- REV-01, REV-24 y REV-31: dos procesos PHP que llaman al mismo servicio (`anular`, `registrarConteo`, `asegurarDeHoy`) con los mismos datos y a la misma hora exacta.

## Arreglos que salieron al armar la guía (2026-12-23)

La sesión que armó la guía para la familia encontró estos problemas. Se corrigieron con tests en `tests/Feature/Guia/`.

| # | Qué se arregló |
|---|---|
| 1 | Con la cuenta RM, la pieza GL del Interior (medias) ahora muestra su nombre y su línea en "Precio de cada pieza dentro del conjunto". |
| 2 | Tipos de prenda y conjuntos con "_" se muestran y se guardan con espacio ("Pantaloneta deportiva"). El código no cambia. |
| 3 | Un texto largo ya no se sale del botón en el celular. |
| 4 | Sin códigos a la vista: los avisos dicen "Camiseta deportiva talla 30", y el historial de una talla lleva ese nombre. |
| 5 | El ingreso tutea: "¿Olvidaste tu contraseña?", "Enviarme el enlace" (`lang/vendor/filament-panels/es/`). |
| 6 | Precios "$120,00" y cantidades "1" en el historial y en las piezas del conjunto. |
| 7 | **Regla nueva:** un precio puesto HOY se corrige registrándolo otra vez (botón Precios, Registrar nuevo precio, Fijar precio de pieza); el anterior vuelve a regir. Chocar con un precio de otro día sigue avisando. |
| 8 | Precios y Conteo inicial dicen "Guardar precios" y "Guardar conteo". |
| 9 | En el Interior, la venta numera los pasos: "1. Elige la talla de medias", "2. Elige la talla de interior". |

No se cambió, a propósito: después de cobrar se vuelve a elegir el producto (evita agregar por error a la venta del siguiente cliente), y las ventas de días anteriores no se anulan (la caja ya se cerró).
