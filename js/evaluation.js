
/* ============================================
   CHAN PALACE VIRTUAL TOUR - EVALUATION JS
   ============================================ */

const ROLE_KEYS = ['tourist', 'student', 'public', 'expert'];
const MESSAGES = {
    th: { save: 'บันทึกไม่สำเร็จ กรุณาลองอีกครั้ง', load: 'โหลดผลประเมินไม่สำเร็จ กรุณาลองอีกครั้ง', mean: 'ค่าเฉลี่ยของคุณ' },
    en: { save: 'Could not save. Please try again.', load: 'Could not load results. Please try again.', mean: 'Your average' },
    zh: { save: '无法保存，请重试。', load: '无法加载结果，请重试。', mean: '您的平均分' }
};

class EvaluationSystem {
    constructor() {
        this.currentLang = 'th';
        this.content = null;
        this.summary = null;
        this.submitting = false;
        this.currentTab = 'questionnaire';
        this.init();
    }

    async init() {
        await this.loadContent();
        this.setupLanguage();
        if (window.EvalGuide) this.guide = new EvalGuide(this);
        this.renderHero();
        this.renderTabs();
        this.renderContent();
        this.setupNavigation();
    }

    async loadResponses() {
        this.resultsRequest?.abort();
        const request = new AbortController();
        this.resultsRequest = request;
        this.summary = null;
        this.resultsError = false;
        this.renderContent();
        try {
            const res = await fetch('api/get_evaluations.php', { signal: request.signal });
            const result = await res.json();
            if (request.signal.aborted) return;
            if (!res.ok || !result.success || !result.summary) throw new Error('Results unavailable');
            this.summary = result.summary;
        } catch (error) {
            if (request.signal.aborted) return;
            this.resultsError = true;
            console.error(error);
        }
        if (this.currentTab === 'results') this.renderContent();
    }

    async loadContent() {
        try {
            const response = await fetch('assets/data/content.json');
            this.content = await response.json();
        } catch (error) {
            console.error('Error loading content:', error);
        }
    }

