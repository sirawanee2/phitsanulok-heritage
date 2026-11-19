(async () => {
    const counter = document.querySelector('[data-visit-count]');
    if (!counter) return;

    try {
        const key = 'chan-palace-visit';
        let id = sessionStorage.getItem(key);
        if (!id) {
            id = crypto.randomUUID();
            sessionStorage.setItem(key, id);
        }
        const response = await fetch('api/visits.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id })
        });
        if (!response.ok) return;
        const { total } = await response.json();
        counter.querySelector('output').textContent = new Intl.NumberFormat().format(total);
        counter.hidden = false;
    } catch (error) {
        console.error('Visit count unavailable:', error);
    }
})();
