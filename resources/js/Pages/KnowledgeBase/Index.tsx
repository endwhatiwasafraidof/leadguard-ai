import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { BookOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import InputError from '@/Components/InputError';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import type { KnowledgeCategory, KnowledgeItem, Paginated } from '@/types/models';

const categories: Record<KnowledgeCategory, string> = { pricing: 'Цены и услуги', faq: 'Частые вопросы', general: 'Общая информация' };
type ItemForm = { title: string; category: KnowledgeCategory; content: string; is_active: boolean; sort_order: number };
const emptyForm: ItemForm = { title: '', category: 'general', content: '', is_active: true, sort_order: 0 };

export default function Index({ items, filters }: { items: Paginated<KnowledgeItem>; filters: { category: KnowledgeCategory | null } }) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<KnowledgeItem | null>(null);
    const [removing, setRemoving] = useState<KnowledgeItem | null>(null);
    const [busy, setBusy] = useState(false);
    const [rowError, setRowError] = useState('');
    const form = useForm<ItemForm>(emptyForm);

    function edit(item: KnowledgeItem | null) {
        setEditing(item);
        form.setData(item ? { title: item.title, category: item.category, content: item.content, is_active: item.is_active, sort_order: item.sort_order } : emptyForm);
        form.clearErrors();
        setOpen(true);
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setOpen(false) };
        if (editing) form.put(route('knowledge-base.update', editing.id), options);
        else form.post(route('knowledge-base.store'), options);
    }

    function toggle(item: KnowledgeItem) {
        setBusy(true);
        setRowError('');
        router.put(route('knowledge-base.update', item.id), {
            title: item.title, category: item.category, content: item.content,
            is_active: !item.is_active, sort_order: item.sort_order,
        }, {
            preserveScroll: true,
            onError: () => setRowError('Не удалось изменить активность элемента.'),
            onFinish: () => setBusy(false),
        });
    }

    function remove() {
        if (!removing) return;
        setBusy(true);
        setRowError('');
        router.delete(route('knowledge-base.destroy', removing.id), {
            preserveScroll: true,
            onSuccess: () => setRemoving(null),
            onError: () => setRowError('Не удалось удалить элемент.'),
            onFinish: () => setBusy(false),
        });
    }

    return (
        <AuthenticatedLayout>
            <Head title="База знаний" />
            <div className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div><h1 className="text-3xl font-semibold tracking-tight">База знаний</h1><p className="mt-2 text-sm text-zinc-400">Услуги, цены и ответы, которые AI использует в разговоре с клиентом.</p></div>
                    <Button className="gap-2 px-4" onClick={() => edit(null)}><Plus className="h-4 w-4" />Добавить элемент</Button>
                </header>
                <div className="flex flex-wrap gap-2" aria-label="Категории базы знаний">
                    <Button className="px-4" variant={filters.category === null ? 'default' : 'outline'} aria-pressed={filters.category === null} onClick={() => router.get(route('knowledge-base.index'), {}, { preserveState: true })}>Все</Button>
                    {(Object.keys(categories) as KnowledgeCategory[]).map((category) => <Button key={category} className="px-4" variant={filters.category === category ? 'default' : 'outline'} aria-pressed={filters.category === category} onClick={() => router.get(route('knowledge-base.index'), { category }, { preserveState: true })}>{categories[category]}</Button>)}
                </div>
                {rowError && <p role="alert" className="text-sm text-red-300">{rowError}</p>}
                {items.data.length === 0 ? (
                    <Card className="border bg-zinc-900/70 p-12 text-center"><BookOpen className="mx-auto h-10 w-10 text-zinc-600" /><p className="mt-4 font-medium">Здесь пока нет элементов</p><p className="mt-2 text-sm text-zinc-400">Добавьте информацию о компании или выберите другую категорию.</p></Card>
                ) : (
                    <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {items.data.map((item) => <Card key={item.id} className="gap-4 border bg-zinc-900/70 p-5 shadow-sm">
                            <CardHeader className="space-y-3 p-0"><div className="flex items-center justify-between gap-3"><Badge variant="outline">{categories[item.category]}</Badge><button type="button" role="switch" aria-checked={item.is_active} aria-label={`Активность: ${item.title}`} disabled={busy} onClick={() => toggle(item)} className={`rounded-full border px-3 py-1 text-xs font-medium focus-visible:ring-2 focus-visible:ring-orange-500 disabled:opacity-50 ${item.is_active ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200' : 'border-zinc-800 bg-zinc-950 text-zinc-400'}`}>{item.is_active ? 'Активен' : 'Выключен'}</button></div><CardTitle className="break-words text-lg font-semibold">{item.title}</CardTitle></CardHeader>
                            <CardContent className="space-y-4 p-0"><p className="line-clamp-6 whitespace-pre-wrap break-words text-sm text-zinc-400">{item.content}</p><div className="flex gap-2 border-t pt-4"><Button variant="outline" className="gap-2 px-3" disabled={busy} onClick={() => edit(item)}><Pencil className="h-4 w-4" />Изменить</Button><Button variant="ghost" className="px-3 text-red-300" disabled={busy} onClick={() => setRemoving(item)} aria-label={`Удалить ${item.title}`}><Trash2 className="h-4 w-4" /></Button></div></CardContent>
                        </Card>)}
                    </div>
                )}
                <div className="flex items-center justify-between text-sm text-zinc-400"><span>Всего: {items.total} · Страница {items.current_page} из {items.last_page}</span><div className="flex gap-2"><Button variant="outline" className="px-3" disabled={!items.prev_page_url} onClick={() => items.prev_page_url && router.get(items.prev_page_url, {}, { preserveState: true })}>Назад</Button><Button variant="outline" className="px-3" disabled={!items.next_page_url} onClick={() => items.next_page_url && router.get(items.next_page_url, {}, { preserveState: true })}>Далее</Button></div></div>
            </div>
            <Dialog open={open} onOpenChange={(value) => { if (!form.processing) setOpen(value); }}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto bg-zinc-900/70 sm:max-w-xl">
                    <DialogHeader><DialogTitle>{editing ? 'Редактирование элемента' : 'Новый элемент'}</DialogTitle><DialogDescription>Добавьте точную информацию, которую бот сможет использовать в ответах.</DialogDescription></DialogHeader>
                    <form onSubmit={save} className="space-y-4">
                        <div className="space-y-2"><Label htmlFor="knowledge-title">Название</Label><Input id="knowledge-title" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} maxLength={255} required /><InputError message={form.errors.title} /></div>
                        <div className="space-y-2"><Label id="knowledge-category-label">Категория</Label><Select value={form.data.category} onValueChange={(value) => { if (value && value in categories) form.setData('category', value as KnowledgeCategory); }}><SelectTrigger className="w-full" aria-labelledby="knowledge-category-label"><SelectValue>{categories[form.data.category]}</SelectValue></SelectTrigger><SelectContent className="bg-zinc-900/70">{Object.entries(categories).map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}</SelectContent></Select><InputError message={form.errors.category} /></div>
                        <div className="space-y-2"><Label htmlFor="knowledge-content">Содержание</Label><Textarea id="knowledge-content" className="min-h-48" value={form.data.content} onChange={(event) => form.setData('content', event.target.value)} maxLength={50000} required /><InputError message={form.errors.content} /></div>
                        <div className="space-y-2"><Label htmlFor="knowledge-order">Порядок отображения</Label><Input id="knowledge-order" type="number" min={0} max={4294967295} step={1} value={form.data.sort_order} onChange={(event) => form.setData('sort_order', Number(event.target.value))} /><InputError message={form.errors.sort_order} /></div>
                        <div><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} className="rounded border-zinc-800 text-orange-400" />Использовать в ответах бота</label><InputError message={form.errors.is_active} /></div>
                        <DialogFooter><Button type="button" variant="outline" className="px-4" disabled={form.processing} onClick={() => setOpen(false)}>Отмена</Button><Button type="submit" className="px-4" disabled={form.processing}>{form.processing ? 'Сохранение…' : 'Сохранить'}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog open={removing !== null} onOpenChange={(value) => { if (!value && !busy) setRemoving(null); }}>
                <DialogContent className="w-[calc(100%-2rem)] bg-zinc-900/70"><DialogHeader><DialogTitle>Удалить элемент?</DialogTitle><DialogDescription>«{removing?.title}» будет удалён из базы знаний компании.</DialogDescription></DialogHeader><DialogFooter><Button variant="outline" className="px-4" disabled={busy} onClick={() => setRemoving(null)}>Отмена</Button><Button className="bg-red-600 px-4 text-white hover:bg-red-700" disabled={busy} onClick={remove}>{busy ? 'Удаление…' : 'Удалить'}</Button></DialogFooter></DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
