<?php

namespace App\Http\Controllers;

use App\Models\ConversacionChatbot;
use App\Models\MensajeChatbot;
use App\Services\Ia\AsistenteVirtual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Secuencia 1 (auto-resolución) y 2 (ticket desde el chatbot). El chatbot es público:
 * la conversación se asocia a la sesión del navegador y, si hay sesión iniciada, al usuario.
 */
class ChatbotController extends Controller
{
    private const CLAVE_SESION = 'chatbot_conversacion_id';

    public function __construct(private readonly AsistenteVirtual $asistente) {}

    public function show(Request $request): JsonResponse
    {
        $conversacion = $this->actual($request);

        return response()->json(['data' => $conversacion ? $this->formato($conversacion) : null]);
    }

    public function enviar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'mensaje' => ['required', 'string', 'min:2', 'max:1000'],
            'perfil_id' => ['nullable', 'integer', Rule::exists('perfiles', 'id')->where('activo', true)],
        ]);
        $usuario = $request->user();

        $conversacion = $this->actual($request) ?? $this->iniciar($request, $datos['perfil_id'] ?? $usuario?->perfil_id);
        if ($usuario && ! $conversacion->usuario_id) {
            $conversacion->update(['usuario_id' => $usuario->id]);
        }

        MensajeChatbot::create(['conversacion_id' => $conversacion->id, 'emisor' => 'usuario', 'contenido' => trim($datos['mensaje'])]);
        $respuesta = $this->asistente->responder($conversacion, trim($datos['mensaje']));
        MensajeChatbot::create([
            'conversacion_id' => $conversacion->id, 'emisor' => 'asistente',
            'contenido' => $respuesta['respuesta'], 'faq_id' => $respuesta['faq_id'],
        ]);

        return response()->json([
            'data' => $this->formato($conversacion->refresh()),
            'sugerencias' => $respuesta['sugerencias']->map(fn ($f) => ['id' => $f->id, 'pregunta' => $f->pregunta])->values(),
        ]);
    }

    /** El usuario indica si el asistente resolvió su problema; la conversación se cierra. */
    public function finalizar(Request $request): JsonResponse
    {
        $datos = $request->validate(['resultado' => ['required', Rule::in(['resuelto', 'abandonado'])]]);
        $conversacion = $this->actual($request);

        $conversacion?->update(['resultado' => $datos['resultado'], 'fecha_fin' => now()]);
        $request->session()->forget(self::CLAVE_SESION);

        return response()->json(['message' => $datos['resultado'] === 'resuelto'
            ? '¡Nos alegra haberle ayudado!'
            : 'Conversación finalizada.']);
    }

    /** Requiere sesión iniciada (registro obligatorio para generar tickets). */
    public function borrador(Request $request): JsonResponse
    {
        $conversacion = $this->actual($request);
        if (! $conversacion || $conversacion->mensajes()->where('emisor', 'usuario')->doesntExist()) {
            throw ValidationException::withMessages(['conversacion' => 'Primero describa su problema al asistente.']);
        }

        $borrador = $this->asistente->borradorTicket($conversacion->load('mensajes'));
        $conversacion->update(['usuario_id' => $request->user()->id, 'borrador' => $borrador]);

        return response()->json(['data' => [...$borrador, 'conversacion_id' => $conversacion->id]]);
    }

    private function actual(Request $request): ?ConversacionChatbot
    {
        $id = $request->session()->get(self::CLAVE_SESION);
        $usuario = $request->user();

        return $id ? ConversacionChatbot::whereKey($id)
            ->where('resultado', 'en_curso')
            ->when($usuario, fn ($q) => $q->where(fn ($q) => $q->whereNull('usuario_id')->orWhere('usuario_id', $usuario->id)))
            ->first() : null;
    }

    private function iniciar(Request $request, ?int $perfilId): ConversacionChatbot
    {
        $conversacion = ConversacionChatbot::create([
            'usuario_id' => $request->user()?->id,
            'perfil_id' => $perfilId,
            'sesion_hash' => hash('sha256', Str::random(40)),
            'resultado' => 'en_curso',
            'fecha_inicio' => now(),
        ]);
        $request->session()->put(self::CLAVE_SESION, $conversacion->id);

        return $conversacion;
    }

    private function formato(ConversacionChatbot $conversacion): array
    {
        return [
            'id' => $conversacion->id,
            'resultado' => $conversacion->resultado,
            'mensajes' => $conversacion->mensajes()->with('faq:id,pregunta')->get()->map(fn ($m) => [
                'id' => $m->id,
                'emisor' => $m->emisor,
                'contenido' => $m->contenido,
                'faq' => $m->faq?->only(['id', 'pregunta']),
                'created_at' => $m->created_at->toIso8601String(),
            ]),
        ];
    }
}
