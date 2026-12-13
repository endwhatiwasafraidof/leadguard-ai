import { AuthField, AuthNotice, AuthSubmit } from '@/Components/AuthFields';
import Checkbox from '@/Components/Checkbox';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function Login({ status, canResetPassword }: { status?: string | null; canResetPassword: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) return;
        post(route('login'), { onFinish: () => reset('password') });
    }

    return (
        <GuestLayout title="Вход в кабинет" description="Введите почту и пароль, чтобы перейти к заявкам вашей компании."
            footer={<>Нет аккаунта? <Link href={route('register')} className="font-medium text-copper hover:underline">Создать аккаунт</Link></>}>
            <AuthNotice message={status} />
            <form method="post" onSubmit={submit} className="space-y-5">
                <AuthField name="email" label="Электронная почта" type="email" autoComplete="username"
                    value={data.email} onChange={event => setData('email', event.target.value)}
                    placeholder="name@company.ru" disabled={processing} error={errors.email} />
                <AuthField name="password" label="Пароль" type="password" autoComplete="current-password"
                    value={data.password} onChange={event => setData('password', event.target.value)}
                    disabled={processing} error={errors.password} />
                <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                    <label className="flex min-h-8 cursor-pointer items-center gap-2 text-ash">
                        <Checkbox name="remember" checked={data.remember} disabled={processing}
                            className="size-4 border-[#85817b]! bg-graphite checked:bg-[#bf571f] disabled:opacity-50"
                            onChange={event => setData('remember', event.target.checked)} />
                        Запомнить меня
                    </label>
                    {canResetPassword && <Link href={route('password.request')} className="py-1 font-medium text-copper hover:underline">Забыли пароль?</Link>}
                </div>
                <AuthSubmit label="Войти" pending="Входим…" processing={processing} />
            </form>
        </GuestLayout>
    );
}
