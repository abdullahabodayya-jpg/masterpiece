<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

final class MarketplaceResetPassword extends ResetPassword
{
    protected function resetUrl($notifiable)
    {
        return rtrim(config('auth.frontend_url'), '/').'/reset-password#'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
