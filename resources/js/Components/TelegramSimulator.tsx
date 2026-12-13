import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Send, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/Components/ui/dialog';
import { Textarea } from '@/Components/ui/textarea';
import type { DashboardTelegram } from '@/types/models';

const presets = [
    ['Горячий клиент с бюджетом', 'Привет! Срочно нужен лендинг, бюджет 80 тыс, мой телефон +7 999 123-45-67'],
    ['Запрос прайса', 'Здравствуйте! Подскажите цены на разработку сайта и сроки запуска.'],
    ['Спам', 'Казино! Быстрый заработок без вложений, раскрутка канала!'],
];

export function TelegramSimulator({ telegram }: { telegram: DashboardTelegram }) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState(presets[0][1]);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    async function submit() {
        if (busy || !telegram.active || !text.trim()) return;
        setBusy(true);
        setMessage('');
        try {
            const xsrf = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice(11);
            const response = await fetch(route('dashboard.simulate'), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) },
                body: JSON.stringify({ text }),
            });
            if (!response.ok) {
                const body: unknown = await response.json().catch(() => null);
                let error = 'Не удалось обработать заявку. Проверьте подключение и квоту.';
                if (body && typeof body === 'object' && 'errors' in body && body.errors && typeof body.errors === 'object' && 'text' in body.errors && Array.isArray(body.errors.text) && typeof body.errors.text[0] === 'string') error = body.errors.text[0];
                throw new Error(error);
            }
            setMessage('Тестовый лид создан. Использована одна заявка из квоты.');
            router.reload({ only: ['leads', 'metrics', 'subscription'] });
        } catch (error: unknown) { setMessage(error instanceof Error ? error.message : 'Ошибка сети. Попробуйте ещё раз.'); }
        finally { setBusy(false); }
    }
    return (
        <>
            <Button className="gap-2 px-4" onClick={() => setOpen(true)}>
                <Send className="h-4 w-4" />Тест заявки (Telegram)
            </Button>
            <Dialog open={open} onOpenChange={(value) => { if (!busy) setOpen(value); }}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto border border-zinc-800 bg-zinc-900 text-zinc-100 sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Тест входящей заявки</DialogTitle>
                        <DialogDescription>Проверьте квалификацию на базе знаний вашей компании.</DialogDescription>
                    </DialogHeader>
                    <p className={`rounded-lg border p-3 text-sm ${telegram.active ? 'border-orange-500/25 bg-orange-500/5 text-orange-200' : 'border-zinc-700 text-zinc-400'}`}>
                        {telegram.active ? `Бот активен: ${telegram.bot_username ? '@' + telegram.bot_username : 'username не задан'}` : 'Сохраните активную интеграцию в настройках Telegram.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {presets.map(([label, value]) => (
                            <Button key={label} variant="outline" disabled={busy} onClick={() => setText(value)}>{label}</Button>
                        ))}
                    </div>
                    <label htmlFor="simulation-text" className="text-sm text-zinc-400">Сообщение клиента</label>
                    <Textarea id="simulation-text" className="min-h-32 border-zinc-800 bg-zinc-950 text-zinc-100 focus:border-orange-500"
                        value={text} maxLength={4096} disabled={busy} onChange={(event) => setText(event.target.value)} />
                    <Button disabled={busy || !telegram.active || !text.trim()} onClick={submit}>
                        {busy && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}Проверить без воркера
                    </Button>
                    <p className="text-xs text-zinc-500">Сохраняет тестового лида и ответ AI без отправки в Telegram. Расходует квоту.</p>
                    {message && <p role="status" className="rounded-lg border border-zinc-700 p-3 text-sm text-orange-200">{message}</p>}
                </DialogContent>
            </Dialog>
        </>
    );
}
