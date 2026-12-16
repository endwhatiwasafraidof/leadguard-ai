import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { AuthField } from '@/Components/AuthFields';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { useProfileRequest, type ProfileControls } from '../useProfileRequest';
import { hint, panel } from './FormParts';

export function DeleteUserForm({ controls, open, setOpen, dirty, setDirty }: {
    controls: ProfileControls; open: boolean; setOpen: (open: boolean) => void; dirty: boolean;
    setDirty: (dirty: boolean) => void;
}) {
    const { auth: { user }, workspace } = usePage().props;
    const blocked = user.workspace_id !== null && user.role === 'owner';
    const request = useProfileRequest(controls);
    const trigger = useRef<HTMLButtonElement>(null);
    const [revision, reset] = useState(0);
    const consequence = workspace
        ? 'Аккаунт будет удалён безвозвратно. Вы потеряете доступ к компании. Компания, её данные и аккаунты других участников сохранятся.'
        : 'Аккаунт будет удалён безвозвратно. Войти с этими учётными данными больше не получится.';

    useEffect(() => {
        if (!open) setDirty(false);
    }, [open, setDirty]);

    function toggle(value: boolean) {
        if (controls.busy) return;
        request.clear();
        reset(n => n + 1);
        setOpen(value);
    }

    return (
        <section className={panel}>
            <h2 className="flex items-center gap-3 text-xl font-semibold tracking-tight">
                <Trash2 className="size-5 shrink-0 text-red-300" />Удаление аккаунта
            </h2>
            <p className={hint}>{blocked
                ? 'Вы владелец компании. Чтобы компания не осталась без владельца, удаление вашего аккаунта недоступно.'
                : consequence}</p>
            {!blocked && <>
                <Button ref={trigger} variant="outline" className="h-auto min-h-11 border-red-400/40 px-4 py-2 whitespace-normal text-red-300"
                    disabled={controls.busy} onClick={() => toggle(true)}>Удалить аккаунт</Button>
                <Dialog open={open} onOpenChange={toggle}>
                    <DialogContent showCloseButton={false} initialFocus={() => request.form.current?.querySelector('input')}
                        finalFocus={trigger} className="signal max-h-[95dvh] overflow-y-auto bg-raised wrap-anywhere">
                        <DialogHeader>
                            <DialogTitle>Удалить аккаунт?</DialogTitle>
                            <DialogDescription className={hint}>
                                {consequence} {dirty && 'Несохранённые изменения будут потеряны.'}
                            </DialogDescription>
                        </DialogHeader>
                        <form className="min-w-0 space-y-5" ref={request.form} onSubmit={event => {
                            event.preventDefault();
                            request.submit('delete', route('profile.destroy'), {
                                password: String(new FormData(event.currentTarget).get('delete_password')),
                            }, '', undefined, () => {
                                reset(n => n + 1);
                                setDirty(false);
                            });
                        }}>
                            <AuthField key={revision} name="delete_password" label="Текущий пароль" type="password"
                                onChange={event => { setDirty(event.target.value !== ''); request.clear(); }}
                                autoComplete="current-password" disabled={request.sending} error={request.errors.password} />
                            {request.failure && <p role="alert" tabIndex={-1} className="text-sm text-red-300">{request.failure}</p>}
                            <DialogFooter className="flex-wrap">
                                <Button type="button" variant="outline" className="h-auto min-h-11 whitespace-normal"
                                    disabled={controls.busy} onClick={() => toggle(false)}>Отмена</Button>
                                <Button type="submit" className="h-auto min-h-11 bg-red-300 whitespace-normal text-graphite hover:bg-red-200"
                                    disabled={controls.busy}>{request.sending ? 'Удаляем…' : 'Удалить навсегда'}</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </>}
        </section>
    );
}
