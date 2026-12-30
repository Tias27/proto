// Gerak UI v2: angka naik, donat tergambar, tab status dengan penanda meluncur.
// Server sudah merender nilai akhir; skrip ini hanya menganimasikannya, jadi halaman tetap benar tanpa JS.
const reduce = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function countUp(root) {
    root.querySelectorAll('[data-count]').forEach((el) => {
        const to = Number(el.dataset.count);
        if (!Number.isFinite(to) || to <= 0) return;
        const start = performance.now() + 350;
        const dur = 900;
        el.textContent = '0';
        const step = (t) => {
            const p = Math.min(1, Math.max(0, (t - start) / dur));
            el.textContent = String(Math.round(to * (1 - Math.pow(1 - p, 3))));
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    });
}

function donuts(root) {
    root.querySelectorAll('[data-donut]').forEach((box) => {
        const slices = [...box.querySelectorAll('[data-slice]')];
        const finals = slices.map((c) => c.style.strokeDasharray);
        slices.forEach((c) => { c.style.strokeDasharray = `0 ${finals[0].split(' ')[1] ?? 999}`; });
        setTimeout(() => slices.forEach((c, i) => { c.style.strokeDasharray = finals[i]; }), 450);

        // Sorot potongan donat saat keterangannya disentuh.
        box.querySelectorAll('[data-slice-key]').forEach((li) => {
            li.addEventListener('mouseenter', () => slices.forEach((c) => {
                c.style.opacity = c.dataset.slice === li.dataset.sliceKey ? '1' : '0.25';
            }));
            li.addEventListener('mouseleave', () => slices.forEach((c) => { c.style.opacity = '1'; }));
        });
    });
}

function segmentedFilters(root) {
    root.querySelectorAll('[data-seg-scope]').forEach((scope) => {
        const seg = scope.querySelector('[data-seg]');
        if (!seg) return;
        const ind = seg.querySelector('.seg-ind');
        const rows = [...scope.querySelectorAll('[data-group]')];
        const more = scope.querySelector('[data-seg-more]');
        const move = (btn) => {
            ind.style.left = `${btn.offsetLeft}px`;
            ind.style.width = `${btn.offsetWidth}px`;
        };
        const current = () => seg.querySelector('[aria-pressed="true"]');
        (document.fonts?.ready ?? Promise.resolve()).then(() => move(current()));
        window.addEventListener('resize', () => move(current()));

        seg.querySelectorAll('button[data-filter]').forEach((btn) => btn.addEventListener('click', () => {
            current().setAttribute('aria-pressed', 'false');
            btn.setAttribute('aria-pressed', 'true');
            move(btn);
            const f = btn.dataset.filter;
            rows.forEach((r) => { r.hidden = f !== 'all' && r.dataset.group !== f; });
            more?.classList.toggle('hidden', f === 'all');
        }));
    });
}

// Hitung mundur masuk otomatis dari IP terdaftar. Berhenti bila pengguna menekan Batal
// atau mulai mengisi form akun lain.
function ipLoginCountdown(root) {
    const form = root.querySelector('[data-ip-login]');
    const total = Number(form?.dataset.countdown || 0);
    if (!form || total <= 0) return;
    const n = form.querySelector('[data-countdown-n]');
    const bar = form.querySelector('[data-countdown-bar]');
    const text = form.querySelector('[data-countdown-text]');
    const started = performance.now();
    let frame = 0;
    const stop = () => {
        cancelAnimationFrame(frame);
        text.hidden = true;
        bar.style.width = '0';
    };
    const tick = (t) => {
        const elapsed = (t - started) / 1000;
        n.textContent = String(Math.max(0, Math.ceil(total - elapsed)));
        bar.style.width = `${Math.min(100, (elapsed / total) * 100)}%`;
        if (elapsed >= total) {
            form.requestSubmit();
            return;
        }
        frame = requestAnimationFrame(tick);
    };
    frame = requestAnimationFrame(tick);
    form.querySelector('[data-countdown-cancel]')?.addEventListener('click', stop);
    document.querySelectorAll('input[name="email"], input[name="password"]').forEach((i) => i.addEventListener('focus', stop, { once: true }));
}

// Garis SVG yang "digambar" (.draw, .draw-late): setelah animasi selesai pola dash dilepas, karena Chrome kadang tidak
// menggambar ulang garis di keadaan akhir animasi dash, sehingga garis tetap tak terlihat.
function drawnLines(root) {
    root.querySelectorAll('.draw, .draw-late').forEach((path) => {
        path.addEventListener('animationend', () => path.classList.add('drawn'), { once: true });
    });
}

export function initMotion(root = document) {
    segmentedFilters(root);
    ipLoginCountdown(root);
    if (reduce()) {
        // Hentikan animasi SVG berulang untuk pengguna yang memilih mengurangi gerak.
        root.querySelectorAll('[data-motion] animate, [data-motion] animateMotion').forEach((a) => a.remove());
        return;
    }
    countUp(root);
    donuts(root);
    drawnLines(root);
}
