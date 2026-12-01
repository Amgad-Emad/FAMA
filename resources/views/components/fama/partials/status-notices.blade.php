{{--
    Pinned status notices (App\Support\TalentNotices) — Draft/Private profile and
    unverified email. Two looks: $look = 'pop' (rows at the top of the bell
    popover, nav-notifs) and 'page' (cards on /notifications/all). They can't be
    marked read; each goes away once resolved. Resend = famaResendVerify (shell.js).
--}}
@php($notices = \App\Support\TalentNotices::for(auth('talent')->user()))
@if ($notices)
    @if (($look ?? 'pop') === 'pop')
        <ul class="fx-nlist fx-npins" aria-label="{{ __('Needs your attention') }}">
            @foreach ($notices as $n)
                <li class="fx-n unread fx-npin" data-notice="{{ $n['key'] }}" @if (! empty($n['resend'])) x-data="famaResendVerify(@js($n['body']))" @endif>
                    <span class="fx-nic" aria-hidden="true"><svg class="fx-icon"><use href="#{{ $n['icon'] }}"/></svg></span>
                    <span class="fx-nb">
                        <b>{{ $n['title'] }}</b>
                        <span @if (! empty($n['resend'])) role="status" aria-live="polite" x-text="note" @endif>{{ $n['body'] }}</span>
                        @if (! empty($n['resend']))
                            <button type="button" class="fx-npact" @click.stop="resend()" :disabled="busy" x-text="busy ? @js(__('Sending…')) : @js($n['action'])">{{ $n['action'] }}</button>
                        @else
                            <a class="fx-npact" href="{{ $n['href'] }}">{{ $n['action'] }}</a>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @else
        <section class="ngrp npins" aria-label="{{ __('Needs your attention') }}">
            <h2>{{ __('Needs your attention') }}</h2>
            <ul>
                @foreach ($notices as $n)
                    <li class="nc unread" data-notice="{{ $n['key'] }}" @if (! empty($n['resend'])) x-data="famaResendVerify(@js($n['body']))" @endif>
                        <span class="ic" aria-hidden="true"><svg class="fx-icon"><use href="#{{ $n['icon'] }}"/></svg></span>
                        <div class="tx">
                            <b>{{ $n['title'] }}</b>
                            <span class="ex" @if (! empty($n['resend'])) role="status" aria-live="polite" x-text="note" @endif>{{ $n['body'] }}</span>
                        </div>
                        @if (! empty($n['resend']))
                            <button type="button" class="act btn btn-2" @click="resend()" :disabled="busy" x-text="busy ? @js(__('Sending…')) : @js($n['action'])">{{ $n['action'] }}</button>
                        @else
                            <a class="act btn" href="{{ $n['href'] }}">{{ $n['action'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endif
