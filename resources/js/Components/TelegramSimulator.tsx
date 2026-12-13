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

export function TelegramSimulator({ telegram, quotaEmpty }: { telegram: DashboardTelegram; quotaEmpty: boolean }) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState(presets[0][1]);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    async function submit() {
        if (busy || !telegram.active || quotaEmpty || !text.trim()) return;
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
            <Button className="h-10 gap-2 px-3" onClick={() => setOpen(true)}>
                <Send className="size-4" />Тест заявки
            </Button>
            <Dialog open={open} onOpenChange={(value) => { if (!busy) setOpen(value); }}>
                <DialogContent className="signal max-h-[90dvh] w-[calc(100%-2rem)] gap-4 overflow-y-auto bg-panel sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Тест входящей заявки</DialogTitle>
                        <DialogDescription>Проверьте квалификацию на базе знаний вашей компании.</DialogDescription>
                    </DialogHeader>
                    <p className={`rounded-lg border p-3 text-sm ${telegram.active ? 'border-orange-500/25 bg-orange-500/5 text-orange-200' : 'border-zinc-700 text-zinc-400'}`}>
                        {telegram.active ? `Бот активен: ${telegram.bot_username ? '@' + telegram.bot_username : 'username не задан'}` : 'Сохраните активную интеграцию в настройках Telegram.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {presets.map(([label, value]) => (
                            <Button key={label} variant="outline" aria-pressed={text === value} className="h-auto min-h-10 whitespace-normal aria-pressed:border-copper" disabled={busy} onClick={() => setText(value)}>{label}</Button>
                        ))}
                    </div>
                    <label htmlFor="simulation-text" className="text-sm text-zinc-400">Сообщение клиента</label>
                    <Textarea id="simulation-text" className="min-h-32 border-zinc-800 bg-zinc-950 text-zinc-100 focus:border-orange-500"
                        value={text} maxLength={4096} disabled={busy} onChange={(event) => setText(event.target.value)} />
                    <Button disabled={busy || !telegram.active || quotaEmpty || !text.trim()} onClick={submit}>
                        {busy && <Loader2 className="size-4 motion-safe:animate-spin" />}{busy ? 'Обработка…' : 'Создать тестовую заявку'}
                    </Button>
                    <p className="text-sm text-ash">{quotaEmpty ? 'Для теста нужна свободная квота.' : 'Сохраняет лида и ответ AI без отправки в Telegram. Расходует одну заявку из квоты.'}</p>
                    {message && <p role="status" className="rounded-lg border border-zinc-700 p-3 text-sm text-orange-200">{message}</p>}
                </DialogContent>
            </Dialog>
        </>
    );
}
