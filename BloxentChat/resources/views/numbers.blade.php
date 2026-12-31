@php use Paymenter\Extensions\Others\BloxentChat\Admin\Pages\Numbers; @endphp
<x-filament-panels::page>
@include('bxchat::look')
<div class="bxd">
    <div style="max-width: 14rem"><select wire:model.live="days" aria-label="Time"><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last year</option></select></div>
    <div class="bxd-facts">
        <div class="bxd-box"><span class="q">Talks</span><b>{{ $all }}</b></div>
        <div class="bxd-box"><span class="q">Your pages were enough</span><b>{{ $pages }}</b></div>
        <div class="bxd-box"><span class="q">First answer after</span><b>{{ Numbers::time($wait) }}</b></div>
        <div class="bxd-box"><span class="q">Nobody was here</span><b>{{ $missed }}</b></div>
        <div class="bxd-box"><span class="q">It helped, say {{ $said }}</span><b>{{ $helped === null ? 'Nobody yet' : $helped.' %' }}</b></div>
    </div>
    <div class="bxd-box" style="padding: 1.25rem; display: grid; gap: .75rem">
        <h2>When people ask for a person</h2>
        <p class="bxd-bar q"><span class="bxd-state a">Answered</span><span class="bxd-state">Not answered in the chat</span></p>
        <div class="bxd-hours" role="img" aria-label="{{ $hours->where('n', '>', 0)->map(fn ($one) => $one['h'].':00: '.$one['n'].' asked, '.$one['missed'].' not answered')->implode('; ') ?: 'Nobody asked yet' }}">
            @foreach ($hours as $one) <div title="{{ $one['h'] }}:00: {{ $one['n'] }} asked, {{ $one['missed'] }} not answered">@if ($one['missed']) <i class="m" style="height: {{ round($one['missed'] / $most * 7.6, 2) }}rem"></i> @endif @if ($one['n'] > $one['missed']) <i @style(['height: '.round(($one['n'] - $one['missed']) / $most * 7.6, 2).'rem', 'background: var(--primary-500)', 'border-radius: 0' => $one['missed'] > 0])></i> @endif <span>{{ $one['h'] % 3 === 0 ? $one['h'] : '' }}&nbsp;</span></div> @endforeach
        </div>
        <p class="q">Hours of {{ config('app.timezone') }}. Grey hours are those in which it is worth being here.</p>
    </div>
    @if ($team->isNotEmpty()) <div class="bxd-box" style="padding: 1.25rem; overflow-x: auto"><h2>Who answered</h2><table><thead><tr><th>Name</th><th>Talks</th><th>First answer</th><th>It helped</th><th>It did not</th></tr></thead><tbody>@foreach ($team as $one) <tr><td>{{ $one['name'] }}</td><td>{{ $one['n'] }}</td><td>{{ Numbers::time($one['wait']) }}</td><td>{{ $one['yes'] }}</td><td>{{ $one['no'] }}</td></tr> @endforeach</tbody></table></div> @endif
    @if ($words->isNotEmpty()) <div class="bxd-box" style="padding: 1.25rem; display: grid; gap: .75rem"><h2>What they say</h2>@foreach ($words as $one) <p><span @class(['bxd-state', 'g' => $one->helped, 'b' => ! $one->helped])>{{ $one->called() }}, {{ $one->created_at->isoFormat('LL') }}</span><br>{{ $one->word }}</p> @endforeach</div> @endif
</div>
</x-filament-panels::page>
