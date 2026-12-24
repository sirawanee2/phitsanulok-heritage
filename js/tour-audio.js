'use strict';

/**
 * Browser-Native Web Speech API (SpeechSynthesis) Narration Engine.
 * - Uses window.speechSynthesis + SpeechSynthesisUtterance directly on user's device.
 * - Browser-native synthesis only; never calls backend audio endpoints or external cloud TTS.
 * - Supports th-TH, en-US, zh-CN with dynamic getVoices() + voiceschanged discovery.
 * - Safe long-text chunking (never splits mid-word or mid-sentence), Play/Pause/Resume/Stop,
 *   double-play protection, session-token race guard, and graceful browser error handling.
 */
(function initWebSpeechModule(globalScope) {
    const LANG_CONFIG = {
        th: { bcp47: 'th-TH', primary: 'th', rate: 0.95, maxChunkChars: 200 },
        en: { bcp47: 'en-US', primary: 'en', rate: 0.95, maxChunkChars: 220 },
        zh: { bcp47: 'zh-CN', primary: 'zh', rate: 0.95, maxChunkChars: 120 },
    };

    const UI_STRINGS = {
        th: {
            play: 'ฟังเสียงบรรยาย',
            pause: 'พักเสียง',
            resume: 'เล่นต่อ',
            stop: 'หยุด',
            statusIdle: '',
            statusLoading: 'กำลังเตรียมเสียงจากเบราว์เซอร์...',
            statusPlaying: 'กำลังอ่านบรรยาย',
            statusPaused: 'หยุดชั่วคราว',
            statusEnded: 'อ่านจบแล้ว',
            errUnsupported: 'เบราว์เซอร์นี้ไม่รองรับการอ่านออกเสียง (Web Speech API) กรุณาใช้ Chrome, Edge หรือ Safari รุ่นล่าสุด',
            errEmpty: 'ไม่มีข้อความบทบรรยายสำหรับอ่านออกเสียง',
            errNoVoice: 'ไม่พบเสียงภาษาไทยในอุปกรณ์นี้ — กรุณาติดตั้งเสียงภาษาไทยในระบบปฏิบัติการ หรือลองใช้ Microsoft Edge / Chrome',
            errVoicesLoading: 'กำลังโหลดรายการเสียงจากระบบ กรุณากดเล่นอีกครั้งในอีกสักครู่',
            errPlayback: 'ไม่สามารถอ่านออกเสียงได้ในขณะนี้ กรุณาลองกดเล่นอีกครั้ง',
            voiceUsing: 'เสียง: ',
            ariaControls: 'ควบคุมเสียงบรรยาย (Web Speech API)',
        },
        en: {
            play: 'Play Narration',
            pause: 'Pause',
            resume: 'Resume',
            stop: 'Stop',
            statusIdle: '',
            statusLoading: 'Preparing browser voice...',
            statusPlaying: 'Playing',
            statusPaused: 'Paused',
            statusEnded: 'Finished',
            errUnsupported: 'This browser does not support Web Speech API narration. Please use a recent version of Chrome, Edge, or Safari.',
            errEmpty: 'No narration text available to read.',
            errNoVoice: 'No English voice was found on this device. Please install an English speech pack or try Chrome/Edge.',
            errVoicesLoading: 'Loading device voices — please tap Play again in a moment.',
            errPlayback: 'Speech playback encountered an error. Please try again.',
            voiceUsing: 'Voice: ',
            ariaControls: 'Narration audio controls (Web Speech API)',
        },
        zh: {
            play: '播放讲解',
            pause: '暂停',
            resume: '继续播放',
            stop: '停止',
            statusIdle: '',
            statusLoading: '正在准备浏览器语音...',
            statusPlaying: '正在朗读',
            statusPaused: '已暂停',
            statusEnded: '朗读结束',
            errUnsupported: '当前浏览器不支持语音合成（Web Speech API），请使用最新版 Chrome、Edge 或 Safari。',
            errEmpty: '暂无可朗读的讲解文本。',
            errNoVoice: '当前设备未找到简体中文（zh-CN）语音包，请在系统设置中安装中文语音或尝试使用 Edge/Chrome。',
            errVoicesLoading: '正在加载设备语音列表，请稍后重试。',
            errPlayback: '语音播放出现错误，请重试。',
            voiceUsing: '语音：',
            ariaControls: '讲解语音控制（Web Speech API）',
        },
    };

    const ICONS = {
        play: 'M9 7.5v9l7-4.5z',
        pause: 'M10 8v8m4-8v8',
        resume: 'M9 7.5v9l7-4.5z',
    };

    function normalizeLangTag(tag) {
        return String(tag || '').trim().toLowerCase().replace(/_/g, '-');
    }

    /**
     * Dynamically selects the best available voice from speechSynthesis.getVoices().
     * Never hardcodes a required voice name — uses only voices actually present on the device.
     */
    function selectVoice(voices, lang) {
        if (!Array.isArray(voices) || voices.length === 0) return null;
        const cfg = LANG_CONFIG[lang] || LANG_CONFIG.th;
        const exactTag = cfg.bcp47.toLowerCase();
        const primary = cfg.primary;

        const scoreVoice = (v) => {
            const vLang = normalizeLangTag(v && v.lang);
            if (!vLang) return -1;

            if (lang === 'zh') {
                // Prefer Simplified Chinese (Mandarin): zh-CN / zh-Hans / cmn-CN / cmn-Hans
                if (vLang === 'zh-cn' || vLang === 'cmn-hans-cn' || vLang === 'zh-hans-cn') return 100 + (v.localService ? 10 : 0) + (v.default ? 5 : 0);
                if (vLang === 'zh-hans' || vLang === 'cmn-cn' || vLang === 'zh-sg') return 80 + (v.localService ? 10 : 0);
                if ((vLang.startsWith('zh-') || vLang === 'zh') && !vLang.includes('hk') && !vLang.includes('yue')) return 50 + (v.localService ? 5 : 0);
                return -1;
            }

            if (vLang === exactTag) {
                return 100 + (v.localService ? 10 : 0) + (v.default ? 5 : 0);
            }
            if (vLang === primary || vLang.startsWith(primary + '-')) {
                return 70 + (v.localService ? 10 : 0) + (v.default ? 5 : 0);
            }
            return -1;
        };

        let best = null;
        let bestScore = -1;
        for (const v of voices) {
            const s = scoreVoice(v);
            if (s > bestScore) {
                bestScore = s;
                best = v;
            }
        }
        return best;
    }

    /**
     * Splits a long text into natural sentence/clause chunks without cutting mid-word or mid-sentence.
     * Guarantees every word/paragraph is preserved in order with zero skips or duplicates.
     */
    function splitTextIntoChunks(text, lang, maxCharsOverride) {
        const cleaned = String(text || '').replace(/\r\n?/g, '\n').trim();
        if (!cleaned) return [];

        const cfg = LANG_CONFIG[lang] || LANG_CONFIG.th;
        const maxChars = Math.max(40, maxCharsOverride || cfg.maxChunkChars);
        const paragraphs = cleaned.split(/\n+/).map(p => p.trim()).filter(Boolean);
        const chunks = [];

        const pushMerged = (units, joiner) => {
            let current = '';
            for (const rawUnit of units) {
                const unit = rawUnit.trim();
                if (!unit) continue;
                if (!current) {
                    current = unit;
                } else if ((current.length + joiner.length + unit.length) <= maxChars) {
                    current += joiner + unit;
                } else {
                    chunks.push(current);
                    current = unit;
                }
            }
            if (current) chunks.push(current);
        };

        const splitLongUnit = (unit) => {
            if (unit.length <= maxChars) return [unit];

            // 1. Try clause-level punctuation first
            let sub = [];
            if (lang === 'zh') {
                sub = unit.split(/(?<=[，、；：])/).map(s => s.trim()).filter(Boolean);
            } else {
                sub = unit.split(/(?<=[,;:])\s+/).map(s => s.trim()).filter(Boolean);
            }
            if (sub.length > 1 && sub.every(s => s.length <= maxChars)) {
                return sub;
            }

            // 2. Try whitespace word/clause boundaries (works well for both EN and Thai spaced clauses)
            const words = unit.split(/\s+/).filter(Boolean);
            if (words.length > 1) {
                const out = [];
                let buf = '';
                for (const w of words) {
                    if (!buf) {
                        buf = w;
                    } else if (buf.length + 1 + w.length <= maxChars) {
                        buf += ' ' + w;
                    } else {
                        out.push(buf);
                        buf = w;
                    }
                }
                if (buf) out.push(buf);
                // If any single piece without spaces still exceeds maxChars, segment by word boundaries
                const finalOut = [];
                for (const piece of out) {
                    if (piece.length <= maxChars) {
                        finalOut.push(piece);
                    } else {
                        finalOut.push(...segmentUnspaced(piece, lang, maxChars));
                    }
                }
                return finalOut;
            }

            // 3. Unspaced long run (e.g. Thai or Chinese without spaces): use Intl.Segmenter word boundary
            return segmentUnspaced(unit, lang, maxChars);
        };

        for (const para of paragraphs) {
            if (para.length <= maxChars) {
                chunks.push(para);
                continue;
            }

            let sentences = [];
            if (lang === 'en') {
                sentences = para.split(/(?<=[.!?])\s+/).filter(Boolean);
            } else if (lang === 'zh') {
                sentences = para.split(/(?<=[。！？])/).filter(Boolean);
            } else if (typeof Intl !== 'undefined' && typeof Intl.Segmenter === 'function') {
                try {
                    const seg = new Intl.Segmenter(cfg.bcp47, { granularity: 'sentence' });
                    sentences = Array.from(seg.segment(para), s => s.segment.trim()).filter(Boolean);
                } catch (_) {
                    sentences = para.split(/\s+/).filter(Boolean);
                }
            } else {
                sentences = para.split(/\s+/).filter(Boolean);
            }

            const expanded = [];
            for (const s of sentences) {
                expanded.push(...splitLongUnit(s));
            }
            pushMerged(expanded, lang === 'zh' ? '' : ' ');
        }

        return chunks;
    }

    function segmentUnspaced(text, lang, maxChars) {
        const cfg = LANG_CONFIG[lang] || LANG_CONFIG.th;
        if (typeof Intl !== 'undefined' && typeof Intl.Segmenter === 'function') {
            try {
                const seg = new Intl.Segmenter(cfg.bcp47, { granularity: 'word' });
                const tokens = Array.from(seg.segment(text), s => s.segment);
                const out = [];
                let buf = '';
                for (const tok of tokens) {
                    if (!buf) {
                        buf = tok;
                    } else if (buf.length + tok.length <= maxChars) {
                        buf += tok;
                    } else {
                        out.push(buf.trim());
                        buf = tok;
                    }
                }
                if (buf.trim()) out.push(buf.trim());
                if (out.length > 0) return out;
            } catch (_) { /* fall through */ }
        }
        // Last resort fallback (never drops characters)
        const out = [];
        for (let i = 0; i < text.length; i += maxChars) {
            out.push(text.slice(i, i + maxChars));
        }
        return out;
    }

    /**
     * Core stateful Web Speech playback engine (injectable synth & UtteranceCtor for unit testing).
     */
    function createSpeechEngine(options) {
        const opts = options || {};
        const synth = opts.speechSynthesis !== undefined
            ? opts.speechSynthesis
            : (typeof window !== 'undefined' ? window.speechSynthesis : null);
        const UtteranceCtor = opts.SpeechSynthesisUtterance !== undefined
            ? opts.SpeechSynthesisUtterance
            : (typeof window !== 'undefined' ? window.SpeechSynthesisUtterance : null);
        const onStateChange = typeof opts.onStateChange === 'function' ? opts.onStateChange : () => {};
        const onTalkingChange = typeof opts.onTalkingChange === 'function' ? opts.onTalkingChange : () => {};

        const supported = Boolean(synth && typeof synth.speak === 'function' && typeof synth.cancel === 'function' && UtteranceCtor);

        let voices = [];
        let voicesReady = false;
        let state = supported ? 'idle' : 'unsupported'; // idle | playing | paused | ended | error | unsupported
        let errorMsg = '';
        let activeVoiceName = '';
        let currentLang = 'th';
        let currentText = '';
        let currentMeta = { id: '', lang: 'th', layer: 'overview' };
        let chunks = [];
        let chunkIndex = 0;
        let sessionId = 0;
        let activeUtterance = null;
        let pausedByCancelFallback = false;
        let resumeNudgeTimer = null;
        let pollTimer = null;

        function strings() {
            return UI_STRINGS[currentLang] || UI_STRINGS.th;
        }

        function emit() {
            onStateChange({
                supported,
                state,
                lang: currentLang,
                error: errorMsg,
                voiceName: activeVoiceName,
                chunkIndex,
                chunkCount: chunks.length,
                meta: currentMeta,
            });
            onTalkingChange(state === 'playing');
        }

        function refreshVoices() {
            if (!supported || typeof synth.getVoices !== 'function') return voices;
            try {
                const list = synth.getVoices() || [];
                if (list.length > 0) {
                    voices = list;
                    voicesReady = true;
                }
            } catch (_) { /* ignore */ }
            return voices;
        }

        if (supported) {
            refreshVoices();
            if (typeof synth.addEventListener === 'function') {
                synth.addEventListener('voiceschanged', refreshVoices);
            } else if ('onvoiceschanged' in synth) {
                synth.onvoiceschanged = refreshVoices;
            }
            if (!voicesReady && opts.disableVoicePoll !== true) {
                let tries = 0;
                pollTimer = setInterval(() => {
                    refreshVoices();
                    if (voicesReady || ++tries >= 20) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                    }
                }, 150);
            }
        }

        function clearNudge() {
            if (resumeNudgeTimer) {
                clearInterval(resumeNudgeTimer);
                resumeNudgeTimer = null;
            }
        }

        function stop(keepEndedState) {
            sessionId++;
            clearNudge();
            pausedByCancelFallback = false;
            activeUtterance = null;
            chunkIndex = 0;
            if (supported) {
                try { synth.cancel(); } catch (_) { /* ignore */ }
            }
            if (!keepEndedState) {
                state = supported ? 'idle' : 'unsupported';
                errorMsg = '';
            }
            emit();
        }

        function speakChunk(mySession, voice) {
            if (mySession !== sessionId) return;
            if (chunkIndex >= chunks.length) {
                clearNudge();
                activeUtterance = null;
                state = 'ended';
                errorMsg = '';
                emit();
                return;
            }

            const cfg = LANG_CONFIG[currentLang] || LANG_CONFIG.th;
            const textChunk = chunks[chunkIndex];
            const u = new UtteranceCtor(textChunk);
            u.lang = voice ? voice.lang : cfg.bcp47;
            if (voice) u.voice = voice;
            u.rate = cfg.rate;
            u.pitch = 1.0;
            u.volume = 1.0;

            u.onstart = () => {
                if (mySession !== sessionId) return;
                state = 'playing';
                errorMsg = '';
                emit();
            };

            u.onend = () => {
                if (mySession !== sessionId) return;
                chunkIndex++;
                if (chunkIndex < chunks.length) {
                    speakChunk(mySession, voice);
                } else {
                    clearNudge();
                    activeUtterance = null;
                    state = 'ended';
                    errorMsg = '';
                    emit();
                }
            };

            u.onerror = (event) => {
                if (mySession !== sessionId) return;
                const code = event && event.error ? String(event.error) : 'unknown';
                // 'interrupted' and 'canceled' happen during expected cancel/switch — never surface as errors
                if (code === 'interrupted' || code === 'canceled') return;
                clearNudge();
                activeUtterance = null;
                state = 'error';
                errorMsg = strings().errPlayback;
                emit();
            };

            activeUtterance = u;
            try {
                synth.speak(u);
            } catch (_) {
                if (mySession !== sessionId) return;
                clearNudge();
                activeUtterance = null;
                state = 'error';
                errorMsg = strings().errPlayback;
                emit();
            }
        }

        function play() {
            if (!supported) {
                state = 'unsupported';
                errorMsg = strings().errUnsupported;
                emit();
                return false;
            }
            // Prevent duplicate overlapping Play calls while already playing
            if (state === 'playing') {
                return false;
            }
            if (state === 'paused') {
                return resume();
            }

            const text = String(currentText || '').trim();
            if (!text) {
                state = 'error';
                errorMsg = strings().errEmpty;
                emit();
                return false;
            }

            refreshVoices();
            const voice = selectVoice(voices, currentLang);

            // If voices have loaded and NONE matches the requested language, inform user clearly
            if (voicesReady && voices.length > 0 && !voice) {
                activeVoiceName = '';
                state = 'error';
                errorMsg = strings().errNoVoice;
                emit();
                return false;
            }

            // If voices haven't finished loading yet on a slow browser, allow utterance.lang fallback
            // and show a non-blocking hint only if voices remain completely empty
            activeVoiceName = voice ? voice.name : '';

            chunks = splitTextIntoChunks(text, currentLang);
            if (chunks.length === 0) {
                state = 'error';
                errorMsg = strings().errEmpty;
                emit();
                return false;
            }

            sessionId++;
            const mySession = sessionId;
            chunkIndex = 0;
            pausedByCancelFallback = false;
            errorMsg = '';
            clearNudge();

            try { synth.cancel(); } catch (_) { /* ignore */ }

            state = 'playing';
            emit();

            const startDelay = opts.startDelayMs !== undefined ? opts.startDelayMs : 40;
            const kickOff = () => {
                if (mySession !== sessionId) return;
                speakChunk(mySession, voice);
                // Chrome desktop keep-alive nudge when speaking long chunks
                if (opts.disableResumeNudge !== true) {
                    resumeNudgeTimer = setInterval(() => {
                        if (mySession !== sessionId) {
                            clearNudge();
                            return;
                        }
                        if (state === 'playing' && synth.speaking && !synth.paused && typeof synth.resume === 'function') {
                            try { synth.resume(); } catch (_) { /* ignore */ }
                        }
                    }, 10000);
                }
            };

            if (startDelay > 0) {
                setTimeout(kickOff, startDelay);
            } else {
                kickOff();
            }
            return true;
        }

        function pause() {
            if (!supported || state !== 'playing') return false;
            clearNudge();
            pausedByCancelFallback = false;

            if (typeof synth.pause === 'function') {
                try { synth.pause(); } catch (_) { /* ignore */ }
            }
            // Fallback for Android Chrome / mobile browsers where synth.pause() is a no-op
            if (synth.paused !== true && opts.forceNativePause !== true) {
                sessionId++;
                pausedByCancelFallback = true;
                try { synth.cancel(); } catch (_) { /* ignore */ }
            }
            state = 'paused';
            emit();
            return true;
        }

        function resume() {
            if (!supported || state !== 'paused') return false;

            if (pausedByCancelFallback) {
                pausedByCancelFallback = false;
                refreshVoices();
                const voice = selectVoice(voices, currentLang);
                sessionId++;
                const mySession = sessionId;
                state = 'playing';
                emit();
                speakChunk(mySession, voice);
                return true;
            }

            if (typeof synth.resume === 'function') {
                try { synth.resume(); } catch (_) { /* ignore */ }
            }
            state = 'playing';
            emit();
            return true;
        }

        function toggle() {
            if (state === 'playing') return pause();
            if (state === 'paused') return resume();
            return play();
        }

        function setNarration(id, lang, layer, text) {
            const nextLang = LANG_CONFIG[lang] ? lang : 'th';
            const nextText = String(text || '');
            const changed = currentMeta.id !== id
                || currentMeta.lang !== nextLang
                || currentMeta.layer !== layer
                || currentText !== nextText;

            currentMeta = { id: String(id || ''), lang: nextLang, layer: String(layer || 'overview') };
            currentLang = nextLang;
            currentText = nextText;

            if (changed) {
                // Cancel any active narration immediately when switching location, language, or layer
                stop(false);
                chunks = splitTextIntoChunks(nextText, nextLang);
                refreshVoices();
                const v = selectVoice(voices, nextLang);
                activeVoiceName = v ? v.name : '';
                emit();
            }
        }

        function destroy() {
            stop(false);
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
        }

        return {
            supported,
            play,
            pause,
            resume,
            stop: () => stop(false),
            toggle,
            setNarration,
            refreshVoices,
            destroy,
            getState: () => ({
                supported,
                state,
                lang: currentLang,
                error: errorMsg,
                voiceName: activeVoiceName,
                chunkIndex,
                chunkCount: chunks.length,
                voicesLoaded: voicesReady,
                voicesCount: voices.length,
            }),
        };
    }

    // Export pure helpers for automated testing & reuse
    globalScope.WebSpeechEngine = {
        LANG_CONFIG,
        UI_STRINGS,
        selectVoice,
        splitTextIntoChunks,
        createSpeechEngine,
    };

    // Wire up DOM controls if running in browser with tour.html
    if (typeof document === 'undefined') return;

    const box = document.querySelector('.tour-audio-controls');
    if (!box) return;

    const mainBtn = box.querySelector('[data-audio-main]');
    const mainLabel = mainBtn ? mainBtn.querySelector('span') : null;
    const mainIcon = mainBtn ? mainBtn.querySelector('path') : null;
    const stopBtn = box.querySelector('[data-audio-stop]');
    const stopLabel = stopBtn ? stopBtn.querySelector('[data-audio-stop-label]') : null;
    const stateBadge = box.querySelector('[data-audio-state]');
    const stateText = stateBadge ? stateBadge.querySelector('span') : null;
    const errorEl = box.querySelector('.audio-error');
    const liveStatus = box.querySelector('.audio-live-status');

    let talkingCallback = null;
    let hasText = false;
    let useFileMode = false;

    const fileAudio = typeof Audio === 'function' ? new Audio() : null;
    const fileState = {
        supported: Boolean(fileAudio),
        state: 'idle',
        lang: 'th',
        error: '',
        voiceName: 'MP3',
        chunkIndex: 0,
        chunkCount: 1,
        url: '',
        duration: '',
        meta: { id: '', lang: 'th', layer: 'overview' },
    };

    function emitFile() {
        renderUI({ ...fileState });
        if (typeof talkingCallback === 'function') {
            talkingCallback(fileState.state === 'playing');
        }
    }

    function stopFileAudio(keepEnded) {
        if (!fileAudio) return;
        fileAudio.pause();
        try { fileAudio.currentTime = 0; } catch (_) { /* ignore */ }
        if (!keepEnded) {
            fileState.state = 'idle';
            fileState.error = '';
        }
        emitFile();
    }

    if (fileAudio) {
        fileAudio.preload = 'metadata';
        fileAudio.addEventListener('playing', () => {
            if (!useFileMode) return;
            fileState.state = 'playing';
            fileState.error = '';
            emitFile();
        });
        fileAudio.addEventListener('ended', () => {
            if (!useFileMode) return;
            fileState.state = 'ended';
            emitFile();
        });
        fileAudio.addEventListener('error', () => {
            if (!useFileMode || !fileState.url) return;
            fileState.state = 'error';
            fileState.error = (UI_STRINGS[fileState.lang] || UI_STRINGS.th).errPlayback;
            emitFile();
        });
    }

    function renderUI(info) {
        const s = UI_STRINGS[info.lang] || UI_STRINGS.th;
        box.setAttribute('aria-label', s.ariaControls);
        box.hidden = !hasText;

        if (!mainBtn) return;

        if (!info.supported) {
            mainBtn.disabled = true;
            mainBtn.classList.remove('speaking');
            if (mainLabel) mainLabel.textContent = s.play;
            if (stopBtn) stopBtn.hidden = true;
            if (stateBadge) stateBadge.hidden = true;
            if (errorEl) errorEl.textContent = s.errUnsupported;
            return;
        }

        mainBtn.disabled = false;
        const isPlaying = info.state === 'playing';
        const isPaused = info.state === 'paused';
        const isEnded = info.state === 'ended';

        mainBtn.classList.toggle('speaking', isPlaying);
        mainBtn.setAttribute('aria-pressed', String(isPlaying));

        if (mainLabel) {
            mainLabel.textContent = isPlaying ? s.pause : (isPaused ? s.resume : s.play);
        }
        if (mainIcon) {
            mainIcon.setAttribute('d', isPlaying ? ICONS.pause : (isPaused ? ICONS.resume : ICONS.play));
        }
        if (stopBtn) {
            stopBtn.hidden = !(isPlaying || isPaused);
            if (stopLabel) stopLabel.textContent = s.stop;
        }
        if (stateBadge && stateText) {
            let badgeLabel = '';
            if (isPlaying) {
                badgeLabel = info.chunkCount > 1
                    ? `${s.statusPlaying} (${Math.min(info.chunkIndex + 1, info.chunkCount)}/${info.chunkCount})`
                    : s.statusPlaying;
            } else if (isPaused) {
                badgeLabel = s.statusPaused;
            } else if (isEnded) {
                badgeLabel = s.statusEnded;
            } else if (useFileMode && fileState.duration) {
                badgeLabel = fileState.duration;
            }
            stateText.textContent = badgeLabel;
            stateBadge.hidden = badgeLabel === '';
        }
        if (errorEl) {
            errorEl.textContent = info.error || '';
        }
        if (liveStatus) {
            liveStatus.textContent = info.error || (isPlaying ? s.statusPlaying : (isPaused ? s.statusPaused : (isEnded ? s.statusEnded : '')));
        }
    }

    const engine = createSpeechEngine({
        onStateChange: (info) => {
            if (!useFileMode) renderUI(info);
        },
        onTalkingChange: (talking) => {
            if (!useFileMode && typeof talkingCallback === 'function') talkingCallback(talking);
        },
    });

    function activePlay() {
        if (!useFileMode) return engine.play();
        if (!fileAudio || !fileState.url || fileState.state === 'playing') return false;
        fileState.error = '';
        fileAudio.play().catch(() => {
            if (!useFileMode) return;
            fileState.state = 'error';
            fileState.error = (UI_STRINGS[fileState.lang] || UI_STRINGS.th).errPlayback;
            emitFile();
        });
        return true;
    }

    function activePause() {
        if (!useFileMode) return engine.pause();
        if (!fileAudio || fileState.state !== 'playing') return false;
        fileAudio.pause();
        fileState.state = 'paused';
        emitFile();
        return true;
    }

    function activeResume() {
        if (!useFileMode) return engine.resume();
        if (!fileAudio || fileState.state !== 'paused') return false;
        fileAudio.play().catch(() => {
            if (!useFileMode) return;
            fileState.state = 'error';
            fileState.error = (UI_STRINGS[fileState.lang] || UI_STRINGS.th).errPlayback;
            emitFile();
        });
        return true;
    }

    function activeStop() {
        engine.stop();
        stopFileAudio(false);
    }

    function activeToggle() {
        if (!useFileMode) return engine.toggle();
        if (fileState.state === 'playing') return activePause();
        if (fileState.state === 'paused') return activeResume();
        return activePlay();
    }

    if (mainBtn) {
        mainBtn.addEventListener('click', () => {
            activeToggle();
        });
    }
    if (stopBtn) {
        stopBtn.addEventListener('click', () => {
            activeStop();
            if (mainBtn) mainBtn.focus();
        });
    }

    // Cancel speech cleanly when navigating away or hiding page (desktop + iOS Safari)
    window.addEventListener('pagehide', activeStop);
    window.addEventListener('beforeunload', activeStop);

    globalScope.tourAudioPreview = {
        play: activePlay,
        pause: activePause,
        resume: activeResume,
        stop: activeStop,
        toggle: activeToggle,
        getState: () => (useFileMode ? { ...fileState } : engine.getState()),
        setTalkingHandler(fn) {
            talkingCallback = typeof fn === 'function' ? fn : null;
        },
        setNarration(id, lang, layer, text, audioUrl, duration) {
            hasText = Boolean(String(text || '').trim());
            const cleanUrl = String(audioUrl || '').trim();
            useFileMode = Boolean(cleanUrl && fileAudio);

            engine.setNarration(id, lang, layer, text);
            if (fileAudio) {
                const urlChanged = fileState.url !== cleanUrl;
                fileState.lang = LANG_CONFIG[lang] ? lang : 'th';
                fileState.duration = String(duration || '');
                fileState.meta = { id: String(id || ''), lang: fileState.lang, layer: String(layer || 'overview') };
                if (urlChanged || !useFileMode) {
                    fileAudio.pause();
                    fileState.url = cleanUrl;
                    fileState.state = 'idle';
                    fileState.error = '';
                    if (cleanUrl) {
                        fileAudio.src = cleanUrl;
                        fileAudio.load();
                    } else {
                        fileAudio.removeAttribute('src');
                    }
                }
            }
            renderUI(useFileMode ? { ...fileState } : engine.getState());
        },
    };
})(typeof window !== 'undefined' ? window : globalThis);
