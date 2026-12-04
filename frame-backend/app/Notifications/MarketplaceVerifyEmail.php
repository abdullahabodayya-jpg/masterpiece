<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\URL;

final class MarketplaceVerifyEmail extends VerifyEmail
{
    protected function verificationUrl($notifiable)
    {
        $path = URL::temporarySignedRoute('marketplace.email.confirm', now()->addMinutes(60), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);

        return rtrim(config('auth.frontend_url'), '/').'/confirm-email#'.$path;
    }
}
