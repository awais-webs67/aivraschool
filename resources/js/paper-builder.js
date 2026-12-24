/*
 * Question paper builder (school portal, Question papers → a paper).
 *
 * The page sends the paper's sections and questions as JSON (#paper-state). This script draws them,
 * opens one question at a time in a rich editor (Tiptap: formatting, tables, pictures, equations,
 * right-to-left text) and saves every change as you type. The server cleans the HTML, checks that the
 * paper may still be changed, and answers with the paper's new state (numbers, marks, what is missing).
 */
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import Image from '@tiptap/extension-image';
import TextAlign from '@tiptap/extension-text-align';
import Placeholder from '@tiptap/extension-placeholder';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import Mathematics from '@tiptap/extension-mathematics';
import katex from 'katex';
import 'katex/contrib/mhchem';
import { icon } from './paper-icons';

const root = document.querySelector('[data-paper-builder]');
const canEdit = root.dataset.canEdit === '1';
const rtl = root.dataset.rtl === '1';
const base = root.dataset.base;
const meta = JSON.parse(document.getElementById('paper-meta').textContent);
let state = JSON.parse(document.getElementById('paper-state').textContent);
let openId = null;          // the question open in the editor
let editors = [];           // Tiptap editors of the open question
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

/* ------------------------------------------------------------------ Saving */

const statusEl = document.getElementById('save-status');
let pending = 0;
function setStatus(text, tone = 'muted') {
    if (!statusEl) return;
    statusEl.textContent = text;
    statusEl.className = `text-xs ${tone === 'danger' ? 'font-medium text-danger' : tone === 'busy' ? 'text-brand-text' : 'text-muted'}`;
}

async function api(method, url, body, { form = false } = {}) {
    pending++;
    setStatus('Saving…', 'busy');
    try {
        const res = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(form ? {} : { 'Content-Type': 'application/json' }) },
            body: form ? body : body === undefined ? undefined : JSON.stringify(body),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const message = data.message && res.status !== 500 ? data.message : 'Could not save. Check your connection and try again.';
            if (res.status === 423) lockedNotice(message);
            throw new Error(message);
        }
        if (--pending === 0) setStatus('All changes saved');
        return data;
    } catch (error) {
        pending = Math.max(0, pending - 1);
        setStatus(error.message, 'danger');
        throw error;
    }
}

function lockedNotice(message) {
    if (document.getElementById('locked-notice')) return;
    const div = document.createElement('div');
    div.id = 'locked-notice';
    div.className = 'alert alert-warning mb-4';
    div.textContent = `${message} Reload the page to see the latest version.`;
    root.before(div);
}

// Debounced save for one question's fields.
const timers = new Map();
function saveQuestionSoon(id, collect, delay = 700) {
    clearTimeout(timers.get(id));
    setStatus('Unsaved changes…', 'busy');
    timers.set(id, setTimeout(async () => {
        timers.delete(id);
        try {
            const data = await api('PUT', `${base}/questions/${id}`, collect());
            applyState(data.state, { keepEditors: true });
        } catch { /* the status line says what went wrong */ }
    }, delay));
}
window.addEventListener('beforeunload', (e) => { if (timers.size || pending) { e.preventDefault(); e.returnValue = ''; } });

/* ------------------------------------------------------------------ Maths */

function renderMath(el) {
    el.querySelectorAll('[data-type="inline-math"], [data-type="block-math"]').forEach((node) => {
        if (node.closest('.ProseMirror')) return;
        try {
            node.innerHTML = katex.renderToString(node.dataset.latex || '', { throwOnError: false, displayMode: node.dataset.type === 'block-math' });
        } catch { node.textContent = node.dataset.latex; }
    });
}

