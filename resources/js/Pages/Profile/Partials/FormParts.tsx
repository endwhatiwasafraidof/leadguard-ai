import { Loader2, type LucideIcon } from 'lucide-react';
import { Button } from '@/Components/ui/button';

export const panel = 'min-w-0 space-y-5 rounded-2xl border bg-panel p-5 sm:p-6';
export const hint = 'text-sm leading-6 text-ash';

export function SectionTitle({ icon: Icon, text }: { icon: LucideIcon; text: string }) {
    return (
        <h2 className="flex items-center gap-3 text-xl font-semibold tracking-tight">
            <Icon className="size-5 shrink-0 text-copper" />{text}
        </h2>
    );
}

export function SubmitRow({ disabled, sending, success, failure, label }: {
    disabled: boolean; sending: boolean; success: string; failure: string; label: string;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <Button className="h-auto min-h-11 max-w-full px-4 py-2 whitespace-normal" disabled={disabled} type="submit">
                {sending ? <><Loader2 className="motion-safe:animate-spin" />Сохраняем…</> : label}
            </Button>
            <span role="status" className="text-sm text-emerald-300">{success}</span>
            {failure && <p tabIndex={-1} role="alert" className="text-sm text-red-300">{failure}</p>}
        </div>
    );
}
