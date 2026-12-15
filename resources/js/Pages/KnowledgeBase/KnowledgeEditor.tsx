import { type FormEvent, useEffect, useRef } from 'react';
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import type { KnowledgeCategory, KnowledgeItem } from '@/types/models';
import { useRequestError } from '@/hooks/useRequestError';
import { useUnsavedChanges } from '@/hooks/useUnsavedChanges';
import { categories, categoryKeys, materialFields } from './knowledge';

type EditorProps = {
    item: KnowledgeItem | null;
    category: KnowledgeCategory | null;
    close: () => void;
};

function FieldError({ id, message }: { id: string; message?: string }) {
    return message && <p role="alert" id={id} className="text-sm text-red-300">{message}</p>;
}

export function KnowledgeEditor({ item, category, close }: EditorProps) {
    const form = useForm(item
        ? { ...materialFields(item), sort_order: String(item.sort_order) }
        : { title: '', category: category ?? 'general', content: '', is_active: true, sort_order: '0' });
    const { data, errors, setData, processing } = form;
    const guard = useUnsavedChanges(form.isDirty, processing, close);
    const [error, setError] = useRequestError(processing);
    const fields = useRef<HTMLFieldSetElement>(null);
    const failure = useRef<HTMLParagraphElement>(null);
    const length = Array.from(data.content.trim()).length;

    // The fieldset remains disabled until Inertia has finished the request.
    useEffect(() => {
        if (processing) return;
        if (error) failure.current?.focus();
        else if (Object.keys(errors).length) fields.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [processing, errors, error]);

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (processing || guard.confirming) return;
        setError('');
        form.clearErrors();
        const order = data.sort_order.trim();
        const issues: Partial<Record<keyof typeof data, string>> = {};
        if (!data.title.trim()) issues.title = 'Укажите название.';
        else if (Array.from(data.title.trim()).length > 255) issues.title = 'Сократите название до 255 символов.';
        if (!data.content.trim()) issues.content = 'Добавьте текст материала.';
        else if (length > 50000) issues.content = 'Сократите текст до 50 000 символов.';
        if (order && (!/^\d+$/.test(order) || Number(order) > 4294967295)) {
            issues.sort_order = 'Укажите целое число от 0 до 4 294 967 295.';
        }
        if (Object.keys(issues).length) {
            form.setError(issues);
            return;
        }

        // The server accepts an omitted sort_order, but never null.
        form.transform(({ sort_order, ...rest }) => order ? { ...rest, sort_order: Number(sort_order) } : rest);
        const options = {
            preserveScroll: true,
            onBefore: guard.allowSubmission,
            onSuccess: close,
        };
        if (item) form.put(route('knowledge-base.update', item.id), options);
        else form.post(route('knowledge-base.store'), options);
    }

    return (
        <Dialog open onOpenChange={open => { if (!open) guard.requestClose(); }}>
            <DialogContent finalFocus={false} className="signal flex max-h-dvh max-w-full flex-col gap-0 overflow-hidden rounded-none bg-panel p-0 sm:max-h-[92dvh] sm:max-w-[min(45rem,94vw)] sm:rounded-2xl">
                <DialogHeader className="border-b px-5 py-5 pr-14 sm:px-7 sm:pr-16">
                    <DialogTitle className="text-xl font-semibold tracking-tight">{item ? 'Редактирование материала' : 'Новый материал'}</DialogTitle>
                    <DialogDescription className="text-ash">Укажите факты, которые бот может сообщать клиентам.</DialogDescription>
                </DialogHeader>
                <form className="flex min-h-0 flex-col" noValidate onSubmit={save} aria-busy={processing}>
                    <div className="overflow-y-auto overscroll-contain px-5 py-6 sm:px-7">
                        <fieldset ref={fields} disabled={processing} className="min-w-0 space-y-5">
                            <div className="space-y-2">
                                <Label htmlFor="knowledge-title">Название</Label>
                                <Input id="knowledge-title" required className="h-11 dark:bg-graphite" placeholder="Например, условия оплаты"
                                    value={data.title} onChange={e => setData('title', e.target.value)}
                                    aria-invalid={!!errors.title} aria-describedby="title-error" />
                                <FieldError id="title-error" message={errors.title} />
                            </div>
                            <div className="grid items-start gap-5 sm:grid-cols-[1.2fr_1fr]">
                                <div className="space-y-2">
                                    <Label htmlFor="knowledge-category">Категория</Label>
                                    <Select value={data.category} disabled={processing} onValueChange={value => {
                                        if (value && value in categories) setData('category', value as KnowledgeCategory);
                                    }}>
                                        <SelectTrigger id="knowledge-category" aria-invalid={!!errors.category} aria-describedby="category-error"
                                            className="w-full data-[size=default]:h-11 dark:bg-graphite">
                                            <SelectValue>{categories[data.category]}</SelectValue>
                                        </SelectTrigger>
                                        <SelectContent className="bg-raised">
                                            {categoryKeys.map(key => <SelectItem key={key} value={key}>{categories[key]}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                    <FieldError id="category-error" message={errors.category} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="knowledge-order">Порядок в списке</Label>
                                    <Input id="knowledge-order" inputMode="numeric" className="h-11 dark:bg-graphite"
                                        value={data.sort_order} onChange={e => setData('sort_order', e.target.value)}
                                        aria-invalid={!!errors.sort_order} aria-describedby="order-hint order-error" />
                                    <FieldError id="order-error" message={errors.sort_order} />
                                    <p id="order-hint" className="text-xs leading-5 text-ash">Меньше число — выше в списке.
                                        {!data.sort_order.trim() && (item ? ' Без значения сохранится прежний порядок.' : ' По умолчанию — 0.')}
                                    </p>
                                </div>
                            </div>
                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <Label htmlFor="knowledge-content">Содержание</Label>
                                    <span id="content-count" className="text-xs text-ash tabular-nums">{length.toLocaleString('ru-RU')} / 50 000</span>
                                </div>
                                <Textarea id="knowledge-content" required className="h-48 min-h-36 field-sizing-fixed px-3 py-3 leading-6 dark:bg-graphite"
                                    placeholder="Опишите услугу, стоимость и условия."
                                    value={data.content} onChange={e => setData('content', e.target.value)}
                                    aria-invalid={!!errors.content} aria-describedby="content-count content-error" />
                                <FieldError id="content-error" message={errors.content} />
                            </div>
                            <div className="space-y-2">
                                <label className="flex min-h-9 cursor-pointer items-center gap-3 font-medium">
                                    <input type="checkbox" checked={data.is_active} className="size-5 rounded border-input bg-graphite text-copper"
                                        onChange={e => setData('is_active', e.target.checked)} aria-invalid={!!errors.is_active} aria-describedby="active-error" />
                                    Использовать в ответах бота
                                </label>
                                <FieldError id="active-error" message={errors.is_active} />
                            </div>
                        </fieldset>
                    </div>
                    <div className="border-t px-5 py-4 sm:px-7">
                        {error && <p role="alert" ref={failure} tabIndex={-1} className="mb-3 text-red-300">{error}</p>}
                        <DialogFooter className="flex-row justify-end">
                            <Button type="button" variant="ghost" className="h-11 px-4" disabled={processing} onClick={guard.requestClose}>Отмена</Button>
                            <Button type="submit" className="h-11 px-5" disabled={processing}>
                                {processing ? <><Loader2 className="motion-safe:animate-spin" />Сохранение…</> : 'Сохранить'}
                            </Button>
                        </DialogFooter>
                    </div>
                </form>
                <Dialog open={guard.confirming} onOpenChange={open => { if (!open) guard.continueEditing(); }}>
                    <DialogContent showCloseButton={false} className="signal max-h-[95dvh] overflow-y-auto bg-raised sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle className="text-lg font-semibold">Закрыть без сохранения?</DialogTitle>
                            <DialogDescription className="text-ash">Изменения в материале будут потеряны.</DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="flex-col">
                            <Button className="h-11 px-4" onClick={guard.continueEditing}>Продолжить редактирование</Button>
                            <Button variant="outline" className="h-11 px-4" onClick={guard.discard}>Не сохранять</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </DialogContent>
        </Dialog>
    );
}
