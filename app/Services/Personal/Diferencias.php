<?php

namespace App\Services\Personal;

use App\Enums\NivelDatoRrhh;
use App\Models\Mitiv\Categoria;
use App\Models\Mitiv\Empleado;
use App\Models\PersonalEmpleado;
use App\Models\PersonalRevision;
use App\Models\User;
use App\Services\Personal\Sco\ValorSco;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Legajos que no coinciden entre el SCO y mitiv, y cuáles ya miró alguien de Personal. No cambia ningún dato. */
class Diferencias
{
    public const CAMPOS = [
        'ingreso' => 'Fecha de ingreso',
        'estado' => 'Activo / pasivo',
        'categoria' => 'Categoría titular',
        'categoria_interina' => 'Categoría interina',
        'nombre' => 'Apellido y nombre',
        'cuil' => 'CUIL',
        'nacimiento' => 'Fecha de nacimiento',
        'domicilio' => 'Domicilio',
        'sin_vinculo' => 'Solo en el SCO',
        'solo_mitiv' => 'Solo en mitiv',
    ];

    /** @return Collection<int, Diferencia> por campo y nombre */
    public function todas(): Collection
    {
        $revisiones = PersonalRevision::with('user')->get()->keyBy('clave');
        $legajos = PersonalEmpleado::query()->get(['id', 'situacion', 'legajo', 'estado', 'nombre', 'documento', 'cuil', 'domicilio', 'fecha_nacimiento', 'fecha_ingreso', 'categoria', 'categoria_interina', 'mitiv_empleado_id']);
        $categorias = Categoria::pluck('nombre', 'id');
        $empleados = Empleado::query()->conNivel(NivelDatoRrhh::Personal)->get()->keyBy('id');
        $activosEnSco = $legajos->where('estado', 'activo')->whereNotNull('mitiv_empleado_id')->pluck('mitiv_empleado_id')->flip();
        $diferencias = [];

        $agregar = function (string $campo, string $quien, string $situacion, int $legajo, ?string $nombre, ?string $sco, ?string $mitiv, ?int $mitivId) use (&$diferencias, $revisiones): void {
            $clave = "$quien:$campo";
            $revision = $revisiones->get($clave);
            $vigente = $revision !== null && $revision->valor_sco === $sco && $revision->valor_mitiv === $mitiv;
            $diferencias[] = new Diferencia($clave, $campo, $situacion, $legajo, (string) $nombre, $sco, $mitiv, $mitivId, $vigente ? $revision : null);
        };

        foreach ($legajos as $l) {
            $activo = $l->estado === 'activo';
            $e = $l->mitiv_empleado_id === null ? null : $empleados->get($l->mitiv_empleado_id);
            $quien = "{$l->situacion}-{$l->legajo}-{$l->estado}";

            if ($e === null) {
                if ($activo) {
                    $agregar('sin_vinculo', $quien, $l->situacion, $l->legajo, $l->nombre, $l->documento === null ? 'Sin documento' : "DNI {$l->documento}", null, null);
                }

                continue;
            }

            // Un pasivo que volvió a entrar figura también como activo: vale el activo.
            if ($activo !== self::activoEnMitiv($e) && ($activo || ! $activosEnSco->has($e->id))) {
                $agregar('estado', $quien, $l->situacion, $l->legajo, $l->nombre, $activo ? 'Activo' : 'Pasivo', $activo ? 'Pasivo' : 'Activo', $e->id);
            }

            foreach ($activo ? $this->campos($l, $e, $categorias) : [] as $campo => [$sco, $mitiv]) {
                $agregar($campo, $quien, $l->situacion, $l->legajo, $l->nombre, $sco, $mitiv, $e->id);
            }
        }

        $enSco = $legajos->whereNotNull('mitiv_empleado_id')->pluck('mitiv_empleado_id')->flip();
        foreach ($empleados as $e) {
            if (self::activoEnMitiv($e) && ! $enSco->has($e->id)) {
                $agregar('solo_mitiv', "mitiv-{$e->id}", '', (int) $e->legajo, $e->getNombreCompletoAttribute(), null, trim((string) $e->numero_documento) === '' ? 'Sin documento' : "DNI {$e->numero_documento}", $e->id);
            }
        }

        $orden = array_flip(array_keys(self::CAMPOS));

        return collect($diferencias)->sortBy([
            fn (Diferencia $a, Diferencia $b) => $orden[$a->campo] <=> $orden[$b->campo],
            fn (Diferencia $a, Diferencia $b) => $a->nombre <=> $b->nombre,
            fn (Diferencia $a, Diferencia $b) => $a->clave <=> $b->clave,
        ])->values();
    }

