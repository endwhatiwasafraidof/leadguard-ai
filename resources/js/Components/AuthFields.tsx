import { useEffect, useState, type ComponentProps } from 'react';
import { ArrowRight, Eye, EyeOff, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { authMessage } from '@/lib/authMessages';

type FieldProps = ComponentProps<'input'> & { name: string; label: string; error?: string };

export function AuthField({ name, label, error, type = 'text', ...props }: FieldProps) {
    const password = type === 'password';
    const [visible, setVisible] = useState(false);
    const toggle = visible ? 'Скрыть пароль' : 'Показать пароль';

    useEffect(() => {
        if (props.disabled) setVisible(false);
    }, [props.disabled]);

    return (
        <div className="space-y-2">
            <Label htmlFor={name} className="leading-5">{label}</Label>
            <div className="relative">
                <Input
                    {...props}
                    id={name}
                    name={name}
                    type={password && visible ? 'text' : type}
                    inputMode={type === 'email' ? 'email' : 'text'}
                    autoCapitalize={password || type === 'email' ? 'none' : 'words'}
                    spellCheck={false}
                    required
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? name + '-error' : undefined}
                    onInvalid={event => {
                        const field = event.currentTarget;
                        field.setCustomValidity(field.validity.valueMissing ? 'Заполните это поле.' : 'Укажите корректный адрес электронной почты.');
                    }}
                    onInput={event => event.currentTarget.setCustomValidity('')}
                    className={`h-11 rounded-lg border-[#6b6b66] px-3 text-base shadow-none placeholder:text-[#a39f99] focus-visible:ring-0 md:text-base dark:bg-panel sm:dark:bg-graphite dark:aria-invalid:border-red-400 ${password ? 'pr-12' : ''}`}
                />
                {password && (
                    <button type="button" aria-controls={name} disabled={props.disabled}
                        aria-label={name === 'password_confirmation' ? toggle + ' в поле подтверждения'
                            : name === 'current_password' || name === 'delete_password' ? toggle + ' для подтверждения личности' : toggle}
                        className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-lg text-ash transition-colors hover:text-white disabled:opacity-50"
                        onMouseDown={event => {
                            if (document.activeElement?.id === name) event.preventDefault();
                        }}
                        onClick={() => setVisible(value => !value)}>
                        {visible ? <EyeOff aria-hidden className="size-[18px]" /> : <Eye aria-hidden className="size-[18px]" />}
                    </button>
                )}
            </div>
            {error && <p role="alert" id={name + '-error'} className="text-sm leading-5 text-red-300">{authMessage(error)}</p>}
        </div>
    );
}

export function AuthSubmit({ label, pending, processing }: { label: string; pending: string; processing: boolean }) {
    return (
        <Button type="submit" className="h-auto min-h-11 w-full gap-2 rounded-lg px-3 py-3 text-[15px] font-semibold whitespace-normal"
            disabled={processing} aria-live="polite">
            {processing ? <><Loader2 aria-hidden className="motion-safe:animate-spin" />{pending}</> : <>{label}<ArrowRight aria-hidden /></>}
        </Button>
    );
}

export function AuthNotice({ message }: { message?: string | null }) {
    if (!message) return null;
    return <p role="status" className="mb-5 rounded-lg bg-emerald-500/10 px-4 py-3 text-sm leading-6 text-emerald-200">{authMessage(message)}</p>;
}
