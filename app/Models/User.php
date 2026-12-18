<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $connection = 'mysql_admin';

    protected $table = 'users';

    protected $fillable = [
        'nombre',
        'apellido',
        'legajo',
        'email',
        'password',
        'profile_photo_path',
        'require_password_change',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'require_password_change' => 'boolean',
        ];
    }

    // --- Permisos ---
    public function permisos()
    {
        return $this->hasMany(Permiso::class, 'user_id');
    }

    /**
     * Permisos del usuario cargados una sola vez por request: el menú y las vistas
     * llaman a permiso() decenas de veces (antes era una consulta por llamada).
     *
     * @var Collection<int, Permiso>|null
     */
    private ?Collection $permisosEnMemoria = null;

    /** @return Collection<int, Permiso> */
    private function permisosCargados(): Collection
    {
        return $this->permisosEnMemoria ??= $this->permisos()->get(['id', 'user_id', 'nombre', 'oficina_id'])->toBase();
    }

    /** Descarta los permisos en memoria (después de modificarlos en el mismo request). */
    public function olvidarPermisos(): void
    {
        $this->permisosEnMemoria = null;
    }

    /**
     * ¿Tiene el permiso en la oficina desde la que actúa? Una fila con oficina_id = null vale en todas sus oficinas;
     * una con oficina_id solo cuando actúa desde esa oficina (multi-oficina: ver oficinaAsignadaId()).
     */
    public function permiso(string $permiso): bool
    {
        $oficina = $this->oficinaAsignadaId();

        return $this->permisosCargados()->contains(fn ($p) => $p->nombre === $permiso
            && ($p->oficina_id === null || (int) $p->oficina_id === $oficina));
    }

    /** Informes "Ingresos a oficina" y CSV: ver expedientes y además el permiso de listados. */
    public function puedeVerListados(): bool
    {
        return $this->permiso('expediente_ver') && $this->permiso('exportar_listados');
    }

    /** Planilla de pases emitidos (ver e imprimir): alcanza con ver expedientes (el CSV exige además exportar_listados). */
    public function puedeImprimirPases(): bool
    {
        return $this->permiso('expediente_ver');
    }

    /**
     * Devuelve la oficina asignada desde el permiso 'oficina_asignada'.
     */
    private Oficina|false|null $oficinaEnMemoria = null;

    /** Oficina asignada (una consulta por request; la usan el menú y el panel). */
    public function oficinaAsignada(): ?Oficina
    {
        if ($this->oficinaEnMemoria === null) {
            $id = $this->oficinaAsignadaId();
            $this->oficinaEnMemoria = ($id ? Oficina::find($id) : null) ?? false;
        }

        return $this->oficinaEnMemoria ?: null;
    }

    /** Clave de sesión con la oficina elegida en el selector (solo del usuario logueado). */
    public const SESION_OFICINA = 'oficina_activa';

    /**
     * Oficinas a las que pertenece (filas 'oficina_asignada'), la principal primero (la más vieja).
     *
     * @return list<int>
     */
    public function oficinasIds(): array
    {
        return $this->permisosCargados()->where('nombre', 'oficina_asignada')->sortBy('id')
            ->pluck('oficina_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Oficina desde la que actúa: la elegida en el selector de la sesión si sigue perteneciendo a ella; si no (u otro
     * usuario, no el logueado), la principal. Todo lo que depende de "mi oficina" pasa por acá.
     */
    public function oficinaAsignadaId(): ?int
    {
        $oficinas = $this->oficinasIds();
        if ($oficinas === []) {
            return null;
        }

        if (count($oficinas) > 1 && auth()->id() === $this->id && app()->bound('session')) {
            $elegida = (int) session(self::SESION_OFICINA);
            if (in_array($elegida, $oficinas, true)) {
                return $elegida;
            }
        }

        return $oficinas[0];
    }

    /** Oficina desde la que actúa (se conserva el parámetro por compatibilidad: ya no cambia el resultado). */
    public function oficinaIdPara(string $permisoNombre = 'expediente_ver'): ?int
    {
        return $this->oficinaAsignadaId();
    }

    /** Resoluciones enviadas a mi oficina, todavía sin aceptar ni rechazar (bandeja de resoluciones). */
    public function resolucionesEntrantesCount(): int
    {
        $oficinaId = $this->permiso('resolucion_ver') ? $this->oficinaIdPara('resolucion_ver') : null;

        return $oficinaId ? ResolucionPase::query()->entrantesDe($oficinaId)->count() : 0;
    }

    /** Resoluciones que mi oficina envió y le rechazaron (Bandeja → Rechazadas), hasta que las reenvíe. */
    public function resolucionesRechazadasCount(): int
    {
        return $this->resolucionesPorAtender()['rechazadas'];
    }

    /**
     * Entrantes y rechazadas de la bandeja de mi oficina en una sola consulta (el menú lo pide en cada pantalla).
     *
     * @return array{entrantes: int, rechazadas: int}
     */
    public function resolucionesPorAtender(): array
    {
        $oficinaId = $this->permiso('resolucion_ver') ? $this->oficinaIdPara('resolucion_ver') : null;
        if (! $oficinaId) {
            return ['entrantes' => 0, 'rechazadas' => 0];
        }

        $fila = ResolucionPase::query()->getQuery()->newQuery()
            ->selectSub(ResolucionPase::query()->entrantesDe($oficinaId)->selectRaw('count(*)'), 'entrantes')
            ->selectSub(ResolucionPase::query()->rechazadasDe($oficinaId)->selectRaw('count(*)'), 'rechazadas')
            ->first();

        return ['entrantes' => (int) ($fila->entrantes ?? 0), 'rechazadas' => (int) ($fila->rechazadas ?? 0)];
    }

    /**
     * Pases pendientes de aceptar en la bandeja de "Entrantes" de mi oficina.
     */
    public function pasesPendientesCount(): int
    {
        $oficinaId = $this->oficinaAsignadaId();

        if (! $oficinaId) {
            return 0;
        }

        return Pase::where('oficina_destino_id', $oficinaId)
            ->where('estado', 'pendiente')
            ->count();
    }

    public function initials(): string
    {
        $iniNombre = $this->nombre ? mb_substr($this->nombre, 0, 1) : '';
        $iniApellido = $this->apellido ? mb_substr($this->apellido, 0, 1) : '';

        return strtoupper($iniNombre.$iniApellido);
    }

    public function getNameAttribute(): string
    {
        return trim(($this->nombre ?? '').' '.($this->apellido ?? ''));
    }
}
