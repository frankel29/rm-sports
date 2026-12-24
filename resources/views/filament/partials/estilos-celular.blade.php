{{--
    Archivo: resources/views/filament/partials/estilos-celular.blade.php

    Estilos compartidos para pantallas de celular (botones grandes, tarjetas,
    chips, tablas) usados por Inventario, Conjuntos y Vender.
--}}
<style>
    .pos { --pos-borde: #e5e7eb; --pos-suave: #f9fafb; --pos-texto: #111827; --pos-gris: #6b7280; --pos-marca: #d97706; --pos-marca-suave: #fef3c7; --pos-rojo: #dc2626; --pos-verde: #16a34a; color: var(--pos-texto); }
    .dark .pos { --pos-borde: #374151; --pos-suave: #1f2937; --pos-texto: #f9fafb; --pos-gris: #9ca3af; --pos-marca-suave: #451a03; }
    .pos * { box-sizing: border-box; }
    .pos-pestanas { display: flex; gap: .25rem; background: var(--pos-suave); border: 1px solid var(--pos-borde); border-radius: .75rem; padding: .25rem; }
    .pos-pestanas button { flex: 1; padding: .6rem .25rem; border-radius: .6rem; font-weight: 600; font-size: .9rem; color: var(--pos-gris); }
    .pos-pestanas button.activa { background: var(--pos-marca); color: #fff; }
    .pos-hoy { display: flex; flex-wrap: wrap; gap: .35rem .9rem; font-size: .85rem; color: var(--pos-gris); margin-top: .5rem; }
    .pos-hoy b { color: var(--pos-texto); }
    .pos-paso { margin-top: 1.1rem; }
    .pos-paso h3 { font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; color: var(--pos-gris); margin-bottom: .45rem; font-weight: 600; display: flex; justify-content: space-between; align-items: center; }
    .pos-paso h3 button { text-transform: none; letter-spacing: 0; color: var(--pos-marca); font-size: .85rem; }
    .pos-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr)); gap: .5rem; }
    .pos-rejilla.tallas { grid-template-columns: repeat(auto-fill, minmax(5.4rem, 1fr)); }
    .pos-boton { display: block; width: 100%; text-align: left; padding: .75rem .8rem; border: 1px solid var(--pos-borde); border-radius: .75rem; background: var(--pos-suave); font-weight: 600; line-height: 1.2; min-height: 3.2rem; overflow-wrap: anywhere; }
    .pos-boton:active { transform: scale(.98); }
    .pos-boton.elegido { border-color: var(--pos-marca); background: var(--pos-marca-suave); box-shadow: 0 0 0 1px var(--pos-marca); }
    .pos-boton small { display: block; font-weight: 500; font-size: .75rem; color: var(--pos-gris); margin-top: .15rem; }
    .pos-talla { text-align: center; padding: .55rem .3rem; }
    .pos-talla .num { font-size: 1.35rem; font-weight: 700; display: block; }
    .pos-talla .precio { font-size: .85rem; font-weight: 600; display: block; }
    .pos-talla .quedan { font-size: .72rem; color: var(--pos-gris); display: block; }
    .pos-talla .quedan.cero { color: var(--pos-rojo); font-weight: 600; }
    .pos-talla[disabled] { opacity: .45; }
    .pos-etiqueta { display: inline-block; font-size: .65rem; font-weight: 700; padding: .05rem .35rem; border-radius: .3rem; background: var(--pos-borde); color: var(--pos-texto); vertical-align: middle; margin-left: .25rem; }
    .pos-nohabia { margin-top: .6rem; width: 100%; padding: .65rem; border-radius: .75rem; border: 1px dashed var(--pos-gris); color: var(--pos-gris); font-weight: 600; }
    .pos-nohabia.activo-parte { border-style: solid; border-color: var(--pos-marca); color: #fff; background: var(--pos-marca); }
    .pos-nohabia.activo { border-style: solid; border-color: var(--pos-rojo); color: #fff; background: var(--pos-rojo); }
    .pos-lista { border: 1px solid var(--pos-borde); border-radius: .75rem; overflow: hidden; }
    .pos-renglon { padding: .7rem .8rem; border-bottom: 1px solid var(--pos-borde); }
    .pos-renglon:last-child { border-bottom: 0; }
    .pos-renglon .arriba { display: flex; justify-content: space-between; gap: .5rem; }
    .pos-renglon .nombre { font-weight: 600; }
    .pos .sub { font-size: .75rem; color: var(--pos-gris); }
    .pos-renglon .abajo { display: flex; align-items: center; gap: .5rem; margin-top: .5rem; flex-wrap: wrap; }
    .pos-cant { display: flex; align-items: center; border: 1px solid var(--pos-borde); border-radius: .6rem; }
    .pos-cant button { width: 2.3rem; height: 2.3rem; font-size: 1.2rem; font-weight: 700; }
    .pos-cant span { min-width: 1.6rem; text-align: center; font-weight: 700; }
    .pos-precio { display: flex; align-items: center; gap: .25rem; }
    .pos-precio input { width: 5.5rem; height: 2.3rem; border: 1px solid var(--pos-borde); border-radius: .6rem; padding: 0 .5rem; text-align: right; font-weight: 600; background: transparent; color: var(--pos-texto); font-size: 1rem; }
    .pos-precio.cambiado input { border-color: var(--pos-marca); }
    .pos-quitar { margin-left: auto; color: var(--pos-rojo); font-size: .8rem; font-weight: 600; padding: .4rem; }
    .pos-volver { font-size: .72rem; color: var(--pos-marca); }
    .pos-cobro { position: sticky; bottom: 0; margin-top: 1rem; padding: .8rem; border-radius: .9rem; background: var(--pos-texto); color: var(--pos-suave); z-index: 5; }
    .dark .pos-cobro { background: #000; color: #f9fafb; }
    .pos-cobro .fila { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
    .pos-cobro .total { font-size: 1.6rem; font-weight: 800; }
    .pos-cobro .reparto { font-size: .9rem; opacity: .85; }
    .pos-cobro .cobrar { background: var(--pos-verde); color: #fff; font-weight: 800; font-size: 1.1rem; padding: .8rem 1.4rem; border-radius: .7rem; }
    .pos-cobro .cobrar[disabled] { opacity: .5; }
    .pos-error { color: #fca5a5; font-size: .85rem; margin-top: .35rem; }
    .pos-vacio { padding: 1rem; text-align: center; color: var(--pos-gris); font-size: .9rem; border: 1px dashed var(--pos-borde); border-radius: .75rem; }
    .pos-venta { padding: .75rem .8rem; border-bottom: 1px solid var(--pos-borde); }
    .pos-venta:last-child { border-bottom: 0; }
    .pos-venta.anulada { opacity: .55; }
    .pos-venta.anulada .monto { text-decoration: line-through; }
    .pos-venta .cabeza { display: flex; justify-content: space-between; font-size: .8rem; color: var(--pos-gris); }
    .pos-venta ul { margin: .35rem 0; font-size: .9rem; }
    .pos-venta li { display: flex; justify-content: space-between; gap: .5rem; }
    .pos-venta .pie { display: flex; justify-content: space-between; align-items: center; font-size: .85rem; }
    .pos-venta .monto { font-weight: 700; font-size: 1rem; }
    .pos-resumen-cambio { margin-top: 1rem; padding: .9rem; border-radius: .75rem; background: var(--pos-suave); border: 1px solid var(--pos-borde); }
    .pos-confirmar { margin-top: .7rem; width: 100%; background: var(--pos-verde); color: #fff; font-weight: 800; padding: .8rem; border-radius: .7rem; font-size: 1.05rem; }
    .pos-tabla { width: 100%; border-collapse: collapse; font-size: .9rem; }
    .pos-tabla th, .pos-tabla td { padding: .5rem .6rem; border-bottom: 1px solid var(--pos-borde); text-align: left; }
    .pos-tabla th { font-size: .75rem; color: var(--pos-gris); font-weight: 600; text-transform: uppercase; }
    .pos-tabla td.num, .pos-tabla th.num { text-align: right; }
    .pos-tabla td.negativo { color: var(--pos-rojo); font-weight: 700; }
    .pos-tabla input { width: 5rem; height: 2.4rem; border: 1px solid var(--pos-borde); border-radius: .6rem; padding: 0 .5rem; text-align: right; font-weight: 600; background: transparent; color: var(--pos-texto); font-size: 1rem; }
    .pos-tarjeta { border: 1px solid var(--pos-borde); border-radius: .75rem; padding: .7rem .8rem; margin-bottom: .6rem; }
    .pos-tarjeta .titulo { display: flex; justify-content: space-between; font-weight: 700; margin-bottom: .45rem; }
    .pos-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .pos-chip { border: 1px solid var(--pos-borde); border-radius: .5rem; padding: .25rem .5rem; font-size: .85rem; background: var(--pos-suave); }
    .pos-chip b { margin-left: .25rem; }
    .pos-chip.negativo { border-color: var(--pos-rojo); color: var(--pos-rojo); }
    .pos-chip.cero { color: var(--pos-gris); }
    .pos-ayuda { font-size: .85rem; color: var(--pos-gris); margin-top: .35rem; }
</style>
