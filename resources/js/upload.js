// UploadDropzone (DESIGN 20): progres unggah (FR-UPL-01), peringatan duplikat (FR-UPL-04), error jaringan (ERR-01).
export function initUpload() {
    document.querySelectorAll('form[data-upload]').forEach((form) => {
        const input = form.querySelector('input[type="file"]');
        const zone = form.querySelector('[data-dropzone]');
        const nameEl = form.querySelector('[data-file-name]');
        const bar = form.querySelector('[data-progress]');
        const barFill = form.querySelector('[data-progress-fill]');
        const barText = form.querySelector('[data-progress-text]');
        const errorBox = form.querySelector('[data-upload-error]');
        const dupBox = form.querySelector('[data-duplicate]');
        const dupList = form.querySelector('[data-duplicate-list]');
        const dupConfirm = form.querySelector('[data-duplicate-confirm]');
        const dupField = form.querySelector('input[name="confirm_duplicate"]');
        const submit = form.querySelector('[type="submit"]');

        const showFile = () => {
            const f = input.files?.[0];
            nameEl.textContent = f ? `${f.name} (${(f.size / 1048576).toFixed(2)} MB)` : 'Belum ada file dipilih';
        };
        input?.addEventListener('change', showFile);

        if (zone) {
            ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.add('ring-2', 'ring-indigo-500'); }));
            ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.remove('ring-2', 'ring-indigo-500'); }));
            zone.addEventListener('drop', (e) => {
                if (e.dataTransfer?.files?.length) { input.files = e.dataTransfer.files; showFile(); }
            });
        }

        const clearErrors = () => {
            errorBox.hidden = true; errorBox.textContent = '';
            form.querySelectorAll('[data-field-error]').forEach((el) => { el.textContent = ''; });
        };

        const send = () => {
            clearErrors();
            const data = new FormData(form);
            const xhr = new XMLHttpRequest();
            xhr.open('POST', form.action);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            bar.hidden = false; submit.disabled = true;
            xhr.upload.addEventListener('progress', (e) => {
                if (!e.lengthComputable) return;
                const pct = Math.round((e.loaded / e.total) * 100);
                barFill.style.width = `${pct}%`; barText.textContent = `Mengunggah ${pct}%`;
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
                if (xhr.status === 409 && body?.error?.code === 'DUPLICATE') {
                    dupList.innerHTML = '';
                    (body.error.reports || []).forEach((r) => {
                        const li = document.createElement('li');
                        const a = document.createElement('a');
                        a.href = r.url; a.textContent = `${r.project} (revisi ${r.revision_no}, ${r.uploaded_at})`;
                        a.className = 'link';
                        li.appendChild(a); dupList.appendChild(li);
                        if (!r.url) { li.textContent = `${r.project} (revisi ${r.revision_no})`; }
                    });
                    dupBox.hidden = false;
                    return;
                }
                if (xhr.status === 422 && body?.errors) {
                    Object.entries(body.errors).forEach(([field, msgs]) => {
                        const el = form.querySelector(`[data-field-error="${field}"]`);
                        if (el) el.textContent = msgs[0];
                        else { errorBox.hidden = false; errorBox.textContent = msgs[0]; }
                    });
                    return;
                }
                if (xhr.status === 419) { window.location.assign('/login'); return; }
                errorBox.hidden = false;
                errorBox.textContent = body?.error?.message || body?.message || 'Unggahan gagal. Silakan coba lagi.';
            });
            xhr.addEventListener('error', () => {
                submit.disabled = false; bar.hidden = true;
                errorBox.hidden = false; errorBox.textContent = 'Unggahan gagal. Silakan coba lagi.';
            });
            xhr.send(data);
        };

        form.addEventListener('submit', (e) => { e.preventDefault(); if (dupField) dupField.value = '0'; dupBox && (dupBox.hidden = true); send(); });
        dupConfirm?.addEventListener('click', () => { dupField.value = '1'; dupBox.hidden = true; send(); });
    });
}
