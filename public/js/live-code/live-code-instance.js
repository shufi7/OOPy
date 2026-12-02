import { loadMonaco } from './monaco-loader.js';
import { runtimeManager } from './runtime-manager.js';

export function createLiveCode(root, config) {
    const byId = (role) => root.querySelector(`[data-role="${role}"]`);
    const starterFiles = Object.freeze({ ...config.files });
    const fileNames = Object.keys(starterFiles);
    const models = new Map();
    const viewStates = new Map();
    const output = byId('code-output');
    const runButton = byId('run-code');
    const checkButton = byId('check-code');
    const resetButton = byId('reset-code');
    const stopButton = byId('stop-code');
    const executionStatus = byId('execution-status');
    const fileGuidance = byId('file-guidance');
    const fileGuidanceByExercise = config.id === 'bab4-pewarisan-ekosistem' ? {
        'ekosistem.py': 'Class induk Ekosistem sudah disediakan. Pelajari atribut nama dan lokasi yang diwariskan.',
        'sungai.py': 'Lengkapi subclass Sungai, panggil super().__init__(), simpan panjang_km, lalu override info().',
        'rawa.py': 'Lengkapi subclass Rawa, panggil super().__init__(), simpan luas_ha, lalu override info().',
        'main.py': 'Buat object Sungai dan Rawa, kemudian tampilkan hasil method info() dari keduanya.',
    } : {};
    let editor;
    let activeFile = config.entry_file;
    let running = false;
    let submitting = false;
    let completed = Boolean(config.completed);
    const staticSubmission = config.persistence_enabled && config.authenticated && config.static_grading;
    const tabStrip = root.querySelector('.oopy-file-tabs');

    function revealActiveTab() {
        const tab = tabStrip.querySelector('[aria-selected="true"]');
        if (!tab) return;
        const bounds = tabStrip.getBoundingClientRect();
        const active = tab.getBoundingClientRect();
        if (active.left < bounds.left) tabStrip.scrollLeft += active.left - bounds.left;
        else if (active.right > bounds.right) tabStrip.scrollLeft += active.right - bounds.right;
    }
    const tabObserver = new ResizeObserver(revealActiveTab);
    tabObserver.observe(tabStrip);

    function updateButtons() {
        const busy = running || submitting;
        runButton.disabled = !editor || runtimeManager.state !== 'ready' || busy;
        checkButton.disabled = !editor || busy || (!staticSubmission && (runtimeManager.state !== 'ready' || !config.checker.trim()));
        checkButton.setAttribute('aria-busy', String(busy));
        checkButton.lastChild.textContent = submitting ? ' Verifikasi server...' : ' Submit';
        resetButton.disabled = !editor || busy;
        runButton.hidden = running;
        stopButton.hidden = !running;
        byId('clear-output').disabled = busy;
        editor?.updateOptions({ readOnly: busy });
    }

    function setStatus(state, message) {
        byId('python-status').dataset.state = state;
        byId('python-status-text').textContent = message;
    }

    function executionFailureStatus(message) {
        const details = String(message || '');
        if (/\bSyntaxError\b/.test(details)) {
            return 'Syntax error pada kode atau pemeriksaan Python. Periksa detail pesan dan baris di area Output.';
        }
        if (/Traceback \(most recent call last\)/.test(details)) {
            return 'Python mengalami error saat menjalankan program atau pemeriksaan. Periksa detail pesan dan baris di area Output.';
        }
        return 'Proses Python gagal. Periksa pesan di area Output lalu coba lagi.';
    }

    function appendOutput(text, kind = '') {
        const span = document.createElement('span');
        span.className = kind ? `oopy-output-${kind}` : '';
        span.textContent = text;
        output.append(span);
        output.scrollTop = output.scrollHeight;
    }

    function setProgress(score) {
        byId('practice-percentage').textContent = `${score}%`;
        byId('practice-progress').setAttribute('aria-valuenow', String(score));
        byId('practice-progress-fill').style.width = `${score}%`;
    }

    function clearResults() {
        byId('check-results').hidden = true;
        byId('check-list').replaceChildren();
        byId('check-score').textContent = '';
        byId('check-summary').textContent = '';
        setProgress(config.persistence_enabled && completed ? 100 : 0);
    }

    function selectFile(name, focusEditor = false) {
        if (!fileNames.includes(name)) return;
        if (editor && models.has(name)) {
            viewStates.set(activeFile, editor.saveViewState());
            editor.setModel(models.get(name));
            if (viewStates.has(name)) editor.restoreViewState(viewStates.get(name));
            if (focusEditor) editor.focus();
        }
        activeFile = name;
        root.querySelectorAll('[data-file]').forEach((button) => {
            const active = button.dataset.file === name;
            button.classList.toggle('is-active', active);
            if (button.getAttribute('role') === 'tab') {
                button.setAttribute('aria-selected', String(active));
                button.tabIndex = active ? 0 : -1;
            } else button.setAttribute('aria-pressed', String(active));
        });
        byId('editor-panel').setAttribute('aria-labelledby', `${config.id}-tab-${fileNames.indexOf(name)}`);
        byId('active-file-path').textContent = `workspace / ${name}`;
        if (fileGuidance) fileGuidance.textContent = fileGuidanceByExercise[name] || `File aktif: ${name}.`;
        revealActiveTab();
    }

    function showRuntimeState() {
        const state = runtimeManager.state;
        byId('retry-runtime').hidden = state !== 'error';
        if (!running && !submitting) setStatus(state, state === 'ready'
            ? 'Python + Pyodide Ready'
            : state === 'error' ? 'Python gagal dimuat. Periksa koneksi, lalu Coba lagi.' : 'Menyiapkan Python...');
        updateButtons();
    }

    function execute(type) {
        const submitStatic = type === 'check' && staticSubmission;
        if (!editor || running || submitting || (!submitStatic && runtimeManager.state !== 'ready')) return;
        if (type === 'check' && !submitStatic && !config.checker.trim()) return;
        const files = Object.fromEntries([...models].map(([name, model]) => [name, model.getValue()]));
        const emptyFiles = Object.keys(files).filter(name => !files[name].trim());
        if (config.require_code && fileNames.length > 1 && emptyFiles.length) {
            clearResults();
            output.replaceChildren();
            appendOutput(`File belum lengkap: ${emptyFiles.join(', ')}. Tulis kode pada setiap file sebelum Run Code atau Submit.\n`, 'muted');
            if (!submitStatic) setStatus('ready', 'Lengkapi seluruh file proyek.');
            if (executionStatus) executionStatus.textContent = `File belum lengkap: ${emptyFiles.join(', ')}.`;
            selectFile(emptyFiles[0]);
            editor.focus();
            return;
        }
        if (config.require_code && Object.values(files).every(source => !source.trim())) {
            clearResults();
            output.replaceChildren();
            appendOutput('Editor masih kosong. Tulis kode Python di main.py sebelum Run Code atau Submit.\n', 'muted');
            if (!submitStatic) setStatus('ready', 'Belum ada kode. Tulis program Python terlebih dahulu.');
            if (executionStatus) executionStatus.textContent = 'Editor masih kosong. Tulis kode Python terlebih dahulu.';
            editor.focus();
            return;
        }
        if (submitStatic) {
            clearResults();
            output.replaceChildren();
            if (executionStatus) executionStatus.textContent = '';
            submitOfficial(files);
            return;
        }
        running = true;
        if (executionStatus) executionStatus.textContent = type === 'check' ? 'Memeriksa jawaban latihan.' : `Menjalankan ${config.entry_file}.`;
        clearResults();
        output.replaceChildren();
        appendOutput(type === 'check' ? `[Memeriksa ${fileNames.length} file ...]\n` : `[Menjalankan ${config.entry_file} ...]\n`, 'muted');
        updateButtons();
        runtimeManager.submit(config.id, {
            type,
            files,
            entryFile: config.entry_file,
            checker: config.checker,
        }, (data) => {
            if (data.type === 'queued') setStatus('busy', 'Menunggu antrean Python...');
            else if (data.type === 'started') setStatus('busy', type === 'check' ? 'Memeriksa jawaban...' : 'Menjalankan program...');
            else if (data.type === 'output') data.chunks.forEach((chunk) => appendOutput(chunk.text, chunk.stream === 'stderr' ? 'error' : ''));
            else if (data.type === 'results') renderResults(data.results);
            else if (['done', 'error', 'cancelled'].includes(data.type)) {
                appendOutput(data.type === 'done' ? '\n✓ Selesai.\n' : `\n${data.message}\n`, data.type === 'done' ? 'success' : 'error');
                if (executionStatus) executionStatus.textContent = data.type === 'done'
                    ? (type === 'check'
                        ? 'Pemeriksaan lokal selesai. Lihat hasil pemeriksaan.'
                        : 'Program selesai. Output tersedia di area Output.')
                    : data.type === 'cancelled'
                        ? 'Eksekusi dihentikan. Kode tetap tersimpan di editor.'
                        : executionFailureStatus(data.message);
                running = false;
                if (type === 'check' && data.type !== 'cancelled' && config.persistence_enabled && config.authenticated) {
                    submitOfficial(files);
                } else showRuntimeState();
            }
        });
    }

    function renderResults(results, official = false) {
        const passed = results.filter((result) => result.passed).length;
        const rubric = config.persistence_enabled && results.every(result => typeof result.required === 'boolean' && Number.isInteger(result.weight));
        const score = rubric ? results.reduce((total, result) => total + (result.passed ? result.weight : 0), 0)
            : (results.length ? Math.round(passed / results.length * 100) : 0);
        const core = results.filter(result => result.required);
        const corePassed = core.filter(result => result.passed).length;
        byId('check-score').textContent = `${config.persistence_enabled && !official ? 'Skor lokal' : 'Skor'}: ${score}`;
        byId('check-summary').textContent = `${passed} dari ${results.length} pemeriksaan berhasil. ${score === 100
            ? 'Semua pemeriksaan latihan berhasil.'
            : 'Ikuti petunjuk di bawah, perbaiki kode, lalu submit kembali.'}`;
        const list = byId('check-list');
        list.replaceChildren();
        results.forEach((result) => {
            const item = document.createElement('li');
            if (!result.passed) item.classList.add(rubric && !result.required ? 'is-advice' : 'is-failed');
            const icon = document.createElement('i');
            icon.className = result.passed ? 'bi bi-check-circle-fill' : (rubric && !result.required ? 'bi bi-info-circle' : 'bi bi-x-circle-fill');
            icon.setAttribute('aria-hidden', 'true');
            const description = document.createElement('div');
            description.textContent = rubric
                ? `${result.required ? 'Inti (wajib)' : 'Tambahan'} · ${result.label}${result.weight ? ` · ${result.passed ? result.weight : 0}/${result.weight} poin` : ''}`
                : result.label;
            if (!result.passed && result.feedback) {
                const hint = document.createElement('small');
                hint.textContent = result.feedback;
                description.append(hint);
            }
            item.append(icon, description);
            list.append(item);
        });
        byId('check-results').hidden = false;
        if (config.persistence_enabled && !official) {
            byId('check-summary').textContent = `${rubric
                ? `${corePassed} dari ${core.length} konsep inti berhasil. Pemeriksaan tambahan tidak menentukan kelulusan.`
                : `${passed} dari ${results.length} pemeriksaan lokal berhasil.`} ${config.authenticated
                    ? 'Menunggu verifikasi resmi server; progres belum disimpan.'
                    : 'Masuk untuk menyimpan hasil latihan. Hasil lokal ini belum merupakan nilai resmi.'}`;
        }
        setProgress(config.persistence_enabled ? (completed ? 100 : 0) : score);
        byId('check-results').scrollIntoView({ behavior: 'auto', block: 'nearest' });
    }

    async function submitOfficial(files) {
        submitting = true;
        updateButtons();
        setStatus('busy', 'Memverifikasi jawaban di server...');
        byId('check-results').hidden = false;
        byId('check-summary').textContent = 'Menunggu verifikasi resmi server; progres belum disimpan.';
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(config.submit_url, {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ files }),
            });
            const messages = {
                401: 'Sesi masuk berakhir. Masuk kembali untuk menyimpan hasil latihan.',
                419: 'Sesi keamanan berakhir. Salin kode kamu, lalu muat ulang halaman sebelum Submit.',
                422: `Kode tidak dapat dikirim. Lengkapi ${fileNames.join(', ')}. Total proyek maksimal 30.000 karakter dan 60.000 byte UTF-8.`,
                429: 'Terlalu banyak Submit. Tunggu satu menit dan coba lagi.',
            };
            const report = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(messages[response.status] || report.message || 'Server gagal memverifikasi jawaban. Coba lagi; penyimpanan belum terkonfirmasi.');
            if (!['passed', 'failed', 'error'].includes(report.status) || !Array.isArray(report.checks) || typeof report.completed !== 'boolean') {
                throw new Error('Respons server tidak valid. Penyimpanan belum terkonfirmasi.');
            }
            completed = completed || report.completed;
            renderResults(report.checks, true);
            byId('check-score').textContent = `Skor resmi: ${report.score}`;
            byId('check-summary').textContent = report.message;
            document.querySelectorAll('[data-coding-completion]').forEach((status) => {
                status.textContent = completed ? '✓ Selesai' : 'Belum Lulus';
                status.classList.toggle('is-completed', completed);
            });
        } catch (error) {
            byId('check-summary').textContent = error.name === 'AbortError'
                ? 'Waktu tunggu verifikasi habis. Penyimpanan belum terkonfirmasi; muat ulang untuk memeriksa progres atau coba Submit lagi.'
                : (error.message || 'Koneksi terputus. Penyimpanan belum terkonfirmasi. Coba lagi.');
        } finally {
            clearTimeout(timer);
            submitting = false;
            showRuntimeState();
        }
    }

    async function startEditor() {
        try {
            const monaco = await loadMonaco();
            fileNames.forEach((name) => {
                const model = monaco.editor.createModel(
                    starterFiles[name],
                    'python',
                    monaco.Uri.parse(`file:///workspaces/${config.id}/${name}`)
                );
                models.set(name, model);
                model.onDidChangeContent(() => {
                    const dirty = model.getValue() !== starterFiles[name];
                    root.querySelectorAll('[data-file]').forEach((button) => {
                        if (button.dataset.file === name) button.querySelector('.oopy-file-dirty').hidden = !dirty;
                    });
                    clearResults();
                });
            });
            editor = monaco.editor.create(byId('monaco-editor'), {
                model: models.get(activeFile),
                theme: 'oopy-night',
                automaticLayout: true,
                minimap: { enabled: false },
                fontSize: 15,
                lineHeight: 24,
                fontFamily: "Consolas, 'Courier New', monospace",
                padding: { top: 16, bottom: 16 },
                lineNumbers: 'on',
                lineNumbersMinChars: 3,
                glyphMargin: false,
                folding: false,
                scrollBeyondLastLine: false,
                wordWrap: 'on',
                tabSize: 4,
                insertSpaces: true,
                autoIndent: 'full',
                matchBrackets: 'always',
                renderLineHighlight: 'none',
                overviewRulerLanes: 0,
                hideCursorInOverviewRuler: true,
                contextmenu: true,
                bracketPairColorization: { enabled: false },
                // Monaco 0.52 can reject pending word-highlight requests on a
                // model switch. Syntax tokens remain enabled; skip this optional overlay.
                occurrencesHighlight: fileNames.length > 1 ? 'off' : 'singleFile',
                guides: { indentation: false },
                scrollbar: { verticalScrollbarSize: 6, horizontalScrollbarSize: 6 },
                ariaLabel: `${config.title}. Tekan Ctrl+Enter untuk menjalankan ${config.entry_file}.`,
            });
            editor.addAction({
                id: `oopy-run-${config.id}`,
                label: 'Run Code',
                keybindings: [monaco.KeyMod.CtrlCmd | monaco.KeyCode.Enter],
                precondition: 'editorTextFocus',
                run: () => execute('run'),
            });
            byId('editor-loading').hidden = true;
            revealActiveTab();
            updateButtons();
        } catch (error) {
            byId('editor-loading').textContent = error.message || 'Editor gagal dimuat. Periksa koneksi lalu muat ulang halaman.';
        }
    }

    root.querySelectorAll('[data-file]').forEach((button) => {
        button.addEventListener('click', () => selectFile(button.dataset.file));
        if (button.getAttribute('role') !== 'tab') return;
        button.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const index = fileNames.indexOf(button.dataset.file);
            const next = event.key === 'Home'
                ? 0
                : event.key === 'End'
                    ? fileNames.length - 1
                    : (index + (event.key === 'ArrowRight' ? 1 : -1) + fileNames.length) % fileNames.length;
            selectFile(fileNames[next]);
            byId(`tab-${next}`).focus();
        });
    });

    runButton.addEventListener('click', () => execute('run'));
    checkButton.addEventListener('click', () => execute('check'));
    stopButton.addEventListener('click', () => runtimeManager.cancel(config.id));
    byId('retry-runtime').addEventListener('click', () => runtimeManager.start());
    byId('clear-output').addEventListener('click', () => {
        output.replaceChildren();
        if (executionStatus) executionStatus.textContent = 'Output dibersihkan.';
    });
    resetButton.addEventListener('click', () => {
        const changed = [...models].some(([name, model]) => model.getValue() !== starterFiles[name]);
        const resetMessage = config.require_code
            ? 'Kosongkan seluruh kode? Perubahan kode kamu yang belum disimpan akan dihapus.'
            : 'Kembalikan semua file ke kode awal? Perubahan kode kamu akan dihapus.';
        if (changed && !window.confirm(resetMessage)) return;
        // Switch first so resetting the active model does not immediately cancel
        // the language work it just scheduled.
        selectFile(config.entry_file);
        models.forEach((model, name) => model.setValue(starterFiles[name]));
        viewStates.clear();
        editor.setPosition({ lineNumber: 1, column: 1 });
        editor.revealLine(1);
        output.replaceChildren();
        clearResults();
        if (executionStatus) executionStatus.textContent = 'Kode dikembalikan ke kondisi awal.';
    });

    const unsubscribe = runtimeManager.subscribe(showRuntimeState);
    setProgress(config.persistence_enabled && completed ? 100 : 0);
    startEditor();
    return {
        isDirty: () => [...models].some(([name, model]) => model.getValue() !== starterFiles[name]),
        unsubscribe: () => {
            unsubscribe();
            tabObserver.disconnect();
        },
    };
}
