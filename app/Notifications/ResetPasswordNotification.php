<?php

namespace App\Notifications;

use App\Services\SiteConfigService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $token,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $brandName = (string) app(SiteConfigService::class)->get('brand_name', config('app.name', 'Keluh Kesah'));
        $email = method_exists($notifiable, 'getEmailForPasswordReset')
            ? $notifiable->getEmailForPasswordReset()
            : ($notifiable->email ?? '');

        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $email,
        ], false));

        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject("Reset Kata Sandi — {$brandName}")
            ->greeting("Halo {$notifiable->name},")
            ->line("Kami menerima permintaan untuk mengatur ulang kata sandi akun {$brandName} Anda.")
            ->action('Atur Ulang Kata Sandi', $resetUrl)
            ->line("Tautan reset kata sandi ini hanya berlaku selama {$expireMinutes} menit.")
            ->line('Jika Anda tidak merasa meminta reset kata sandi, abaikan email ini — akun Anda tetap aman.')
            ->salutation("Salam hangat,\nTim {$brandName}");
    }
}
