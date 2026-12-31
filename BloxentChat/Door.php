<?php

namespace Paymenter\Extensions\Others\BloxentChat;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentChat\Models\Here;
use Paymenter\Extensions\Others\BloxentChat\Models\Line;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The small questions both windows ask again and again. A window is only drawn again when the stamp is another one. */
class Door
{
    public function now(Request $request): JsonResponse
    {
        if (! $talk = Talks::running()) {
            return new JsonResponse(['stamp' => '', 'new' => 0]);
        }
        $page = $request->query('at');
        $cart = Cookie::get('cart');
        // Quietly: this is no change to the talk.
        Talk::withoutTimestamps(fn () => $talk->update(['here_at' => now(), 'told' => false] + (is_string($page) && str_starts_with($page, '/') ? ['page' => mb_substr($page, 0, 300)] : []) + (is_string($cart) ? ['cart' => mb_substr($cart, 0, 40)] : [])));
        Talks::types($talk, 'guest', $request->boolean('types') ?: null);

        return new JsonResponse(['stamp' => implode('.', [$talk->last, $talk->state, $talk->read, (int) Talks::types($talk, 'team'), $talk->state === 'waits' ? Talks::number($talk) : '', (int) Talks::here()->isNotEmpty()]), 'new' => $talk->lines()->where('id', '>', $talk->seen)->whereIn('who', ['team', 'pages'])->count()]);
    }

    public function team(Request $request): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user->hasPermission('admin.bxchat.view'), 403);
        $me = Here::where('user_id', $user->id)->first();
        $me?->is_on && $me->update(['seen_at' => now()]);
        $talk = is_numeric($id = $request->query('talk')) ? Talk::find((int) $id) : null;
        if ($talk && $request->boolean('types') && $user->hasPermission('admin.bxchat.update')) {
            Talks::types($talk, 'team', true);
        }

        return new JsonResponse(['on' => (bool) $me?->is_on, 'waits' => Talk::whereIn('state', ['waits', 'left'])->where('is_blocked', false)->count(), 'mine' => Talk::where('state', 'open')->where('staff_id', $user->id)->whereColumn('last', '>', 'read')->whereHas('lines', fn ($q) => $q->where('who', 'guest')->whereColumn('ext_bloxent_chat_lines.id', '>', 'ext_bloxent_chat_talks.read'))->count(),
            'stamp' => implode('.', [Talk::max('last'), Talk::where('state', '!=', 'closed')->count(), (string) Talk::max('updated_at'), $talk?->seen, (int) ($talk && Talks::types($talk, 'guest')), (int) $talk?->isHere(), $talk?->page, $talk?->cart])]);
    }

    /** A file is only for the two sides of its talk. */
    public function file(Line $line, int $number): StreamedResponse
    {
        $user = Auth::user();
        abort_unless(($line->who !== 'note' && Talks::mine()?->id === $line->talk_id) || $user?->hasPermission('admin.bxchat.view'), 404);
        $file = $line->more['files'][$number] ?? null;
        abort_unless($file && Storage::exists($file['path']), 404);
        $head = ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        return self::shown($file) ? Storage::response($file['path'], $file['name'], $head) : Storage::download($file['path'], $file['name'], ['Content-Type' => 'application/octet-stream'] + $head);
    }

    public static function shown(array $file): bool
    {
        return in_array($file['mime'], ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true);
    }

    /** From the mail back into the talk, for somebody without an account. */
    public function back(Talk $talk): RedirectResponse
    {
        abort_if($talk->user_id && $talk->user_id !== Auth::id(), 404);
        $talk->user_id || Cookie::queue(Talks::COOKIE, $talk->key, 60 * 24 * 30);

        return redirect('/?chat=1');
    }
}
