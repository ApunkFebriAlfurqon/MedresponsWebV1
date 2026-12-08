<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Program</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #172554; background: #f4f7fb; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        main { width: min(1100px, calc(100% - 32px)); margin: 48px auto; }
        h1 { margin: 0 0 8px; font-size: clamp(2rem, 4vw, 3rem); }
        .intro { margin: 0 0 28px; color: #52627a; }
        .programs { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; }
        .program { overflow: hidden; border: 1px solid #dbe4f0; border-radius: 16px; background: #fff; box-shadow: 0 8px 24px #1725540d; }
        .program img { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; background: #e8eef7; }
        .program-body { padding: 18px; }
        h2 { margin: 0 0 8px; font-size: 1.15rem; }
        .description { margin: 0; color: #52627a; line-height: 1.6; white-space: pre-line; }
        .empty { padding: 28px; border: 1px dashed #b8c6d9; border-radius: 14px; color: #52627a; background: #fff; }
        .panel { margin: 24px 0; padding: 22px; border: 1px solid #dbe4f0; border-radius: 16px; background: #fff; box-shadow: 0 8px 24px #1725540d; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        label { display: grid; gap: 6px; color: #334155; font-size: .9rem; font-weight: 600; }
        input, textarea, button { font: inherit; }
        input, textarea { width: 100%; padding: 11px 12px; border: 1px solid #cbd5e1; border-radius: 9px; color: #172554; background: #fff; }
        textarea { min-height: 96px; resize: vertical; }
        button { padding: 10px 15px; border: 0; border-radius: 9px; color: #fff; background: #1d4ed8; font-weight: 700; cursor: pointer; }
        button.secondary { color: #1e3a8a; background: #e8eef7; }
        button.danger { background: #b91c1c; }
        button:disabled { cursor: wait; opacity: .6; }
        .actions { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 14px; }
        .program-body .actions { margin-top: 16px; }
        .status { min-height: 1.5em; margin: 12px 0 0; color: #52627a; }
        .status.error { color: #b91c1c; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
<main>
    <h1>Program</h1>
    <p class="intro">Informasi program yang tersedia.</p>

    <section class="panel" aria-labelledby="auth-title">
        <h2 id="auth-title">Akses API</h2>
        <form id="login-form" class="form-grid">
            <label>Email
                <input type="email" name="email" autocomplete="username" required>
            </label>
            <label>Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <div class="actions" style="align-items:end">
                <button type="submit">Login</button>
                <button id="logout-button" class="secondary" type="button" hidden>Logout</button>
            </div>
        </form>
        <p id="api-status" class="status" role="status" aria-live="polite">Login untuk memuat data program dari API.</p>
    </section>

    <section id="program-editor" class="panel" aria-labelledby="editor-title" hidden>
        <h2 id="editor-title">Tambah program</h2>
        <form id="program-form">
            <input type="hidden" name="id">
            <div class="form-grid">
                <label>Nama program
                    <input type="text" name="nama" maxlength="100" required>
                </label>
                <label>Gambar (opsional)
                    <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp">
                </label>
            </div>
            <label style="margin-top:14px">Deskripsi
                <textarea name="deskripsi" required></textarea>
            </label>
            <div class="actions">
                <button id="save-program" type="submit">Simpan program</button>
                <button id="cancel-edit" class="secondary" type="button" hidden>Batal</button>
            </div>
        </form>
    </section>

    <section id="program-list" class="programs" aria-label="Daftar program">
        <p class="empty">Daftar program akan dimuat setelah login.</p>
    </section>
</main>
<script>
(() => {
    const apiUrl = @json(url('/api'));
    const tokenKey = 'medrespons-api-token';
    const loginForm = document.getElementById('login-form');
    const logoutButton = document.getElementById('logout-button');
    const editor = document.getElementById('program-editor');
    const programForm = document.getElementById('program-form');
    const list = document.getElementById('program-list');
    const status = document.getElementById('api-status');
    const saveButton = document.getElementById('save-program');
    const cancelButton = document.getElementById('cancel-edit');

    function setStatus(message, isError = false) {
        status.textContent = message;
        status.classList.toggle('error', isError);
    }

    function setAuthenticated(isAuthenticated) {
        editor.hidden = !isAuthenticated;
        logoutButton.hidden = !isAuthenticated;
        loginForm.querySelectorAll('input, button[type="submit"]').forEach(input => {
            input.disabled = isAuthenticated;
        });
    }

    async function apiRequest(path, options = {}) {
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        const token = sessionStorage.getItem(tokenKey);
        if (token) headers.set('Authorization', `Bearer ${token}`);
        if (options.body && !(options.body instanceof FormData)) {
            headers.set('Content-Type', 'application/json');
        }

        const response = await fetch(`${apiUrl}${path}`, { ...options, headers });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (response.status === 401) signOut(false);
            const validationMessage = data.errors
                ? Object.values(data.errors).flat().join(' ')
                : data.message;
            throw new Error(validationMessage || 'Permintaan API gagal.');
        }
        return data;
    }

    function renderPrograms(programs) {
        list.replaceChildren();
        if (!programs.length) {
            const empty = document.createElement('p');
            empty.className = 'empty';
            empty.textContent = 'Belum ada program yang tersedia.';
            list.append(empty);
            return;
        }

        programs.forEach(program => {
            const card = document.createElement('article');
            card.className = 'program';
            if (program.image_url) {
                const image = document.createElement('img');
                image.src = program.image_url;
                image.alt = program.nama;
                card.append(image);
            }

            const body = document.createElement('div');
            body.className = 'program-body';
            const title = document.createElement('h2');
            title.textContent = program.nama;
            const description = document.createElement('p');
            description.className = 'description';
            description.textContent = program.deskripsi || '';
            const actions = document.createElement('div');
            actions.className = 'actions';
            const edit = document.createElement('button');
            edit.className = 'secondary';
            edit.dataset.action = 'edit';
            edit.dataset.id = program.id;
            edit.textContent = 'Edit';
            const remove = document.createElement('button');
            remove.className = 'danger';
            remove.dataset.action = 'delete';
            remove.dataset.id = program.id;
            remove.textContent = 'Hapus';
            actions.append(edit, remove);
            body.append(title, description, actions);
            card.append(body);
            list.append(card);
        });
    }

    async function loadPrograms() {
        const result = await apiRequest('/programs', { method: 'GET' });
        const programs = Array.isArray(result.data) ? result.data : [];
        renderPrograms(programs);
        setStatus(`GET /api/programs berhasil: ${programs.length} program ditampilkan.`);
    }

    function resetEditor() {
        programForm.reset();
        programForm.elements.id.value = '';
        document.getElementById('editor-title').textContent = 'Tambah program';
        saveButton.textContent = 'Simpan program';
        cancelButton.hidden = true;
    }

    function signOut(showMessage = true) {
        const token = sessionStorage.getItem(tokenKey);
        if (token) {
            fetch(`${apiUrl}/logout`, {
                method: 'POST',
                headers: { Accept: 'application/json', Authorization: `Bearer ${token}` }
            }).catch(() => {});
        }
        sessionStorage.removeItem(tokenKey);
        setAuthenticated(false);
        resetEditor();
        renderPrograms([]);
        if (showMessage) setStatus('Anda sudah logout.');
    }

    loginForm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = loginForm.querySelector('[type="submit"]');
        button.disabled = true;
        setStatus('Memeriksa akun…');
        try {
            const credentials = Object.fromEntries(new FormData(loginForm));
            const result = await apiRequest('/login', {
                method: 'POST',
                body: JSON.stringify(credentials),
            });
            sessionStorage.setItem(tokenKey, result.access_token);
            setAuthenticated(true);
            await loadPrograms();
        } catch (error) {
            setStatus(error.message, true);
        } finally {
            button.disabled = Boolean(sessionStorage.getItem(tokenKey));
        }
    });

    logoutButton.addEventListener('click', () => signOut());

    programForm.addEventListener('submit', async event => {
        event.preventDefault();
        saveButton.disabled = true;
        try {
            const formData = new FormData(programForm);
            const id = formData.get('id');
            formData.delete('id');
            if (id) formData.append('_method', 'PATCH');
            await apiRequest(id ? `/programs/${id}` : '/programs', {
                method: 'POST',
                body: formData,
            });
            resetEditor();
            await loadPrograms();
            setStatus(id ? 'Program berhasil diperbarui.' : 'Program berhasil dibuat.');
        } catch (error) {
            setStatus(error.message, true);
        } finally {
            saveButton.disabled = false;
        }
    });

    cancelButton.addEventListener('click', resetEditor);

    list.addEventListener('click', async event => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const id = button.dataset.id;
        button.disabled = true;
        try {
            if (button.dataset.action === 'edit') {
                const result = await apiRequest(`/programs/${id}`);
                programForm.elements.id.value = result.data.id;
                programForm.elements.nama.value = result.data.nama;
                programForm.elements.deskripsi.value = result.data.deskripsi;
                document.getElementById('editor-title').textContent = 'Edit program';
                saveButton.textContent = 'Perbarui program';
                cancelButton.hidden = false;
                editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else if (confirm('Hapus program ini?')) {
                await apiRequest(`/programs/${id}`, { method: 'DELETE' });
                await loadPrograms();
                setStatus('Program berhasil dihapus.');
            }
        } catch (error) {
            setStatus(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    if (sessionStorage.getItem(tokenKey)) {
        setAuthenticated(true);
        loadPrograms().catch(error => setStatus(error.message, true));
    }
})();
</script>
</body>
</html>
