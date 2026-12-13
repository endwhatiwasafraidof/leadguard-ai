import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowRight, ArrowUpRight, BellRing, BookOpen, Check, Copy, ListChecks, Send } from 'lucide-react';
import { ApplicationLogo } from '@/Components/ApplicationLogo';
import { SignalDemo } from '@/Components/SignalDemo';
import { Button, buttonVariants } from '@/Components/ui/button';
import type { BillingPlan, Tariff } from '@/types/models';

type WelcomeProps = { canLogin: boolean; canRegister: boolean; plans: Record<BillingPlan, Tariff> };

const path = [
    { icon: Send, title: 'Сообщение', text: 'Клиент пишет в Telegram. Бот принимает обращение и сохраняет переписку.' },
    { icon: BookOpen, title: 'База знаний', text: 'Вы задаёте цены, условия и ответы на вопросы. Бот использует только активные записи вашей компании.' },
    { icon: ListChecks, title: 'Квалификация', text: 'В карточке собираются контакты, бюджет и резюме диалога. Оценка от 0 до 100 помогает выбрать, кому ответить первым.' },
    { icon: BellRing, title: 'Передача менеджеру', text: 'Если заявка подходит, бот отправляет карточку в настроенный Telegram-чат менеджера.' },
];

const demoAccount = { email: 'owner@leadguard.demo', password: 'password' };

