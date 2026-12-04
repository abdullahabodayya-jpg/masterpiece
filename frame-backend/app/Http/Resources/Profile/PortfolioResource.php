<?php

namespace App\Http\Resources\Profile;

use App\Services\Profile\ProfileMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PortfolioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $url = $this->external_url;
        $safeUrl = $url && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
        $key = $this->storage_key;
        $uploaded = ProfileMedia::hasKey($key, 'portfolio');

        return [
            'id' => $this->id,
            'editor_id' => $this->editor_id,
            'content_type_id' => $this->content_type_id,
            'title' => $this->title,
            'description' => $this->description,
            'external_url' => $safeUrl ? $url : null,
            'media_url' => $uploaded ? route('portfolio.media', [
                'editorId' => $this->editor_id, 'portfolioId' => $this->id, 'v' => substr(hash('sha256', $key), 0, 12),
            ], absolute: false) : null,
            'media_kind' => $uploaded ? (preg_match('/\.(mp4|webm)$/D', $key) ? 'video' : 'image') : null,
            'file_name' => $uploaded ? $this->file_name : null,
            'is_public' => $this->isPublic(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
