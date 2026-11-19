/* ============================================
   "น้องไก่เหลือง" — LITTLE ROYAL ROOSTER GUIDE (ไก่เหลืองหางขาว)
   Perches on the narration panel, talks along with the narration,
   cheers on each new scene and tells a fun fact when tapped.
   Texts live in content.json under "guide".
   ============================================ */

const KACHA_SVG = `
<svg class="kacha-svg" viewBox="0 0 200 210" aria-hidden="true">
    <defs>
        <radialGradient id="kgSkin" cx="40%" cy="30%" r="80%">
            <stop offset="0" stop-color="#fff1b0"/>
            <stop offset="0.5" stop-color="#f6c443"/>
            <stop offset="1" stop-color="#c98516"/>
        </radialGradient>
        <linearGradient id="kgWing" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#f0a92c"/>
            <stop offset="1" stop-color="#b8640c"/>
        </linearGradient>
        <linearGradient id="kgGold" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#fff3c4"/>
            <stop offset="0.45" stop-color="#e8c55c"/>
            <stop offset="1" stop-color="#a5822a"/>
        </linearGradient>
        <linearGradient id="kgCloth" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#c8313a"/>
            <stop offset="1" stop-color="#76101a"/>
        </linearGradient>
        <radialGradient id="kgGlow">
            <stop offset="0" stop-color="#ffd86b" stop-opacity="0.5"/>
            <stop offset="1" stop-color="#ffd86b" stop-opacity="0"/>
        </radialGradient>
    </defs>

    <circle class="k-aura" cx="100" cy="112" r="96" fill="url(#kgGlow)"/>
    <ellipse class="k-shadow" cx="100" cy="201" rx="46" ry="6"/>

    <g class="k-bob">
        <!-- white tail plumes (ไก่เหลืองหางขาว) -->
        <g class="k-tail">
            <path d="M128 146 C146 120 162 100 170 74 C176 104 166 132 146 156 Z"
                  fill="#fbf8ef" stroke="#d8cfb8" stroke-width="1.5" stroke-linejoin="round"/>
            <path d="M134 154 C156 138 174 124 186 100 C186 128 172 152 148 166 Z"
                  fill="#f2ede0" stroke="#d8cfb8" stroke-width="1.5" stroke-linejoin="round"/>
            <path d="M138 164 C160 158 176 150 188 132 C184 156 168 172 146 176 Z"
                  fill="#fbf8ef" stroke="#d8cfb8" stroke-width="1.5" stroke-linejoin="round"/>
        </g>

        <!-- legs and feet -->
        <g stroke="#e88a1a" stroke-width="5" stroke-linecap="round" fill="none">
            <path d="M86 178 V195 M86 195 l-9 5 M86 195 v6 M86 195 l9 5"/>
            <path d="M114 178 V195 M114 195 l-9 5 M114 195 v6 M114 195 l9 5"/>
        </g>

        <!-- body -->
        <ellipse cx="100" cy="150" rx="46" ry="38" fill="url(#kgSkin)"/>
        <ellipse cx="100" cy="160" rx="26" ry="21" fill="#fff4cc" opacity="0.6"/>

        <!-- wings -->
        <g class="k-wing k-wing-l">
            <path d="M66 128 C46 132 40 156 50 176 C56 170 62 172 66 166 C70 160 72 142 66 128 Z"
                  fill="url(#kgWing)" stroke="#9c560c" stroke-width="1.2" stroke-linejoin="round"/>
            <path d="M52 160 q8 -2 14 -10 M51 170 q8 -2 14 -8" stroke="#9c560c" stroke-width="1.4" fill="none" stroke-linecap="round"/>
        </g>
        <g class="k-wing k-wing-r">
            <path d="M134 128 C154 132 160 156 150 176 C144 170 138 172 134 166 C130 160 128 142 134 128 Z"
                  fill="url(#kgWing)" stroke="#9c560c" stroke-width="1.2" stroke-linejoin="round"/>
            <path d="M148 160 q-8 -2 -14 -10 M149 170 q-8 -2 -14 -8" stroke="#9c560c" stroke-width="1.4" fill="none" stroke-linecap="round"/>
        </g>

        <!-- royal collar with a gold pendant -->
        <path d="M68 117 Q100 141 132 117 L128 128 Q100 150 72 128 Z"
              fill="url(#kgCloth)" stroke="url(#kgGold)" stroke-width="2.5" stroke-linejoin="round"/>
        <path d="M100 135 l6 8 l-6 8 l-6 -8 z" fill="url(#kgGold)"/>
        <circle cx="100" cy="143" r="2.4" fill="#c8313a"/>
        <circle class="k-gem" cx="102" cy="139.5" r="1.6" fill="#fff6d0"/>
        <g class="k-tassel k-tassel-l">
            <line x1="72" y1="128" x2="70" y2="138" stroke="#e8c55c" stroke-width="2"/>
            <circle cx="70" cy="140" r="3" fill="url(#kgGold)"/>
        </g>
        <g class="k-tassel k-tassel-r">
            <line x1="128" y1="128" x2="130" y2="138" stroke="#e8c55c" stroke-width="2"/>
            <circle cx="130" cy="140" r="3" fill="url(#kgGold)"/>
        </g>

        <!-- head -->
        <g class="k-head">
            <g class="k-comb">
                <path d="M83 56 C78 40 89 33 94 44 C93 28 107 27 106 42 C111 31 124 36 117 56 Z"
                      fill="#e0303c" stroke="#9e1622" stroke-width="1.5" stroke-linejoin="round"/>
            </g>

            <circle cx="100" cy="86" r="38" fill="url(#kgSkin)"/>

            <!-- eyes (pupils follow the pointer) -->
            <g class="k-eye">
                <ellipse cx="84" cy="84" rx="9" ry="10.5" fill="#fff"/>
                <g class="k-pupil">
                    <circle cx="84" cy="85" r="5.6" fill="#1d1b2c"/>
                    <circle cx="86.3" cy="81.8" r="2" fill="#fff"/>
                </g>
            </g>
            <g class="k-eye">
                <ellipse cx="116" cy="84" rx="9" ry="10.5" fill="#fff"/>
                <g class="k-pupil">
                    <circle cx="116" cy="85" r="5.6" fill="#1d1b2c"/>
                    <circle cx="118.3" cy="81.8" r="2" fill="#fff"/>
                </g>
            </g>
            <!-- closed "^ ^" eyes, shown while .kacha.happy -->
            <g class="k-happy" fill="none" stroke="#1d1b2c" stroke-width="3.2" stroke-linecap="round">
                <path d="M76 86 Q84 76 92 86"/>
                <path d="M108 86 Q116 76 124 86"/>
            </g>
            <ellipse cx="70" cy="101" rx="7" ry="4.5" fill="#f39aae" opacity="0.6"/>
            <ellipse cx="130" cy="101" rx="7" ry="4.5" fill="#f39aae" opacity="0.6"/>

            <!-- wattle, open beak, upper beak -->
            <g class="k-wattle">
                <path d="M95 104 C90 115 94 125 100 120 C106 125 110 115 105 104 Z" fill="#e0303c" stroke="#9e1622" stroke-width="1"/>
            </g>
            <ellipse class="k-mouth" cx="100" cy="106" rx="5" ry="5" fill="#7a3346"/>
            <path d="M89 96 Q100 90 111 96 L100 107 Z" fill="#f59a23" stroke="#c26a0c" stroke-width="1" stroke-linejoin="round"/>
        </g>
    </g>
</svg>`;

