@php
    use Paymenter\Extensions\Others\BloxentChat\Door;
    use Paymenter\Extensions\Others\BloxentChat\Models\Talk;
    use Paymenter\Extensions\Others\BloxentChat\Offer;
    $dot = ['waits' => 'b', 'left' => 'w', 'open' => 'g'];
@endphp
<x-filament-panels::page>
@include('bxchat::look')
<div class="bxd" x-data="{ stamp: null, on(e) { const was = this.stamp; this.stamp = e.detail.stamp; if (was !== null && was !== this.stamp) $wire.$refresh() } }" x-init="$watch('$wire.talk', t => { if (window.bxchatBell) { bxchatBell.talk = t || 0; bxchatBell.look() } }); setTimeout(() => { if (window.bxchatBell) bxchatBell.talk = $wire.talk || 0 }, 300); document.addEventListener('livewire:navigating', () => { if (window.bxchatBell) bxchatBell.talk = null }, { once: true })" x-on:bxchat-team.window="on($event)">
    <div class="bxd-bar bxd-top">
        @if ($may) <button type="button" class="bxd-key" aria-pressed="{{ $on ? 'true' : 'false' }}" x-on:click="if ({{ $on ? 'false' : 'true' }} && 'Notification' in window && Notification.permission === 'default') Notification.requestPermission()" wire:click="here({{ $on ? 'false' : 'true' }})"><span @class(['bxd-state', 'g' => $on])>{{ $on ? 'You are here' : 'You are away' }}</span></button> @endif
        <span class="q">{{ $team->isEmpty() ? 'Nobody of you is here. Visitors leave a message, and customers get a ticket.' : 'Here now: '.$team->pluck('name')->implode(', ') }}</span>
    </div>
    <div @class(['bxd-three', 'is-two' => ! $one])>
        <nav class="bxd-box bxd-list" aria-label="Talks">
            <div class="top">
                <input type="search" wire:model.live.debounce.400ms="find" placeholder="Search in all talks" aria-label="Search in all talks">
                <div class="bxd-tabs">@foreach (['now' => 'Now', 'mine' => 'Mine', 'closed' => 'Over'] as $key => $label) <button type="button" aria-pressed="{{ $tab === $key && $find === '' ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" x-on:click="$wire.find = ''">{{ $label }}</button> @endforeach</div>
            </div>
            <div class="all">
                @forelse ($rows as $row)
                    @php $line = $row->lines->first(); @endphp
                    <button type="button" class="bxd-one" wire:key="t{{ $row->id }}" wire:click="pick({{ $row->id }})" aria-current="{{ $one?->id === $row->id ? 'true' : 'false' }}">
                        <span><b>{{ $row->called() }}</b><small>{{ ($row->state === 'waits' ? $row->waits_at : ($line?->created_at ?? $row->updated_at))?->diffForHumans(null, true, true) }}</small></span>
                        <small>{{ $line ? ($line->text ?: 'A file or an offer') : '' }}</small>
                        <span class="bxd-state {{ $dot[$row->state] ?? '' }}" style="justify-content: start">{{ $row->is_blocked ? 'Blocked' : ($row->state === 'open' && $row->staff ? 'Talks with '.($row->staff->first_name ?: $row->staff->name) : Talk::STATES[$row->state]) }}</span>
                    </button>
                @empty
                    <p class="q" style="padding: .75rem">{{ $find !== '' ? 'Nothing found.' : 'Nobody here at the moment.' }}</p>
                @endforelse
            </div>
        </nav>

        <div class="bxd-box bxd-mid">
        @if (! $one)
            <div class="bxd-none"><h2>Choose a talk</h2><p class="q">You hear a sound when somebody waits, on every page of the admin area.</p></div>
        @else
            <div class="top bxd-bar">
                <div><h2>{{ $one->called() }}</h2><span @class(['bxd-state', 'g' => $one->isHere()])>{{ $one->isHere() ? 'Looks at '.($one->page ?: '/') : ($one->here_at ? 'Gone since '.$one->here_at->diffForHumans(null, true) : 'Gone') }}</span></div>
                @if ($may)
                <div class="end bxd-bar bxd-top">
                    @if ($one->staff_id !== auth()->id() || $one->state !== 'open') <button type="button" class="bxd-key go" wire:click="take">{{ $one->state === 'closed' ? 'Open again' : 'Take it' }}</button> @endif
                    <div class="bxd-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false"><button type="button" class="bxd-key" x-on:click="open = ! open" x-bind:aria-expanded="open">More</button>
                        <div x-show="open" x-cloak x-on:click="open = false">
                            @foreach ($team->where('id', '!=', auth()->id()) as $who) <button type="button" wire:click="give({{ $who->id }})">Give to {{ $who->name }}</button> @endforeach
                            @if ($one->user && ! $one->ticket_id) <button type="button" wire:click="ticket">Make a ticket of it</button> @endif
                            @if ($one->ticket_id) <a href="{{ \App\Admin\Resources\TicketResource::getUrl('edit', ['record' => $one->ticket_id]) }}" style="display: block; padding: .45rem .6rem">Open its ticket</a> @endif
                            <button type="button" wire:click="block({{ $one->is_blocked ? 'false' : 'true' }})" @if (! $one->is_blocked) wire:confirm="This person cannot write in the chat any more. Block them?" @endif>{{ $one->is_blocked ? 'Let them write again' : 'Block' }}</button>
                            <button type="button" class="bad" wire:click="remove" wire:confirm="The talk and its files are deleted for good. Delete it?">Delete</button>
                        </div>
                    </div>
                    @if ($one->state !== 'closed') <button type="button" class="bxd-key" wire:click="finish">Finish</button> @endif
                </div>
                @endif
            </div>
            <div class="bxd-log" role="log" aria-live="polite" tabindex="0" wire:key="log{{ $one->id }}" x-data="{ end(now) { if (now || $el.scrollHeight - $el.scrollTop - $el.clientHeight < 300) $el.scrollTop = $el.scrollHeight } }" x-init="end(true); new MutationObserver(() => end()).observe($el, { childList: true, subtree: true }); let size = $el.clientHeight; new ResizeObserver(() => { $el.scrollTop += Math.max(0, size - $el.clientHeight); size = $el.clientHeight }).observe($el)">
                @foreach ($lines as $line)
                    @if ($line->who === 'word') <p class="bxd-word" wire:key="l{{ $line->id }}">{{ trans('bxchat::t.w_'.$line->text, ['name' => $line->more['name'] ?? ''], 'en') }}</p>
                    @else
                    <div @class(['bxd-line', 'us' => in_array($line->who, ['team', 'note', 'pages'], true), 'note' => $line->who === 'note']) wire:key="l{{ $line->id }}">
                        <span class="q">{{ match ($line->who) { 'team' => $line->user?->name ?? 'Team', 'note' => 'Note of '.($line->user?->name ?? 'the team').', only for you', 'pages' => 'Your pages', default => $one->called() } }} · {{ $line->created_at?->timezone(config('app.timezone'))->isoFormat('D MMM, HH:mm') }}</span>
                        {{ $line->html() }}
                        @foreach ($line->more['sources'] ?? [] as $place) <p>{{ $place['title'] ?? '' }}</p> @endforeach
                        @foreach ($line->more['files'] ?? [] as $n => $file) <p><a href="{{ route('bxchat.file', [$line->id, $n]) }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ route('bxchat.file', [$line->id, $n]) }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a></p> @endforeach
                        @foreach (($line->more['offer'] ?? null) ? Offer::rows($line->more['offer']) : [] as $row) <p>{{ $row['many'] }} × {{ $row['product']->name }}, {{ $row['plan']->name }}: {{ $row['price'] ?? 'not sold in this currency' }}</p> @endforeach
                    </div>
                    @endif
                @endforeach
                @if ($one->last && $one->seen >= $one->last && $lines->last()?->who === 'team') <p class="q" style="align-self: flex-end; margin-top: -.3rem">Seen</p> @endif
                @if ($types) <p class="q" role="status">{{ $one->called() }} is writing</p> @endif
                @if ($one->state === 'closed' && $one->helped !== null) <p class="bxd-word">{{ $one->helped ? 'It helped.' : 'It did not help.' }} {{ $one->word }}</p> @endif
            </div>
            @if ($may && ! $one->is_blocked)
            <form class="foot" wire:submit="send" x-data="{
                    q: null, at: 0, all: @js($phrases), name: @js($one->user?->first_name ?: ($one->name ?: '')),
                    get some() { return this.q === null ? [] : this.all.filter(p => p.name.toLowerCase().includes(this.q)).slice(0, 8) },
                    see(e) { window.bxchatBell && (bxchatBell.wrote = $wire.note ? 0 : Date.now()); const m = /(?:^|\s)\/([^\s\/]*)$/.exec(e.target.value.slice(0, e.target.selectionStart)); this.q = m ? m[1].toLowerCase() : null; this.at = 0 },
                    put(p) { const t = this.$refs.t, a = t.value.slice(0, t.selectionStart).replace(/\/[^\s\/]*$/, ''), z = t.value.slice(t.selectionStart); $wire.text = a + p.text.replaceAll('{name}', this.name) + z; this.q = null; this.$nextTick(() => t.focus()) },
                    key(e) { if (this.some.length) { if (['ArrowDown', 'ArrowUp'].includes(e.key)) { e.preventDefault(); this.at = (this.at + (e.key === 'ArrowDown' ? 1 : -1) + this.some.length) % this.some.length; return } if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.put(this.some[this.at]); return } if (e.key === 'Escape') { e.preventDefault(); this.q = null; return } } if (e.key === 'Enter' && ! e.shiftKey && ! e.isComposing) { e.preventDefault(); e.target.form.requestSubmit() } },
                }">
                @if ($places !== null)
                    <div class="bxd-offer">@forelse ($places as $place) <div class="bxd-bar"><span style="flex: 1; min-width: 12rem"><b>{{ $place['title'] }}</b><br><span class="q">{{ \Illuminate\Support\Str::limit($place['text'], 160) }}</span></span><button type="button" class="bxd-key" x-on:click="$wire.text = ($wire.text ? $wire.text + '\n' : '') + @js($place['url'] ? url($place['url']) : $place['text']); $refs.t.focus()">Put it in</button></div> @empty <p class="q">Your pages do not say anything about the last question.</p> @endforelse</div>
                @endif
                @if ($offers)
                    <div class="bxd-offer">
                        @foreach ($built as $n => $made)
                            @if ($made['of'])
                            <div class="set" wire:key="offer{{ $n }}">
                                <b style="grid-column: 1 / -1">{{ $made['of']->name }} @if ($made['row']) <span class="q">{{ $made['row']['price'] ?? 'not sold in this currency' }}@if ($made['row']['open']), the customer fills in the rest on the page of the product @endif</span> @endif</b>
                                <label>Plan <select wire:model.live="offer.{{ $n }}.plan">@foreach ($made['of']->plans as $plan) <option value="{{ $plan->id }}">{{ $plan->name }}</option> @endforeach</select></label>
                                @foreach ($made['of']->configOptions as $option)
                                    @if (in_array($option->type, ['select', 'radio', 'slider'], true)) <label>{{ $option->name }} <select wire:model.live="offer.{{ $n }}.options.{{ $option->id }}">@foreach ($option->children as $child) <option value="{{ $child->id }}">{{ $child->name }}</option> @endforeach</select></label>
                                    @elseif ($option->type === 'checkbox') <label style="display: flex; align-items: center; gap: .5rem; min-height: 2.25rem"><input type="checkbox" wire:model.live="offer.{{ $n }}.options.{{ $option->id }}"> {{ $option->name }}</label> @endif
                                @endforeach
                                @if ($made['of']->allow_quantity !== 'disabled') <label>How many <input type="number" min="1" max="100" wire:model.live.debounce.500ms="offer.{{ $n }}.many"></label> @endif
                                <button type="button" class="bxd-key" wire:click="dropProduct({{ $n }})">Take it out</button>
                            </div>
                            @endif
                        @endforeach
                        <div class="set"><label>Add a product <select x-on:change="if ($el.value) $wire.addProduct(+$el.value); $el.value = ''"><option value="">Choose</option>@foreach ($products as $group => $some) <optgroup label="{{ $group }}">@foreach ($some as $product) <option value="{{ $product->id }}">{{ $product->name }}</option> @endforeach</optgroup> @endforeach</select></label>
                        <label>Coupon <input type="text" wire:model="coupon" maxlength="60" placeholder="None"></label></div>
                    </div>
                @endif
                @foreach ($files as $n => $file) @if (is_object($file)) <p class="bxd-bar q"><span>{{ $file->getClientOriginalName() }}</span> <button type="button" class="bxd-key" wire:click="dropFile({{ $n }})">Remove</button></p> @endif @endforeach
                @foreach (['text', 'files', 'files.*'] as $field) @error($field) <p class="bad">{{ $message }}</p> @enderror @endforeach
                <div class="bxd-menu"><div x-show="some.length" x-cloak><template x-for="(p, i) in some" :key="p.name"><button type="button" x-bind:class="i === at && 'at'" x-on:click="put(p)"><b x-text="p.name"></b> <span class="q" x-text="p.text.slice(0, 60)"></span></button></template></div>
                    <textarea x-ref="t" wire:model="text" rows="3" maxlength="6000" aria-label="Your answer" x-bind:placeholder="$wire.note ? 'A note only your team reads' : 'Your answer. Type / for a phrase.'" x-on:input="see($event)" x-on:keydown="key($event)"></textarea></div>
                <div class="bxd-bar">
                    <button type="button" class="bxd-key" x-bind:aria-pressed="$wire.note" x-on:click="$wire.note = ! $wire.note; $refs.t.focus()">Note</button>
                    <button type="button" class="bxd-key" aria-pressed="{{ $offers ? 'true' : 'false' }}" wire:click="$toggle('offers')">Fill a cart</button>
                    @if (\Paymenter\Extensions\Others\BloxentChat\Talks::answers()) <button type="button" class="bxd-key" wire:click="look">What do our pages say?</button> @endif
                    <label class="bxd-key" style="position: relative">File <input type="file" multiple wire:model="files" aria-label="Files" style="position: absolute; inset: 0; opacity: 0; width: 100%; cursor: pointer"></label>
                    <button type="submit" class="bxd-key go end" wire:loading.attr="disabled" wire:target="send,files">Send</button>
                </div>
            </form>
            @endif
        @endif
        </div>

        @if ($one)
        <aside class="bxd-box bxd-side" aria-label="About this person">
            <section><h3>{{ $one->called() }}</h3>
                <p class="q">@if ($one->user) {{ $one->user->email }}<br>Customer since {{ $one->user->created_at?->isoFormat('LL') }} @else {{ $one->email ?: 'No address given' }}<br>Has no account, or is not signed in @endif<br>Reads in {{ \Locale::getDisplayLanguage($one->language, 'en') }}</p>
                @if ($one->user && \App\Admin\Resources\UserResource::canViewAny()) <p class="q"><a href="{{ \App\Admin\Resources\UserResource::getUrl('edit', ['record' => $one->user_id]) }}">Open the account</a></p> @endif
            </section>
            @if ($cart && $cart->items->isNotEmpty()) <section><h3>In the cart now</h3><ul>@foreach ($cart->items as $item) <li><span>{{ $item->quantity > 1 ? $item->quantity.' × ' : '' }}{{ $item->product?->name }} <span class="q">{{ $item->plan?->name }}</span></span><span>{{ $item->price }}</span></li> @endforeach</ul></section> @endif
            @if ($bills->isNotEmpty()) <section><h3>Bills</h3><ul>@foreach ($bills as $bill) <li><a href="{{ \App\Admin\Resources\InvoiceResource::getUrl('edit', ['record' => $bill->id]) }}">{{ $bill->number ?: 'Number '.$bill->id }}</a><span @class(['bxd-state', 'g' => $bill->status === 'paid', 'w' => $bill->status === 'pending'])>{{ $bill->formattedTotal }}{{ $bill->status === 'pending' ? ' open' : '' }}</span></li> @endforeach</ul></section> @endif
            @if ($services->isNotEmpty()) <section><h3>Services</h3><ul>@foreach ($services as $service) @php $link = $servers[$service->id] ?? null; @endphp <li><a href="{{ \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $service->id]) }}">{{ $link?->name() ?: $service->product?->name }}</a><span @class(['bxd-state', 'g' => $service->status === 'active', 'w' => $service->status === 'pending', 'b' => $service->status === 'suspended'])>{{ $link && $link->state === 'stuck' ? 'needs you' : $service->status }}</span></li> @endforeach</ul></section> @endif
            @if ($tickets->isNotEmpty()) <section><h3>Tickets</h3><ul>@foreach ($tickets as $ticket) <li><a href="{{ \App\Admin\Resources\TicketResource::getUrl('edit', ['record' => $ticket->id]) }}">{{ $ticket->subject }}</a><span class="q">{{ $ticket->status }}</span></li> @endforeach</ul></section> @endif
            @if ($before->isNotEmpty()) <section><h3>Earlier talks</h3><ul>@foreach ($before as $old) <li><button type="button" style="color: var(--go); cursor: pointer" wire:click="pick({{ $old->id }})">{{ $old->created_at->isoFormat('LL') }}</button><span class="q">{{ $old->helped === null ? Talk::STATES[$old->state] : ($old->helped ? 'It helped' : 'It did not help') }}</span></li> @endforeach</ul></section> @endif
        </aside>
        @endif
    </div>
</div>
</x-filament-panels::page>
