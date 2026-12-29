<?php

namespace App\Services\Personal;

use App\Enums\ModoPersonal;
use App\Models\Mitiv\Empleado;
use App\Models\PersonalEmpleado;
use App\Services\Personal\Sco\ValorSco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pone en los empleados de mitiv los datos del SCO, que son los que valen. Si el SCO no tiene el dato, o la persona no
 * está vinculada, queda el de mitiv. Con el módulo Personal apagado no consulta nada. Las categorías: CategoriasSco.
 */
class DatosSco
{
    private const RECONOCIMIENTOS = ['nacional', 'provincial', 'municipal'];

    /** Datos de mitiv que se reemplazan: si no se leyó ninguno no hace falta consultar. */
    private const DATOS = ['apellido', 'espasivo', 'cuil', 'domicilio', 'fecha_nacimiento', 'fecha_ingreso'];

    /** @param  array<int, Empleado>  $empleados */
    public function aplicar(array $empleados): void
    {
        $leidos = $empleados === [] ? [] : reset($empleados)->getAttributes();
        if (! ModoPersonal::actual()->visible() || ! isset($leidos['id']) || array_intersect_key(array_flip(self::DATOS), $leidos) === []) {
            return;
        }

        $legajos = $this->vinculados()
            ->whereIn('mitiv_empleado_id', array_map(fn (Empleado $e) => $e->id, $empleados))
            ->orderByDesc('estado') // pasivo antes que activo: keyBy se queda con el último
            ->get(['mitiv_empleado_id', 'estado', 'nombre', 'cuil', 'domicilio', 'fecha_nacimiento', 'fecha_ingreso', 'publicos_anios', 'publicos_meses', 'publicos_dias'])
            ->keyBy('mitiv_empleado_id');

        foreach ($empleados as $empleado) {
            if ($legajo = $legajos->get($empleado->id)) {
                // Solo sobre lo que se leyó: las columnas que faltan son datos que el usuario no puede ver.
                $empleado->forceFill(array_intersect_key($this->datos($legajo, $empleado), $empleado->getAttributes()))->syncOriginal();
            }
        }
    }

    /**
     * Ids de mitiv según el estado en el SCO. Quien figura activo y pasivo es activo.
     *
     * @return array{activos: list<int>, pasivos: list<int>}
     */
    public function estados(): array
    {
        if (! ModoPersonal::actual()->visible()) {
            return ['activos' => [], 'pasivos' => []];
        }

        $porEstado = $this->vinculados()->get(['mitiv_empleado_id', 'estado'])->groupBy('estado')->map->pluck('mitiv_empleado_id');
        $activos = $porEstado->get('activo', collect());

        return ['activos' => $activos->values()->all(), 'pasivos' => $porEstado->get('pasivo', collect())->diff($activos)->values()->all()];
    }

    /**
     * Ids de mitiv de quienes tienen en el SCO un nombre que cumple todos los patrones de LIKE.
     *
     * @param  list<string>  $patrones
     * @return Collection<int, int>
     */
    public function idsPorNombre(array $patrones): Collection
    {
        if (! ModoPersonal::actual()->visible() || $patrones === []) {
            return collect();
        }

        $query = $this->vinculados();
        foreach ($patrones as $patron) {
            $query->where('nombre', 'like', $patron);
        }

        return $query->pluck('mitiv_empleado_id');
    }

    /** Para comparar nombres y domicilios: solo letras y números, sin acentos ni signos. */
    public static function soloLetrasYNumeros(?string $texto): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii(str_replace(['º', '°', 'ª'], '', (string) $texto))));
    }

    public static function numero(?string $texto): string
    {
        return ltrim((string) ValorSco::digitos($texto), '0');
    }

    /** @return array<string, mixed> columna de mitiv => valor del SCO */
    private function datos(PersonalEmpleado $l, Empleado $e): array
    {
        $activo = $l->estado === 'activo';
        $datos = ['espasivo' => ! $activo] + ($activo ? ['habilitado' => true] : []);

        // Si solo cambian acentos, signos o espacios queda la escritura de mitiv.
        if (self::cambia($l->nombre, $e->apellido.$e->nombre, self::soloLetrasYNumeros(...))) {
            [$datos['apellido'], $datos['nombre']] = self::separarNombre((string) $l->nombre, (string) $e->apellido, (string) $e->nombre);
        }
        if (self::cambia($l->cuil, $e->cuil, self::numero(...))) {
            $datos['cuil'] = $l->cuil;
        }
        if (self::cambia($l->domicilio, $e->domicilio, self::soloLetrasYNumeros(...))) {
            $datos['domicilio'] = $l->domicilio;
        }
        if ($l->fecha_nacimiento !== null) {
            $datos['fecha_nacimiento'] = $l->fecha_nacimiento;
        }
        if ($l->fecha_ingreso !== null) {
            // El ingreso y los servicios reconocidos van juntos: donde mitiv adelanta la fecha de ingreso, el SCO
            // pone la real y suma lo anterior como reconocido. Mezclarlos da mal la antigüedad.
            $datos['fecha_ingreso'] = $l->fecha_ingreso;
            foreach (self::RECONOCIMIENTOS as $i => $ambito) {
                $datos["anio_reconocimiento_$ambito"] = $i === 0 ? $l->publicos_anios : 0;
                $datos["mes_reconocimiento_$ambito"] = $i === 0 ? $l->publicos_meses : 0;
                $datos["dia_reconocimiento_$ambito"] = $i === 0 ? $l->publicos_dias : 0;
            }
        }

        return $datos;
    }

    /** @param  callable(?string): string  $normalizar */
    private static function cambia(?string $sco, ?string $mitiv, callable $normalizar): bool
    {
        return $normalizar($sco) !== '' && $normalizar($sco) !== $normalizar($mitiv);
    }

    /**
     * El SCO guarda apellido y nombre en un solo campo. Se separa por la coma; si no hay, por el apellido o el nombre
     * de mitiv; y si nada coincide, la primera palabra es el apellido.
     *
     * @return array{string, string} apellido y nombre
     */
    private static function separarNombre(string $sco, string $apellido, string $nombre): array
    {
        if (str_contains($sco, ',')) {
            return array_map(trim(...), explode(',', $sco, 2));
        }

        $palabras = preg_split('/\s+/', trim($sco)) ?: [];
        $corte = 1;
        for ($i = 1; $i < count($palabras); $i++) {
            $antes = self::soloLetrasYNumeros(implode('', array_slice($palabras, 0, $i)));
            $despues = self::soloLetrasYNumeros(implode('', array_slice($palabras, $i)));
            if ($despues === self::soloLetrasYNumeros($nombre)) {
                $corte = $i;
                break;
            }
            if ($antes === self::soloLetrasYNumeros($apellido)) {
                $corte = $i;
            }
        }

        return [implode(' ', array_slice($palabras, 0, $corte)), implode(' ', array_slice($palabras, $corte))];
    }

    /** @return Builder<PersonalEmpleado> */
    private function vinculados(): Builder
    {
        return PersonalEmpleado::query()->whereNotNull('mitiv_empleado_id');
    }
}
