<?php

namespace App\Livewire\Personal;

use App\Livewire\Personal\Concerns\SoloPersonal;
use App\Models\PersonalCategoria;
use App\Models\PersonalCodigo;
use App\Models\PersonalOficina;
use App\Models\PersonalTipoInasistencia;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Contexto;
use App\Services\Rrhh\Hora;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Tablas de apoyo del SCO (ofic24aa, retasi, imca, codigo). Solo consulta. */
#[Title('Tablas de Personal')]
class Tablas extends Component
{
    use SoloPersonal;

    /** clave => [título, modelo, columna de orden, fuente y columnas que se muestran] */
    private const TABLAS = [
        'oficinas' => ['Oficinas', PersonalOficina::class, 'codigo', ['codigo', 'oficina', 'subcodigo', 'suboficina', 'responsable'], 'oficinas'],
        'codigos' => ['Retenciones y asignaciones', PersonalCodigo::class, 'codigo', ['codigo', 'descripcion', 'tipo', 'porcentaje', 'monto'], 'codigos'],
        'categorias' => ['Categorías', PersonalCategoria::class, 'categoria', ['categoria', 'basico', 'hora_50', 'hora_100', 'minuto_50', 'minuto_100'], 'categorias'],
        'inasistencias' => ['Tipos de inasistencia', PersonalTipoInasistencia::class, 'codigo', ['codigo', 'descripcion'], 'tipos_inasistencia'],
    ];

    #[Url(except: 'oficinas')]
    public string $tabla = 'oficinas';

    #[Url(as: 'q', except: '')]
    public string $texto = '';

    public function updatedTabla(): void
    {
        $this->texto = '';
    }

    public function render(): View
    {
        if (! isset(self::TABLAS[$this->tabla])) {
            $this->tabla = 'oficinas';
        }
        [, $modelo, $orden, $columnas, $fuente] = self::TABLAS[$this->tabla];
        $datos = Columnas::tabla($fuente, $columnas, $modelo::query()->orderBy($orden)->orderBy('id')->get(), new Contexto(Hora::hoy()));

        // Son 500 filas como mucho: se busca en lo que se ve.
        $buscado = self::normalizar($this->texto);
        if ($buscado !== '') {
            $datos['filas'] = collect($datos['filas'])->filter(fn (array $fila) => str_contains(self::normalizar(implode(' ', $fila)), $buscado))->values()->all();
        }

        return view('livewire.personal.tablas', ['datos' => $datos, 'tablas' => array_map(fn (array $t) => $t[0], self::TABLAS)]);
    }

    private static function normalizar(string $texto): string
    {
        return trim(Str::lower(Str::ascii($texto)));
    }
}
