import { AuthField, AuthNotice, AuthSubmit } from '@/Components/AuthFields';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function ForgotPassword({ status }: { status?: string | null }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!processing) post(route('password.email'));
    }

    return (
        <GuestLayout title="Восстановление пароля" description="Укажите почту аккаунта, чтобы запросить ссылку для смены пароля."
            footer={<Link href={route('login')} className="font-medium text-copper hover:underline">Вернуться ко входу</Link>}>
            <AuthNotice message={status} />
            <form method="post" onSubmit={submit} className="space-y-5">
                <AuthField name="email" label="Электронная почта" type="email" autoComplete="email"
                    value={data.email} onChange={event => setData('email', event.target.value)}
                    placeholder="name@company.ru" disabled={processing} error={errors.email} />
                <AuthSubmit label="Запросить ссылку" pending="Запрашиваем ссылку…" processing={processing} />
            </form>
        </GuestLayout>
    );
}
