<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;

/** How long people wait, when they ask, and whether it helped. */
class Numbers extends Page
{
    protected string $view = 'bxchat::numbers';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bar-chart-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Chat';

    protected static ?string $title = 'Chat in numbers';

    protected static ?string $slug = 'bloxent-chat-numbers';

    protected static ?int $navigationSort = 4;

    #[Url]
    public int $days = 30;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxchat.view');
    }

    /** Seconds in words: 45 s, 3 min, 2 h. */
    public static function time(int|float|null $seconds): string
    {
        return match (true) {
            $seconds === null => 'Nobody yet', $seconds < 90 => round($seconds).' s', $seconds < 5400 => round($seconds / 60).' min', default => round($seconds / 3600).' h'
        };
    }

    private static function wait(Collection $talks): int|float|null
    {
        return $talks->filter(fn (Talk $one): bool => $one->first_at && $one->waits_at)->map(fn (Talk $one): float => max(0, $one->waits_at->diffInSeconds($one->first_at)))->median();
    }

    protected function getViewData(): array
    {
        $this->days = in_array($this->days, [7, 30, 90, 365], true) ? $this->days : 30;
        $all = Talk::with('staff')->where('created_at', '>', now()->subDays($this->days))->get();
        $asked = $all->whereNotNull('waits_at');
        $said = $all->whereNotNull('helped');
        $hours = $asked->countBy(fn (Talk $one): int => (int) $one->waits_at->timezone(config('app.timezone'))->format('G'));
        $missed = $asked->whereNull('first_at')->countBy(fn (Talk $one): int => (int) $one->waits_at->timezone(config('app.timezone'))->format('G'));

        return [
            'all' => $all->count(), 'pages' => $all->where('state', 'closed')->whereNull('waits_at')->whereNull('staff_id')->whereNull('ticket_id')->count(), 'wait' => self::wait($all), 'missed' => $asked->whereNull('first_at')->whereNotIn('state', ['waits'])->count(),
            'helped' => $said->isEmpty() ? null : (int) round($said->where('helped', true)->count() / $said->count() * 100), 'said' => $said->count(),
            'hours' => collect(range(0, 23))->map(fn (int $h): array => ['h' => $h, 'n' => $hours[$h] ?? 0, 'missed' => $missed[$h] ?? 0]), 'most' => max(1, $hours->max() ?? 1),
            'team' => $all->whereNotNull('staff_id')->groupBy('staff_id')->map(fn (Collection $some): array => ['name' => $some[0]->staff?->name ?? 'Gone', 'n' => $some->count(), 'wait' => self::wait($some), 'yes' => $some->filter(fn (Talk $one): bool => $one->helped === true)->count(), 'no' => $some->filter(fn (Talk $one): bool => $one->helped === false)->count()])->sortByDesc('n')->values(),
            'words' => $all->whereNotNull('word')->sortByDesc('id')->take(12),
        ];
    }
}
