<?php

namespace App\Support;

use App\Models\Talent;

/**
 * The talent's pinned status notices — things that need doing, shown at the top
 * of the notifications (bell popover + /notifications/all) and counted on the
 * badge. They replaced the dark bars under the nav (owner, 2026-11-30). Unlike
 * stored notifications they can't be marked read: each one disappears by itself
 * once its state is resolved (profile goes Live, email verified).
 */
class TalentNotices
{
    /**
     * The notices for a talent, most important first.
     *
     * Each: key, icon (an fx- sprite id), title, body, and either an `href`
     * action or `resend` = true (the verify-email Resend, done over Ajax).
     *
     * @return list<array{key: string, icon: string, title: string, body: string, action: string, href?: string, resend?: bool}>
     */
    public static function for(?Talent $talent): array
    {
        if (! $talent) {
            return [];
        }

        $out = [];

        if (! $talent->is_published) {
            // ADR-AQ: Draft = steps to finish; Private = ready, one press to Go Live.
            $draft = ! in_array($talent->status->getValue(), ['unpublished', 'suspended', 'archived'], true);
            $out[] = [
                'key' => 'profile',
                'icon' => 'fx-i-lock',
                'title' => $draft ? __('Your profile is a Draft.') : __('Your profile is Private.'),
                'body' => $draft
                    ? __('Only you can see it. Finish the Go Live steps, then go Live to share your link.')
                    : __('Only you can see it. Go Live to share your link.'),
                'action' => $draft ? __('Complete your profile') : __('Go Live'),
                'href' => route('talent.profile.edit').'#gate',
            ];
        }

        if (! $talent->hasVerifiedEmail()) {
            // ADR-AS: needed before the talent can Go Live.
            $out[] = [
                'key' => 'verify',
                'icon' => 'fx-i-at',
                'title' => __('Please verify your email'),
                'body' => __('We sent a link to :email. You need it to go Live.', ['email' => $talent->email]),
                'action' => __('Resend email'),
                'resend' => true,
            ];
        }

        return $out;
    }
}
