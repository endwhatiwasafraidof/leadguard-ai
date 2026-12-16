import { usePage } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { AuthField } from '@/Components/AuthFields';
import { Button } from '@/Components/ui/button';
import { useProfileRequest, type ProfileControls } from '../useProfileRequest';
import { hint, panel, SectionTitle, SubmitRow } from './FormParts';

type Personal = { name: string; email: string };

export function UpdateProfileInformationForm({ controls, draft, change, dirty, mustVerifyEmail, status }: {
    controls: ProfileControls; draft: Personal | null; change: (value: Personal | null) => void;
    dirty: boolean; mustVerifyEmail: boolean; status?: string;
}) {
    const { auth: { user } } = usePage().props;
    const values = draft ?? { name: user.name, email: user.email };
    const request = useProfileRequest(controls);
    function edit(field: keyof Personal, value: string) {
        request.clear(field);
        change({ ...values, [field]: value });
    }

    return (
        <form ref={request.form} className={panel} onSubmit={event => {
            event.preventDefault();
            if (dirty) request.submit('patch', route('profile.update'), values, 'Данные сохранены', () => change(null));
        }}>
            <SectionTitle icon={UserRound} text="Личные данные" />
            <AuthField name="name" label="Имя" autoComplete="name" maxLength={255}
                value={values.name} onChange={event => edit('name', event.target.value)}
                disabled={request.sending} error={request.errors.name} />
            <AuthField name="email" label="Электронная почта" type="email" autoComplete="username" maxLength={255}
                value={values.email} onChange={event => edit('email', event.target.value)}
                disabled={request.sending} error={request.errors.email} />
            {mustVerifyEmail && (
                <div className={hint}>
                    {user.email_verified_at ? 'Почта подтверждена' : <>
                        <p>Почта не подтверждена</p>
                        <Button type="button" variant="link" className="h-auto px-0 whitespace-normal"
                            disabled={dirty || controls.busy} onClick={() => request.submit('post', route('verification.send'), {})}>
                            Запросить письмо ещё раз
                        </Button>
                        {status === 'verification-link-sent' && <p role="status">Запрос принят. Проверьте почту.</p>}
                    </>}
                </div>
            )}
            <SubmitRow {...request} label="Сохранить данные" disabled={!dirty || controls.busy} />
        </form>
    );
}
