<script data-navigate-once>
    window.bxchatBell ||= (() => {
        const s = { talk: null, wrote: 0, waits: null, mine: null };
        const ring = () => { try { const a = s.a ||= new AudioContext(), g = a.createGain(); g.connect(a.destination); g.gain.setValueAtTime(.12, a.currentTime); g.gain.exponentialRampToValueAtTime(.001, a.currentTime + .5); [660, 880].forEach((f, i) => { const o = a.createOscillator(); o.frequency.value = f; o.connect(g); o.start(a.currentTime + i * .14); o.stop(a.currentTime + .5) }) } catch (e) {} };
        s.look = () => fetch('{{ route('bxchat.team', [], false) }}?' + new URLSearchParams({ ...(s.talk ? { talk: s.talk } : {}), ...(s.talk && Date.now() - s.wrote < 3000 ? { types: 1 } : {}) }), { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(d => {
            if (! d) return;
            if (d.on && s.waits !== null && (d.waits > s.waits || d.mine > s.mine)) {
                ring();
                if (document.hidden && 'Notification' in window && Notification.permission === 'granted') { const n = new Notification(d.waits > s.waits ? 'Somebody waits in the chat' : 'A new message in the chat'); n.onclick = () => { window.focus(); location.href = '{{ url('/admin/bloxent-chat') }}' } }
            }
            s.waits = d.waits; s.mine = d.mine;
            window.dispatchEvent(new CustomEvent('bxchat-team', { detail: d }));
        }).catch(() => {});
        let last = 0; setInterval(() => { const each = s.talk !== null ? 2500 : 12000; if (Date.now() - last >= each) { last = Date.now(); s.look() } }, 1250); s.look();
        return s;
    })();
</script>
