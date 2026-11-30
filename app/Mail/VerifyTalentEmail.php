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
 * "Verify your email" for a talent (ADR-AS). The signed link points at the
 * TALENT verification route (not Breeze's admin one). Sent in the locale the
 * talent was using when it was queued (TalentEmailVerificationService sets it).
 */
class VerifyTalentEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $name  the talent's display name (or email when blank)
     * @param  string  $url  the signed talent verification URL
     * @param  int  $expiresInHours  how long the link works, for the copy
     */
    public function __construct(public string $name, public string $url, public int $expiresInHours)
    {
        $this->afterCommit();
    }

    /**
     * From the no-reply system sender (Reply-To support).
     */
    public function envelope(): Envelope
    {
        return MailSender::envelope(__('Verify your email for Fama'), 'system');
    }

    /**
     * The branded shell (emails/verify-email).
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.verify-email',
            with: ['name' => $this->name, 'url' => $this->url, 'hours' => $this->expiresInHours],
        );
    }

    /**
     * The queued send gave up (all tries failed) — log it to `auth` so a
     * talent who "never got the email" can be traced. The URL is not logged.
     */
    public function failed(Throwable $e): void
    {
        Log::channel('auth')->error('Verification email failed to send: '.$e->getMessage(), [
            'to' => collect($this->to)->pluck('address')->all(),
            'exception' => $e,
        ]);
    }
}
