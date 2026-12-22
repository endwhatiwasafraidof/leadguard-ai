import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, ChevronDown, Copy, KeyRound, Loader2, Send, Webhook } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { useRequestError } from '@/hooks/useRequestError';
import { useUnsavedChanges } from '@/hooks/useUnsavedChanges';
import type { TelegramSettings } from '@/types/models';

type Settings = { bot_username: string; manager_chat_id: string; is_active: boolean };
type Operation = 'save' | 'register';
type Result = { operation: Operation; message: string; failed: boolean };
const panel = 'min-w-0 rounded-2xl border bg-panel p-5 sm:p-6';
const hint = 'text-[13px] leading-5 text-ash';

function Step({ number, title }: { number: number; title: string }) {
    return (
        <h2 className="flex items-center gap-3 text-lg leading-6 font-semibold tracking-tight">
            <span className="grid size-7 shrink-0 place-items-center rounded-full bg-copper/10 text-sm text-copper">{number}</span>
            {title}
        </h2>
    );
}

function Address({ url }: { url: string }) {
    const [notice, setNotice] = useState('');
    const address = useRef<HTMLTextAreaElement>(null);

    async function copy() {
        try {
            await navigator.clipboard.writeText(url);
            setNotice('Адрес скопирован.');
        } catch {
            address.current?.focus();
            address.current?.select();
            setNotice('Автоматическое копирование недоступно. Скопируйте выделенный адрес вручную.');
        }
    }

    return (
        <details className="mt-5 border-t pt-3">
            <summary className="group flex min-h-9 cursor-pointer list-none items-center gap-2 rounded text-sm text-ash hover:text-white">
                <ChevronDown className="size-4 group-open:rotate-180" />Технические данные
            </summary>
            <div className="mt-3 space-y-3">
                <Label htmlFor="webhook-url">Webhook URL</Label>
                <textarea id="webhook-url" readOnly ref={address} value={url} rows={3}
                    onFocus={event => event.target.select()}
                    className="block w-full resize-y rounded-lg border-line bg-graphite p-3 font-mono text-xs leading-5 wrap-anywhere" />
                <Button variant="outline" aria-label="Скопировать Webhook URL" className="h-10 px-3" onClick={copy}>
                    <Copy />Скопировать адрес
                </Button>
                <p role="status" className={hint}>{notice}</p>
            </div>
        </details>
    );
}

