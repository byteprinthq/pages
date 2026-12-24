import { useEffect, useState } from 'react';
import { isAxiosError } from 'axios';
import { Button, http, Input, PageContentBlock, PanelLink, Select, Switch, toast, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, kinds, languages, legal, listQuery, names, pageQuery, problems, sideOf, titleOf, type Audience, type Language, type Page } from '../api';
import { Box, Choice, Field, Pending } from '../parts';
import { useWords } from '../words';
import { Agreements, Versions } from './History';
import Write, { outline } from './Write';

export default function Editor() {
    const { t, silent } = useWords();
    const id = usePanelLocation().params.page ?? '';
    const { data, error, refetch } = useQuery(pageQuery(id));

    if (silent || !data) {
        return (
            <PageContentBlock title={t('title')}>
                <Pending error={error} again={() => void refetch()} />
            </PageContentBlock>
        );
    }

    return <Form key={data.id} page={data} />;
}

const written = (page: Page) => ({
    kind: page.kind,
    slug: page.slug,
    main: page.main,
    texts: page.texts,
    audience: page.audience,
    footer: page.footer,
    menu: page.menu,
    signin: page.signin,
    noindex: page.noindex,
    dated: page.dated,
    must: page.must,
});

function Form({ page }: { page: Page }) {
    const { t, dir, locale } = useWords();
    const client = useQueryClient();
    const navigate = usePanelNavigate();
    const [draft, setDraft] = useState(() => written(page));
    // What the draft started from. Somebody else may save the same page meanwhile.
    const [seen, setSeen] = useState(page);
    const [meanwhile, setMeanwhile] = useState(false);
    const [language, setLanguage] = useState<Language>(() => (page.texts[locale.slice(0, 2) as Language] ? (locale.slice(0, 2) as Language) : page.main));
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<string>();
    const [asking, setAsking] = useState<'publish' | 'delete'>();
    const [again, setAgain] = useState(false);
    const dirty = JSON.stringify(draft) !== JSON.stringify(written(seen));
    // Asked for again and changed: taken over when nothing here would be lost, else the question comes at saving.
    useEffect(() => {
        if (page.revision !== seen.revision && !dirty) {
            setSeen(page);
            setDraft(written(page));
        }
    }, [page]);
    useNavigationBlocker(dirty, { message: t('leave') });

    const text = draft.texts[language] ?? { title: '', body: '' };
    const change = (more: Partial<typeof draft>) => setDraft((now) => ({ ...now, ...more }));
    const write = (more: Partial<typeof text>) => setDraft((now) => ({ ...now, texts: { ...now.texts, [language]: { ...(now.texts[language] ?? { title: '', body: '' }), ...more } } }));

    /** What the server answered. `keep`: what of the unsaved writing stays. */
    const take = (next: Page, keep?: (mine: typeof draft, theirs: typeof draft) => typeof draft) => {
        client.setQueryData(pageQuery(String(page.id)).queryKey, next);
        setSeen(next);
        setDraft((mine) => (keep && dirty ? keep(mine, written(next)) : written(next)));
        setMeanwhile(false);
        void client.invalidateQueries({ queryKey: listQuery.queryKey });
        void client.invalidateQueries({ queryKey: ['pagesx', 'mine'] });
    };
    /** One thing after the other: what is written is saved before it is published. */
    const run = async (name: string, what: () => Promise<Page>, said: string, keep?: Parameters<typeof take>[1]) => {
        setBusy(name);
        try {
            take(await what(), keep);
            setWrong({});
            setAsking(undefined);
            toast.success(said);
        } catch (cause) {
            const found = problems(cause);
            setWrong(found);
            setAsking(undefined);
            if (isAxiosError(cause) && cause.response?.status === 409) setMeanwhile(true);
            toast.error(found['']);
        }
        setBusy(undefined);
    };
    const save = async () => (await http.put<Page>(`${base}/pages/${page.id}`, { ...draft, revision: seen.revision })).data;
    const publish = () =>
        run(
            'publish',
            async () => {
                let { revision } = seen;
                if (dirty) {
                    const saved = await save();
                    take(saved);
                    revision = saved.revision;
                }

                return (await http.post<Page>(`${base}/pages/${page.id}/publish`, { ask: again, revision })).data;
            },
            t('published'),
        );
    const remove = async () => {
        setBusy('delete');
        try {
            await http.delete(`${base}/pages/${page.id}`);
            // Nothing is lost that was not meant to be: the question about unsaved text has been answered.
            setDraft(written(seen));
            await client.invalidateQueries({ queryKey: listQuery.queryKey });
            void client.invalidateQueries({ queryKey: ['pagesx', 'mine'] });
            setTimeout(() => void navigate({ extension: 'pages', screen: 'admin' }));
        } catch (cause) {
            toast.error(problems(cause)['']);
            setBusy(undefined);
        }
    };

    const addLanguage = async (next: Language) => {
        const body = await outline(draft.kind, next);
        // From what is there now: writing went on while the outline was on its way.
        setDraft((now) => ({ ...now, texts: { ...now.texts, [next]: { title: now.texts[now.main]?.title ?? '', body } } }));
        setLanguage(next);
    };
    const removeLanguage = () => {
        const { [language]: gone, ...texts } = draft.texts;
        change({ texts });
        setLanguage(draft.main);
    };

    const free = languages.filter((one) => !draft.texts[one]);
    const links = ['footer', 'menu', 'signin'] as const;
    const state = !page.published ? 'draft' : page.ahead ? 'ahead' : 'live';
    const title = titleOf(Object.fromEntries(Object.entries(page.texts).map(([key, one]) => [key, one.title])), locale.slice(0, 2), page.main);

    return (
        <PageContentBlock title={title}>
            <div dir={dir} className='pagesx-root pagesx-page'>
                <div>
                    <PanelLink destination={{ extension: 'pages', screen: 'admin' }} className='pagesx-link'>
                        {t('editor.back')}
                    </PanelLink>
                    <div className='pagesx-head'>
                        <div>
                            <h1>
                                <bdi>{title}</bdi>
                            </h1>
                            <p className='pagesx-facts'>
                                <span>
                                    <span className='pagesx-dot' data-tone={state} aria-hidden />
                                    {t(`state.${state}`)}
                                </span>
                                <bdi dir='ltr'>/pages/{page.slug}</bdi>
                            </p>
                        </div>
                        {page.published && (
                            <a className='pagesx-link' href={`${page.url}?lang=${language}`} target='_blank' rel='noreferrer'>
                                {t('view')}
                            </a>
                        )}
                    </div>
                </div>

                {legal.includes(draft.kind) && <p className='pagesx-note'>{t('legal')}</p>}

                <div className='pagesx-languages'>
                    <div className='pagesx-chips' role='group' aria-label={t('editor.languages')}>
                        {(Object.keys(draft.texts) as Language[]).map((one) => (
                            <button key={one} type='button' lang={one} aria-pressed={one === language} onClick={() => setLanguage(one)}>
                                {names[one]}
                            </button>
                        ))}
                    </div>
                    {free.length > 0 && (
                        <div className='pagesx-add'>
                            <Select aria-label={t('editor.add_language')} placeholder={t('editor.add_language')} value={null} options={free.map((one) => ({ value: one, label: names[one] }))} onChange={(next) => void addLanguage(next as Language)} />
                        </div>
                    )}
                </div>

                <Field label={t('title_field')} problem={wrong[`texts.${language}.title`]}>
                    {(field) => <Input id={field} dir={sideOf(language)} maxLength={120} value={text.title} onChange={(event) => write({ title: event.target.value })} />}
                </Field>
                <div className='pagesx-buttons pagesx-between'>
                    {draft.main === language ? (
                        <p className='pagesx-help'>{t('editor.main')}</p>
                    ) : (
                        <>
                            <button type='button' className='pagesx-link' onClick={() => change({ main: language })}>
                                {t('editor.make_main')}
                            </button>
                            <button type='button' className='pagesx-link' onClick={removeLanguage}>
                                {t('editor.remove_language')}
                            </button>
                        </>
                    )}
                    {!text.body.trim() && draft.kind !== 'empty' && (
                        <button type='button' className='pagesx-link' onClick={() => void outline(draft.kind, language).then((body) => write({ body }))}>
                            {t('editor.outline')}
                        </button>
                    )}
                </div>

                <Write key={language} body={text.body} language={language} onChange={(body) => write({ body })} />
                {(wrong.texts || wrong[`texts.${language}.body`]) && (
                    <p role='alert' className='pagesx-wrong'>
                        {wrong.texts || wrong[`texts.${language}.body`]}
                    </p>
                )}
                <p className='pagesx-help'>{t('editor.help')}</p>

                <div className='pagesx-columns'>
                    <section className='pagesx-card pagesx-part'>
                        <h2>{t('settings')}</h2>
                        <p className='pagesx-help'>{t('settings_help')}</p>
                        <Field label={t('address_field')} problem={wrong.slug} help={t('address_help')}>
                            {(field) => <Input id={field} dir='ltr' maxLength={64} value={draft.slug} onChange={(event) => change({ slug: event.target.value.toLowerCase() })} />}
                        </Field>
                        <Field label={t('kind_field')}>
                            {(field) => <Select id={field} value={draft.kind} options={kinds.map((one) => ({ value: one, label: t(`kind.${one}`) }))} onChange={(next) => change({ kind: next as Page['kind'] })} />}
                        </Field>
                        <div className='pagesx-field'>
                            <p className='pagesx-strong'>{t('audience')}</p>
                            <Choice<Audience> label={t('audience')} value={draft.audience} options={(['all', 'users', 'admins'] as const).map((value) => ({ value, label: t(`aud.${value}`) }))} onChange={(audience) => change({ audience })} />
                        </div>
                        <fieldset className='pagesx-switches'>
                            <legend className='pagesx-strong'>{t('links')}</legend>
                            {links.map((one) => (
                                <Switch key={one} checked={draft[one]} onChange={(on) => change({ [one]: on })} label={t(`link.${one}`)} />
                            ))}
                        </fieldset>
                        <div className='pagesx-switches'>
                            <Switch checked={draft.dated} onChange={(dated) => change({ dated })} label={t('dated')} />
                            <Switch checked={draft.noindex} onChange={(noindex) => change({ noindex })} label={t('noindex')} description={t('noindex_help')} />
                            {draft.audience !== 'admins' && <Switch checked={draft.must} onChange={(must) => change({ must })} label={t('must')} description={t('must_help')} />}
                        </div>
                    </section>
                    <div className='pagesx-stack'>
                        <Versions
                            page={page}
                            warn={dirty || page.ahead}
                            onRestore={(number) =>
                                void run('restore', async () => (await http.post<Page>(`${base}/pages/${page.id}/versions/${number}/restore`)).data, t('restored'), (mine, theirs) => ({ ...mine, texts: theirs.texts, main: theirs.main }))
                            }
                        />
                        {(page.must || page.agreed > 0) && <Agreements page={page} />}
                        <div className='pagesx-buttons'>
                            {page.published && (
                                <Button isSecondary isLoading={busy === 'withdraw'} onClick={() => void run('withdraw', async () => (await http.post<Page>(`${base}/pages/${page.id}/withdraw`)).data, t('withdrawn'), (mine) => mine)}>
                                    {t('withdraw')}
                                </Button>
                            )}
                            <Button color='red' isSecondary onClick={() => setAsking('delete')}>
                                {t('delete')}
                            </Button>
                        </div>
                    </div>
                </div>

                {meanwhile && (
                    <div role='alert' className='pagesx-note pagesx-meanwhile'>
                        <p>{wrong['']}</p>
                        <div className='pagesx-buttons'>
                            <Button isSecondary size='small' onClick={() => void http.get<Page>(`${base}/pages/${page.id}`).then(({ data }) => take(data), (cause) => toast.error(problems(cause)['']))}>
                                {t('meanwhile_load')}
                            </Button>
                            {/* Mine stays; saving it then is a choice made knowingly. */}
                            <Button
                                isSecondary
                                size='small'
                                onClick={() =>
                                    void http.get<Page>(`${base}/pages/${page.id}`).then(({ data }) => take(data, (mine) => mine), (cause) => toast.error(problems(cause)['']))
                                }
                            >
                                {t('meanwhile_keep')}
                            </Button>
                        </div>
                    </div>
                )}

                <div className='pagesx-savebar roost-above'>
                    <p className='pagesx-help' aria-live='polite'>
                        {dirty ? t('unsaved') : t('saved')}
                    </p>
                    <Button isSecondary disabled={!dirty || !!busy} isLoading={busy === 'save'} onClick={() => void run('save', save, t('saved'))}>
                        {t('save')}
                    </Button>
                    <Button
                        disabled={!!busy}
                        onClick={() => {
                            setAgain(false);
                            setAsking('publish');
                        }}
                    >
                        {t('publish')}
                    </Button>
                </div>

                {asking === 'publish' && (
                    <Box open onClose={() => setAsking(undefined)} title={t('publish_title')}>
                        <p>{t('publish_text')}</p>
                        {draft.must && page.version !== null && <Switch checked={again} onChange={setAgain} label={t('ask_again')} description={t('ask_again_help')} />}
                        <div className='pagesx-buttons pagesx-end'>
                            <Button isSecondary onClick={() => setAsking(undefined)}>
                                {t('cancel')}
                            </Button>
                            <Button isLoading={busy === 'publish'} onClick={() => void publish()}>
                                {t('publish')}
                            </Button>
                        </div>
                    </Box>
                )}
                {asking === 'delete' && (
                    <Box open onClose={() => setAsking(undefined)} title={t('delete')}>
                        <p>{t('delete_text')}</p>
                        <div className='pagesx-buttons pagesx-end'>
                            <Button isSecondary onClick={() => setAsking(undefined)}>
                                {t('cancel')}
                            </Button>
                            <Button color='red' isLoading={busy === 'delete'} onClick={() => void remove()}>
                                {t('delete')}
                            </Button>
                        </div>
                    </Box>
                )}
            </div>
        </PageContentBlock>
    );
}
