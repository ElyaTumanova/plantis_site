(function () {
    const c = window.plntOpeningImport;
    const b = document.getElementById('plnt-oi-write');
    const p = document.getElementById('plnt-oi-progress');

    if (!c || !b || !p) return;

    b.addEventListener('click', async function () {
        if (!confirm('Записать начальные остатки? Существующие начальные остатки будут заменены, остальные движения сохранятся.')) return;
        b.disabled = true;
        let offset = 0, ok = 0, fail = 0;
        try {
            while (offset < Number(c.total)) {
                const body = new URLSearchParams({
                    plnt_action: 'write',
                    _wpnonce: c.nonce,
                    token: c.token,
                    offset: String(offset)
                });
                const res = await fetch(c.url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body
                });
                const j = await res.json();
                if (!j.success) throw Error(j.data?.message || 'Ошибка записи');
                for (const r of j.data.rows) {
                    document.getElementById('plnt-oi-' + r.index).textContent = r.message;
                    r.ok ? ok++ : fail++;
                }
                offset = j.data.next;
                p.textContent = 'Обработано ' + offset + ' / ' + c.total + '; записано: ' + ok + '; ошибок: ' + fail;
                if (j.data.done) break;
            }
            p.textContent += '. Завершено.';
        } catch (e) {
            p.textContent += '. Остановлено: ' + e.message + '. Сформируйте новый отчёт; существующие начальные остатки будут обновлены.';
        }
    });
})();
