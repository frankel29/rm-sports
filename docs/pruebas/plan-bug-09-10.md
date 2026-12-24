# Plan: colegios y tipos de prenda repetidos (BUG-09 y BUG-10)

Fecha: 2026-12-23 · Estado: **A (A1–A4) y B aprobados y hechos (2026-12-23).** A5 espera a que termine C. **C: pendiente**, la lista la confirma la familia.

Hay dos problemas distintos:

1. **Evitar** que se sigan creando repetidos. Es código y se prueba con tests.
2. **Limpiar** los que ya hay en producción. Esto toca datos reales, así que va
   después, con respaldo y con la lista confirmada por la familia.

## Parte A — Evitar repetidos (código)

| # | Qué | Cómo |
|---|---|---|
| A1 | Colegio con el mismo nombre | Al crear (también desde el "+" de Productos) se compara el nombre **normalizado**: sin "Unidad Educativa", sin tildes ni mayúsculas, con los espacios iguales. "hermano miguel" = "Unidad Educativa Hermano Miguel" = "U.E. Hermano Miguel". Si ya existe, sale el error: "Ya existe: Unidad Educativa Hermano Miguel. Elígelo de la lista." |
| A2 | Tipo de prenda con el mismo nombre | Lo mismo, sin tildes ni mayúsculas, con `_` igual a espacio. "Chompa_deportiva" = "chompa deportiva". |
| A3 | Colegio dentro del tipo de prenda | Si el nombre del tipo de prenda contiene el nombre de un colegio ("Saco del Hermano Miguel"), sale el error: "No pongas el colegio en el tipo de prenda: escribe solo 'Saco'. El colegio se elige arriba, en el producto." Y una ayuda bajo el campo. |
| A4 | Producto escrito como colegio ("Falda Azul") | Solo un aviso, no un error, si el nombre del colegio es igual a un tipo de prenda: "¿Seguro? 'Falda Azul' parece un tipo de prenda, no un colegio." |
| A5 | Protección en la base (opcional, después de la limpieza) | Una migración agrega `nombre_normalizado` único a colegios y prendas. Va **después** de la Parte B, porque con los repetidos actuales fallaría. Es reversible. |

Tests: DAT-01 y DAT-02 (ya escritos, hoy fallan) y uno por cada fila de A1 a A4.

## Parte B — Herramienta "Unir" (código)

Una acción **"Unir con…"** en las listas de Colegios y de Tipos de prenda. Solo
la puede usar el **administrador general**, porque afecta a las dos líneas.

- **Colegios:** elijo el repetido y el que se queda. Antes de confirmar se muestra
  "Se moverán 3 productos y 0 conjuntos de UEVVC2 a UEVVC". Al confirmar:
  1. Los productos y conjuntos pasan al colegio que se queda.
  2. Se rearman sus códigos y los de sus tallas (UEVVC2-SACO-AZUL-MUJER → UEVVC-SACO-AZUL-MUJER).
  3. El repetido se **borra**: ya no le queda nada (regla 18). En el que se queda
     se anota "Se unió … el 23/12/2026 por …". Cambio respecto a la propuesta: si se
     dejaba desactivado con el mismo nombre, chocaba con la regla A1.
- **Tipos de prenda:** lo mismo con productos y tarifas de mano de obra. El tipo de
  prenda repetido sí se borra, porque queda sin uso y esa tabla no tiene "activo".
- **Lo que no cambia:** ventas, movimientos, precios, conteos. Todos apuntan a la
  talla del producto (id), no al colegio, así que el inventario y la historia
  quedan iguales.
- **Choques:** si el colegio que se queda ya tiene un producto igual (mismo tipo
  de prenda, color y género), **no se une**. Se muestra el choque para resolverlo
  a mano (desactivar uno y pasar su stock con un ajuste), porque los productos
  con historia no se mezclan.
- Todo va en un servicio de dominio (`UnirCatalogoService`) con tests Pest, en
  una sola transacción: o se une todo o nada.

## Parte C — Limpieza de producción (datos, con la familia)

Lista propuesta, sacada de la copia de producción. **La familia tiene que confirmar
o corregir cada fila.** Ninguno de estos colegios tiene inventario: todo está en 0.

### Colegios

| Hoy | Productos | Propuesta |
|---|---|---|
| UEHM2 "Unidad Educativa Hermano Miguel" | Saco del Hermano Miguel (celeste), Faldas del Diario | Unir a **UEHM** |
| UEVVC2, UEVVC3, UEVVC4 "Unidad Educativa Victoria Vásconez Cuvi" | 3 + 2 + 2 productos | Unir los tres a **UEVVC** y corregir su nombre a "Unidad Educativa Victoria Vásconez Cuvi" (hoy dice "Vascones", sin productos) |
| UEPA2 "Unidad Educativa Primero de Abril" | 4 productos | Unir a **UEPA** y ponerle el nombre largo |
| UERBN2 "Unidad Educativa Ramon Barba Naranjo" | Chompa Jean | Unir a **UERBN** y ponerle el nombre largo |
| UEFA "Falda Azul" | ninguno | Borrar (es un producto escrito como colegio) |
| UEMB "Medidas Blancas" | Medias Blanca (mujer) | **Preguntar:** ¿de qué colegio son esas medias? Mover el producto ahí y desactivar UEMB |
| UEU "Unidad genética" | ninguno | Renombrar a "Genérico (sin colegio)" |

