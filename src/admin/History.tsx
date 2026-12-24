import { useState } from 'react';
import { Button, http } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { base, names, sideOf, type Agreement, type Language, type Page } from '../api';
import { Box, Pending, When } from '../parts';
import { useWords } from '../words';
import { download } from './download';

/** Earlier versions, each to look at and to bring back. */
export function Versions({ page, warn, onRestore }: { page: Page; warn: boolean; onRestore: (number: number) => void }) {
    const { t } = useWords();
    const [looking, setLooking] = useState<number>();
    const [all, setAll] = useState(false);

    return (
        <section className='pagesx-card pagesx-part'>
            <h2>{t('versions')}</h2>
            {page.versions.length === 0 ? (
                <p className='pagesx-help'>{t('versions_none')}</p>
            ) : (
                <ol className='pagesx-lines'>
                    {page.versions.slice(0, all ? undefined : 5).map((version) => (
                        <li key={version.number}>
                            <div>
                                <p className='pagesx-strong'>
                                    {t('version', { number: version.number })}
                                    {page.published && version.number === page.version && <span className='pagesx-help'>{t('version_live')}</span>}
                                </p>
                                <p className='pagesx-facts'>
                                    <When at={version.at} time />
                                    {version.author && <bdi>{version.author}</bdi>}
                                    {version.asked && <span>{t('version_asked')}</span>}
                                </p>
                            </div>
                            <Button isSecondary size='small' onClick={() => setLooking(version.number)}>
                                {t('look')}
                            </Button>
                        </li>
                    ))}
                </ol>
            )}
            {page.versions.length > 5 && !all && (
                <button type='button' className='pagesx-link' onClick={() => setAll(true)}>
                    {t('versions')} ({page.versions.length})
                </button>
            )}
            {looking !== undefined && (
                <Look
                    page={page}
                    warn={warn}
                    number={looking}
                    onClose={() => setLooking(undefined)}
                    onRestore={() => {
                        setLooking(undefined);
                        onRestore(looking);
                    }}
                />
            )}
        </section>
    );
}

function Look({ page, warn, number, onClose, onRestore }: { page: Page; warn: boolean; number: number; onClose: () => void; onRestore: () => void }) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery({
        queryKey: ['pagesx', 'version', page.id, number],
        queryFn: async () => (await http.get<{ texts: Partial<Record<Language, { title: string; html: string }>>; main: Language }>(`${base}/pages/${page.id}/versions/${number}`)).data,
    });
    const [chosen, setChosen] = useState<Language>();
    const language = chosen ?? data?.main;
    const text = language && data?.texts[language];

    return (
        <Box open onClose={onClose} title={t('version', { number })}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <>
                    <div className='pagesx-chips'>
                        {(Object.keys(data.texts) as Language[]).map((one) => (
                            <button key={one} type='button' lang={one} aria-pressed={one === language} onClick={() => setChosen(one)}>
                                {names[one]}
                            </button>
                        ))}
                    </div>
                    {text && (
                        <div className='pagesx-card pagesx-prose pagesx-old' dir={sideOf(language!)}>
                            <h2>{text.title}</h2>
                            <div dangerouslySetInnerHTML={{ __html: text.html }} />
                        </div>
                    )}
                </>
            )}
            {warn && <p className='pagesx-note'>{t('restore_warning')}</p>}
            <div className='pagesx-buttons pagesx-end'>
                <Button isSecondary onClick={onClose}>
                    {t('close')}
                </Button>
                <Button onClick={onRestore}>{t('restore')}</Button>
            </div>
        </Box>
    );
}

/** Who agreed to what and when. */
export function Agreements({ page }: { page: Page }) {
    const { t } = useWords();
    const [at, setAt] = useState(1);
    const { data, error, refetch } = useQuery({
        queryKey: ['pagesx', 'agreements', page.id, at],
        queryFn: async () => (await http.get<{ rows: Agreement[]; total: number; pages: number }>(`${base}/pages/${page.id}/agreements`, { params: { page: at } })).data,
        placeholderData: keepPreviousData,
    });

    return (
        <section className='pagesx-card pagesx-part'>
            <h2>{t('agreed')}</h2>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.total === 0 ? (
                <p className='pagesx-help'>{t('agreed_none')}</p>
            ) : (
                <>
                    <ul className='pagesx-lines'>
                        {data.rows.map((row) => (
                            <li key={`${row.username}.${row.version}.${row.at}`}>
                                <div>
                                    <p className='pagesx-strong'>
                                        <bdi>{row.username}</bdi>
                                    </p>
                                    <p className='pagesx-facts'>
                                        <span>{t('version', { number: row.version })}</span>
                                        <When at={row.at} time />
                                        <span>{t(`how.${row.how}`)}</span>
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <div className='pagesx-buttons pagesx-between'>
                        <Button isSecondary size='small' onClick={() => void download(page.id)}>
                            {t('export')}
                        </Button>
                        {data.pages > 1 && (
                            <div className='pagesx-buttons'>
                                <Button isSecondary size='small' disabled={at <= 1} onClick={() => setAt(at - 1)}>
                                    {t('previous')}
                                </Button>
                                <Button isSecondary size='small' disabled={at >= data.pages} onClick={() => setAt(at + 1)}>
                                    {t('next_page')}
                                </Button>
                            </div>
                        )}
                    </div>
                </>
            )}
        </section>
    );
}
