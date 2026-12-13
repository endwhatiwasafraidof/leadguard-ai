import { AuthField, AuthSubmit } from '@/Components/AuthFields';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { authMessage } from '@/lib/authMessages';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function ResetPassword({ token, email }: { token: string; email: string | null }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) return;
        post(route('password.store'), { onFinish: () => reset('password', 'password_confirmation') });
    }

    return (
        <GuestLayout title="Новый пароль" description="Проверьте адрес почты и дважды введите новый пароль для входа."
            footer={<Link href={route('password.request')} className="font-medium text-copper hover:underline">Запросить новую ссылку</Link>}>
            {errors.token && <p role="alert" className="mb-4 text-sm text-red-300">{authMessage(errors.token)}</p>}
            <form method="post" onSubmit={submit} className="space-y-5">
                <AuthField name="email" label="Электронная почта" type="email" autoComplete="username"
                    value={data.email} onChange={event => setData('email', event.target.value)}
                    disabled={processing} error={errors.email} />
                <AuthField name="password" label="Новый пароль" type="password" autoComplete="new-password"
                    value={data.password} onChange={event => setData('password', event.target.value)}
                    disabled={processing} error={errors.password} />
                <AuthField name="password_confirmation" label="Повторите новый пароль" type="password" autoComplete="new-password"
                    value={data.password_confirmation} onChange={event => setData('password_confirmation', event.target.value)}
                    disabled={processing} error={errors.password_confirmation} />
                <AuthSubmit label="Сохранить пароль" pending="Сохраняем пароль…" processing={processing} />
            </form>
        </GuestLayout>
    );
}
