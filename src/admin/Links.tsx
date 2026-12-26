import { useState } from 'react';
import { Button, http, httpErrorToHuman, Input, Switch, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { base, listQuery, problems, type ShortLink } from '../api';
import { Box, Field } from '../parts';
import { useWords } from '../words';

type Draft = Pick<ShortLink, 'name' | 'target' | 'live'>;

/** Short addresses, /go/name, under the list of pages. They come with the list, so nothing more is asked. */
export default function Links({ links, root }: { links: ShortLink[]; root: string }) {
    const { t, locale } = useWords();
    const client = useQueryClient();
    const [open, setOpen] = useState<{ link?: ShortLink; remove?: boolean } | null>(null);
    const again = () => client.invalidateQueries({ queryKey: listQuery.queryKey });
    const turn = useMutation({
        mutationFn: ({ link, live }: { link: ShortLink; live: boolean }) => http.put(`${base}/links/${link.id}`, { name: link.name, target: link.target, live }),
        onError: (cause) => toast.error(httpErrorToHuman(cause)),
        onSettled: again,
    });
    const copy = (url: string) => void navigator.clipboard?.writeText(url).then(() => toast.success(t('link.copied')));

    return (
        <section className='pagesx-card pagesx-part pagesx-in'>
            <h2>{t('link.title')}</h2>
            <p className='pagesx-help'>{t('link.about')}</p>
            {links.length > 0 && (
                <ul className='pagesx-short'>
                    {links.map((link) => (
                        <li key={link.id}>
                            <div className='pagesx-row-main'>
                                <p className='pagesx-strong'>
                                    <bdi dir='ltr'>/go/{link.name}</bdi>
                                </p>
                                <p className='pagesx-facts'>
                                    <span>
                                        <span className='pagesx-dot' data-tone={link.live ? 'live' : 'draft'} aria-hidden />
                                        {t(link.live ? 'link.on' : 'link.off')}
                                    </span>
                                    <span>{t('link.presses', { count: link.presses.toLocaleString(locale.replace('_', '-')) })}</span>
                                    <bdi dir='ltr'>{link.target}</bdi>
                                </p>
                            </div>
                            <div className='pagesx-buttons'>
                                <Switch aria-label={t('link.on_of', { name: link.name })} checked={link.live} disabled={turn.isPending} onChange={(live) => turn.mutate({ link, live })} />
                                <button type='button' className='pagesx-link' onClick={() => copy(link.url)}>
                                    {t('link.copy')}
                                </button>
                                <button type='button' className='pagesx-link' onClick={() => setOpen({ link })}>
                                    {t('link.edit')}
                                </button>
                                <button type='button' className='pagesx-link' onClick={() => setOpen({ link, remove: true })}>
                                    {t('link.delete')}
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <div className='pagesx-buttons'>
                <Button isSecondary onClick={() => setOpen({})}>
                    {t('link.new')}
                </Button>
            </div>
            {open && !open.remove && <Edit link={open.link} root={root} onClose={() => setOpen(null)} onDone={again} />}
            {open?.remove && <Remove link={open.link!} onClose={() => setOpen(null)} onDone={again} />}
        </section>
    );
}

function Edit({ link, root, onClose, onDone }: { link?: ShortLink; root: string; onClose: () => void; onDone: () => void }) {
    const { t } = useWords();
    const [draft, setDraft] = useState<Draft>({ name: link?.name ?? '', target: link?.target ?? '', live: link?.live ?? true });
    const save = useMutation({
        mutationFn: () => (link ? http.put(`${base}/links/${link.id}`, draft) : http.post(`${base}/links`, draft)),
        onSuccess: () => {
            onDone();
            onClose();
        },
    });
    const wrong = save.error ? problems(save.error) : {};
    const set = (some: Partial<Draft>) => (save.reset(), setDraft((all) => ({ ...all, ...some })));

    return (
        <Box open onClose={onClose} title={t(link ? 'link.edit' : 'link.new')}>
            <form
                noValidate
                className='pagesx-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (draft.name && draft.target && !save.isPending) save.mutate();
                }}
            >
                <Field label={t('link.name')} help={<bdi dir='ltr'>{`${root.replace(/pages$/, 'go')}/${draft.name}`}</bdi>} problem={wrong.name}>
                    {(id) => <Input id={id} dir='ltr' autoComplete='off' spellCheck={false} maxLength={64} value={draft.name} onChange={(event) => set({ name: event.target.value.toLowerCase().replace(/\s+/g, '-') })} />}
                </Field>
                <Field label={t('link.to')} help={t('link.to_help')} problem={wrong.target}>
                    {(id) => <Input id={id} dir='ltr' type='url' inputMode='url' autoComplete='off' spellCheck={false} maxLength={1000} placeholder='https://' value={draft.target} onChange={(event) => set({ target: event.target.value.trim() })} />}
                </Field>
                <Switch label={t('link.live')} checked={draft.live} onChange={(live) => set({ live })} />
                {save.error && !wrong.name && !wrong.target && (
                    <p role='alert' className='pagesx-wrong'>
                        {wrong['']}
                    </p>
                )}
                <div className='pagesx-buttons pagesx-end'>
                    <Button type='button' isSecondary color='grey' onClick={onClose}>
                        {t('link.cancel')}
                    </Button>
                    <Button type='submit' disabled={!draft.name || !draft.target} isLoading={save.isPending}>
                        {t('link.save')}
                    </Button>
                </div>
            </form>
        </Box>
    );
}

function Remove({ link, onClose, onDone }: { link: ShortLink; onClose: () => void; onDone: () => void }) {
    const { t } = useWords();
    const remove = useMutation({
        mutationFn: () => http.delete(`${base}/links/${link.id}`),
        onSuccess: () => {
            onDone();
            onClose();
        },
        onError: (cause) => toast.error(httpErrorToHuman(cause)),
    });

    return (
        <Box open onClose={onClose} title={t('link.delete')}>
            <p>
                <bdi dir='ltr'>/go/{link.name}</bdi>
            </p>
            <p className='pagesx-help'>{t('link.delete_about')}</p>
            <div className='pagesx-buttons pagesx-end'>
                <Button isSecondary color='grey' onClick={onClose}>
                    {t('link.cancel')}
                </Button>
                <Button color='red' isLoading={remove.isPending} onClick={() => remove.mutate()}>
                    {t('link.delete')}
                </Button>
            </div>
        </Box>
    );
}
