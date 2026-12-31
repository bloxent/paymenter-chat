<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
require '/tmp/bx-assert.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Cart, CartItem, Category, ConfigOption, Coupon, Currency, Order, Product, Role, Ticket, User};
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{Auth, Cache, Cookie, DB, Event, Facade, Mail, RateLimiter, Schema, Route, Storage, URL};
use Illuminate\Support\{Once, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentChat\{ChatMail, Door, Offer, Talks};
use Paymenter\Extensions\Others\BloxentChat\Admin\Pages\{Desk, Numbers};
use Paymenter\Extensions\Others\BloxentChat\Admin\Resources\{HelloResource, PhraseResource};
use Paymenter\Extensions\Others\BloxentChat\Livewire\Window;
use Paymenter\Extensions\Others\BloxentChat\Models\{Hello, Here, Line, Phrase, Talk};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what\n       want ".json_encode($want, 320)."\n       got  ".Str::limit(json_encode($got, 320), 500)."\n";
}
function has(string $what, string $needle, string $in, bool $want = true): void { is($what, $want, str_contains(html_entity_decode($in, ENT_QUOTES), $needle)); }
function status(Closure $do): int { try { $r = $do(); return $r instanceof Symfony\Component\HttpFoundation\Response ? $r->getStatusCode() : 200; } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } }

