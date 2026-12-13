import type { LeadTemperature } from '@/types/models';
import { cn } from '@/lib/utils';

export const temperatures = {
    hot: { name: 'Горячий', filter: 'Горячие', color: 'text-copper' },
    warm: { name: 'Тёплый', filter: 'Тёплые', color: 'text-[#ebcb79]' },
    cold: { name: 'Холодный', filter: 'Холодные', color: 'text-[#93c2e0]' },
    spam: { name: 'Спам', filter: 'Спам', color: 'text-ash' },
} satisfies Record<LeadTemperature, { name: string; filter: string; color: string }>;

export function LeadSignal({ temperature, score }: { temperature: LeadTemperature; score: number }) {
    const { color, name } = temperatures[temperature];
    return (
        <span className={cn('inline-flex items-center gap-2.5 text-sm font-medium', color)}>
            <span className="relative grid size-10 shrink-0 place-items-center text-[13px] font-semibold tabular-nums">
                <svg className="absolute inset-0 size-full -rotate-90" viewBox="0 0 40 40" fill="none" strokeWidth="2.5" aria-hidden>
                    <circle cx="20" cy="20" r="17" stroke="currentColor" opacity=".16" />
                    <circle cx="20" cy="20" r="17" stroke="currentColor" strokeLinecap="round" pathLength="100" strokeDasharray={`${score} 100`} />
                </svg>
                <span className="sr-only">Скоринг </span>{score}<span className="sr-only"> из 100.</span>
            </span>
            {name}
        </span>
    );
}

export function Initials({ name }: { name: string }) {
    const letters = name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();
    return <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-full bg-[#38332e] text-[13px] font-semibold text-[#f3cdb1]">{letters || '—'}</span>;
}