class MascotGuide {
    // host: any object with .content and .currentLang (tour or evaluation)
    // opts.key:   which content.json section holds the texts
    // opts.mode:  'panel' perches on .info-panel; 'free' is positioned by CSS
    // opts.mount: element to append to
    constructor(tour, opts = {}) {
        this.opts = Object.assign({ key: 'guide', mode: 'panel', mount: null }, opts);
        this.tour = tour;
        this.greeted = false;
        this.talking = false;
        this.tipIndex = -1;
        this.hidden = false;
        try { this.hidden = localStorage.getItem('kacha-hidden') === '1'; } catch (e) { /* storage blocked */ }
        this.reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.build();
        this.bind();
        this.place();
    }

    get t() {
        const g = this.tour.content && this.tour.content[this.opts.key];
        return (g && (g[this.tour.currentLang] || g.th)) || {};
    }

    build() {
        const ui = this.opts.mount || document.querySelector('.tour-ui') || document.body;

        this.root = document.createElement('div');
        this.root.className = 'kacha';
        this.root.innerHTML = `
            <div class="kacha-bubble" role="status" aria-live="polite">
                <strong class="kacha-name"></strong>
                <span class="kacha-text"></span>
            </div>
            <button class="kacha-close" type="button">×</button>
            <button class="kacha-body" type="button">${KACHA_SVG}</button>
            <div class="kacha-fx" aria-hidden="true"></div>`;
        ui.appendChild(this.root);

        this.restoreBtn = document.createElement('button');
        this.restoreBtn.type = 'button';
        this.restoreBtn.className = 'kacha-restore' + (this.opts.mode === 'panel' ? '' : ' free');
        this.restoreBtn.textContent = '🐓';
        ui.appendChild(this.restoreBtn);

        this.bubble = this.root.querySelector('.kacha-bubble');
        this.textEl = this.root.querySelector('.kacha-text');
        this.fx = this.root.querySelector('.kacha-fx');
        this.pupils = [...this.root.querySelectorAll('.k-pupil')];
        this.eyes = [...this.root.querySelectorAll('.k-eye ellipse')];

        this.applyLabels();
        this.setHidden(this.hidden, false);
    }

