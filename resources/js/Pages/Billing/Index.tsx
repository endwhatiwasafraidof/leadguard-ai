import { Head, router, useForm, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import type { PageProps } from '@/types';
import type { BillingPayment, BillingPlan, Paginated, Tariff } from '@/types/models';

const statusLabels: Record<string, string> = { pending: 'Ожидает оплаты', succeeded: 'Оплачен', canceled: 'Отменён', waiting_for_capture: 'Ожидает подтверждения' };

export default function Index({ plans, payments, driver }: { plans: Record<BillingPlan, Tariff>; payments: Paginated<BillingPayment>; driver: string }) {
    const { subscription, workspace } = usePage<PageProps>().props;
    const form = useForm<{ plan: BillingPlan }>({ plan: 'pro' });
    function checkout(plan: BillingPlan) {
        form.transform(() => ({ plan }));
        form.post(route('billing.checkout'));
    }

    return <AuthenticatedLayout>
        <Head title="Тарифы и оплата" />
        <div className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
            <header><h1 className="text-3xl font-semibold">Тарифы и оплата</h1><p className="mt-2 text-zinc-400">Квота входящих лидов для {workspace?.name}</p></header>
            {driver === 'demo' && <p className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200">Демо-режим: списания денег не происходит.</p>}
            <Card className="gap-4 border bg-zinc-900/70 p-6"><CardHeader className="p-0"><CardTitle>Текущий тариф: {subscription ? planLabel(subscription.plan) : 'нет активной подписки'}</CardTitle></CardHeader><CardContent className="space-y-3 p-0">
                <p>Использовано лидов: {subscription?.leads_used ?? 0} / {subscription?.leads_limit ?? 0}</p>
                <QuotaProgress used={subscription?.leads_used ?? 0} limit={subscription?.leads_limit ?? 0} />
                <p className="text-sm text-zinc-400">{subscription?.ends_at ? `Действует до ${new Date(subscription.ends_at).toLocaleDateString('ru-RU')}` : 'Срок окончания не задан'}</p>
            </CardContent></Card>
            {form.errors.plan && <p role="alert" className="text-sm text-red-300">{form.errors.plan}</p>}
            <div className="grid gap-4 md:grid-cols-3">{(Object.keys(plans) as BillingPlan[]).map((key) => <Card key={key} className="gap-5 border bg-zinc-900/70 p-6 shadow-xs">
                <CardHeader className="space-y-3 p-0"><div className="flex items-center justify-between"><CardTitle className="text-xl">{plans[key].name}</CardTitle>{subscription?.plan === key && <Badge variant="outline">Текущий</Badge>}</div><p className="text-3xl font-semibold">{plans[key].price.toLocaleString('ru-RU')} ₽ <span className="text-sm font-normal text-zinc-400">/ мес</span></p></CardHeader>
                <CardContent className="space-y-4 p-0"><p>{plans[key].leads_limit.toLocaleString('ru-RU')} лидов</p><p className="text-sm text-zinc-400">{key === 'free' ? 'Базовый тариф при регистрации.' : 'Новая квота на 30 дней с момента оплаты. Автосписания отключены.'}</p><Button className="w-full px-4" disabled={key === 'free' || form.processing} onClick={() => checkout(key)}>{key === 'free' ? 'Бесплатный тариф' : form.processing ? 'Создание платежа…' : subscription?.plan === key ? 'Оплатить новый период' : 'Выбрать тариф'}</Button></CardContent>
            </Card>)}</div>
            <Card className="border bg-zinc-900/70 p-0"><CardHeader className="p-5"><CardTitle>История платежей</CardTitle></CardHeader><Table><TableHeader><TableRow><TableHead>Дата</TableHead><TableHead>Тариф</TableHead><TableHead>Сумма</TableHead><TableHead>Статус</TableHead></TableRow></TableHeader><TableBody>{payments.data.map((payment) => <TableRow key={payment.id}><TableCell>{new Date(payment.created_at).toLocaleString('ru-RU')}</TableCell><TableCell>{planLabel(payment.plan)}</TableCell><TableCell>{Number(payment.amount).toLocaleString('ru-RU')} {payment.currency}</TableCell><TableCell><Badge variant="outline">{statusLabels[payment.status] ?? payment.status}</Badge></TableCell></TableRow>)}{!payments.data.length && <TableRow><TableCell colSpan={4} className="py-12 text-center text-zinc-400">Платежей пока нет</TableCell></TableRow>}</TableBody></Table>
                <div className="flex items-center justify-between border-t p-4 text-sm"><span>Страница {payments.current_page} из {payments.last_page}</span><div className="flex gap-2"><Button variant="outline" className="px-3" disabled={!payments.prev_page_url} onClick={() => payments.prev_page_url && router.get(payments.prev_page_url)}>Назад</Button><Button variant="outline" className="px-3" disabled={!payments.next_page_url} onClick={() => payments.next_page_url && router.get(payments.next_page_url)}>Далее</Button></div></div>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
import { planLabel } from '@/lib/billing';
import { QuotaProgress } from '@/Components/QuotaProgress';
