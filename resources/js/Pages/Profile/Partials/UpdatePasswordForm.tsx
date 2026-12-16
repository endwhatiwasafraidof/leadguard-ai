import { useState } from 'react';
import { KeyRound } from 'lucide-react';
import { AuthField } from '@/Components/AuthFields';
import { useProfileRequest, type ProfileControls } from '../useProfileRequest';
import { panel, SectionTitle, SubmitRow } from './FormParts';

export function UpdatePasswordForm({ controls, setDirty }: {
    controls: ProfileControls; setDirty: (dirty: boolean) => void;
}) {
    const request = useProfileRequest(controls);
    const [revision, reset] = useState(0);

    return (
        <form ref={request.form} className={panel} onChange={event => {
            setDirty(Array.from(event.currentTarget.querySelectorAll('input')).some(input => input.value !== ''));
            if (event.target instanceof HTMLInputElement) request.clear(event.target.name);
        }} onSubmit={event => {
            event.preventDefault();
            const fields = new FormData(event.currentTarget);
            request.submit('put', route('password.update'), {
                current_password: String(fields.get('current_password')),
                password: String(fields.get('password')),
                password_confirmation: String(fields.get('password_confirmation')),
            }, 'Пароль изменён', undefined, () => {
                reset(value => value + 1);
                setDirty(false);
            });
        }}>
            <SectionTitle icon={KeyRound} text="Безопасность" />
            <div key={revision} className="space-y-5">
                <AuthField type="password" name="current_password" label="Текущий пароль"
                    autoComplete="current-password" disabled={request.sending} error={request.errors.current_password} />
                <AuthField type="password" name="password" label="Новый пароль"
                    autoComplete="new-password" disabled={request.sending} error={request.errors.password} />
                <AuthField type="password" name="password_confirmation" label="Повторите новый пароль"
                    autoComplete="new-password" disabled={request.sending} error={request.errors.password_confirmation} />
            </div>
            <SubmitRow {...request} label="Изменить пароль" disabled={controls.busy} />
        </form>
    );
}