const PALETTE = [
    ['a/b', '\\frac{a}{b}'], ['x²', 'x^{2}'], ['xₙ', 'x_{n}'], ['√', '\\sqrt{x}'], ['ⁿ√', '\\sqrt[n]{x}'], ['×', '\\times'], ['÷', '\\div'], ['±', '\\pm'],
    ['≤', '\\leq'], ['≥', '\\geq'], ['≠', '\\neq'], ['≈', '\\approx'], ['∞', '\\infty'], ['π', '\\pi'], ['θ', '\\theta'], ['α', '\\alpha'], ['β', '\\beta'],
    ['°', '^{\\circ}'], ['∠', '\\angle'], ['△', '\\triangle'], ['∥', '\\parallel'], ['⊥', '\\perp'], ['AB̅', '\\overline{AB}'], ['Σ', '\\sum_{i=1}^{n}'],
    ['∫', '\\int_{a}^{b}'], ['lim', '\\lim_{x \\to 0}'], ['log', '\\log_{10}'], ['sin', '\\sin\\theta'], ['( )', '\\left( \\right)'],
    ['matrix', '\\begin{pmatrix} a & b \\\\ c & d \\end{pmatrix}'], ['H₂O', '\\ce{H2O}'], ['→', '\\rightarrow'],
];
const mathDialog = document.getElementById('math-dialog');
const mathInput = document.getElementById('math-latex');
const mathPreview = document.getElementById('math-preview');
let mathTarget = null;
const previewMath = () => { mathPreview.innerHTML = katex.renderToString(mathInput.value || '\\text{ }', { throwOnError: false, displayMode: true }); };
mathInput?.addEventListener('input', previewMath);
document.getElementById('math-palette')?.append(...PALETTE.map(([label, latex]) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-secondary btn-sm min-w-9 font-normal';
    b.textContent = label;
    b.title = latex;
    b.addEventListener('click', () => {
        const { selectionStart: s, selectionEnd: e, value } = mathInput;
        mathInput.value = value.slice(0, s) + latex + value.slice(e);
        mathInput.focus();
        mathInput.selectionStart = mathInput.selectionEnd = s + latex.length;
        previewMath();
    });
    return b;
}));
function openMath(editor, { block = false, latex = '', pos = null } = {}) {
    mathTarget = { editor, block, pos };
    mathInput.value = latex;
    document.getElementById('math-ok').textContent = pos === null ? 'Insert' : 'Update';
    previewMath();
    mathDialog.showModal();
    mathInput.focus();
}
mathDialog?.addEventListener('close', () => {
    if (mathDialog.returnValue !== 'ok' || !mathTarget) return;
    const { editor, block, pos } = mathTarget;
    const latex = mathInput.value.trim();
    const chain = editor.chain().focus();
    if (pos !== null) {
        if (!latex) chain.setNodeSelection(pos)[block ? 'deleteBlockMath' : 'deleteInlineMath']().run();
        else chain.setNodeSelection(pos)[block ? 'updateBlockMath' : 'updateInlineMath']({ latex }).run();
    } else if (latex) {
        chain[block ? 'insertBlockMath' : 'insertInlineMath']({ latex }).run();
    }
    mathTarget = null;
});

/* ------------------------------------------------------------------ Editor */

// Lets a paragraph be written right to left (Urdu) or left to right inside the other.
const Direction = Extension.create({
    name: 'direction',
    addGlobalAttributes() {
        return [{
            types: ['paragraph', 'heading', 'listItem'],
            attributes: { dir: { default: null, parseHTML: (el) => el.getAttribute('dir'), renderHTML: (a) => (a.dir ? { dir: a.dir } : {}) } },
        }];
    },
    addCommands() {
        return {
            toggleDirection: () => ({ editor, commands }) => {
                const current = editor.getAttributes('paragraph').dir || editor.getAttributes('heading').dir;
                const next = current === 'rtl' ? 'ltr' : current === 'ltr' ? null : (rtl ? 'ltr' : 'rtl');
                return commands.updateAttributes(editor.isActive('heading') ? 'heading' : 'paragraph', { dir: next });
            },
        };
    },
});

async function uploadImage(editor) {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/png,image/jpeg,image/webp,image/gif';
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        if (file.size > 4 * 1024 * 1024) { setStatus('Use a picture smaller than 4 MB.', 'danger'); return; }
        const body = new FormData();
        body.append('image', file);
        try {
            const data = await api('POST', root.dataset.imageUrl, body, { form: true });
            editor.chain().focus().setImage({ src: data.url, alt: file.name.replace(/\.[^.]+$/, '') }).run();
        } catch { /* shown in the status line */ }
    });
    input.click();
}

const TOOLS = {
    full: ['bold', 'italic', 'underline', 'sub', 'sup', '|', 'bullets', 'numbers', '|', 'left', 'center', 'right', 'rtl', '|', 'table', 'image', 'math', 'mathBlock', '|', 'undo', 'redo'],
    small: ['bold', 'italic', 'sub', 'sup', 'math', 'image'],
};
const TOOL_INFO = {
    bold: ['Bold', (e) => e.chain().focus().toggleBold().run(), (e) => e.isActive('bold')],
    italic: ['Italic', (e) => e.chain().focus().toggleItalic().run(), (e) => e.isActive('italic')],
    underline: ['Underline', (e) => e.chain().focus().toggleUnderline().run(), (e) => e.isActive('underline')],
    sub: ['Subscript (H₂O)', (e) => e.chain().focus().toggleSubscript().run(), (e) => e.isActive('subscript')],
    sup: ['Superscript (x²)', (e) => e.chain().focus().toggleSuperscript().run(), (e) => e.isActive('superscript')],
    bullets: ['Bullet list', (e) => e.chain().focus().toggleBulletList().run(), (e) => e.isActive('bulletList')],
    numbers: ['Numbered list', (e) => e.chain().focus().toggleOrderedList().run(), (e) => e.isActive('orderedList')],
    left: ['Align left', (e) => e.chain().focus().setTextAlign('left').run(), (e) => e.isActive({ textAlign: 'left' })],
    center: ['Centre', (e) => e.chain().focus().setTextAlign('center').run(), (e) => e.isActive({ textAlign: 'center' })],
    right: ['Align right', (e) => e.chain().focus().setTextAlign('right').run(), (e) => e.isActive({ textAlign: 'right' })],
    rtl: ['Right to left (Urdu) / left to right', (e) => e.chain().focus().toggleDirection().run(), (e) => (e.getAttributes('paragraph').dir || '') === 'rtl'],
    table: ['Table', (e) => (e.isActive('table') ? tableMenu(e) : e.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: false }).run()), (e) => e.isActive('table')],
    image: ['Picture or diagram', (e) => uploadImage(e), () => false],
    math: ['Equation in the line', (e) => openMath(e), () => false],
    mathBlock: ['Equation on its own line', (e) => openMath(e, { block: true }), () => false],
    undo: ['Undo', (e) => e.chain().focus().undo().run(), () => false],
    redo: ['Redo', (e) => e.chain().focus().redo().run(), () => false],
};
function tableMenu(editor) {
    const choice = window.prompt('Table: type 1 add a row, 2 add a column, 3 delete the row, 4 delete the column, 5 delete the table');
    const c = editor.chain().focus();
    ({ 1: () => c.addRowAfter(), 2: () => c.addColumnAfter(), 3: () => c.deleteRow(), 4: () => c.deleteColumn(), 5: () => c.deleteTable() })[choice?.trim()]?.().run();
}

