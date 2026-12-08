<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use App\Models\PublicationsType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class GacetaPublicController extends Controller
{
    /**
     * Catálogo de tipos de publicación (chips de filtro).
     *
     * GET /api/v1/public/tipos
     */
    public function tipos(): JsonResponse
    {
        $tipos = PublicationsType::whereNull('deleted_at')
            ->orderBy('title')
            ->get(['id', 'title', 'slug', 'icon']);

        return response()->json([
            'data' => $tipos->map(fn ($t) => [
                'id' => $t->slug,
                'slug' => $t->slug,
                'nombre' => $t->title,
                'icono' => $t->icon,
            ]),
        ]);
    }

    protected function mapTipoSlug(string $tipoSlug): string
    {
        return match ($tipoSlug) {
            'leyes' => 'ley',
            'decretos' => 'decreto-dptal',
            'decretos-departamentales' => 'decreto-dptal',
            'decretos-de-gobernacion' => 'decreto-gob',
            'resolucion' => 'resolucion',
            'resoluciones-de-gobernacion' => 'resolucion',
            'resoluciones-administrativas-de-gobernacion' => 'resolucion',
            'designacion' => 'resolucion',
            'convenios-intergubernativo-e-institucionales' => 'convenio',
            default => $tipoSlug,
        };
    }

    /**
     * Listado de normas/publicaciones con filtros.
     *
     * GET /api/v1/public/normas
     * Query params:
     * - tipo: slug del tipo (ej: "leyes")
     * - gestion: año de publish_date (ej: "2026")
     * - busqueda: texto para buscar en title/tags/description
     * - limite: cantidad máxima (default 20, max 100)
     * - pagina: número de página (default 1)
     */
    public function index(Request $request): JsonResponse
    {
        $query = Publication::with('type')
            ->whereNull('deleted_at')
            ->orderBy('publish_date', 'desc')
            ->orderBy('id', 'desc');

        // Filtro por tipo (slug real o mapeado)
        if ($request->filled('tipo')) {
            $tipoParam = (string) $request->tipo;
            $slugsCandidatos = match ($tipoParam) {
                'ley' => ['ley', 'leyes'],
                'decreto-dptal' => ['decreto-dptal', 'decretos', 'decretos-departamentales'],
                'decreto-gob' => ['decreto-gob', 'decretos-de-gobernacion'],
                'resolucion' => ['resolucion', 'resoluciones-de-gobernacion', 'resoluciones-administrativas-de-gobernacion', 'designacion'],
                'convenio' => ['convenio', 'convenios-intergubernativo-e-institucionales'],
                default => [$tipoParam],
            };
            $query->whereHas('type', fn ($q) => $q->whereIn('slug', $slugsCandidatos));
        }

        // Filtro por año (gestión)
        if ($request->filled('gestion')) {
            $query->whereYear('publish_date', $request->gestion);
        }

        // Búsqueda de texto
        if ($request->filled('busqueda')) {
            $busqueda = $request->busqueda;
            $query->where(function ($q) use ($busqueda) {
                $q->where('title', 'like', "%{$busqueda}%")
                    ->orWhere('tags', 'like', "%{$busqueda}%")
                    ->orWhere('description', 'like', "%{$busqueda}%");
            });
        }

        // Paginación con límite
        $limite = min(intval($request->get('limite', 20)), 100);
        $pagina = max(intval($request->get('pagina', 1)), 1);

        $total = $query->count();
        $normas = $query
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        return response()->json([
            'data' => $normas->map(fn ($n) => $this->normaToArray($n)),
            'meta' => [
                'total' => $total,
                'pagina' => $pagina,
                'limite' => $limite,
                'total_paginas' => (int) ceil($total / $limite),
            ],
        ]);
    }

    /**
     * Detalle de una norma por ID.
     *
     * GET /api/v1/public/normas/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $norma = Publication::with('type')
            ->whereNull('deleted_at')
            ->findOrFail($id);

        return response()->json([
            'data' => $this->normaToArray($norma),
        ]);
    }

    /**
     * Convierte un modelo Publication al array JSON que espera Flutter.
     */
    protected function normaToArray(Publication $norma): array
    {
        // Resolver número: si está lleno usarlo, si no extraer del title
        $numero = $norma->numero;
        if (empty($numero) && !empty($norma->title)) {
            // Regex flexible para N°, Nº, N°, etc.
            if (preg_match('/N[\x{B0}\x{BA}\x{BA}\x{BA}o°]\s*(\d+)/u', $norma->title, $matches)) {
                $numero = $matches[1];
            }
        }

        // Tipo slug para Flutter (mapeo de backend a frontend)
        $tipoSlug = $norma->type->slug ?? '';
        $tipoMapped = match ($tipoSlug) {
            'leyes' => 'ley',
            'decretos' => 'decreto-dptal',
            'decretos-departamentales' => 'decreto-dptal',
            'decretos-de-gobernacion' => 'decreto-gob',
            'resolucion' => 'resolucion',
            'resoluciones-de-gobernacion' => 'resolucion',
            'resoluciones-administrativas-de-gobernacion' => 'resolucion',
            'designacion' => 'resolucion',
            'convenios-intergubernativo-e-institucionales' => 'convenio',
            default => $tipoSlug,
        };

        // Resolver URL del archivo desde JSON
        $urlPdf = null;
        if (!empty($norma->file) && $norma->file !== '[]') {
            $fileData = json_decode($norma->file, true);
            if (is_array($fileData) && !empty($fileData[0]['download_link'])) {
                $urlPdf = $fileData[0]['download_link'];
            }
        }

        return [
            'id' => (string) $norma->id,
            'tipo' => $tipoMapped,
            'numero' => $numero ?? '',
            'titulo' => $norma->title ?? '',
            'fecha' => $norma->publish_date?->format('Y-m-d') ?? '',
            'estado' => 'Vigente', // Por ahora todas son vigentes
            'resumen' => $norma->description ?? '',
            'url_pdf' => $urlPdf,
            // Campos extra útiles
            'tags' => $norma->tags,
            'enact_date' => $norma->enact_date?->format('Y-m-d'),
            'tipo_nombre' => $norma->type->title ?? '',
        ];
    }
}
