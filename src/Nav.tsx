import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Button, Checkbox, http, httpErrorToHuman } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { FileText } from 'lucide-react';
import { mineQuery, type Mine } from './api';
import { Box } from './parts';
import { useWords } from './words';

function useMine() {
    const { locale } = useWords();

    return useQuery(mineQuery(locale.replace('_', '-'))).data;
}

/** The panel has no place of its own for links at its foot, so ours stand right after its copyright line. */
function useFeet(wanted: boolean) {
    const [places, setPlaces] = useState<HTMLElement[]>([]);
    useEffect(() => {
        if (!wanted) return;
        const own = new Map<Element, HTMLElement>();
        let frame = 0;
        const look = () => {
            frame = 0;
            let changed = false;
            const feet = new Set(document.querySelectorAll('[data-ui="page-footer"][data-part="root"]'));
            for (const [foot, place] of own) {
                if (feet.has(foot) && place.isConnected) continue;
                place.remove();
                own.delete(foot);
                changed = true;
            }
            for (const foot of feet) {
                if (own.has(foot)) continue;
                const place = document.createElement('div');
                foot.after(place);
                own.set(foot, place);
                changed = true;
            }
            if (changed) setPlaces([...own.values()]);
        };
        const watch = new MutationObserver(() => (frame ||= requestAnimationFrame(look)));
        watch.observe(document.body, { childList: true, subtree: true });
        look();

        return () => {
            watch.disconnect();
            cancelAnimationFrame(frame);
            own.forEach((place) => place.remove());
            setPlaces([]);
        };
    }, [wanted]);

    return places;
}

export function Links({ links, where }: { links: Mine['links']; where: 'foot' | 'signin' }) {
    const { t, dir } = useWords();

    return (
        <nav dir={dir} aria-label={t('title')} className={`pagesx-links pagesx-links-${where}`}>
            {links.map((link) => (
                <a key={link.url} href={link.url}>
                    {link.title}
                </a>
            ))}
        </nav>
    );
}

/** What waits for agreement. It cannot be closed: agree, or sign out. */
function Gate({ pages }: { pages: Mine['agree'] }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [ticked, setTicked] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    const all = pages.every((page) => ticked.includes(page.id));

    const agree = async () => {
        setBusy(true);
        setProblem('');
        try {
            await http.post('/api/client/extensions/pages/agree', { pages: pages.map(({ id, version }) => ({ id, version })) });
            // Everything that was refused a moment ago is asked for again.
            await client.invalidateQueries();
        } catch (cause) {
            setProblem(httpErrorToHuman(cause));
        }
        setBusy(false);
    };
    const leave = async () => {
        await http.post('/auth/logout').catch(() => {});
        window.location.assign('/auth/login');
    };

    return (
        <Box open preventExternalClose hideCloseIcon onClose={() => {}} title={t('gate.title')}>
            <p className='pagesx-help'>{t('gate.text')}</p>
            <ul className='pagesx-gate'>
                {pages.map((page) => (
                    <li key={page.id}>
                        <label>
                            <Checkbox
                                checked={ticked.includes(page.id)}
                                onChange={(on) => setTicked((now) => (on ? [...now, page.id] : now.filter((id) => id !== page.id)))}
                            />
                            <span>{t('gate.check', { title: page.title })}</span>
                        </label>
                        <a href={page.url} target='_blank' rel='noreferrer'>
                            {t('gate.read', { title: page.title })}
                        </a>
                    </li>
                ))}
            </ul>
            {problem && (
                <p role='alert' className='pagesx-wrong'>
                    {problem}
                </p>
            )}
            <div className='pagesx-buttons pagesx-end'>
                <Button isSecondary onClick={() => void leave()}>
                    {t('gate.out')}
                </Button>
                <Button isLoading={busy} disabled={!all} onClick={() => void agree()}>
                    {t('gate.agree')}
                </Button>
            </div>
        </Box>
    );
}

/** In the panel's bar: the links of the menu; from here the links at the foot and the question about agreement. */
export default function Nav() {
    const data = useMine();
    const foot = data?.links.filter((link) => link.footer) ?? [];
    const menu = data?.links.filter((link) => link.menu) ?? [];
    const places = useFeet(foot.length > 0);

    return (
        <>
            {/* roost-item and roost-name: Roost draws them like its own entries, the name beside the sign or only the sign. */}
            {menu.map((link) => (
                <a key={link.url} href={link.url} title={link.title} aria-label={link.title} className='roost-item pagesx-menu'>
                    <FileText className='size-4.5 shrink-0' aria-hidden />
                    <span className='roost-name min-w-0 truncate'>{link.title}</span>
                </a>
            ))}
            {places.map((place, n) => createPortal(<Links links={foot} where='foot' />, place, String(n)))}
            {data && data.agree.length > 0 && <Gate key={data.agree.map((page) => `${page.id}.${page.version}`).join()} pages={data.agree} />}
        </>
    );
}

export function SignInLinks() {
    const links = useMine()?.links.filter((link) => link.signin) ?? [];

    return links.length ? <Links links={links} where='signin' /> : null;
}
