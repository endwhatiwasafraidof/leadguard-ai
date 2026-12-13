import { AuthNotice, AuthSubmit } from '@/Components/AuthFields';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { useForm } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import type { FormEvent } from 'react';

export default function VerifyEmail({ status }: { status?: string | null }) {
    const resend = useForm({});
    const logout = useForm({});
    const busy = resend.processing || logout.processing;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!busy) resend.post(route('verification.send'));
    }

    return (
        <GuestLayout title="Подтвердите почту"
            description="Откройте письмо и перейдите по ссылке подтверждения. Если письма нет, проверьте папку «Спам» или запросите новую ссылку."
            footer={
                <button type="button" disabled={busy} onClick={() => logout.post(route('logout'))}
                    className="inline-flex min-h-9 items-center gap-2 rounded font-medium hover:text-white disabled:opacity-50">
                    <LogOut aria-hidden className="size-4" />{logout.processing ? 'Выходим…' : 'Выйти'}
                </button>
            }>
            {status === 'verification-link-sent' && <AuthNotice message="Запрос на повторную отправку принят. Проверьте почту, указанную при регистрации." />}
            <form method="post" onSubmit={submit}>
                <fieldset disabled={logout.processing} className="min-w-0">
                    <AuthSubmit label="Отправить письмо повторно" pending="Запрашиваем письмо…" processing={resend.processing} />
                </fieldset>
            </form>
        </GuestLayout>
    );
}
