# Casos de prueba — RM Sports

Fecha: 2026-12-22 · Estado: **APROBADO (2026-12-22).** Ejecutados: CR-01 a CR-04
y CR-08 (ver resultados al final).

Para probar con los datos reales sin tocar producción:
`bash deploy/copiar-produccion-a-local.sh` crea la base local
`rm_sports_prod_copia`; luego `DB_DATABASE=rm_sports_prod_copia php artisan serve --port=8011`.

Este documento lista los casos para probar cada funcionalidad del sistema antes
de pedirle a la familia que lo use más. Salen de revisar todo el código. Los
casos marcados con **BUG-xx** comprueban una sospecha anotada en
[bugs-hallados.md](bugs-hallados.md).

## Cómo leer cada caso

| Columna | Significado |
|---|---|
| **ID** | Código del caso (se usa en el informe de resultados). |
| **Quién** | Cuenta con la que se prueba: **AG** = administrador general (sin línea), **ARM** = administrador RM, **AGL** = administrador GL, **VEN** = vendedor, **TAL** = taller, **—** = sin entrar. |
| **Qué hacer** | Pasos. |
| **Qué debe pasar** | Resultado correcto según CLAUDE.md y `docs/entendimiento-del-negocio.md`. |
| **Tipo** | **A** = se automatiza con un test Pest (corre solo, sin tocar datos reales) · **M** = manual en el navegador (celular de preferencia) · **D** = consulta de **solo lectura** a la base. |
| **P** | Prioridad: 1 = bloquea el uso diario, 2 = importante, 3 = menor. |

## 0. Preparación (antes de ejecutar)

| ID | Qué hacer | Qué debe pasar |
|---|---|---|
| PREP-01 | Bases locales (2026-12-22): `rm_sports_prod_copia` (copia de producción, la usa `.env` y la sesión de la guía) y `rm_sports_prod_copia_pests` (la usa `phpunit.xml`; los tests la vacían y la rearman en cada corrida). **Nunca producción.** | Cada sesión escribe solo en su base. |
| PREP-02 | Tener las cuentas: AG, ARM (rol Administrador + línea RM), AGL (Administrador + GL), VEN (Vendedor, sin línea), TAL (Taller). | Las 5 cuentas entran según su rol. |
| PREP-03 | Datos mínimos de Hermano Miguel: Exterior RM (chompa + pantalón en una funda, tallas 28–44 de 2 en 2), Interior RM (camiseta + pantaloneta RM + medias GL en fundas separadas), un Saco de lana GL (40–75 de 5 en 5), un producto comprado. Precios y conteo inicial en todos. | Datos listos para todos los casos. |
| PREP-04 | Para los casos **D** sobre producción: solo `SELECT`, con permiso tuyo, y copiando el resultado sin datos personales. | Nada se modifica en producción. |

## 1. Caso reportado: el administrador RM no ve los exteriores

