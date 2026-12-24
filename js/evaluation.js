
/* ============================================
   CHAN PALACE VIRTUAL TOUR - EVALUATION JS
   ============================================ */

const ROLE_KEYS = ['tourist', 'student', 'public', 'expert'];
const MESSAGES = {
    th: { save: 'บันทึกไม่สำเร็จ กรุณาลองอีกครั้ง', mean: 'ค่าเฉลี่ยของคุณ', home: 'กลับหน้าหลัก' },
    en: { save: 'Could not save. Please try again.', mean: 'Your average', home: 'Back to Home' },
    zh: { save: '无法保存，请重试。', mean: '您的平均分', home: '返回首页' }
};

class EvaluationSystem {
    constructor() {
        this.currentLang = 'th';
        this.content = null;
        this.submitting = false;
        this.init();
    }

    async init() {
        await this.loadContent();
        this.setupLanguage();
        this.renderHero();
        this.renderContent();
        this.setupNavigation();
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

    renderContent() {
        const container = document.querySelector('.eval-content');
        if (!container || !this.content) return;

        container.innerHTML = '';
        this.renderQuestionnaire(container);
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
            <a href="index.html?lang=${this.currentLang}" class="view-results-btn" style="display:inline-block;text-decoration:none">${messages.home}</a>
        `;
        form.innerHTML = '';
        form.appendChild(successMsg);
    }

    calculatePersonalMean(scores) {
        let total = 0, count = 0;
        Object.values(scores).forEach(arr => {
            arr.forEach(s => { total += s; count++; });
        });
        return total / count;
    }
}

// Initialize
document.addEventListener('DOMContentLoaded', () => {
    window.evaluationSystem = new EvaluationSystem();
});
