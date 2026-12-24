(async () => {
    const counter = document.querySelector('[data-visit-count]');
    if (document.visibilityState !== 'visible') {
        await new Promise(resolve => {
            function onVisibility() {
                if (document.visibilityState !== 'visible') return;
                document.removeEventListener('visibilitychange', onVisibility);
                resolve();
            }
            document.addEventListener('visibilitychange', onVisibility);
        });
    }

    try {
        const key = 'chan-palace-visitor-id';
        let id = localStorage.getItem(key);
        if (!id) {
            id = crypto.randomUUID();
            localStorage.setItem(key, id);
        }
        const response = await fetch('api/visits.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ visitor_id: id }),
            keepalive: true
        });
        if (!response.ok || !counter) return;
        const { total } = await response.json();
        counter.querySelector('output').textContent = new Intl.NumberFormat().format(total);
        counter.hidden = false;
    } catch (error) {
        console.error('Visit count unavailable:', error);
    }
})();