Objetivo: reproducir y encontrar la causa. Hay tres sospechas (BUG-01, BUG-02 y
datos mal cargados); estos casos las separan.

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| CR-01 | D | En producción: `SELECT u.email, u.roles, r.codigo FROM users u LEFT JOIN responsables r ON r.id=u.responsable_id` (solo la cuenta del administrador RM). | La cuenta tiene rol ADMIN y línea **RM** (no GL ni vacía). | D | 1 | — |
| CR-02 | D | En producción: los productos "Exterior" con su línea: `SELECT m.id, m.codigo, r.codigo AS linea, m.activo, (SELECT count(*) FROM modelo_partes p WHERE p.modelo_id=m.id) AS partes FROM modelos m JOIN responsables r ON r.id=m.responsable_id JOIN prendas pr ON pr.id=m.prenda_id WHERE pr.nombre ILIKE '%exterior%' OR pr.nombre ILIKE '%chompa%' OR pr.nombre ILIKE '%pantal%'`. | Todos los exteriores, chompas y pantalones RM tienen línea **RM**, están activos y el exterior tiene 2 partes. | D | 1 | — |
| CR-03 | D | En producción: movimientos cuya línea no coincide con la del producto: `SELECT mi.sku_id, mi.responsable_id AS linea_mov, m.responsable_id AS linea_prod, count(*) FROM movimientos_inventario mi JOIN skus s ON s.id=mi.sku_id JOIN modelos m ON m.id=s.modelo_id WHERE mi.responsable_id IS DISTINCT FROM m.responsable_id GROUP BY 1,2,3`. | **Ninguna fila.** Si hay filas, se confirma BUG-02. | D | 1 | BUG-02 |
| CR-04 | ARM | Menú **Productos**, sin filtros. Buscar "Exterior". | Hoy **no aparece** (el sistema lo esconde a propósito y lo muestra en Conjuntos). Para la familia esto es un bug: debería aparecer o haber un aviso "los exteriores están en Conjuntos". | M + A | 1 | BUG-01 |
| CR-05 | AG | Lo mismo que CR-04 con el administrador general. | Mismo resultado que ARM (confirma que no es un tema de permisos sino de la pantalla). | M | 1 | BUG-01 |
| CR-06 | ARM | Menú **Productos**: revisar si arriba quedó puesto un filtro (Colegio, Línea o "Se fabrica o se compra") de una visita anterior. Quitarlo. | Los filtros se recuerdan en la sesión; al quitarlos aparecen todos los productos de RM (menos los exteriores). | M | 2 | BUG-01 |
| CR-07 | ARM | Menú **Conjuntos**. | Aparece el Exterior de cada colegio con etiqueta RM, "en una funda", piezas "chompa + pantalón", y se puede abrir. | M + A | 1 | — |
| CR-08 | ARM | Menú **Inventario** → colegio → "Cuánto hay". | Aparece "Exterior · conjunto" con todas sus tallas y las mismas cantidades que ve el AG. | M + A | 1 | BUG-02 |
| CR-09 | ARM vs AG | Pantalla de venta → mismo colegio → Exterior. | Mismas tallas, precios y "quedan" para ARM y AG. | M + A | 1 | BUG-05 |
| CR-10 | AG → ARM | (Base de prueba) Crear un exterior con línea GL, hacer el conteo inicial, cambiarle la línea a RM. Entrar como ARM e ir a Inventario. | El exterior debe mostrar el stock contado. Hoy se espera que muestre **0** porque el conteo quedó guardado como GL. | A | 1 | BUG-02 |

## 2. Ingreso y cuentas

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| ACC-01 | AG | Entrar desde `/` y desde `/admin`. | Pide el código del correo (dos pasos) y llega a Inventario. | M + A | 1 |
| ACC-02 | ARM / AGL | Entrar. | No pide código; llega a Inventario del panel. | A | 1 |
| ACC-03 | VEN | Entrar y luego abrir `/admin` a mano. | Llega a la pantalla de venta; `/admin` lo devuelve a vender, sin error. | A | 1 |
| ACC-04 | TAL | Entrar. | No entra; mensaje claro. | A | 2 |
| ACC-05 | — | "Crear cuenta" con correo nuevo. | Mensaje "Revisa tu correo"; llega el correo de confirmación; la cuenta queda Pendiente sin roles. | A | 2 |
| ACC-06 | — | "Crear cuenta" con un correo que ya existe. | En pantalla, el mismo mensaje que ACC-05; al dueño le llega "Ya tienes cuenta". | A | 3 |
| ACC-07 | — | Entrar con cuenta pendiente / sin confirmar / desactivada (contraseña correcta). | Explica el motivo en palabras simples. Con contraseña incorrecta, mensaje genérico. | A | 2 |
| ACC-08 | AG | Usuarios → Pendientes → Aprobar con roles y línea. | No deja aprobar si no confirmó el correo; al aprobar, llega el correo "Cuenta aprobada". | A | 2 |
| ACC-09 | AG | Nueva cuenta (sin contraseña) → la persona abre el enlace y elige contraseña. Abrir el enlace otra vez. | La primera vez guarda; la segunda dice "Este enlace ya se usó". | A | 2 |
| ACC-10 | AG | Desactivar una cuenta que tiene la sesión abierta en otro equipo. | En la siguiente acción, el otro equipo queda fuera. Sus ventas se conservan. Reactivar la devuelve. | A | 2 |
| ACC-11 | AG | Intentar quitarse el rol Administrador o ponerse una línea siendo el único administrador general. | Error en el formulario: "Debe quedar al menos un administrador general activo". | A | 1 |
| ACC-12 | — | "¿Olvidaste tu contraseña?" con correo existente y no existente. | Mismo mensaje; solo sale correo a la cuenta activa. | A | 3 |
| ACC-13 | cualquiera | Mi perfil → cambiar contraseña sin dar la actual / dándola. | Sin la actual no deja; con la actual guarda. | M | 3 |

