<?php

namespace App\Services\Marketplace;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;

final class MarketplaceAccess
{
    public function actor(User $user, ?UserRole $role = null): User
    {
        abort_unless(
            ! $user->trashed() && $user->status === AccountStatus::Active
                && in_array($user->role, [UserRole::Creator, UserRole::Editor], true)
                && ($role === null || $user->role === $role),
            403,
        );

        return $user;
    }

    public function people(Builder $users, ?User $viewer, UserRole $role): Builder
    {
        $users->where('users.status', AccountStatus::Active->value)->where('users.role', $role->value);

        return $this->unblocked($users, $viewer);
    }

    public function profileOwner(User $user): User
    {
        abort_unless(! $user->trashed()
            && in_array($user->role, [UserRole::Creator, UserRole::Editor], true)
            && in_array($user->status, [AccountStatus::Active, AccountStatus::PendingVerification], true), 403);

        return $user;
    }

    public function unblocked(Builder $users, ?User $viewer): Builder
    {
        if ($viewer) {
            $users->whereNotExists(function (Query $blocks) use ($viewer) {
                $blocks->selectRaw('1')->from('user_blocks')->whereNull('deleted_at')
                    ->where(function (Query $pair) use ($viewer) {
                        $pair->where(fn (Query $side) => $side->where('blocker_id', $viewer->id)->whereColumn('blockee_id', 'users.id'))
                            ->orWhere(fn (Query $side) => $side->where('blockee_id', $viewer->id)->whereColumn('blocker_id', 'users.id'));
                    });
            });
        }

        return $users;
    }

    public function latestDecision(Query $requests): Query
    {
        return $requests->from('editor_verification_requests')
            ->whereNotNull('decided_at')
            ->whereIn('status', [VerificationStatus::Approved->value, VerificationStatus::Rejected->value, VerificationStatus::NeedsChanges->value])
            ->orderByDesc('decided_at')->orderByDesc('id');
    }

    public function recordedApproval(Builder $users, ?string $specialty = null, bool $listing = false): Builder
    {
        return $users->whereExists(function (Query $approval) use ($specialty, $listing) {
            $approval->selectRaw('1')->from('editor_verification_requests as approval')
                ->join('content_types as verified_specialty', 'verified_specialty.id', '=', 'approval.specialty_id')
                ->join('verification_criteria as approved_criteria', 'approved_criteria.id', '=', 'approval.criteria_id')
                ->whereColumn('approved_criteria.specialty_id', 'approval.specialty_id')
                ->whereColumn('approval.editor_id', 'users.id')
                ->whereNotNull('approval.criteria_id')->whereNotNull('approval.decided_at')
                ->where('approval.status', VerificationStatus::Approved->value)
                ->whereNull('approval.revoked_at')->whereNull('verified_specialty.deleted_at')
                ->where(fn (Query $expiry) => $expiry->whereNull('approval.valid_until')->orWhere('approval.valid_until', '>', now()));
            if (! app()->environment('local', 'testing')) {
                $approval->where('approved_criteria.synthetic', false);
            }
            if ($listing) {
                $approval->whereColumn('approval.specialty_id', 'editor_services.content_type_id');
            } elseif ($specialty !== null) {
                $approval->where('approval.specialty_id', $specialty);
            }
        });
    }

    public function eligibleEditors(Builder $users, ?User $viewer, ?string $specialty = null): Builder
    {
        return $this->recordedApproval($this->people($users, $viewer, UserRole::Editor), $specialty, $specialty === null)
            ->whereExists(function (Query $profile) use ($specialty) {
                $profile->selectRaw('1')->from('user_content_types')
                    ->whereColumn('user_content_types.user_id', 'users.id')->whereNull('user_content_types.deleted_at');
                if ($specialty === null) {
                    $profile->whereColumn('user_content_types.content_type_id', 'editor_services.content_type_id');
                } else {
                    $profile->where('user_content_types.content_type_id', $specialty);
                }
            });
    }

    public function requireEditor(User $editor, string $specialty, ?User $counterpart = null): void
    {
        if ($counterpart) {
            abort_unless($this->unblocked($editor->newQuery(), $counterpart)->whereKey($editor->id)->exists(), 404);
        }
        abort_unless($this->eligibleEditors($editor->newQuery(), null, $specialty)->whereKey($editor->id)->exists(), 403);
    }

    public function lockAccounts(User $actor, array $ids, Closure $work): mixed
    {
        return $actor->getConnection()->transaction(function () use ($actor, $ids, $work) {
            $ids = array_unique([$actor->id, ...$ids]);
            sort($ids, SORT_STRING);
            $locked = [];
            foreach ($ids as $id) {
                $locked[$id] = $actor->newQuery()->lockForUpdate()->findOrFail($id);
            }

            return $work($locked[$actor->id], $locked);
        }, 3);
    }

    public function write(User $actor, UserRole $role, Closure $work): mixed
    {
        return $this->lockAccounts($actor, [], fn (User $current) => $work($this->actor($current, $role)));
    }
}
