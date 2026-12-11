export function planLabel(plan: string | null | undefined): string {
    return ({ free: 'Free', pro: 'Pro', business: 'Business' } as Record<string, string>)[plan ?? ''] ?? plan ?? '—';
}