## 3. Permisos por línea (RM / GL)

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| LIN-01 | ARM | Productos, Materiales, Proveedores, Gastos y Tarifas. | Solo ve los de RM y los compartidos (sin línea). | A | 1 | — |
| LIN-02 | ARM | Crear un producto eligiendo línea GL. | Se guarda como RM (el sistema fuerza su línea). | A | 1 | — |
| LIN-03 | ARM | Editar un proveedor compartido (sin línea). | No deja: "solo el administrador general puede modificarlo". | A | 2 | — |
| LIN-04 | ARM | Abrir el Interior de RM (lleva medias GL) en Conjuntos y guardar sin cambios. | Se ven las 3 piezas con su nombre y guarda sin error. | M + A | 1 | BUG-04 |
| LIN-05 | AGL | Conjuntos. | Ve el Interior de RM (porque lleva sus medias) con "lo administra RM", sin enlace. No ve conjuntos de RM sin piezas GL. | A | 2 | — |
| LIN-06 | ARM | Tallas / Tipos de prenda / Colegios: cambiar el nombre de una talla o de un tipo de prenda que también usa GL. | Hoy deja y el cambio afecta a GL. Decidir si se bloquea o solo se avisa. | A | 2 | BUG-08 |
| LIN-07 | ARM / AGL | Entrar a Usuarios, Líneas, IVA o `/admin/importar-plantilla` escribiendo la dirección. | 403 (prohibido). Solo el AG entra. | A | 1 | — |
| LIN-08 | ARM | Inventario → Piezas sin su par, con un exterior RM cuya pieza es de GL (caso raro). | La pantalla carga sin error. | A | 3 | BUG-07 |

## 4. Colegios, tipos de prenda y tallas

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| CAT-01 | AG | Crear "Unidad Educativa Victoria Vascones Cuvi". | El código se arma solo mientras se escribe: UEVVC. Un segundo colegio con las mismas iniciales recibe UEVVC2. | A | 2 |
| CAT-02 | AG | Corregir el nombre de un colegio ya creado. | Conserva su código. | A | 3 |
| CAT-03 | AG | Borrar un colegio con productos / sin productos. | Con productos: no borra y explica "desactívalo". Sin productos: borra. | A | 2 |
| CAT-04 | AG | Crear tipo de prenda "Saco de lana". | Código SACO_LANA. | A | 3 |
| CAT-05 | AG | Lista de Tallas. | Ordenadas de menor a mayor y con los tipos de prenda que usan cada una. | A | 3 |

## 5. Productos

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| PRO-01 | ARM | Crear "Chompa" de Hermano Miguel, fabricado, tallas 28 a 44 de 2 en 2. | Código UEHM-CHOMPA; se crean 9 tallas (28, 30… 44) y ninguna otra. | A | 1 | — |
| PRO-02 | AGL | Crear "Saco de lana", 40 a 75 de 5 en 5. | 8 tallas (40, 45… 75); no toma la 42 ni la 44 de los exteriores. | A | 1 | — |
| PRO-03 | ARM | Poner "de 2 en 2" con tallas 4-6 o S. | Error claro: "deja vacío De cuánto en cuánto". | A | 2 | — |
| PRO-04 | ARM | Talla hasta menor que talla desde. | Error claro; no guarda. | A | 2 | — |
| PRO-05 | ARM | Editar y ampliar el rango. | Agrega solo las tallas nuevas; las viejas siguen. | A | 2 | — |
| PRO-06 | ARM | Botón **Precios**: escribir "mismo precio para todas" y cambiar dos tallas. | Guarda solo las tallas con precio nuevo; las vacías quedan igual. | A | 1 | — |
| PRO-07 | ARM | Precios con fecha anterior a un precio ya registrado. | No guarda ninguno y explica que use una fecha más reciente. | A | 1 | — |
| PRO-08 | ARM | Botón **Conteo inicial** dos veces en la misma talla. | La segunda vez la talla ya contada aparece bloqueada ("usa Ajuste"). | A | 1 | — |
| PRO-09 | ARM | Pestaña Tallas → apagar "Se sigue vendiendo" de una talla. | La talla desaparece de Inventario y de la pantalla de venta. | A | 2 | — |
| PRO-10 | ARM | Borrar un producto con ventas o inventario / sin uso. | Con uso: no borra y explica. Sin uso: borra con sus tallas y precios. | A | 2 | — |
| PRO-11 | ARM | Pestaña Tallas → Historial → pestaña "Precios de venta" → **Editar** un precio viejo. | No debería dejar (regla 9: nunca sobrescribir). Hoy deja editar y borrar. | A | 1 | BUG-03 |
| PRO-12 | ARM | Producto comprado → pestaña "Costos de compra": crear dos costos seguidos. | El primero debería quedar cerrado (vigente hasta). Hoy queda abierto y se puede editar/borrar. | A | 2 | BUG-03 |
| PRO-13 | ARM | Producto fabricado → "Materiales que usa": línea general + línea para talla 34. | Para la 34 vale la de la talla; para las demás, la general. | A | 3 | — |

