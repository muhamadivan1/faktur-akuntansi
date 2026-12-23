/**
 * Memasang mode demo:
 *  - data awal dari snapshot.json (diekspor dari database asli lewat `php artisan demo:export`),
 *  - HttpClient Inertia kustom yang menjawab request di browser (tanpa server),
 *  - konfigurasi Ziggy agar route() menghasilkan URL dengan query "p" (index.html?p=/invoices/5).
 */
import type { HttpClient, HttpRequestConfig, HttpResponse, Page } from '@inertiajs/core';
import { HttpResponseError } from '@inertiajs/core';
import { addDays } from '@/lib/format';
import { shiftMonth, todayWib } from './domain';
import { DemoServer } from './server';
import snapshot from './snapshot.json';
import type { DemoDb } from './types';
import { Ziggy } from './ziggy.js';

const KEY = 'akuntansi-demo-v1';
const DAY = 24 * 3600e3;
const WEEK = 7 * DAY;

/**
 * Data snapshot digeser maju per kelipatan 7 hari agar tetap "segar"
 * tanpa merusak pola hari kerja (Senin tetap Senin, jam tetap sama).
 * Setelah itu nomor dokumen diurutkan ulang menurut bulan barunya dan status tutup buku dihitung ulang.
 */
export function freshSnapshot(now = Date.now()): DemoDb {
    const weeks = Math.max(0, Math.floor((now - snapshot.exported_at) / WEEK));
    const ms = (t: number | null) => (t ? t + weeks * WEEK : t);
    const date = (d: string) => addDays(d, weeks * 7);
    const data = structuredClone(snapshot) as unknown as Omit<DemoDb, 'periods' | 'seq' | 'sessionUserId'> & { exported_at: number };

    data.invoices.forEach((i) =>
        Object.assign(i, { issue_date: date(i.issue_date), due_date: date(i.due_date), issued_at: ms(i.issued_at), voided_at: ms(i.voided_at) }),
    );
    data.payments.forEach((p) => Object.assign(p, { date: date(p.date), voided_at: ms(p.voided_at), created_at: ms(p.created_at) }));
    data.expenses.forEach((e) => (e.date = date(e.date)));
    data.journals.forEach((j) => Object.assign(j, { date: date(j.date), created_at: ms(j.created_at) }));
    data.notifications.forEach((n) => Object.assign(n, { created_at: ms(n.created_at), read_at: ms(n.read_at) }));

    if (weeks > 0) {
        // Nomor dokumen memuat bulan (INV-202612-0001), jadi ikut diperbarui, termasuk yang disebut di keterangan
        const renamed = new Map<string, string>();
        const renumber = <T extends { number: string | null }>(rows: T[], day: (r: T) => string) => {
            const counter = new Map<string, number>();
            const numbered = rows.filter((r) => r.number).sort((a, b) => day(a).localeCompare(day(b)) || a.number!.localeCompare(b.number!));
            for (const r of numbered) {
                const base = `${r.number!.slice(0, 3)}-${day(r).slice(0, 7).replace('-', '')}`;
                counter.set(base, (counter.get(base) ?? 0) + 1);
                const next = `${base}-${String(counter.get(base)).padStart(4, '0')}`;
                renamed.set(r.number!, next);
                r.number = next;
            }
        };
        renumber(data.invoices, (r) => r.issue_date);
        renumber(data.payments, (r) => r.date);
        renumber(data.expenses, (r) => r.date);
        renumber(data.journals, (r) => r.date);
        const fix = (text: string) => text.replace(/\b(?:INV|RCV|EXP|JRN)-\d{6}-\d{4}\b/g, (n) => renamed.get(n) ?? n);
        data.journals.forEach((j) => (j.description = fix(j.description)));
        data.notifications.forEach((n) => (n.data.message = fix(n.data.message)));
    }

    // Semua bulan sebelum bulan lalu sudah ditutup; bulan lalu dibiarkan terbuka agar bisa dicoba
    const current = todayWib(now).slice(0, 7);
    const months = [...new Set([...data.journals.map((j) => j.date.slice(0, 7)), current])].sort();
    const periods = months.map((period) => {
        const closed = period < shiftMonth(current, -1);
        return { period, closed_at: closed ? Date.parse(`${shiftMonth(period, 1)}-10T09:00:00+07:00`) : null, closed_by: closed ? data.users[0].id : null };
    });

    const tables = [
        data.users,
        data.accounts,
        data.customers,
        data.invoices,
        data.invoice_items,
        data.payments,
        data.allocations,
        data.expenses,
        data.journals,
        data.lines,
    ];
    const maxId = Math.max(...tables.flat().map((r) => (r as { id: number }).id));
    return { ...data, periods, seq: maxId + 1, sessionUserId: null } as DemoDb;
}

function load(): DemoDb {
    try {
        const raw = localStorage.getItem(KEY);
        if (raw) return JSON.parse(raw);
    } catch {
        /* penyimpanan tidak tersedia */
    }
    return freshSnapshot();
}

export const server = new DemoServer(load());

export function save() {
    try {
        localStorage.setItem(KEY, JSON.stringify(server.db));
    } catch {
        /* demo tetap jalan tanpa penyimpanan */
    }
}
export function resetDemo() {
    server.reset(freshSnapshot());
    save();
}
export function loginAs(email: string) {
    const u = server.db.users.find((x) => x.email === email);
    server.db.sessionUserId = u?.id ?? null;
    save();
}

