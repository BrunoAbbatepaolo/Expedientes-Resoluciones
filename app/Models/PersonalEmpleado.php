<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Legajo del SCO, activo (demp) o pasivo (empbaj). El mismo legajo en otra situación es otra persona.
 *
 * @property int $id
 * @property string $situacion
 * @property int $legajo
 * @property string $estado activo | pasivo
 * @property string|null $nombre
 * @property Carbon|null $fecha_nacimiento
 * @property string|null $sexo
 * @property string|null $estado_civil
 * @property string|null $tipo_documento
 * @property string|null $documento
 * @property string|null $cuil
 * @property int|null $afiliado_ipss
 * @property string|null $domicilio
 * @property string|null $codigo_postal
 * @property string|null $telefono
 * @property string|null $contacto
 * @property int|null $oficina
 * @property string|null $funcion
 * @property string|null $funcion_observaciones
 * @property int|null $categoria
 * @property int|null $categoria_interina
 * @property int|null $categoria_complemento
 * @property int|null $permanencia_categoria
 * @property Carbon|null $permanencia_desde
 * @property Carbon|null $permanencia_hasta
 * @property Carbon|null $fecha_ingreso
 * @property string|null $resolucion_ingreso
 * @property Carbon|null $inicio_transitoriedad
 * @property Carbon|null $inicio_permanencia
 * @property Carbon|null $vencimiento
 * @property string|null $extension_horaria
 * @property int|null $extension_anterior
 * @property int|null $dedicacion_funcional
 * @property string|null $titulo
 * @property string|null $titulo_porcentaje
 * @property string|null $matricula
 * @property string|null $observaciones
 * @property int $publicos_anios servicios públicos reconocidos
 * @property int $publicos_meses
 * @property int $publicos_dias
 * @property string|null $publicos_observaciones
 * @property int|null $privados_anios
 * @property int|null $privados_meses
 * @property int|null $privados_dias
 * @property string|null $privados_observaciones
 * @property bool|null $vales
 * @property bool|null $bono_maternal
 * @property string|null $tarjeta
 * @property string|null $obra_social
 * @property string|null $poliza
 * @property string|null $aseguradora
 * @property array<string, int>|null $licencias_adeudadas
 * @property Carbon|null $fecha_baja
 * @property string|null $resolucion_baja
 * @property string|null $haber_bruto
 * @property string|null $adicional
 * @property string|null $haber_liquido
 * @property int $dias_licencia
 * @property string|null $aporte
 * @property int|null $mitiv_empleado_id
 */
class PersonalEmpleado extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_empleados';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'fecha_ingreso' => 'date',
            'inicio_transitoriedad' => 'date',
            'inicio_permanencia' => 'date',
            'vencimiento' => 'date',
            'permanencia_desde' => 'date',
            'permanencia_hasta' => 'date',
            'fecha_baja' => 'date',
            'modificado_sco' => 'date',
            'vales' => 'boolean',
            'bono_maternal' => 'boolean',
            'licencias_adeudadas' => 'array',
        ];
    }

    /**
     * Por apellido y nombre (todas las palabras, en cualquier orden) o por número: legajo, documento o CUIL.
     *
     * @param  Builder<PersonalEmpleado>  $q
     */
    #[Scope]
    protected function buscar(Builder $q, string $texto): void
    {
        $texto = trim($texto);
        $numero = str_replace(['-', '.', ' '], '', $texto);
        if (ctype_digit($numero)) {
            $q->where(fn ($q) => $q->where('legajo', strlen($numero) < 10 ? (int) $numero : 0)->orWhere('documento', $numero)->orWhere('cuil', $numero));

            return;
        }

        // El SCO guarda en mayúsculas y sin acentos, pero con Ñ.
        $palabras = preg_split('/[\s,]+/', strtr(mb_strtoupper($texto), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($palabras as $palabra) {
            $q->whereRaw("personal_empleados.nombre like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $palabra).'%']);
        }
    }
}