    setupLanguage() {
        const params = new URLSearchParams(window.location.search);
        const lang = params.get('lang');
        this.currentLang = ['th', 'en', 'zh'].includes(lang) ? lang : 'th';

        // Update nav language buttons
        document.querySelectorAll('.lang-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.lang === this.currentLang);
            btn.addEventListener('click', (e) => {
                const lang = e.target.dataset.lang;
                this.switchLanguage(lang);
            });
        });
    }

    switchLanguage(lang) {
        if (this.submitting) return;
        this.currentLang = lang;
        const url = new URL(window.location);
        url.searchParams.set('lang', lang);
        window.history.replaceState({}, '', url);
        // main.js also listens on .lang-btn clicks and overwrites .hero-title/
        // .hero-subtitle with the homepage's own text; defer so this runs after
        // every same-tick click handler, regardless of listener attach order.
        setTimeout(() => this.renderHero(), 0);
        this.renderContent();
        this.renderTabs();
    }

    renderHero() {
        const data = this.content?.evaluation?.[this.currentLang];
        if (!data) return;
        const titleEl = document.querySelector('.hero-title');
        const subtitleEl = document.querySelector('.hero-subtitle');
        if (titleEl) titleEl.textContent = data.hero_title;
        if (subtitleEl) subtitleEl.textContent = data.hero_subtitle;
    }

    setupNavigation() {
        const nav = document.querySelector('.main-nav');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) nav?.classList.add('scrolled');
            else nav?.classList.remove('scrolled');
        });
    }

    renderTabs() {
        const data = this.content?.evaluation?.[this.currentLang];
        if (!data) return;

        const tabsContainer = document.querySelector('.eval-tabs');
        if (!tabsContainer) return;

        tabsContainer.innerHTML = Object.entries(data.tabs).map(([key, label]) => `
            <button class="eval-tab ${this.currentTab === key ? 'active' : ''}" data-tab="${key}">
                ${label}
            </button>
        `).join('');

        tabsContainer.querySelectorAll('.eval-tab').forEach(tab => {
            tab.addEventListener('click', (e) => {
                this.openTab(e.currentTarget.dataset.tab);
            });
        });
    }

    openTab(tab) {
        if (this.submitting) return;
        this.currentTab = tab;
        this.renderTabs();
        if (tab === 'results') this.loadResponses();
        else this.renderContent();
    }

    renderContent() {
        const container = document.querySelector('.eval-content');
        if (!container || !this.content) return;

        container.innerHTML = '';

        switch (this.currentTab) {
            case 'questionnaire':
                this.renderQuestionnaire(container);
                break;
            case 'results':
                this.renderResults(container);
                break;
        }
        this.guide?.onRender(this.currentTab);
    }

    renderQuestionnaire(container) {
        const data = this.content.evaluation[this.currentLang];
        const ui = this.content[this.currentLang].ui;

        let html = `
            <div class="questionnaire-container">
                <div class="eval-form-header">
                    <h3>${data.section_title}</h3>
                    <p>${data.section_desc}</p>
                </div>
                <form class="eval-form" id="evalForm">
                    <div class="form-group">
                        <label>${data.form.name_label}</label>
                        <input type="text" name="name" maxlength="100" class="form-input" placeholder="${data.form.name_label}">
                    </div>
                    <div class="form-group">
                        <label>${data.form.role_label}</label>
                        <select name="role" class="form-select" required>
                            ${data.form.roles.map((label, index) => `<option value="${ROLE_KEYS[index]}">${label}</option>`).join('')}
                        </select>
                    </div>
        `;

        data.dimensions.forEach((dim, dimIndex) => {
            html += `
                <div class="dimension-block">
                    <div class="dimension-header">
                        <h4>${dim.title}</h4>
                        <span class="dimension-en">${dim.title_en}</span>
                    </div>
                    <div class="questions-list">
            `;

            dim.questions.forEach((q, qIndex) => {
                const name = `${dim.id}_q${qIndex}`;
                html += `
                    <div class="question-item">
                        <div class="question-text">
                            <span class="q-number">${dimIndex + 1}.${qIndex + 1}</span>
                            <span>${q}</span>
                        </div>
                        <div class="star-rating">
                            ${data.scale_values.slice().reverse().map(val => `
                                <input type="radio" id="${name}_${val}" name="${name}" value="${val}" required>
                                <label for="${name}_${val}" title="${data.scale_labels[val - 1]}">★</label>
                            `).join('')}
                        </div>
                    </div>
                `;
            });

            html += `</div></div>`;
        });

        html += `
                    <div class="form-group">
                        <label>${data.form.feedback_label}</label>
                        <textarea name="feedback" maxlength="2000" class="form-input feedback-textarea" placeholder="${data.form.feedback_placeholder}" rows="4"></textarea>
                    </div>
                    <p role="alert" hidden></p>
                    <button type="submit" class="submit-btn">
                        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        ${data.form.submit}
                    </button>
                </form>
            </div>
        `;

        container.innerHTML = html;

        // Form submission
        document.getElementById('evalForm').addEventListener('submit', (e) => {
            e.preventDefault();
            this.handleSubmit(e.target);
        });
    }

    async handleSubmit(form) {
        if (this.submitting) return;
        const formData = new FormData(form);
        const data = this.content.evaluation[this.currentLang];

        const scores = {};
        data.dimensions.forEach(dim => {
            scores[dim.id] = [];
            for (let i = 0; i < dim.questions.length; i++) {
                const val = parseInt(formData.get(`${dim.id}_q${i}`));
                scores[dim.id].push(val);
            }
        });

        const response = {
            name: (formData.get('name') || '').trim(),
            role_key: formData.get('role'),
            lang: this.currentLang,
            feedback: (formData.get('feedback') || '').trim(),
            scores
        };
        const signature = JSON.stringify(response);
        const submitBtn = form.querySelector('.submit-btn');
        const status = form.querySelector('[role="alert"]');
        const messages = MESSAGES[this.currentLang];
        this.submitting = true;
        submitBtn.disabled = true;
        status.hidden = true;

        try {
            if (this.pendingSubmission?.signature !== signature) {
                this.pendingSubmission = { signature, id: crypto.randomUUID() };
            }
            const res = await fetch('api/submit_evaluation.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ...response, submission_id: this.pendingSubmission.id })
            });
            const result = await res.json();
            if (!res.ok || !result.success) throw new Error(result.error || 'Save failed');
            this.pendingSubmission = null;
        } catch (error) {
            status.textContent = messages.save;
            status.hidden = false;
            console.error(error);
            return;
        } finally {
            this.submitting = false;
            submitBtn.disabled = false;
        }

        const successMsg = document.createElement('div');
        successMsg.className = 'success-message';
        successMsg.innerHTML = `
            <div class="success-icon">✓</div>
            <h4>${data.form.success}</h4>
            <p>${messages.mean} ${this.calculatePersonalMean(scores).toFixed(2)}</p>
            <button type="button" class="view-results-btn">${data.tabs.results}</button>
        `;
        form.innerHTML = '';
        form.appendChild(successMsg);
        successMsg.querySelector('button').addEventListener('click', () => {
            this.openTab('results');
            window.scrollTo(0, 0);
        });
        this.guide?.celebrate();
    }

    calculatePersonalMean(scores) {
        let total = 0, count = 0;
        Object.values(scores).forEach(arr => {
            arr.forEach(s => { total += s; count++; });
        });
        return total / count;
    }

    renderResults(container) {
        const data = this.content.evaluation[this.currentLang];
        const stats = this.summary;
        if (this.resultsError) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'view-results-btn';
            retry.textContent = MESSAGES[this.currentLang].load;
            retry.addEventListener('click', () => this.loadResponses());
            container.appendChild(retry);
            return;
        }

        if (!stats) {
            container.innerHTML = `
                <div class="results-container">
                    <div class="reviews-section">
                        <p class="reviews-empty">
                            <span class="reviews-loading-spinner"></span>
                            ${data.results.reviews_loading}
                        </p>
                    </div>
                </div>
            `;
            return;
        }

        if (stats.total === 0) {
            container.innerHTML = `
                <div class="results-container">
                    <div class="reviews-section">
                        <h4>${data.results.reviews_title}</h4>
                        <p class="reviews-empty">${data.results.reviews_empty}</p>
                    </div>
                </div>
            `;
            return;
        }

        const interpretation = this.getInterpretation(stats.overall_mean);

        let html = `
            <div class="results-container">
                <div class="results-header">
                    <h3>${data.results.interpretation}</h3>
                    <div class="overall-score">
                        <div class="score-circle">
                            <span class="score-value">${stats.overall_mean.toFixed(2)}</span>
                            <span class="score-max">/5.00</span>
                        </div>
                        <div class="score-label">${interpretation}</div>
                    </div>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">👥</div>
                        <div class="stat-value">${stats.total}</div>
                        <div class="stat-label">${data.results.total_samples}</div>
                    </div>
                    <div class="stat-card highlight">
                        <div class="stat-icon">📊</div>
                        <div class="stat-value">${stats.overall_mean.toFixed(2)}</div>
                        <div class="stat-label">${data.results.overall_mean}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">💬</div>
                        <div class="stat-value">${stats.feedback_count}</div>
                        <div class="stat-label">${data.results.feedback_count}</div>
                    </div>
                </div>

            </div>
        `;

        container.innerHTML = html;
    }

    getInterpretation(mean) {
        const data = this.content.evaluation[this.currentLang];
        if (mean >= 4.51) return data.results.criteria["4.51-5.00"];
        if (mean >= 3.51) return data.results.criteria["3.51-4.50"];
        if (mean >= 2.51) return data.results.criteria["2.51-3.50"];
        if (mean >= 1.51) return data.results.criteria["1.51-2.50"];
        return data.results.criteria["1.00-1.50"];
    }
}

// Initialize
document.addEventListener('DOMContentLoaded', () => {
    window.evaluationSystem = new EvaluationSystem();
});