// ---------- URL halaman demo ----------
// Inertia membuang bagian #hash dari URL request, jadi path aplikasi disimpan
// di query "p":  index.html?p=/invoices/5   (filter tambahan ikut sebagai query biasa)
const base = () => `${location.origin}${location.pathname}`;
/** "https://x/index.html?p=/invoices?q=erp&status=paid" -> { path: "/invoices", query: q, status } */
export function parse(url: string) {
    const u = new URL(url, location.href);
    const query = new URLSearchParams(u.search);
    const raw = query.get('p') ?? (u.hash.startsWith('#/') ? u.hash.slice(1) : u.pathname === location.pathname ? '/' : u.pathname);
    query.delete('p');
    const [path, hq] = raw.split('?');
    new URLSearchParams(hq ?? '').forEach((v, k) => query.set(k, v));
    return { path: path || '/', query };
}
export function urlFor(pathWithQuery: string) {
    const [path, q] = pathWithQuery.split('?');
    return `${base()}?p=${path}${q ? `&${q}` : ''}`;
}

// Ziggy: route('invoices.show', 5) -> https://x/index.html?p=/invoices/5
(globalThis as unknown as { Ziggy: unknown }).Ziggy = {
    ...Ziggy,
    url: `${base()}?p=`,
    port: null,
    // route().current() mencocokkan pola "<halaman>?p=/invoices" sebagai regex (tanda ? berarti opsional) dan
    // membuang semua setelah "?", jadi path aplikasi ditempel tanpa tanda tanya agar menu aktif tetap dikenali
    get location() {
        const { path, query } = parse(location.href);
        const q = query.toString();
        return { host: location.host, pathname: `${location.pathname}p=${path}`, search: q ? `?${q}` : '' };
    },
};

// ---------- HttpClient Inertia ----------
function toObject(data: unknown) {
    const out: Record<string, unknown> = {};
    const files: Record<string, File[]> = {};
    if (data instanceof FormData) {
        data.forEach((v, k) => {
            const key = k.replace(/\[\d*\]$/, '');
            if (v instanceof File) (files[key] ??= []).push(v);
            else out[k] = v;
        });
        // Laravel method spoofing (_method=PUT) dan boolean dari FormData
        for (const [k, v] of Object.entries(out)) if (v === '1' || v === '0') out[k] = v === '1';
    } else if (data && typeof data === 'object') Object.assign(out, data);
    return { out, files };
}

export function page(component: string, props: Record<string, unknown>, path: string): Page {
    return { component, props, url: urlFor(path), version: 'demo', rescuedProps: [], flash: {}, rememberedState: {} } as unknown as Page;
}

export const demoClient: HttpClient = {
    async request(config: HttpRequestConfig): Promise<HttpResponse> {
        await new Promise((r) => setTimeout(r, 80)); // rasa jaringan sungguhan
        const { path, query } = parse(config.url);
        Object.entries(config.params ?? {}).forEach(([k, v]) => v !== undefined && v !== null && v !== '' && query.set(k, String(v)));
        const headers = Object.fromEntries(Object.entries(config.headers ?? {}).map(([k, v]) => [k.toLowerCase(), String(v)]));
        const { out, files } = toObject(config.data);
        const method = String(out._method ?? config.method).toUpperCase();
        delete out._method;
        const partial = headers['x-inertia-partial-data']?.split(',') ?? null;

        const res = server.handle({ method, path, query, data: out, files, partial });
        if (method !== 'GET' || path.startsWith('/notifications/')) save();
        const response: HttpResponse = {
            status: res.status,
            data: JSON.stringify(page(res.component, res.props, res.path)),
            headers: { 'x-inertia': 'true', 'content-type': 'application/json', vary: 'X-Inertia' },
        };
        if (res.status >= 400) throw new HttpResponseError(`Request failed with status ${res.status}`, response, config.url);
        return response;
    },
};

/** Halaman pertama saat demo dibuka (dari hash URL, atau dashboard). */
export function initialPage(): Page {
    const { path, query } = parse(location.href);
    const res = server.handle({ method: 'GET', path, query, data: {}, files: {}, partial: null });
    save();
    return page(res.component, res.props, res.path);
}

/**
 * Tautan unduhan CSV laporan ditangani di browser.
 * Di artefak Claude memakai kapabilitas `downloads`, di GitHub Pages memakai Blob biasa.
 */
export function interceptDownloads(onToast: (text: string) => void) {
    document.addEventListener(
        'click',
        async (e) => {
            const a = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
            if (!a) return;
            const { path, query } = parse(a.href);
            if (path !== '/reports/journals.csv') return;
            e.preventDefault();
            e.stopPropagation();
            const csv = server.exportCsv(query);

            type Downloads = { save(r: { filename: string; data: string }): Promise<unknown> };
            const claude = (window as unknown as { claude?: { use(n: string): Promise<Downloads | null> } }).claude;
            if (claude) {
                const dl = await claude.use('downloads').catch(() => null);
                if (!dl) return onToast('Unduhan tidak tersedia di tampilan ini.');
                dl.save({ filename: csv.filename, data: csv.text }).catch(
                    (err: { code?: string }) => err.code !== 'declined' && onToast('Gagal mengunduh CSV.'),
                );
                return;
            }
            const url = URL.createObjectURL(new Blob([csv.text], { type: 'text/csv;charset=utf-8' }));
            const link = Object.assign(document.createElement('a'), { href: url, download: csv.filename });
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
        true,
    );
}
