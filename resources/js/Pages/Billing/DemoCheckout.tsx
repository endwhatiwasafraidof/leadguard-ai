import { planLabel } from '@/lib/billing';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import type { BillingPayment } from '@/types/models';

export default function DemoCheckout({ payment }: { payment: Pick<BillingPayment, 'id' | 'amount' | 'currency' | 'status' | 'plan'> }) {
    const form = useForm({});
    return <AuthenticatedLayout><Head title="Демо-оплата" /><div className="mx-auto max-w-lg px-4 py-12"><Card className="gap-6 border bg-zinc-900/70 p-6"><CardHeader className="space-y-3 p-0"><Badge variant="outline">Демо · без списания денег</Badge><CardTitle className="text-2xl">Оплата тарифа {planLabel(payment.plan)}</CardTitle></CardHeader><CardContent className="space-y-5 p-0"><p className="text-3xl font-semibold">{Number(payment.amount).toLocaleString('ru-RU')} ₽</p><p className="text-zinc-400">Подтверждение активирует новую подписку на 30 дней и выдаст квоту выбранного тарифа.</p>{payment.status === 'succeeded' ? <p role="status" className="text-emerald-300">Этот платёж уже подтверждён.</p> : <Button className="w-full px-4" disabled={form.processing} onClick={() => form.post(route('billing.demo.confirm', payment.id))}>{form.processing ? 'Подтверждение…' : 'Подтвердить демо-оплату'}</Button>}<Link href={route('billing.index')} className="block text-sm text-orange-300 underline">Вернуться к тарифам</Link></CardContent></Card></div></AuthenticatedLayout>;
}
