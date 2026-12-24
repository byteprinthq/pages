import { useState } from 'react';
import { Button, http, Input, usePanelNavigate } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { base, kinds, legal, listQuery, problems, type Kind, type Language } from '../api';
import { Box, Choice, Field } from '../parts';
import { useWords } from '../words';

export const address = (title: string) =>
    title
        .toLowerCase()
        .replace(/ß/g, 'ss')
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .slice(0, 60)
        .replace(/^-+|-+$/g, '');

/** The floating step card: first the kind, then title and address. */
export default function Create({ language, root, taken, onClose }: { language: Language; root: string; taken: string[]; onClose: () => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const navigate = usePanelNavigate();
    const [kind, setKind] = useState<Kind>();
    const [title, setTitle] = useState('');
    const [slug, setSlug] = useState<string>();
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const free = (wanted: string) => {
        let one = wanted;
        for (let n = 2; taken.includes(one); n++) one = `${wanted}-${n}`;

        return one;
    };
    const pick = (next: Kind) => {
        setKind(next);
        setTitle(next === 'empty' ? '' : t(`kind.${next}`));
        setSlug(undefined);
        setWrong({});
    };
    // A title in another script gives no address of latin letters: then the kind names it.
    const shown = slug ?? free(address(title) || (kind === 'empty' ? 'page' : (kind ?? 'page')));

    const make = async () => {
        setBusy(true);
        try {
            const { data } = await http.post<{ id: number }>(`${base}/pages`, { kind, title: title.trim(), slug: shown, language });
            await client.invalidateQueries({ queryKey: listQuery.queryKey });
            await navigate({ extension: 'pages', screen: 'entry', params: { page: String(data.id) } });
        } catch (cause) {
            setWrong(problems(cause));
            setBusy(false);
        }
    };

    return (
        <Box open onClose={onClose} title={t('new')}>
            <ol className='pagesx-steps'>
                <li aria-current={kind ? undefined : 'step'}>1. {t('create.step_kind')}</li>
                <li aria-current={kind ? 'step' : undefined}>2. {t('create.step_name')}</li>
            </ol>
            {!kind ? (
                <div key='kind' className='pagesx-kinds pagesx-in'>
                    {kinds.map((one) => (
                        <button key={one} type='button' onClick={() => pick(one)}>
                            <span className='pagesx-strong'>{t(`kind.${one}`)}</span>
                            <span className='pagesx-help'>{t(`kind_help.${one}`)}</span>
                        </button>
                    ))}
                </div>
            ) : (
                <form
                    key='name'
                    className='pagesx-form pagesx-in'
                    onSubmit={(event) => {
                        event.preventDefault();
                        void make();
                    }}
                >
                    {legal.includes(kind) && <p className='pagesx-note'>{t('legal')}</p>}
                    <Field label={t('title_field')} problem={wrong.title}>
                        {(id) => <Input id={id} dir='auto' required maxLength={120} autoFocus value={title} onChange={(event) => setTitle(event.target.value)} />}
                    </Field>
                    <Field label={t('address_field')} problem={wrong.slug} help={<bdi dir='ltr'>{`${root}/${shown}`}</bdi>}>
                        {(id) => <Input id={id} dir='ltr' required maxLength={64} value={shown} onChange={(event) => setSlug(event.target.value.toLowerCase())} />}
                    </Field>
                    <p className='pagesx-help'>{t('address_help')}</p>
                    {wrong[''] && !wrong.title && !wrong.slug && (
                        <p role='alert' className='pagesx-wrong'>
                            {wrong['']}
                        </p>
                    )}
                    <div className='pagesx-buttons pagesx-end'>
                        <Button type='button' isSecondary onClick={() => setKind(undefined)}>
                            {t('create.back')}
                        </Button>
                        <Button type='submit' isLoading={busy} disabled={!title.trim() || !shown}>
                            {t('create.make')}
                        </Button>
                    </div>
                </form>
            )}
        </Box>
    );
}