export default function Telegram({ integration }: { integration: TelegramSettings | null }) {
    const saved: Settings = {
        bot_username: integration?.bot_username ?? '',
        manager_chat_id: integration?.manager_chat_id ?? '',
        is_active: integration?.is_active ?? true,
    };
    const [draft, setDraft] = useState<Settings | null>(null);
    const data = draft ?? saved;
    const [token, setToken] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [operation, setOperation] = useState<Operation | null>(null);
    const lastAction = useRef<Operation | null>(null);
    const [result, setResult] = useState<Result | null>(null);
    const busy = operation !== null;
    const [requestError, setRequestError] = useRequestError(busy);
    const dirty = token !== '' || data.bot_username !== saved.bot_username ||
        data.manager_chat_id !== saved.manager_chat_id || data.is_active !== saved.is_active;
    const guard = useUnsavedChanges(dirty, busy, () => {
        setToken('');
        setDraft(null);
        setErrors({});
    });
    const https = integration?.webhook_url.startsWith('https://');
    const blocked = operation === 'register' ? 'Дождитесь ответа Telegram.'
        : operation === 'save' ? 'Дождитесь сохранения настроек.'
        : dirty ? 'Сначала сохраните изменения.'
        : !integration?.has_token ? 'Сначала сохраните токен бота.'
        : !integration.is_active ? 'Включите интеграцию и сохраните настройки.'
        : !https ? 'Для привязки нужен публичный адрес приложения с HTTPS. Укажите его в APP_URL на сервере.'
        : '';
    const form = useRef<HTMLFormElement>(null);

    useEffect(() => {
        if (!busy && Object.keys(errors).length) form.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [busy, errors]);

    function change(values: Partial<Settings>) {
        setDraft({ ...data, ...values });
        setResult(null);
    }

    function submit(action: Operation) {
        if (busy || (action === 'register' && blocked)) return;
        const save = action === 'save';
        lastAction.current = action;
        const url = save ? route('integrations.telegram.store') : route('integrations.telegram.register-webhook');
        setResult(null);
        setRequestError('');
        setErrors({});
        setOperation(action);
        router.post(url, save ? { ...data, bot_token: token } : {}, {
            preserveScroll: true,
            onBefore: guard.allowSubmission,
            onSuccess: ({ props: { flash } }) => {
                if (save && flash.success) setDraft(null);
                const message = flash.error || flash.success;
                if (message) setResult({ operation: action, message, failed: !!flash.error });
            },
            onError: issues => {
                setErrors(issues);
                setResult({ operation: action, failed: true, message: save
                    ? 'Проверьте выделенные поля. Если вы вводили токен, введите его заново.'
                    : 'Не удалось привязать webhook. Повторите попытку.' });
            },
            onFinish: () => {
                setToken('');
                setOperation(null);
            },
        });
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submit('save');
    }

    function feedback(action: Operation) {
        if (requestError && lastAction.current === action) {
            return <p role="alert" className="text-sm text-red-300">{requestError}
                {action === 'save' && ' Если вы вводили новый токен, введите его заново.'}</p>;
        }
        if (result?.operation !== action) return null;
        return <p role={result.failed ? 'alert' : 'status'} className={result.failed ? 'text-sm text-red-300' : 'text-sm text-emerald-300'}>{result.message}</p>;
    }

    return (
        <AuthenticatedLayout showFlash={false}>
            <Head title="Telegram-бот" />
            <div className="mx-auto max-w-[1392px] px-4 py-6 sm:px-7 sm:py-9 xl:px-10">
                <header className="mb-6 flex flex-wrap items-center justify-between gap-3 sm:mb-8">
                    <div>
                        <h1 className="text-[1.7rem] font-semibold tracking-tight sm:text-4xl">Telegram-бот</h1>
                        <p className="mt-2 text-sm leading-6 text-ash">Принимайте заявки из Telegram и отправляйте горячие лиды менеджеру.</p>
                    </div>
                    <span className="rounded-full border bg-panel px-3 py-1.5 text-xs font-medium text-ash">
                        {!integration ? 'Настройки не сохранены' : integration.is_active ? 'Интеграция включена' : 'Интеграция выключена'}
                    </span>
                </header>
                <div className="grid items-start gap-5 xl:grid-cols-[1.15fr_1fr]">
                    <div className="grid min-w-0 gap-5">
                        <section className={panel}>
                            <Step number={1} title="Создайте бота" />
                            <p className="mt-4 text-sm leading-6 text-ash">Откройте <a className="inline-flex items-center gap-1 font-medium text-copper hover:underline"
                                href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer">@BotFather<ArrowUpRight className="size-4" /></a> и отправьте <code className="text-white">/newbot</code>. Задайте имя и username бота. Скопируйте токен из ответа.</p>
                        </section>
                        <section className={panel}>
                            <Step number={2} title="Сохраните настройки" />
                            <form ref={form} onSubmit={save} noValidate aria-busy={operation === 'save'} className="mt-6 space-y-5">
                                <fieldset disabled={busy} className="min-w-0 space-y-5">
                                    <div className="space-y-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <Label htmlFor="bot-token">Токен бота</Label>
                                            {integration?.has_token && <span className="flex items-center gap-1.5 text-xs text-ash"><KeyRound className="size-3.5" />Токен сохранён</span>}
                                        </div>
                                        <Input id="bot-token" type="password" autoComplete="new-password" className="h-11 dark:bg-graphite"
                                            required={!integration?.has_token} maxLength={256} placeholder={integration?.has_token ? 'Новый токен для замены' : 'Вставьте токен от BotFather'}
                                            value={token} onChange={event => { setToken(event.target.value); setResult(null); }}
                                            aria-invalid={!!errors.bot_token} aria-describedby="token-help" />
                                        <div id="token-help" className={hint}>
                                            {errors.bot_token && <p role="alert" className="text-red-300">{errors.bot_token}</p>}
                                            {integration?.has_token ? 'Для замены нужен токен того же бота. Пустое поле оставит прежний токен.' : 'При сохранении проверим токен через Telegram. Webhook привязывается отдельно.'}
                                            {integration?.has_token && !integration.identity_verified && (
                                                <p className="mt-1 text-copper">До отзыва токена в BotFather введите действующий токен ещё раз и сохраните настройки, чтобы подтвердить ID бота.</p>
                                            )}
                                        </div>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="bot-username">Username бота</Label>
                                        <Input id="bot-username" autoComplete="off" maxLength={33} className="h-11 dark:bg-graphite" placeholder="@company_bot"
                                            value={data.bot_username} onChange={event => change({ bot_username: event.target.value })}
                                            aria-invalid={!!errors.bot_username} aria-describedby="username-help" />
                                        <div id="username-help" className={hint}>
                                            {errors.bot_username && <p className="text-red-300">Начните с латинской буквы. Допустимы 5–32 символа из латинских букв, цифр и подчёркиваний.</p>}
                                            Публичное имя бота в Telegram. Можно указать с @ или без него.
                                        </div>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="manager-chat-id">Chat ID для уведомлений</Label>
                                        <Input id="manager-chat-id" autoComplete="off" maxLength={64} className="h-11 dark:bg-graphite" placeholder="Например, 123456789"
                                            value={data.manager_chat_id} onChange={event => change({ manager_chat_id: event.target.value })}
                                            aria-invalid={!!errors.manager_chat_id} aria-describedby="chat-help" />
                                        <div id="chat-help" className={hint}>
                                            {errors.manager_chat_id && <p className="text-red-300">Укажите числовой ID чата. В начале допустим минус.</p>}
                                            Числовой ID чата, куда бот пришлёт уведомления. Для личного чата получатель должен первым написать боту. У группы ID может быть отрицательным.
                                        </div>
                                    </div>
                                    <div className="border-t pt-4">
                                        <label className="flex min-h-10 cursor-pointer items-center gap-3 text-sm font-medium">
                                            <input type="checkbox" className="size-5 rounded border-input bg-graphite text-copper" checked={data.is_active}
                                                aria-invalid={!!errors.is_active} onChange={event => change({ is_active: event.target.checked })} />
                                            Включить интеграцию
                                        </label>
                                        {errors.is_active && <p className="text-sm text-red-300">Проверьте, включена ли интеграция.</p>}
                                    </div>
                                </fieldset>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Button type="submit" variant={dirty || !integration?.has_token ? 'default' : 'outline'} disabled={busy} className="h-11 w-full px-4 sm:w-auto">
                                        {operation === 'save' ? <><Loader2 className="motion-safe:animate-spin" />{token ? 'Проверяем токен…' : 'Сохранение…'}</> : token ? 'Проверить и сохранить' : 'Сохранить настройки'}
                                    </Button>
                                    {dirty && !busy && <span role="status" className="text-xs text-copper">Есть несохранённые изменения</span>}
                                </div>
                                {feedback('save')}
                            </form>
                        </section>
                    </div>
                    <div className="grid min-w-0 gap-5">
                        <section className={panel}>
                            <Step number={3} title="Привяжите webhook" />
                            <p className="mt-4 text-sm leading-6 text-ash">Telegram будет отправлять новые сообщения на адрес приложения. Повторите привязку после смены бота или адреса.</p>
                            <div className="mt-5 space-y-3">
                                <Button className="h-11 w-full px-3" disabled={busy || !!blocked} aria-describedby="register-help" onClick={() => submit('register')}>
                                    {operation === 'register' ? <><Loader2 className="motion-safe:animate-spin" />Привязка…</> : <><Webhook />Привязать webhook в Telegram</>}
                                </Button>
                                <p id="register-help" className={hint}>{blocked || 'Привязка задаёт адрес для заявок. Затем проверьте доставку сообщением боту.'}</p>
                                {feedback('register')}
                            </div>
                            {integration && <Address url={integration.webhook_url} />}
                        </section>
                        <section className={panel}>
                            <Step number={4} title="Проверьте доставку" />
                            <p className="mt-4 text-sm leading-6 text-ash">Отправьте боту текст в Telegram. Обновите страницу, проверьте время обработки и найдите сообщение во входящих.</p>
                            <div className="my-5 flex items-start gap-3 rounded-xl bg-graphite p-4">
                                <Send className="mt-0.5 size-4 shrink-0 text-copper" />
                                <div className="text-sm">
                                    <p className={hint}>Начало обработки последнего обновления</p>
                                    <p className="mt-1 font-medium tabular-nums">{integration?.last_webhook_at
                                        ? <time dateTime={integration.last_webhook_at}>{new Date(integration.last_webhook_at).toLocaleString('ru-RU')}</time>
                                        : 'Обработка ещё не зафиксирована'}</p>
                                </div>
                            </div>
                            <Link className="inline-flex min-h-10 items-center gap-2 rounded text-sm font-medium text-copper hover:underline" href={route('dashboard')}>
                                Открыть входящие <ArrowRight className="size-4" />
                            </Link>
                            <p className={hint}>Симулятор «Тест заявки» проверяет квалификацию локально. Доставку из Telegram проверяет сообщение настоящему боту.</p>
                        </section>
                    </div>
                </div>
            </div>
            <Dialog open={guard.confirming} onOpenChange={open => { if (!open) guard.continueEditing(); }}>
                <DialogContent showCloseButton={false} className="signal max-h-[95dvh] overflow-y-auto bg-raised sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="text-lg font-semibold">Уйти без сохранения?</DialogTitle>
                        <DialogDescription className="text-ash">Изменения настроек и введённый токен будут потеряны.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="flex-col">
                        <Button className="h-11 px-4" onClick={guard.continueEditing}>Продолжить редактирование</Button>
                        <Button variant="outline" className="h-11 px-4" onClick={guard.discard}>Не сохранять</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
