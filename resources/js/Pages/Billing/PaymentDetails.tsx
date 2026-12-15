import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { useRequestError } from '@/hooks/useRequestError';
import type { BillingPlan } from '@/types/models';

export function DemoNotice() {
    return (
        <span className="inline-flex items-center gap-2 rounded-full bg-copper/10 px-3 py-2 text-xs font-medium text-copper">
            <FlaskConical className="size-4" />Демо-режим · без списания денег
        </span>
    );
}

export function PeriodTerms() {
    return (
        <p className="text-sm leading-6 text-ash">
            Как только сервер подтвердит оплату, начнётся новый период на 30 дней с полной квотой.
            Если подписка ещё действует, она завершится сразу. Остаток дней и квоты не переносится.
            Автоматических списаний нет.
        </p>
    );
}

const statuses = new Map([
    ['pending', 'Ожидает оплаты'],
    ['succeeded', 'Оплачен'],
    ['canceled', 'Отменён'],
    ['waiting_for_capture', 'Ожидает подтверждения'],
]);

export function PaymentStatus({ status }: { status: string }) {
    const color = status === 'succeeded' ? 'text-emerald-300 bg-emerald-400/10'
        : status === 'pending' || status === 'waiting_for_capture' ? 'text-copper bg-copper/10'
        : 'text-ash bg-raised';
    return (
        <span className={`inline-block max-w-full rounded-lg px-2.5 py-1 text-xs leading-5 font-medium wrap-anywhere ${color}`}>
            {statuses.get(status) ?? `Неизвестный статус (${status || '—'})`}
        </span>
    );
}

export function usePaymentRequest() {
    const [pending, setPending] = useState<BillingPlan | 'confirm' | null>(null);
    const [error, setError] = useRequestError(pending !== null);
    const alert = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        if (error) {
            setPending(null);
            alert.current?.focus();
        }
    }, [error]);

    // Checkout uses Inertia::location. Keep the lock through navigation, release it on browser Back.
    useEffect(() => {
        function restore(event: PageTransitionEvent) {
            if (event.persisted) setPending(null);
        }
        window.addEventListener('pageshow', restore);
        return () => window.removeEventListener('pageshow', restore);
    }, []);

    function submit(url: string, plan?: BillingPlan) {
        if (pending) return;
        setError('');
        setPending(plan ?? 'confirm');
        router.post(url, plan ? { plan } : {}, {
            // Replace the submitted demo form so Back cannot restore its cached pending state.
            replace: !plan,
            onCancel: () => setPending(null),
            onError: issues => setError(issues.plan || Object.values(issues)[0] || 'Не удалось обработать платёж.'),
        });
    }

    const notice = error && (
        <p ref={alert} role="alert" tabIndex={-1}
            className="scroll-mt-24 rounded-xl bg-red-400/10 p-4 text-sm leading-6 wrap-anywhere text-red-200">
            {error} Перед новой попыткой проверьте историю платежей.
        </p>
    );
    return { pending, submit, notice };
}
