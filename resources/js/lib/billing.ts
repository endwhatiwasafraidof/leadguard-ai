export function planLabel(plan: string | null | undefined): string {
    switch (plan) {
        case 'free': return 'Free';
        case 'pro': return 'Pro';
        case 'business': return 'Business';
        default: return plan || '—';
    }
}

export function amountLabel(amount: string | number, currency: string): string {
    const value = Number(amount).toLocaleString('ru-RU', { maximumFractionDigits: 2 });
    return `${value} ${currency === 'RUB' ? '₽' : currency}`;
}
