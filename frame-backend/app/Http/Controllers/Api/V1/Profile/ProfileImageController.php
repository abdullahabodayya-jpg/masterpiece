<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Http\Resources\Profile\ProfessionalResource;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Profile\ProfileMedia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ProfileImageController
{
    public function __construct(private MarketplaceAccess $access, private ProfileMedia $media) {}

    public function show(Request $request, string $user, string $kind): BinaryFileResponse
    {
        $viewer = $request->user('sanctum');
        $owners = User::query()->whereIn('role', [UserRole::Creator, UserRole::Editor]);
        if ($viewer?->id !== $user) {
            $this->access->unblocked($owners, $viewer)->where('status', AccountStatus::Active);
        }

        return $this->media->response($owners->findOrFail($user)->{$kind.'_image_key'}, 'images');
    }

    public function store(Request $request, string $kind): ProfessionalResource
    {
        $actor = $this->access->profileOwner($request->user());
        $input = $request->validate(['image' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000']]);
        return $this->replace($actor, $kind, $this->media->store($input['image'], 'images'));
    }

    public function destroy(Request $request, string $kind): ProfessionalResource
    {
        return $this->replace($request->user(), $kind, null);
    }

    private function replace(User $actor, string $kind, ?string $key): ProfessionalResource
    {
        $column = $kind.'_image_key';
        try {
            [$user, $previous] = $this->access->lockAccounts($actor, [], function (User $current) use ($column, $key) {
                $this->access->profileOwner($current);
                $previous = $current->{$column};
                $current->{$column} = $key;
                $current->save();
                return [$current, $previous];
            });
        } catch (Throwable $failure) {
            $this->media->remove($key, 'images');
            throw $failure;
        }
        $this->media->remove($previous, 'images');

        return new ProfessionalResource($user);
    }
}
