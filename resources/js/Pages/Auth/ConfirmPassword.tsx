import { AuthField, AuthSubmit } from '@/Components/AuthFields';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) return;
        post(route('password.confirm'), { onFinish: () => reset('password') });
    }

    return (
        <GuestLayout title="Подтвердите пароль" description="Для продолжения введите текущий пароль от вашего аккаунта."
            footer={<Link href={route('dashboard')} className="font-medium text-copper hover:underline">Вернуться в кабинет</Link>}>
            <form method="post" onSubmit={submit} className="space-y-5">
                <AuthField name="password" label="Текущий пароль" type="password" autoComplete="current-password"
                    value={data.password} onChange={event => setData('password', event.target.value)}
                    disabled={processing} error={errors.password} />
                <AuthSubmit label="Подтвердить" pending="Проверяем пароль…" processing={processing} />
            </form>
        </GuestLayout>
    );
}