if (! Schema::hasTable('ext_bloxent_chat_talks')) { echo "Turn the extension on first.\n"; exit(1); }
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
$end = fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app());
Event::listen(Illuminate\Foundation\Events\Terminating::class, $end);
try {
    Mail::fake(); Storage::fake(); Cache::setDefaultDriver('array'); config(['cache.limiter' => 'array', 'settings.mail_must_verify' => false, 'settings.tax_enabled' => false, 'settings.tickets_disabled' => false, 'settings.ticket_departments' => ['Support'], 'settings.mail_disable' => false]);
    foreach ([Line::class, Talk::class, Here::class, Hello::class, Phrase::class] as $one) { $one::query()->delete(); }
    $code = Currency::first()->code; config(['settings.default_currency' => $code]);
    $person = fn (?int $role = null, string $name = 'Anna') => User::withoutEvents(fn () => User::create(['first_name' => $name, 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x', 'role_id' => $role]))->fresh();
    $role = fn (array $may) => Role::create(['name' => 't'.Str::random(6), 'permissions' => $may])->id;
    $chief = $person($role(['admin.bxchat.view', 'admin.bxchat.update', 'admin.services.view', 'admin.invoices.view', 'admin.orders.view', 'admin.tickets.view']), 'Mona'); $other = $person($role(['admin.bxchat.view', 'admin.bxchat.update']), 'Omar'); $reader = $person($role(['admin.bxchat.view']), 'Rita');
    $here = function (User $u, bool $on = true) { Here::updateOrCreate(['user_id' => $u->id], ['is_on' => $on, 'seen_at' => now()]); };
    // The browser of one visitor: the account and what lies in the cookies.
    $as = function (?User $u, array $cookies = []) { app('auth')->forgetGuards(); $r = Request::create('/', 'GET', [], $cookies); $r->setLaravelSession(app('session.store')); app()->instance('request', $r); Facade::clearResolvedInstance('request'); Once::flush(); session()->flush(); foreach (Cookie::getQueuedCookies() as $c) Cookie::unqueue($c->getName()); if ($u) Auth::login($u); };
    $win = function (?User $u, ?Talk $t = null) use ($as) { $as($u, $t && ! $u ? ['bxchat' => $t->key] : []); return Livewire::withCookies(['bxchat' => $t && ! $u ? $t->key : 'none'])->test(Window::class); };
    $desk = function (User $u, ?Talk $t = null) use ($as) { $as($u); Filament\Facades\Filament::setCurrentPanel('admin'); return Livewire::withQueryParams($t ? ['talk' => $t->id] : [])->test(Desk::class); };
    $say = fn (Talk $t) => $t->lines()->orderBy('id')->get()->map(fn ($l) => $l->who === 'word' ? "($l->text)" : "$l->who:$l->text")->all();
    Talks::$is = ['guests' => true, 'first' => false, 'files' => 'customers', 'keep' => 180];

    // Nobody is here: a customer gets a ticket.
    $a = $person(); $l = $win($a); has('nobody here', 'your message becomes a ticket', $l->html()); $l->set('text', "My server is slow\nsince noon <b>")->call('send')->assertHasNoErrors();
    $t = Talk::where('user_id', $a->id)->first(); is('talk over', 'closed', $t->state); $k = Ticket::find($t->ticket_id); is('ticket of the customer', $a->id, $k?->user_id); is('subject in one line', 'My server is slow since noon <b>', $k->subject); is('department', 'Support', $k->department); has('the message in it', 'since noon', $k->messages()->first()->message);
    has('link to the ticket', route('tickets.show', $k), $l->html()); has('escaped', 'since noon &lt;b&gt;', $l->html() === '' ? '' : str_replace('&amp;', '&', htmlspecialchars_decode('')).$l->html(), str_contains($l->html(), 'since noon <b>') ? true : str_contains(html_entity_decode($l->html()), '&lt;b&gt;'));
    is('no tag of others', false, str_contains($l->html(), 'noon <b>')); is('no question whether it helped', false, str_contains($l->html(), 'Did that help you?'));
    $l->call('again'); has('a new one begins', 'your message becomes a ticket', $l->html()); is('nothing empty is sent', 1, tap($l, fn ($l) => $l->set('text', '   ')->call('send')) ? Talk::where('user_id', $a->id)->count() : 0);

    // Nobody is here, no account: an address is asked for.
    $l = $win(null); has('hint', 'the answer comes to your email', $l->html()); $l->set('text', 'Hi')->call('send')->assertHasErrors(['name', 'email']); is('nothing kept', 0, Talk::whereNull('user_id')->count());
    Talks::$is['mail'] = 'help@example.com'; $l->set('name', 'Tom')->set('email', 'tom@example.com')->call('send')->assertHasNoErrors(); $g = Talk::whereNull('user_id')->first(); is('a message', 'left', $g->state); is('what happened', ['guest:Hi', '(left)'], $say($g)); is('the cookie', $g->key, Cookie::queued('bxchat')?->getValue()); is('only for the server', true, Cookie::queued('bxchat')->isHttpOnly());
    Mail::assertSent(ChatMail::class, fn ($m) => $m->hasTo('help@example.com') && str_contains($m->content()->htmlString, 'talk='.$g->id)); has('drawn right after it began', 'The answer comes by email', $l->html());

    // Whose talk it is.
    $as(null); is('a stranger sees nothing', null, Talks::mine()); $as(null, ['bxchat' => 'wrong']); is('a wrong key opens nothing', null, Talks::mine()); $as(null, ['bxchat' => $t->key]); is('a talk of an account never by cookie', null, Talks::mine()); $as(null, ['bxchat' => $g->key]); is('the right one', $g->id, Talks::mine()?->id);
    $b = $person(null, 'Tom'); $as($b, ['bxchat' => $g->key]); is('signed in afterwards: goes on', $g->id, Talks::mine()?->id); is('and is theirs now', $b->id, $g->fresh()->user_id); $as(null, ['bxchat' => $g->key]); is('and not in the old browser', null, Talks::mine()); $as($a, ['bxchat' => $g->key]); is('nor for others', $t->id, Talks::mine()?->id);

    // Somebody is here.
    $here($chief); is('here', [$chief->id], Talks::here()->all()); $c = $person(null, 'Clara'); $l = $win($c); has('says so', 'We are here', $l->html()); $l->set('text', 'How do I upload a map? https://example.com/a?b=1&c=2.')->call('send'); $t = Talk::where('user_id', $c->id)->first();
    is('waits', 'waits', $t->state); has('its number', 'You are number 1 in line', $l->html()); has('address as a link', 'href="https://example.com/a?b=1&c=2"', $l->html()); has('the dot is not part of it', '</a>.', $l->html());
    $d = $person(null, 'Dan'); $win($d)->set('text', 'Me too')->call('send'); $t2 = Talk::where('user_id', $d->id)->first(); DB::table('ext_bloxent_chat_talks')->where('id', $t2->id)->update(['waits_at' => now()->addSecond()]); is('second in line', 2, Talks::number($t2->fresh()));

    // The team answers.
    $p = $desk($chief, $t); has('who waits', 'Waits for you', $p->html()); has('the question', 'How do I upload a map?', $p->html()); has('since when', 'Customer since', $p->html()); is('badge, with the message from before', '3', Desk::getNavigationBadge()); is('reading does not say read', 0, (int) $t->fresh()->read);
    $p->set('text', "With SFTP.\nSecond line")->call('send')->assertHasNoErrors(); $t->refresh(); is('taken by answering', [$chief->id, 'open'], [$t->staff_id, $t->state]); is('order', ['(waits)', '(joined)', "team:With SFTP.\nSecond line"], array_slice($say($t), 1)); is('time of the first answer', true, (bool) $t->first_at); is('read', true, $t->read >= $t->lines()->where('who', 'guest')->max('id'));
    $l = $win($c); has('name of the helper', 'Mona is here now', $l->html()); has('the answer', 'With SFTP.', $l->html()); has('not the last name', 'Mona Lang', $l->html(), false); is('seen by the customer', $t->fresh()->last, $t->fresh()->seen);
    $as($chief); $p->set('note', true)->set('text', 'Careful, was angry')->call('send'); is('a note', 'note', $t->lines()->orderByDesc('id')->value('who')); has('the team reads it', 'Careful, was angry', $p->html()); has('the customer never', 'Careful', $win($c)->html(), false); is('and is not told', $t->last, $t->fresh()->last);
    $as($chief); $p->call('give', $other->id); is('given on', $other->id, $t->fresh()->staff_id); $p->call('give', $reader->id); is('not to who may not write', $other->id, $t->fresh()->staff_id); $p->call('take'); is('taken back', $chief->id, $t->fresh()->staff_id);

    // Who may only read, may only read.
    foreach (['send', 'take', 'finish', 'ticket', 'remove'] as $m) { is("reader: $m", 403, status(fn () => tap($desk($reader, $t)->set('text', 'x')->call($m), fn ($x) => $x->assertForbidden()) ? throw new Symfony\Component\HttpKernel\Exception\HttpException(403) : null)); } is('nothing happened', 'open', $t->fresh()?->state);
    $as($reader); is('reader opens the page', true, Desk::canAccess()); $as($c); is('customers do not', false, Desk::canAccess()); is('nor the numbers', false, Numbers::canAccess());

    // The small questions of the windows.
    $door = app(Door::class); $as($c); $r = $door->now(Request::create('/chat/now', 'GET', ['at' => '/cart', 'types' => 1]))->getData(true); is('nothing new', 0, $r['new']); is('page is kept', '/cart', $t->fresh()->page); is('writes now', true, Talks::types($t, 'guest')); $same = $door->now(Request::create('/chat/now', 'GET', ['at' => 'https://evil.example']))->getData(true)['stamp']; is('same stamp', $r['stamp'], $same); is('no foreign page', '/cart', $t->fresh()->page);
    Talks::answer($t->fresh(), $chief, 'More'); $r = $door->now(Request::create('/chat/now'))->getData(true); is('one new', 1, $r['new']); is('other stamp', false, $r['stamp'] === $same);
    is('team only for the team', 403, status(fn () => $door->team(Request::create('/chat/team')))); $as($chief); $x = $door->team(Request::create('/chat/team', 'GET', ['talk' => $t->id, 'types' => 1]))->getData(true); is('who waits', 2, $x['waits']); is('on', true, $x['on']); $as($c); has('team writes', '1', explode('.', $door->now(Request::create('/chat/now'))->getData(true)['stamp'])[3]);
    $as($reader); Cache::flush(); $door->team(Request::create('/chat/team', 'GET', ['talk' => $t->id, 'types' => 1])); is('a reader does not write', false, Talks::types($t, 'team'));
    $as(null); is('without a talk', '', $door->now(Request::create('/chat/now'))->getData(true)['stamp']);

    // Files.
    $l = $win($c); $l->set('files', [UploadedFile::fake()->image('map.png', 20, 20)])->call('send')->assertHasNoErrors(); $f = $t->lines()->where('who', 'guest')->orderByDesc('id')->first(); is('kept', 'map.png', $f->more['files'][0]['name']); Storage::assertExists($f->more['files'][0]['path']); has('shown', route('bxchat.file', [$f->id, 0]), $l->html());
    is('the customer sees it', 200, status(fn () => $door->file($f, 0))); is('as a picture', 'inline', explode(';', $door->file($f, 0)->headers->get('content-disposition'))[0]); is('never guessed', 'nosniff', $door->file($f, 0)->headers->get('x-content-type-options')); $as($d); is('others do not', 404, status(fn () => $door->file($f, 0))); $as(null); is('nor guests', 404, status(fn () => $door->file($f, 0))); $as($chief); is('the team does', 200, status(fn () => $door->file($f, 0))); is('no number that is not there', 404, status(fn () => $door->file($f, 7)));
    $l = $win($c); $l->set('files', [UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>')])->call('send')->assertHasErrors('files.0'); $l->set('files', [UploadedFile::fake()->create('big.png', 6000, 'image/png')])->call('send')->assertHasErrors('files.0');
    $l = $win($c); $l->set('files', [UploadedFile::fake()->createWithContent('a.log', 'line')])->call('send'); $log = $t->lines()->where('who', 'guest')->orderByDesc('id')->first(); $as($c); is('a log is downloaded', 'attachment', explode(';', $door->file($log, 0)->headers->get('content-disposition'))[0]);
    Talks::$is['files'] = 'none'; $before = $t->lines()->count(); $win($c)->set('files', [UploadedFile::fake()->image('b.png')])->call('send'); is('switched off', $before, $t->lines()->count()); has('no clip', 'type="file"', $win($c)->html(), false); Talks::$is['files'] = 'customers'; $as(null); is('guests may not', false, Window::mayFiles()); Talks::$is['files'] = 'all'; is('unless all may', true, Window::mayFiles()); Talks::$is['files'] = 'customers';

    // A cart put together for them.
    $cat = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]);
    $product = fn (string $name, string $many = 'combined', ?int $stock = null) => tap(Product::create(['name' => $name, 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $cat->id, 'stock' => $stock, 'allow_quantity' => $many]), fn ($p) => $p->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['currency_code' => $code, 'price' => 5, 'setup_fee' => 0]));
    $p1 = $product('Small'); $p2 = $product('With memory', 'disabled'); $p3 = $product('Asks for a word'); $p4 = $product('Sold out', 'combined', 0);
    $mem = ConfigOption::create(['name' => 'Memory', 'type' => 'select', 'env_variable' => 'MEM']); $kids = array_map(fn ($n) => tap(ConfigOption::create(['name' => "$n GB", 'parent_id' => $mem->id]), fn ($o) => $o->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['currency_code' => $code, 'price' => $n, 'setup_fee' => 0])), [2, 8]); App\Models\ConfigOptionProduct::create(['product_id' => $p2->id, 'config_option_id' => $mem->id]);
    $word = ConfigOption::create(['name' => 'Word', 'type' => 'text', 'env_variable' => 'W']); App\Models\ConfigOptionProduct::create(['product_id' => $p3->id, 'config_option_id' => $word->id]); $plan = fn ($p) => $p->plans()->first()->id;
    $p = $desk($chief, $t); $p->set('offers', true)->call('addProduct', $p1->id)->call('addProduct', $p2->id); has('to be set', 'Memory', $p->html()); $p->set('offer.0.many', 3)->set("offer.1.options.$mem->id", $kids[1]->id)->set('text', 'Take this')->call('send')->assertHasNoErrors(); is('builder is empty again', [], $p->get('offer'));
    $o = $t->lines()->where('who', 'team')->orderByDesc('id')->first(); is('offer', 2, count($o->more['offer']['items'])); $rows = Offer::rows($o->more['offer']); has('sum of three', '15', $rows[0]['price']); has('with the memory', '13', $rows[1]['price']); is('says what was chosen', 'Memory: 8 GB', $rows[1]['chosen']); $l = $win($c); has('the customer sees it', 'Put it into my cart', $l->html()); has('with words', '3 × Small', $l->html());
    $l->call('take', $o->id)->assertRedirect(route('cart')); $items = CartItem::whereIn('product_id', [$p1->id, $p2->id])->orderBy('product_id')->get(); is('in the cart', [[$p1->id, 3], [$p2->id, 1]], $items->map(fn ($i) => [$i->product_id, $i->quantity])->all()); is('the choice too', $kids[1]->id, collect($items[1]->config_options)->first()->value ?? collect($items[1]->config_options)->first()['value']);
    $as($d); is('not for others', null, Livewire::test(Window::class)->call('take', $o->id)->effects['redirect'] ?? null);
    is('a word is missing: goes to its page', true, str_contains(tap(Offer::take(['items' => [['product' => $p3->id, 'plan' => $plan($p3)]]]), fn () => null), "/$p3->slug/checkout")); is('a plan of another product', [], Offer::rows(['items' => [['product' => $p1->id, 'plan' => $plan($p2)]]])); is('sold out', true, Offer::rows(['items' => [['product' => $p4->id, 'plan' => $plan($p4)]]])[0]['gone']); $x = null; try { Offer::take(['items' => [['product' => $p4->id, 'plan' => $plan($p4)]]]); } catch (App\Exceptions\DisplayException $e) { $x = $e->getMessage(); } is('says so', 'This is not sold any more.', $x);

    // Beside the talk.
    $order = Order::create(['user_id' => $c->id, 'currency_code' => $code]); $order->services()->create(['user_id' => $c->id, 'product_id' => $p1->id, 'plan_id' => $plan($p1), 'price' => 5, 'quantity' => 1, 'currency_code' => $code, 'status' => 'active', 'expires_at' => now()->addMonth()]); $basket = Cart::create(['user_id' => $c->id, 'currency_code' => $code])->fresh(); $basket->items()->create(['product_id' => $p2->id, 'plan_id' => $plan($p2), 'quantity' => 1, 'config_options' => [], 'checkout_config' => []]); $t->update(['cart' => $basket->ulid]);
    $h = $desk($chief, $t)->html(); has('services', 'Services', $h); has('cart', 'In the cart now', $h); $h = $desk($other, $t->fresh())->html(); has('only who may see services', '<h3>Services</h3>', $h, false); has('and orders', 'In the cart now', $h, false); $t->update(['cart' => tap(Cart::create(['user_id' => $d->id, 'currency_code' => $code])->fresh(), fn ($x) => $x->items()->create(['product_id' => $p1->id, 'plan_id' => $plan($p1), 'quantity' => 1, 'config_options' => [], 'checkout_config' => []]))->ulid]); has('never the cart of others', 'In the cart now', $desk($chief, $t->fresh())->html(), false);

    // They left: the answer follows.
    Mail::fake(); $g2 = Talk::create(['key' => Str::random(40), 'name' => 'Lea', 'email' => 'lea@example.com', 'language' => 'de', 'state' => 'left', 'here_at' => now()->subHour(), 'waits_at' => now()->subHour()]); Talks::say($g2, 'guest', 'Hallo'); Talks::answer($g2, $chief, 'Guten Tag <i>'); Talks::answer($g2->fresh(), $chief, 'Und noch etwas'); Mail::assertSent(ChatMail::class, 1);
    Mail::assertSent(ChatMail::class, function ($m) use (&$link) { $link = $m->link; return $m->hasTo('lea@example.com') && $m->title === 'Mona hat dir geantwortet' && str_contains($m->content()->htmlString, 'Guten Tag &lt;i&gt;'); }); is('back in our language', 'en', app()->getLocale());
    is('signed', true, URL::hasValidSignature(Request::create($link))); is('not when changed', false, URL::hasValidSignature(Request::create(str_replace("back/$g2->id", "back/$t->id", $link)))); $as(null); $door->back($g2->fresh()); is('opens the talk again', $g2->key, Cookie::queued('bxchat')?->getValue()); is('never one of an account', 404, status(fn () => $door->back($t->fresh())));
    $as(null, ['bxchat' => $g2->key]); $door->now(Request::create('/chat/now')); is('back: the next one may be sent', false, $g2->fresh()->told);
    DB::table('ext_bloxent_chat_talks')->where('id', $t->id)->update(['here_at' => now()->subHour(), 'told' => false]); $n = DB::table('notifications')->count(); Talks::answer($t->fresh(), $chief, 'Are you there?'); is('an account gets our notice', true, $t->fresh()->told); $here($c, false);

    // Over.
    $l = $win($c); $l->call('done'); is('closed', 'closed', $t->fresh()->state); has('asks', 'Did that help you?', $l->html()); $l->call('helped', false); has('what was missing', 'What was missing?', $l->html()); $l->set('word', 'Faster please')->call('tell'); is('kept', [false, 'Faster please'], [$t->fresh()->helped, $t->fresh()->word]); has('thanks', 'Thank you!', $l->html());
    $h = tap($desk($chief), fn ($x) => $x->set('tab', 'closed'))->html(); has('in the list', 'Clara', $h); $h = tap($desk($chief), fn ($x) => $x->set('find', 'With SFTP'))->html(); has('found by its words', 'Clara', $h); $h = tap($desk($chief), fn ($x) => $x->set('find', '%'))->html(); has('a sign is a sign', 'Nothing found.', $h);

    // Blocked, deleted.
    $desk($chief, $t2)->call('block', true); $l = $win($d); has('told', 'You cannot write here any more', $l->html()); $n = $t2->lines()->count(); $l->set('text', 'But')->call('send'); $l->call('again'); is('nothing goes in', [$n, 1], [$t2->lines()->count(), Talk::where('user_id', $d->id)->count()]); $desk($chief, $t2)->call('block', false); $l = $win($d); $l->call('again')->set('text', 'Now?')->call('send'); is('may again', 2, Talk::where('user_id', $d->id)->count());
    $path = $f->more['files'][0]['path']; $desk($chief, $t)->call('remove'); is('gone', null, Talk::find($t->id)); Storage::assertMissing($path);

    // Too much at once.
    $e = $person(null, 'Eva'); $l = $win($e); foreach (range(1, 23) as $i) { $l->set('text', "n$i")->call('send'); } is('twenty a minute', 20, Line::where('user_id', $e->id)->count());

    // Every minute.
    $new = fn (array $x, ?User $u = null) => tap(Talk::create($x + ['key' => Str::random(40), 'user_id' => $u?->id, 'here_at' => now()]), fn ($t) => Talks::say($t, 'guest', 'Q '.$t->id)); $w1 = $new(['state' => 'waits', 'waits_at' => now()->subMinutes(5), 'here_at' => now()->subMinutes(5)], $person()); $w2 = $new(['state' => 'waits', 'waits_at' => now()->subMinutes(5)], $person()); $w3 = $new(['state' => 'waits', 'waits_at' => now()->subMinutes(5), 'here_at' => now()->subMinutes(5), 'name' => 'X']); $w4 = $new(['state' => 'asks', 'here_at' => now()->subHours(2)]); $w5 = $new(['state' => 'open', 'staff_id' => $chief->id, 'here_at' => now()->subDay()]); DB::table('ext_bloxent_chat_talks')->where('id', $w5->id)->update(['updated_at' => now()->subDay()]);
    Talks::tidy(); is('left while waiting: a ticket', true, (bool) $w1->fresh()->ticket_id); is('still waits, somebody is here', 'waits', $w2->fresh()->state); is('no account: a message', 'left', $w3->fresh()->state); is('asks for the address', '(mail)', last($say($w3))); is('old question closed', 'closed', $w4->fresh()->state); is('old talk closed', 'closed', $w5->fresh()->state);
    $l = $win(null, $w3); $l->set('email', 'nope')->call('address')->assertHasErrors('email'); $l->set('email', 'x@example.com')->call('address')->assertHasNoErrors(); is('address there', 'x@example.com', $w3->fresh()->email); $here($chief, false); $here($c, false); Talks::tidy(); is('the team went away: a ticket', true, (bool) $w2->fresh()->ticket_id);
    Here::where('user_id', $chief->id)->update(['is_on' => true, 'seen_at' => now()->subMinutes(3)]); is('a closed browser is away', 0, Talks::here()->count());
    DB::table('ext_bloxent_chat_talks')->where('id', $w4->id)->update(['updated_at' => now()->subDays(200)]); Talks::forget(); is('old ones are deleted', null, Talk::find($w4->id)); is('others stay', true, (bool) Talk::find($w5->id));

    // The pages answer first.
    if (class_exists(Paymenter\Extensions\Others\BloxentAnswers\Answers::class) && Route::has('bxanswers.ask')) {
        Paymenter\Extensions\Others\BloxentAnswers\Service::$is = ['service' => 'none']; Paymenter\Extensions\Others\BloxentAnswers\Models\Fact::create(['question' => 'Do you sell purple bananas?', 'answer' => 'No, only servers.'] + (Schema::hasColumn('ext_bloxent_answers_facts', 'is_on') ? ['is_on' => true] : [])); Cache::flush(); Talks::$is['first'] = true; $u = $person(); $here($chief, false); $l = $win($u); has('says how, and that nobody is here', 'Nobody is here right now, but', $l->html()); $here($chief); $l = $win($u); has('says how', 'one press brings a person', $l->html()); $here($chief, false); $l = $win($u);
        $l->set('text', 'Do you sell purple bananas?')->call('send'); $q = Talk::where('user_id', $u->id)->first(); is('still with the pages', 'asks', $q->state); has('their answer', 'only servers', $l->html()); has('one press to the team', 'Make a ticket of it', $l->html()); $l->set('text', 'zzqqxx yyvvww kkjjhh')->call('send'); has('not known', 'Our pages do not say that', $l->html()); $here($chief); $l->call('person'); is('now a person', 'waits', $q->fresh()->state); $l->call('later'); is('or a ticket', true, (bool) $q->fresh()->ticket_id); has('the ticket knows what the pages said', '> ', Ticket::find($q->fresh()->ticket_id)->messages()->first()->message);
        $q2 = Talks::begin('Z', null); Talks::say($q2, 'guest', 'purple bananas'); $p = $desk($chief, $q2); $p->call('look'); has('for the team too', 'only servers', json_encode($p->get('places'))); Talks::$is['first'] = false;
    }

    // Phrases, greetings, numbers.
    Phrase::create(['name' => 'Restart', 'text' => 'Hello {name}']); has('phrases on the page', 'Hello {name}', stripslashes($desk($chief, Talk::latest('id')->first())->html())); Filament\Facades\Filament::setCurrentPanel('admin'); $as($chief);
    $l = Livewire::test(HelloResource\Pages\ManageHellos::class)->mountAction('create'); foreach (['text' => 'Questions?', 'path' => 'cart', 'seconds' => 5] as $k => $v) $l->set("mountedActions.0.data.$k", $v); $l->call('callMountedAction'); is('a path begins with /', 0, Hello::count()); $l->set('mountedActions.0.data.path', '/cart*')->call('callMountedAction'); is('made', '/cart*', Hello::first()?->path);
    $l = Livewire::test(PhraseResource\Pages\ManagePhrases::class); has('list', 'Restart', $l->html()); $as($reader); is('a reader makes none', false, PhraseResource::canCreate()); $as($chief);
    $h = Livewire::test(Numbers::class)->html(); has('numbers', 'When people ask for a person', $h); has('who answered', 'Mona', $h); Talk::query()->update(['helped' => null]); is('no word is not a no', 0, (int) (fn () => $this->getViewData())->call(new Numbers)['team']->sum('no')); is('time in words', ['45 s', '3 min', '2 h', 'Nobody yet'], array_map(Numbers::time(...), [45, 180, 7200, null]));
    Filament\Facades\Filament::setCurrentPanel(null);

    // On every page of the shop.
    $here($chief); $as(null); $shell = fn () => collect(Event::dispatch('body'))->flatten(1)->filter(fn ($v) => $v instanceof Illuminate\View\View && $v->name() === 'bxchat::shell')->first()?->render(); has('the key', 'bxc-key', (string) $shell()); has('greeting', '\/cart*', (string) $shell()); $here($chief, false); has('greets only when somebody is here', '\/cart*', (string) $shell(), false);
    Talks::$is['days'] = ['1', '2', '3', '4', '5']; Talks::$is['from'] = '9:00'; Talks::$is['to'] = '18:00'; has('usually', 'Monday – Friday, 9:00 to 18:00', (string) Talks::usual()); Talks::$is['days'] = ['6', '1']; has('single days', 'Monday, Saturday', (string) Talks::usual()); Talks::$is['days'] = null; is('not set', null, Talks::usual());
    foreach (['en', 'ar', 'de', 'es', 'fr', 'ru', 'zh'] as $x) { app()->setLocale($x); foreach (['asks', 'waits', 'left', 'open', 'closed'] as $s) { $y = $new(['state' => $s, 'waits_at' => now(), 'staff_id' => $s === 'open' ? $chief->id : null], $z = $person()); $h = $win($z)->html(); has("$s in $x", 'bxchat::t.', $h, false); } } app()->setLocale('en');

    // Forgetting.
    $as($a); has('for the file', 'since noon', json_encode(Event::dispatch('bxguard.data', [$a]))); Event::dispatch('bxguard.forget', [$a]); is('forgotten', 0, Talk::where('user_id', $a->id)->count());
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1400)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
