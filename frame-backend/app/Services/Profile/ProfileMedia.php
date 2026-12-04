<?php

namespace App\Services\Profile;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ProfileMedia
{
    private const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'video/mp4' => 'mp4', 'video/webm' => 'webm',
    ];

    public function store(UploadedFile $file, string $scope): string
    {
        $extension = self::TYPES[$file->getMimeType()] ?? null;
        abort_unless($extension !== null && ($scope === 'portfolio' || ! in_array($extension, ['mp4', 'webm'], true)), 422);
        if (in_array($extension, ['jpg', 'png', 'webp'], true)) {
            $dimensions = @getimagesize($file->getPathname());
            abort_unless($dimensions && $dimensions[0] <= 6000 && $dimensions[1] <= 6000, 422,
                'Choose a valid image no larger than 6000 by 6000 pixels.');
        }
        $folder = 'profile-media/'.$scope;
        $name = Str::uuid().'.'.$extension;
        $key = Storage::disk('local')->putFileAs($folder, $file, $name, ['visibility' => 'private']);
        abort_unless($key === "$folder/$name", 503, 'The media could not be stored.');

        return $key;
    }

    public static function hasKey(?string $key, string $scope): bool
    {
        $extensions = $scope === 'portfolio' ? 'jpg|png|webp|mp4|webm' : 'jpg|png|webp';
        return $key !== null && preg_match('#^profile-media/'.preg_quote($scope, '#').'/[a-f0-9-]{36}\.('.$extensions.')$#D', $key) === 1;
    }

    public function remove(?string $key, string $scope): void
    {
        if (self::hasKey($key, $scope)) {
            Storage::disk('local')->delete($key);
        }
    }

    public function response(?string $key, string $scope): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless(self::hasKey($key, $scope) && $disk->exists($key), 404);

        return response()->file($disk->path($key), [
            'Content-Type' => array_search(pathinfo($key, PATHINFO_EXTENSION), self::TYPES, true),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
