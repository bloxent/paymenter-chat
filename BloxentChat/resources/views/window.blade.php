@php
    use Paymenter\Extensions\Others\BloxentChat\Door;
    use Paymenter\Extensions\Others\BloxentChat\Offer;
    $me = $lines->where('who', 'guest')->last();
    $staff = $talk?->state === 'open' ? $talk->staff : null;
    $over = $talk?->state === 'closed';
@endphp
<div x-data="{
        stamp: null, wrote: 0,
        init() { this.t = setInterval(() => this.tick(), 2500); this.$nextTick(() => { const l = this.$refs.log; if (! l) return; this.eye = new MutationObserver(() => this.end()); this.eye.observe(l, { childList: true, subtree: true }); this.end(true); setTimeout(() => this.end(true), 350) }); this.$watch('open', on => on && setTimeout(() => this.end(true), 60)) },
        destroy() { clearInterval(this.t); this.eye?.disconnect() },
        end(now) { const l = this.$refs.log; if (l && (now || l.scrollHeight - l.scrollTop - l.clientHeight < 260)) l.scrollTop = l.scrollHeight },
        tick() {
            if (! this.open || ! this.has || document.hidden) return;
            fetch('{{ route('bxchat.now', [], false) }}?at=' + encodeURIComponent(location.pathname) + (Date.now() - this.wrote < 3000 ? '&types=1' : ''), { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(d => {
                if (! d) return; const other = this.stamp !== null && this.stamp !== d.stamp; this.stamp = d.stamp; if (other || d.new) this.$wire.$refresh();
            }).catch(() => {});
        },
    }">
    <header class="bxc-top">
        <div>
            <h2>{{ $staff ? ($staff->first_name ?: $staff->name) : config('app.name') }}</h2>
            <p @class(['bxc-is', 'is-on' => $here])>{{ $here ? __('bxchat::t.here') : ($usual ?? __('bxchat::t.nobody')) }}</p>
        </div>
        @if ($talk && ! $over) <button type="button" class="bxc-x" wire:click="done">{{ __('bxchat::t.end') }}</button> @endif
        <button type="button" class="bxc-x" aria-label="{{ __('bxchat::t.hide') }}" x-on:click="hide()"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></button>
    </header>

    <div class="bxc-log" x-ref="log" role="log" aria-live="polite" tabindex="0">
        @if (! $talk) <p class="bxc-line">{{ __($answers ? ($here ? 'bxchat::t.hello_pages' : 'bxchat::t.hello_alone') : ($here ? 'bxchat::t.hello' : (auth()->check() ? 'bxchat::t.hello_ticket' : 'bxchat::t.hello_mail'))) }}</p> @endif
        @foreach ($lines as $one)
            @php $files = $one->more['files'] ?? []; @endphp
            @if ($one->who === 'word')
                <p class="bxc-word" wire:key="l{{ $one->id }}">{{ $one->said() }} @if ($one->text === 'ticket' && $talk->ticket_id) <a href="{{ route('tickets.show', $talk->ticket_id) }}" wire:navigate>{{ __('bxchat::t.see_ticket') }}</a> @endif</p>
            @elseif ($one->who === 'pages')
                <div class="bxc-line" wire:key="l{{ $one->id }}">
                    <span class="bxc-who">{{ __('bxchat::t.from_pages') }}</span>
                    @if ($one->text) {{ \Paymenter\Extensions\Others\BloxentAnswers\Answers::html($one->text, $one->more['sources'] ?? []) }} @endif
                    @foreach ($one->more['sources'] ?? [] as $place) <p>@if (! $one->text) {{ \Illuminate\Support\Str::limit($place['text'] ?? '', 220) }}<br> @endif @if ($place['url'] ?? null) <a href="{{ $place['url'] }}" wire:navigate>{{ $place['title'] }}</a> @endif</p> @endforeach
                </div>
            @else
                @if ((string) $one->text !== '' || $files)
                <div @class(['bxc-line', 'is-me' => $one->who === 'guest']) wire:key="l{{ $one->id }}">
                    @if ($one->who === 'team') <span class="bxc-who">{{ $one->user?->first_name ?: __('bxchat::t.team') }}</span> @endif
                    {{ $one->html() }}
                    @foreach ($files as $n => $file) <p><a href="{{ route('bxchat.file', [$one->id, $n]) }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ route('bxchat.file', [$one->id, $n]) }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a></p> @endforeach
                </div>
                @endif
                @if ($one->who === 'team' && ($offer = $one->more['offer'] ?? null) && ($rows = Offer::rows($offer)))
                <div class="bxc-line bxc-offer" wire:key="o{{ $one->id }}">
                    <strong>{{ __('bxchat::t.offer') }}</strong>
                    <dl>@foreach ($rows as $row) <div><dt>{{ $row['many'] > 1 ? $row['many'].' × ' : '' }}{{ $row['product']->name }} <small>{{ $row['plan']->name }}@if ($row['chosen']), {{ $row['chosen'] }} @endif</small></dt><dd>{{ $row['gone'] ? __('product.out_of_stock', ['product' => $row['product']->name]) : $row['price'] }}</dd></div> @endforeach</dl>
                    @if ($offer['coupon'] ?? null) <p class="bxc-soft">{{ __('bxchat::t.offer_coupon', ['code' => $offer['coupon']]) }}</p> @endif
                    <div class="bxc-keys"><div><x-button.primary wire:click="take({{ $one->id }})">{{ __('bxchat::t.offer_take') }}</x-button.primary></div></div>
                </div>
                @endif
            @endif
        @endforeach
        @if ($me && $talk->state === 'open' && $talk->read >= $me->id && $lines->last()->is($me)) <p class="bxc-end">{{ __('bxchat::t.seen') }}</p> @endif
        @if ($types) <p class="bxc-types" role="status" aria-label="{{ __('bxchat::t.types') }}"><i></i><i></i><i></i></p> @endif
        <p class="bxc-types" role="status" aria-label="{{ __('common.loading') }}" wire:loading.flex wire:target="send">@if ($answers && (! $talk || $talk->state === 'asks')) <i></i><i></i><i></i> @endif</p>

        @if ($talk?->state === 'asks' && $lines->last()?->who !== 'guest')
            <div class="bxc-keys"><div><x-button.secondary wire:click="person">{{ __($here ? 'bxchat::t.person' : (auth()->check() ? 'bxchat::t.person_ticket' : 'bxchat::t.person_mail')) }}</x-button.secondary></div>
            @if ($lines->last()?->who === 'pages') <div><x-button.secondary wire:click="done">{{ __('bxchat::t.solved') }}</x-button.secondary></div> @endif</div>
        @elseif ($talk?->state === 'waits')
            <p class="bxc-word">{{ __('bxchat::t.number', ['n' => \Paymenter\Extensions\Others\BloxentChat\Talks::number($talk)]) }}</p>
            <div class="bxc-keys"><div><x-button.secondary wire:click="later">{{ __(auth()->check() ? 'bxchat::t.later_ticket' : 'bxchat::t.later_mail') }}</x-button.secondary></div></div>
        @elseif ($over && ! $talk->is_blocked && ! $talk->ticket_id)
            @if ($talk->helped === null)
                <p class="bxc-word">{{ __('bxchat::t.helped') }}</p><div class="bxc-keys" style="justify-content:center"><div><x-button.secondary wire:click="helped(true)">{{ __('bxchat::t.yes') }}</x-button.secondary></div><div><x-button.secondary wire:click="helped(false)">{{ __('bxchat::t.no') }}</x-button.secondary></div></div>
            @elseif (! $talk->word)
                <form class="bxc-foot" style="border:0;padding:0" wire:submit="tell"><label class="f">{{ __($talk->helped ? 'bxchat::t.word_good' : 'bxchat::t.word_bad') }} <textarea wire:model="word" rows="2" maxlength="500"></textarea></label><div class="bxc-keys"><div><x-button.secondary type="submit">{{ __('bxchat::t.send') }}</x-button.secondary></div></div></form>
            @else
                <p class="bxc-word">{{ __('bxchat::t.thanks') }}</p>
            @endif
        @endif
    </div>

    @if ($talk?->is_blocked)
        <p class="bxc-foot bxc-soft">{{ __('bxchat::t.blocked') }}</p>
    @elseif ($over)
        <div class="bxc-foot"><x-button.primary wire:click="again">{{ __('bxchat::t.again') }}</x-button.primary></div>
    @elseif ($talk?->state === 'left' && ! $talk->user_id && ! $talk->email)
        <form class="bxc-foot" wire:submit="address"><label class="f">{{ __('bxchat::t.email') }} <input type="email" wire:model="email" autocomplete="email" required></label>@error('email') <p class="bxc-bad">{{ $message }}</p> @enderror <x-button.primary type="submit">{{ __('bxchat::t.send') }}</x-button.primary></form>
    @else
        <form class="bxc-foot" wire:submit="send">
            @if (! $talk && ! auth()->check())
                <label class="f">{{ __('bxchat::t.name') }} <input wire:model="name" autocomplete="given-name" maxlength="80" required></label>@error('name') <p class="bxc-bad">{{ $message }}</p> @enderror
                <label class="f">{{ __('bxchat::t.email') }} <input type="email" wire:model="email" autocomplete="email" @required(! $here && ! $answers)></label>@error('email') <p class="bxc-bad">{{ $message }}</p> @enderror
                <p class="bxc-soft">{{ __('bxchat::t.email_why') }} @if (($page = trim((string) (\Paymenter\Extensions\Others\BloxentChat\Talks::$is['privacy'] ?? ''))) && (str_starts_with($page, '/') || str_starts_with($page, 'https://'))) <a href="{{ $page }}" target="_blank" rel="noopener">{{ __('bxchat::t.privacy') }}</a> @endif</p>
            @endif
            @foreach ($files as $n => $file) @if (is_object($file)) <p class="bxc-file"><span>{{ $file->getClientOriginalName() }}</span> <button type="button" class="bxc-x" aria-label="{{ __('bxchat::t.drop') }}" wire:click="dropFile({{ $n }})"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></button></p> @endif @endforeach
            @foreach (['text', 'files', 'files.*'] as $field) @error($field) <p class="bxc-bad">{{ $message }}</p> @enderror @endforeach
            <div class="bxc-row">
                @if ($may) <label class="bxc-x"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11.5l-8.2 8.1a5 5 0 0 1-7.1-7.1l8.5-8.4a3.4 3.4 0 0 1 4.8 4.8l-8.4 8.3a1.7 1.7 0 0 1-2.4-2.4l7.6-7.5" /></svg><input type="file" multiple wire:model="files" aria-label="{{ __('bxchat::t.file') }}" accept=".png,.jpg,.jpeg,.webp,.gif,.pdf,.txt,.log"></label> @endif
                <textarea wire:model="text" rows="1" maxlength="3000" aria-label="{{ __('bxchat::t.message') }}" placeholder="{{ __('bxchat::t.message') }}" x-on:input="wrote = Date.now()" x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing && matchMedia('(hover: hover)').matches) { $event.preventDefault(); $el.form.requestSubmit() }"></textarea>
                <div><x-button.primary type="submit" wire:target="send">{{ __('bxchat::t.send') }}</x-button.primary></div>
            </div>
        </form>
    @endif
</div>
