import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, BookOpen, CircleHelp, FileText, Loader2, Pencil, Plus, Tag, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import type { KnowledgeCategory, KnowledgeItem, Paginated } from '@/types/models';
import { useRequestError } from '@/hooks/useRequestError';
import { categories, categoryKeys, materialFields } from './knowledge';
import { KnowledgeEditor } from './KnowledgeEditor';

type Props = { items: Paginated<KnowledgeItem>; filters: { category: KnowledgeCategory | null } };
type Operation = 'loading' | 'deleting' | number;
const icons = { pricing: Tag, faq: CircleHelp, general: FileText };
const choices = [null, ...categoryKeys];

export default function Index({ items, filters: { category } }: Props) {
    const [editor, setEditor] = useState<{ item: KnowledgeItem | null } | null>(null);
    const [removing, setRemoving] = useState<KnowledgeItem | null>(null);
    const [operation, setOperation] = useState<Operation | null>(null);
    const busy = operation !== null;
    const [error, setError] = useRequestError(busy);
    const opener = useRef<HTMLElement | null>(null);
    const outOfRange = items.current_page > items.last_page;

    function load(url: string, replace = false) {
        if (busy) return;
        setError('');
        setOperation('loading');
        router.get(url, {}, {
            preserveState: true,
            replace,
            onError: () => setError('Не удалось загрузить материалы. Попробуйте ещё раз.'),
            onFinish: () => setOperation(null),
        });
    }

    // A deletion or category change may remove the last row on the last page.
    useEffect(() => {
        if (outOfRange && !editor && !busy && !error) {
            load(route('knowledge-base.index', { category, page: items.last_page }), true);
        }
    }, [outOfRange, editor, busy, error, category, items.last_page]);

    function edit(item: KnowledgeItem | null, trigger: HTMLElement) {
        opener.current = trigger;
        setError('');
        setEditor({ item });
    }

    // Wait for the replacement page if the trigger disappeared with its row.
    useEffect(() => {
        if (editor || removing || busy || outOfRange || !opener.current) return;
        const frame = requestAnimationFrame(() => {
            const trigger = opener.current;
            (trigger?.isConnected ? trigger : document.getElementById('add-material'))?.focus();
            opener.current = null;
        });
        return () => cancelAnimationFrame(frame);
    }, [editor, removing, busy, outOfRange]);

    function toggle(item: KnowledgeItem) {
        if (busy) return;
        setOperation(item.id);
        setError('');
        router.put(route('knowledge-base.update', item.id), { ...materialFields(item), is_active: !item.is_active }, {
            preserveScroll: true,
            onError: () => setError('Не удалось изменить активность материала. Попробуйте ещё раз.'),
            onFinish: () => setOperation(null),
        });
    }

    function remove() {
        if (!removing || busy) return;
        setOperation('deleting');
        setError('');
        router.delete(route('knowledge-base.destroy', removing.id), {
            preserveScroll: true,
            onSuccess: () => setRemoving(null),
            onError: () => setError('Не удалось удалить материал. Попробуйте ещё раз.'),
            onFinish: () => setOperation(null),
        });
    }

    return (
        <AuthenticatedLayout>
            <Head title="База знаний" />
            <div className="mx-auto max-w-[1480px] px-4 py-6 sm:px-7 sm:py-9 xl:px-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-[1.7rem] font-semibold tracking-tight sm:text-4xl">База знаний</h1>
                        <p className="mt-2 text-sm leading-6 text-ash">Бот использует активные материалы, когда отвечает клиентам.</p>
                    </div>
                    <Button id="add-material" className="h-11 w-full px-4 sm:w-auto" aria-haspopup="dialog"
                        disabled={busy} onClick={e => edit(null, e.currentTarget)}><Plus />Добавить материал</Button>
                </header>
                <div className="mt-6 mb-4 flex flex-wrap items-center justify-between gap-3 sm:mt-8 sm:mb-5">
                    <div role="group" aria-label="Категории материалов" className="grid w-full grid-cols-2 gap-1 sm:flex sm:w-auto sm:flex-wrap">
                        {choices.map(key => (
                            <button key={key ?? 'all'} aria-pressed={category === key} disabled={busy}
                                onClick={() => load(route('knowledge-base.index', key ? { category: key } : {}))}
                                className="min-h-10 rounded-lg px-2 text-[13px] font-medium text-ash transition-colors hover:bg-panel hover:text-white disabled:opacity-60 aria-pressed:bg-[#373532] aria-pressed:text-white sm:px-3 sm:text-sm">
                                {key ? categories[key] : 'Все материалы'}
                            </button>
                        ))}
                    </div>
                    <p role="status" className="flex items-center gap-2 text-sm text-ash tabular-nums">
                        {operation === 'loading' ? <><Loader2 className="size-4 motion-safe:animate-spin" />Загрузка…</>
                            : <>{category ? 'В категории' : 'Всего материалов'} <span className="font-medium text-white">{items.total}</span></>}
                    </p>
                </div>
                {error && !removing && <p role="alert" className="mb-4 text-sm text-red-300">{error}</p>}
                <section aria-label="Материалы" aria-busy={busy} className="rounded-xl border bg-panel">
                    {items.data.length === 0 && (
                        <div className="px-5 py-14 text-center">
                            <BookOpen className="mx-auto mb-4 size-8 text-copper" />
                            <h2 className="font-semibold">{outOfRange ? 'На этой странице нет материалов' : category ? 'В категории пока нет материалов' : 'База знаний пока пуста'}</h2>
                            <p className="mt-2 text-sm leading-6 text-ash">{outOfRange ? 'Вернитесь к списку материалов.' : category
                                ? 'Добавьте материал в эту категорию или откройте весь список.'
                                : 'Начните с описания услуги, прайса или ответа на частый вопрос.'}</p>
                            {(category || outOfRange) && <Button variant="outline" className="mt-5 px-4" disabled={busy}
                                onClick={() => load(route('knowledge-base.index'))}>Показать все материалы</Button>}
                        </div>
                    )}
                    <ul className="divide-y">
                        {items.data.map(item => {
                            const Icon = icons[item.category];
                            return (
                                <li key={item.id} className="grid min-w-0 items-center gap-3 px-4 py-4 transition-colors first:rounded-t-xl last:rounded-b-xl hover:bg-raised/50 sm:grid-cols-[1fr_auto] sm:gap-6 sm:px-6 sm:py-5">
                                    <div className="min-w-0">
                                        <p className="flex items-center gap-2 text-xs font-medium text-ash">
                                            <Icon className="size-4 text-copper" />{categories[item.category]}
                                        </p>
                                        <h2 className="mt-2 line-clamp-2 text-base leading-6 font-semibold tracking-tight wrap-anywhere">{item.title}</h2>
                                        <p className="mt-1 line-clamp-2 max-w-[80ch] text-sm leading-[1.55] whitespace-pre-line text-[#c4c2bc] wrap-anywhere">{item.content}</p>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 sm:gap-5">
                                        <div className="w-40">
                                            <button role="switch" aria-checked={item.is_active} disabled={busy} aria-label={`Использовать в ответах: ${item.title}`}
                                                onClick={() => toggle(item)} className="group flex min-h-10 items-center gap-2.5 rounded text-sm font-medium disabled:cursor-wait">
                                                <span className="flex h-5 w-9 shrink-0 items-center rounded-full bg-[#64645f] px-0.5 group-aria-checked:bg-copper">
                                                    <span className="size-4 rounded-full bg-white transition-transform group-aria-checked:translate-x-4 group-aria-checked:bg-graphite" />
                                                </span>
                                                {operation === item.id ? 'Сохранение…' : item.is_active ? 'Активен' : 'Выключен'}
                                            </button>
                                            {!item.is_active && <p className="text-xs leading-5 text-ash">Бот не использует в ответах</p>}
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <Button variant="ghost" size="icon-lg" disabled={busy} aria-haspopup="dialog" aria-label={`Изменить: ${item.title}`}
                                                className="text-ash hover:text-copper" onClick={e => edit(item, e.currentTarget)}><Pencil /></Button>
                                            <Button variant="ghost" size="icon-lg" disabled={busy} aria-haspopup="dialog" aria-label={`Удалить: ${item.title}`}
                                                className="text-ash hover:text-red-300" onClick={e => {
                                                    opener.current = e.currentTarget;
                                                    setError('');
                                                    setRemoving(item);
                                                }}><Trash2 /></Button>
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </section>
                {items.last_page > 1 && !outOfRange && (
                    <nav aria-label="Страницы материалов" className="mt-5 flex flex-wrap items-center justify-between gap-3 text-sm text-ash">
                        <span>Страница {items.current_page} из {items.last_page}</span>
                        <div className="flex gap-2">
                            <Button variant="outline" className="h-10" disabled={busy || !items.prev_page_url}
                                onClick={() => items.prev_page_url && load(items.prev_page_url)}><ArrowLeft />Назад</Button>
                            <Button variant="outline" className="h-10" disabled={busy || !items.next_page_url}
                                onClick={() => items.next_page_url && load(items.next_page_url)}>Далее<ArrowRight /></Button>
                        </div>
                    </nav>
                )}
            </div>
            {editor && <KnowledgeEditor item={editor.item} category={category} close={() => setEditor(null)} />}
            <Dialog open={!!removing} onOpenChange={open => {
                if (!open && !busy) { setRemoving(null); setError(''); }
            }}>
                <DialogContent className="signal max-h-[90dvh] overflow-y-auto bg-panel" finalFocus={false}>
                    <DialogHeader>
                        <DialogTitle className="pr-7 text-lg font-semibold">Удалить материал?</DialogTitle>
                        <DialogDescription className="leading-6 wrap-anywhere text-ash">«{removing?.title}» будет удалён из базы знаний. Восстановить материал не получится.</DialogDescription>
                    </DialogHeader>
                    {error && <p role="alert" className="text-red-300">{error}</p>}
                    <DialogFooter>
                        <Button variant="outline" disabled={busy} className="h-11 px-4" onClick={() => { setRemoving(null); setError(''); }}>Отмена</Button>
                        <Button disabled={busy} className="h-11 bg-red-300 px-4 text-graphite hover:bg-red-200" onClick={remove}>{busy ? 'Удаление…' : 'Удалить'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
