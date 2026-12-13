import { useEffect, useState, type FormEvent } from "react";
import { Head, router, usePage } from "@inertiajs/react";
import { Flame, Gauge, Inbox, Search, Users } from "lucide-react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Badge } from "@/Components/ui/badge";
import { TelegramSimulator } from '@/Components/TelegramSimulator';
import type { DashboardTelegram } from '@/types/models';
import { Button } from "@/Components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/Components/ui/card";
import { Input } from "@/Components/ui/input";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/Components/ui/select";
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from "@/Components/ui/sheet";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/Components/ui/table";
import type { PageProps } from "@/types";
import type {
    JsonValue,
    Lead,
    LeadStatus,
    LeadTemperature,
    Paginated,
} from "@/types/models";

type DashboardProps = PageProps<{
    telegram: DashboardTelegram | null;
    metrics: {
        total_leads: number;
        hot_leads: number;
        average_score: number;
        remaining_quota: number;
    };
    leads: Paginated<Lead>;
    filters: { temperature: LeadTemperature | null; search: string };
}>;
const statuses: Record<LeadStatus, string> = {
    new: "Новый",
    qualifying: "Квалификация",
    qualified: "Квалифицирован",
    handoff: "Передан менеджеру",
    closed: "Закрыт",
};
const temperatures: Record<LeadTemperature, string> = {
    hot: "Hot",
    warm: "Warm",
    cold: "Cold",
    spam: "Spam",
};
const temperatureStyles: Record<LeadTemperature, string> = {
    hot: "border-orange-500/30 bg-orange-500/10 text-orange-300",
    warm: "border-amber-500/30 bg-amber-500/10 text-amber-300",
    cold: "border-zinc-700 bg-zinc-800 text-zinc-300",
    spam: "border-zinc-800 bg-zinc-950 text-zinc-400",
};
function displayValue(value: JsonValue | undefined): string {
    if (value === null || value === undefined || value === "") return "—";
    return typeof value === "object" ? JSON.stringify(value) : String(value);
}

