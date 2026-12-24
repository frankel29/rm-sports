{{--
    Archivo: resources/views/filament/vender/pages/vender.blade.php

    Vista de la pantalla de venta: pestañas Vender / Ventas de hoy / Cambio de
    talla, botones de colegio, producto y talla, lista con cantidades y precio
    editable, total con reparto RM/GL y botón Cobrar (se desactiva mientras
    procesa para evitar dobles ventas).
--}}
@use('App\Support\Formato')
<x-filament-panels::page>
    @include('filament.partials.estilos-celular')

    <div class="pos">
        <div class="pos-pestanas">
            <button type="button" wire:click="irA('vender')" @class(['activa' => $pestana === 'vender'])>Vender</button>
            <button type="button" wire:click="irA('hoy')" @class(['activa' => $pestana === 'hoy'])>Ventas de hoy</button>
            <button type="button" wire:click="irA('cambio')" @class(['activa' => $pestana === 'cambio'])>Cambio de talla</button>
        </div>

        @if ($this->vendidoHoy)
            <div class="pos-hoy">
                <span>Vendido hoy:</span>
                @foreach ($this->vendidoHoy as $linea => $monto)
                    <span>{{ $linea }} <b>${{ Formato::dinero($monto) }}</b></span>
                @endforeach
            </div>
        @endif

        {{-- Colegio: común a vender y cambio de talla --}}
        @if ($pestana !== 'hoy')
            <div class="pos-paso">
                <h3>
                    <span>Colegio</span>
                    @if ($this->colegio)
                        <button type="button" wire:click="elegirColegio(null)">Cambiar colegio</button>
                    @endif
                </h3>

                @if ($this->colegio)
                    <button type="button" class="pos-boton elegido" wire:click="elegirColegio(null)">{{ $this->colegio->nombre }}</button>
                @else
                    <div class="pos-rejilla">
                        @forelse ($this->colegios as $colegio)
                            <button type="button" class="pos-boton" wire:click="elegirColegio({{ $colegio->id }})" wire:key="colegio-{{ $colegio->id }}">{{ $colegio->nombre }}</button>
                        @empty
                            <div class="pos-vacio">Todavía no hay colegios con productos. El administrador debe crearlos en la administración.</div>
                        @endforelse
                    </div>
                @endif
            </div>
        @endif

        @if ($pestana === 'vender')
            @if ($this->colegio)
                <div class="pos-paso">
                    <h3><span>Producto</span></h3>
                    <div class="pos-rejilla">
                        @foreach ($this->productos as $producto)
                            <button type="button" wire:key="producto-{{ $producto['clave'] }}"
                                @class(['pos-boton', 'elegido' => $clave === $producto['clave']])
                                wire:click="elegirProducto('{{ $producto['clave'] }}')">
                                {{ $producto['nombre'] }}<span class="pos-etiqueta">{{ $producto['linea'] }}</span>
                                @if ($producto['es_conjunto'] || $producto['partes'])
                                    <small>conjunto</small>
                                @elseif ($producto['parte_de'])
                                    <small>pieza del {{ mb_strtolower($producto['parte_de']) }}</small>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($this->producto)
                @foreach ($this->producto['aparte'] as $pieza)
                    <div class="pos-paso" wire:key="aparte-{{ $pieza['modelo_id'] }}">
                        {{-- Primero la talla de las piezas que van aparte (medias), luego la del conjunto. --}}
                        <h3><span>{{ $loop->iteration }}. Elige la talla de {{ mb_strtolower($pieza['nombre']) }}</span></h3>
                        <div class="pos-rejilla tallas">
                            @foreach ($pieza['tallas'] as $talla)
                                <button type="button" wire:key="aparte-{{ $pieza['modelo_id'] }}-{{ $talla['talla_id'] }}"
                                    @class(['pos-boton pos-talla', 'elegido' => ($aparte[$pieza['modelo_id']] ?? null) === $talla['talla_id']])
                                    wire:click="elegirAparte({{ $pieza['modelo_id'] }}, {{ $talla['talla_id'] }})">
                                    <span class="num">{{ $talla['talla'] }}</span>
                                    <span @class(['quedan', 'cero' => $talla['quedan'] <= 0])>quedan {{ Formato::cantidad($talla['quedan']) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="pos-paso">
                    <h3><span>
                        @if ($noHabia)
                            Toca la talla que pidieron y no había
                        @elseif ($soloUnaParte && $parte !== null)
                            Talla de la {{ mb_strtolower($this->producto['partes'][$parte]['nombre']) }} que se lleva
                        @elseif ($this->producto['aparte'])
                            {{ count($this->producto['aparte']) + 1 }}. Elige la talla de {{ mb_strtolower($this->producto['nombre']) }} (toca para agregar)
                        @else
                            Talla (toca para agregar)
                        @endif
                    </span></h3>
                    <div class="pos-rejilla tallas">
                        @foreach ($this->producto['tallas'] as $talla)
                            <button type="button" wire:key="talla-{{ $this->producto['clave'] }}-{{ $talla['talla_id'] }}"
                                class="pos-boton pos-talla"
                                wire:click="tocarTalla({{ $talla['talla_id'] }})"
                                wire:loading.attr="disabled">
                                <span class="num">{{ $talla['talla'] }}</span>
                                <span class="precio">{{ $talla['precio'] !== null ? '$'.Formato::dinero($talla['precio']) : 'sin precio' }}</span>
                                <span @class(['quedan', 'cero' => $talla['quedan'] <= 0])>quedan {{ Formato::cantidad($talla['quedan']) }}</span>
                            </button>
                        @endforeach
                    </div>

                    @if ($this->producto['partes'])
                        <button type="button" wire:click="alternarSoloUnaParte" @class(['pos-nohabia', 'activo-parte' => $soloUnaParte])>
                            {{ $soloUnaParte ? 'Cancelar: vender completo' : '✂ Vender solo una parte' }}
                        </button>

                        @if ($soloUnaParte)
                            <div class="pos-rejilla" style="margin-top: .5rem">
                                @foreach ($this->producto['partes'] as $indice => $unaParte)
                                    <button type="button" wire:key="parte-{{ $indice }}"
                                        @class(['pos-boton', 'elegido' => $parte === $indice])
                                        wire:click="elegirParte({{ $indice }})">
                                        Solo {{ mb_strtolower($unaParte['nombre']) }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="pos-ayuda">Sale un {{ mb_strtolower($this->producto['nombre']) }} completo; lo demás queda suelto en inventario.</p>
                        @endif
                    @endif

                    <button type="button" wire:click="alternarNoHabia" @class(['pos-nohabia', 'activo' => $noHabia])>
                        {{ $noHabia ? 'Cancelar: no anotar' : '✋ Lo pidieron y no había' }}
                    </button>
                </div>
            @endif

            <div class="pos-paso">
                <h3>
                    <span>Lo que se lleva</span>
                    @if ($lista)
                        <button type="button" wire:click="vaciar" wire:confirm="¿Borrar toda la lista?">Borrar todo</button>
                    @endif
                </h3>

                @if ($lista)
                    <div class="pos-lista">
                        @foreach ($lista as $i => $item)
                            @php($cambiado = Formato::leerNumero($item['precio']) != $item['precio_hoja'])
                            <div class="pos-renglon" wire:key="renglon-{{ $i }}-{{ $item['clave'] }}-{{ $item['talla_id'] }}">
                                <div class="arriba">
                                    <div>
                                        <div class="nombre">{{ $item['nombre'] }} talla {{ $item['talla'] }}</div>
                                        <div class="sub">{{ $item['colegio'] }}@if ($item['detalle']) · {{ $item['detalle'] }}@endif</div>
                                    </div>
                                </div>
                                <div class="abajo">
                                    <div class="pos-cant">
                                        <button type="button" wire:click="restar({{ $i }})" aria-label="Uno menos">−</button>
                                        <span>{{ $item['cantidad'] }}</span>
                                        <button type="button" wire:click="sumar({{ $i }})" aria-label="Uno más">+</button>
                                    </div>
                                    <label @class(['pos-precio', 'cambiado' => $cambiado])>
                                        <span>$</span>
                                        <input type="text" inputmode="decimal" wire:model.live.blur="lista.{{ $i }}.precio" x-on:keydown.enter.prevent="$el.blur()" enterkeyhint="done" aria-label="Precio de cada uno">
                                        <span class="sub">c/u</span>
                                    </label>
                                    <button type="button" class="pos-quitar" wire:click="quitar({{ $i }})">Quitar</button>
                                </div>
                                @if ($cambiado)
                                    <button type="button" class="pos-volver" wire:click="devolverPrecio({{ $i }})">Precio de la hoja: ${{ Formato::dinero($item['precio_hoja']) }} (volver)</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pos-vacio">Elige colegio, producto y talla para agregar a la lista.</div>
                @endif
            </div>

            @if ($lista)
                <div class="pos-cobro">
                    <div class="fila">
                        <div>
                            <div class="total">{{ $this->cuenta['total'] !== null ? '$'.Formato::dinero($this->cuenta['total']) : '—' }}</div>
                            <div class="reparto">
                                @foreach ($this->cuenta['lineas'] as $linea => $monto)
                                    {{ $linea }} ${{ Formato::dinero($monto) }}@if (! $loop->last) · @endif
                                @endforeach
                            </div>
                        </div>
                        <button type="button" class="cobrar" wire:click="cobrar" wire:loading.attr="disabled" @disabled($this->cuenta['error'])>Cobrar</button>
                    </div>
                    @if ($this->cuenta['error'])
                        <div class="pos-error">{{ $this->cuenta['error'] }}</div>
                    @endif
                </div>
            @endif
        @endif

        @if ($pestana === 'hoy')
            <div class="pos-paso">
                @if ($this->ventasHoy === [])
                    <div class="pos-vacio">Hoy todavía no hay ventas.</div>
                @else
                    <div class="pos-lista">
                        @foreach ($this->ventasHoy as $venta)
                            <div @class(['pos-venta', 'anulada' => $venta['anulada']]) wire:key="venta-{{ $venta['id'] }}">
                                <div class="cabeza">
                                    <span>{{ $venta['hora'] }} · {{ $venta['vendedor'] }}</span>
                                    <span>{{ $venta['anulada'] ? 'Anulada' : $venta['reparto'] }}</span>
                                </div>
                                <ul>
                                    @foreach ($venta['detalle'] as $detalle)
                                        <li><span>{{ $detalle['texto'] }} <span class="sub">{{ $detalle['colegio'] }}</span></span><span>${{ Formato::dinero($detalle['total']) }}</span></li>
                                    @endforeach
                                </ul>
                                <div class="pie">
                                    <span class="monto">${{ Formato::dinero($venta['total']) }}</span>
                                    @if ($venta['anulada'])
                                        <span class="sub">{{ $venta['motivo'] }}</span>
                                    @else
                                        {{ ($this->anularAction)(['venta' => $venta['id']]) }}
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if ($pestana === 'cambio' && $this->colegio)
            <div class="pos-paso">
                <h3><span>Producto que cambia</span></h3>
                <div class="pos-rejilla">
                    @foreach ($this->productosCambio as $producto)
                        <button type="button" wire:key="cambio-{{ $producto['clave'] }}"
                            @class(['pos-boton', 'elegido' => $cambioClave === $producto['clave']])
                            wire:click="elegirProductoCambio('{{ $producto['clave'] }}')">
                            {{ $producto['nombre'] }}<span class="pos-etiqueta">{{ $producto['linea'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($this->productoCambio)
                <div class="pos-paso">
                    <h3><span>Talla que devuelve</span></h3>
                    <div class="pos-rejilla tallas">
                        @foreach ($this->productoCambio['tallas'] as $talla)
                            <button type="button" wire:key="devuelve-{{ $talla['sku_id'] }}"
                                @class(['pos-boton pos-talla', 'elegido' => $cambioDevuelve === $talla['sku_id']])
                                wire:click="elegirDevuelve({{ $talla['sku_id'] }})">
                                <span class="num">{{ $talla['talla'] }}</span>
                                <span class="precio">{{ $talla['precio'] !== null ? '$'.Formato::dinero($talla['precio']) : 'sin precio' }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($cambioDevuelve)
                    <div class="pos-paso">
                        <h3><span>Talla que se lleva</span></h3>
                        <div class="pos-rejilla tallas">
                            @foreach ($this->productoCambio['tallas'] as $talla)
                                <button type="button" wire:key="lleva-{{ $talla['sku_id'] }}"
                                    @class(['pos-boton pos-talla', 'elegido' => $cambioLleva === $talla['sku_id']])
                                    wire:click="elegirLleva({{ $talla['sku_id'] }})"
                                    @disabled($talla['sku_id'] === $cambioDevuelve)>
                                    <span class="num">{{ $talla['talla'] }}</span>
                                    <span class="precio">{{ $talla['precio'] !== null ? '$'.Formato::dinero($talla['precio']) : 'sin precio' }}</span>
                                    <span @class(['quedan', 'cero' => $talla['quedan'] <= 0])>quedan {{ Formato::cantidad($talla['quedan']) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($this->diferenciaCambio !== null)
                    <div class="pos-resumen-cambio">
                        @if ((float) $this->diferenciaCambio > 0)
                            La talla nueva es más cara: <b>cobra ${{ Formato::dinero($this->diferenciaCambio) }}</b>.
                        @else
                            No hay que cobrar nada.
                        @endif
                        <button type="button" class="pos-confirmar" wire:click="registrarCambio" wire:loading.attr="disabled">Registrar cambio</button>
                    </div>
                @endif
            @endif
        @endif
    </div>
</x-filament-panels::page>
