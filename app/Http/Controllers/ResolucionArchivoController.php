<?php

namespace App\Http\Controllers;

use App\Models\Resolucion;
use App\Models\ResolucionArchivo;
use App\Traits\AuthorizesOficina;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sirve los PDFs de resoluciones desde el disco privado, previa autorización.
 * Los archivos tienen DNI y datos personales: no deben quedar en el disco público.
 */
class ResolucionArchivoController extends Controller
{
    use AuthorizesOficina;

    /**
     * Vista previa de un PDF recién subido (todavía sin resolución guardada).
     * Solo accede a los archivos de la sesión del propio usuario, de la pestaña indicada por $token.
     */
    public function temporal(string $token, int $index): Response
    {
        $this->autorizarPermiso('resolucion_editar');

        // Cada pestaña de "Crear resolución" tiene su propia lista (ver CrearResolucion::$adjuntosToken).
        $ruta = session('archivos_pdf_resolucion', [])[$token][$index] ?? null;
        $ruta = is_string($ruta) ? $ruta : null;

        // Abrir la vista previa cuenta como uso: la limpieza programada borra los que pasan 2 h sin usarse.
        if (filled($ruta) && Storage::disk('local')->exists($ruta)) {
            touch(Storage::disk('local')->path($ruta));
        }

        return $this->servir($ruta, 'vista-previa.pdf');
    }

    public function archivo(ResolucionArchivo $archivo): Response
    {
        $this->autorizarResolucion(Resolucion::findOrFail($archivo->resolucion_id), 'resolucion_ver');

        return $this->servir($archivo->ruta, $archivo->nombre_original);
    }

    /**
     * PDF cargado desde "Editar" (columna resoluciones.pdf).
     */
    public function pdf(Resolucion $resolucion): Response
    {
        $this->autorizarResolucion($resolucion, 'resolucion_ver');

        return $this->servir($resolucion->pdf, 'resolucion.pdf');
    }

    private function servir(?string $ruta, string $nombre): Response
    {
        abort_if(blank($ruta), 404);

        // Los archivos anteriores a este cambio quedaron en el disco público.
        foreach (['local', 'public'] as $disco) {
            if (Storage::disk($disco)->exists($ruta)) {
                return Storage::disk($disco)->response($ruta, $nombre, [
                    'Content-Disposition' => 'inline; filename="'.addslashes($nombre).'"',
                ]);
            }
        }

        abort(404, 'Archivo no encontrado');
    }
}
