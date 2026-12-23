// Mixed load test (see docs/SCALE_REPORT.md): node scripts/load/run.mjs http://host 60 64   (MIX=parent|teacher|office for one persona)
const [base = 'http://127.0.0.1:8200', seconds = '60', concurrency = '64'] = process.argv.slice(2);
const SCHOOLS = Number(process.env.SCHOOLS || 500);

class Client {
    constructor() { this.jar = new Map(); }
    cookie() { return [...this.jar].map(([k, v]) => `${k}=${v}`).join('; '); }
    keep(res) {
        for (const c of res.headers.getSetCookie?.() ?? []) { const [kv] = c.split(';'); const i = kv.indexOf('='); this.jar.set(kv.slice(0, i), kv.slice(i + 1)); }
    }
    async req(path, opts = {}) {
        const res = await fetch(base + path, { redirect: 'manual', ...opts, headers: { cookie: this.cookie(), ...(opts.headers || {}) } });
        this.keep(res);
        const body = await res.text();
        return { status: res.status, body, location: res.headers.get('location') };
    }
    token(html) { return (html.match(/name="_token" value="([^"]+)"/) || [])[1]; }
    async post(path, fields, fromHtml) {
        const token = this.token(fromHtml) ?? this.lastToken;
        const body = new URLSearchParams({ _token: token, ...fields });
        return this.req(path, { method: 'POST', body, headers: { 'content-type': 'application/x-www-form-urlencoded' } });
    }
    async login(school, login) {
        const page = await this.req(`/${school}/login`);
        this.lastToken = this.token(page.body);
        const r = await this.post(`/${school}/login`, { email: login, password: 'password' }, page.body);
        if (r.status !== 302 || !String(r.location).includes('dashboard')) throw new Error(`login failed ${school} ${login} ${r.status} ${r.location}`);
    }
}

const pick = (a) => a[Math.floor(Math.random() * a.length)];
const rnd = (n) => 1 + Math.floor(Math.random() * n);

// Personas: who they are and what one "visit" of theirs requests.
async function makeUser(kind) {
    const n = rnd(SCHOOLS), school = `load${n}`, c = new Client();
    if (kind === 'parent') { await c.login(school, '0300' + String(n * 10000 + rnd(1400)).padStart(7, '0')); }
    else if (kind === 'teacher') { await c.login(school, `t${rnd(10)}${pick(['A', 'B', 'C', 'D', 'E'])}@load${n}.test`); }
    else { await c.login(school, `p${n}@load.test`); }
    return { kind, school, c };
}

const visits = {
    async parent(u) {
        const home = await u.c.req(`/${u.school}/my`);
        const child = (home.body.match(/\/my\/children\/(\d+)/) || [])[1];
        const out = [home.status];
        if (child) out.push((await u.c.req(`/${u.school}/my/children/${child}`)).status);
        out.push((await u.c.req(`/${u.school}/messages`)).status);
        return out;
    },
    async teacher(u) {
        const home = await u.c.req(`/${u.school}/dashboard`);
        const section = (home.body.match(/attendance\/sections\/(\d+)/) || [])[1];
        const out = [home.status];
        if (section) {
            const page = await u.c.req(`/${u.school}/attendance/sections/${section}`);
            out.push(page.status);
            const ids = [...new Set([...page.body.matchAll(/name="status\[(\d+)\]"/g)].map((m) => m[1]))];
            const fields = { date: new Date().toISOString().slice(0, 10) };
            ids.forEach((id) => { fields[`status[${id}]`] = Math.random() < 0.08 ? 'absent' : 'present'; });
            if (ids.length) out.push((await u.c.post(`/${u.school}/attendance/sections/${section}`, fields, page.body)).status);
            out.push((await u.c.req(`/${u.school}/homework?section=${section}`)).status);
        }
        return out;
    },
    async office(u) {
        return [
            (await u.c.req(`/${u.school}/dashboard`)).status,
            (await u.c.req(`/${u.school}/students?q=Student`)).status,
            (await u.c.req(`/${u.school}/fees`)).status,
            (await u.c.req(`/${u.school}/fees/defaulters`)).status,
        ];
    },
};

const mix = process.env.MIX ? [process.env.MIX] : [...Array(12).fill('parent'), ...Array(5).fill('teacher'), ...Array(3).fill('office')];
const lat = {}, codes = {};
let requests = 0, errors = 0;

console.log(`logging in ${concurrency} users...`);
const users = [];
for (let i = 0; i < Number(concurrency); i++) users.push(await makeUser(mix[i % mix.length]));

const end = Date.now() + Number(seconds) * 1000;
await Promise.all(users.map(async (u) => {
    while (Date.now() < end) {
        const t = performance.now();
        try {
            const statuses = await visits[u.kind](u);
            const ms = (performance.now() - t) / statuses.length;
            (lat[u.kind] ??= []).push(...statuses.map(() => ms));
            statuses.forEach((s) => { codes[s] = (codes[s] || 0) + 1; if (s >= 400) errors++; });
            requests += statuses.length;
        } catch (e) { errors++; }
    }
}));

const pct = (a, p) => a.sort((x, y) => x - y)[Math.min(a.length - 1, Math.floor(a.length * p))]?.toFixed(0);
console.log(JSON.stringify({
    seconds: Number(seconds), concurrency: Number(concurrency), requests, rps: +(requests / Number(seconds)).toFixed(1), errors, codes,
    latency_ms: Object.fromEntries(Object.entries(lat).map(([k, a]) => [k, { p50: pct(a, 0.5), p95: pct(a, 0.95), p99: pct(a, 0.99), n: a.length }])),
}, null, 1));