    applyLabels() {
        const t = this.t;
        this.root.querySelector('.kacha-name').textContent = t.name || '';
        this.root.querySelector('.kacha-body').setAttribute('aria-label', t.hint || t.name || '');
        this.root.querySelector('.kacha-close').setAttribute('aria-label', t.hide || '');
        this.root.querySelector('.kacha-close').title = t.hide || '';
        this.restoreBtn.setAttribute('aria-label', t.show || '');
        this.restoreBtn.title = t.show || '';
    }

    bind() {
        this.root.querySelector('.kacha-body').addEventListener('click', () => this.poke());
        this.root.querySelector('.kacha-close').addEventListener('click', () => this.setHidden(true));
        this.restoreBtn.addEventListener('click', () => {
            this.setHidden(false);
            this.cheer();
            this.say(this.pick(this.t.back) || this.t.greet_short || '');
        });

        // Stay perched on the narration panel whatever its size
        if (this.opts.mode === 'panel') {
            const panel = document.querySelector('.info-panel');
            if (panel && window.ResizeObserver) new ResizeObserver(() => this.place()).observe(panel);
            window.addEventListener('resize', () => this.place());
        }

        // Eyes follow the pointer
        if (!this.reduceMotion) {
            let queued = false, px = 0, py = 0;
            document.addEventListener('pointermove', (e) => {
                px = e.clientX; py = e.clientY;
                if (queued) return;
                queued = true;
                requestAnimationFrame(() => { queued = false; this.look(px, py); });
            });
        }
    }

    place() {
        if (this.opts.mode !== 'panel') return;
        const panel = document.querySelector('.info-panel');
        if (!panel) return;
        const r = panel.getBoundingClientRect();
        const w = this.root.offsetWidth || 150;
        const h = this.root.offsetHeight || 158;
        const left = Math.max(4, Math.min(window.innerWidth - w - 4, r.right - w - 10));
        const top = r.top - h + h * 0.07;
        this.root.style.left = `${left}px`;
        this.root.style.top = `${top}px`;
        this.restoreBtn.style.left = `${left + w - 52}px`;
        this.restoreBtn.style.top = `${r.top - 52}px`;
    }

    look(x, y) {
        this.eyes.forEach((eye, i) => {
            const b = eye.getBoundingClientRect();
            const dx = x - (b.left + b.width / 2);
            const dy = y - (b.top + b.height / 2);
            const d = Math.hypot(dx, dy) || 1;
            const k = Math.min(1, d / 160) * 3;
            this.pupils[i].style.transform = `translate(${(dx / d) * k}px, ${(dy / d) * k}px)`;
        });
    }

    setHidden(on, save = true) {
        this.hidden = on;
        this.root.classList.toggle('is-hidden', on);
        this.restoreBtn.classList.toggle('show', on);
        if (on) this.hideBubble();
        if (save) {
            try { localStorage.setItem('kacha-hidden', on ? '1' : '0'); } catch (e) { /* storage blocked */ }
        }
    }

    /* ---------- reactions ---------- */

    // A new scene has loaded
    arrive(location) {
        this.applyLabels();
        requestAnimationFrame(() => this.place());
        if (this.hidden) return;
        const name = (location && location.short_name) || '';
        clearTimeout(this._tipTimer);

        if (!this.greeted) {
            this.greeted = true;
            this.play('enter', 1100);
            setTimeout(() => this.burst(18, ['✦', '✧', '•']), 650);
            setTimeout(() => this.say((this.t.greet || '').replace('{name}', name), 7500), 900);
        } else {
            this.play('crow', 1000);
            this.burst(14, ['✦', '✧', '•']);
            this.say((this.pick(this.t.arrive) || '').replace('{name}', name), 5500);
        }

        // One friendly tip a little later, if nothing else is going on
        this._tipTimer = setTimeout(() => {
            if (!this.talking && !this.hidden && !this.bubble.classList.contains('show')) {
                this.say(this.nextTip(), 6500);
            }
        }, 22000);
    }

