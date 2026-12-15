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
