import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ReceiptText } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useRequestError } from '@/hooks/useRequestError';
import { amountLabel, planLabel } from '@/lib/billing';
import type { BillingPayment, Paginated } from '@/types/models';
import { PaymentStatus } from './PaymentDetails';

const columns = 'grid grid-cols-2 items-center gap-3 px-5 py-4 sm:grid-cols-[1.2fr_1fr_1fr_1.4fr] sm:px-6';

export function PaymentHistory({ payments, disabled }: { payments: Paginated<BillingPayment>; disabled: boolean }) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useRequestError(loading);
    const heading = useRef<HTMLHeadingElement>(null);
    const unavailable = loading || disabled;

    function load(url: string | null) {
        if (!url || unavailable) return;
        setError('');
        setLoading(true);
        router.get(url, {}, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => requestAnimationFrame(() => {
                heading.current?.focus();
                heading.current?.scrollIntoView();
            }),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <section aria-busy={loading}>
            <h2 ref={heading} tabIndex={-1} className="mb-4 scroll-mt-24 text-xl font-semibold tracking-tight">История платежей</h2>
            <div className="rounded-2xl border bg-panel text-sm">
                {payments.data.length ? (
                    <>
                        <div aria-hidden className={`${columns} hidden border-b text-xs text-ash sm:grid`}>
                            <span>Дата создания</span><span>Тариф</span><span>Сумма</span><span className="text-right">Статус</span>
                        </div>
                        <ul className="divide-y tabular-nums">
                            {payments.data.map(payment => (
                                <li key={payment.id} className={columns}>
                                    <time dateTime={payment.created_at} className="text-xs text-ash sm:text-sm">
                                        <span className="sr-only">Дата создания </span>
                                        {new Date(payment.created_at).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' })}
                                    </time>
                                    <span className="row-start-2 font-medium sm:row-auto">
                                        <span className="sr-only">Тариф </span>{planLabel(payment.plan)}
                                    </span>
                                    <span className="text-right font-medium sm:text-left">
                                        <span className="sr-only">Сумма </span>{amountLabel(payment.amount, payment.currency)}
                                    </span>
                                    <div className="text-right"><PaymentStatus status={payment.status} /></div>
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <div className="grid justify-items-center gap-3 p-8 text-ash">
                        <ReceiptText className="size-6" />
                        {payments.total === 0 ? 'Платежей пока нет' : 'На этой странице нет платежей'}
                    </div>
                )}
                {error && <p role="alert" className="px-5 py-3 text-red-200">{error}</p>}
                {payments.current_page > payments.last_page ? (
                    <Button className="m-4" disabled={unavailable} onClick={() => load(route('billing.index'))}>К первой странице</Button>
                ) : payments.last_page > 1 && (
                    <nav aria-label="Страницы платежей" className="flex flex-wrap items-center justify-between gap-3 border-t p-4 sm:px-6">
                        <span className="text-ash">Страница {payments.current_page} из {payments.last_page}</span>
                        <div className="flex gap-2">
                            <Button variant="outline" size="lg" disabled={unavailable || !payments.prev_page_url}
                                onClick={() => load(payments.prev_page_url)}><ArrowLeft />Назад</Button>
                            <Button variant="outline" size="lg" disabled={unavailable || !payments.next_page_url}
                                onClick={() => load(payments.next_page_url)}>Далее<ArrowRight /></Button>
                        </div>
                    </nav>
                )}
            </div>
        </section>
    );
}
