import { useEffect, useRef, useState } from 'react';
import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Bold, Heading2, Image, Italic, Link, List, ListOrdered, Table, TextQuote } from 'lucide-react';
import { previewQuery, sideOf } from '../api';
import { useWords } from '../words';

type Tool = 'heading' | 'bold' | 'italic' | 'list' | 'numbers' | 'quote' | 'link' | 'table' | 'picture';
const tools = [
    ['heading', Heading2],
    ['bold', Bold],
    ['italic', Italic],
    ['list', List],
    ['numbers', ListOrdered],
    ['quote', TextQuote],
    ['link', Link],
    ['table', Table],
    ['picture', Image],
] as const;

/** The text with its buttons, and beside it what the server makes of it: the same code as on the page itself. */
export default function Write({ body, language, onChange }: { body: string; language: string; onChange: (body: string) => void }) {
    const { t, dir } = useWords();
    const field = useRef<HTMLTextAreaElement>(null);
    // A field nobody has been in has its cursor at the very start, inside the first note.
    const been = useRef(false);
    const [side, setSide] = useState<'write' | 'preview'>('write');
    const [settled, setSettled] = useState(body);
    useEffect(() => {
        const soon = setTimeout(() => setSettled(body), 400);

        return () => clearTimeout(soon);
    }, [body]);
    const { data: html, error } = useQuery({ ...previewQuery(settled), placeholderData: keepPreviousData });

    const insert = (tool: Tool) => {
        const area = field.current!;
        const fresh = !been.current;
        if (fresh) area.setSelectionRange(body.length, body.length);
        const { selectionStart: from, selectionEnd: to } = area;
        const chosen = body.slice(from, to);
        const words = chosen || t('tool.words');
        const lines = (sign: (n: number) => string) => words.split('\n').map((line, n) => sign(n) + line).join('\n');
        const column = t('tool.column');
        const [text, block] = {
            heading: [`## ${words}`, true],
            bold: [`**${words}**`, false],
            italic: [`*${words}*`, false],
            list: [lines(() => '- '), true],
            numbers: [lines((n) => `${n + 1}. `), true],
            quote: [lines(() => '> '), true],
            link: [`[${words}](https://)`, false],
            table: [`| ${column} 1 | ${column} 2 |\n| --- | --- |\n| ${words} | |`, true],
            picture: [`![${words}](/)`, false],
        }[tool] as [string, boolean];
        const before = (block || fresh) && from > 0 ? (body.slice(0, from).endsWith('\n\n') ? '' : body[from - 1] === '\n' ? '\n' : '\n\n') : '';
        const after = block && to < body.length && body[to] !== '\n' ? '\n\n' : '';
        area.focus();
        area.setRangeText(before + text + after, from, to, 'end');
        onChange(area.value);
    };

    return (
        <div className='pagesx-write' data-side={side}>
            <div className='pagesx-sides' role='tablist' aria-label={t('editor.text')}>
                {(['write', 'preview'] as const).map((one) => (
                    <button key={one} type='button' role='tab' aria-selected={side === one} onClick={() => setSide(one)}>
                        {t(`editor.${one}`)}
                    </button>
                ))}
            </div>
            <div className='pagesx-card pagesx-pane pagesx-pane-write'>
                <div className='pagesx-toolbar' role='toolbar' aria-label={t('tools')}>
                    {tools.map(([tool, Sign]) => (
                        <button key={tool} type='button' aria-label={t(`tool.${tool}`)} title={t(`tool.${tool}`)} onClick={() => insert(tool)}>
                            <Sign aria-hidden />
                        </button>
                    ))}
                </div>
                <textarea
                    ref={field}
                    onFocus={() => (been.current = true)}
                    aria-label={t('editor.text')}
                    dir={sideOf(language)}
                    maxLength={60000}
                    value={body}
                    onChange={(event) => onChange(event.target.value)}
                />
            </div>
            <div className='pagesx-card pagesx-pane pagesx-pane-preview'>
                <p className='pagesx-pane-name' dir={dir}>
                    {t('editor.preview')}
                </p>
                {error ? (
                    <p role='alert' className='pagesx-wrong pagesx-prose'>
                        {httpErrorToHuman(error)}
                    </p>
                ) : html ? (
                    // Made by php/Clean.php, which writes every tag itself and escapes every letter.
                    <div
                        className='pagesx-prose'
                        dir={sideOf(language)}
                        onClick={(event) => (event.target as Element).closest('a') && event.preventDefault()}
                        dangerouslySetInnerHTML={{ __html: html }}
                    />
                ) : (
                    <p className='pagesx-help pagesx-prose'>{t('nothing')}</p>
                )}
            </div>
        </div>
    );
}

/** The empty outline of a kind in a language. */
export async function outline(kind: string, language: string): Promise<string> {
    try {
        return (await http.get<{ body: string }>('/api/admin/extensions/pages/outline', { params: { kind, language } })).data.body;
    } catch (cause) {
        toast.error(httpErrorToHuman(cause));

        return '';
    }
}
