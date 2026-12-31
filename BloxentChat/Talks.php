<?php

namespace Paymenter\Extensions\Others\BloxentChat;

use App\Helpers\NotificationHelper;
use App\Models\Extension;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentAnswers\Answers;
use Paymenter\Extensions\Others\BloxentAnswers\Refused;
use Paymenter\Extensions\Others\BloxentChat\Models\Here;
use Paymenter\Extensions\Others\BloxentChat\Models\Line;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;

/** Everything that happens to a talk. The window of the visitor and the page of the team both go through here. */
class Talks
{
    public const string COOKIE = 'bxchat';

    /** What a visitor or the team may send. */
    public const string KINDS = 'png,jpg,jpeg,webp,gif,pdf,txt,log';

    /** @var array<string, mixed> the settings of the extension */
    public static array $is = [];

    /** Who of the team is here right now. */
    public static function here(): Collection
    {
        return Here::where('is_on', true)->where('seen_at', '>', now()->subSeconds(75))->pluck('user_id');
    }

    public static function answers(): bool
    {
        return (bool) (self::$is['first'] ?? true) && class_exists(Answers::class) && Route::has('bxanswers.ask');
    }

    public static function tickets(): bool
    {
        return ! config('settings.tickets_disabled', false);
    }

    /** The talk of whoever looks at the shop: by the account, or by what lies in this browser. */
    public static function mine(): ?Talk
    {
        $key = Cookie::get(self::COOKIE);
        $guest = is_string($key) && $key !== '' ? Talk::where('key', $key)->whereNull('user_id')->first() : null;
        if (! $user = Auth::user()) {
            return $guest;
        }
        $talk = Talk::where('user_id', $user->id)->orderByRaw("state = 'closed'")->orderByDesc('id')->first();
        // Asked first and signed in afterwards: the talk goes on.
        if ($guest && $guest->state !== 'closed' && (! $talk || $talk->state === 'closed')) {
            $guest->update(['user_id' => $user->id]);

            return $guest;
        }

        return $talk;
    }

    /** The one that goes on, or null when a new one would begin. */
    public static function running(): ?Talk
    {
        return ($talk = self::mine()) && ($talk->state !== 'closed' || $talk->is_blocked) ? $talk : null;
    }

    public static function begin(?string $name, ?string $email): Talk
    {
        $user = Auth::user();
        $talk = Talk::create(['key' => Str::random(40), 'user_id' => $user?->id, 'name' => $user ? null : $name, 'email' => $user ? null : $email, 'language' => app()->getLocale(), 'here_at' => now()]);
        $user || Cookie::queue(self::COOKIE, $talk->key, 60 * 24 * 30);

        return $talk->refresh();
    }

    public static function say(Talk $talk, string $who, ?string $text, ?int $user = null, ?array $more = null): Line
    {
        $line = $talk->lines()->create(['who' => $who, 'text' => $text, 'user_id' => $user, 'more' => $more ?: null]);
        $new = $who === 'note' ? ['updated_at' => now()] : ['last' => $line->id];
        // Who writes has read everything before it.
        $new += match ($who) {
            'guest' => ['seen' => $line->id], 'team' => ['read' => $line->id], default => []
        };
        $talk->update($new);

        return $line;
    }

    /** A word from the visitor, and what follows from it. */
    public static function ask(Talk $talk, string $text, array $files = []): void
    {
        self::say($talk, 'guest', $text, $talk->user_id, self::keep($files));
        if ($talk->state === 'asks') {
            self::answers() && trim($text) !== '' ? self::read($talk, $text) : self::person($talk);
        }
    }

    /** The pages answer first. What they do not say goes to a person. */
    private static function read(Talk $talk, string $text): void
    {
        $before = $talk->lines()->whereIn('who', ['guest', 'pages'])->orderByDesc('id')->skip(1)->take(6)->get()->reverse()->values();
        $pairs = [];
        foreach ($before as $one) {
            $one->who === 'guest' ? $pairs[] = ['q' => (string) $one->text, 'a' => ''] : ($pairs === [] ?: $pairs[count($pairs) - 1]['a'] = mb_substr((string) $one->text, 0, 600));
        }
        try {
            $said = Answers::ask(mb_substr($text, 0, 500), $talk->user, $pairs);
        } catch (Refused) {
            $said = null;
        }
        if (! $said || $said->state === 'nothing') {
            self::say($talk, 'word', 'nothing');

            return;
        }
        self::say($talk, 'pages', $said->state === 'written' ? $said->answer : null, null, ['sources' => array_slice($said->sources ?? [], 0, 3)]);
    }

