<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\KbArticleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreKbArticleRequest;
use App\Http\Requests\UpdateKbArticleRequest;
use App\Http\Resources\KbArticleResource;
use App\Models\KbArticle;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class KbArticleController extends Controller
{
    /**
     * Listar artigos da Base de Conhecimento com filtros por categoria, status e busca.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $query = KbArticle::query()->with('author');

        if (! $user->isStaff()) {
            $query->where('status', KbArticleStatus::Published->value);
        } elseif ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return KbArticleResource::collection(
            $query->latest()->paginate($perPage)
        );
    }

    /**
     * Criar um novo artigo na Base de Conhecimento (restrito a agentes e administradores).
     */
    public function store(StoreKbArticleRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', KbArticle::class);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $article = KbArticle::query()->create([
            'title' => $validated['title'],
            'content' => $validated['content'],
            'category' => $validated['category'] ?? 'general',
            'status' => $validated['status'] ?? KbArticleStatus::Published,
            'author_id' => $user->id,
        ]);

        $article->load('author');

        return (new KbArticleResource($article))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Exibir um artigo específico da Base de Conhecimento.
     */
    public function show(Request $request, KbArticle $article): KbArticleResource
    {
        Gate::forUser($request->user())->authorize('view', $article);

        $article->load('author');

        return new KbArticleResource($article);
    }

    /**
     * Atualizar um artigo da Base de Conhecimento (restrito a agentes e administradores).
     */
    public function update(UpdateKbArticleRequest $request, KbArticle $article): KbArticleResource
    {
        Gate::forUser($request->user())->authorize('update', $article);

        $article->fill($request->validated())->save();
        $article->load('author');

        return new KbArticleResource($article);
    }

    /**
     * Remover um artigo da Base de Conhecimento (restrito a administradores).
     */
    public function destroy(Request $request, KbArticle $article): JsonResponse
    {
        Gate::forUser($request->user())->authorize('delete', $article);

        $article->delete();

        return response()->json([
            'message' => 'Artigo removido com sucesso.',
        ]);
    }
}