    /**
     * @param  Collection<int, Diferencia>|null  $diferencias  las de todas(), si ya se calcularon
     * @return array<string, array{pendientes: int, revisadas: int}>
     */
    public function resumen(?Collection $diferencias = null): array
    {
        $resumen = array_fill_keys(array_keys(self::CAMPOS), ['pendientes' => 0, 'revisadas' => 0]);
        foreach ($diferencias ?? $this->todas() as $d) {
            $resumen[$d->campo][$d->revision === null ? 'pendientes' : 'revisadas']++;
        }

        return $resumen;
    }

    /**
     * Guarda que alguien miró la diferencia con los valores de hoy.
     *
     * @param  string|null  $huella  Diferencia::huella() de lo que vio la persona
     *
     * @throws ModelNotFoundException si ya no hay diferencia o los valores no son los que vio
     */
    public function revisar(string $clave, User $user, ?string $nota, ?string $huella = null): void
    {
        $diferencia = $this->todas()->firstWhere('clave', $clave);
        if ($diferencia === null || ($huella !== null && $huella !== $diferencia->huella())) {
            throw (new ModelNotFoundException)->setModel(PersonalRevision::class, $clave);
        }

        PersonalRevision::updateOrCreate(['clave' => $clave], [
            'campo' => $diferencia->campo,
            'valor_sco' => $diferencia->valorSco,
            'valor_mitiv' => $diferencia->valorMitiv,
            'nota' => ValorSco::texto($nota),
            'user_id' => $user->id,
        ]);
    }

    public function deshacer(string $clave): void
    {
        PersonalRevision::where('clave', $clave)->first()?->delete();
    }

    /**
     * Datos personales distintos. Si el SCO no tiene el dato no hay nada que revisar.
     *
     * @param  Collection<int, string>  $categorias  id de mitiv => número
     * @return array<string, array{?string, ?string}> campo => [SCO, mitiv]
     */
    private function campos(PersonalEmpleado $l, Empleado $e, Collection $categorias): array
    {
        $comparar = [
            'ingreso' => [$l->fecha_ingreso?->format('d/m/Y'), $e->fecha_ingreso?->format('d/m/Y'), null],
            'nombre' => [$l->nombre, $e->getNombreCompletoAttribute(), self::soloLetrasYNumeros(...)],
            'cuil' => [$l->cuil, $e->cuil, self::numero(...)],
            'nacimiento' => [$l->fecha_nacimiento?->format('d/m/Y'), $e->fecha_nacimiento?->format('d/m/Y'), null],
            'domicilio' => [$l->domicilio, $e->domicilio, self::soloLetrasYNumeros(...)],
        ];
        if ($l->categoria) {
            // En mitiv la categoría 0 es "no tiene". Que falte la interina de un lado también es una diferencia.
            $enMitiv = fn (?int $id): ?string => ((string) $categorias->get($id)) ?: null;
            $comparar['categoria'] = [(string) $l->categoria, $enMitiv($e->categoria_titular_id), null];
            $comparar['categoria_interina'] = [(string) $l->categoria_interina ?: 'Sin interina', $enMitiv($e->categoria_interina_id) ?? 'Sin interina', null];
        }

        $distintos = [];
        foreach ($comparar as $campo => [$sco, $mitiv, $normalizar]) {
            $a = $normalizar ? $normalizar($sco) : (string) $sco;
            $b = $normalizar ? $normalizar($mitiv) : (string) $mitiv;
            if ($a !== '' && $a !== $b) {
                $distintos[$campo] = [$sco, ValorSco::texto($mitiv)];
            }
        }

        return $distintos;
    }

    private static function activoEnMitiv(Empleado $e): bool
    {
        return $e->habilitado && ! $e->espasivo;
    }

    private static function soloLetrasYNumeros(?string $texto): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii(str_replace(['º', '°', 'ª'], '', (string) $texto))));
    }

    private static function numero(?string $texto): string
    {
        return ltrim((string) ValorSco::digitos($texto), '0');
    }
}
