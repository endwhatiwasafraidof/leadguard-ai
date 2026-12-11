import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Bot, Copy, Link2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import type { TelegramSettings } from '@/types/models';

type TelegramForm = { bot_token: string; bot_username: string; manager_chat_id: string; is_active: boolean };

export default function Telegram({ integration }: { integration: TelegramSettings | null }) {
    const form = useForm<TelegramForm>({
        bot_token: '', bot_username: integration?.bot_username ?? '',
        manager_chat_id: integration?.manager_chat_id ?? '', is_active: integration?.is_active ?? true,
    });
    const [registering, setRegistering] = useState(false);
    const [copyMessage, setCopyMessage] = useState('');

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('integrations.telegram.store'), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults({ ...form.data, bot_token: '' }),
            onFinish: () => form.setData('bot_token', ''),
        });
    }

    async function copyUrl() {
        if (!integration) return;
        try {
            await navigator.clipboard.writeText(integration.webhook_url);
            setCopyMessage('URL скопирован.');
        } catch {
            setCopyMessage('Не удалось скопировать автоматически. Выделите URL и скопируйте вручную.');
        }
    }

    function registerWebhook() {
        setRegistering(true);
        router.post(route('integrations.telegram.register-webhook'), {}, {
            preserveScroll: true, onFinish: () => setRegistering(false),
        });
    }

    return (
        <AuthenticatedLayout>
            <Head title="Telegram-бот" />
            <div className="mx-auto max-w-4xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
                <header><div className="flex items-center gap-3"><Bot className="h-7 w-7 text-orange-400" /><h1 className="text-3xl font-semibold tracking-tight">Telegram-бот</h1></div><p className="mt-2 text-sm text-zinc-400">Подключите бота компании и настройте получателя уведомлений о лидах.</p></header>
                <Card className="gap-5 border bg-zinc-900/70 p-6 shadow-sm">
                    <CardHeader className="p-0"><CardTitle className="text-lg font-semibold">Настройки подключения</CardTitle></CardHeader>
                    <CardContent className="p-0">
                        <form onSubmit={save} className="space-y-5">
                            <div className="space-y-2"><Label htmlFor="bot-token">Токен бота</Label><Input id="bot-token" type="password" autoComplete="new-password" value={form.data.bot_token} onChange={(event) => form.setData('bot_token', event.target.value)} maxLength={256} required={!integration?.has_token} placeholder={integration?.has_token ? 'Токен сохранён. Оставьте пустым, чтобы сохранить его.' : '123456789:ABC…'} /><p className="text-xs text-zinc-400">Получите токен у @BotFather. {integration?.has_token ? 'Для замены введите новый токен.' : 'Он нужен при первом сохранении.'}</p><InputError message={form.errors.bot_token} /></div>
                            <div className="space-y-2"><Label htmlFor="bot-username">Username бота</Label><Input id="bot-username" autoComplete="off" value={form.data.bot_username} onChange={(event) => form.setData('bot_username', event.target.value)} placeholder="my_company_bot" maxLength={33} /><InputError message={form.errors.bot_username} /></div>
                            <div className="space-y-2"><Label htmlFor="manager-chat-id">Telegram Chat ID владельца</Label><Input id="manager-chat-id" autoComplete="off" value={form.data.manager_chat_id} onChange={(event) => form.setData('manager_chat_id', event.target.value)} placeholder="123456789" maxLength={64} /><p className="text-xs text-zinc-400">Числовой ID чата для уведомлений. Для группы ID может начинаться с минуса.</p><InputError message={form.errors.manager_chat_id} /></div>
                            <div><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} className="rounded border-zinc-800 text-orange-400" />Интеграция активна</label><InputError message={form.errors.is_active} /></div>
                            <Button type="submit" className="px-5" disabled={form.processing || registering}>{form.processing ? 'Сохранение…' : 'Сохранить настройки'}</Button>
                        </form>
                    </CardContent>
                </Card>
                <Card className="gap-5 border bg-zinc-900/70 p-6 shadow-sm">
                    <CardHeader className="p-0"><CardTitle className="flex items-center gap-2 text-lg font-semibold"><Link2 className="h-5 w-5" />Webhook</CardTitle></CardHeader>
                    <CardContent className="space-y-4 p-0">
                        {integration ? <>
                            <p className="text-sm text-zinc-400">Адрес для входящих обновлений Telegram. Для привязки он должен быть доступен по HTTPS.</p>
                            <div className="space-y-2"><Label htmlFor="webhook-url">Webhook URL</Label><div className="flex gap-2"><Input id="webhook-url" readOnly value={integration.webhook_url} className="font-mono text-xs" onFocus={(event) => event.target.select()} /><Button variant="outline" className="px-3" onClick={copyUrl} aria-label="Скопировать Webhook URL"><Copy className="h-4 w-4" /></Button></div><p role="status" className="text-xs text-zinc-400">{copyMessage}</p></div>
                            <p className="text-sm text-zinc-400">Последнее входящее обновление: {integration.last_webhook_at ? new Date(integration.last_webhook_at).toLocaleString('ru-RU') : 'ещё не получено'}</p>
                            {form.isDirty && <p className="text-sm text-amber-300">Сохраните изменения перед привязкой webhook.</p>}
                            {!integration.is_active && <p className="text-sm text-zinc-400">Включите интеграцию в настройках для привязки webhook.</p>}
                            <Button className="px-4" onClick={registerWebhook} disabled={registering || form.processing || form.isDirty || !integration.has_token || !integration.is_active}>{registering ? 'Привязка…' : 'Привязать Webhook в Telegram'}</Button>
                        </> : <p className="text-sm text-zinc-400">Сохраните токен бота, чтобы получить Webhook URL и привязать его в Telegram.</p>}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
