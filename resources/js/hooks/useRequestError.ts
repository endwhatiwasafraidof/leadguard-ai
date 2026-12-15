import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';

// Validation errors arrive through onError. Network and non-Inertia responses
// have separate events in Inertia 2 and must leave the current form in place.
export function useRequestError(busy: boolean) {
    const [error, setError] = useState('');
    useEffect(() => {
        if (!busy) return;
        const stopInvalid = router.on('invalid', event => {
            event.preventDefault();
            setError('Сервер не смог выполнить запрос. Попробуйте ещё раз.');
        });
        const stopException = router.on('exception', event => {
            event.preventDefault();
            setError('Не удалось получить ответ. Проверьте соединение и повторите попытку.');
        });
        return () => { stopInvalid(); stopException(); };
    }, [busy]);
    return [error, setError] as const;
}
