import { AuthField, AuthSubmit } from '@/Components/AuthFields';
import { GuestLayout } from '@/Layouts/GuestLayout';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({
        company_name: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing) return;
        post(route('register'), { onFinish: () => reset('password', 'password_confirmation') });
    }

    return (
        <GuestLayout title="Создание аккаунта" description="Укажите данные компании и владельца. После регистрации откроется рабочее пространство."
            footer={<>Уже есть аккаунт? <Link href={route('login')} className="font-medium text-copper hover:underline">Войти</Link></>}>
            <form method="post" onSubmit={submit} className="space-y-4">
                <AuthField name="company_name" label="Название компании" autoComplete="organization"
                    value={data.company_name} onChange={event => setData('company_name', event.target.value)}
                    disabled={processing} error={errors.company_name} />
                <AuthField name="name" label="Ваше имя" autoComplete="name"
                    value={data.name} onChange={event => setData('name', event.target.value)}
                    disabled={processing} error={errors.name} />
                <AuthField name="email" label="Рабочая почта" type="email" autoComplete="username"
                    value={data.email} onChange={event => setData('email', event.target.value)}
                    placeholder="name@company.ru" disabled={processing} error={errors.email} />
                <AuthField name="password" label="Пароль" type="password" autoComplete="new-password"
                    value={data.password} onChange={event => setData('password', event.target.value)}
                    disabled={processing} error={errors.password} />
                <AuthField name="password_confirmation" label="Повторите пароль" type="password" autoComplete="new-password"
                    value={data.password_confirmation} onChange={event => setData('password_confirmation', event.target.value)}
                    disabled={processing} error={errors.password_confirmation} />
                <AuthSubmit label="Создать аккаунт" pending="Создаём аккаунт…" processing={processing} />
            </form>
        </GuestLayout>
    );
}
