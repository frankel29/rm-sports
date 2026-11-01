# Cómo trabaja el negocio (borrador para revisar)

Este documento describe el negocio con las palabras de la familia. El
sistema se diseña a partir de aquí. Si algo no es así, se corrige aquí
primero y después en el código.

## 1. Qué hacemos

- Vendemos uniformes escolares en el local de Latacunga.
- El cliente pide por **colegio + producto + talla**: "un exterior talla 34
  del Hermano Miguel".
- Hay dos líneas de negocio, cada una con su dueño:
  - **RM, lo deportivo:** casi todo se fabrica (exteriores, camisetas,
    pantalonetas, busos polo).
  - **GL, lo formal:** casi todo se compra y se revende (sacos de lana,
    pantalones de lana, camisas, blusas, ternos, medias).
- Una misma venta puede tener productos de RM y de GL.
- Hoy la cuenta de cuánto es de RM y cuánto de GL se hace en papelitos,
  mirando la hoja de precios. Eso es lo primero que el sistema reemplaza.

## 2. Productos: lo que se guarda junto es un producto

Un **producto** es lo que se guarda junto, en una funda o en la vitrina, por
talla. Cada producto tiene colegio, talla, precio y cuántos quedan.

| Producto | Cómo se guarda | Línea | Tallas |
|---|---|---|---|
| Exterior (chompa + pantalón) | funda por talla | RM | 28 a 44 |
| Camiseta | funda por talla | RM | 28 a 44 |
| Pantaloneta | funda por talla | RM | 28 a 44 |
| Buso polo (ciertos colegios) | funda por talla | RM | |
| Medias | vienen clasificadas por talla | GL | 4-6, 6-8, 8-10, 10-12 |
| Saco de lana | vitrina | GL | 40 a 75 |
| Pantalón de lana | vitrina | GL | 28 a 42 |
| Camisa | funda por talla | GL | |
| Blusa | funda por talla | GL | |
| Terno caqui (ej. Vicente León: chompa + camisa + pantalón) | junto, como el exterior | GL | |

Que una funda traiga varias piezas (el exterior trae chompa y pantalón) no la
convierte en varios productos: se cuenta y se vende como **un** exterior.

## 3. Conjuntos: se venden juntos pero se guardan por separado

Un **conjunto** junta productos que tienen cada uno su funda y que también se
venden sueltos. El conjunto no se guarda en ningún lado: al venderlo sale una
unidad de cada producto.

- **Interior** = camiseta + pantaloneta + medias. Tiene su propio precio por
  talla (como en la hoja de precios). Las medias son de GL: **GL recibe
  siempre su parte fija ($1,50)**, haya descuento o no, y RM se queda con el
  resto.
- **Terno jean** (ej. Ramón) = chompa jean + pantalón jean, cada uno en su
  funda. Se vende junto o por separado.

## 4. Piezas sueltas (sin su par)

A veces se vende solo una parte de un exterior o de un terno caqui:

- **Vender solo la chompa de un exterior 34:** sale 1 exterior 34, se cobra
  la chompa y queda 1 **pantalón suelto 34** en una funda, para ofrecerlo a
  alguien que solo necesite pantalón.
- **Confeccionar una chompa nueva para ese pantalón:** se registra "armar
  exterior". Sale el pantalón suelto, entra 1 exterior 34, y queda la nota
  de que el tono puede variar.
- **Métrica:** cuántas piezas sin su par hay, por colegio y talla. Sirve para
  ver si conviene confeccionar la pieza que falta.

## 5. Personas y qué ve cada una

| Persona | Qué hace | Qué ve |
|---|---|---|
| **Vendedores** (sobrinos por RM, hijos por GL) | Registran ventas en el local | **Solo** la pantalla de venta. Nada de administración. |
| **Administrador RM** | Lleva lo deportivo | Inventario y métricas de RM |
| **Administrador GL** | Lleva lo formal | Inventario y métricas de GL |
| **Administrador general** | Todo | Todo |

El inventario lo cuentan los mismos dueños. Hoy se cuenta "a ojo", así que
contar tiene que ser fácil desde el celular: colegio → producto → talla →
cantidad.

## 6. La venta (pantalla del vendedor)

1. Elige colegio y producto o conjunto (exterior, interior, camiseta suelta,
   saco…) y la talla.
2. El precio aparece solo, tomado de la hoja de precios.
3. Puede **bajar o subir** el precio de cada producto libremente (descuento
   o aumento, siempre por producto). En un conjunto mixto como el interior,
   GL recibe igual su parte fija ($1,50): el descuento o el aumento es todo
   de la línea dueña del conjunto (RM).
4. Al terminar, el sistema dice el total y **cuánto va a RM y cuánto a GL**.
5. Si el cliente pide algo que no hay, se anota con un toque (demanda no
   atendida), porque eso también sirve para predecir.

Al cerrar el día, cada línea sabe cuánto debería tener en su caja.

## 7. Para qué queremos los datos

1. **Saber el inventario real:** cuánto hay de cada producto y talla.
2. **Saber qué se vende más:** por colegio, producto, talla y época.
3. **Piezas sueltas:** qué partes de exteriores o ternos quedaron sin su par.
4. **Más adelante, predecir la entrada a clases:** qué y cuánto fabricar o
   comprar, y dónde concentrar la producción.

## 8. Cómo se cargan los datos iniciales

La plantilla tiene la forma de la hoja de precios que ya usamos: por colegio,
separada en RM y GL, con cada producto y debajo sus tallas con el precio al
frente (y una columna para la cantidad contada). Nadie inventa códigos: el
sistema los genera.

- Plantilla vacía: `docs/plantilla_hoja_de_precios.xlsx`.
- Ejemplo lleno del Hermano Miguel para enviar a la familia:
  `docs/hoja_de_precios_hermano_miguel.xlsx` (no se sube al repo).
- Se carga en el panel: Herramientas → Importar plantilla (reconoce el
  formato solo).

## 9. Decisiones confirmadas

- Exterior y terno caqui: son **conjuntos en una funda** (se cuenta "3
  exteriores talla 34"). Interior y terno jean son **conjuntos en fundas
  separadas** (se cuenta cada pieza). Vender una sola pieza del exterior es
  la excepción (ver sección 4). Confirmado el 27-28/10/2026.
- Terno jean: chompa y pantalón en fundas separadas, así que es un conjunto.
- Descuento y aumento: por producto. En conjuntos mixtos, GL recibe siempre su
  parte fija y la línea dueña absorbe el descuento o el aumento.

## 10. Ya construido

- Pantalla del vendedor (/vender) e inventario desde el celular (ver,
  contar, llegó mercadería).
- Vender solo una parte (28/10/2026): en Productos → Exterior → pestaña
  Partes se dicen sus partes (Chompa, Pantalón), cada una con su precio
  suelto; el exterior conserva su propio precio. En la venta, "Vender solo
  una parte". Pedir una parte de la que no hay sueltas la saca sola de un
  exterior. Lo que sobra queda en inventario y se vende como cualquier
  producto. Igual para el terno caqui (le sobran dos piezas).
- Piezas sin su par y "Armar": en Inventario → Cuánto hay.
