function escapeChapterMarkup(value) {
    const entities = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'};
    return String(value ?? '').replace(/[&<>"']/g, character => entities[character]);
}

/* ============================================
   HOME PAGE v2 — renders chapters, timeline and stats from
   content.json, plus the intro doors, 360 panning, reveal and tilt.
   ============================================ */

const T = {
    th: {
        nav_sites: 'สถานที่', nav_timeline: 'เส้นทางประวัติศาสตร์', nav_eval: 'แบบสอบถามความพึงพอใจ',
        eyebrow: 'VIRTUAL HERITAGE · 360°',
        hero_title: 'มรดกโบราณสถาน พิษณุโลก',
        hero_sub: 'ก้าวเข้าสู่ดินแดนสองแคว เมืองพระพุทธชินราชและแผ่นดินเกิดสมเด็จพระนเรศวรมหาราช มากกว่าการชม คือการได้ยืนอยู่ตรงนั้น',
        start: 'เริ่มการนำชม', turning: 'ของดีอยู่ข้างล่าง เลื่อนเลย',
        sites_kicker: 'SIX SACRED PLACES', sites_title: 'หกสถานที่ หนึ่งการเดินทาง',
        sites_desc: 'จากวิหารพระพุทธชินราชริมแม่น้ำน่าน ข้ามฝั่งสู่พระราชวังจันทน์ ดินแดนที่สมเด็จพระนเรศวรทรงประสูติ',
        chapter: 'บทที่', enter: 'เข้าชมแบบ 360°', langs3: 'บรรยาย 3 ภาษา',
        tl_kicker: 'HISTORICAL TIMELINE', tl_title: 'เส้นทางแห่งกาลเวลา',
        stats: ['สถานที่สำคัญ', 'องศา มองได้รอบทิศ', 'ภาษาบรรยาย', 'คลิปเสียงบรรยาย'],
        fin_title: 'พร้อมออกเดินทางแล้วหรือยัง',
        fin_text: 'สัมผัสเรื่องราวมรดกทางวัฒนธรรมเมืองเก่าพิษณุโลกครบทั้ง 6 สถานที่ ในรูปแบบ 360 องศา ได้ทุกที่ ทุกเวลา',
        footer: 'ระบบนำชมเสมือนจริงมรดกโบราณสถานเมืองพิษณุโลก · มหาวิทยาลัยราชภัฏพิบูลสงคราม',
        ribbon: ['พระพุทธชินราชงามเลิศ', 'ถิ่นกำเนิดพระนเรศวร', 'สองฝั่งน่านล้วนเรือนแพ', 'หวานฉ่ำแท้กล้วยตาก', 'ถ้ำและน้ำตกหลากตระการตา'],
        year: (v) => typeof v === 'string' ? v : `พ.ศ. ${v}`,
        timeline: [
            ['พุทธศตวรรษที่ 19–20', 'สร้างวัดพระศรีรัตนมหาธาตุ', 'สำนักศิลปากรที่ 6 สุโขทัยสันนิษฐานว่าสร้างขึ้นในสมัยสุโขทัย ประดิษฐานพระพุทธชินราชและพระอัฏฐารส'],
            ['สมัยอยุธยา', 'บูรณะมหาธาตุเป็นพระปรางค์', 'เมื่อสมเด็จพระบรมไตรโลกนาถประทับที่พิษณุโลก วัดได้รับการบูรณะ ดัดแปลงมหาธาตุเป็นพระปรางค์ และปรับผังหันสู่แม่น้ำน่าน'],
            ['สมัยรัชกาลที่ 3', 'อัญเชิญพระอัฏฐารสสู่วัดสระเกศ', 'เอกสารประวัติศาสตร์ระบุว่าพระอัฏฐารสหล่อโลหะองค์เดิมของวัดวิหารทองได้รับการอัญเชิญไปประดิษฐาน ณ วัดสระเกศ กรุงเทพมหานคร'],
            ['พ.ศ. 2504–2505', 'สร้างและเปิดศาลสมเด็จพระนเรศวรมหาราช', 'กรมศิลปากรจัดสร้างศาลทรงไทยตรีมุขในเขตพระราชวังจันทน์เดิม พ.ศ. 2504 และประกอบพิธีเปิดศาลเมื่อ 25 มกราคม พ.ศ. 2505'],
            ['พ.ศ. 2558', 'ประดิษฐานพระอัฏฐารสจำลอง วัดวิหารทอง', '19 ธันวาคม พ.ศ. 2558 กรมสมเด็จพระเทพฯ เสด็จฯ ทรงพระสุหร่ายพระอัฏฐารสจำลอง ภายใต้โครงการอนุรักษ์พระราชวังจันทน์'],
            ['พ.ศ. 2565–2569', 'ดูแลพื้นที่ประวัติศาสตร์สู่การนำชมเสมือนจริง', 'การดูแลภูมิทัศน์อาคารขุนพิเรนทรเทพ พิธีวันยุทธหัตถี พ.ศ. 2569 และระบบนำชม 360° แบบเล่าเรื่องสองระดับ']
        ]
    },
    en: {
        nav_sites: 'Sites', nav_timeline: 'Timeline', nav_eval: 'Satisfaction Survey',
        eyebrow: 'VIRTUAL HERITAGE · 360°',
        hero_title: 'Phitsanulok Heritage',
        hero_sub: 'Step into Song Khwae, home of Phra Buddha Chinnarat and birthplace of King Naresuan the Great, through immersive 360° views with narration in three languages.',
        start: 'Start the tour', turning: 'The good stuff is down here',
        sites_kicker: 'SIX SACRED PLACES', sites_title: 'Six places, one journey',
        sites_desc: 'From the Chinnarat hall beside the Nan River to Chan Palace, where King Naresuan was born.',
        chapter: 'Chapter', enter: 'Enter in 360°', langs3: 'Narrated in 3 languages',
        tl_kicker: 'HISTORICAL TIMELINE', tl_title: 'A journey through time',
        stats: ['Heritage sites', 'Degrees of view', 'Languages', 'Narration clips'],
        fin_title: 'Ready to begin?',
        fin_text: 'Explore all six historic heritage sites of old Phitsanulok in 360° virtual reality, anytime and anywhere.',
        footer: 'Phitsanulok Heritage Sites Virtual Tour · Pibulsongkram Rajabhat University',
        ribbon: ['The magnificent Phra Buddha Chinnarat', 'Birthplace of King Naresuan', 'Raft houses along both banks of the Nan', 'Sweet, juicy sun-dried bananas', 'Spectacular caves and waterfalls'],
        year: (v) => typeof v === 'string' ? v : `${v - 543} CE`,
        timeline: [
            ['19th–20th B.E. C.', 'Wat Phra Si Rattana Mahathat founded', 'Likely built during the Sukhothai period, housing Phra Buddha Chinnarat and Phra Attharot'],
            ['Ayutthaya Period', 'Restored into an Ayutthaya prang', 'Under King Borommatrailokkanat, the central monument became a prang and the temple was turned to face the Nan River'],
            ['King Rama III', 'Original Phra Attharot moved to Wat Saket', 'Historical documents state the cast-metal Phra Attharot from Wat Wihan Thong was moved to Wat Saket in Bangkok'],
            ['1961–1962 CE', 'Shrine of King Naresuan built & opened', 'Built by the Fine Arts Department in B.E. 2504 (1961) on the former Chan Palace site and opened on 25 January 1962'],
            ['2015 CE', 'Phra Attharot replica at Wat Wihan Thong', 'On 19 December 2015, HRH Princess Maha Chakri Sirindhorn sprinkled ceremonial water on the replica under the Chan Palace project'],
            ['2022–2026 CE', 'Historic preservation & 360° Virtual Tour', 'Maintenance of Khun Phirenthorathep Building, 2026 Elephant Battle Day ceremony, and two-level 360° virtual storytelling']
        ]
    },
    zh: {
        nav_sites: '景点', nav_timeline: '历史长河', nav_eval: '满意度调查',
        eyebrow: 'VIRTUAL HERITAGE · 360°',
        hero_title: '彭世洛 文化遗产',
        hero_sub: '走进“双河之地”彭世洛——成功佛之城、纳黎萱大帝的诞生地。以360°沉浸实景与三语讲解，开启一段穿越时光的旅程。',
        start: '开始导览', turning: '好东西在下面，快滑',
        sites_kicker: 'SIX SACRED PLACES', sites_title: '六处圣地，一段旅程',
        sites_desc: '从难河畔的成功佛殿，到纳黎萱大帝诞生的占王宫。',
        chapter: '第', enter: '进入360°实景', langs3: '三语讲解',
        tl_kicker: 'HISTORICAL TIMELINE', tl_title: '时光之旅',
        stats: ['处遗产景点', '度全景视角', '种讲解语言', '段讲解音频'],
        fin_title: '准备好出发了吗？',
        fin_text: '随时随地以360°全景实景，畅游彭世洛古城六处历史文化遗产景点。',
        footer: '彭世洛文化遗产虚拟导览 · 披汶颂堪皇家大学',
        ribbon: ['成功佛庄严绝美', '纳黎萱大帝诞生地', '难河两岸水上浮屋', '香甜可口香蕉干', '洞穴瀑布壮丽多姿'],
        year: (v) => typeof v === 'string' ? v : `公元${v - 543}年`,
        timeline: [
            ['佛历19–20世纪', '创建大舍利寺', '推测建于素可泰时期，供奉成功佛与帕阿他罗立佛'],
            ['大城时期', '改建为大城式主塔', '波隆摩特莱洛卡纳王驻跸彭世洛期间重修寺庙，将主塔改建为大城风格并面向难河'],
            ['拉玛三世时期', '迎请原尊帕阿他罗立佛至沙吉寺', '历史文献记载，金殿寺原铸造金属立佛自彭世洛迎请至曼谷沙吉寺供奉'],
            ['1961–1962年', '修建并启用纳黎萱大帝纪念祠', '泰国艺术厅于1961年在占王宫旧址兴建三翼泰式祠堂，并于1962年1月25日举行落成典礼'],
            ['2015年', '金殿寺安放帕阿他罗立佛复制像', '2015年12月19日，诗琳通公主殿下亲临占王宫保护发展项目下的金殿寺为复制佛像洒圣水'],
            ['2022–2026年', '历史遗址维护与360°虚拟导览', '坤披伦贴楼周边持续维护、2026年象战日纪念仪式及两级叙事360°虚拟导览系统']
        ]
    }
};

const THAI_DIGITS = '๐๑๒๓๔๕๖๗๘๙';
const thaiNum = (n) => String(n).padStart(2, '0').replace(/\d/g, d => THAI_DIGITS[d]);
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

class HomeV2 {
    constructor() {
        const p = new URLSearchParams(location.search);
        this.lang = ['th', 'en', 'zh'].includes(p.get('lang')) ? p.get('lang') : 'th';
        // Greeting on the seal while the doors are closed
        const seal = document.getElementById('sealText');
        if (seal) seal.textContent = { th: 'ยินดีต้อนรับ', en: 'Welcome', zh: '欢迎' }[this.lang];
        this.init();
    }

    async init() {
        const host = window.location.hostname;
        const pages = host.endsWith('.github.io');
        const local = ['localhost', '127.0.0.1', '[::1]'].includes(host);
        try {
            if (!pages) {
                try {
                    const response = await fetch('api/tour_content.php', { cache: 'no-store' });
                    if (!response.ok) throw new Error('Tour content unavailable');
                    this.content = await response.json();
                } catch (error) {
                    if (!local) throw error;
                    this.content = null;
                }
            }
            if (pages || !this.content) {
                const response = await fetch('assets/data/content.json', { cache: 'no-store' });
                if (!response.ok) throw new Error('Static content unavailable');
                const data = await response.json();
                this.content = data;
            }
        } catch (error) {
            this.content = null;
            console.error('Error loading content:', error);
        }

        this.render();
        this.bindLanguage();
        this.setupPans();
        this.setupReveal();
        this.setupPointer();
        this.setupScroll();
        this.setupDust();
        this.openDoors();
    }

    /* ---------- rendering ---------- */

    render() {
        const t = T[this.lang];
        document.documentElement.lang = this.lang;
        document.querySelectorAll('[data-t]').forEach(el => {
            const v = t[el.dataset.t];
            if (typeof v === 'string') el.textContent = v;
        });
        document.querySelectorAll('.langs button').forEach(b => b.classList.toggle('on', b.dataset.lang === this.lang));
        document.querySelectorAll('[data-lang-link]').forEach(a => { a.href = `evaluation.html?lang=${this.lang}`; });
        ['startBtn', 'startBtn2'].forEach(id => {
            const a = document.getElementById(id);
            if (a) a.href = `tour.html?id=wat_phra_buddha_chinnarat&lang=${this.lang}`;
        });

        // hero title, one animated span per word
        const title = document.getElementById('heroTitle');
        title.innerHTML = t.hero_title.split(' ').map((w, i) =>
            `<span class="word foil" style="animation-delay:${0.15 + i * 0.18}s">${w}</span>`).join(' ');

        // ribbon (doubled so the marquee loops seamlessly)
        const words = t.ribbon.map(w => `<span>${w}</span>`).join('');
        document.getElementById('ribbon').innerHTML = words + words;

        this.renderChapters();
        this.renderTimeline();
        this.renderStats();
        if (this._revealObserver) this.observeReveals();
        if (this._panObserver) this.observePans();
    }

    renderChapters() {
        const wrap = document.getElementById('chapters');
        const data = this.content && this.content[this.lang];
        if (!wrap || !data) return;
        const t = T[this.lang];
        const places = (this.content.site_info && this.content.site_info.places) || {};

        wrap.innerHTML = data.locations.map((loc, i) => {
            const n = i + 1;
            const hours = places[loc.id] && places[loc.id].hours ? places[loc.id].hours[this.lang] : '';
            const kicker = this.lang === 'zh' ? `第 ${String(n).padStart(2, '0')} 章` : `${t.chapter} ${this.lang === 'th' ? thaiNum(n) : String(n).padStart(2, '0')}`;
            return `
            <section class="chapter${i % 2 ? ' flip' : ''}">
                <div class="photo-bg" data-img="${escapeChapterMarkup(loc.thumbnail)}"></div>
                <div class="numeral" aria-hidden="true">${thaiNum(n)}</div>
                <div class="chapter-grid">
                    <div>
                        <div class="ch-kicker reveal">${kicker}</div>
                        <h3 class="ch-title reveal d1">${escapeChapterMarkup(loc.name.replace(/\n/g, ' '))}</h3>
                        <p class="ch-summary reveal d2">${escapeChapterMarkup(loc.summary || loc.overview?.text)}</p>
                        <div class="ch-meta reveal d2">
                            ${hours ? `<span><i></i>${escapeChapterMarkup(hours)}</span>` : ''}
                            <span><i></i>${t.langs3}</span>
                        </div>
                        <a class="btn btn-gold reveal d3" href="tour.html?id=${encodeURIComponent(loc.id)}&lang=${encodeURIComponent(this.lang)}">
                            <span>${t.enter}</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 5l7 7-7 7"/></svg>
                        </a>
                    </div>
                    <a class="arch reveal d1" href="tour.html?id=${encodeURIComponent(loc.id)}&lang=${encodeURIComponent(this.lang)}" aria-label="${escapeChapterMarkup(loc.short_name)}">
                        <div class="arch-inner">
                            <div class="arch-img" data-img="${escapeChapterMarkup(/(?:^|\/)03_วัดวิหารทอง\.jpg$/i.test(loc.thumbnail) ? 'img/img_Home/วัดวิหารทอง.JPG' : loc.thumbnail)}"></div>
                            <div class="arch-glare"></div>
                            <svg class="arch-svg" viewBox="0 0 100 125" preserveAspectRatio="none" aria-hidden="true">
                                <g fill="none" stroke="url(#goldLine)" vector-effect="non-scaling-stroke">
                                    <path d="M0,125 L0,45 C0,25 20,12.5 38,7.5 C45,5.6 48,2.5 50,0 C52,2.5 55,5.6 62,7.5 C80,12.5 100,25 100,45 L100,125 Z" stroke-width="3" vector-effect="non-scaling-stroke"/>
                                    <path d="M-3,125 L-3,44 C-3,23 18,10 37,4.8 C44,2.8 47,-0.5 50,-3.5 C53,-0.5 56,2.8 63,4.8 C82,10 103,23 103,44 L103,125" stroke-width="1" opacity=".6" vector-effect="non-scaling-stroke"/>
                                </g>
                            </svg>
                            <div class="badge-360">360°</div>
                        </div>
                    </a>
                </div>
            </section>`;
        }).join('');
        for (const element of wrap.querySelectorAll('[data-img]')) {
            const imageUrl = new URL(element.dataset.img, window.location.href);
            if (imageUrl.origin === window.location.origin) {
                element.style.backgroundImage = 'url(' + JSON.stringify(imageUrl.href) + ')';
            }
        }
        this.setupTilt();
    }

    renderTimeline() {
        const t = T[this.lang];
        document.getElementById('tl').innerHTML = t.timeline.map(([be, title, text], i) => `
            <div class="tl-item reveal${i % 2 ? ' d1' : ''}">
                <div class="tl-year foil">${t.year(be)}</div>
                <div class="tl-title">${title}</div>
                <div class="tl-text">${text}</div>
            </div>`).join('');
    }

    renderStats() {
        const t = T[this.lang];
        const nums = [6, 360, 3, 36];
        document.getElementById('stats').innerHTML = nums.map((n, i) => `
            <div class="stat"><b class="foil" data-count="${n}">0</b><span>${t.stats[i]}</span></div>`).join('');
        this._counted = false;
        if (document.getElementById('stats').classList.contains('in')) this.countUp();
    }

    bindLanguage() {
        document.querySelectorAll('.langs button').forEach(b => b.addEventListener('click', () => {
            if (b.dataset.lang === this.lang || this._switching) return;
            this.switchLanguage(b.dataset.lang);
        }));
    }

    // Close the temple doors, greet in the new language, re-render behind
    // them, then open again at the top of the page — like a fresh visit.
    switchLanguage(lang) {
        this.lang = lang;
        const u = new URL(location); u.searchParams.set('lang', lang); history.replaceState({}, '', u);
        const doors = document.getElementById('doors');
        const seal = document.getElementById('sealText');
        if (seal) seal.textContent = { th: 'ยินดีต้อนรับ', en: 'Welcome', zh: '欢迎' }[lang];

        const swap = () => {
            this.render();
            document.documentElement.style.scrollBehavior = 'auto';
            scrollTo(0, 0);
            document.documentElement.style.scrollBehavior = '';
        };
        if (reduceMotion) { swap(); return; }

        this._switching = true;
        document.body.classList.remove('ready');
        document.body.classList.add('locked');
        doors.classList.remove('gone');
        void doors.offsetWidth;
        doors.classList.add('closing');
        doors.classList.remove('open');          // slide shut

        setTimeout(() => {
            swap();
            setTimeout(() => {
                doors.classList.remove('closing');
                doors.classList.add('open');     // swing open again
                document.body.classList.remove('locked');
                setTimeout(() => document.body.classList.add('ready'), 350);
                setTimeout(() => { doors.classList.add('gone'); this._switching = false; }, 1700);
            }, 1100);
        }, 800);
    }

    /* ---------- intro doors ---------- */

    openDoors() {
        const doors = document.getElementById('doors');
        const first = this.heroImages()[0];
        let opened = false;
        const open = () => {
            if (opened) return; opened = true;
            doors.classList.add('open');
            document.body.classList.remove('locked');
            setTimeout(() => document.body.classList.add('ready'), 350);
            setTimeout(() => doors.classList.add('gone'), 1700);
        };
        if (reduceMotion) { open(); return; }
        const img = new Image();
        img.onload = () => setTimeout(open, 500);
        img.onerror = open;
        if (first) img.src = first; else open();
        setTimeout(open, 3200);   // never wait longer than this
    }

    /* ---------- pre-visit photos (the 360 views are only inside the tour) ---------- */

    // Hero slideshow photos, in order
    heroImages() {
        return [
            'img/hero/slide1.jpg',
            'img/hero/slide2.jpg',
            'img/hero/slide3.jpg',
            'img/hero/slide4.jpg'
        ];
    }

    // Hero: slow cross-fading slideshow of the pre-visit photos. Small
    // photos (under 900px wide) are skipped so the full-screen hero stays sharp.
    setupHeroSlides() {
        const wrap = document.getElementById('heroSlides');
        const all = this.heroImages();
        if (!wrap || !all.length) return;
        wrap.innerHTML = '<div class="slide"></div><div class="slide"></div>';
        const slides = wrap.querySelectorAll('.slide');
        const sizes = all.map((src, index) => new Promise(res => {
            if (reduceMotion && index) return res(null);
            const im = new Image();
            im.fetchPriority = index ? 'low' : 'high';
            im.onload = () => res(im.naturalWidth >= 900 ? src : null);
            im.onerror = () => res(null);
            im.src = src;
        }));
        let list = [all[0]], i = 0, cur = 0;
        const show = () => {
            const s = slides[cur];
            s.style.backgroundImage = `url('${list[i % list.length]}')`;
            s.classList.remove('on'); void s.offsetWidth; s.classList.add('on');
            slides[1 - cur].classList.remove('on');
            cur = 1 - cur; i++;
        };
        show();
        Promise.all(sizes).then(r => {
            const ok = r.filter(Boolean);
            if (ok.length) list = ok;
            if (!reduceMotion && list.length > 1) setInterval(show, 7000);
        });
    }

    setupPans() {
        this.setupHeroSlides();
        this._panObserver = new IntersectionObserver(entries => entries.forEach(e => {
            if (!e.isIntersecting) return;
            const bg = e.target.querySelector('.photo-bg');
            if (bg && !bg.style.backgroundImage) bg.style.backgroundImage = `url('${bg.dataset.img}')`;
            e.target.classList.add('inview');
        }), { rootMargin: '300px 0px' });
        this.observePans();
    }

    observePans() {
        document.querySelectorAll('.chapter').forEach(el => this._panObserver.observe(el));
    }

    /* ---------- reveal, counters, timeline progress ---------- */

    setupReveal() {
        this._revealObserver = new IntersectionObserver(entries => entries.forEach(e => {
            if (!e.isIntersecting) return;
            e.target.classList.add('in');
            this._revealObserver.unobserve(e.target);
            if (e.target.id === 'stats') this.countUp();
        }), { threshold: 0.18 });
        this.observeReveals();
    }

    observeReveals() {
        document.querySelectorAll('.reveal:not(.in)').forEach(el => this._revealObserver.observe(el));
    }

    countUp() {
        if (this._counted) return;
        this._counted = true;
        document.querySelectorAll('[data-count]').forEach(el => {
            const target = +el.dataset.count, t0 = performance.now(), dur = 1600;
            const step = (now) => {
                const k = Math.min(1, (now - t0) / dur);
                el.textContent = Math.round(target * (1 - Math.pow(1 - k, 3)));
                if (k < 1) requestAnimationFrame(step);
            };
            reduceMotion ? (el.textContent = target) : requestAnimationFrame(step);
        });
    }

    setupScroll() {
        const nav = document.getElementById('nav');
        const tl = document.getElementById('tl');
        const onScroll = () => {
            nav.classList.toggle('scrolled', scrollY > 40);
            const r = tl.getBoundingClientRect();
            const p = Math.max(0, Math.min(1, (innerHeight * 0.75 - r.top) / r.height));
            tl.style.setProperty('--progress', p.toFixed(3));
        };
        addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        // mobile hamburger menu
        const toggle = document.getElementById('navToggle');
        const setOpen = open => {
            nav.classList.toggle('nav-open', open);
            toggle.setAttribute('aria-expanded', open);
        };
        toggle.addEventListener('click', e => { e.stopPropagation(); setOpen(!nav.classList.contains('nav-open')); });
        document.querySelectorAll('#navLinks a').forEach(a => a.addEventListener('click', () => setOpen(false)));
        document.addEventListener('click', e => { if (!nav.contains(e.target)) setOpen(false); });
        addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
    }

    /* ---------- pointer: glow, hero parallax, arch tilt ---------- */

    setupPointer() {
        if (reduceMotion || matchMedia('(hover: none)').matches) return;
        const glow = document.getElementById('glow');
        const hero = document.getElementById('heroInner');
        let x = 0, y = 0, queued = false;
        addEventListener('pointermove', (e) => {
            x = e.clientX; y = e.clientY;
            if (queued) return; queued = true;
            requestAnimationFrame(() => {
                queued = false;
                glow.style.transform = `translate3d(${x}px, ${y}px, 0)`;
                const dx = (x / innerWidth - 0.5), dy = (y / innerHeight - 0.5);
                hero.style.setProperty('--mx', `${dx * -18}px`);
                hero.style.setProperty('--my', `${dy * -12}px`);
            });
        });
    }

    setupTilt() {
        if (reduceMotion || matchMedia('(hover: none)').matches) return;
        document.querySelectorAll('.arch').forEach(arch => {
            const inner = arch.querySelector('.arch-inner');
            arch.addEventListener('pointermove', (e) => {
                const r = arch.getBoundingClientRect();
                const px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
                inner.style.setProperty('--ry', `${(px - 0.5) * 16}deg`);
                inner.style.setProperty('--rx', `${(0.5 - py) * 12}deg`);
                inner.style.setProperty('--gx', `${px * 100}%`);
                inner.style.setProperty('--gy', `${py * 100}%`);
            });
            arch.addEventListener('pointerleave', () => {
                inner.style.setProperty('--ry', '0deg');
                inner.style.setProperty('--rx', '0deg');
            });
        });
    }

    /* ---------- floating gold dust ---------- */

    setupDust() {
        if (reduceMotion) return;
        const c = document.getElementById('dust'), ctx = c.getContext('2d');
        let w, h, dpr = Math.min(2, devicePixelRatio || 1);
        const resize = () => { w = c.width = innerWidth * dpr; h = c.height = innerHeight * dpr; };
        resize(); addEventListener('resize', resize);
        const count = innerWidth < 700 ? 28 : 60;
        const ps = Array.from({ length: count }, () => ({
            x: Math.random() * w, y: Math.random() * h, r: (Math.random() * 1.6 + 0.4) * dpr,
            vy: -(Math.random() * 0.25 + 0.05) * dpr, vx: (Math.random() - 0.5) * 0.15 * dpr,
            a: Math.random() * 0.6 + 0.2, t: Math.random() * Math.PI * 2
        }));
        const tick = () => {
            ctx.clearRect(0, 0, w, h);
            for (const p of ps) {
                p.x += p.vx; p.y += p.vy; p.t += 0.02;
                if (p.y < -10) { p.y = h + 10; p.x = Math.random() * w; }
                const a = p.a * (0.6 + 0.4 * Math.sin(p.t));
                ctx.beginPath();
                ctx.fillStyle = `rgba(246, 227, 161, ${a})`;
                ctx.shadowColor = 'rgba(212, 165, 60, 0.9)';
                ctx.shadowBlur = 8 * dpr;
                ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                ctx.fill();
            }
            requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }
}

document.addEventListener('DOMContentLoaded', () => { window.homeV2 = new HomeV2(); });
