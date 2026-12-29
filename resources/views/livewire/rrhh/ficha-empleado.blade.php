<div class="space-y-5">
    <x-rrhh.aviso-error :mostrar="$error" />

    @if ($ficha)
        @php($e = $ficha['empleado'])
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                @if ($puedeVolver)
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('rrhh.equipo') }}" wire:navigate
                        class="text-xs text-ipv-blue hover:underline dark:text-sky-300">‹ Volver</a>
                @endif
                <h1 class="mt-1 text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $e->apellido }}, {{ $e->nombre }}</h1>
                <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                    Legajo {{ $e->legajo }} · {{ $e->oficinaRrhh?->nombre ?? 'Sin oficina' }}
                    @if ($e->espasivo) · <span class="font-medium text-ipv-magenta">Pasivo</span> @endif
                </p>
                @if ($legajoPersonal)
                    <a href="{{ route('personal.legajos.ficha', $legajoPersonal) }}" wire:navigate class="text-sm text-ipv-blue hover:underline dark:text-sky-300">Ver legajo de Personal (haberes)</a>
                @endif
            </div>
            <span class="w-fit rounded-full bg-black/[0.04] px-3 py-1 text-xs text-ipv-ink/60 dark:bg-white/5 dark:text-ipv-ink-dark/60"
                title="Qué datos podés ver de esta persona">
                Ves datos de nivel {{ $ficha['nivel']->etiqueta() }}
            </span>
        </div>

        <nav class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0" aria-label="Secciones de la ficha">
            @foreach ($pestanias as $clave => [$etiqueta])
                <button type="button" wire:click="$set('pestania', '{{ $clave }}')"
                    @if ($pestania === $clave) aria-current="page" @endif
                    class="shrink-0 rounded-lg px-3 py-1.5 text-sm transition {{ $pestania === $clave
                        ? 'bg-ipv-blue font-semibold text-white'
                        : 'text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5' }}">
                    {{ $etiqueta }}
                </button>
            @endforeach
        </nav>

        <section class="sirex-glass-card rounded-[14px] p-4" wire:loading.class="opacity-60">
            @switch($pestania)
                @case('familia')
                    <ul class="divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
                        @forelse ($ficha['familia'] as $f)
                            <li class="py-2.5">
                                <p class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $f->apellido_nombre }}</p>
                                <p class="text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                                    {{ $f->parentesco ?? 'Familiar' }}
                                    @if ($f->fecha_nacimiento) · nacido el {{ \Illuminate\Support\Carbon::parse($f->fecha_nacimiento)->format('d/m/Y') }} @endif
                                    @if ($f->numero_documento) · DNI {{ $f->numero_documento }} @endif
                                </p>
                                @if ($ficha['nivel'] === \App\Enums\NivelDatoRrhh::Sensible)
                                    @php($marcas = collect(['discapacitado' => 'Discapacidad', 'posee_orden_judicial' => 'Orden judicial', 'percibe_perpension_alimenticia' => 'Pensión alimenticia', 'posee_guarda_legal' => 'Guarda legal', 'posee_curatela' => 'Curatela', 'posee_sumario_judicial' => 'Sumario judicial'])->filter(fn ($l, $c) => filter_var($f->{$c}, FILTER_VALIDATE_BOOLEAN)))
                                    @if ($marcas->isNotEmpty())
                                        <p class="mt-1 text-xs text-ipv-magenta">{{ $marcas->implode(' · ') }}</p>
                                    @endif
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin familiares cargados.</li>
                        @endforelse
                    </ul>
                    @break

                @case('trayectoria')
                    <div class="grid gap-5 lg:grid-cols-2">
                        <div>
                            <h2 class="mb-2 text-sm font-semibold text-ipv-ink dark:text-ipv-ink-dark">Foja de servicio</h2>
                            <ul class="space-y-2 text-sm">
                                @forelse ($ficha['fojas'] as $foja)
                                    <li class="border-l-2 border-ipv-blue/30 pl-3">
                                        <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $foja->fecha?->format('d/m/Y') }} · {{ trim($foja->resolucion_decreto.' '.$foja->nro_res_dec) }}</p>
                                        <p class="text-ipv-ink dark:text-ipv-ink-dark">{{ $foja->observacion ?: '—' }}</p>
                                    </li>
                                @empty
                                    <li class="text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin registros.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div>
                            <h2 class="mb-2 text-sm font-semibold text-ipv-ink dark:text-ipv-ink-dark">Altas y bajas</h2>
                            <ul class="space-y-2 text-sm">
                                @forelse ($ficha['movimientos'] as $mov)
                                    <li class="border-l-2 border-ipv-gold/50 pl-3">
                                        <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $mov->fecha?->format('d/m/Y') }} · {{ $mov->resolucion }}</p>
                                        <p class="text-ipv-ink dark:text-ipv-ink-dark">{{ $mov->motivo ?: '—' }}</p>
                                    </li>
                                @empty
                                    <li class="text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin movimientos.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                    @break

                @case('asistencia')
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="font-semibold text-ipv-ink dark:text-ipv-ink-dark">Asistencia</h2>
                        <x-rrhh.selector-mes :mes="$mesActual" />
                    </div>
                    @isset($horasDevueltas)
                        <div class="sirex-glass-card mb-3 flex flex-wrap items-baseline gap-x-5 gap-y-1 rounded-[14px] px-4 py-3 text-sm" data-horas-devueltas>
                            <span class="font-semibold text-ipv-ink dark:text-ipv-ink-dark">Horas devueltas del mes</span>
                            <span class="text-ipv-ink/75 dark:text-ipv-ink-dark/75">Juntadas: <strong class="tabular-nums">{{ \App\Services\Rrhh\HorasDevueltas::texto($horasDevueltas['devueltos']) }}</strong></span>
                            <span class="text-ipv-ink/75 dark:text-ipv-ink-dark/75">Usadas: <strong class="tabular-nums">{{ \App\Services\Rrhh\HorasDevueltas::texto($horasDevueltas['usados']) }}</strong></span>
                            <span class="text-ipv-ink/75 dark:text-ipv-ink-dark/75">Disponibles: <strong class="tabular-nums">{{ \App\Services\Rrhh\HorasDevueltas::texto($horasDevueltas['disponibles']) }}</strong></span>
                            <span class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">Cada {{ \App\Services\Rrhh\HorasDevueltas::texto($horasDevueltas['por_falta']) }} compensan una falta del mes.</span>
                        </div>
                    @endisset
                    <x-rrhh.calendario-mes :dias="$dias ?? []" :compensa="($compensa ?? false)"
                        :alcanza="isset($horasDevueltas) && $horasDevueltas['disponibles'] >= $horasDevueltas['por_falta']"
                        :compensaciones="$compensaciones ?? []" />
                    @break

                @case('licencias')
                    @isset($vacaciones)
                        <h2 class="mb-2 font-semibold text-ipv-ink dark:text-ipv-ink-dark">Vacaciones</h2>
                        <x-rrhh.vacaciones :v="$vacaciones" detalle :quitable="$cargaOtorgadas ?? false" class="mb-5" />
                        @if ($cargaOtorgadas ?? false)
                            <form wire:submit="otorgarVacaciones" class="mb-5 space-y-3 rounded-[12px] border border-ipv-blue/15 p-4 dark:border-white/10">
                                <h3 class="text-sm font-semibold text-ipv-ink dark:text-ipv-ink-dark">Otorgar días por resolución</h3>
                                <div class="grid gap-3 sm:grid-cols-4">
                                    <label class="block"><span class="sirex-etiqueta">Período</span>
                                        <input type="number" wire:model="otorgar.periodo" min="2000" max="2100" placeholder="{{ \App\Services\Rrhh\CalculoVacaciones::periodoVigente() }}" class="sirex-campo" />
                                    </label>
                                    <label class="block"><span class="sirex-etiqueta">Días hábiles</span>
                                        <input type="number" wire:model="otorgar.dias" min="1" max="60" class="sirex-campo" />
                                    </label>
                                    <label class="block sm:col-span-2"><span class="sirex-etiqueta">Resolución</span>
                                        <input type="text" wire:model="otorgar.resolucion" maxlength="100" placeholder="Ej.: 1234/2026" class="sirex-campo" />
                                    </label>
                                    <label class="block sm:col-span-4"><span class="sirex-etiqueta">Observación (opcional)</span>
                                        <input type="text" wire:model="otorgar.observacion" maxlength="255" class="sirex-campo" />
                                    </label>
                                </div>
                                @foreach (['otorgar.periodo', 'otorgar.dias', 'otorgar.resolucion'] as $campoOtorgar)
                                    @error($campoOtorgar) <p class="sirex-error">{{ $message }}</p> @enderror
                                @endforeach
                                <button type="submit" class="sirex-boton sirex-boton-primario sirex-boton-chico">Otorgar</button>
                            </form>
                        @endif
                    @endisset
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold text-ipv-ink dark:text-ipv-ink-dark">Licencias {{ $mesActual->year }}</h2>
                        <x-rrhh.selector-anio :mes="$mesActual" />
                    </div>
                    <ul class="mt-2 divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
                        @forelse ($licencias ?? [] as $lic)
                            <li wire:key="lic-{{ $lic->id }}" class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                                <span class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $lic->tipo?->descripcion ?? 'Licencia' }}</span>
                                <span class="text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $lic->desde->format('d/m/Y') }} – {{ $lic->hasta->format('d/m/Y') }} · {{ $lic->desde->diffInDays($lic->hasta) + 1 }} días</span>
                                @if ($lic->observacion)
                                    <span class="w-full text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $lic->observacion }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin licencias en {{ $mesActual->year }}.</li>
                        @endforelse
                    </ul>
                    @break

                @case('inasistencias')
                    <h2 class="mb-2 font-semibold text-ipv-ink dark:text-ipv-ink-dark">Inasistencias registradas {{ $mesActual->year }}</h2>
                    <x-rrhh.selector-anio :mes="$mesActual" />
                    @php($porTipo = collect($inasistencias ?? [])->groupBy(fn ($i) => $i->tipo?->nombre ?? 'Inasistencia'))
                    @if ($porTipo->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-2 text-xs">
                            @foreach ($porTipo as $tipo => $items)
                                <span class="rounded-full bg-black/[0.04] px-2.5 py-1 dark:bg-white/5">{{ $tipo }}: <strong>{{ $items->count() }}</strong></span>
                            @endforeach
                        </div>
                    @endif
                    <ul class="mt-2 divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
                        @forelse ($inasistencias ?? [] as $ina)
                            <li wire:key="ina-{{ $ina->id }}" class="flex justify-between gap-2 py-2">
                                <span class="text-ipv-ink dark:text-ipv-ink-dark">{{ $ina->tipo?->nombre ?? 'Inasistencia' }}</span>
                                <span class="text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $ina->fecha->format('d/m/Y') }}</span>
                            </li>
                        @empty
                            <li class="py-2 text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin registros en {{ $mesActual->year }}.</li>
                        @endforelse
                    </ul>
                    @break

                @case('horario')
                    {{-- Solo php en línea: un bloque php/endphp en este archivo se mezclaría con los de arriba. --}}
                    @php($nombresDia = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'])
                    @php($tramo = fn ($d, $h) => $d ? substr($d, 0, 5).'–'.substr((string) $h, 0, 5) : null)
                    @php($hoyRrhh = \App\Services\Rrhh\Hora::hoy())
                    <div class="space-y-5">
                        <div>
                            <h2 class="mb-2 font-semibold text-ipv-ink dark:text-ipv-ink-dark">Horario del sistema de personal</h2>
                            <div class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4 lg:grid-cols-7">
                                @foreach ($nombresDia as $n => $nombre)
                                    @php($h = ($semana ?? collect())->get($n))
                                    <div class="rounded-lg bg-black/[0.03] px-3 py-2 dark:bg-white/5">
                                        <p class="text-xs font-medium text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $nombre }}</p>
                                        <p class="text-ipv-ink dark:text-ipv-ink-dark">
                                            {{ $h ? (collect([$tramo($h->desde_maniana, $h->hasta_maniana), $tramo($h->desde_tarde, $h->hasta_tarde)])->filter()->implode(' y ') ?: 'Franco') : 'Franco' }}
                                        </p>
                                        @if ($h && $h->tolerancia_maniana)<p class="text-[11px] text-ipv-ink/50 dark:text-ipv-ink-dark/50">tolerancia {{ $h->tolerancia_maniana }} min</p>@endif
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <h2 class="mb-2 font-semibold text-ipv-ink dark:text-ipv-ink-dark">Horarios especiales</h2>
                            <p class="mb-2 text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Mientras están vigentes reemplazan al horario de arriba en los días indicados. Los carga la jefatura de RRHH.</p>
                            <ul class="divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
                                @forelse ($especiales ?? [] as $esp)
                                    @php($estadoEsp = $esp->estado($hoyRrhh))
                                    <li wire:key="esp-{{ $esp->id }}" class="flex flex-wrap items-start justify-between gap-2 py-2.5 {{ $estadoEsp === 'vencido' ? 'opacity-55' : '' }}">
                                        <div>
                                            <p class="font-medium text-ipv-ink dark:text-ipv-ink-dark">
                                                {{ collect($esp->dias)->sort()->map(fn ($d) => $nombresDia[$d])->implode(', ') }} ·
                                                {{ collect([$tramo($esp->desde_maniana, $esp->hasta_maniana), $tramo($esp->desde_tarde, $esp->hasta_tarde)])->filter()->implode(' y ') }}
                                                @if ($esp->tolerancia !== null) · tolerancia {{ $esp->tolerancia }} min @endif
                                            </p>
                                            <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">
                                                {{ $esp->vigente_desde->format('d/m/Y') }} – {{ $esp->vigente_hasta?->format('d/m/Y') ?? 'sin fecha de fin' }}
                                                · {{ $esp->motivo }} · cargó {{ $esp->user?->name }}
                                            </p>
                                        </div>
                                        <span class="flex items-center gap-2">
                                            <span class="rounded-full px-2 py-0.5 text-xs {{ $estadoEsp === 'vigente' ? 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-300' : 'bg-black/[0.04] text-ipv-ink/60 dark:bg-white/5 dark:text-ipv-ink-dark/60' }}">{{ $estadoEsp }}</span>
                                            @if (($editaHorarios ?? false) && $estadoEsp !== 'vencido')
                                                <button type="button" wire:click="finalizarHorario({{ $esp->id }})" data-confirmar="¿Finalizar este horario especial?" data-confirmar-boton="Finalizar"
                                                    class="text-xs text-ipv-magenta hover:underline">Finalizar</button>
                                            @endif
                                        </span>
                                    </li>
                                @empty
                                    <li class="py-2 text-ipv-ink/55 dark:text-ipv-ink-dark/55">No tiene horarios especiales.</li>
                                @endforelse
                            </ul>
                        </div>

                        @if ($editaHorarios ?? false)
                            @php($campo = 'w-full rounded-lg border border-ipv-blue/20 bg-white/80 px-3 py-2 text-sm text-ipv-ink dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark')
                            <form wire:submit="agregarHorario" class="space-y-3 rounded-[12px] border border-ipv-blue/15 p-4 dark:border-white/10">
                                <h3 class="font-semibold text-ipv-ink dark:text-ipv-ink-dark">Nuevo horario especial</h3>
                                <fieldset>
                                    <legend class="mb-1 text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Días</legend>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($nombresDia as $n => $nombre)
                                            <label class="flex items-center gap-1.5 rounded-lg border border-ipv-blue/15 px-2.5 py-1 text-sm dark:border-white/10">
                                                <input type="checkbox" wire:model="nuevo.dias" value="{{ $n }}" class="rounded"> {{ $nombre }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('nuevo.dias') <p class="mt-1 text-xs text-ipv-magenta">{{ $message }}</p> @enderror
                                </fieldset>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Entrada<input type="time" wire:model="nuevo.desde_maniana" class="{{ $campo }} mt-1"></label>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Salida<input type="time" wire:model="nuevo.hasta_maniana" class="{{ $campo }} mt-1"></label>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Tolerancia (min, vacío = 10)<input type="number" min="0" max="60" wire:model="nuevo.tolerancia" class="{{ $campo }} mt-1"></label>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Entrada tarde (opcional)<input type="time" wire:model="nuevo.desde_tarde" class="{{ $campo }} mt-1"></label>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Salida tarde (opcional)<input type="time" wire:model="nuevo.hasta_tarde" class="{{ $campo }} mt-1"></label>
                                    <span></span>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Vigente desde (vacío = hoy)<input type="date" wire:model="nuevo.vigente_desde" class="{{ $campo }} mt-1"></label>
                                    <label class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Vigente hasta (opcional)<input type="date" wire:model="nuevo.vigente_hasta" class="{{ $campo }} mt-1"></label>
                                </div>
                                @foreach (['desde_maniana', 'hasta_maniana', 'desde_tarde', 'hasta_tarde', 'tolerancia', 'vigente_desde', 'vigente_hasta'] as $c)
                                    @error('nuevo.'.$c) <p class="text-xs text-ipv-magenta">{{ $message }}</p> @enderror
                                @endforeach
                                <label class="block text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Motivo
                                    <input type="text" wire:model="nuevo.motivo" maxlength="255" placeholder="Ej.: Resolución 123/26, horario reducido por estudio" class="{{ $campo }} mt-1">
                                </label>
                                @error('nuevo.motivo') <p class="text-xs text-ipv-magenta">{{ $message }}</p> @enderror
                                <button type="submit" class="sirex-btn rounded-lg bg-ipv-blue px-4 py-1.5 text-sm font-medium text-white">Guardar horario especial</button>
                            </form>
                        @endif
                    </div>
                    @break

                @case('archivos')
                    <ul class="divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
                        @forelse ($ficha['archivos'] as $archivo)
                            <li class="flex items-center justify-between gap-3 py-2.5">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $archivo->nombre }}</p>
                                    <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">
                                        {{ $archivo->descripcion }} @if ($archivo->tamanio) · {{ number_format($archivo->tamanio / 1024, 0, ',', '.') }} KB @endif
                                    </p>
                                </div>
                                <a href="{{ route('rrhh.archivo', [$e->id, $archivo->id]) }}" class="shrink-0 rounded-lg border border-ipv-blue/20 px-3 py-1.5 text-xs font-medium text-ipv-blue hover:bg-ipv-blue/5 dark:border-white/15 dark:text-sky-300">Descargar</a>
                            </li>
                        @empty
                            <li class="py-2 text-ipv-ink/55 dark:text-ipv-ink-dark/55">Sin archivos adjuntos.</li>
                        @endforelse
                    </ul>
                    @break

                @default
                    <x-rrhh.datos-empleado :empleado="$e" :nivel="$ficha['nivel']" />
            @endswitch
        </section>
    @endif
</div>
