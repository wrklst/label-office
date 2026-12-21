<?php

namespace App\Notifications;

use App\Models\Label;
use App\Models\ReleaseIntake;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the payee that the label asks for something of a release again,
 * and why: the same words as for a deliverable of an agreement.
 */
class ReleaseIntakeItemReturned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReleaseIntake $intake, public readonly string $title, public readonly string $note) {}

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
        return Label::answeredAt((new MailMessage)
            ->subject(__('Please deliver again: :title', ['title' => LabelInvitation::plain($this->title)]))
            ->line(__('The label asks you to deliver this again:'))
            ->line(LabelInvitation::plain($this->title))
            ->line(__('Their note: :note', ['note' => LabelInvitation::plain($this->note)]))
            ->action(__('Open the release'), route('my-releases.show', $this->intake->id)), $this->intake->label_id);
    }
}
