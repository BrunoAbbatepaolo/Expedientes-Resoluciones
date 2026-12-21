<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra las copias de vista previa (disco privado, carpeta temp) que llevan más de N horas sin usarse:
 * borradores abandonados, pestañas cerradas o sesiones vencidas. Al guardar la resolución se usan los
 * adjuntos subidos, no estas copias, así que borrarlas no afecta a nada pendiente de guardar.
 */
class LimpiarPdfsTemporales extends Command
{
    protected $signature = 'resoluciones:limpiar-temporales {--horas=2 : Horas sin uso antes de borrar}';

    protected $description = 'Borra los PDFs temporales de vista previa sin uso';

    public function handle(): int
    {
        $disco = Storage::disk('local');
        $limite = now()->subHours(max(1, (int) $this->option('horas')))->getTimestamp();

        $viejos = array_filter(
            $disco->files('temp'),
            fn (string $ruta) => $disco->lastModified($ruta) < $limite
        );

        $disco->delete($viejos);
        $this->info(count($viejos).' PDF(s) temporal(es) borrado(s).');

        return self::SUCCESS;
    }
}
