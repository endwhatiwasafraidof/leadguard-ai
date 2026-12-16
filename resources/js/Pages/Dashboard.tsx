import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Inbox, Loader2, Search, SearchX, X } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { TelegramSimulator } from '@/Components/TelegramSimulator';
import { Initials, LeadSignal, temperatures } from '@/Components/LeadSignal';
import { LeadDetails, leadFacts, leadTime, StatusField } from '@/Components/LeadDetails';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import type { PageProps } from '@/types';
import type { DashboardTelegram, Lead, LeadStatus, LeadTemperature, Paginated } from '@/types/models';

type DashboardProps = PageProps<{
    telegram: DashboardTelegram | null;
    metrics: { total_leads: number; hot_leads: number; average_score: number; remaining_quota: number };
    leads: Paginated<Lead>;
    filters: { temperature: LeadTemperature | null; search: string };
}>;

const choices: (LeadTemperature | null)[] = [null, 'hot', 'warm', 'cold', 'spam'];
const columns = 'grid min-w-0 items-center gap-x-4 gap-y-3 sm:grid-cols-[minmax(0,1fr)_9rem] xl:grid-cols-[minmax(0,1fr)_minmax(0,1.08fr)_9rem]';

export default function Dashboard() {
    const { metrics, leads, filters, telegram, subscription, auth: { user } } = usePage<DashboardProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [saving, setSaving] = useState<number | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const selected = leads.data.find(lead => lead.id === selectedId);
    const busy = saving !== null || loading;
    const filtered = Boolean(filters.temperature || filters.search);
    const quotaEmpty = !subscription || metrics.remaining_quota === 0;
    useEffect(() => setSearch(filters.search), [filters.search]);

    function visit(url: string, query: Record<string, string> = {}) {
        if (busy) return;
        setLoading(true);
        setError('');
        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            onError: () => setError('Не удалось загрузить список. Повторите поиск.'),
            onFinish: () => setLoading(false),
        });
    }

    function apply(temperature: LeadTemperature | null, term = search) {
        visit(route('dashboard'), { temperature: temperature ?? '', search: term.trim() });
    }

    function updateStatus(lead: Lead, status: LeadStatus | null) {
        if (!status || status === lead.status || busy) return;
        setSaving(lead.id);
        setError('');
        router.patch(route('leads.status.update', lead.id), { status }, {
            preserveScroll: true,
            onError: () => setError('Не удалось изменить статус. Попробуйте ещё раз.'),
            onFinish: () => setSaving(null),
        });
    }

    const statusProps = { saving, disabled: busy, onChange: updateStatus };
    const summary = [
        ['Всего лидов', metrics.total_leads],
        ['Горячие', metrics.hot_leads],
        ['Средний скоринг', metrics.total_leads ? metrics.average_score : '—'],
        ['Остаток квоты', subscription ? metrics.remaining_quota : '—'],
    ] as const;

    return (
        <AuthenticatedLayout>
            <Head title="Входящие" />
            <div className="mx-auto max-w-[1480px] px-4 py-6 sm:px-7 sm:py-9 xl:px-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-[1.7rem] font-semibold tracking-tight sm:text-4xl">Входящие</h1>
                    {telegram && <TelegramSimulator telegram={telegram} quotaEmpty={quotaEmpty} />}
                </header>
                <dl className="my-5 grid grid-cols-2 gap-y-3 rounded-xl bg-panel py-4 sm:my-7 sm:grid-cols-4 sm:divide-x sm:py-5">
                    {summary.map(([label, value]) => (
                        <div key={label} className="px-4 xl:px-6">
                            <dt className="text-xs text-ash xl:text-sm">{label}</dt>
                            <dd className={`mt-0.5 text-xl font-semibold tracking-tight tabular-nums sm:mt-1 sm:text-2xl ${label === 'Горячие' ? 'text-copper' : ''}`}>
                                {value.toLocaleString('ru-RU')}
                            </dd>
                        </div>
                    ))}
                </dl>
                {telegram && !telegram.active && <p className="mb-5 text-sm text-ash">Бот не подключён. <Link className="text-copper underline" href={route('integrations.telegram.index')}>Настроить Telegram</Link></p>}
                {quotaEmpty && <p className="mb-5 text-sm text-ash">{subscription ? 'Квота новых лидов исчерпана.' : 'Нет активной подписки.'} {user.role === 'owner'
                    ? <Link className="text-copper underline" href={route('billing.index')}>Посмотреть тарифы</Link>
                    : 'Обратитесь к владельцу компании.'}</p>}
                <div className="mb-5 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex flex-wrap gap-1" role="group" aria-label="Температура лида">
                        {choices.map(temp => (
                            <button key={temp ?? 'all'} aria-pressed={filters.temperature === temp} disabled={busy}
                                onClick={() => apply(temp)}
                                className="min-h-10 rounded-lg px-2 text-xs font-medium text-ash transition-colors hover:bg-panel hover:text-white disabled:opacity-60 aria-pressed:bg-[#373532] aria-pressed:text-white sm:px-3 sm:text-sm">
                                {temp ? temperatures[temp].filter : 'Все'}
                            </button>
                        ))}
                    </div>
                    <form role="search" className="relative w-full sm:max-w-80" onSubmit={event => { event.preventDefault(); apply(filters.temperature); }}>
                        <Input type="text" maxLength={255} aria-label="Имя, username или телефон" placeholder="Имя, username или телефон" value={search}
                            onChange={event => setSearch(event.target.value)} className="h-10 rounded-lg pr-20 pl-3 dark:bg-panel" />
                        <div className="absolute inset-y-0 right-1 flex items-center">
                            {search && <Button type="button" variant="ghost" size="icon-sm" aria-label="Очистить поиск" disabled={busy} onClick={() => { setSearch(''); apply(filters.temperature, ''); }}><X /></Button>}
                            <Button variant="ghost" size="icon" aria-label="Искать" type="submit" disabled={busy}>
                                {loading ? <Loader2 className="motion-safe:animate-spin" /> : <Search />}
                            </Button>
                        </div>
                    </form>
                </div>
                {filtered && <div className="mb-3 flex items-center justify-between gap-2 text-sm text-ash">
                    <span>Найдено заявок — {leads.total}</span>
                    <Button variant="ghost" disabled={busy} onClick={() => { setSearch(''); apply(null, ''); }}>Сбросить фильтры <X /></Button>
                </div>}
                {error && !selected && <p role="alert" className="mb-3 text-sm text-red-300">{error}</p>}
                <p role="status" className="sr-only">{loading ? 'Загрузка заявок' : saving ? 'Сохранение статуса' : `Найдено заявок — ${leads.total}`}</p>
                <section aria-label="Список заявок" aria-busy={busy} className="rounded-xl border bg-panel">
                    <div aria-hidden className="hidden grid-cols-[minmax(0,1fr)_12rem] gap-4 border-b px-5 py-3 text-xs font-medium text-ash sm:grid">
                        <div className={columns}><span>Клиент</span><span className="hidden xl:block">Запрос и бюджет</span><span>Скоринг</span></div>
                        <span>Статус</span>
                    </div>
                    <ul className="divide-y">
                        {leads.data.map(lead => {
                            const { name, username, phone, email, budget } = leadFacts(lead);
                            return (
                                <li key={lead.id} className="grid min-w-0 gap-x-4 gap-y-3 px-4 py-4 transition-colors first:rounded-t-xl last:rounded-b-xl hover:bg-raised/60 sm:grid-cols-[minmax(0,1fr)_12rem] sm:items-center sm:px-5">
                                    <button type="button" className={columns + ' text-left'} aria-haspopup="dialog"
                                        onClick={() => { setError(''); setSelectedId(lead.id); }}>
                                        <span className="flex min-w-0 items-center gap-3">
                                            <Initials name={name} />
                                            <span className="min-w-0">
                                                <span className="block truncate text-[15px] font-semibold"><span className="sr-only">Открыть заявку — </span>{name}</span>
                                                <span className="mt-1 block truncate text-xs text-ash">{username || String(phone || email || 'Нет контакта')}</span>
                                            </span>
                                        </span>
                                        <span className="min-w-0 sm:col-span-2 sm:row-start-2 xl:col-span-1 xl:col-start-2 xl:row-start-1">
                                            <span className="line-clamp-2 text-[13px] leading-5 wrap-anywhere text-[#dedbd6]">{lead.ai_summary || 'Резюме пока нет'}</span>
                                            <span className="mt-1 block truncate text-xs text-ash">{budget != null ? String(budget) : 'Бюджет не указан'}</span>
                                        </span>
                                        <LeadSignal {...lead} />
                                    </button>
                                    <div className="flex min-w-0 flex-wrap items-center justify-between gap-2 sm:block">
                                        <div className="w-48 max-w-full"><StatusField lead={lead} {...statusProps} /></div>
                                        <p className="text-xs text-ash tabular-nums sm:mt-2">{leadTime(lead.last_message_at)}</p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                    {!leads.data.length && <div className="px-5 py-14 text-center">
                        {filtered ? <SearchX className="mx-auto text-ash" /> : <Inbox className="mx-auto text-ash" />}
                        <h2 className="mt-4 font-semibold">{filtered ? 'Заявок по этим условиям нет' : 'Пока нет заявок'}</h2>
                        <p className="mt-2 text-sm text-ash">{filtered ? 'Измените запрос или сбросьте фильтры.' : 'Здесь появятся обращения клиентов из Telegram.'}</p>
                    </div>}
                </section>
                <nav aria-label="Страницы заявок" className="mt-4 flex items-center justify-between text-sm text-ash">
                    <span>Страница {leads.current_page} из {leads.last_page}</span>
                    <div className="flex gap-2">
                        <Button variant="outline" size="icon" aria-label="Предыдущая страница" disabled={busy || !leads.prev_page_url} onClick={() => leads.prev_page_url && visit(leads.prev_page_url)}><ArrowLeft /></Button>
                        <Button variant="outline" size="icon" aria-label="Следующая страница" disabled={busy || !leads.next_page_url} onClick={() => leads.next_page_url && visit(leads.next_page_url)}><ArrowRight /></Button>
                    </div>
                </nav>
            </div>
            {selected && <LeadDetails lead={selected} {...statusProps} error={error} onClose={() => setSelectedId(null)} />}
        </AuthenticatedLayout>
    );
}
