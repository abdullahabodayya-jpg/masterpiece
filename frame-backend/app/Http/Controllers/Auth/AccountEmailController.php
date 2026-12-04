<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

final class AccountEmailController
{
    public function recover(Request $request): Response
    {
        $credentials = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $credentials['email'] = strtolower($credentials['email']);
        $this->requireMailTransport();
        Password::sendResetLink($credentials + ['role' => ['creator', 'editor']], fn (User $user, string $token) =>
            $user->notify(new \App\Notifications\MarketplaceResetPassword($token)));

        return response()->noContent();
    }

    public function reset(Request $request): Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $status = Password::reset($credentials + ['role' => ['creator', 'editor']], function (User $user, string $password) {
            $user->forceFill(['password_hash' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or expired. Request a new link.']);
        }

        return response()->noContent();
    }

    public function resend(Request $request): Response
    {
        $user = $this->marketplaceUser($request);
        if (! $user->hasVerifiedEmail() || $user->status === AccountStatus::PendingVerification) {
            $this->requireMailTransport();
            $user->notify(new \App\Notifications\MarketplaceVerifyEmail);
        }

        return response()->noContent();
    }

    public function confirm(Request $request, string $id, string $hash, MarketplaceAccess $access): Response
    {
        $actor = $this->marketplaceUser($request);
        abort_unless($id === (string) $actor->getKey(), 403);

        $verified = $access->lockAccounts($actor, [$id], function (User $actor, array $locked) use ($id, $hash) {
            $user = $locked[$id] ?? null;
            abort_unless($user && ! $user->trashed()
                && in_array($user->role, [UserRole::Creator, UserRole::Editor], true)
                && in_array($user->status, [AccountStatus::Active, AccountStatus::PendingVerification], true)
                && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

            $newlyVerified = ! $user->hasVerifiedEmail();
            if ($newlyVerified) {
                $user->email_verified_at = now();
            }
            if ($user->status === AccountStatus::PendingVerification) {
                $user->status = AccountStatus::Active;
            }
            if ($user->isDirty()) {
                $user->save();
            }

            return $newlyVerified ? $user : null;
        });

        if ($verified) {
            event(new Verified($verified));
        }

        return response()->noContent();
    }

    private function marketplaceUser(Request $request): User
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Creator, UserRole::Editor], true), 403);

        return $user;
    }

    private function requireMailTransport(): void
    {
        $mailer = config('mail.default');
        $transport = config("mail.mailers.$mailer.transport");
        abort_if(! $transport || in_array($transport, ['log', 'array'], true), 503, 'Account email delivery is unavailable.');
    }
}