## 6. Conjuntos

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| CON-01 | ARM | Conjuntos → Nuevo → "todo va en una funda" → colegio, Exterior, piezas Chompa y Pantalón. | Queda el exterior "en una funda" con "chompa + pantalón". | A | 1 | — |
| CON-02 | ARM | Lo mismo con una sola pieza. | Pide al menos dos piezas. | A | 2 | — |
| CON-03 | ARM | Nuevo → "cada pieza tiene su funda". | Lleva al formulario del conjunto (Interior). | A | 2 | — |
| CON-04 | ARM | Crear Interior: camiseta y pantaloneta RM, medias GL. | Guarda las 3 piezas. Si el selector no muestra las medias GL, se confirma BUG-04. | M + A | 1 | BUG-04 |
| CON-05 | ARM | Interior → pestaña de precios → precio por talla 34. | Guarda con vigencia; no cierra los precios de otras tallas. | A | 1 | — |
| CON-06 | ARM | Interior → "Precio de cada pieza dentro del conjunto" → medias $1,50. | Queda el precio fijo de GL dentro del conjunto. | A | 1 | — |
| CON-07 | ARM | Filtro por colegio en Conjuntos. | Solo los de ese colegio. | A | 3 | — |
| CON-08 | ARM | Borrar un conjunto vendido / no vendido. | Vendido: no borra y explica. No vendido: borra sin dejar precios sueltos. | A | 2 | — |

## 7. Pantalla Inventario (celular)

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| INV-01 | ARM | Cuánto hay → colegio. | Productos de RM con sus tallas y total; negativos en rojo con la explicación. | A | 1 | BUG-02 |
| INV-02 | ARM | Contar → producto → escribir 3 tallas, dejar el resto vacío. | Solo guarda esas 3; si todo coincide dice "todo coincidía". | A | 1 | — |
| INV-03 | ARM | Contar con "2a" o "-1". | No guarda nada y pide números enteros. | A | 1 | — |
| INV-04 | ARM | Llegó mercadería → fabricado y → comprado. | Suma; el kardex dice "Confección" o "Compra". 0 se ignora. | A | 1 | — |
| INV-05 | ARM | Primer conteo de una talla sin movimientos. | Queda como inventario inicial; los siguientes como ajuste por la diferencia. | A | 1 | — |
| INV-06 | VEN | Abrir `/admin/inventario`. | Vuelve a la pantalla de venta. | A | 2 | — |
| INV-07 | ARM | Todo lo anterior en un celular de 360 px de ancho. | Botones grandes, sin desplazamiento horizontal, cada registro en segundos. | M | 1 | — |

## 8. Kardex e inmutabilidad

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| KAR-01 | sistema | Intentar editar o borrar un movimiento (código y SQL directo en PostgreSQL). | Lo impide el modelo y el trigger de la base. | A | 1 |
| KAR-02 | sistema | Reversar un movimiento dos veces, o reversar un reverso. | Lo rechaza. | A | 1 |
| KAR-03 | ARM | Kardex de una talla. | Orden cronológico y saldo acumulado correcto. | A | 2 |
| KAR-04 | ARM | Ajuste de una talla sin motivo. | Pide el motivo. | A | 2 |

