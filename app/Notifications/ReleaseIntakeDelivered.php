<?php

namespace App\Notifications;

use App\Models\ReleaseIntake;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the admins of a label that a payee delivered everything an
 * intake asked for, so it waits for them to look at.
 */
class ReleaseIntakeDelivered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReleaseIntake $intake, public readonly string $payeeName, public readonly string $releaseName) {}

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
        return (new MailMessage)
            ->subject(__(':payee delivered everything for :release', ['payee' => LabelInvitation::plain($this->payeeName), 'release' => LabelInvitation::plain($this->releaseName)]))
            ->line(__(':payee delivered everything you asked for. Accept each item or hand it back with a note.', ['payee' => LabelInvitation::plain($this->payeeName)]))
            ->action(__('Open the intake'), route('releases.show', ['release' => $this->intake->release_id, 'tab' => 'intake']));
    }
}
