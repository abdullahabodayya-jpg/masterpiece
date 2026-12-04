<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Enums\UserRole;
use App\Http\Requests\Marketplace\CatalogRequest;
use App\Http\Requests\Profile\PortfolioRequest;
use App\Http\Resources\Profile\PortfolioResource;
use App\Models\PortfolioProject;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Profile\ProfileMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class PortfolioController
{
    public function __construct(private readonly MarketplaceAccess $access, private readonly ProfileMedia $files) {}

    public function index(CatalogRequest $request, string $editorId): JsonResponse
    {
        $viewer = $request->user('sanctum');
        $this->access->people(User::query(), $viewer, UserRole::Editor)->findOrFail($editorId);

        return $request->page($this->visible($viewer)->where('editor_id', $editorId), PortfolioResource::class);
    }

    public function show(Request $request, string $editorId, string $portfolioId): PortfolioResource
    {
        return new PortfolioResource($this->visible($request->user('sanctum'))->where('editor_id', $editorId)->findOrFail($portfolioId));
    }

    public function mine(CatalogRequest $request): JsonResponse
    {
        $actor = $this->access->actor($request->user('sanctum'), UserRole::Editor);

        return $request->page($actor->portfolioProjects(), PortfolioResource::class);
    }

    public function media(Request $request, string $editorId, string $portfolioId): BinaryFileResponse
    {
        $viewer = $request->user('sanctum');
        $items = $viewer?->id === $editorId
            ? $this->access->actor($viewer, UserRole::Editor)->portfolioProjects()
            : $this->visible($viewer)->where('editor_id', $editorId);
        $item = $items->whereIn('sample_type', ['uploaded', 'uploaded_private'])->findOrFail($portfolioId);

        return $this->files->response($item->storage_key, 'portfolio');
    }

    public function store(PortfolioRequest $request): JsonResponse
    {
        $item = $this->save($request);

        return PortfolioResource::make($item)->response()->setStatusCode(201);
    }

    public function update(PortfolioRequest $request, string $portfolioId): PortfolioResource
    {
        return new PortfolioResource($this->save($request, $portfolioId));
    }

    public function destroy(Request $request, string $portfolioId): Response
    {
        $key = $this->access->write($request->user('sanctum'), UserRole::Editor, function (User $editor) use ($portfolioId) {
            $item = $editor->portfolioProjects()->findOrFail($portfolioId);
            $item->delete();
            return $item->storage_key;
        });
        $this->files->remove($key, 'portfolio');

        return response()->noContent();
    }

    private function save(PortfolioRequest $request, ?string $id = null): PortfolioProject
    {
        $actor = $this->access->actor($request->user('sanctum'), UserRole::Editor);
        if ($id !== null) {
            $actor->portfolioProjects()->findOrFail($id);
        }
        $data = $request->validated();
        $file = $request->file('file');
        $key = $file ? $this->files->store($file, 'portfolio') : null;
        try {
            [$item, $retired] = $this->access->write($actor, UserRole::Editor, function (User $editor) use ($data, $id, $key, $file) {
                $item = $id === null ? $editor->portfolioProjects()->make() : $editor->portfolioProjects()->findOrFail($id);
                $public = array_key_exists('is_public', $data) ? (bool) $data['is_public'] : ($id ? $item->isPublic() : $key === null);
                $previous = $item->storage_key;
                $item->forceFill(Arr::only($data, ['title', 'description', 'content_type_id']));
                if ($key !== null) {
                    $item->forceFill([
                        'storage_key' => $key, 'external_url' => null,
                        'file_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, ''),
                    ]);
                } elseif (isset($data['external_url'])) {
                    $item->forceFill(['storage_key' => null, 'file_name' => null, 'external_url' => $data['external_url']]);
                }
                if ($key !== null || isset($data['external_url']) || array_key_exists('is_public', $data)) {
                    $kind = ProfileMedia::hasKey($item->storage_key, 'portfolio') ? 'uploaded' : ($item->external_url ? 'external' : null);
                    abort_unless($kind !== null, 422, 'Add a media file or external link before publishing.');
                    $item->sample_type = $public ? $kind : $kind.'_private';
                }
                $item->save();

                return [$item, $previous !== $item->storage_key ? $previous : null];
            });
        } catch (Throwable $failure) {
            $this->files->remove($key, 'portfolio');
            throw $failure;
        }
        $this->files->remove($retired, 'portfolio');

        return $item;
    }

    private function visible(?User $viewer): Builder
    {
        return PortfolioProject::query()->where(function (Builder $items) {
            $items->where(fn (Builder $links) => $links->where('sample_type', 'external')->whereNotNull('external_url'))
                ->orWhere(fn (Builder $media) => $media->where('sample_type', 'uploaded')->where('storage_key', 'like', 'profile-media/portfolio/%'));
        })
            ->whereHas('editor', fn (Builder $users) => $this->access->people($users, $viewer, UserRole::Editor));
    }
}
