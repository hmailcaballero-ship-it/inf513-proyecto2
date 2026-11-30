<?php

namespace App\Http\Controllers;

use App\Models\Adjunto;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdjuntoController extends Controller
{
    public function descargar(Request $request, Adjunto $adjunto): StreamedResponse
    {
        $usuario = $request->user();
        $ticket = $adjunto->ticket;
        $nota = $adjunto->mensaje?->visibilidad === 'interna';

        if (! $ticket->puedeVer($usuario) || ($nota && ! $ticket->esPersonal($usuario))) {
            throw new AccessDeniedHttpException;
        }
        // Storage::disk() declara el contrato Filesystem; el disco local es un FilesystemAdapter (con download()).
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('local');
        if (! $disco->exists($adjunto->ruta)) {
            throw new NotFoundHttpException;
        }

        return $disco->download($adjunto->ruta, $adjunto->nombre_archivo, [
            'Content-Type' => $adjunto->tipo,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
