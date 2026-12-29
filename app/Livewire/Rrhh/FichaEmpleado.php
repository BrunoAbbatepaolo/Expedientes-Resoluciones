<?php

namespace App\Livewire\Rrhh;

use App\Enums\ModoPersonal;
use App\Enums\NivelDatoRrhh;
use App\Livewire\Rrhh\Concerns\ConAlcance;
use App\Livewire\Rrhh\Concerns\NavegaMeses;
use App\Models\PersonalEmpleado;
use App\Services\Rrhh\Alcance;
use App\Services\Rrhh\CalculoVacaciones;
use App\Services\Rrhh\Contracts\Asistencias;
use App\Services\Rrhh\Contracts\Legajos;
use App\Services\Rrhh\Contracts\Licencias;
use App\Services\Rrhh\Hora;
use App\Services\Rrhh\HorariosEspeciales;
use App\Services\Rrhh\HorasDevueltas;
use App\Services\Rrhh\Justificaciones;
use App\Services\Rrhh\VacacionesContratados;
use App\Traits\NotificaUi;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ficha de un empleado con pestañas. Cada pestaña muestra lo que el nivel del usuario
 * permite (jefe: básico; RRHH: personal; jefa de RRHH o el propio: sensible).
 */
#[Title('Ficha del empleado')]
class FichaEmpleado extends Component
{
    use ConAlcance;
    use NavegaMeses;
    use NotificaUi;

    public const PESTANIAS = [
        'datos' => ['Datos', NivelDatoRrhh::Basico],
        'familia' => ['Familia', NivelDatoRrhh::Personal],
        'trayectoria' => ['Trayectoria', NivelDatoRrhh::Personal],
        'asistencia' => ['Asistencia', NivelDatoRrhh::Basico],
        'horario' => ['Horario', NivelDatoRrhh::Basico],
        'licencias' => ['Licencias', NivelDatoRrhh::Basico],
        'inasistencias' => ['Inasistencias', NivelDatoRrhh::Basico],
        'archivos' => ['Archivos', NivelDatoRrhh::Personal],
    ];

    #[Locked]
    public int $empleado;

    #[Url]
    public string $pestania = 'datos';

    /** Formulario de horario especial (solo jefatura de RRHH). */
    public array $nuevo = [
        'dias' => [1, 2, 3, 4, 5],
        'desde_maniana' => '08:00',
        'hasta_maniana' => '13:00',
        'desde_tarde' => '',
        'hasta_tarde' => '',
        'tolerancia' => '',
        'vigente_desde' => '',
        'vigente_hasta' => '',
        'motivo' => '',
    ];

    /** Días de vacaciones otorgados por resolución a un contratado (RRHH con permiso de editar). */
    public array $otorgar = ['periodo' => '', 'dias' => '', 'resolucion' => '', 'observacion' => ''];

    public function otorgarVacaciones(VacacionesContratados $vacaciones): void
    {
        $datos = $this->otorgar;
        $datos['periodo'] = $datos['periodo'] ?: CalculoVacaciones::periodoVigente();

        try {
            $this->consultar(fn () => $vacaciones->otorgar($this->alcance(), $this->empleado, $datos));
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['otorgar.'.$k => $m])->all());

