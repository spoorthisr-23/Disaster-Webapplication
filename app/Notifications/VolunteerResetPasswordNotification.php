<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class VolunteerResetPasswordNotification extends ResetPassword
{
    /**
     * Build the reset password URL pointing to the web reset page.
     */
    protected function resetUrl(mixed $notifiable): string
    {
        if (static::$createUrlCallback) {
            return call_user_func(static::$createUrlCallback, $notifiable, $this->token);
        }

        return route('volunteer.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], true);
    }

    /**
     * Build the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $expireMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords', 'users') . '.expire', 60);

        return (new MailMessage)
            ->subject('Reset Your Volunteer Password — Disaster Relief')
            ->greeting('Hello ' . ($notifiable->name ?: 'Volunteer') . ',')
            ->line('We received a request to reset the password for your Disaster Relief Volunteer account.')
            ->action('Reset Password', $url)
            ->line("This password reset link is valid for single use and will expire in {$expireMinutes} minutes.")
            ->line('If you did not request a password reset, no action is needed and your existing password remains unchanged.');
    }
}