**Decisión de estilo:** propongo nombre largo para todos ("Unidad Educativa La
Salle"). Hoy está mezclado. El código no cambia, porque ya ignora "Unidad Educativa".

### Tipos de prenda

| Hoy | Propuesta |
|---|---|
| Chompa_deportiva, Pantalon_deportivo, Camiseta_deportiva, Pantaloneta_deportiva | Solo renombrar: "Chompa deportiva", "Pantalón deportivo", "Camiseta deportiva", "Pantaloneta deportiva" |
| Chompa del Diario ×2 (una "Otro", otra "Escolar") | Unir en una, categoría Escolar |
| Medias de Cultura Fisca ×2 (una sin uso) | Borrar la sin uso; renombrar a "Medias de Cultura Física" |
| Interior (sin uso; el interior es un conjunto, no un producto) | Borrar |
| Saco del Hermano Miguel, Saco del Primero de Abril | Unir a **Saco** (el color ya va en el producto) |
| Pantalón del Hermano Miguel, Pantalón del Primero | **Preguntar:** ¿es "Pantalón de tela"? Entonces un solo tipo "Pantalón de tela" |
| Camisas del Ramón Barba Naranjo, Camisas del Victoria Vásconez Cuvi, Camisa Azul, Camisa Blanca | **Preguntar:** ¿un solo tipo "Camisa", con el color en el producto? |
| Chompa del Diario de VVC, Chompa del Vicente León, Chompa Jean Ramón Barba Naranjo | **Preguntar:** ¿son "Chompa del diario" con otro color o modelos distintos? Si son distintos: "Chompa jean", etc., sin el colegio |
| Medias del Primero de Abril | **Preguntar:** ¿"Medias" con color blanco? |

**Choque ya visible:** al unir colegios y tipos de prenda, Hermano Miguel tendría
dos "Saco": uno cardenillo (GL) y uno celeste (venía de UEHM2). **Preguntar** si
son dos sacos distintos o el mismo con el color mal escrito.

También hay dos medias casi iguales en La Salle: UELS-MEDIAS-BLANCA (con stock y
dentro del Interior) y UELS-MEDIAS-BLANCO (sin movimientos). Propuesta:
desactivar BLANCO.

### Cómo se ejecuta en producción

1. Se publican las partes A y B (y los arreglos ya hechos) en producción.
2. Respaldo manual justo antes (`~/respaldar.sh`) y copia a local (`deploy/copiar-produccion-a-local.sh`).
3. **Ensayo** en la copia local con la lista confirmada; reviso los resultados con consultas.
4. Tú (administrador general) usas "Unir con…" en producción con la misma lista.
   Si prefieres, preparo la lista paso a paso para seguirla con el celular.
5. Verifico con consultas de solo lectura (conteos, códigos, stock igual que antes).
6. `php artisan codigos:ordenar --simular` y luego sin `--simular`, si hace falta.
7. Migración A5 (`nombre_normalizado` único).

## Lo que necesito que decidas

1. ¿Apruebas las partes A y B (código)?
2. ¿Nombre largo para todos los colegios?
3. Las filas marcadas **Preguntar** de la Parte C, con la familia. Puedes
   responderlas en este mismo archivo.
4. ¿Los códigos impresos (etiquetas, fundas) usan los códigos del sistema? Si sí,
   al unir cambian (UEVVC2-… → UEVVC-…) y hay que reimprimir.

## Ensayo de la parte C (2026-12-23, copia de producción en la base de tests)

Con `UnirCatalogoService` como administrador general:

- Colegios unidos sin choques: UEHM2 → UEHM (2 productos), UEVVC2/3/4 → UEVVC (3 + 2 + 2), UEPA2 → UEPA (4), UERBN2 → UERBN (1). De 21 colegios a 15.
- Tipos de prenda: CHOMPA_DIARIO2 → CHOMPA_DIARIO (1 producto, categoría Escolar); borrados sin uso: Interior y Medias de Cultura Fisca (la vacía); quitados los "_" de Chompa/Pantalón/Camiseta/Pantaloneta deportiva.
- **Antes y después idénticos:** stock de cada talla, 25 movimientos, las ventas y su total, 8 líneas de venta, 19 precios, 347 tallas, 47 productos, conjuntos y piezas. Ningún código de talla repetido.
- Quedan para la familia: "Medidas Blancas" (¿de qué colegio?), los dos sacos de Hermano Miguel (cardenillo y celeste), nombres de colegio cortos o largos y los tipos de prenda marcados "Preguntar".