            return;
        }

        $this->reset('otorgar');
        $this->resetErrorBag();
        $this->toast('success', 'Días de vacaciones otorgados');
    }

    public function quitarOtorgada(int $id, VacacionesContratados $vacaciones): void
    {
        $this->consultar(fn () => $vacaciones->quitar($this->alcance(), $this->empleado, $id));
        $this->toast('success', 'Días quitados');
    }

    /** RRHH compensa una falta del mes con 5 h devueltas (contratados). */
    public function compensarFalta(string $fecha, HorasDevueltas $horas): void
    {
        try {
            $this->consultar(fn () => $horas->compensar($this->alcance(), $this->empleado, $fecha, auth()->user()));
        } catch (ValidationException $e) {
            $this->toast('error', (string) collect($e->errors())->flatten()->first(), 5000);

            return;
        }

        $this->toast('success', 'Falta compensada con horas devueltas');
    }

    public function quitarCompensacion(int $id, HorasDevueltas $horas): void
    {
        $this->consultar(fn () => $horas->quitar($this->alcance(), $this->empleado, $id));
        $this->toast('success', 'Compensación quitada: el día vuelve a ser falta');
    }

    public function agregarHorario(HorariosEspeciales $horarios): void
    {
        $datos = array_map(fn ($v) => $v === '' ? null : $v, $this->nuevo);
        $datos['vigente_desde'] ??= Hora::hoy()->toDateString();

        try {
            $this->consultar(fn () => $horarios->crear($this->alcance(), $this->empleado, $datos));
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['nuevo.'.$k => $m])->all());

            return;
        }

        $this->reset('nuevo');
        $this->resetErrorBag();
        $this->toast('success', 'Horario especial guardado');
    }

    public function finalizarHorario(int $horarioId, HorariosEspeciales $horarios): void
    {
        $this->consultar(fn () => $horarios->finalizar($this->alcance(), $horarioId));
        $this->toast('success', 'Horario especial finalizado');
    }

    /** Días del mes y, si es contratado, sus horas devueltas (con lo que RRHH puede compensar). */
    private function asistenciaDelMes(Alcance $alcance, Asistencias $asistencias, CarbonImmutable $mes): array
    {
        $dias = $asistencias->mes($alcance, $this->empleado, $mes->year, $mes->month);
        if (! Justificaciones::habilitado() || ! VacacionesContratados::esContratado($this->empleado)) {
            return ['dias' => $dias];
        }

        return [
            'dias' => $dias,
            'horasDevueltas' => app(HorasDevueltas::class)->resumen($this->empleado, $mes, $dias),
            'compensa' => HorasDevueltas::puedeCompensar($alcance) && $alcance->empleadoId !== $this->empleado,
            'compensaciones' => HorasDevueltas::entre([$this->empleado], $mes->startOfMonth(), $mes->endOfMonth())
                ->mapWithKeys(fn ($c) => [$c->fecha->day => $c->id])->all(),
        ];
    }

    /** Id del legajo en Personal (haberes), si está vinculado y el usuario puede verlo. Con activo y pasivo, el activo. */
    private function legajoPersonal(): ?int
    {
        return ModoPersonal::actual()->visible() && auth()->user()->permiso('personal_ver')
            ? PersonalEmpleado::where('mitiv_empleado_id', $this->empleado)->orderBy('estado')->value('id')
            : null;
    }

    public function mount(int $empleado, Legajos $legajos): void
    {
        $this->empleado = $empleado;
        // Autoriza (403/404) y registra el acceso una sola vez, al abrir la ficha.
        $this->consultar(fn () => $legajos->ficha($this->alcance(), $empleado));

        if (! array_key_exists($this->pestania, self::PESTANIAS)) {
            $this->pestania = 'datos';
        }
    }

    public function render(Legajos $legajos, Asistencias $asistencias, Licencias $licencias, HorariosEspeciales $horarios): View
    {
        $alcance = $this->alcance();
        $mes = $this->mesActual();
        $ficha = $this->consultar(fn () => $legajos->ficha($alcance, $this->empleado, registrarAcceso: false));

        $extra = [];
        if ($ficha) {
            $extra = $this->consultar(fn () => match ($this->pestania) {
                'asistencia' => $this->asistenciaDelMes($alcance, $asistencias, $mes),
                'licencias' => [
                    'licencias' => $licencias->deEmpleado($alcance, $this->empleado, $mes->year),
                    'vacaciones' => $vac = $licencias->vacaciones($alcance, $this->empleado),
                    'cargaOtorgadas' => ! empty($vac->contratado) && VacacionesContratados::puedeCargar($alcance),
                ],
                'inasistencias' => ['inasistencias' => $licencias->inasistenciasDe($alcance, $this->empleado, $mes->year)],
                'horario' => [
                    'semana' => $horarios->semanaSistemaViejo($alcance, $this->empleado),
                    'especiales' => $horarios->delEmpleado($alcance, $this->empleado),
                    'editaHorarios' => $alcance->horarios,
                ],
                default => [],
            }, []);
        }

        $nivel = $ficha['nivel'] ?? NivelDatoRrhh::Basico;
        $pestanias = array_filter(self::PESTANIAS, fn ($p) => $nivel->incluye($p[1]));
        if (! isset($pestanias[$this->pestania])) {
            $this->pestania = 'datos';
        }

        return view('livewire.rrhh.ficha-empleado', [
            'ficha' => $ficha,
            'pestanias' => $pestanias,
            'mesActual' => $mes,
            'puedeVolver' => $alcance->rrhh || $alcance->esJefe(),
            'error' => $this->errorFuente,
            'legajoPersonal' => $this->legajoPersonal(),
        ] + $extra);
    }
}