function makeEditor(host, html, { placeholder = '', tools = 'full', onChange }) {
    const wrap = document.createElement('div');
    wrap.className = 'rich-editor';
    const bar = document.createElement('div');
    bar.className = 'rich-toolbar';
    bar.setAttribute('role', 'toolbar');
    const area = document.createElement('div');
    wrap.append(bar, area);
    host.replaceChildren(wrap);

    const editor = new Editor({
        element: area,
        content: html || '',
        extensions: [
            StarterKit.configure({ link: false, code: false, codeBlock: false, heading: { levels: [3, 4] } }),
            Subscript, Superscript, Direction,
            TextAlign.configure({ types: ['heading', 'paragraph'] }),
            TableKit.configure({ table: { resizable: false } }),
            Image.configure({ resize: { enabled: true, alwaysPreserveAspectRatio: true, directions: ['bottom-right', 'bottom-left'], minWidth: 40 } }),
            Mathematics.configure({
                katexOptions: { throwOnError: false },
                inlineOptions: { onClick: (node, pos) => openMath(editor, { latex: node.attrs.latex, pos }) },
                blockOptions: { onClick: (node, pos) => openMath(editor, { block: true, latex: node.attrs.latex, pos }) },
            }),
            Placeholder.configure({ placeholder }),
        ],
        editorProps: { attributes: { class: 'paper-prose rich-area', dir: rtl ? 'rtl' : 'auto', spellcheck: 'true' } },
        onUpdate: () => onChange?.(),
    });

    const buttons = TOOLS[tools].map((name) => {
        if (name === '|') { const s = document.createElement('span'); s.className = 'rich-sep'; bar.append(s); return null; }
        const [label, run, active] = TOOL_INFO[name];
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'rich-btn';
        b.title = label;
        b.setAttribute('aria-label', label);
        b.innerHTML = icon(name);
        b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the text selection
        b.addEventListener('click', () => run(editor));
        bar.append(b);
        return [b, active];
    }).filter(Boolean);
    const refresh = () => buttons.forEach(([b, active]) => b.classList.toggle('is-active', active(editor)));
    editor.on('selectionUpdate', refresh);
    editor.on('transaction', refresh);
    editors.push(editor);
    return editor;
}

/* ------------------------------------------------------------------ Drawing */

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const fmt = (n) => (Math.round(Number(n) * 100) / 100).toString();
const labels = rtl ? ['الف', 'ب', 'ج', 'د', 'ہ', 'و', 'ز', 'ح'] : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; };

function render() {
    editors.forEach((e) => e.destroy());
    editors = [];
    const sections = state.sections.map(renderSection);
    const addBar = canEdit ? el(`<div class="card flex flex-wrap items-center gap-2 px-5 py-4"><span class="text-sm font-medium text-ink">Add a section:</span>${Object.entries(meta.kinds).map(([k, v]) => `<button type="button" class="btn btn-secondary btn-sm" data-add-section="${k}">${icon('plus', 14)} ${esc(v)}</button>`).join('')}</div>`) : null;
    root.replaceChildren(...sections, ...(addBar ? [addBar] : []));
    if (!state.sections.length) root.prepend(el('<p class="card px-5 py-10 text-center text-sm text-muted">No sections yet. Add one below.</p>'));
    renderMath(root);
    renderSidebar();
    if (openId) openQuestion(openId);
}