## 9. Pantalla de venta

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| VEN-01 | VEN | Colegio → Exterior → talla 34 → Cobrar. | Venta registrada; total = precio de la hoja; reparto "RM $…"; el stock del exterior baja 1. | A | 1 | — |
| VEN-02 | VEN | Interior talla 34 sin elegir talla de medias. | Pide primero la talla de las medias. | A | 1 | — |
| VEN-03 | VEN | Interior 34 + medias 6-8 → Cobrar. | Precio del conjunto; GL recibe su $1,50 fijo y RM el resto; salen camiseta, pantaloneta y medias. | A | 1 | — |
| VEN-04 | VEN | Tocar dos veces la misma talla. | Cantidad 2 en una sola fila. | A | 2 | — |
| VEN-05 | VEN | Cambiar el precio a menos (rebaja) y a más (aumento) en una pieza y en el interior. | El total cambia; en el interior GL sigue cobrando su parte fija y RM absorbe la diferencia. | A | 1 | — |
| VEN-06 | VEN | Precio con letras ("doce"). | Avisa y vuelve al precio de la hoja. | A | 2 | — |
| VEN-07 | VEN | Vender una talla sin stock. | Vende; el stock queda negativo (en rojo en Inventario). No bloquea. | A | 1 | — |
| VEN-08 | VEN | Producto sin precio. | Avisa "no tiene precio. Avisa al administrador" y no lo agrega. | A | 2 | — |
| VEN-09 | VEN | Tocar Cobrar dos veces rápido (celular lento). | Una sola venta. | M | 1 | — |
| VEN-10 | VEN | Recargar la página con productos en la lista. | La lista se conserva. | M | 2 | — |
| VEN-11 | ARM | Vender un producto de GL. | Vende; la línea y el movimiento quedan en GL. | A | 1 | — |
| VEN-12 | AG + VEN | Vender como AG; luego, en otro celular, abrir el mismo colegio como ARM. | "Quedan" coincide para los dos. | A | 2 | BUG-05 |
| VEN-13 | VEN | Primera venta del día sin caja abierta; venta con la caja de ayer abierta. | La caja de hoy se abre sola; la de ayer se cierra sola sin diferencias. | A | 1 | — |
| VEN-14 | VEN | Una venta completa en el celular, cronometrada. | Menos de 15 segundos para 1 producto. | M | 1 | — |

## 10. Vender una parte del exterior y armar

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| PAR-01 | VEN | Exterior → "Vender solo una parte" → Chompa → talla 34. | Cobra la chompa; sale 1 exterior; queda 1 pantalón 34 suelto. | A | 1 |
| PAR-02 | VEN | Pedir Chompa 34 directamente sin sueltas. | La saca de un exterior sola (mismo resultado que PAR-01). | A | 1 |
| PAR-03 | VEN | Vender el pantalón suelto. | Se vende normal, sin desarmar otro exterior. | A | 1 |
| PAR-04 | VEN | Anular la venta de PAR-01. | Vuelve a quedar el exterior completo y desaparece el pantalón suelto. | A | 1 |
| PAR-05 | ARM | Inventario → Piezas sin su par → Armar. | Usa la pieza suelta y suma 1 exterior; avisa que la nueva pieza puede variar de tono. | A | 2 |
| PAR-06 | VEN | Vender una parte en una talla que la otra pieza no tiene. | Mensaje "Falta crear la talla X de …"; no guarda. | A | 2 |

## 11. Ventas de hoy, anulación y caja

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| CAJ-01 | VEN | Pestaña "Hoy". | Ventas del día con hora, vendedor, detalle ("Interior talla 34 (medias 6-8)") y reparto RM/GL. | A | 2 |
| CAJ-02 | VEN | Anular sin motivo / con motivo. | Sin motivo no deja; con motivo vuelve el inventario y deja de contar en "vendido hoy". | A | 1 |
| CAJ-03 | VEN | Anular una venta de ayer cuando la caja de ayer ya se cerró. | No deja: "La caja de esta venta ya se cerró". | A | 2 |
| CAJ-04 | sistema | Resumen de caja con ventas, anulaciones y cambios de talla de RM y GL. | Esperado por línea = inicial + ventas confirmadas + diferencias cobradas. | A | 1 |
| CAJ-05 | VEN | Vender a las 23:50 y a las 00:10 (hora de Ecuador). | Cada venta en la caja de su día (el servidor está en UTC; la aplicación usa America/Guayaquil). | A | 2 |

