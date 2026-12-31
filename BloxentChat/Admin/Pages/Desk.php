<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Pages;

use App\Models\Cart;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentAnswers\Finder;
use Paymenter\Extensions\Others\BloxentChat\Models\Here;
use Paymenter\Extensions\Others\BloxentChat\Models\Phrase;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;
use Paymenter\Extensions\Others\BloxentChat\Offer;
use Paymenter\Extensions\Others\BloxentChat\Talks;

/** The page of the team: who waits, the talk, and what one has to know about the person. */
class Desk extends Page
{
    use WithFileUploads;

    protected string $view = 'bxchat::desk';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-chat-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Chat';

    protected static ?string $title = 'Chat';

    protected static ?string $slug = 'bloxent-chat';

    protected static ?int $navigationSort = 1;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public string $tab = 'now';

    #[Url]
    public ?int $talk = null;

    #[Url]
    public string $find = '';

    public string $text = '';

    public bool $note = false;

    public array $files = [];

    /** @var array<int, array{product: int, plan: int, many: int, options: array}> */
    public array $offer = [];

    public string $coupon = '';

    public bool $offers = false;

    public ?array $places = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxchat.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) (Talk::whereIn('state', ['waits', 'left'])->where('is_blocked', false)->count() ?: '') ?: null;
    }

    private function mayWrite(): void
    {
        abort_unless((bool) auth()->user()?->hasPermission('admin.bxchat.update'), 403);
    }

    private function one(): ?Talk
    {
        return $this->talk ? Talk::with(['user', 'staff', 'ticket'])->find($this->talk) : null;
    }

    public function here(bool $on): void
    {
        $this->mayWrite();
        Here::updateOrCreate(['user_id' => auth()->id()], ['is_on' => $on, 'seen_at' => $on ? now() : null]);
    }

    public function pick(int $id): void
    {
        if ($id !== $this->talk) {
            $this->reset('text', 'note', 'files', 'offer', 'coupon', 'offers', 'places');
            $this->resetErrorBag();
        }
        $this->talk = $id;
    }

    public function take(): void
    {
        $this->mayWrite();
        ($talk = $this->one()) && $talk->staff_id !== auth()->id() && Talks::take($talk, auth()->user());
        $this->tab = 'mine';
    }

    public function send(): void
    {
        $this->mayWrite();
        $this->validate(['text' => 'nullable|string|max:6000', 'files' => 'array|max:5', 'files.*' => 'file|max:10240|mimes:'.Talks::KINDS]);
        $talk = $this->one();
        $this->text = trim($this->text);
        if (! $talk || $talk->is_blocked || ($this->text === '' && $this->files === [] && ($this->note || $this->offer === []))) {
            return;
        }
        if ($this->note) {
            $this->text !== '' && Talks::say($talk, 'note', $this->text, auth()->id());
        } else {
            $talk->state === 'open' && $talk->staff_id === auth()->id() || $this->tab = 'mine';
            $items = array_values(array_filter($this->offer, fn ($one): bool => is_array($one) && ! empty($one['product']) && ! empty($one['plan'])));
            Talks::answer($talk, auth()->user(), $this->text, $this->files, $this->offers && $items !== [] ? ['items' => array_slice($items, 0, 10), 'coupon' => trim($this->coupon)] : null);
        }
        $this->reset('text', 'note', 'files', 'offer', 'coupon', 'offers', 'places');
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function addProduct(int $id): void
    {
        $this->mayWrite();
        if (count($this->offer) < 10 && ($plan = Product::find($id)?->plans()->first())) {
            $this->offer[] = ['product' => $id, 'plan' => $plan->id, 'many' => 1, 'options' => []];
        }
    }

    public function dropProduct(int $at): void
    {
        unset($this->offer[$at]);
        $this->offer = array_values($this->offer);
    }

    /** What our own pages say about the last question. */
    public function look(): void
    {
        $talk = $this->one();
        $last = $talk?->lines()->where('who', 'guest')->whereNotNull('text')->orderByDesc('id')->value('text');
        $this->places = $last && Talks::answers() ? array_slice(Finder::find(mb_substr((string) $last, 0, 500), $talk->user), 0, 4) : [];
    }

    public function give(int $user): void
    {
        $this->mayWrite();
        $who = User::find($user);
        if (($talk = $this->one()) && $who?->hasPermission('admin.bxchat.update')) {
            Talks::take($talk, $who);
            Notification::make()->title('Given to '.$who->name)->success()->send();
        }
    }

    public function ticket(): void
    {
        $this->mayWrite();
        if (($talk = $this->one()) && $talk->user && Talks::tickets()) {
            Talks::ticket($talk);
        }
    }

    public function finish(): void
    {
        $this->mayWrite();
        ($talk = $this->one()) && Talks::close($talk);
    }

    public function block(bool $on): void
    {
        $this->mayWrite();
        if ($talk = $this->one()) {
            Talks::close($talk, false);
            $talk->update(['is_blocked' => $on]);
        }
    }

    public function remove(): void
    {
        $this->mayWrite();
        ($talk = $this->one()) && Talks::drop($talk);
        $this->talk = null;
    }

    public static function may(string $what): bool
    {
        return (bool) auth()->user()?->hasPermission("admin.$what.view");
    }

    private function list(): Collection
    {
        $q = Talk::with(['user', 'staff', 'lines' => fn ($q) => $q->whereIn('who', ['guest', 'team', 'pages'])->orderByDesc('id')->limit(1)]);
        if (trim($this->find) !== '') {
            $like = '%'.addcslashes(trim($this->find), '%_\\').'%';

            return $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhereHas('user', fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like))->orWhereHas('lines', fn ($q) => $q->where('text', 'like', $like)))->orderByDesc('id')->limit(60)->get();
        }
        match ($this->tab) {
            'mine' => $q->where('state', 'open')->where('staff_id', auth()->id()),
            'closed' => $q->where('state', 'closed'),
            // Those who wait first, the longest on top.
            default => $q->where('state', '!=', 'closed')->orderByRaw("CASE state WHEN 'waits' THEN 0 WHEN 'left' THEN 1 WHEN 'open' THEN 2 ELSE 3 END")->orderByRaw("CASE WHEN state IN ('waits', 'left') THEN waits_at END"),
        };

        return $q->orderByDesc('last')->limit(60)->get();
    }

    protected function getViewData(): array
    {
        $talk = $this->one();
        if ($talk && $talk->read < $talk->last && ($talk->staff_id === auth()->id() || $talk->state === 'closed')) {
            Talk::withoutTimestamps(fn () => $talk->update(['read' => $talk->last]));
        }
        $user = $talk?->user;
        $team = Talks::here();

        return [
            'one' => $talk, 'rows' => $this->list(), 'lines' => $talk?->lines()->with('user')->orderByDesc('id')->limit(300)->get()->reverse()->values() ?? collect(),
            'on' => (bool) Here::where('user_id', auth()->id())->value('is_on'), 'team' => User::whereIn('id', $team)->get(),
            'phrases' => Phrase::orderBy('name')->get(['name', 'text']), 'may' => (bool) auth()->user()->hasPermission('admin.bxchat.update'),
            'types' => $talk && Talks::types($talk, 'guest'),
            'services' => $user && self::may('services') ? Service::with('product')->where('user_id', $user->id)->orderByRaw("status = 'cancelled'")->orderByDesc('id')->limit(8)->get() : collect(),
            'servers' => $user && self::may('services') && Talks::bridged() ? \Paymenter\Extensions\Servers\BloxentBridge\Models\Link::whereIn('number', Service::where('user_id', $user->id)->pluck('id'))->get()->keyBy('number') : collect(),
            'bills' => $user && self::may('invoices') ? Invoice::where('user_id', $user->id)->orderByRaw("status != 'pending'")->orderByDesc('id')->limit(5)->get() : collect(),
            'cart' => $talk?->cart && self::may('orders') ? Cart::with('items.product', 'items.plan')->where('ulid', $talk->cart)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user?->id))->first() : null,
            'tickets' => $user && self::may('tickets') ? Ticket::where('user_id', $user->id)->orderByDesc('id')->limit(4)->get() : collect(),
            'before' => $talk && ($user || $talk->email) ? Talk::where('id', '!=', $talk->id)->where(fn ($q) => $user ? $q->where('user_id', $user->id) : $q->where('email', $talk->email)->whereNull('user_id'))->orderByDesc('id')->limit(4)->get() : collect(),
            'products' => $this->offers ? Product::with('category')->orderBy('name')->get(['id', 'name', 'category_id'])->groupBy(fn (Product $one): string => (string) $one->category?->name) : collect(),
            'built' => $this->offers ? array_map(fn (array $one): array => ['of' => Product::with('plans', 'configOptions.children')->find($one['product'] ?? 0), 'row' => Offer::rows(['items' => [$one]])[0] ?? null], $this->offer) : [],
        ];
    }
}
