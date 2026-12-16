import { Head, usePage } from '@inertiajs/react';
import { ArrowRight, CalendarDays, Clock3, Loader2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { QuotaProgress } from '@/Components/QuotaProgress';
import { Button } from '@/Components/ui/button';
import { amountLabel, planLabel } from '@/lib/billing';
import type { BillingPayment, BillingPlan, Paginated, Tariff } from '@/types/models';
import { DemoNotice, PeriodTerms, usePaymentRequest } from './PaymentDetails';
import { PaymentHistory } from './PaymentHistory';

type BillingProps = {
    plans: Record<BillingPlan, Tariff>;
    payments: Paginated<BillingPayment>;
    driver: 'demo' | 'yookassa' | null;
    expiredPeriod: { plan: string; ends_at: string } | null;
};

function periodEnd(date: string) {
    return new Date(date).toLocaleString('ru-RU', { dateStyle: 'long', timeStyle: 'short' });
}

function CurrentPeriod({ expiredPeriod }: Pick<BillingProps, 'expiredPeriod'>) {
    // Shared subscription is already filtered by the server's clock, status and start date.
    const { subscription } = usePage().props;
    if (!subscription) {
        return (
            <section className="rounded-2xl border bg-panel p-5 sm:p-6">
                <h2 className="text-xl font-semibold">{expiredPeriod ? 'Срок подписки истёк' : 'Нет активной подписки'}</h2>
                <p className="mt-2 text-sm leading-6 text-ash">
                    {expiredPeriod && <>Период {planLabel(expiredPeriod.plan)} закончился {periodEnd(expiredPeriod.ends_at)}. </>}
                    Для приёма новых заявок выберите платный тариф.
                </p>
            </section>
        );
    }

    const { leads_used: used, leads_limit: limit, ends_at: end } = subscription;
    const remaining = Math.max(0, limit - used);
    return (
        <section className="grid items-center gap-5 rounded-2xl border bg-panel p-5 sm:p-6 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <div>
                <h2 className="text-sm text-ash">Текущий тариф</h2>
                <div className="mt-1 flex flex-wrap items-center gap-3">
                    <strong className="text-3xl font-semibold tracking-tight">{planLabel(subscription.plan)}</strong>
                    <span className="rounded-lg bg-emerald-400/10 px-2 py-1 text-xs font-medium text-emerald-300">Активен</span>
                </div>
                <p className="mt-3 flex items-center gap-2 text-sm text-ash">
                    <CalendarDays className="size-4 shrink-0" />
                    {end ? `До ${periodEnd(end)}` : 'Срок окончания не задан'}
                </p>
            </div>
            <div className="space-y-3 border-t pt-5 tabular-nums md:border-t-0 md:border-l md:pt-0 md:pl-6">
                <div className="flex flex-wrap items-baseline justify-between gap-1">
                    <p className="text-sm text-ash">Использовано лидов</p>
                    <p className="text-xl font-semibold">{used.toLocaleString('ru-RU')} <span className="text-base font-normal text-ash">из {limit.toLocaleString('ru-RU')}</span></p>
                </div>
                <QuotaProgress used={used} limit={limit} />
                {remaining > 0
                    ? <p className="text-sm text-ash">Осталось лидов <strong className="ml-1 font-medium text-white">{remaining.toLocaleString('ru-RU')}</strong></p>
                    : <p className="text-sm text-copper">Квота исчерпана. Для новых заявок нужен новый период.</p>}
            </div>
        </section>
    );
}

export default function Index({ plans, payments, driver, expiredPeriod }: BillingProps) {
    const { subscription } = usePage().props;
    const { pending, submit, notice } = usePaymentRequest();

    return (
        <AuthenticatedLayout>
            <Head title="Тарифы и оплата" />
            <div className="mx-auto max-w-[1392px] space-y-7 px-4 py-6 wrap-anywhere sm:space-y-8 sm:px-7 sm:py-9 xl:px-10">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-[1.7rem] font-semibold tracking-tight sm:text-4xl">Тарифы и оплата</h1>
                    {driver === 'demo' && <DemoNotice />}
                </header>
                <CurrentPeriod expiredPeriod={expiredPeriod} />

                <section className="space-y-4">
                    <h2 className="text-xl font-semibold tracking-tight">Выбор тарифа</h2>
                    <div className="flex items-start gap-3">
                        <Clock3 className="mt-1 size-4 shrink-0 text-copper" />
                        <PeriodTerms />
                    </div>
                    {!driver && <p role="status" className="text-sm text-copper">Оплата временно недоступна.</p>}
                    {driver === 'yookassa' && <p className="text-sm leading-6 text-ash">
                        Оплата откроется в ЮKassa. После возврата проверьте историю платежей.
                        Статус «Оплачен» появится после проверки платежа сервером.
                    </p>}
                    {notice}
                    <div className="grid gap-3 md:grid-cols-3 xl:gap-5">
                        {(Object.keys(plans) as BillingPlan[]).map(key => {
                            const plan = plans[key];
                            const current = subscription?.plan === key;
                            const processing = pending === key;
                            return (
                                <article key={key} className={`flex min-w-0 flex-col rounded-2xl border bg-panel p-5 xl:p-6 ${current ? 'border-copper/60' : ''}`}>
                                    <div className="flex min-h-7 flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-lg font-semibold">{plan.name}</h3>
                                        {current && <span className="text-xs font-medium text-copper">Текущий</span>}
                                    </div>
                                    <p className="mt-4 text-3xl font-semibold tracking-tight tabular-nums">
                                        {amountLabel(plan.price, 'RUB')}
                                        {key !== 'free' && <span className="ml-2 inline-block text-sm font-normal tracking-normal text-ash">за 30 дней</span>}
                                    </p>
                                    <p className="mt-2 mb-6 text-sm text-ash">{plan.leads_limit.toLocaleString('ru-RU')} лидов</p>
                                    {key === 'free' ? (
                                        <p className="mt-auto flex min-h-11 items-center border-t pt-2 text-sm text-ash">Доступен при регистрации</p>
                                    ) : (
                                        <Button disabled={!driver || pending !== null} aria-busy={processing}
                                            className="mt-auto h-auto min-h-11 py-2 whitespace-normal"
                                            onClick={() => submit(route('billing.checkout'), key)}>
                                            {processing ? <><Loader2 className="motion-safe:animate-spin" />Создаём платёж…</>
                                                : <>{current ? 'Оплатить новый период' : `Выбрать ${plan.name}`}<ArrowRight /></>}
                                        </Button>
                                    )}
                                </article>
                            );
                        })}
                    </div>
                </section>

                <PaymentHistory payments={payments} disabled={pending !== null} />
            </div>
        </AuthenticatedLayout>
    );
}