export default function Welcome({ canLogin, canRegister, plans }: WelcomeProps) {
    const signedIn = Boolean(usePage().props.auth.user);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    const [copy, setCopy] = useState<'idle' | 'copied' | 'failed'>('idle');

    function openDemo() {
        if (busy) return;
        setBusy(true);
        setError(false);
        router.post(route('login'), demoAccount, {
            preserveScroll: true,
            onError: () => setError(true),
            onFinish: () => setBusy(false),
        });
    }

    async function copyCredentials() {
        try {
            await navigator.clipboard.writeText(demoAccount.email + '\n' + demoAccount.password);
            setCopy('copied');
        } catch { setCopy('failed'); }
    }

    const demoLink = signedIn
        ? <Link className={buttonVariants({ className: 'h-12 px-5' })} href={route('dashboard')}>Открыть входящие <ArrowRight /></Link>
        : canLogin && <Button className="h-12 gap-3 px-5 text-[15px] font-semibold" onClick={openDemo} disabled={busy}>
            {busy ? 'Входим…' : 'Открыть демо-кабинет'}<ArrowUpRight />
        </Button>;
    const feedback = error && <p role="alert" className="mt-3 text-sm text-red-300">Демо-вход недоступен. Попробуйте войти в свой аккаунт.</p>;

    return (
        <div className="signal min-h-dvh bg-graphite text-[#f6f4ee] selection:bg-copper/30">
            <Head title="Квалификация заявок в Telegram" />
            <a href="#main" className="sr-only focus:not-sr-only">Перейти к содержимому</a>
            <header className="border-b">
                <nav aria-label="Основная навигация" className="mx-auto flex h-17 max-w-[1320px] items-center justify-between gap-3 px-4 sm:h-20 sm:px-8 lg:px-12">
                    <Link href="/" aria-label="LeadGuard AI"><ApplicationLogo variant="dark" className="w-34 sm:w-44" /></Link>
                    <div className="hidden items-center gap-8 text-sm text-ash lg:flex">
                        <a className="hover:text-white" href="#analysis">Разбор заявки</a>
                        <a className="hover:text-white" href="#pipeline">Как это работает</a>
                        <a className="hover:text-white" href="#plans">Тарифы</a>
                    </div>
                    <div className="flex items-center gap-3 text-sm font-medium sm:gap-6">
                        {signedIn ? <Link href={route('dashboard')} className="flex items-center gap-2">В кабинет <ArrowUpRight className="size-4" /></Link>
                            : <>
                                {canLogin && <Link className="hover:text-copper" href={route('login')}>Войти</Link>}
                                {canRegister && <Link href={route('register')} className="rounded-lg bg-[#efeee9] px-3 py-2 text-xs text-graphite transition-colors hover:bg-white sm:px-4 sm:text-sm">
                                    <span className="sm:hidden">Регистрация</span><span className="hidden sm:inline">Создать аккаунт</span>
                                </Link>}
                            </>}
                    </div>
                </nav>
            </header>
            <main id="main">
                <div className="mx-auto grid max-w-[1320px] items-center gap-10 px-4 py-12 sm:px-8 sm:py-16 lg:grid-cols-[1fr_1.04fr] lg:gap-14 lg:px-12 lg:py-20 xl:gap-20">
                    <section>
                        <div className="flex items-center gap-3 text-sm font-medium text-copper"><Send className="size-4" />Заявки из Telegram</div>
                        <h1 className="mt-6 text-[clamp(2.45rem,10vw,4.75rem)] leading-[1.035] font-semibold tracking-[-0.06em] lg:text-[clamp(3rem,5.25vw,4.5rem)]">
                            Первый ответ —<br />уже начало<br /><span className="text-copper">сделки.</span>
                        </h1>
                        <p className="mt-6 max-w-[29rem] text-base leading-relaxed text-ash sm:text-lg">
                            Бот отвечает по базе знаний компании, собирает контакты и бюджет, а подходящие заявки передаёт менеджеру.
                        </p>
                        <div className="mt-8 flex flex-wrap items-center gap-x-6 gap-y-4">
                            {demoLink}
                            <a className="inline-flex items-center gap-2 text-sm font-medium hover:text-copper" href="#analysis">Разбор заявки <ArrowDown className="size-4 lg:-rotate-90" /></a>
                        </div>
                        {feedback}
                    </section>
                    <SignalDemo />
                </div>
                <section id="pipeline" className="border-y bg-panel">
                    <div className="mx-auto max-w-[1320px] px-4 py-12 sm:px-8 lg:px-12 lg:py-16">
                        <h2 className="text-3xl font-semibold tracking-tight sm:text-4xl">Как это работает</h2>
                        <ol className="mt-9 grid grid-cols-[2.5rem_1fr] gap-x-4 sm:grid-cols-[repeat(4,2.5rem_1fr)]">
                            {path.map(({ icon: Icon, title, text }, index) => (
                                <li key={title} className="col-span-2 grid grid-cols-subgrid grid-rows-[2.5rem_1fr] sm:row-span-2 sm:grid-rows-subgrid">
                                    <div data-pipeline-icon className="grid size-10 place-items-center text-copper">
                                        <Icon className="size-5" aria-hidden />
                                    </div>
                                    <div className="row-span-2 pb-8 sm:col-span-2 sm:row-span-1 sm:row-start-2 sm:pt-4 sm:pr-6 sm:pb-0">
                                        <h3 className="text-lg font-medium">{title}</h3>
                                        <p className="mt-2 text-sm leading-6 text-ash">{text}</p>
                                    </div>
                                    {index < path.length - 1 && <div data-pipeline-connector aria-hidden className="col-start-1 row-start-2 flex justify-center py-3 sm:col-start-2 sm:row-start-1 sm:items-center sm:px-4 sm:py-0">
                                        <span className="w-px bg-line sm:h-px sm:w-full" />
                                    </div>}
                                </li>
                            ))}
                        </ol>
                    </div>
                </section>
                <section id="plans" className="mx-auto max-w-[1320px] px-4 py-14 sm:px-8 lg:px-12 lg:py-20">
                    <h2 className="text-3xl font-semibold tracking-tight sm:text-4xl">Тарифы</h2>
                    <p className="mt-4 max-w-2xl leading-7 text-ash">Квота расходуется на новых лидов. В платных тарифах оплата открывает 30 дней с новой квотой. Автопродления нет.</p>
                    <div className="mt-8 grid gap-4 sm:grid-cols-3">
                        {Object.values(plans).map(plan => (
                            <article key={plan.name} className="rounded-xl bg-panel p-6">
                                <h3 className="font-medium text-ash">{plan.name}</h3>
                                <p className="my-3 text-3xl font-semibold tabular-nums">{plan.price.toLocaleString('ru-RU')} ₽</p>
                                <p className="text-sm text-ash">До {plan.leads_limit.toLocaleString('ru-RU')} лидов</p>
                            </article>
                        ))}
                    </div>
                    {!signedIn && canLogin && <div id="demo" className="mt-12 flex flex-wrap items-center justify-between gap-6 border-t pt-10">
                        <div>
                            <h2 className="text-xl font-medium">Демо-кабинет</h2>
                            <div className="mt-2 flex flex-wrap items-center gap-2 text-sm text-ash">
                                <span>{demoAccount.email}</span><span> / {demoAccount.password}</span>
                                <Button size="icon-sm" variant="ghost" aria-label="Скопировать данные для входа" onClick={copyCredentials}>
                                    {copy === 'copied' ? <Check /> : <Copy />}
                                </Button>
                                <span role="status">{copy === 'copied' ? 'Скопировано' : copy === 'failed' ? 'Скопируйте данные вручную' : ''}</span>
                            </div>
                        </div>
                        <div>{demoLink}{feedback}</div>
                    </div>}
                </section>
            </main>
        </div>
    );
}
