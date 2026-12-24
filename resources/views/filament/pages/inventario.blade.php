{{--
    Archivo: resources/views/filament/pages/inventario.blade.php

    Vista de la pantalla Inventario: pestañas Cuánto hay / Contar / Llegó
    mercadería, elección de colegio y producto, chips por talla (rojo =
    negativo), tabla para escribir cantidades y lista de piezas sin su par.
--}}
@use('App\Support\Formato')
<x-filament-panels::page>
    @include('filament.partials.estilos-celular')

    <div class="pos">
        <div class="pos-pestanas">
            <button type="button" wire:click="irA('ver')" @class(['activa' => $modo === 'ver'])>Cuánto hay</button>
            <button type="button" wire:click="irA('contar')" @class(['activa' => $modo === 'contar'])>Contar</button>
            <button type="button" wire:click="irA('llego')" @class(['activa' => $modo === 'llego'])>Llegó mercadería</button>
        </div>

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
                        <div class="pos-vacio">Todavía no hay colegios con productos. Créalos en Colegios y Productos.</div>
                    @endforelse
                </div>
            @endif
        </div>

        @if ($this->colegio && $modo === 'ver')
            <div class="pos-paso">
                <h3><span>Cuánto queda</span></h3>
                @foreach ($this->productos as $producto)
                    <div class="pos-tarjeta" wire:key="ver-{{ $producto['id'] }}">
                        <div class="titulo">
                            <span>{{ $producto['nombre'] }} <span class="pos-etiqueta">{{ $producto['linea'] }}</span>@if ($producto['es_conjunto']) <span class="sub">conjunto</span>@endif</span>
                            <span>{{ Formato::cantidad($producto['total']) }} en total</span>
                        </div>
                        <div class="pos-chips">
                            @foreach ($producto['tallas'] as $talla)
                                <span @class(['pos-chip', 'negativo' => $talla['quedan'] < 0, 'cero' => $talla['quedan'] == 0])>
                                    {{ $talla['talla'] }}<b>{{ Formato::cantidad($talla['quedan']) }}</b>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                @if ($this->productos->contains(fn ($p) => collect($p['tallas'])->contains(fn ($t) => $t['quedan'] < 0)))
                    <p class="pos-ayuda">En rojo: se vendió más de lo que el sistema tenía registrado. Cuenta esas tallas para corregir.</p>
                @endif
            </div>

            @if ($this->sinSuPar->isNotEmpty())
                <div class="pos-paso">
                    <h3><span>Piezas sin su par</span></h3>
                    <div class="pos-lista">
                        <table class="pos-tabla">
                            <tbody>
                                @foreach ($this->sinSuPar as $fila)
                                    <tr wire:key="suelta-{{ $fila['entero_sku_id'] }}-{{ $fila['parte'] }}">
                                        <td><b>{{ $fila['parte'] }} {{ $fila['talla'] }}</b><div class="sub">de {{ mb_strtolower($fila['producto']) }}</div></td>
                                        <td class="num">{{ Formato::cantidad($fila['sueltas']) }} suelta(s)</td>
                                        <td class="num">
                                            <button type="button" class="pos-volver" wire:click="armar({{ $fila['entero_sku_id'] }})"
                                                wire:confirm="¿Se confeccionó lo que falta para armar 1 {{ mb_strtolower($fila['producto']) }} talla {{ $fila['talla'] }}?">
                                                Armar {{ mb_strtolower($fila['producto']) }}
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="pos-ayuda">Quedan cuando se vende solo una parte. "Armar" es cuando se confecciona la pieza que falta: el sistema usa la suelta y suma un producto completo.</p>
                </div>
            @endif
        @endif

        @if ($this->colegio && $modo !== 'ver')
            <div class="pos-paso">
                <h3><span>Producto</span></h3>
                <div class="pos-rejilla">
                    @foreach ($this->productos as $producto)
                        <button type="button" wire:key="producto-{{ $producto['id'] }}"
                            @class(['pos-boton', 'elegido' => $modeloId === $producto['id']])
                            wire:click="elegirProducto({{ $producto['id'] }})">
                            {{ $producto['nombre'] }}<span class="pos-etiqueta">{{ $producto['linea'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($this->producto)
                <div class="pos-paso">
                    <h3>
                        <span>
                            @if ($modo === 'contar')
                                ¿Cuántos contaste?
                            @else
                                {{ $this->producto['se_fabrica'] ? '¿Cuántos se terminaron de confeccionar?' : '¿Cuántos llegaron del proveedor?' }}
                            @endif
                        </span>
                    </h3>

                    <form wire:submit="guardar">
                        <div class="pos-lista">
                            <table class="pos-tabla">
                                <thead>
                                    <tr>
                                        <th>Talla</th>
                                        <th class="num">Hay ahora</th>
                                        <th class="num">{{ $modo === 'contar' ? 'Contaste' : 'Llegaron' }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($this->producto['tallas'] as $talla)
                                        <tr wire:key="fila-{{ $modo }}-{{ $talla['sku_id'] }}">
                                            <td><b>{{ $talla['talla'] }}</b></td>
                                            <td @class(['num', 'negativo' => $talla['quedan'] < 0])>{{ Formato::cantidad($talla['quedan']) }}</td>
                                            <td class="num">
                                                <input type="text" inputmode="numeric" pattern="[0-9]*"
                                                    wire:model="cantidades.{{ $talla['sku_id'] }}"
                                                    aria-label="Talla {{ $talla['talla'] }}">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <p class="pos-ayuda">
                            @if ($modo === 'contar')
                                Escribe solo las tallas que contaste; las que dejes vacías no cambian. El sistema corrige la diferencia.
                            @else
                                Escribe solo las tallas que llegaron; se suman a lo que hay.
                            @endif
                        </p>

                        <button type="submit" class="pos-confirmar" wire:loading.attr="disabled">
                            {{ $modo === 'contar' ? 'Guardar conteo' : 'Guardar lo que llegó' }}
                        </button>
                    </form>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
