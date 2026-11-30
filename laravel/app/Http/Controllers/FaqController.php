<?php

namespace App\Http\Controllers;

use App\Models\PreguntaFrecuente;
use App\Services\Bitacora;
use App\Support\TextoBusqueda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CU7: consulta pública de la base de conocimiento y su gestión por el personal del DEDTE.
 * Solo las preguntas activas son públicas y alimentan al chatbot.
 */
class FaqController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'buscar' => ['nullable', 'string', 'max:200'],
            'categoria_id' => ['nullable', 'integer'],
            'perfil_id' => ['nullable', 'integer'],
        ]);

        $faqs = PreguntaFrecuente::activas()
            ->with(['categoria:id,nombre', 'perfil:id,nombre'])
            ->when($f['perfil_id'] ?? $request->user()?->perfil_id, fn ($q, $p) => $q->paraPerfil($p))
            ->when($f['categoria_id'] ?? null, fn ($q, $c) => $q->where('categoria_id', $c))
            ->when($f['buscar'] ?? null, fn ($q, $b) => $q->buscarTexto($b), fn ($q) => $q->orderBy('pregunta'))
            ->paginate(20)
            ->withQueryString();

        return response()->json($faqs->through(fn ($faq) => $this->formato($faq)));
    }

    public function show(PreguntaFrecuente $faq): JsonResponse
    {
        abort_unless($faq->activo, 404);

        return response()->json(['data' => $this->formato($faq->load(['categoria:id,nombre', 'perfil:id,nombre']))]);
    }

    // ---------- Gestión (faq.gestionar)

    public function administrar(Request $request): JsonResponse
    {
        $f = $request->validate(['buscar' => ['nullable', 'string', 'max:200'], 'activo' => ['nullable', 'boolean']]);

        $faqs = PreguntaFrecuente::with(['categoria:id,nombre', 'perfil:id,nombre', 'autor:id,name'])
            ->withCount('usosChatbot as usos')
            ->when($f['buscar'] ?? null, fn ($q, $b) => $q->where(fn ($q) => $q
                ->whereRaw('lower(pregunta) LIKE ?', [TextoBusqueda::like($b)])
                ->orWhereRaw('lower(respuesta) LIKE ?', [TextoBusqueda::like($b)])))
            ->when(isset($f['activo']), fn ($q) => $q->where('activo', $request->boolean('activo')))
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();

        return response()->json($faqs->through(fn ($faq) => [
            ...$this->formato($faq), 'activo' => $faq->activo, 'autor' => $faq->autor->name, 'usos' => $faq->usos,
        ]));
    }

    public function guardar(Request $request, ?PreguntaFrecuente $faq = null): JsonResponse
    {
        $datos = $request->validate([
            'pregunta' => ['required', 'string', 'min:10', 'max:500'],
            'respuesta' => ['required', 'string', 'min:10', 'max:10000'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
            'perfil_id' => ['nullable', 'integer', Rule::exists('perfiles', 'id')],
            'activo' => ['required', 'boolean'],
        ]);

        $nueva = $faq === null;
        $faq ??= new PreguntaFrecuente(['autor_id' => $request->user()->id]);
        $faq->fill($datos)->save();
        Bitacora::registrar($nueva ? 'faq_creada' : 'faq_actualizada', 'exito', $request->user(), recurso: 'faq/'.$faq->id);

        return response()->json(['data' => $this->formato($faq->load(['categoria:id,nombre', 'perfil:id,nombre'])) + ['activo' => $faq->activo]], $nueva ? 201 : 200);
    }

    private function formato(PreguntaFrecuente $faq): array
    {
        return [
            'id' => $faq->id,
            'pregunta' => $faq->pregunta,
            'respuesta' => $faq->respuesta,
            'categoria' => $faq->categoria?->only(['id', 'nombre']),
            'perfil' => $faq->perfil?->only(['id', 'nombre']),
            'updated_at' => $faq->updated_at?->toIso8601String(),
        ];
    }
}