export default function Dashboard() {
    const { workspace, subscription, metrics, leads, filters, telegram } =
        usePage<DashboardProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    const [statusError, setStatusError] = useState("");
    const selected = leads.data.find((lead) => lead.id === selectedId);
    useEffect(() => setSearch(filters.search), [filters.search]);

    function applyFilters(temperature: LeadTemperature | null, term = search) {
        router.get(
            route("dashboard"),
            { temperature: temperature ?? "", search: term },
            { preserveState: true, preserveScroll: true },
        );
    }
    function submitSearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        applyFilters(filters.temperature);
    }
    function updateStatus(lead: Lead, status: string | null) {
        if (status === null || status === lead.status) return;
        setSaving(true);
        setStatusError("");
        router.patch(
            route("leads.status.update", lead.id),
            { status },
            {
                preserveScroll: true,
                onError: () =>
                    setStatusError(
                        "Не удалось изменить статус. Попробуйте ещё раз.",
                    ),
                onFinish: () => setSaving(false),
            },
        );
    }
    const kpis = [
        {
            label: "Всего лидов",
            value: metrics.total_leads,
            icon: Users,
            style: "bg-zinc-900/70",
        },
        {
            label: "Горячие лиды",
            value: metrics.hot_leads,
            icon: Flame,
            style: "bg-orange-500/10",
        },
        {
            label: "Средний скоринг",
            value: metrics.average_score,
            icon: Gauge,
            style: "bg-zinc-900/70",
        },
        {
            label: "Остаток квоты",
            value: metrics.remaining_quota,
            icon: Inbox,
            style: "bg-emerald-500/10",
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Входящие лиды" />
            <div className="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium text-zinc-400">
                            Рабочее пространство
                        </p>
                        <div className="mt-1 flex flex-wrap items-center gap-4"><h1 className="text-3xl font-semibold tracking-tight">
                            {workspace?.name ?? "Дашборд"}
                        </h1>{telegram && <TelegramSimulator telegram={telegram} />}</div>
                        <p className="mt-2 text-sm text-zinc-400">
                            Входящие обращения и результаты AI-квалификации
                        </p>
                    </div>
                    <div className="rounded-xl border bg-zinc-900/70 px-5 py-3">
                        <p className="text-xs text-zinc-400">
                            Квота лидов ·{" "}
                            {planLabel(subscription?.plan ?? workspace?.plan)}
                        </p>
                        <p className="mt-1 text-lg font-semibold tabular-nums">
                            {subscription
                                ? `${subscription.leads_used} / ${subscription.leads_limit}`
                                : "Нет активной подписки"}
                        </p>
                        {subscription && <QuotaProgress used={subscription.leads_used} limit={subscription.leads_limit} />}
                        {subscription &&
                            subscription.leads_used >=
                                subscription.leads_limit && (
                                <p className="text-xs text-orange-300">
                                    Квота исчерпана
                                </p>
                            )}
                    </div>
                </header>
                <section
                    aria-label="Метрики компании"
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    {kpis.map(({ label, value, icon: Icon, style }) => (
                        <Card
                            key={label}
                            className={`gap-4 border p-5 shadow-sm ${style}`}
                        >
                            <CardHeader className="flex flex-row items-center justify-between p-0">
                                <CardTitle className="text-sm font-medium text-zinc-400">
                                    {label}
                                </CardTitle>
                                <Icon
                                    className="h-5 w-5 text-zinc-500"
                                    aria-hidden="true"
                                />
                            </CardHeader>
                            <CardContent className="p-0 text-3xl font-semibold tabular-nums">
                                {value.toLocaleString("ru-RU")}
                            </CardContent>
                        </Card>
                    ))}
                </section>
                <Card className="gap-0 border bg-zinc-900/70 p-0 shadow-sm">
                    <CardHeader className="space-y-4 border-b p-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <CardTitle className="text-lg font-semibold">
                                Входящие лиды{" "}
                                <span className="ml-2 text-sm font-normal text-zinc-500">
                                    {leads.total}
                                </span>
                            </CardTitle>
                            <form
                                onSubmit={submitSearch}
                                className="flex w-full gap-2 sm:w-auto"
                            >
                                <Input
                                    aria-label="Поиск по имени, username или телефону"
                                    placeholder="Имя, username или телефон"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="h-9 w-full sm:w-72"
                                    maxLength={255}
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="h-9 px-3"
                                    aria-label="Найти"
                                >
                                    <Search className="h-4 w-4" />
                                </Button>
                            </form>
                        </div>
                        <div
                            className="flex flex-wrap gap-2"
                            aria-label="Температура лида"
                        >
                            <Button
                                variant={
                                    filters.temperature === null
                                        ? "default"
                                        : "outline"
                                }
                                className="px-4"
                                onClick={() => applyFilters(null)}
                                aria-pressed={filters.temperature === null}
                            >
                                Все
                            </Button>
                            {(
                                Object.keys(temperatures) as LeadTemperature[]
                            ).map((temperature) => (
                                <Button
                                    key={temperature}
                                    variant={
                                        filters.temperature === temperature
                                            ? "default"
                                            : "outline"
                                    }
                                    className="px-4"
                                    onClick={() => applyFilters(temperature)}
                                    aria-pressed={
                                        filters.temperature === temperature
                                    }
                                >
                                    {temperatures[temperature]}
                                </Button>
                            ))}
                            {(filters.search || filters.temperature) && (
                                <Button
                                    variant="ghost"
                                    className="px-4"
                                    onClick={() => {
                                        setSearch("");
                                        applyFilters(null, "");
                                    }}
                                >
                                    Сбросить
                                </Button>
                            )}
                        </div>
                    </CardHeader>
                    {statusError && (
                        <p
                            role="alert"
                            className="px-5 py-3 text-sm text-red-300"
                        >
                            {statusError}
                        </p>
                    )}
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="pl-5">Клиент</TableHead>
                                <TableHead>Телефон / бюджет</TableHead>
                                <TableHead>Температура</TableHead>
                                <TableHead>Скоринг</TableHead>
                                <TableHead>AI-резюме</TableHead>
                                <TableHead>Статус</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {leads.data.map((lead) => (
                                <TableRow
                                    key={lead.id}
                                    className="cursor-pointer hover:bg-zinc-800/60"
                                    onClick={() => setSelectedId(lead.id)}
                                >
                                    <TableCell className="pl-5">
                                        <button
                                            type="button"
                                            className="text-left font-medium underline-offset-4 hover:underline focus-visible:underline"
                                            onClick={() =>
                                                setSelectedId(lead.id)
                                            }
                                        >
                                            {lead.client_name ?? "Без имени"}
                                        </button>
                                        <p className="mt-1 text-xs text-zinc-400">
                                            {lead.telegram_username
                                                ? `@${lead.telegram_username.replace(/^@/, "")}`
                                                : "Без username"}
                                        </p>
                                    </TableCell>
                                    <TableCell>
                                        <p>
                                            {displayValue(
                                                lead.extracted_data?.phone ??
                                                    lead.phone,
                                            )}
                                        </p>
                                        <p className="mt-1 text-xs text-zinc-400">
                                            Бюджет:{" "}
                                            {displayValue(
                                                lead.extracted_data?.budget,
                                            )}
                                        </p>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant="outline"
                                            className={
                                                temperatureStyles[
                                                    lead.temperature
                                                ]
                                            }
                                        >
                                            {temperatures[lead.temperature]}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="font-semibold tabular-nums">
                                        <progress aria-label="Скоринг лида" value={lead.score} max={100} className="mb-2 block h-1 w-16 overflow-hidden rounded bg-zinc-800 accent-orange-500 [&::-webkit-progress-bar]:bg-zinc-800 [&::-webkit-progress-value]:bg-orange-500" />
                                        {lead.score}
                                        <span className="text-xs font-normal text-zinc-500">
                                            {" "}
                                            / 100
                                        </span>
                                    </TableCell>
                                    <TableCell className="min-w-48 max-w-xs whitespace-normal">
                                        <p className="line-clamp-2 text-sm text-zinc-400">
                                            {lead.ai_summary ??
                                                "AI ещё не подготовил резюме"}
                                        </p>
                                    </TableCell>
                                    <TableCell
                                        onClick={(event) =>
                                            event.stopPropagation()
                                        }
                                    >
                                        <Select
                                            value={lead.status}
                                            onValueChange={(value) =>
                                                updateStatus(lead, value)
                                            }
                                            disabled={saving}
                                        >
                                            <SelectTrigger
                                                className="w-48 bg-zinc-900/70"
                                                aria-label={`Статус лида ${lead.client_name ?? lead.id}`}
                                            >
                                                <SelectValue>
                                                    {statuses[lead.status]}
                                                </SelectValue>
                                            </SelectTrigger>
                                            <SelectContent className="bg-zinc-900/70">
                                                {Object.entries(statuses).map(
                                                    ([value, label]) => (
                                                        <SelectItem
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {label}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </TableCell>
                                </TableRow>
                            ))}
                            {leads.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="px-5 py-16 text-center"
                                    >
                                        <Inbox className="mx-auto mb-3 h-8 w-8 text-zinc-600" />
                                        <p className="font-medium">
                                            Лиды не найдены
                                        </p>
                                        <p className="mt-1 text-sm text-zinc-400">
                                            Измените фильтры или дождитесь новых
                                            обращений в Telegram.
                                        </p>
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                    <div className="flex items-center justify-between border-t p-4 text-sm text-zinc-400">
                        <span>
                            Страница {leads.current_page} из {leads.last_page}
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                className="px-3"
                                disabled={!leads.prev_page_url}
                                onClick={() =>
                                    leads.prev_page_url &&
                                    router.get(
                                        leads.prev_page_url,
                                        {},
                                        { preserveState: true },
                                    )
                                }
                            >
                                Назад
                            </Button>
                            <Button
                                variant="outline"
                                className="px-3"
                                disabled={!leads.next_page_url}
                                onClick={() =>
                                    leads.next_page_url &&
                                    router.get(
                                        leads.next_page_url,
                                        {},
                                        { preserveState: true },
                                    )
                                }
                            >
                                Далее
                            </Button>
                        </div>
                    </div>
                </Card>
            </div>
            <Sheet
                open={selected !== undefined}
                onOpenChange={(open) => {
                    if (!open) setSelectedId(null);
                }}
            >
                <SheetContent
                    side="right"
                    className="w-full overflow-y-auto bg-zinc-900/70 p-6 sm:max-w-xl"
                >
                    <SheetHeader className="p-0 pr-8">
                        <SheetTitle className="text-xl font-semibold">
                            {selected?.client_name ?? "Без имени"}
                        </SheetTitle>
                        <SheetDescription>
                            История общения и данные, извлечённые AI
                        </SheetDescription>
                    </SheetHeader>
                    {selected && (
                        <>
                            <section className="my-4 rounded-xl border bg-zinc-800/60 p-4">
                                <h2 className="font-semibold">
                                    Извлечённые данные
                                </h2>
                                {Object.entries(selected.extracted_data ?? {})
                                    .length === 0 ? (
                                    <p className="mt-2 text-zinc-400">
                                        Данных пока нет
                                    </p>
                                ) : (
                                    <dl className="mt-3 space-y-2">
                                        {Object.entries(
                                            selected.extracted_data ?? {},
                                        ).map(([key, value]) => (
                                            <div
                                                key={key}
                                                className="grid grid-cols-2 gap-3"
                                            >
                                                <dt className="break-words text-zinc-400">
                                                    {key}
                                                </dt>
                                                <dd className="break-words">
                                                    {displayValue(value)}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                )}
                                {selected.ai_summary && (
                                    <p className="mt-4 whitespace-pre-wrap border-t pt-3 text-zinc-400">
                                        {selected.ai_summary}
                                    </p>
                                )}
                            </section>
                            <section
                                aria-label="История переписки"
                                className="space-y-4"
                            >
                                <h2 className="font-semibold">Переписка</h2>
                                {(selected.messages ?? []).map((message) => (
                                    <article
                                        key={message.id}
                                        className={`max-w-[90%] rounded-2xl p-4 ${message.sender_type === "client" ? "mr-auto bg-zinc-950" : "ml-auto bg-orange-500/100/10"}`}
                                    >
                                        <p className="mb-2 text-xs font-medium text-zinc-400">
                                            {message.sender_type === "client"
                                                ? "Клиент"
                                                : message.sender_type === "ai"
                                                  ? "AI-ассистент"
                                                  : "Менеджер"}
                                        </p>
                                        <p className="whitespace-pre-wrap break-words text-sm">
                                            {message.content}
                                        </p>
                                        <time
                                            dateTime={message.created_at}
                                            className="mt-2 block text-xs text-zinc-500"
                                        >
                                            {new Date(
                                                message.created_at,
                                            ).toLocaleString("ru-RU")}
                                        </time>
                                    </article>
                                ))}
                                {!selected.messages?.length && (
                                    <p className="text-zinc-400">
                                        Сообщений пока нет
                                    </p>
                                )}
                            </section>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </AuthenticatedLayout>
    );
}
import { planLabel } from '@/lib/billing';
import { QuotaProgress } from '@/Components/QuotaProgress';
