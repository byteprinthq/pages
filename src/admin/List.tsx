import { useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Button, http, httpErrorToHuman, PageContentBlock, PageHeading, PanelLink, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { GripVertical } from 'lucide-react';
import { base, listQuery, titleOf, type ListRow } from '../api';
import { Pending } from '../parts';
import { useWords } from '../words';
import Create from './Create';
import { download } from './download';
import Links from './Links';

export default function List() {
    const { t, dir, silent, locale } = useWords();
    const client = useQueryClient();
    const [making, setMaking] = useState(false);
    const { data, error, refetch } = useQuery(listQuery);

    const [said, setSaid] = useState('');
    const items = useRef<(HTMLLIElement | null)[]>([]);
    const drag = useRef<{ y: number; from: number; to: number; tops: number[]; heights: number[] } | null>(null);
    const held = useRef<number>(undefined);
    // A row that changes its place in the page loses the focus: it is given back, so that the keys go on.
    useLayoutEffect(() => {
        if (held.current === undefined) return;
        document.querySelector<HTMLElement>(`[data-pagesx-handle="${held.current}"]`)?.focus();
        held.current = undefined;
    });

    const move = async (from: number, to: number) => {
        if (to === from || to < 0 || to >= data!.pages.length) return;
        const pages = [...data!.pages];
        const [page] = pages.splice(from, 1);
        pages.splice(to, 0, page!);
        held.current = page!.id;
        setSaid(t('moved', { name: titleOf(page!.titles, locale.slice(0, 2), page!.main), place: to + 1 }));
        client.setQueryData(listQuery.queryKey, { ...data!, pages });
        try {
            await http.put(`${base}/order`, { ids: pages.map((one) => one.id) });
            void client.invalidateQueries({ queryKey: ['pagesx', 'mine'] });
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
            void refetch();
        }
    };

    const grab = (event: PointerEvent<HTMLButtonElement>, from: number) => {
        if (event.button !== 0) return;
        event.currentTarget.setPointerCapture(event.pointerId);
        const boxes = data!.pages.map((_, n) => items.current[n]!.getBoundingClientRect());
        drag.current = { y: event.clientY + window.scrollY, from, to: from, tops: boxes.map((box) => box.top), heights: boxes.map((box) => box.height) };
    };
    const pull = (event: PointerEvent) => {
        const now = drag.current;
        if (!now) return;
        const by = event.clientY + window.scrollY - now.y;
        const middle = now.tops[now.from]! + by + now.heights[now.from]! / 2;
        now.to = now.tops.filter((top, n) => n !== now.from && top + now.heights[n]! / 2 < middle).length;
        data!.pages.forEach((_, n) => {
            const shift = n > now.from && n <= now.to ? -1 : n < now.from && n >= now.to ? 1 : 0;
            items.current[n]!.style.transform = n === now.from ? `translateY(${by}px)` : shift ? `translateY(${shift * now.heights[now.from]!}px)` : '';
        });
        items.current[now.from]!.dataset.held = 'yes';
    };
    const drop = (keep: boolean) => {
        const now = drag.current;
        if (!now) return;
        drag.current = null;
        for (const item of items.current) {
            if (!item) continue;
            item.style.transform = '';
            delete item.dataset.held;
        }
        if (keep) void move(now.from, now.to);
    };
    const key = (event: KeyboardEvent, from: number) => {
        if (event.key === 'Escape') return drop(false);
        const by = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
        if (!by) return;
        event.preventDefault();
        void move(from, from + by);
    };

    const state = (page: ListRow) => (!page.published ? 'draft' : page.ahead ? 'ahead' : 'live');

    if (silent) return <Pending error={null} again={() => {}} />;

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='pagesx-root pagesx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : data.pages.length === 0 ? (
                    <div className='pagesx-card pagesx-empty pagesx-in'>
                        <h2>{t('empty_title')}</h2>
                        <p className='pagesx-help'>{t('empty_text')}</p>
                        <div className='pagesx-buttons'>
                            <Button onClick={() => setMaking(true)}>{t('new')}</Button>
                            {data.agreements && (
                                <Button isSecondary onClick={() => void download()}>
                                    {t('export_all')}
                                </Button>
                            )}
                        </div>
                    </div>
                ) : (
                    <>
                        <div className='pagesx-buttons pagesx-between'>
                            <Button onClick={() => setMaking(true)}>{t('new')}</Button>
                            {(data.agreements || data.pages.some((page) => page.must)) && (
                                <Button isSecondary onClick={() => void download()}>
                                    {t('export_all')}
                                </Button>
                            )}
                        </div>
                        <ul className='pagesx-card pagesx-rows pagesx-in'>
                            {data.pages.map((page, n) => (
                                <li key={page.id} ref={(item) => { items.current[n] = item; }} className='pagesx-row'>
                                    {data.pages.length > 1 && (
                                        <button
                                            type='button'
                                            className='pagesx-handle'
                                            data-pagesx-handle={page.id}
                                            aria-label={t('pull', { name: titleOf(page.titles, locale.slice(0, 2), page.main) })}
                                            onPointerDown={(event) => grab(event, n)}
                                            onPointerMove={pull}
                                            onPointerUp={() => drop(true)}
                                            onPointerCancel={() => drop(false)}
                                            onKeyDown={(event) => key(event, n)}
                                        >
                                            <GripVertical aria-hidden />
                                        </button>
                                    )}
                                    <div className='pagesx-row-main'>
                                        <PanelLink destination={{ extension: 'pages', screen: 'entry', params: { page: String(page.id) } }} className='pagesx-row-title'>
                                            <bdi>{titleOf(page.titles, locale.slice(0, 2), page.main)}</bdi>
                                        </PanelLink>
                                        <p className='pagesx-facts'>
                                            <span>
                                                <span className='pagesx-dot' data-tone={state(page)} aria-hidden />
                                                {t(`state.${state(page)}`)}
                                            </span>
                                            <span>{t(`kind.${page.kind}`)}</span>
                                            <bdi dir='ltr'>/pages/{page.slug}</bdi>
                                            {page.audience !== 'all' && <span>{t(`aud.${page.audience}`)}</span>}
                                            {page.must && <span>{t('agreed_n', { count: page.agreed })}</span>}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <p aria-live='polite' className='pagesx-hidden'>
                            {said}
                        </p>
                    </>
                )}
                {data && <Links links={data.links} root={data.base} />}
                {making && data && (
                    <Create language={data.language} root={data.base} taken={data.pages.map((page) => page.slug)} onClose={() => setMaking(false)} />
                )}
            </div>
        </PageContentBlock>
    );
}
