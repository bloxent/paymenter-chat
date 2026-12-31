@persist('bxchat')
<div class="bxc" data-now="{{ route('bxchat.now', [], false) }}" x-data="{
        open: false, has: @js($has), n: @js($new), hello: null, timers: [],
        key(k, v) { try { if (v === undefined) return sessionStorage.getItem(k); sessionStorage.setItem(k, v) } catch (e) {} },
        init() {
            if (/* Loupe shows the page itself */ window.name.startsWith('roost-preview')) return;
            const q = new URLSearchParams(location.search);
            if (q.get('chat') === '1' || this.key('bxchat') === '1') this.show(false);
            this.count = setInterval(() => this.look(), 20000);
            this.moved = () => this.greet(); document.addEventListener('livewire:navigated', this.moved); this.greet();
        },
        destroy() { clearInterval(this.count); this.timers.forEach(clearTimeout); document.removeEventListener('livewire:navigated', this.moved) },
        look() { if (! this.has || this.open || document.hidden) return; fetch(this.$root.dataset.now + '?at=' + encodeURIComponent(location.pathname), { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(d => { if (d) this.n = d.new }).catch(() => {}) },
        greet() {
            this.timers.forEach(clearTimeout); this.timers = [];
            if (this.has || this.open) return;
            for (const one of @js($hellos)) {
                const fits = new RegExp('^' + one.path.split('*').map(p => p.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*') + '$');
                let was = false; try { was = !! localStorage.getItem('bxchat-hello-' + one.id) } catch (e) {}
                if (was || ! fits.test(location.pathname)) continue;
                this.timers.push(setTimeout(() => { if (! this.open && ! this.has) this.hello = one }, one.seconds * 1000)); break;
            }
        },
        past() { if (this.hello) try { localStorage.setItem('bxchat-hello-' + this.hello.id, '1') } catch (e) {} this.hello = null },
        show(focus = true) { this.open = true; this.n = 0; this.past(); this.key('bxchat', '1'); if (focus) setTimeout(() => this.$refs.box.querySelector('input,textarea')?.focus(), 400) },
        hide() { this.open = false; this.key('bxchat', '0'); this.$nextTick(() => this.$refs.key?.querySelector('button')?.focus()) },
    }" x-on:bxchat-has.window="has = true" x-on:bxchat-open.window="show()" x-on:keydown.escape.window="open && $refs.box.contains(document.activeElement) && hide()">
    <section class="bxc-box" x-ref="box" x-show="open" x-cloak x-transition:enter="bxc-move" x-transition:enter-start="bxc-from" x-transition:leave="bxc-move" x-transition:leave-end="bxc-from" aria-label="{{ __('bxchat::t.menu') }}">
        <livewire:bxchat.window lazy />
    </section>
    <div class="bxc-hello" x-show="hello" x-cloak x-transition.opacity>
        <button type="button" class="bxc-say" x-on:click="show()" x-text="hello?.text"></button>
        <button type="button" class="bxc-x" aria-label="{{ __('bxchat::t.hide') }}" x-on:click="past()"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></button>
    </div>
    <div class="bxc-key" x-ref="key" x-show="! open">
        <x-button.primary x-on:click="show()" type="button"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7l-5 4v-4H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z" /></svg> <span>{{ __('bxchat::t.menu') }}</span> <b x-show="n > 0" x-cloak x-text="n" class="bxc-n"></b></x-button.primary>
    </div>
</div>
@endpersist
@verbatim
<style>
[x-cloak]{display:none!important}
.bxc{position:fixed;inset-block-end:max(1.25rem,env(safe-area-inset-bottom));inset-inline-end:1.25rem;z-index:40;display:flex;flex-direction:column;align-items:flex-end;gap:.75rem;color:var(--color-base,#16181d);pointer-events:none}
.bxc>*{pointer-events:auto}
.bxc-key{width:fit-content}
.bxc-n{min-width:1.35rem;padding:0 .35rem;border-radius:.45rem;background:var(--primary-foreground,#fff);color:var(--color-primary,#2563eb);font-size:.8rem;line-height:1.35rem;text-align:center}
.bxc-hello{display:flex;align-items:flex-start;gap:.25rem;max-width:min(19rem,calc(100vw - 2.5rem));padding:.85rem .6rem .85rem 1rem;border:1px solid var(--color-neutral,#d6dae1);border-radius:var(--bx-round,var(--radius-lg,.9rem));background:var(--color-background-secondary,#fff)}
[dir=rtl] .bxc-hello{padding:.85rem 1rem .85rem .6rem}
.bxc-say{background:none;border:0;color:inherit;font:inherit;line-height:1.45;text-align:start;cursor:pointer}
.bxc-x{display:grid;padding:.3rem;border:0;border-radius:.4rem;background:none;color:var(--color-muted,#6b7280);cursor:pointer}
.bxc-x:hover{color:var(--color-base,#16181d)}
.bxc-box{display:flex;flex-direction:column;width:min(25rem,calc(100vw - 2.5rem));height:min(39rem,calc(100dvh - 2.5rem));border:1px solid var(--color-neutral,#d6dae1);border-radius:var(--bx-round,var(--radius-lg,.9rem));background:var(--color-background-secondary,#fff);overflow:hidden;text-align:start;box-shadow:0 12px 40px rgb(0 0 0/.28)}
.bxc-box>div{display:flex;flex-direction:column;flex:1;min-height:0}
.bxc-move{transition:opacity .18s ease-out,transform .18s ease-out}.bxc-from{opacity:0;transform:translateY(.75rem)}
.bxc-wait{display:grid;place-items:center;color:var(--color-muted,#6b7280)}
.bxc-top{display:flex;align-items:center;gap:.75rem;padding:.9rem 1rem;border-bottom:1px solid var(--color-neutral,#d6dae1)}
.bxc-top>div{flex:1;min-width:0}
.bxc-top h2{font-size:1.05rem;font-weight:700;line-height:1.3;margin:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.bxc-is{display:flex;align-items:center;gap:.45rem;font-size:.85rem;color:var(--color-muted,#6b7280)}
.bxc-is::before{content:'';flex:none;width:.5rem;height:.5rem;border-radius:50%;background:var(--color-inactive,#9ca3af)}.bxc-is.is-on::before{background:var(--color-success,#16a34a)}
.bxc-log{flex:1;overflow-y:auto;overscroll-behavior:contain;padding:1rem;display:flex;flex-direction:column;gap:.6rem}
.bxc-log>:first-child{margin-top:auto}
.bxc-line{max-width:86%;padding:.6rem .85rem;border-radius:.85rem;background:var(--bx-in,var(--color-background,#f3f4f6));line-height:1.5;font-size:.95rem;overflow-wrap:anywhere;align-self:flex-start}
.bxc-line.is-me{align-self:flex-end;background:var(--color-primary,#2563eb);color:var(--primary-foreground,#fff)}
.bxc-line a{text-decoration:underline;text-underline-offset:.2em}.bxc-line:not(.is-me) a{color:var(--bx-go,var(--color-primary,#2563eb))}
.bxc-line p+p,.bxc-line ul,.bxc-line ol{margin-top:.5rem}
.bxc-who{display:block;font-size:.8rem;font-weight:600;color:var(--color-muted,#6b7280);margin-bottom:.15rem}
.bxc-word{align-self:center;max-width:90%;text-align:center;font-size:.85rem;line-height:1.45;color:var(--color-muted,#6b7280)}
.bxc-word a{color:var(--bx-go,var(--color-primary,#2563eb));text-decoration:underline}
.bxc-end{align-self:flex-end;font-size:.78rem;color:var(--color-muted,#6b7280);margin-top:-.3rem}
.bxc-line img{display:block;max-width:100%;max-height:14rem;border-radius:.5rem}
.bxc-offer{display:grid;gap:.55rem;width:100%;max-width:100%;border:1px solid var(--color-neutral,#d6dae1)}
.bxc-offer dl{display:grid;gap:.4rem;margin:0}.bxc-offer dl div{display:flex;justify-content:space-between;gap:1rem}.bxc-offer dd{margin:0;font-weight:600;white-space:nowrap}
.bxc-offer small{display:block;color:var(--color-muted,#6b7280);font-size:.82rem;font-weight:400}
.bxc-keys{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}.bxc-keys>div{width:fit-content}
.bxc-foot{border-top:1px solid var(--color-neutral,#d6dae1);padding:.75rem;display:grid;gap:.6rem}
.bxc-foot label.f{display:grid;gap:.25rem;font-size:.85rem;font-weight:600}
.bxc :is(input:not([type=file]),textarea){width:100%;padding:.6rem .8rem;border:1px solid var(--color-neutral,#d6dae1);border-radius:var(--bx-small,.6rem);background:var(--color-background,#fff);color:var(--color-base,#16181d);font:inherit;font-size:1rem;font-weight:400;line-height:1.4;resize:none}
.bxc :is(input,textarea)::placeholder{color:var(--color-muted,#6b7280);opacity:1}
.bxc :is(input,textarea,button,a,label.bxc-x):focus-visible,.bxc label.bxc-x:focus-within{outline:2px solid var(--color-primary,#2563eb);outline-offset:1px}
.bxc-row{display:flex;gap:.5rem;align-items:flex-end}.bxc-row textarea{flex:1;max-height:8rem;field-sizing:content}.bxc-row>div{width:fit-content}.bxc-row label.bxc-x{padding:.6rem .35rem;position:relative}.bxc-row label input{position:absolute;inset:0;opacity:0;width:100%;cursor:pointer}
.bxc-bad{color:var(--color-error,#dc2626);font-size:.85rem}
.bxc-file{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.85rem;overflow-wrap:anywhere}
.bxc-soft{font-size:.82rem;line-height:1.45;color:var(--color-muted,#6b7280)}.bxc-soft a{text-decoration:underline}
.bxc-types{align-self:flex-start;display:flex;gap:.3rem;padding:.75rem .85rem;border-radius:.85rem;background:var(--bx-in,var(--color-background,#f3f4f6))}
.bxc-types i{width:.4rem;height:.4rem;border-radius:50%;background:var(--color-muted,#6b7280);animation:bxc-types 1.1s infinite}.bxc-types i:nth-child(2){animation-delay:.15s}.bxc-types i:nth-child(3){animation-delay:.3s}
@keyframes bxc-types{0%,60%,100%{opacity:.35;transform:none}30%{opacity:1;transform:translateY(-.2rem)}}
/* The bar at the bottom of a phone stays in sight. */
@media (max-width:63.99rem){body:has(nav.fixed.bottom-0) .bxc{inset-block-end:calc(4.75rem + env(safe-area-inset-bottom))}}
@media (max-width:40rem){body .bxc.bxc:has(.bxc-box:not([style*="none"])){inset:0;z-index:70}.bxc-box{width:100%;height:100dvh;border:0;border-radius:0}}
@media (prefers-reduced-motion:reduce){.bxc *{animation:none!important;transition:none!important}}
</style>
@endverbatim