## 12. Cambio de talla

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| CAM-01 | VEN | Devuelve 32, lleva 34 (más cara). | Dice cuánto cobrar; entra la 32, sale la 34; lo cobrado va a la caja de la línea del producto. | A | 1 |
| CAM-02 | VEN | Devuelve 34, lleva 32 (más barata). | "No hay que cobrar nada"; no se devuelve dinero. | A | 1 |
| CAM-03 | VEN | Misma talla, o tallas de otro producto forzadas desde el navegador. | Lo rechaza. | A | 2 |
| CAM-04 | VEN | Cambio en un conjunto (interior). | Los conjuntos no aparecen: se cambia la pieza suelta. | A | 3 |

## 13. "No había" (demanda no atendida)

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| DEM-01 | VEN | Botón "No había" → producto → talla. | Queda anotado con un toque; mensaje de confirmación. | A | 1 |
| DEM-02 | VEN | "No había" en el Interior talla 34. | Se anota cada pieza de la línea dueña en esa talla, con nota "Pedían Interior". | A | 2 |
| DEM-03 | AG | Ver lo anotado. | Hoy no hay pantalla para verlo (solo en la base). Anotar como pendiente para la fase 2. | M | 3 |

## 14. Materiales y costos

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| MAT-01 | ARM | Crear material "Gabardina azul", tela, metros. | Código TELA-GABARDINA-AZUL. | A | 3 | — |
| MAT-02 | ARM | Conteo inicial de material dos veces. | La segunda vez el botón ya no aparece; se corrige con Ajuste (con motivo). | A | 2 | — |
| MAT-03 | ARM | Registrar dos precios del material con fechas seguidas. | El anterior queda cerrado. | A | 2 | — |
| MAT-04 | ARM | Pestaña Precios del material → Editar/Borrar un precio. | No debería dejar (regla 9). | A | 2 | BUG-03 |
| MAT-05 | ARM | Borrar un material con precios o movimientos. | Debería explicar "desactívalo". Hoy se espera un error de base de datos. | A | 2 | BUG-06 |
| MAT-06 | ARM | Tarifas de mano de obra: crear una nueva para la misma prenda y operación. | La anterior debería quedar cerrada; no se debería poder editar ni borrar. | A | 3 | BUG-03 |

## 15. Configuración

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| CFG-01 | AG | IVA: registrar 15 % desde una fecha con un 12 % vigente. | El 12 % queda cerrado el día anterior. Hoy el formulario guarda directo y no lo cierra. | A | 2 | BUG-03 |
| CFG-02 | AG | Precio sin IVA incluido. | En venta se cobra con el IVA vigente de ese día. | A | 2 | — |
| CFG-03 | AG | Borrar una línea (RM/GL) que tiene usuarios o productos. | No deja. | A | 2 | — |

## 16. Importación (fuera del menú)

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|---|
| IMP-01 | AG / ARM | Buscar "Importar" en el menú; abrir `/admin/importar-plantilla`. | No está en el menú; AG entra, ARM recibe 403. | A | 3 |

## 17. Uso desde el celular (con la familia)

| ID | Qué hacer | Qué debe pasar | Tipo | P |
|---|---|---|---|---|
| UX-01 | Pedirle a una persona de la familia que, sin ayuda, registre una venta de un exterior y un interior. | Lo logra; anotar dónde dudó. | M | 1 |
| UX-02 | Que cuente un producto en Inventario. | Lo logra; anotar dónde dudó. | M | 1 |
| UX-03 | Que busque "los exteriores" en el panel. | Anotar dónde los busca primero (Productos o Conjuntos). Confirma el impacto de BUG-01. | M | 1 |
| UX-04 | Revisar que ninguna pantalla diga "SKU", "modelo" ni muestre códigos donde la familia escribe. | Solo colegio, producto, talla y conjunto (regla 16). | M | 2 |

