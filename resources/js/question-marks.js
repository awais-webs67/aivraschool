/*
 * Marks by question: works out each student's total as the teacher types, the same way the
 * server does (letters read against the key of the student's set; "attempt any N" counts the
 * N best answers), marks boxes that are over the question's marks, and moves down with Enter.
 */
const form = document.querySelector('[data-marks-sheet]');
if (form) {
    const sheet = JSON.parse(form.querySelector('[data-sheet]').textContent);
    const fmt = (n) => String(Math.round(n * 100) / 100);

    const readLetters = (text, count) => {
        const t = text.trim().toLowerCase();
        if (!t) return null;
        const tokens = /\d{2}|\s|,/.test(t) ? t.split(/[\s,]+/).filter(Boolean) : [...t.replace(/[\s,]/g, '')];
        if (tokens.length > count) return { error: `${tokens.length} answers for ${count} questions` };
        const picks = [];
        for (const k of tokens) {
            if (['-', '0', '.', '_', 'x'].includes(k)) picks.push(null);
            else if (/^[a-h]$/.test(k)) picks.push(k.charCodeAt(0) - 97);
            else if (/^[1-8]$/.test(k)) picks.push(Number(k) - 1);
            else return { error: `"${k}" is not an option letter` };
        }
        return { picks };
    };

    const rowTotal = (row) => {
        if (row.querySelector('[data-absent]')?.checked) return { text: 'Absent' };
        const set = row.querySelector('[data-set]')?.value || 'A';
        const got = {};
        let problem = null;
        for (const s of sheet.sections) {
            if (s.letters) {
                const input = row.querySelector(`[data-letters="${s.id}"]`);
                const key = sheet.keys[set]?.[s.id] ?? [];
                const read = readLetters(input.value, key.length);
                input.classList.toggle('input-error', Boolean(read?.error));
                if (read?.error) { problem = read.error; continue; }
                if (!read) continue;
                key.forEach((k, i) => {
                    const pos = read.picks[i] ?? null;
                    if (pos !== null && k.map[pos] === undefined) { problem = `no option ${String.fromCharCode(97 + pos)} in question ${i + 1}`; input.classList.add('input-error'); }
                    got[k.id] = pos !== null && k.map[pos] === k.right ? k.marks : 0;
                });
            } else {
                for (const id of s.questions) {
                    const input = row.querySelector(`[data-q="${id}"]`);
                    if (!input || input.value === '') continue;
                    const v = Number(input.value);
                    const bad = Number.isNaN(v) || v < 0 || v > Number(input.dataset.max);
                    input.classList.toggle('input-error', bad);
                    if (bad) problem = `Q out of ${input.dataset.max}`;
                    else got[id] = v;
                }
            }
        }
        if (!Object.keys(got).length) return { text: problem ? '!' : '—', problem };
        let total = 0;
        for (const s of sheet.sections) {
            const marks = s.questions.filter((id) => id in got).map((id) => got[id]).sort((a, b) => b - a);
            total += (s.attempt ? marks.slice(0, s.attempt) : marks).reduce((a, b) => a + b, 0);
        }
        if (total > sheet.max) problem = `more than ${sheet.max}`;
        return { text: fmt(total), problem, total };
    };

    const rows = [...form.querySelectorAll('[data-student]')];
    const refresh = (row) => {
        const r = rowTotal(row);
        const cell = row.querySelector('[data-total]');
        cell.textContent = r.text;
        cell.classList.toggle('text-danger', Boolean(r.problem));
        cell.title = r.problem ?? '';
        row.querySelectorAll('[data-cell]').forEach((c) => { c.readOnly = Boolean(row.querySelector('[data-absent]')?.checked); });
    };
    const summary = () => {
        const done = rows.filter((r) => /\d|Absent/.test(r.querySelector('[data-total]').textContent)).length;
        const bad = rows.filter((r) => r.querySelector('[data-total]').classList.contains('text-danger')).length;
        const el = form.querySelector('[data-sheet-summary]');
        if (el) el.textContent = `${done} of ${rows.length} students entered${bad ? `, ${bad} to check` : ''}.`;
    };
    rows.forEach((row) => {
        row.addEventListener('input', () => { refresh(row); summary(); });
        row.addEventListener('change', () => { refresh(row); summary(); });
        refresh(row);
    });
    summary();

    // Enter moves to the same box of the next student instead of submitting.
    form.addEventListener('keydown', (e) => {
        const cell = e.target.closest('[data-cell]');
        if (!cell || e.key !== 'Enter') return;
        e.preventDefault();
        const row = cell.closest('[data-student]');
        const index = [...row.querySelectorAll('[data-cell]')].indexOf(cell);
        const next = rows[rows.indexOf(row) + (e.shiftKey ? -1 : 1)];
        next?.querySelectorAll('[data-cell]')[index]?.focus();
        next?.querySelectorAll('[data-cell]')[index]?.select?.();
    });
}
