import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Loader2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { amountLabel, planLabel } from '@/lib/billing';
import type { BillingPayment } from '@/types/models';
import { DemoNotice, PaymentStatus, PeriodTerms, usePaymentRequest } from './PaymentDetails';

type CheckoutProps = {
    payment: Pick<BillingPayment, 'id' | 'amount' | 'currency' | 'status' | 'plan'>;
    canConfirm: boolean;
};

export default function DemoCheckout({ payment, canConfirm }: CheckoutProps) {
    const { pending, submit, notice } = usePaymentRequest();
    return (
        <AuthenticatedLayout>
            <Head title="Демо-оплата" />
            <div className="mx-auto max-w-xl px-4 py-6 wrap-anywhere sm:py-12">
                <Link href={route('billing.index')} className="mb-5 inline-flex min-h-10 items-center gap-2 text-sm text-ash hover:text-white">
                    <ArrowLeft className="size-4" />Вернуться к тарифам
                </Link>
                <section className="space-y-6 rounded-2xl border bg-panel p-5 sm:p-8">
                    <header>
                        <DemoNotice />
                        <h1 className="mt-4 text-2xl font-semibold tracking-tight sm:text-3xl">Демо-оплата</h1>
                    </header>
                    <dl className="space-y-4 border-y py-5 text-sm">
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-ash">Тариф</dt><dd className="text-lg font-semibold">{planLabel(payment.plan)}</dd>
                        </div>
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-ash">Статус</dt><dd className="min-w-0 text-right"><PaymentStatus status={payment.status} /></dd>
                        </div>
                        <div className="flex items-baseline justify-between gap-4">
                            <dt className="text-ash">Сумма</dt><dd className="text-2xl font-semibold tracking-tight">{amountLabel(payment.amount, payment.currency)}</dd>
                        </div>
                    </dl>
                    {payment.status === 'succeeded' ? (
                        <p role="status" className="flex items-center gap-2 text-sm text-emerald-300">
                            <CheckCircle2 className="size-5 shrink-0" />Этот платёж уже подтверждён.
                        </p>
                    ) : canConfirm ? (
                        <>
                            <div className="space-y-2">
                                <h2 className="font-semibold">Что изменится в демо-кабинете</h2>
                                <PeriodTerms />
                            </div>
                            {notice}
                            <Button className="h-auto min-h-11 w-full py-3 whitespace-normal" disabled={!!pending}
                                onClick={() => submit(route('billing.demo.confirm', payment.id))}>
                                {pending ? <><Loader2 className="motion-safe:animate-spin" />Подтверждаем…</> : 'Подтвердить демо-оплату'}
                            </Button>
                        </>
                    ) : <p role="alert" className="text-sm text-red-200">Этот платёж нельзя подтвердить. Вернитесь к тарифам.</p>}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
