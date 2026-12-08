<?php

namespace App\Notifications;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;
use LogicException;

/** Sent when the owner adds a staff member: a link to choose their own password. */
class StaffInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $invitedBy) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Created when the mail is built, so a queued invite does not carry a token.
        $token = Password::broker()->createToken($notifiable);
        $panel = Filament::getPanel('admin') ?? throw new LogicException('The admin panel is not registered.');
        $url = $panel->getResetPasswordUrl($token, $notifiable);
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('You have been added to '.config('app.name'))
            ->greeting("Hi {$notifiable->name},")
            ->line("{$this->invitedBy} added you to the ".config('app.name')." admin as {$notifiable->roleLabel()}.")
            ->action('Choose your password', $url)
            ->line("The link works for {$minutes} minutes. After that, use “Forgot password” on the sign-in page.")
            ->line('You will set up two-step sign-in the first time you log in.');
    }
}
