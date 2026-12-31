<?php

namespace Paymenter\Extensions\Others\BloxentChat\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;
use Paymenter\Extensions\Others\BloxentChat\Offer;
use Paymenter\Extensions\Others\BloxentChat\Talks;

/** The window of the visitor. It never takes a number of a talk from the browser: whose talk it is, the account or the cookie says. */
class Window extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $text = '';

    public string $word = '';

    public array $files = [];

    public static function mayFiles(): bool
    {
        $who = Talks::$is['files'] ?? 'customers';

        return $who === 'all' || ($who !== 'none' && Auth::check());
    }

    private function allowed(): bool
    {
        return Auth::check() || (Talks::$is['guests'] ?? true);
    }

    public function send(): void
    {
        abort_unless($this->allowed(), 403);
        $this->text = trim($this->text);
        $talk = Talks::running();
        if ($talk?->is_blocked) {
            return;
        }
        $rules = ['text' => 'nullable|string|max:3000', 'files' => 'array|max:5', 'files.*' => 'file|max:5120|mimes:'.Talks::KINDS];
        if (! $talk && ! Auth::check()) {
            $rules += ['name' => 'required|string|max:80', 'email' => (Talks::here()->isEmpty() && ! Talks::answers() ? 'required' : 'nullable').'|email|max:190'];
        }
        $this->validate($rules, attributes: ['name' => __('bxchat::t.name'), 'email' => __('bxchat::t.email'), 'text' => __('bxchat::t.message'), 'files.*' => __('bxchat::t.file')]);
        $files = self::mayFiles() ? $this->files : [];
        if ($this->text === '' && $files === []) {
            return;
        }
        $who = 'bxchat:'.(Auth::id() ?? request()->ip());
        if (RateLimiter::tooManyAttempts($who, 20) || (! $talk && RateLimiter::tooManyAttempts($who.':new', 10))) {
            $this->notify(__('bxchat::t.slow'), 'error');

            return;
        }
        RateLimiter::hit($who, 60);
        if (! $talk) {
            RateLimiter::hit($who.':new', 3600);
            $talk = Talks::begin(trim($this->name) ?: null, trim($this->email) ?: null);
            $this->fresh = $talk->id;
            $this->dispatch('bxchat-has');
        }
        Talks::ask($talk, $this->text, $files);
        $this->reset('text', 'files');
    }

    /** Only within this one request: the cookie of a new talk is not there yet. */
    protected ?int $fresh = null;

    private function talk(): ?Talk
    {
        return $this->fresh ? Talk::find($this->fresh) : Talks::mine();
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function person(): void
    {
        ($talk = Talks::running()) && ! $talk->is_blocked && Talks::person($talk);
    }

    /** Does not want to wait any longer. */
    public function later(): void
    {
        ($talk = Talks::running()) && $talk->state === 'waits' && Talks::later($talk);
    }

    public function address(): void
    {
        $talk = Talks::running();
        if ($talk?->state === 'left' && ! $talk->user_id && ! $talk->email) {
            $this->validate(['email' => 'required|email|max:190'], attributes: ['email' => __('bxchat::t.email')]);
            $talk->update(['email' => $this->email]);
            Talks::say($talk, 'word', 'left');
        }
    }

    public function done(): void
    {
        ($talk = Talks::running()) && ! $talk->is_blocked && Talks::close($talk);
    }

    public function helped(bool $yes): void
    {
        if (($talk = Talks::mine()) && $talk->state === 'closed' && ! $talk->is_blocked) {
            $talk->update(['helped' => $yes]);
        }
    }

    public function tell(): void
    {
        $this->validate(['word' => 'required|string|max:500']);
        if (($talk = Talks::mine()) && $talk->state === 'closed' && $talk->helped !== null) {
            $talk->update(['word' => trim($this->word)]);
            $this->reset('word');
        }
    }

    /** A new one, although the last one is still to be read. */
    public function again(): void
    {
        if (($talk = Talks::mine()) && $talk->state === 'closed' && ! $talk->is_blocked) {
            session(['bxchat.past' => $talk->id]);
            Auth::check() || Cookie::queue(Cookie::forget(Talks::COOKIE));
        }
    }

    public function take(int $line)
    {
        $talk = Talks::mine();
        $offer = $talk?->lines()->where('who', 'team')->find($line)?->more['offer'] ?? null;
        if (! $offer) {
            return null;
        }
        $to = Offer::take($offer);
        $this->dispatch('cartUpdated');

        return $this->redirect($to, true);
    }

    public function render()
    {
        $talk = $this->talk();
        if ($talk && $talk->state === 'closed' && ! $talk->is_blocked && (session('bxchat.past') === $talk->id || $talk->closed_at?->lt(now()->subHours(6)))) {
            $talk = null;
        }
        $lines = $talk ? $talk->lines()->with('user')->where('who', '!=', 'note')->orderByDesc('id')->limit(200)->get()->reverse()->values() : collect();
        if ($talk && $talk->seen < $talk->last) {
            Talk::withoutTimestamps(fn () => $talk->update(['seen' => $talk->last, 'here_at' => now()]));
        }

        return view('bxchat::window', ['talk' => $talk, 'lines' => $lines, 'here' => Talks::here()->isNotEmpty(), 'usual' => Talks::usual(), 'may' => self::mayFiles(), 'answers' => Talks::answers(), 'types' => $talk && Talks::types($talk, 'team')]);
    }

    public function placeholder(): string
    {
        return '<div class="bxc-wait" role="status">'.e(__('common.loading')).'</div>';
    }
}
