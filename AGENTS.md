# Expedientes Repo (SiRex)

Laravel 13 + Livewire 4 + Volt 1.7 + Alpine, Tailwind CSS v4. PHP 8.3+.
Spanish locale (`es`). App branded "SiRex" in the sidebar.

## Commands

```bash
composer dev                     # server + queue + vite (Ctrl+C to stop)
vendor/bin/pest                  # run all tests (SQLite in-memory)
vendor/bin/pest --filter=<name>  # run tests matching name
vendor/bin/pint                  # format code
vendor/bin/phpstan analyse       # static analysis (Larastan)
npm run build                    # build production assets
php artisan migrate              # run migrations
```

Local demo (PHP only in WSL): `scripts/demo-wsl.sh` (see `docs/entorno-demo-wsl.md`).

## Setup

1. `composer install`
2. `npm install`
3. `cp .env.example .env && php artisan key:generate`
4. `npm run dev`

## Architecture

- **Auth**: Volt login/password screens; custom permissions via `Permiso` + `User::permiso()`, catalog in `App\Support\CatalogoPermisos` (permission modal in Usuarios).
- **DB connections**: `mysql` (default: `resoluciones`, `resolucion_archivos`, `resolucion_pases`, `audits`), `mysql_admin` (`users`, `permisos`, `oficinas`, `expedientes`, `pases`), `mysql_legui` (`Area`), `pgsql_mitiv` (old system "mitiv": real expedientes, pases, RRHH — **read-only**).
- **Resoluciones**: Blade prototypes in `resources/views/prototipos/{Tipo}` + `x-resolucion.*` components; type registry `App\Services\Resoluciones\Tipos`; autocomplete from PDF/Word (`AnalizadorResolucion`); printable A4 view (`window.print()`, no dompdf); fixed document in `documento_html`; pases between offices (`CircuitoPases`, `Bandeja`) and numbering (`Numeracion`). See `docs/plan-resoluciones-plantilla-inline.md`, `docs/plan-pases-resoluciones-expedientes.md`, `docs/entrada-salida.md`.
- **Custom audit**: `App\Traits\Auditable` (Expediente, Pase, Resolucion, ResolucionPase…) → `audits` table.
- **SoftDeletes** on Expediente and Resolucion.
- **Sanitizing**: `mews/purifier` for HTML edited by hand ("Personalizado").
- **Feature flags**: `config/sirex.php` (`SIREX_PASES_INTERNOS`, `SIREX_PASES_RESOLUCIONES`, RRHH, relojes, `SIREX_PERSONAL_MODO`).
- **Volt** mounts `resources/views/livewire/` and `resources/views/pages/` (`app/Providers/VoltServiceProvider.php`).
- **Helpers** (autoloaded in `composer.json`): `formatearFecha()`, `formatearFechaLarga()`, `formatearMoneda()`, `num2letras()` in `app/Helpers/fecha.php`.

## Gotchas

- `composer dev` runs 3 processes (serve + queue + vite) — stop with `Ctrl+C`.
- Tests use **SQLite in-memory** via `phpunit.xml`; each connection is a separate in-memory DB, so no cross-connection joins.
- mitivdb is read-only: never write there (except the relojes connection, off by default).
- Personal (haberes): `personal_*` tables (`mysql_admin`) come from the SCO via `php artisan personal:importar` (never in mode `carga`). SCO wins for legajos/novedades/familiares; mitiv wins for attendance and leave. Always look people up by situación + legajo. See `docs/spec-personal-sco.md`.
- CI: `.github/workflows/lint.yml` and `tests.yml`.

## Test notes

- Feature tests auto-use `RefreshDatabase` (configured in `tests/Pest.php`)
- All tests run against ephemeral SQLite — external DB connections not available in tests

## Vault de Obsidian (segundo cerebro)

Conocimiento de largo plazo del proyecto (no el estado táctico, que va en `HANDOFF.md`). Al cerrar una sesión con
decisiones de diseño, bugs complejos resueltos o reglas de negocio nuevas, se agrega una sección `## YYYY-MM-DD`
en la nota que corresponda, con tags del `Indice.md`:

- Vault: `C:\Users\Bruno\Documents\Proyectos\`
- Índice y tags: `C:\Users\Bruno\Documents\Proyectos\Indice.md`
- Resumen: `C:\Users\Bruno\Documents\Proyectos\Exp-Res\Exp-Res - Resumen.md`
- Decisiones: `C:\Users\Bruno\Documents\Proyectos\Exp-Res\Exp-Res - Decisiones.md`
- Bugs resueltos: `C:\Users\Bruno\Documents\Proyectos\Exp-Res\Exp-Res - Bugs resueltos.md`
- Arquitectura: `C:\Users\Bruno\Documents\Proyectos\Exp-Res\Exp-Res - Arquitectura.md`
