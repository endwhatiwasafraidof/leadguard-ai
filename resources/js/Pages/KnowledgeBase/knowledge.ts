import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import type { KnowledgeCategory, KnowledgeItem } from '@/types/models';

export const categories: Record<KnowledgeCategory, string> = {
    pricing: 'Цены и услуги',
    faq: 'Частые вопросы',
    general: 'Общая информация',
};

export const categoryKeys = Object.keys(categories) as KnowledgeCategory[];

export function materialFields({ title, category, content, is_active, sort_order }: KnowledgeItem) {
    return { title, category, content, is_active, sort_order };
}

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
