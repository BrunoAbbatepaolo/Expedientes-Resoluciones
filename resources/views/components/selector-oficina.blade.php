@props([
    'oficinas',
    'valor' => null,
    'modelo' => null,
    'name' => null,
    'id' => null,
    'etiqueta' => 'Oficina',
    'vacio' => 'Todas las oficinas',
    'placeholder' => 'Buscar oficina…',
    'inline' => false,
])
@php
    $opciones = collect($oficinas)->map(fn ($o) => [
        'id' => (int) $o->id,
        'nombre' => (string) $o->nombre,
    ])->values();
    $uid = $id ?: 'sel-ofi-'.\Illuminate\Support\Str::random(6);
    $listaId = $uid.'-lista';
    $valorInicial = ($valor === null || $valor === '') ? '' : (string) $valor;
@endphp
<div {{ $attributes->merge(['class' => 'relative w-full']) }}
    x-data="{
        abierto: {{ $inline ? 'true' : 'false' }},
        inline: {{ $inline ? 'true' : 'false' }},
        modelo: @js($modelo),
        vacio: @js($vacio),
        oficinas: @js($opciones),
        valor: @js($valorInicial),
        q: '',
        activa: 0,
        normalizar(t) {
            return String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        },
        nombreActual() {
            if (this.valor === '' || this.valor === null) return '';
            const encontrada = this.oficinas.find((o) => String(o.id) === String(this.valor));
            return encontrada ? encontrada.nombre : '';
        },
        get filtradas() {
            const buscado = this.normalizar(this.q.trim());
            if (buscado === '') return this.oficinas;
            return this.oficinas.filter((o) => this.normalizar(o.nombre).includes(buscado));
        },
        get opcionesVisibles() {
            return [{ id: null, nombre: this.vacio }, ...this.filtradas.slice(0, 80)];
        },
        init() {
            if (! this.inline) {
                this.q = this.nombreActual();
            }
            if (this.modelo) {
                this.$watch(`$wire.${this.modelo}`, (v) => {
                    this.valor = (v === null || v === undefined || v === '') ? '' : String(v);
                    if (! this.inline && ! this.abierto) {
                        this.q = this.nombreActual();
                    }
                });
            }
        },
        abrir() {
            if (this.inline) return;
            if (! this.abierto) {
                this.abierto = true;
                this.q = '';
                this.activa = 0;
            }
        },
        cerrar() {
            if (this.inline) {
                this.$dispatch('oficina-elegida');
                return;
            }
            this.abierto = false;
            this.q = this.nombreActual();
        },
        elegir(opcion) {
            this.valor = opcion.id === null ? '' : String(opcion.id);
            this.q = this.inline ? '' : (opcion.id === null ? '' : opcion.nombre);
            if (! this.inline) {
                this.abierto = false;
            }
            if (this.modelo) {
                this.$wire.set(this.modelo, opcion.id);
            }
            this.$dispatch('oficina-elegida', { id: opcion.id, nombre: opcion.nombre });
        },
        limpiar() {
            this.elegir({ id: null, nombre: this.vacio });
            if (! this.inline) {
                this.$nextTick(() => this.$refs.input?.focus());
            }
        },
        mover(delta) {
            if (! this.abierto) {
                this.abrir();
                return;
            }
            const total = this.opcionesVisibles.length;
            if (total === 0) return;
            this.activa = (this.activa + delta + total) % total;
            this.$nextTick(() => {
                const el = document.getElementById('{{ $listaId }}-opt-' + this.activa);
                el?.scrollIntoView({ block: 'nearest' });
            });
        },
        confirmarActiva(e) {
            if (! this.abierto && ! this.inline) {
                this.abrir();
                e.preventDefault();
                return;
            }
            const opcion = this.opcionesVisibles[this.activa];
            if (opcion) {
                e.preventDefault();
                this.elegir(opcion);
            }
        },
    }"
    @if (! $inline) x-on:click.outside="cerrar()" @endif>

    @if ($name && ! $modelo)
        <select name="{{ $name }}" tabindex="-1" aria-hidden="true" class="sr-only" x-model="valor">
            <option value="">{{ $vacio }}</option>
            @foreach ($oficinas as $ofi)
                <option value="{{ $ofi->id }}" @selected((string) $valor === (string) $ofi->id)>{{ $ofi->nombre }}</option>
            @endforeach
        </select>
    @endif

    <div class="relative flex items-center">
        <input type="text"
            id="{{ $uid }}"
            x-ref="input"
            x-model="q"
            role="combobox"
            aria-autocomplete="list"
            aria-label="{{ $etiqueta }}"
            :aria-expanded="(inline || abierto).toString()"
            aria-controls="{{ $listaId }}"
            :aria-activedescendant="(inline || abierto) ? '{{ $listaId }}-opt-' + activa : null"
            autocomplete="off"
            placeholder="{{ $placeholder }}"
            x-on:focus="abrir()"
            x-on:input="if (! inline) abierto = true; activa = 0"
            x-on:keydown.arrow-down.prevent="mover(1)"
            x-on:keydown.arrow-up.prevent="mover(-1)"
            x-on:keydown.enter="confirmarActiva($event)"
            x-on:keydown.escape.prevent.stop="cerrar()"
            @if ($inline)
                class="sirex-campo pr-8"
            @else
                class="sirex-campo pr-14"
                :placeholder="valor === '' ? vacio : '{{ $placeholder }}'"
            @endif
        />
        <div class="absolute right-2 flex items-center gap-0.5">
            <button type="button"
                x-show="valor !== '' || q !== ''"
                x-cloak
                x-on:click.prevent="limpiar()"
                aria-label="Limpiar {{ mb_strtolower($etiqueta) }}"
                class="grid size-6 place-items-center rounded text-ipv-ink/50 hover:bg-ipv-blue/10 hover:text-ipv-ink dark:text-ipv-ink-dark/50 dark:hover:bg-white/10 dark:hover:text-ipv-ink-dark">
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
            @if (! $inline)
                <button type="button"
                    tabindex="-1"
                    x-on:click="abierto ? cerrar() : (abrir(), $nextTick(() => $refs.input?.focus()))"
                    aria-label="Mostrar opciones de {{ mb_strtolower($etiqueta) }}"
                    class="grid size-6 place-items-center rounded text-ipv-ink/50 hover:bg-ipv-blue/10 hover:text-ipv-ink dark:text-ipv-ink-dark/50 dark:hover:bg-white/10 dark:hover:text-ipv-ink-dark">
                    <svg class="size-4 transition-transform" :class="abierto && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                </button>
            @endif
        </div>
    </div>

    <ul id="{{ $listaId }}"
        role="listbox"
        aria-label="{{ $etiqueta }}"
        x-show="inline || abierto"
        @if (! $inline) x-cloak @endif
        class="{{ $inline ? 'mt-2 max-h-72 overflow-y-auto text-sm' : 'absolute left-0 right-0 z-40 mt-1 max-h-72 overflow-y-auto rounded-xl border border-ipv-blue/15 bg-white p-1 text-sm shadow-xl dark:border-white/10 dark:bg-[#141c26]' }}">
        <template x-for="(opcion, idx) in opcionesVisibles" :key="opcion.id === null ? 'vacio' : opcion.id">
            <li :id="'{{ $listaId }}-opt-' + idx"
                role="option"
                :aria-selected="((opcion.id === null ? '' : String(opcion.id)) === String(valor)).toString()"
                x-on:mousedown.prevent="elegir(opcion)"
                x-on:mouseenter="activa = idx"
                :class="[
                    activa === idx ? 'bg-ipv-blue/10 dark:bg-white/10' : '',
                    (opcion.id === null ? '' : String(opcion.id)) === String(valor)
                        ? 'font-semibold text-ipv-blue dark:text-ipv-blue-light'
                        : 'text-ipv-ink/85 dark:text-ipv-ink-dark/85',
                ]"
                class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2">
                <span x-text="opcion.nombre"></span>
                <svg x-show="(opcion.id === null ? '' : String(opcion.id)) === String(valor)" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
            </li>
        </template>
        <li x-show="q.trim() !== '' && filtradas.length === 0" class="px-3 py-2 text-ipv-ink/60 dark:text-ipv-ink-dark/60">
            Ninguna oficina con ese nombre.
        </li>
        <li x-show="filtradas.length > 80" class="px-3 py-1.5 text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">
            Mostrando 80 de <span x-text="filtradas.length"></span>… seguí escribiendo para acotar.
        </li>
    </ul>
</div>

