// PollingIndicator (DESIGN 11.3, 20): polling tiap 5 detik saat QUEUED/EXTRACTING/VALIDATING.
const PROCESSING = ['QUEUED', 'EXTRACTING', 'VALIDATING'];

export function initPolling() {
    document.querySelectorAll('[data-poll-url]').forEach((el) => {
        const url = el.dataset.pollUrl;
        const interval = (Number(el.dataset.pollInterval) || 5) * 1000;
        const initial = el.dataset.pollStatus;
        const label = el.querySelector('[data-poll-label]');
        const stage = el.querySelector('[data-poll-stage]');
        const updated = el.querySelector('[data-poll-updated]');
        if (!PROCESSING.includes(initial)) return;

        const tick = async () => {
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (res.status === 401 || res.status === 419) { window.location.assign('/login'); return; }
                const body = await res.json();
                const d = body.data;
                if (!d) throw new Error('no data');
                label.textContent = d.label;
                if (stage) stage.textContent = d.progress?.total ? `${d.progress.stage_label}: ${d.progress.done}/${d.progress.total}` : (d.progress?.stage_label || '');
                if (updated) updated.textContent = `Diperbarui ${new Date().toLocaleTimeString('id-ID')}`;
                if (!PROCESSING.includes(d.status)) { window.location.reload(); return; }
            } catch (_) {
                if (updated) updated.textContent = 'Gagal memperbarui status. Mencoba lagi...';
            }
            setTimeout(tick, interval);
        };
        setTimeout(tick, interval);
    });
}
