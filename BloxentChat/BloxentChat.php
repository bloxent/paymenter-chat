<?php

namespace Paymenter\Extensions\Others\BloxentChat;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Models\User;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentChat\Livewire\Window;
use Paymenter\Extensions\Others\BloxentChat\Models\Hello;
use Paymenter\Extensions\Others\BloxentChat\Models\Line;
use Paymenter\Extensions\Others\BloxentChat\Models\Phrase;
use Paymenter\Extensions\Others\BloxentChat\Models\Talk;

#[ExtensionMeta(
    name: 'Chat',
    description: 'Customers talk to you from every page. Your pages answer first, then your team, with cart, bills and servers of the person beside the talk.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-chat',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48bWFzayBpZD0idCI+PHJlY3Qgd2lkdGg9IjEyOCIgaGVpZ2h0PSIxMjgiIGZpbGw9IiNmZmYiLz48cmVjdCB4PSIzMyIgeT0iNDUiIHdpZHRoPSI5NCIgaGVpZ2h0PSI2NiIgcng9IjIyIiBmaWxsPSIjMDAwIi8+PC9tYXNrPjxnIG1hc2s9InVybCgjdCkiPjxyZWN0IHg9IjgiIHk9IjEwIiB3aWR0aD0iODQiIGhlaWdodD0iNTgiIHJ4PSIxNiIgZmlsbD0iIzhFODdFMCIvPjxwYXRoIGQ9Ik0yOCA2NFY4M0w1MCA2NFoiIGZpbGw9IiM4RTg3RTAiIHN0cm9rZT0iIzhFODdFMCIgc3Ryb2tlLXdpZHRoPSI0IiBzdHJva2UtbGluZWpvaW49InJvdW5kIi8+PC9nPjxyZWN0IHg9IjQwIiB5PSI1MiIgd2lkdGg9IjgwIiBoZWlnaHQ9IjUyIiByeD0iMTYiIGZpbGw9IiNGMkFCNjIiLz48cGF0aCBkPSJNMTAwIDEwMFYxMTlMNzggMTAwWiIgZmlsbD0iI0YyQUI2MiIgc3Ryb2tlPSIjRjJBQjYyIiBzdHJva2Utd2lkdGg9IjQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiLz48Y2lyY2xlIGN4PSI2MiIgY3k9Ijc4IiByPSI1LjUiIGZpbGw9IiM3QTRBMUMiLz48Y2lyY2xlIGN4PSI4MCIgY3k9Ijc4IiByPSI1LjUiIGZpbGw9IiM3QTRBMUMiLz48Y2lyY2xlIGN4PSI5OCIgY3k9Ijc4IiByPSI1LjUiIGZpbGw9IiM3QTRBMUMiLz48cmVjdCB4PSIyNCIgeT0iMjYiIHdpZHRoPSI0NCIgaGVpZ2h0PSI3IiByeD0iMy41IiBmaWxsPSIjRUFFNkZDIi8+PC9zdmc+',
)]
class BloxentChat extends Extension
{
    private const string PATH = 'extensions/Others/BloxentChat/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'guests', 'type' => 'checkbox', 'label' => 'Also for people without an account', 'default' => true, 'required' => false],
            ['name' => 'first', 'type' => 'checkbox', 'label' => 'Your pages answer first', 'default' => true, 'required' => false, 'description' => 'Needs our extension Answers. One press brings a person.'],
            ['name' => 'files', 'type' => 'select', 'label' => 'Who may send pictures and files', 'options' => ['none' => 'Nobody', 'customers' => 'People with an account', 'all' => 'Everybody'], 'default' => 'customers', 'required' => false],
            ['name' => 'days', 'type' => 'select', 'label' => 'Days you are usually here', 'multiple' => true, 'database_type' => 'array', 'options' => ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday'], 'required' => false, 'description' => 'Only a hint for visitors. Whether somebody is here right now is decided by the switch on the page Chat.'],
            ['name' => 'from', 'type' => 'text', 'label' => 'From', 'placeholder' => '9:00', 'required' => false],
            ['name' => 'to', 'type' => 'text', 'label' => 'To', 'placeholder' => '18:00', 'required' => false],
            ['name' => 'mail', 'type' => 'text', 'label' => 'Send messages of people without an account to this address', 'placeholder' => 'help@example.com', 'required' => false, 'description' => 'Only when nobody was here. Customers get a ticket instead.'],
            ['name' => 'privacy', 'type' => 'text', 'label' => 'Address of your privacy page', 'placeholder' => '/privacy', 'required' => false, 'description' => 'Shown to people without an account before they write.'],
            ['name' => 'keep', 'type' => 'number', 'label' => 'Delete finished talks after so many days', 'default' => 180, 'required' => false],
        ];
    }

    public function boot(): void
    {
        foreach (['guests', 'first', 'files', 'days', 'from', 'to', 'mail', 'privacy', 'keep'] as $key) {
            Talks::$is[$key] = $this->config($key);
        }
        View::addNamespace('bxchat', __DIR__.'/resources/views');
        Lang::addNamespace('bxchat', __DIR__.'/lang');
        Livewire::component('bxchat.window', Window::class);
        foreach ([Talk::class, Phrase::class, Hello::class] as $one) {
            Gate::policy($one, ChatPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxchat.view' => 'Read the chat', 'admin.bxchat.update' => 'Answer in the chat, and change phrases and greetings']);

        Route::middleware(['web', 'throttle:120,1'])->group(function (): void {
            Route::get('/chat/now', [Door::class, 'now'])->name('bxchat.now');
            Route::get('/chat/file/{line}/{number}', [Door::class, 'file'])->whereNumber(['line', 'number'])->name('bxchat.file');
            Route::get('/chat/back/{talk}', [Door::class, 'back'])->whereNumber('talk')->middleware('signed')->name('bxchat.back');
            Route::get('/chat/team', [Door::class, 'team'])->middleware('auth')->name('bxchat.team');
        });

        Event::listen('body', function (): ?array {
            if (! (Talks::$is['guests'] ?? true) && ! Auth::check()) {
                return null;
            }
            $here = Talks::here()->isNotEmpty();
            $talk = Talks::running();

            return ['view' => view('bxchat::shell', ['here' => $here, 'has' => (bool) $talk, 'new' => $talk ? $talk->lines()->where('id', '>', $talk->seen)->whereIn('who', ['team', 'pages'])->count() : 0, 'hellos' => $talk ? [] : Hello::where('is_on', true)->orderBy('id')->get()->filter(fn (Hello $one): bool => ($here || ! $one->only_here) && (! $one->language || $one->language === app()->getLocale()))->map(fn (Hello $one): array => ['id' => $one->id, 'path' => $one->path, 'text' => $one->text, 'seconds' => $one->seconds])->values()->all()])];
        });

        // Rings on every page of the admin area, for those who said that they are here.
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, fn (): string => Auth::user()?->hasPermission('admin.bxchat.view') ? view('bxchat::bell')->render() : '');

        Event::listen('bxguard.data', fn (User $user): array => ['chat' => Talk::with('lines')->where('user_id', $user->id)->get()->map(fn (Talk $one): array => ['since' => (string) $one->created_at, 'lines' => $one->lines->whereIn('who', ['guest', 'team', 'pages'])->map(fn (Line $line): array => ['from' => $line->who, 'text' => $line->text, 'at' => (string) $line->created_at])->values()->all()])->all()]);
        Event::listen('bxguard.forget', fn (User $user) => Talk::where('user_id', $user->id)->get()->each(fn (Talk $one) => Talks::drop($one)));

        if (app()->runningInConsole()) {
            Schedule::call(fn () => Talks::tidy())->name('bxchat-tidy')->everyMinute()->withoutOverlapping(10)->onOneServer();
            Schedule::call(fn () => Talks::forget())->name('bxchat-forget')->dailyAt('04:40')->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        Storage::deleteDirectory('chat');
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
