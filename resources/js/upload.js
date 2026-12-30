// UploadDropzone (DESIGN 20): progres unggah (FR-UPL-01), peringatan duplikat (FR-UPL-04), error jaringan (ERR-01).
// Pemeriksaan di browser hanya membantu pengguna; server tetap memeriksa ulang semuanya (SEC-03, SEC-04).
export function initUpload() {
    document.querySelectorAll('form[data-upload]').forEach((form) => {
        const $ = (sel) => form.querySelector(sel);
        const input = $('input[type="file"]');
        const zone = $('[data-dropzone]');
        const nameEl = $('[data-file-name]');
        const bar = $('[data-progress]');
        const barFill = $('[data-progress-fill]');
        const barText = $('[data-progress-text]');
        const errorBox = $('[data-upload-error]');
        const dupBox = $('[data-duplicate]');
        const dupList = $('[data-duplicate-list]');
        const dupHash = $('[data-duplicate-hash]');
        const dupOthers = $('[data-duplicate-others]');
        const dupOthersCount = $('[data-duplicate-others-count]');
        const dupConfirm = $('[data-duplicate-confirm]');
        const dupField = $('input[type="hidden"][name="confirm_duplicate"]');
        const submit = $('[type="submit"]');
        const maxBytes = Number(form.dataset.maxBytes) || 0;
        const extensions = (form.dataset.extensions || '').split(',').filter(Boolean);

        // Dengan JavaScript, konfirmasi duplikat memakai tombol, bukan kotak centang.
        form.querySelectorAll('[data-noscript]').forEach((el) => el.remove());
        if (dupConfirm) dupConfirm.hidden = false;

        const fieldError = (field, msg) => {
            const el = $(`[data-field-error="${field}"]`);
            if (el) el.textContent = msg;
            else { errorBox.hidden = false; errorBox.textContent = msg; }
        };

        const clearErrors = () => {
            errorBox.hidden = true; errorBox.textContent = '';
            form.querySelectorAll('[data-field-error]').forEach((el) => { el.textContent = ''; });
        };

        const checkFile = () => {
            const f = input.files?.[0];
            if (!f) return 'Pilih file laporan terlebih dahulu.';
            const ext = f.name.includes('.') ? f.name.split('.').pop().toLowerCase() : '';
            if (extensions.length && !extensions.includes(ext)) return `Format file tidak didukung. Gunakan ${extensions.map((e) => e.toUpperCase()).join(', ')}.`;
            if (maxBytes && f.size > maxBytes) return `Ukuran file melebihi batas ${Math.round(maxBytes / 1048576)} MB.`;
            return null;
        };

        const showFile = () => {
            const f = input.files?.[0];
            nameEl.textContent = f ? `${f.name} (${(f.size / 1048576).toFixed(2)} MB)` : 'Belum ada file dipilih';
            clearErrors();
            if (dupBox) dupBox.hidden = true;
            const err = f ? checkFile() : null;
            if (err) fieldError('file', err);
        };
        input?.addEventListener('change', showFile);

        if (zone) {
            ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.add('ring-2', 'ring-brand-500'); }));
            ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.remove('ring-2', 'ring-brand-500'); }));
            zone.addEventListener('drop', (e) => {
                if (e.dataTransfer?.files?.length) { input.files = e.dataTransfer.files; showFile(); }
            });
        }

        const showDuplicate = (err) => {
            dupList.innerHTML = '';
            (err.reports || []).forEach((r) => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = r.url; a.className = 'link';
                a.textContent = `${r.project} (revisi ${r.revision_no}, ${r.uploaded_at})`;
                li.appendChild(a); dupList.appendChild(li);
            });
            if (dupHash) dupHash.textContent = err.sha256 || '';
            if (dupOthers) { dupOthers.hidden = !err.others; dupOthersCount.textContent = String(err.others || 0); }
            dupBox.hidden = false;
            dupBox.scrollIntoView({ block: 'nearest' });
        };

        const send = () => {
            clearErrors();
            const pre = checkFile();
            if (pre) { fieldError('file', pre); return; }

            const xhr = new XMLHttpRequest();
            xhr.open('POST', form.action);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            bar.hidden = false; submit.disabled = true;
            barFill.style.width = '0%'; barText.textContent = 'Mengunggah 0%';
            xhr.upload.addEventListener('progress', (e) => {
                if (!e.lengthComputable) return;
                const pct = Math.round((e.loaded / e.total) * 100);
                barFill.style.width = `${pct}%`;
                barText.textContent = pct < 100 ? `Mengunggah ${pct}%` : 'Memeriksa file...';
                bar.setAttribute('aria-valuenow', String(pct));
            });
            xhr.addEventListener('load', () => {
                submit.disabled = false;
                let body = null;
                try { body = JSON.parse(xhr.responseText); } catch (_) { /* respons bukan JSON */ }
                if (xhr.status >= 200 && xhr.status < 300 && body?.data?.redirect) {
                    barText.textContent = 'Unggahan selesai. Mengalihkan...';
                    window.location.assign(body.data.redirect);
                    return;
                }
                bar.hidden = true;
                if (xhr.status === 409 && body?.error?.code === 'DUPLICATE') { showDuplicate(body.error); return; }
                if (xhr.status === 422 && body?.error?.fields) {
                    Object.entries(body.error.fields).forEach(([field, msgs]) => fieldError(field, msgs[0]));
                    return;
                }
                if (xhr.status === 419 || xhr.status === 401) { window.location.assign('/login'); return; }
                errorBox.hidden = false;
                errorBox.textContent = body?.error?.message || 'Unggahan gagal. Silakan coba lagi.';
            });
            const failed = () => {
                submit.disabled = false; bar.hidden = true;
                errorBox.hidden = false; errorBox.textContent = 'Unggahan gagal. Silakan coba lagi.';
            };
            xhr.addEventListener('error', failed);
            xhr.addEventListener('abort', failed);
            xhr.send(new FormData(form));
        };

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            if (dupField) dupField.value = '0';
            if (dupBox) dupBox.hidden = true;
            send();
        });
        dupConfirm?.addEventListener('click', () => { dupField.value = '1'; dupBox.hidden = true; send(); });
    });
}
