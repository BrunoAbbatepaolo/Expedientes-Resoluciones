<div class="space-y-5">
    <x-rrhh.encabezado titulo="Calendario" subtitulo="Feriados y días no laborables cargados por Recursos Humanos.">
        <div class="flex items-center gap-1.5">
            <button type="button" wire:click="$set('anio', {{ $anio - 1 }})" class="sirex-boton sirex-boton-secundario size-9 p-0" aria-label="Año anterior" title="Año anterior">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
            </button>
            <span class="min-w-14 text-center text-lg font-semibold tabular-nums text-ipv-ink dark:text-ipv-ink-dark" aria-live="polite">{{ $anio }}</span>
            <button type="button" wire:click="$set('anio', {{ $anio + 1 }})" class="sirex-boton sirex-boton-secundario size-9 p-0" aria-label="Año siguiente" title="Año siguiente">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
            </button>
            @if ($anio !== $hoy->year)
                <button type="button" wire:click="$set('anio', {{ $hoy->year }})" class="sirex-boton sirex-boton-secundario">Este año</button>
            @endif
        </div>
    </x-rrhh.encabezado>

    <x-rrhh.aviso-error :mostrar="$error" />

    @if (! $error)
        @if ($proximo)
            <p class="sirex-glass-card flex flex-wrap items-baseline gap-x-2 rounded-[14px] border-l-4 border-l-ipv-gold px-4 py-3 text-ipv-ink dark:text-ipv-ink-dark">
                <span class="text-sm font-semibold text-ipv-blue dark:text-ipv-blue-light">{{ $proximo->desde->isToday() ? 'Hoy' : 'Próximo' }}:</span>
                <span class="font-semibold">{{ $proximo->desde->translatedFormat('l j \d\e F') }}</span>
                <span class="text-ipv-ink/75 dark:text-ipv-ink-dark/75">· {{ $texto($proximo->tipo) }}</span>
            </p>
        @endif

        @if ($porMes->isEmpty())
            <p class="sirex-glass-card rounded-[14px] p-5 text-sm text-ipv-ink/65 dark:text-ipv-ink-dark/65">No hay feriados cargados para {{ $anio }}.</p>
        @else
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" wire:loading.class="opacity-50">
                @foreach ($porMes as $mes => $feriados)
                    @php
                        $esEsteMes = $anio === $hoy->year && $mes === $hoy->month;
                        $mesPasado = $anio === $hoy->year && $mes < $hoy->month;
                    @endphp
                    <section wire:key="mes-{{ $anio }}-{{ $mes }}" @if ($esEsteMes) aria-current="date" @endif
                        @class(['sirex-glass-card rounded-[14px] p-4', 'ring-2 ring-ipv-blue/60 dark:ring-ipv-blue-light/60' => $esEsteMes, 'opacity-75' => $mesPasado])>
                        <h2 class="flex items-center justify-between font-semibold capitalize text-ipv-ink dark:text-ipv-ink-dark">
                            {{ \Carbon\Carbon::create($anio, $mes, 1)->translatedFormat('F') }}
                            @if ($esEsteMes)
                                <span class="text-xs font-semibold normal-case text-ipv-blue dark:text-ipv-blue-light">Este mes</span>
                            @endif
                        </h2>
                        <ul class="mt-2 space-y-1.5 text-sm">
                            @foreach ($feriados as $f)
                                @php
                                    $pasado = $f->hasta->lt($hoy);
                                    $esProximo = $proximo !== null && $f === $proximo;
                                @endphp
                                <li @if ($esProximo) data-proximo="true" @endif
                                    @class(['flex items-baseline gap-3', '-mx-2 rounded-lg bg-ipv-gold/15 px-2 py-1' => $esProximo])>
                                    <span @class(['w-36 shrink-0 whitespace-nowrap font-medium tabular-nums', 'text-ipv-ink dark:text-ipv-ink-dark' => ! $pasado, 'text-ipv-ink/60 dark:text-ipv-ink-dark/60' => $pasado])>
                                        <span class="capitalize">{{ $f->desde->translatedFormat('D') }}</span> {{ $f->desde->format('d/m') }}@if (! $f->desde->isSameDay($f->hasta)) – {{ $f->hasta->format('d/m') }}@endif
                                    </span>
                                    <span @class(['min-w-0 flex-1', 'text-ipv-ink/80 dark:text-ipv-ink-dark/80' => ! $pasado, 'text-ipv-ink/60 dark:text-ipv-ink-dark/60' => $pasado])>
                                        {{ $texto($f->tipo) }}@if ($pasado)<span class="sr-only"> (ya pasó)</span>@endif
                                    </span>
                                    @if ($esProximo)
                                        <span class="shrink-0 rounded-full bg-ipv-gold/30 px-2 py-0.5 text-[11px] font-semibold text-ipv-gold-ink dark:text-ipv-gold-light">{{ $f->desde->isToday() ? 'Hoy' : 'Próximo' }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
    @endif
</div>