function renderSection(s, index) {
    const node = el(`<section class="card" data-section="${s.id}">
        <div class="card-header gap-2">
            ${canEdit
                ? `<input class="input min-w-0 flex-1 font-semibold" value="${esc(s.title)}" data-section-field="title" aria-label="Section title" maxlength="150">`
                : `<h2 class="card-title">${esc(s.title)}</h2>`}
            <span class="text-sm text-muted tabular">${fmt(s.marks)} marks</span>
            ${canEdit ? `<span class="flex gap-1">
                <button type="button" class="btn btn-ghost btn-sm" data-section-move="up" title="Move up" ${index === 0 ? 'disabled' : ''}>${icon('up')}</button>
                <button type="button" class="btn btn-ghost btn-sm" data-section-move="down" title="Move down" ${index === state.sections.length - 1 ? 'disabled' : ''}>${icon('down')}</button>
                <button type="button" class="btn btn-ghost btn-sm text-danger" data-section-delete title="Delete section">${icon('trash')}</button></span>` : ''}
        </div>
        ${canEdit ? `<div class="grid gap-3 border-b border-line px-5 py-3 sm:grid-cols-[1fr_14rem]">
            <input class="input" value="${esc(s.instructions)}" data-section-field="instructions" placeholder="Instructions, e.g. Choose the correct answer." aria-label="Section instructions" maxlength="500">
            <label class="flex items-center gap-2 text-sm text-body">Attempt any <input type="number" min="1" max="200" class="input w-20" value="${s.attempt ?? ''}" data-section-field="attempt" aria-label="Attempt any"> <span class="text-muted">of ${s.questions.length}</span></label>
        </div>` : (s.instructions ? `<p class="border-b border-line px-5 py-3 text-sm text-muted">${esc(s.instructions)}${s.attempt ? ` Attempt any ${s.attempt}.` : ''}</p>` : '')}
        <ol class="divide-y divide-line" data-questions></ol>
        ${canEdit ? `<div class="flex flex-wrap items-center gap-2 border-t border-line px-5 py-3">
            <span class="text-sm text-muted">Add:</span>
            ${Object.entries(meta.types).map(([k, v]) => `<button type="button" class="btn btn-secondary btn-sm" data-add-question="${k}">${esc(v)}</button>`).join('')}
            <button type="button" class="btn btn-ghost btn-sm" data-from-bank>${icon('bank', 14)} From the bank</button>
        </div>` : ''}
    </section>`);
    node.querySelector('[data-questions]').append(...s.questions.map(renderQuestionSummary));
    if (!s.questions.length) node.querySelector('[data-questions]').append(el(`<li class="px-5 py-6 text-sm text-muted">No questions yet.${canEdit ? ' Add one below.' : ''}</li>`));
    return node;
}

function questionPreview(q) {
    let extra = '';
    if (q.type === 'mcq') {
        extra = `<ol class="paper-options mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-${root.dataset.mcqColumns === '1' ? '1' : '2'}">${q.options.map((o, i) => `<li class="flex gap-2 ${o.correct ? 'font-medium text-success' : ''}"><span>(${labels[i] ?? i + 1})</span><span class="paper-prose min-w-0">${o.html || '<span class="text-muted">—</span>'}</span>${o.correct ? icon('check', 16) : ''}</li>`).join('')}</ol>`;
    } else if (q.type === 'true_false') {
        extra = `<p class="mt-2 text-sm">Answer: <strong>${q.answer === 'true' ? 'True' : q.answer === 'false' ? 'False' : '—'}</strong></p>`;
    } else if (q.type === 'matching') {
        extra = `<table class="mt-2 text-sm"><tbody>${q.options.map((p) => `<tr><td class="pr-6">${esc(p.left)}</td><td class="text-muted">↔</td><td class="pl-6">${esc(p.right)}</td></tr>`).join('')}</tbody></table>`;
    } else if (q.answer) {
        extra = `<div class="mt-2 rounded-md bg-canvas px-3 py-2 text-sm"><span class="text-xs font-medium text-muted">Answer</span><div class="paper-prose">${q.answer}</div></div>`;
    }
    return `<div class="paper-prose" ${rtl ? 'dir="rtl"' : ''}>${q.body || '<p class="text-muted">Empty question</p>'}</div>${extra}`;
}

function renderQuestionSummary(q) {
    const node = el(`<li data-question="${q.id}" class="group">
        <div class="flex gap-4 px-5 py-4 ${canEdit ? 'cursor-pointer hover:bg-canvas' : ''}" data-open>
            <span class="w-9 shrink-0 text-sm font-semibold text-ink tabular">Q${q.number}</span>
            <div class="min-w-0 flex-1">${questionPreview(q)}
                <p class="mt-2 flex flex-wrap gap-2 text-xs text-muted">
                    <span class="badge badge-neutral">${esc(meta.types[q.type])}</span>
                    ${q.chapter ? `<span>${esc(q.chapter)}</span>` : ''}
                    ${q.difficulty ? `<span>${esc(meta.difficulties[q.difficulty])}</span>` : ''}
                    ${q.in_bank ? `<span class="badge badge-info">In the bank</span>` : ''}
                    ${q.problem ? `<span class="badge badge-danger">${icon('alert', 12)} ${esc(q.problem)}</span>` : ''}
                </p>
            </div>
            <span class="shrink-0 text-sm font-medium text-ink tabular">${fmt(q.marks)}</span>
        </div>
    </li>`);
    return node;
}

