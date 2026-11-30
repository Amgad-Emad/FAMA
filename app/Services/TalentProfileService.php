<?php

namespace App\Services;

use App\Http\Requests\Talent\UpdateAvatarRequest;
use App\Models\Review;
use App\Models\Talent;
use App\States\Review\Approved;
use App\States\Review\Rejected;
use App\States\TalentProfile\Live;
use App\States\TalentProfile\Unpublished;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrates talent profile management (talent-spec workflows #10, #16–#20):
 * core identity fields, the pricing rate, publish/unpublish, and reviews
 * moderation. State changes go through the relevant state machine; every
 * multi-write op is transactional + fail-logged.
 */
class TalentProfileService extends Service
{
    // ----- Core identity -----------------------------------------------------

    /**
     * Update core identity fields (name, headline, bio, worldview, slug, location).
     * The booking method/value pair is no longer editable here (removed from
     * the V1 editor); existing column data is preserved untouched.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateCore(Talent $talent, array $data): Talent
    {
        // Name and city are Go Live steps: capture readiness BEFORE the write so
        // a save that empties one takes the profile out of Live (ADR-AC).
        $wasReady = $this->completion()->canGoLive($talent);

        $talent = $this->runInTransaction(function () use ($talent, $data): Talent {
            $talent->fill(Arr::only($data, [
                'display_name', 'headline', 'bio', 'worldview', 'slug',
                'base_city', 'base_country',
            ]));
            $talent->save();

            return $talent;
        }, ['talent_id' => $talent->id]);

        $this->completion()->syncAfterWrite($talent, $wasReady);

        return $talent;
    }

    /**
     * Set (or clear) the indicative pricing rate (ADR-N). The three fields are
     * all-or-nothing: a blank amount clears the whole rate; otherwise the currency
     * is normalised to upper-case ISO. Validation lives in UpdatePricingRateRequest.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePricingRate(Talent $talent, array $data): Talent
    {
        return $this->runInTransaction(function () use ($talent, $data): Talent {
            $amount = $data['rate_amount'] ?? null;

            if ($amount === null || $amount === '') {
                $talent->fill(['rate_unit' => null, 'rate_amount' => null, 'rate_currency' => null]);
            } else {
                $talent->fill([
                    'rate_unit' => $data['rate_unit'],
                    'rate_amount' => $amount,
                    'rate_currency' => strtoupper($data['rate_currency']),
                ]);
            }

            $talent->save();

            return $talent;
        }, ['talent_id' => $talent->id]);
    }

    // ----- Avatar (profile image) --------------------------------------------

    /**
     * Replace the talent's profile image. The `avatar` collection is single-file,
     * so uploading a new one clears the previous automatically (media channel).
     */
    public function updateAvatar(Talent $talent, UploadedFile $file): Talent
    {
        return $this->runInTransaction(function () use ($talent, $file): Talent {
            $talent->addMedia($file)->toMediaCollection('avatar');
            $talent->refresh();
            $this->completion()->notifyIfComplete($talent);

            return $talent;
        }, ['talent_id' => $talent->id], channel: 'media');
    }

    /**
     * Copy a Google profile picture into the talent's `avatar` collection —
     * ONLY when they have no photo yet. The file goes through the same rules
     * as a manual upload (UpdateAvatarRequest) and the same updateAvatar()
     * pipeline (medialibrary disk, thumb conversion, completion check); the
     * Google URL itself is never stored or hotlinked.
     *
     * Best effort by design: no URL, a host other than Google's avatar host
     * over https, a slow or failed download, or a file that fails validation
     * just returns false (logged to the media channel) — sign-in must never
     * fail because of the photo.
     *
     * @return bool whether a photo was saved
     */
    public function importGoogleAvatar(Talent $talent, ?string $url): bool
    {
        if (blank($url) || $talent->getFirstMedia('avatar') !== null) {
            return false;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https'
            || ! ($host === 'googleusercontent.com' || str_ends_with($host, '.googleusercontent.com'))) {
            return false;
        }

        $path = null;

        try {
            // Google serves ~96px by default; ask for the size the thumb uses.
            $url = preg_replace('/=s\d+-c$/', '=s400-c', $url);
            $limit = 5 * 1024 * 1024; // the manual-upload cap (UpdateAvatarRequest max:5120)
            $response = Http::timeout(5)->connectTimeout(3)->withoutRedirecting()
                ->withOptions(['stream' => true])->get($url);

            if (! $response->successful()) {
                return false;
            }

            // Refuse early on a declared size, then read at most limit + 1 bytes
            // so an undeclared or lying length can't fill memory.
            $declared = $response->header('Content-Length');
            if ($declared !== '' && (int) $declared > $limit) {
                return false;
            }

            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            while (! $stream->eof() && strlen($body) <= $limit) {
                $body .= $stream->read(min(8192, $limit + 1 - strlen($body)));
            }

            if ($body === '' || strlen($body) > $limit) {
                return false;
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: '';
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
            if ($extension === null) {
                return false;
            }

            $path = tempnam(sys_get_temp_dir(), 'gavatar');
            file_put_contents($path, $body);
            $file = new UploadedFile($path, 'google-avatar.'.$extension, $mime, null, true);

            if (Validator::make(['avatar' => $file], (new UpdateAvatarRequest)->rules())->fails()) {
                return false;
            }

            $this->updateAvatar($talent, $file);

            return true;
        } catch (Throwable $e) {
            Log::channel('media')->warning('Google avatar import skipped: '.$e->getMessage(), [
                'talent_id' => $talent->id,
                'exception' => $e,
            ]);

            return false;
        } finally {
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Set or change the talent's password (Form Request has already checked
     * the current password when one exists). The remember token is rotated so
     * every "remember me" cookie on other devices stops working; the caller
     * re-issues the current device's cookie. google_id is untouched, so Google
     * sign-in keeps working.
     */
    public function updatePassword(Talent $talent, string $password): Talent
    {
        return $this->runInTransaction(function () use ($talent, $password): Talent {
            $talent->password = $password; // hashed by the model cast
            $talent->setRememberToken(Str::random(60));
            $talent->save();

            return $talent;
        }, ['talent_id' => $talent->id]);
    }

    /**
     * Remove the talent's profile image (clears the `avatar` collection).
     */
    public function removeAvatar(Talent $talent): Talent
    {
        return $this->runInTransaction(function () use ($talent): Talent {
            $talent->clearMediaCollection('avatar');

            return $talent->refresh();
        }, ['talent_id' => $talent->id], channel: 'media');
    }

    /**
     * The NOW strip (ADR-Z): the two time-sensitive toggles.
     *
     * `availability_changed_at` is stamped ONLY when `is_available` actually
     * flips. That is the whole point of the field — the public profile shows
     * when availability was last confirmed, and re-saving an unchanged toggle
     * must not refresh that date into a lie. Travel is not time-sensitive in the
     * same way and carries no stamp.
     *
     * `is_available` is INFORMATION, never a gate: ADR-L removed availability
     * gating from enquiries and that still stands.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateNow(Talent $talent, array $data): Talent
    {
        return $this->runInTransaction(function () use ($talent, $data): Talent {
            if (array_key_exists('will_travel', $data)) {
                $talent->will_travel = (bool) $data['will_travel'];
            }

            if (array_key_exists('is_available', $data)) {
                // Assign FIRST, then ask Eloquent whether it actually changed.
                // Comparing against `$talent->is_available` by hand is wrong on a
                // model whose attribute was never hydrated (a fresh insert relying
                // on the column default, a `select()`ed subset): the unset
                // attribute reads as null, `(bool) null` is false, and flipping to
                // "not available" would compare false !== false and silently save
                // nothing. isDirty() consults the ORIGINAL attributes and treats a
                // newly-known value as a change, which is what we want.
                $talent->is_available = (bool) $data['is_available'];

                if ($talent->isDirty('is_available')) {
                    $talent->availability_changed_at = now();
                }
            }

            $talent->save();

            return $talent;
        }, ['talent_id' => $talent->id]);
    }

    /**
     * Replace the talent's social handles with the given ordered list (ADR-Z).
     *
     * A whole-list replace rather than per-row CRUD: the editor renders a short
     * reorderable list and saves it as one, and (talent_id, platform) is unique,
     * so an incremental write would have to reconcile against that constraint
     * on every keystroke.
     *
     * @param  list<array<string, mixed>>  $handles
     */
    public function updateSocialHandles(Talent $talent, array $handles): Talent
    {
        return $this->runInTransaction(function () use ($talent, $handles): Talent {
            $talent->socialHandles()->delete();

            foreach (array_values($handles) as $position => $handle) {
                $talent->socialHandles()->create([
                    'platform' => $handle['platform'],
                    'handle' => $handle['handle'],
                    'url' => $handle['url'],
                    'position' => $position,
                ]);
            }

            return $talent->load('socialHandles');
        }, ['talent_id' => $talent->id, 'count' => count($handles)]);
    }

    /**
     * Go Live (Private → Live; guarded by ToLive) — the talent's own call
     * (ADR-AQ: Draft → Private → Live). Saving the Go Live steps only makes a
     * profile Private; this is the one step that makes its link work. A Draft
     * whose steps are all saved (grandfathered data) may go Live directly.
     * Already Live → no-op. The pre-check gives the talent a clear message; the
     * ToLive guard (display name) is the hard backstop.
     */
    public function publish(Talent $talent): Talent
    {
        if (! $this->completion()->canGoLive($talent)) {
            throw new \InvalidArgumentException(
                __('Finish the Go Live steps first: a display name, a skill with a speciality, and your city.')
            );
        }

        if ($talent->status instanceof Live) {
            return $talent;
        }

        // ADR-AS: a verified email is needed to GO Live. Checked after the
        // already-Live return, so a profile that was Live before the rule is
        // never pulled down or blocked.
        if (! $talent->hasVerifiedEmail()) {
            throw new \InvalidArgumentException(
                __('Verify your email to go Live. Use the link we emailed you, or send a new one.')
            );
        }

        $talent = $this->runInTransaction(function () use ($talent): Talent {
            $talent->status->transitionTo(Live::class);

            return $talent->refresh();
        }, ['talent_id' => $talent->id]);

        $this->completion()->notifyIfComplete($talent);

        return $talent;
    }

    /**
     * Persist where the universal/profile-level section sits among the skill
     * sections (talents.meta['universal_position']). 0 = above the skill tabs
     * (the ADR-R default); any higher index renders the universal blocks BELOW
     * the tab region on the public profile.
     */
    public function updateUniversalPosition(Talent $talent, int $position): Talent
    {
        return $this->runInTransaction(function () use ($talent, $position): Talent {
            $talent->meta = array_merge($talent->meta ?? [], ['universal_position' => $position]);
            $talent->save();

            return $talent;
        }, ['talent_id' => $talent->id]);
    }

    /**
     * Make the profile Private (Live → Unpublished) — the talent's own call,
     * reversible with {@see publish()}. Already Private → no-op. A Draft can't
     * be "made private": it isn't public yet, and Private means its Go Live
     * steps are done (ADR-AQ), so that is refused with a clear message.
     */
    public function unpublish(Talent $talent): Talent
    {
        if ($talent->status instanceof Unpublished) {
            return $talent;
        }

        if (! $talent->status instanceof Live) {
            throw new \InvalidArgumentException(__('Only a Live profile can be made private.'));
        }

        return $this->runInTransaction(function () use ($talent): Talent {
            $talent->status->transitionTo(Unpublished::class);

            return $talent->refresh();
        }, ['talent_id' => $talent->id]);
    }

    // ----- Reviews moderation ------------------------------------------------

    /**
     * Approve a pending review (Pending → Approved).
     */
    public function approveReview(Review $review): Review
    {
        return $this->transitionIfPossible($review, 'status', Approved::class, ['review_id' => $review->id]);
    }

    /**
     * Reject/hide a review (Pending/Approved → Rejected).
     */
    public function rejectReview(Review $review): Review
    {
        return $this->transitionIfPossible($review, 'status', Rejected::class, ['review_id' => $review->id]);
    }

    // ----- Internal ----------------------------------------------------------

    /**
     * Transition a model's state field to $target when allowed (else no-op), in a
     * transaction with fail-logging. Returns the fresh model.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  TModel  $model
     * @param  class-string  $target
     * @param  array<string, mixed>  $context
     * @return TModel
     */
    private function transitionIfPossible($model, string $field, string $target, array $context)
    {
        return $this->runInTransaction(function () use ($model, $field, $target) {
            if ($model->{$field}->canTransitionTo($target)) {
                $model->{$field}->transitionTo($target);
            }

            return $model->refresh();
        }, $context);
    }

    /** The profile path (Go Live / Stand out) — syncs Live and sends the "you're Live" e-mail once. */
    private function completion(): ProfileCompletionService
    {
        return app(ProfileCompletionService::class);
    }
}