## 18. Calidad de los datos cargados (sale del diagnóstico de producción)

| ID | Quién | Qué hacer | Qué debe pasar | Tipo | P | Bug |
|---|---|---|---|---|---|---|
| DAT-01 | ARM | Producto nuevo → "+" en Colegio → escribir "Hermano Miguel" cuando ya existe "Unidad Educativa Hermano Miguel". | Avisa que ya existe y no crea otro. | A | 1 | BUG-09 |
| DAT-02 | ARM | Producto nuevo → "+" en Tipo de prenda → "Chompa del Diario" cuando ya existe. | Avisa que ya existe y no crea otro. | A | 2 | BUG-10 |
| DAT-03 | AG | Ver qué productos activos tienen tallas sin precio. | El sistema lo muestra (marca o filtro). Hoy no hay forma. | A | 1 | BUG-11 |
| DAT-04 | AGL / ARM | Cambiar el nombre de una talla, tipo de prenda o colegio que también usa la otra línea. | Se guarda, con un aviso de que afecta a la otra línea (decisión BUG-08). | A | 2 | BUG-08 |

## Resultados

| ID | Fecha | Resultado |
|---|---|---|
| CR-01 | 2026-12-22 | ✔ Las cuentas RM tienen ADMIN + línea RM. |
| CR-02 | 2026-12-22 | ✔ Exteriores UEHM y UELS: línea RM, activos, 2 piezas RM cada uno. |
| CR-03 | 2026-12-22 | ✔ 0 movimientos con línea distinta a la del producto. |
| CR-04 | 2026-12-22 | ✘ **Falla (BUG-01).** Con la cuenta RM sobre la copia de producción: ve 2 exteriores, pero Productos muestra 0. |
| CR-08 | 2026-12-22 | ✔ Stock del Exterior UEHM igual para RM y para el administrador general. |
| CR-10 | 2026-12-22 | ✘ BUG-02 confirmado por test (stock 0 en vez de 10 tras corregir la línea). |
| PRO-11 | 2026-12-22 | ✘ BUG-03: el precio de venta registrado tiene Editar y Borrar. |
| PRO-12 | 2026-12-22 | ✘ BUG-03: el costo de compra tiene Editar y Borrar. |
| CFG-01 | 2026-12-22 | ✘ BUG-03: el IVA nuevo no cierra el anterior. |
| MAT-04 | 2026-12-22 | ✘ No evaluable: la pestaña Precios del material se rompe (BUG-12, nuevo). |
| LIN-04 / CON-04 | 2026-12-22 | ✘ BUG-04: "El valor elegido en producto no es válido" al guardar el Interior como admin RM. |
| VEN-12 / CR-09 | 2026-12-22 | ✘ BUG-05: el admin RM ve "quedan 0" después de que otra persona contó 5. |
| MAT-05 | 2026-12-22 | ✘ BUG-06: error SQL de llave foránea al borrar el material. |
| LIN-08 | 2026-12-22 | ✔ BUG-07 descartado. |
| DAT-01 | 2026-12-22 | ✘ BUG-09: deja crear "hermano miguel" con "Unidad Educativa Hermano Miguel" ya creado. |
| DAT-02 | 2026-12-22 | ✘ BUG-10: deja crear "chompa del diario" repetida. |
| Suite existente | 2026-12-22 | ✔ 266 tests (892 comprobaciones) pasan. Cubren la mayoría de los casos A de ACC, LIN, CAT, PRO, CON, INV, KAR, VEN, PAR, CAJ, CAM y DEM. |

## Plan de ejecución

1. **Diagnóstico del caso reportado:** CR-01 a CR-03 (solo lectura en producción, con tu permiso) y CR-04 a CR-10 en la base de prueba.
2. **Tests automáticos (A):** escribir los tests Pest que faltan (los de BUG-xx primero) y correr toda la suite en la base de prueba. Los ya cubiertos por la suite actual se marcan como "ya existe".
3. **Manuales (M):** los hago en la base local con el navegador; UX-01 a UX-03 los haces tú con la familia.
4. **Informe:** actualizar [bugs-hallados.md](bugs-hallados.md) con confirmados y descartados, y pasar a la guía para la familia.

Ningún paso modifica producción.