    setTalking(on) {
        if (this.talking === on) return;
        this.talking = on;
        this.root.classList.toggle('is-talking', on);
        clearInterval(this._noteTimer);
        if (on && !this.hidden) {
            if (!this.bubble.classList.contains('show')) this.say(this.t.talking || '', 3000);
            if (!this.reduceMotion) {
                this._noteTimer = setInterval(() => this.note(), 900);
            }
        }
    }

    poke() {
        this.play('jump', 700);
        this.burst(9, ['♥', '✦', '♥']);
        this.say(this.nextTip(), 7000);
    }

    cheer() {
        this.play('jump', 700);
        this.burst(12, ['✦', '✧', '•']);
    }

    // Closed smiling eyes for a moment
    happy(ms = 1600) {
        this.root.classList.add('happy');
        clearTimeout(this._happy);
        this._happy = setTimeout(() => this.root.classList.remove('happy'), ms);
    }

    /* ---------- helpers ---------- */

    pick(list) {
        return Array.isArray(list) && list.length ? list[Math.floor(Math.random() * list.length)] : '';
    }

    nextTip() {
        const tips = this.t.tips || [];
        if (!tips.length) return '';
        this.tipIndex = (this.tipIndex + 1 + Math.floor(Math.random() * Math.max(1, tips.length - 1))) % tips.length;
        return tips[this.tipIndex];
    }

    play(cls, ms) {
        if (this.reduceMotion) return;
        this.root.classList.remove(cls);
        void this.root.offsetWidth; // restart the animation
        this.root.classList.add(cls);
        clearTimeout(this['_' + cls]);
        this['_' + cls] = setTimeout(() => this.root.classList.remove(cls), ms);
    }

    // Speech bubble with a typewriter effect (grapheme-safe for Thai)
    say(text, ms = 6000) {
        if (!text || this.hidden) return;
        clearInterval(this._typeTimer);
        clearTimeout(this._hideTimer);
        this.bubble.classList.add('show');

        const parts = window.Intl && Intl.Segmenter
            ? [...new Intl.Segmenter(this.tour.currentLang, { granularity: 'grapheme' }).segment(text)].map(s => s.segment)
            : Array.from(text);

        if (this.reduceMotion) {
            this.textEl.textContent = text;
        } else {
            let i = 0;
            this.textEl.textContent = '';
            this._typeTimer = setInterval(() => {
                i = Math.min(parts.length, i + 2);
                this.textEl.textContent = parts.slice(0, i).join('');
                if (i >= parts.length) clearInterval(this._typeTimer);
            }, 32);
        }
        this._hideTimer = setTimeout(() => this.hideBubble(), ms + parts.length * 16);
    }

    hideBubble() {
        clearInterval(this._typeTimer);
        this.bubble.classList.remove('show');
    }

    burst(n, glyphs) {
        if (this.reduceMotion || this.hidden) return;
        for (let i = 0; i < n; i++) {
            const s = document.createElement('span');
            s.className = 'kacha-spark';
            s.textContent = glyphs[i % glyphs.length];
            const ang = (Math.PI * 2 * i) / n + Math.random() * 0.4;
            const dist = 55 + Math.random() * 45;
            s.style.setProperty('--dx', `${Math.cos(ang) * dist}px`);
            s.style.setProperty('--dy', `${Math.sin(ang) * dist - 20}px`);
            s.style.setProperty('--rot', `${Math.random() * 180 - 90}deg`);
            s.style.fontSize = `${10 + Math.random() * 10}px`;
            s.style.animationDelay = `${Math.random() * 0.12}s`;
            s.addEventListener('animationend', () => s.remove());
            this.fx.appendChild(s);
        }
    }

    note() {
        if (this.hidden) return;
        const s = document.createElement('span');
        s.className = 'kacha-note';
        s.textContent = Math.random() < 0.5 ? '♪' : '♫';
        s.style.setProperty('--drift', `${20 + Math.random() * 30}px`);
        s.addEventListener('animationend', () => s.remove());
        this.fx.appendChild(s);
    }
}

window.MascotGuide = MascotGuide;