    /** They want a person. Somebody is here: they wait in line. Nobody: a ticket, or a message when they have no account. */
    public static function person(Talk $talk): void
    {
        if (! in_array($talk->state, ['asks', 'waits'], true)) {
            return;
        }
        if (self::here()->isNotEmpty()) {
            if ($talk->state === 'asks') {
                $talk->update(['state' => 'waits', 'waits_at' => now()]);
                self::say($talk, 'word', 'waits');
            }

            return;
        }
        self::later($talk);
    }

    /** Nobody can answer now, and still nothing is lost. */
    public static function later(Talk $talk): void
    {
        if ($talk->user && self::tickets()) {
            self::ticket($talk);

            return;
        }
        $talk->update(['state' => 'left', 'waits_at' => $talk->waits_at ?? now()]);
        self::say($talk, 'word', $talk->user || $talk->email ? 'left' : 'mail');
        if (filter_var($to = trim((string) (self::$is['mail'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            $first = (string) $talk->lines()->where('who', 'guest')->value('text');
            rescue(fn () => Mail::to($to)->send(new ChatMail('A message in the chat: '.$talk->called(), $first, url('/admin/bloxent-chat?talk='.$talk->id), 'Answer')));
        }
    }

    public static function ticket(Talk $talk): ?Ticket
    {
        if ($talk->ticket_id || ! $talk->user) {
            return $talk->ticket;
        }
        $lines = $talk->lines()->with('user')->whereIn('who', ['guest', 'team', 'pages'])->orderBy('id')->get();
        $first = $lines->firstWhere('who', 'guest');
        $text = $lines->map(fn (Line $one): string => match ($one->who) {
            'guest' => (string) $one->text,
            'team' => '**'.($one->user?->first_name ?: 'Team').":**\n".$one->text,
            default => '> '.str_replace("\n", "\n> ", mb_substr((string) ($one->text ?: collect($one->more['sources'] ?? [])->pluck('title')->implode(', ')), 0, 900)),
        })->filter()->implode("\n\n");
        $names = $lines->flatMap(fn (Line $one): array => array_column($one->more['files'] ?? [], 'name'));

        return DB::transaction(function () use ($talk, $first, $text, $names, $lines): Ticket {
            $ticket = Ticket::create(['user_id' => $talk->user_id, 'subject' => Str::limit(Str::squish((string) $first?->text), 90) ?: $names->first() ?? 'Chat', 'priority' => 'medium', 'department' => array_values((array) config('settings.ticket_departments'))[0] ?? null, 'assigned_to' => $talk->staff_id]);
            $message = $ticket->messages()->create(['user_id' => $talk->user_id, 'message' => mb_substr($text !== '' ? $text : $names->implode(', '), 0, 16000)]);
            foreach ($lines->flatMap(fn (Line $one): array => $one->more['files'] ?? []) as $file) {
                $new = 'tickets/uploads/'.Str::ulid().'.'.pathinfo((string) $file['path'], PATHINFO_EXTENSION);
                if (Storage::exists($file['path']) && Storage::copy($file['path'], $new)) {
                    $message->attachments()->create(['path' => $new, 'filename' => $file['name'], 'mime_type' => $file['mime'], 'filesize' => $file['size']]);
                }
            }
            $talk->update(['ticket_id' => $ticket->id]);
            self::say($talk, 'word', 'ticket');
            self::close($talk, false);

            return $ticket;
        });
    }

    /** Somebody of the team writes. The first answer decides whose talk it is. */
    public static function answer(Talk $talk, User $from, ?string $text, array $files = [], ?array $offer = null): Line
    {
        if ($talk->staff_id !== $from->id && ($talk->state !== 'open' || ! $talk->staff_id)) {
            self::take($talk, $from);
        }
        $talk->first_at ?? $talk->update(['first_at' => now()]);
        $line = self::say($talk, 'team', $text, $from->id, (self::keep($files) ?? []) + ($offer ? ['offer' => $offer] : []));
        self::tell($talk, $from, $line);

        return $line;
    }

    public static function take(Talk $talk, User $who): void
    {
        $talk->update(['state' => 'open', 'staff_id' => $who->id, 'waits_at' => $talk->waits_at ?? now(), 'closed_at' => null]);
        self::say($talk, 'word', 'joined', null, ['name' => $who->first_name ?: $who->name]);
    }

    /** They are gone: the answer follows them by mail, once until they are back. */
    private static function tell(Talk $talk, User $from, Line $line): void
    {
        if ($talk->isHere() || $talk->told || ! ($talk->user || $talk->email)) {
            return;
        }
        $talk->update(['told' => true]);
        $name = $from->first_name ?: $from->name;
        $text = Str::limit((string) ($line->text ?: '...'), 600);
        rescue(function () use ($talk, $name, $text): void {
            if ($talk->user) {
                NotificationHelper::sendNotification('bxchat_answer', ['name' => $name, 'text' => $text, 'url' => url('/?chat=1')], $talk->user);

                return;
            }
            $was = app()->getLocale();
            app()->setLocale($talk->language);
            try {
                Mail::to($talk->email)->send(new ChatMail(__('bxchat::t.mail_title', ['name' => $name]), $text, URL::temporarySignedRoute('bxchat.back', now()->addDays(14), ['talk' => $talk->id]), __('bxchat::t.mail_go')));
            } finally {
                app()->setLocale($was);
            }
        });
    }

    public static function close(Talk $talk, bool $say = true): void
    {
        if ($talk->state !== 'closed') {
            $talk->update(['state' => 'closed', 'closed_at' => now()]);
            $say && self::say($talk, 'word', 'closed');
        }
    }

    /** @param array<UploadedFile> $files */
    private static function keep(array $files): ?array
    {
        $out = [];
        foreach (array_slice($files, 0, 5) as $one) {
            $kind = strtolower($one->guessExtension() ?: 'txt');
            $path = $one->storeAs('chat', Str::ulid().'.'.(in_array($kind, explode(',', self::KINDS), true) ? $kind : 'txt'));
            $path && $out[] = ['path' => $path, 'name' => mb_substr(basename($one->getClientOriginalName()), -120), 'mime' => (string) $one->getMimeType(), 'size' => (int) $one->getSize()];
        }

        return $out ? ['files' => $out] : null;
    }

    public static function types(Talk $talk, string $who, ?bool $now = null): bool
    {
        $key = "bxchat.types.$talk->id.$who";
        $now === true && Cache::put($key, true, 6);

        return (bool) Cache::get($key);
    }

    /** Which number in line, beginning with one. */
    public static function number(Talk $talk): int
    {
        return Talk::where('state', 'waits')->where('waits_at', '<=', $talk->waits_at)->where('id', '!=', $talk->id)->count() + 1;
    }

    /** Runs every minute: nobody waits for nothing, and what is over is closed. */
    public static function tidy(): void
    {
        $gone = now()->subMinutes(3);
        $none = self::here()->isEmpty();
        Talk::where('state', 'waits')->where(fn ($q) => $q->where('here_at', '<', $gone)->when($none, fn ($q) => $q->orWhere('waits_at', '<', now()->subMinutes(2))))->get()->each(fn (Talk $one) => self::later($one));
        Talk::where('state', 'open')->where('here_at', '<', now()->subMinutes(30))->where('updated_at', '<', now()->subHours(12))->get()->each(fn (Talk $one) => self::close($one));
        Talk::where('state', 'asks')->where('here_at', '<', now()->subHour())->update(['state' => 'closed', 'closed_at' => now()]);
    }

    /** Runs every night. */
    public static function forget(): void
    {
        Talk::where('state', 'closed')->where('is_blocked', false)->where('updated_at', '<', now()->subDays(max(1, (int) (self::$is['keep'] ?? 180))))->get()->each(fn (Talk $one) => self::drop($one));
    }

    public static function drop(Talk $talk): void
    {
        foreach ($talk->lines()->whereNotNull('more')->get() as $one) {
            Storage::delete(array_column($one->more['files'] ?? [], 'path'));
        }
        $talk->delete();
    }

    /** "Monday to Friday, 9 to 18", only from what the owner has set. */
    public static function usual(): ?string
    {
        $days = array_map(intval(...), array_values(array_filter((array) (self::$is['days'] ?? []), is_numeric(...))));
        $from = trim((string) (self::$is['from'] ?? ''));
        $to = trim((string) (self::$is['to'] ?? ''));
        if ($days === [] || $from === '' || $to === '') {
            return null;
        }
        sort($days);
        $name = fn (int $day): string => now()->locale(app()->getLocale())->startOfWeek(1)->addDays($day - 1)->isoFormat('dddd');
        $row = count($days) > 2 && end($days) - $days[0] === count($days) - 1;
        $which = $row ? $name($days[0]).' – '.$name(end($days)) : implode(', ', array_map($name, $days));

        return __('bxchat::t.usual', ['days' => $which, 'from' => $from, 'to' => $to]);
    }

    public static function bridged(): bool
    {
        return class_exists(\Paymenter\Extensions\Servers\BloxentBridge\Models\Link::class) && Extension::where('extension', 'BloxentBridge')->where('enabled', true)->exists();
    }
}
