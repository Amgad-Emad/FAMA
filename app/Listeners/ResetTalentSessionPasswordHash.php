<?php

namespace App\Listeners;

use App\Http\Middleware\EnsureTalentSessionIsCurrent;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;

/**
 * EnsureTalentSessionIsCurrent (whole `web` group, ADR-AS) keeps the signed-in
 * talent's password hash in the session as `password_hash_talent`. Every talent
 * login STORES the current hash right away, so:
 *  - a session that logged in but never opened a talent page is still tied to
 *    the password it logged in with (a later reset signs it out), and
 *  - a new talent login in the same browser replaces the previous account's
 *    hash (switching accounts never signs the new talent straight out).
 * A Google-only talent (no password) has nothing to store — the key is cleared.
 */
class ResetTalentSessionPasswordHash
{
    /**
     * Store (or clear) the hash whenever someone signs in on the talent guard.
     */
    public function handle(Login $event): void
    {
        if ($event->guard !== 'talent' || ! app()->bound('session.store') || ! request()->hasSession()) {
            return;
        }

        $session = request()->session();
        $guard = Auth::guard('talent');
        $password = $event->user->getAuthPassword();

        if (filled($password) && $guard instanceof SessionGuard) {
            $session->put(EnsureTalentSessionIsCurrent::KEY, $guard->hashPasswordForCookie($password));
        } else {
            $session->forget(EnsureTalentSessionIsCurrent::KEY);
        }
    }
}
