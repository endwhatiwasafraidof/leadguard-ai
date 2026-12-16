import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import type { PendingVisit } from '@inertiajs/core';
import { useRequestError } from '@/hooks/useRequestError';

export type ProfileControls = {
    busy: boolean;
    setBusy: (busy: boolean) => void;
    allowSubmission: (visit: PendingVisit) => void;
};

export function useProfileRequest({ busy, setBusy, allowSubmission }: ProfileControls) {
    const [sending, setSending] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [success, setSuccess] = useState('');
    const [failure, setFailure] = useRequestError(sending);
    const form = useRef<HTMLFormElement>(null);
    const focusError = useRef(false);

    useEffect(() => {
        if (sending || !focusError.current || (!failure && !Object.keys(errors).length)) return;
        focusError.current = false;
        form.current?.querySelector<HTMLElement>('[aria-invalid="true"], [role="alert"][tabindex]')?.focus();
    }, [sending, errors, failure]);

    function clear(field?: string) {
        setErrors(previous => {
            if (!field) return {};
            const next = { ...previous };
            delete next[field];
            return next;
        });
        setSuccess('');
        setFailure('');
    }

    function submit(method: 'patch' | 'put' | 'delete' | 'post', url: string, data: Record<string, string>,
        message = '', onSaved?: () => void, onDone?: () => void) {
        if (busy) return;
        clear();
        focusError.current = true;
        setSending(true);
        setBusy(true);
        router.visit(url, {
            method, data, preserveScroll: method !== 'delete', preserveState: true,
            onBefore: allowSubmission,
            onError: issues => setErrors(issues),
            onSuccess: () => {
                setSuccess(message);
                onSaved?.();
            },
            onFinish: () => {
                onDone?.();
                setSending(false);
                setBusy(false);
            },
        });
    }

    return { form, sending, errors, success, failure, clear, submit };
}
