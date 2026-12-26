import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';
import { isAxiosError } from 'axios';

export const languages = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as const;
export type Language = (typeof languages)[number];
/** Each language by its own name. */
export const names: Record<Language, string> = { en: 'English', ar: 'العربية', de: 'Deutsch', fr: 'Français', es: 'Español', ru: 'Русский', 'zh-Hans': '中文' };
export const sideOf = (language: string) => (language === 'ar' ? 'rtl' : 'ltr');

export const kinds = ['imprint', 'privacy', 'terms', 'rules', 'help', 'empty'] as const;
export type Kind = (typeof kinds)[number];
export const legal: Kind[] = ['imprint', 'privacy', 'terms'];
export type Audience = 'all' | 'users' | 'admins';

export interface Row {
    id: number;
    kind: Kind;
    slug: string;
    main: Language;
    published: boolean;
    version: number | null;
    audience: Audience;
    footer: boolean;
    menu: boolean;
    signin: boolean;
    noindex: boolean;
    dated: boolean;
    must: boolean;
    changed: string;
}
export interface ShortLink {
    id: number;
    name: string;
    target: string;
    live: boolean;
    presses: number;
    url: string;
}
export interface ListRow extends Row {
    titles: Partial<Record<Language, string>>;
    ahead: boolean;
    agreed: number;
}
export type Texts = Partial<Record<Language, { title: string; body: string }>>;
export interface Page extends Row {
    texts: Texts;
    ahead: boolean;
    versions: { number: number; asked: boolean; author: string | null; at: string }[];
    agreed: number;
    url: string;
    revision: string;
}
export interface Agreement {
    username: string;
    email: string;
    version: number;
    language: Language;
    how: 'signup' | 'signin';
    at: string;
}
export interface Mine {
    links: { title: string; url: string; footer: boolean; menu: boolean; signin: boolean }[];
    agree: { id: number; kind: Kind; title: string; url: string; version: number }[];
}

export const base = '/api/admin/extensions/pages';
const get = async <T,>(url: string, params?: object): Promise<T> => (await http.get<T>(url, { params })).data;

/** One question for everything the panel draws: the links, and what still waits for agreement. */
export const mineQuery = (language: string) =>
    queryOptions({ queryKey: ['pagesx', 'mine', language], queryFn: () => get<Mine>('/pages/links.json', { lang: language }), staleTime: 300_000, retry: 1 });
export const listQuery = queryOptions({ queryKey: ['pagesx', 'list'], queryFn: () => get<{ pages: ListRow[]; base: string; language: Language; agreements: boolean; links: ShortLink[] }>(`${base}/pages`) });
export const pageQuery = (id: string) => queryOptions({ queryKey: ['pagesx', 'page', id], queryFn: () => get<Page>(`${base}/pages/${id}`), enabled: /^\d+$/.test(id) });
export const previewQuery = (body: string) =>
    queryOptions({ queryKey: ['pagesx', 'preview', body], queryFn: async () => (await http.post<{ html: string }>(`${base}/preview`, { body })).data.html, gcTime: 60_000 });

/** What is wrong, field by field, and under '' what to say when no field takes it. */
export function problems(cause: unknown): Record<string, string> {
    const found: Record<string, string> = {};
    if (isAxiosError(cause)) {
        for (const one of (cause.response?.data as { errors?: { detail: string; meta?: { source_field?: string } }[] } | undefined)?.errors ?? []) {
            found[one.meta?.source_field ?? ''] ??= one.detail;
        }
    }
    found[''] ??= Object.values(found)[0] ?? httpErrorToHuman(cause);

    return found;
}

export const titleOf = (titles: Partial<Record<Language, string>>, language: string, main: Language) =>
    titles[language as Language] ?? titles[main] ?? Object.values(titles)[0] ?? '';
