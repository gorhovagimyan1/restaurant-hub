<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * "Confirm your email" message. The button opens a signed API URL that marks
 * the address as verified and then redirects into the SPA, so it works even
 * when the link is opened on another device than the one that signed up.
 */
class VerifyEmailNotification extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.verification.expire', 60 * 24);

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $notifiable->uuid,
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return (new MailMessage)
            ->subject(__('Confirm your email address'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->first_name]))
            ->line(__('Please confirm your email address to start using your account.'))
            ->action(__('Confirm email'), $url)
            ->line(__('This link will expire in :count hours.', ['count' => intdiv($minutes, 60)]))
            ->line(__('If you did not create an account, no further action is required.'));
    }
}
