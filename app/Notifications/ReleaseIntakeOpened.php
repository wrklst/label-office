<?php

namespace App\Notifications;

use App\Models\Label;
use App\Models\ReleaseIntake;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a payee that a label asks them for what a release needs.
 */
class ReleaseIntakeOpened extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReleaseIntake $intake, public readonly string $labelName, public readonly string $releaseName) {}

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
        // Names and the note are quoted as plain words: the mail is written in Markdown.
        $mail = (new MailMessage)
            ->subject(__(':label asks you for what :release needs', ['label' => LabelInvitation::plain($this->labelName), 'release' => LabelInvitation::plain($this->releaseName)]))
            ->line(__(':label asks you for the tracklist, the details, the files and whatever else the release needs before the agreement is drafted.', ['label' => LabelInvitation::plain($this->labelName)]));

        if (($note = trim((string) $this->intake->note)) !== '') {
            $mail->line(__('Their note: :note', ['note' => LabelInvitation::plain($note)]));
        }

        return Label::answeredAt($mail->action(__('Open the release'), route('my-releases.show', $this->intake->id)), $this->intake->label_id);
    }
}
