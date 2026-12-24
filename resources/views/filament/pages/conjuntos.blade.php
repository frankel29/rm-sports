{{--
    Archivo: resources/views/filament/pages/conjuntos.blade.php

    Vista de la pantalla Conjuntos: filtro por colegio y tarjetas por conjunto
    (nombre, línea, "en una funda"/"en fundas separadas", piezas). Los de otra
    línea se muestran sin enlace ("lo administra GL").
--}}
<x-filament-panels::page>
    @include('filament.partials.estilos-celular')

    <div class="pos">
        <p class="pos-ayuda" style="margin-top: 0">
            Un conjunto son piezas que se venden juntas. <b>En una funda</b> (exterior, terno caqui): se cuenta el conjunto completo.
            <b>En fundas separadas</b> (interior, terno jean): se cuenta cada pieza.
        </p>

        @if ($this->colegios->count() > 1)
            <div class="pos-paso">
                <h3><span>Colegio</span></h3>
                <div class="pos-rejilla">
                    <button type="button" wire:click="elegirColegio(null)" @class(['pos-boton', 'elegido' => $colegioId === null])>Todos</button>
                    @foreach ($this->colegios as $id => $nombre)
                        <button type="button" wire:key="filtro-{{ $id }}" wire:click="elegirColegio({{ $id }})"
                            @class(['pos-boton', 'elegido' => $colegioId === $id])>{{ $nombre }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        @forelse ($this->porColegio as $colegio => $conjuntos)
            <div class="pos-paso" wire:key="colegio-{{ $loop->index }}">
                <h3><span>{{ $colegio }}</span></h3>
                @foreach ($conjuntos as $conjunto)
                    {{-- Sin enlace: es de la otra línea y solo lleva alguna pieza tuya. --}}
                    <{{ $conjunto['url'] ? 'a' : 'div' }} @if ($conjunto['url']) href="{{ $conjunto['url'] }}" @endif class="pos-tarjeta" style="display: block" wire:key="conjunto-{{ $loop->parent->index }}-{{ $loop->index }}">
                        <div class="titulo">
                            <span>{{ $conjunto['nombre'] }} <span class="pos-etiqueta">{{ $conjunto['linea'] }}</span></span>
                            <span class="sub">{{ $conjunto['en_una_funda'] ? 'en una funda' : 'en fundas separadas' }}</span>
                        </div>
                        <div class="sub">
                            {{ $conjunto['piezas'] }}
                            @unless ($conjunto['activo'])
                                · desactivado
                            @endunless
                            @if ($conjunto['sin_precio'] > 0)
                                · <b style="color: #b45309">{{ $conjunto['sin_precio'] === 1 ? 'falta 1 precio' : "faltan {$conjunto['sin_precio']} precios" }}</b>
                            @endif
                            @unless ($conjunto['url'])
                                · lo administra {{ $conjunto['linea'] }}
                            @endunless
                        </div>
                    </{{ $conjunto['url'] ? 'a' : 'div' }}>
                @endforeach
            </div>
        @empty
            <div class="pos-vacio" style="margin-top: 1rem">Todavía no hay conjuntos. Usa "Nuevo conjunto".</div>
        @endforelse
    </div>
</x-filament-panels::page>
