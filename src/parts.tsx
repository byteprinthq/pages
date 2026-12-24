import { useId, type ComponentProps, type ReactNode } from 'react';
import { Button, Dialog, httpErrorToHuman, Label, Spinner } from '@pterodactyl/sdk';
import { useWords } from './words';

/** The panel's dialog with our class around what we put into it, so that our styles never reach the dialogs of others. */
export function Box({ title, children, ...rest }: ComponentProps<typeof Dialog>) {
    const { dir } = useWords();

    return (
        <Dialog
            {...rest}
            title={
                <span dir={dir} className='pagesx-turn'>
                    {title}
                </span>
            }
        >
            <div dir={dir} className='pagesx-root pagesx-box'>
                {children}
            </div>
        </Dialog>
    );
}

export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();

    return error ? (
        <div role='alert' className='pagesx-problem'>
            <p>{httpErrorToHuman(error)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </div>
    ) : (
        <div className='pagesx-loading'>
            <Spinner centered />
        </div>
    );
}

export function Field({ label, help, problem, children }: { label: string; help?: ReactNode; problem?: string; children: (id: string) => ReactNode }) {
    const id = useId();

    return (
        <div className='pagesx-field'>
            <Label htmlFor={id}>{label}</Label>
            {children(id)}
            {problem ? (
                <p role='alert' className='pagesx-wrong'>
                    {problem}
                </p>
            ) : (
                help && <p className='pagesx-help'>{help}</p>
            )}
        </div>
    );
}

/** One of a few, all in sight. The chosen one has the accent border. */
export function Choice<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: ReactNode; help?: string }[]; onChange: (value: T) => void }) {
    const name = useId();

    return (
        <div role='radiogroup' aria-label={label} className='pagesx-choice'>
            {options.map((one) => (
                <label key={one.value} data-on={one.value === value || undefined}>
                    <input type='radio' name={name} className='pagesx-hidden' checked={one.value === value} onChange={() => onChange(one.value)} />
                    <span>{one.label}</span>
                    {one.help && <span className='pagesx-help'>{one.help}</span>}
                </label>
            ))}
        </div>
    );
}

export function When({ at, time }: { at: string; time?: boolean }) {
    const { locale } = useWords();
    let said = at;
    try {
        said = new Intl.DateTimeFormat(locale.replace('_', '-'), time ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' }).format(new Date(at));
    } catch {}

    return <time dateTime={at}>{said}</time>;
}