function findQuestion(id) {
    for (const s of state.sections) {
        const q = s.questions.find((x) => x.id === id);
        if (q) return [q, s];
    }
    return [null, null];
}

function closeQuestion() {
    editors.forEach((e) => e.destroy());
    editors = [];
    openId = null;
}

/* The open question: its editors and fields. */
function openQuestion(id) {
    const [q, section] = findQuestion(id);
    const li = root.querySelector(`[data-question="${id}"]`);
    if (!q || !li || !canEdit) { openId = null; return; }
    editors.forEach((e) => e.destroy());
    editors = [];
    openId = id;

    const box = el(`<div class="space-y-4 bg-brand-tint/30 px-5 py-5 ring-1 ring-brand/30 ring-inset">
        <div class="flex flex-wrap items-center gap-3">
            <span class="text-sm font-semibold text-ink">Q${q.number}</span>
            <select class="input w-48" data-field="type" aria-label="Kind of question">${Object.entries(meta.types).map(([k, v]) => `<option value="${k}" ${k === q.type ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select>
            <label class="flex items-center gap-2 text-sm text-body">Marks <input type="number" class="input w-20" min="0" max="100" step="0.5" value="${q.marks}" data-field="marks"></label>
            <span class="ml-auto flex gap-1">
                <button type="button" class="btn btn-ghost btn-sm" data-q-move="up" title="Move up">${icon('up')}</button>
                <button type="button" class="btn btn-ghost btn-sm" data-q-move="down" title="Move down">${icon('down')}</button>
                <button type="button" class="btn btn-ghost btn-sm" data-q-copy title="Duplicate">${icon('copy')}</button>
                <button type="button" class="btn btn-ghost btn-sm" data-q-bank title="Save to the question bank">${icon('save')}</button>
                <button type="button" class="btn btn-ghost btn-sm text-danger" data-q-delete title="Delete">${icon('trash')}</button>
            </span>
        </div>
        <div><p class="label">Question</p><div data-editor="body"></div>${q.type === 'fill' ? '<p class="hint">Show the blank with a line, e.g. The capital of Pakistan is ________.</p>' : ''}</div>
        <div data-answer-area></div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block"><span class="label">Chapter / topic</span><input class="input" list="paper-chapters" value="${esc(q.chapter)}" data-field="chapter" maxlength="100" placeholder="e.g. Chapter 3: Fractions"></label>
            <label class="block"><span class="label">Difficulty</span><select class="input" data-field="difficulty"><option value="">—</option>${Object.entries(meta.difficulties).map(([k, v]) => `<option value="${k}" ${k === q.difficulty ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></label>
        </div>
        <div class="flex justify-end"><button type="button" class="btn btn-primary btn-sm" data-close>Done</button></div>
    </div>`);
    li.replaceChildren(box);

    const save = () => saveQuestionSoon(id, () => collect(box, q.type));
    makeEditor(box.querySelector('[data-editor="body"]'), q.body, { placeholder: 'Write the question…', onChange: save });

    const area = box.querySelector('[data-answer-area]');
    if (q.type === 'mcq') {
        area.append(el(`<fieldset><legend class="label">Options <span class="font-normal text-muted">(tick the right one)</span></legend><div class="space-y-2" data-options></div>
            <button type="button" class="btn btn-ghost btn-sm mt-2" data-add-option>${icon('plus', 14)} Add option</button></fieldset>`));
        const list = area.querySelector('[data-options]');
        const addRow = (o, i) => {
            const row = el(`<div class="flex items-start gap-3" data-option>
                <label class="mt-3 flex items-center gap-1.5 text-sm"><input type="radio" name="correct-${id}" ${o.correct ? 'checked' : ''} data-correct aria-label="Right answer"> <span class="w-6 text-muted">(${labels[i] ?? i + 1})</span></label>
                <div class="min-w-0 flex-1" data-option-editor></div>
                <button type="button" class="btn btn-ghost btn-sm mt-1.5" data-remove-option title="Remove option">${icon('x')}</button></div>`);
            list.append(row);
            row.editor = makeEditor(row.querySelector('[data-option-editor]'), o.html, { placeholder: `Option ${labels[i] ?? i + 1}`, tools: 'small', onChange: save });
            row.querySelector('[data-correct]').addEventListener('change', () => saveQuestionSoon(id, () => collect(box, q.type), 0));
            row.querySelector('[data-remove-option]').addEventListener('click', () => {
                if (list.children.length <= 2) return;
                row.editor.destroy();
                editors = editors.filter((e) => e !== row.editor);
                row.remove();
                saveQuestionSoon(id, () => collect(box, q.type), 0);
            });
        };
        q.options.forEach(addRow);
        area.querySelector('[data-add-option]').addEventListener('click', () => { if (list.children.length < 8) addRow({ html: '', correct: false }, list.children.length); });
    } else if (q.type === 'true_false') {
        area.append(el(`<fieldset><legend class="label">Right answer</legend><div class="flex gap-6">
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="tf-${id}" value="true" ${q.answer === 'true' ? 'checked' : ''} data-tf> True</label>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="tf-${id}" value="false" ${q.answer === 'false' ? 'checked' : ''} data-tf> False</label></div></fieldset>`));
        area.querySelectorAll('[data-tf]').forEach((r) => r.addEventListener('change', () => saveQuestionSoon(id, () => collect(box, q.type), 0)));
    } else if (q.type === 'matching') {
        area.append(el(`<fieldset><legend class="label">Pairs <span class="font-normal text-muted">(write them matched; the paper mixes column B)</span></legend>
            <div class="space-y-2" data-pairs></div><button type="button" class="btn btn-ghost btn-sm mt-2" data-add-pair>${icon('plus', 14)} Add pair</button></fieldset>`));
        const pairs = area.querySelector('[data-pairs]');
        const addPair = (p) => {
            const row = el(`<div class="grid grid-cols-[1fr_1fr_auto] gap-2" data-pair><input class="input" value="${esc(p.left)}" placeholder="Column A" maxlength="500" data-left><input class="input" value="${esc(p.right)}" placeholder="Matching item in column B" maxlength="500" data-right><button type="button" class="btn btn-ghost btn-sm" data-remove-pair title="Remove">${icon('x')}</button></div>`);
            pairs.append(row);
            row.querySelectorAll('input').forEach((i) => i.addEventListener('input', save));
            row.querySelector('[data-remove-pair]').addEventListener('click', () => { if (pairs.children.length > 2) { row.remove(); save(); } });
        };
        q.options.forEach(addPair);
        area.querySelector('[data-add-pair]').addEventListener('click', () => { if (pairs.children.length < 12) addPair({ left: '', right: '' }); });
    } else {
        area.append(el(`<div><p class="label">${q.type === 'fill' ? 'Right answer' : 'Answer / marking points'} <span class="font-normal text-muted">(shown only in the answer key)</span></p><div data-editor="answer"></div></div>`));
        makeEditor(area.querySelector('[data-editor="answer"]'), q.answer, { placeholder: q.type === 'fill' ? 'e.g. Islamabad' : 'What a full answer must have, and how the marks are given', tools: q.type === 'fill' ? 'small' : 'full', onChange: save });
    }

    box.querySelectorAll('[data-field]').forEach((f) => f.addEventListener(f.tagName === 'SELECT' ? 'change' : 'input', () => {
        if (f.dataset.field === 'type') {
            saveQuestionSoon(id, () => ({ ...collect(box, q.type), type: f.value, options: undefined }), 0);
            q.type = f.value; // the new kind of question opens with its own answer fields after the save
            return;
        }
        save();
    }));
    box.querySelector('[data-close]').addEventListener('click', () => { flush(id); closeQuestion(); render(); });
    box.querySelector('[data-q-delete]').addEventListener('click', async () => {
        if (!confirm(`Delete Q${q.number}?`)) return;
        clearTimeout(timers.get(id)); timers.delete(id);
        applyState((await api('DELETE', `${base}/questions/${id}`)).state);
    });
    box.querySelectorAll('[data-q-move]').forEach((b) => b.addEventListener('click', async () => applyState((await api('POST', `${base}/questions/${id}/move`, { direction: b.dataset.qMove })).state)));
    box.querySelector('[data-q-copy]').addEventListener('click', async () => { flush(id); const d = await api('POST', `${base}/questions/${id}/copy`); openId = d.added; applyState(d.state); });
    box.querySelector('[data-q-bank]').addEventListener('click', async () => { flush(id); try { setStatus((await api('POST', `${base}/questions/${id}/bank`)).message); } catch { /* shown */ } });
    editors[0]?.commands.focus('end');
}

// Gathers the open question's fields for saving.
function collect(box, type) {
    const data = {};
    box.querySelectorAll('[data-field]').forEach((f) => { if (f.dataset.field !== 'type') data[f.dataset.field] = f.value === '' && f.dataset.field !== 'chapter' ? null : f.value; });
    const [body] = editors;
    data.body = body?.getHTML() ?? '';
    if (type === 'mcq') {
        data.options = [...box.querySelectorAll('[data-option]')].map((row) => ({ html: row.editor?.getHTML() ?? '', correct: row.querySelector('[data-correct]').checked }));
    } else if (type === 'matching') {
        data.options = [...box.querySelectorAll('[data-pair]')].map((row) => ({ left: row.querySelector('[data-left]').value, right: row.querySelector('[data-right]').value }));
    } else if (type === 'true_false') {
        data.answer = box.querySelector('[data-tf]:checked')?.value ?? null;
    } else {
        data.answer = editors[1]?.getHTML() ?? '';
    }
    return data;
}

function flush(id) {
    if (!timers.has(id)) return;
    clearTimeout(timers.get(id));
    timers.delete(id);
    const box = root.querySelector(`[data-question="${id}"]`);
    const [q] = findQuestion(id);
    if (box && q) api('PUT', `${base}/questions/${id}`, collect(box, q.type)).then((d) => { state = d.state; renderSidebar(); }).catch(() => {});
}

/* After a save: structural changes redraw everything; text saves only refresh numbers and checks. */
function applyState(next, { keepEditors = false } = {}) {
    const typeChanged = openId && findQuestion(openId)[0] && next.sections.some((s) => s.questions.some((x) => x.id === openId && x.type !== findQuestion(openId)[0]?.type));
    state = next;
    if (keepEditors && !typeChanged) { renderSidebar(); return; }
    render();
}

function renderSidebar() {
    document.getElementById('paper-total').textContent = fmt(state.total);
    document.getElementById('paper-sections-summary').replaceChildren(...state.sections.map((s) => el(`<li class="flex justify-between gap-3 px-5 py-2.5"><span class="truncate text-body">${esc(s.title)}</span><span class="font-medium text-ink tabular">${fmt(s.marks)}</span></li>`)));
    const problems = state.problems;
    document.getElementById('paper-problems-count').textContent = problems.length ? `${problems.length} to fix` : 'Ready';
    document.getElementById('paper-problems-count').className = `badge ${problems.length ? 'badge-warning' : 'badge-success'}`;
    document.getElementById('paper-problems').replaceChildren(...(problems.length ? problems : ['Every question has its answer. Ready to send.']).map((p) => el(`<li class="flex gap-2 ${problems.length ? 'text-body' : 'text-success'}">${icon(problems.length ? 'alert' : 'check', 14)}<span>${esc(p)}</span></li>`)));
}

/* ------------------------------------------------------------------ Actions */

root.addEventListener('click', async (e) => {
    const t = e.target.closest('button, [data-open]');
    if (!t || !canEdit) return;
    const sectionEl = t.closest('[data-section]');
    const sectionId = sectionEl ? Number(sectionEl.dataset.section) : null;
    try {
        if (t.matches('[data-open]')) {
            const id = Number(t.closest('[data-question]').dataset.question);
            if (openId && openId !== id) { flush(openId); closeQuestion(); render(); }
            openQuestion(id);
        } else if (t.dataset.addSection) {
            applyState((await api('POST', `${base}/sections`, { kind: t.dataset.addSection })).state);
        } else if (t.dataset.addQuestion) {
            if (openId) flush(openId);
            const d = await api('POST', `${base}/sections/${sectionId}/questions`, { type: t.dataset.addQuestion });
            openId = d.added;
            applyState(d.state);
            root.querySelector(`[data-question="${openId}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } else if (t.dataset.sectionMove) {
            applyState((await api('POST', `${base}/sections/${sectionId}/move`, { direction: t.dataset.sectionMove })).state);
        } else if (t.hasAttribute('data-section-delete')) {
            const s = state.sections.find((x) => x.id === sectionId);
            if (!confirm(s.questions.length ? `Delete ${s.title} and its ${s.questions.length} questions?` : `Delete ${s.title}?`)) return;
            applyState((await api('DELETE', `${base}/sections/${sectionId}`)).state);
        } else if (t.hasAttribute('data-from-bank')) {
            openBank(sectionId);
        }
    } catch { /* shown in the status line */ }
});

const sectionTimers = new Map();
root.addEventListener('input', (e) => {
    const f = e.target.closest('[data-section-field]');
    if (!f) return;
    const sectionId = Number(f.closest('[data-section]').dataset.section);
    clearTimeout(sectionTimers.get(sectionId));
    setStatus('Unsaved changes…', 'busy');
    sectionTimers.set(sectionId, setTimeout(async () => {
        const box = root.querySelector(`[data-section="${sectionId}"]`);
        const body = {};
        box.querySelectorAll('[data-section-field]').forEach((x) => { body[x.dataset.sectionField] = x.value === '' ? null : x.value; });
        if (!body.title) return setStatus('A section needs a title.', 'danger');
        try { applyState((await api('PUT', `${base}/sections/${sectionId}`, body)).state, { keepEditors: true }); } catch { /* shown */ }
    }, 700));
});

/* ------------------------------------------------------------------ Paper details and layout */

let detailTimer;
function saveDetails(extra = {}) {
    clearTimeout(detailTimer);
    setStatus('Unsaved changes…', 'busy');
    detailTimer = setTimeout(async () => {
        const body = { ...extra };
        document.querySelectorAll('[data-paper-field]').forEach((f) => { body[f.name] = f.value === '' ? null : f.value; });
        if (!body.title) return setStatus('The paper needs a title.', 'danger');
        try { await api('PUT', base, body); } catch { /* shown */ }
    }, 700);
}
if (canEdit) {
    document.querySelectorAll('[data-paper-field]').forEach((f) => f.addEventListener(f.tagName === 'SELECT' ? 'change' : 'input', () => {
        saveDetails();
        if (f.name === 'language') setStatus('Saved. Reload the page to write in the new language.');
    }));
    const instructions = document.querySelector('[data-rich="instructions"]');
    if (instructions) {
        const html = instructions.innerHTML;
        const ed = makeEditor(instructions, html, { placeholder: instructions.dataset.placeholder, tools: 'small', onChange: () => saveDetails({ instructions: ed.getHTML() }) });
        editors = editors.filter((x) => x !== ed); // not tied to an open question
    }
    const layoutForm = document.querySelector('[data-layout-form]');
    layoutForm?.addEventListener('change', async () => {
        const settings = { fields: [] };
        layoutForm.querySelectorAll('[data-layout-field]').forEach((f) => {
            const key = f.name.replace(/^settings\[|\]$/g, '').replace(/\]\[\]$/, '').replace(/\]$/, '');
            if (f.name === 'settings[fields][]') { if (f.checked) settings.fields.push(f.value); }
            else if (f.type === 'checkbox') settings[key] = f.checked;
            else settings[key] = f.value;
        });
        try { await api('PUT', base, { settings }); root.dataset.mcqColumns = settings.mcq_columns; } catch { /* shown */ }
    });
} else {
    renderMath(document.querySelector('[data-rich="instructions"]') ?? document.body);
}

/* ------------------------------------------------------------------ Question bank */

const bankDialog = document.getElementById('bank-dialog');
let bankSection = null;
let bankTimer;
function openBank(sectionId) {
    bankSection = sectionId;
    bankDialog.showModal();
    loadBank();
}
async function loadBank() {
    const params = new URLSearchParams({ q: document.getElementById('bank-q').value, type: document.getElementById('bank-type').value });
    if (document.getElementById('bank-all').checked) params.set('all_classes', '1');
    const list = document.getElementById('bank-list');
    list.innerHTML = '<li class="px-5 py-6 text-sm text-muted">Loading…</li>';
    try {
        const res = await fetch(`${root.dataset.bankUrl}?${params}`, { headers: { Accept: 'application/json' } });
        const { questions } = await res.json();
        list.replaceChildren(...(questions.length ? questions.map((q) => el(`<li><label class="flex cursor-pointer gap-3 px-5 py-3 hover:bg-canvas ${q.in_paper ? 'opacity-60' : ''}">
            <input type="checkbox" class="checkbox mt-1" value="${q.id}" ${q.in_paper ? 'disabled' : ''}>
            <span class="min-w-0 flex-1"><span class="block text-sm text-ink">${esc(q.text)}</span>
            <span class="mt-1 block text-xs text-muted">${esc(q.type_label)}, ${fmt(q.marks)} marks${q.chapter ? ', ' + esc(q.chapter) : ''}${q.class ? ', ' + esc(q.class) : ''}${q.used ? `, used ${q.used}×` : ''}${q.in_paper ? ', already in this paper' : ''}</span></span></label></li>`))
            : [el('<li class="px-5 py-10 text-center text-sm text-muted">No questions in the bank for this subject yet. Save questions to the bank from any paper.</li>')]));
        updateBankCount();
    } catch { list.innerHTML = '<li class="px-5 py-6 text-sm text-danger">Could not load the bank.</li>'; }
}
function updateBankCount() {
    const n = bankDialog.querySelectorAll('#bank-list input:checked').length;
    document.getElementById('bank-count').textContent = n ? `${n} selected` : '';
    document.getElementById('bank-add').disabled = !n;
}
bankDialog?.addEventListener('change', (e) => { if (e.target.matches('#bank-list input')) updateBankCount(); if (e.target.matches('#bank-type, #bank-all')) loadBank(); });
document.getElementById('bank-q')?.addEventListener('input', () => { clearTimeout(bankTimer); bankTimer = setTimeout(loadBank, 350); });
document.getElementById('bank-add')?.addEventListener('click', async () => {
    const ids = [...bankDialog.querySelectorAll('#bank-list input:checked')].map((i) => Number(i.value));
    try {
        const d = await api('POST', `${base}/sections/${bankSection}/from-bank`, { ids });
        bankDialog.close();
        applyState(d.state);
        setStatus(d.message);
    } catch { /* shown */ }
});

/* ------------------------------------------------------------------ Start */

const chapters = document.createElement('datalist');
chapters.id = 'paper-chapters';
chapters.append(...meta.chapters.map((c) => Object.assign(document.createElement('option'), { value: c })));
document.body.append(chapters);
render();
