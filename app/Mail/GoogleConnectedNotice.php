<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Google sign-in was connected to your Fama account" (ADR-AS). Sent the FIRST
 * time Google is linked to an existing talent that has a password, so the
 * person who set that password hears about it and can reset it. The password
 * itself is never touched; the button opens the Forgot-password page.
 */
class GoogleConnectedNotice extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $name  the talent's display name (or email when blank)
     * @param  string  $resetUrl  the Forgot-password page
     */
    public function __construct(public string $name, public string $resetUrl)
    {
        $this->afterCommit();
    }

    /**
     * From the no-reply system sender (Reply-To support).
     */
    public function envelope(): Envelope
    {
        return MailSender::envelope(__('Google sign-in was connected to your Fama account'), 'system');
    }

    /**
     * The branded shell (emails/google-connected).
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.google-connected',
            with: ['name' => $this->name, 'resetUrl' => $this->resetUrl],
        );
    }

    /**
     * The queued send gave up (all tries failed) — log it to `auth`.
     */
    public function failed(Throwable $e): void
    {
        Log::channel('auth')->error('Google-connected notice failed to send: '.$e->getMessage(), [
            'to' => collect($this->to)->pluck('address')->all(),
            'exception' => $e,
        ]);
    }
}
