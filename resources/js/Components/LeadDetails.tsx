import type { JsonValue, Lead, LeadStatus } from '@/types/models';
import { Loader2, MessagesSquare } from 'lucide-react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import { Initials, LeadSignal } from '@/Components/LeadSignal';

const statuses: Record<LeadStatus, string> = {
    new: 'Новый',
    qualifying: 'Квалификация',
    qualified: 'Квалифицирован',
    handoff: 'Передан менеджеру',
    closed: 'Закрыт',
};

const fields: Record<string, string> = {
    urgent: 'Срочная заявка', matched_topic: 'Тема', spam_detected: 'Обнаружен спам',
    deadline: 'Срок', service: 'Услуга',
};

const sentBy = { client: 'Клиент', ai: 'AI-ассистент', manager: 'Менеджер' };
const dateFormat = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export function leadTime(date: string | null) {
    return date ? <time dateTime={date}>{dateFormat.format(new Date(date))}</time> : '—';
}

function valueOfFact(value?: JsonValue): string {
    if (value === null || value === undefined || value === '') return 'Не указано';
    if (typeof value === 'boolean') return value ? 'Да' : 'Нет';
    if (Array.isArray(value)) return value.map(valueOfFact).join(', ');
    if (typeof value === 'object') return Object.entries(value).map(([k, v]) => `${k} — ${valueOfFact(v)}`).join(', ');
    return String(value);
}

export function leadFacts(lead: Lead) {
    return {
        name: lead.client_name?.trim() || 'Без имени',
        username: lead.telegram_username ? '@' + lead.telegram_username.replace(/^@/, '') : null,
        phone: lead.phone || lead.extracted_data?.phone,
        email: lead.email || lead.extracted_data?.email,
        budget: lead.extracted_data?.budget,
    };
}

type StatusProps = {
    lead: Lead;
    saving: number | null;
    disabled: boolean;
    onChange: (lead: Lead, status: LeadStatus | null) => void;
};

export function StatusField({ lead, saving, disabled, onChange }: StatusProps) {
    return (
        <Select value={lead.status} onValueChange={value => onChange(lead, value)} disabled={disabled}>
            <SelectTrigger aria-label={`Статус лида ${lead.client_name || lead.id}`} className="w-full gap-1 border-line px-2.5 text-[13px] shadow-none dark:bg-graphite/50">
                <SelectValue>
                    {saving === lead.id ? <><Loader2 className="motion-safe:animate-spin" /> Сохраняем…</> : statuses[lead.status]}
                </SelectValue>
            </SelectTrigger>
            <SelectContent alignItemWithTrigger={false} className="min-w-52">
                {Object.entries(statuses).map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}
            </SelectContent>
        </Select>
    );
}

export function LeadDetails({ onClose, error, ...status }: StatusProps & { onClose: () => void; error: string }) {
    const { lead } = status;
    const { name, username, phone, email, budget } = leadFacts(lead);
    const facts: [string, JsonValue | undefined][] = [
        ['Телефон', phone], ['Telegram', username], ['Почта', email], ['Бюджет', budget],
    ];
    for (const [key, value] of Object.entries(lead.extracted_data ?? {})) {
        if (!['phone', 'email', 'budget'].includes(key)) facts.push([fields[key] ?? key, value]);
    }
    return (
        <Sheet defaultOpen onOpenChangeComplete={open => { if (!open) onClose(); }}>
            <SheetContent side="right" className="signal gap-0 bg-graphite data-[side=right]:w-full data-[side=right]:sm:max-w-[min(94vw,60rem)]">
                <header className="flex shrink-0 items-center gap-3 border-b bg-panel py-4 pr-14 pl-5 sm:pl-7">
                    <Initials name={name} />
                    <div className="min-w-0">
                        <SheetTitle className="max-h-[22dvh] overflow-y-auto text-lg font-semibold wrap-anywhere sm:text-xl">{name}</SheetTitle>
                        <SheetDescription className="text-xs text-ash">Заявка № {lead.id}</SheetDescription>
                    </div>
                </header>
                <div className="min-h-0 flex-1 overflow-y-auto md:grid md:grid-cols-[minmax(16rem,35%)_1fr] md:overflow-hidden">
                    <section aria-label="Данные заявки" className="space-y-5 border-b bg-panel p-5 md:overflow-y-auto md:border-r md:border-b-0 lg:p-7">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <LeadSignal {...lead} /><span className="text-xs text-ash">Скоринг из 100</span>
                        </div>
                        <div>
                            <p className="mb-2 text-xs text-ash">Статус заявки</p>
                            <StatusField {...status} />
                            {error && <p role="alert" className="mt-2 text-red-300">{error}</p>}
                        </div>
                        <dl className="space-y-3 border-y py-5">
                            {facts.map(([label, value]) => (
                                <div key={label} className="flex justify-between gap-3 text-[13px] wrap-anywhere">
                                    <dt className="text-ash">{label}</dt>
                                    <dd className="text-right font-medium">{valueOfFact(value)}</dd>
                                </div>
                            ))}
                        </dl>
                        <div>
                            <h3 className="mb-2 font-semibold">Резюме заявки</h3>
                            <p className="leading-6 wrap-anywhere text-ash">{lead.ai_summary || 'Резюме пока нет.'}</p>
                        </div>
                    </section>
                    <section aria-label="Переписка" tabIndex={0} className="min-w-0 p-5 focus-visible:-outline-offset-4 md:overflow-y-auto lg:p-7">
                        <h3 className="flex items-center gap-2 text-base font-semibold"><MessagesSquare className="size-4 text-ash" />Переписка</h3>
                        <ol className="mt-6 space-y-5">
                            {lead.messages?.map(message => (
                                <li key={message.id} className={message.sender_type === 'client' ? 'mr-auto max-w-[90%]' : 'ml-auto max-w-[90%]'}>
                                    <div className="mb-1.5 flex flex-wrap items-baseline justify-between gap-1 px-1 text-xs text-ash">
                                        <span className="font-medium text-foreground">{sentBy[message.sender_type]}</span>
                                        {leadTime(message.created_at)}
                                    </div>
                                    <p className={`rounded-xl px-4 py-3 leading-relaxed wrap-anywhere whitespace-pre-wrap ${message.sender_type === 'client' ? 'rounded-tl-sm bg-raised' : 'rounded-tr-sm bg-copper/10'}`}>
                                        {message.content}
                                    </p>
                                </li>
                            ))}
                        </ol>
                        {!lead.messages?.length && <p className="text-ash">Сообщений пока нет.</p>}
                    </section>
                </div>
            </SheetContent>
        </Sheet>
    );
}
