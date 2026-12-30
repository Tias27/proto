// JavaScript ringan (DESIGN 2): tanpa framework, digerakkan atribut data-*.
import './bootstrap';
import { initUpload } from './upload';
import { initPolling } from './polling';
import { initMotion } from './motion';

function onReady(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
}

onReady(() => {
    initMotion();

    // Toggle elemen: <button data-toggle="#id">
    document.querySelectorAll('[data-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.querySelector(btn.dataset.toggle);
            if (!target) return;
            // data-toggle-class: sembunyikan lewat kelas (mis. hanya di mobile), selain itu atribut hidden.
            const cls = btn.dataset.toggleClass;
            const hidden = cls ? target.classList.toggle(cls) : target.toggleAttribute('hidden');
            btn.setAttribute('aria-expanded', String(!hidden));
        });
    });

    // Dialog: <button data-dialog-open="#id">, <button data-dialog-close>
    document.querySelectorAll('[data-dialog-open]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const dlg = document.querySelector(btn.dataset.dialogOpen);
            if (!dlg) return;
            // Isi field tersembunyi dari data-* tombol pembuka (mis. ID finding untuk override).
            Object.entries(btn.dataset).forEach(([k, v]) => {
                if (!k.startsWith('fill')) return;
                const name = k.slice(4).replace(/^./, (c) => c.toLowerCase());
                dlg.querySelectorAll(`[data-fill-target="${name}"]`).forEach((el) => {
                    if ('value' in el && el.tagName !== 'SPAN' && el.tagName !== 'DIV') el.value = v;
                    else el.textContent = v;
                });
                dlg.querySelectorAll(`form[data-fill-action="${name}"]`).forEach((f) => { f.action = v; });
            });
            dlg.showModal();
        });
    });
    document.querySelectorAll('[data-dialog-close]').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('dialog')?.close());
    });
    document.querySelectorAll('dialog').forEach((dlg) => {
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    });

    // ConfirmDialog: alasan kosong menonaktifkan tombol konfirmasi (DESIGN 20).
    document.querySelectorAll('[data-require-reason]').forEach((form) => {
        const field = form.querySelector('[data-reason]');
        const submit = form.querySelector('[type="submit"]');
        if (!field || !submit) return;
        const sync = () => { submit.disabled = field.value.trim().length < 3; };
        field.addEventListener('input', sync);
        sync();
    });

    // Tab: <div data-tabs> <button data-tab="a"> ... <section data-tab-panel="a">
    document.querySelectorAll('[data-tabs]').forEach((root) => {
        const buttons = root.querySelectorAll('[data-tab]');
        const panels = root.querySelectorAll('[data-tab-panel]');
        const activate = (name) => {
            buttons.forEach((b) => {
                const on = b.dataset.tab === name;
                b.setAttribute('aria-selected', String(on));
                b.classList.toggle('border-brand-600', on);
                b.classList.toggle('text-brand-700', on);
                b.classList.toggle('border-transparent', !on);
            });
            panels.forEach((p) => p.classList.toggle('max-xl:hidden', p.dataset.tabPanel !== name));
        };
        buttons.forEach((b) => b.addEventListener('click', () => activate(b.dataset.tab)));
        if (buttons[0]) activate(buttons[0].dataset.tab);
    });

    // Pratinjau gambar bukti tanpa meninggalkan halaman (FR-RVW-02), dengan zoom.
    const viewer = document.querySelector('#image-viewer');
    if (viewer) {
        const img = viewer.querySelector('img');
        const caption = viewer.querySelector('[data-caption]');
        let scale = 1;
        const apply = () => { img.style.transform = `scale(${scale})`; };
        document.querySelectorAll('[data-zoom-src]').forEach((el) => {
            el.addEventListener('click', () => {
                img.src = el.dataset.zoomSrc;
                caption.textContent = el.dataset.caption || '';
                scale = 1; apply();
                viewer.showModal();
            });
        });
        viewer.querySelector('[data-zoom-in]')?.addEventListener('click', () => { scale = Math.min(scale + 0.5, 5); apply(); });
        viewer.querySelector('[data-zoom-out]')?.addEventListener('click', () => { scale = Math.max(scale - 0.5, 0.5); apply(); });
    }

    // Flash sukses hilang otomatis; flash gagal tetap sampai ditutup (DESIGN 20).
    // Muat ulang berkala selama ada pemrosesan di background: <div data-refresh-seconds="10">.
    // Ditunda selama dialog terbuka agar isian formulir tidak hilang.
    const refresh = document.querySelector('[data-refresh-seconds]');
    if (refresh) {
        const wait = Math.max(5, Number(refresh.dataset.refreshSeconds) || 10) * 1000;
        const tick = () => (document.querySelector('dialog[open]') ? setTimeout(tick, wait) : window.location.reload());
        setTimeout(tick, wait);
    }
    document.querySelectorAll('[data-autohide]').forEach((el) => setTimeout(() => el.remove(), 5000));
    document.querySelectorAll('[data-dismiss]').forEach((btn) => btn.addEventListener('click', () => btn.closest('[data-dismissible]')?.remove()));

    // Konfirmasi sederhana: <form data-confirm="Pesan">
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            // Tombol dengan data-no-confirm (mis. pratinjau) tidak mengubah data, jadi tanpa dialog.
            if (e.submitter?.hasAttribute('data-no-confirm')) return;
            if (!window.confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // Navigasi otomatis untuk select filter: <select data-autosubmit>
    document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form?.submit()));

    initUpload();
    initPolling();
});

// Toggle tampil kata sandi (DESIGN 19.1).
onReady(() => {
    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.querySelector(btn.dataset.passwordToggle);
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Sembunyi' : 'Tampil';
        });
    });
});

// Dialog yang harus terbuka saat halaman dimuat (mis. ada error validasi di dalamnya).
onReady(() => document.querySelectorAll('dialog[data-autoopen]').forEach((d) => d.showModal()));

// Chip KB-REF-n membuka blok referensinya (DESIGN 19.4): <a data-open-details="id">.
onReady(() => {
    document.addEventListener('click', (e) => {
        const chip = e.target.closest('[data-open-details]');
        const target = chip && document.getElementById(chip.dataset.openDetails);
        if (!target) return;
        // Buka juga <details> pembungkusnya agar blok referensi benar-benar terlihat.
        for (let d = target; d; d = d.parentElement?.closest('details')) d.open = true;
    });
});
