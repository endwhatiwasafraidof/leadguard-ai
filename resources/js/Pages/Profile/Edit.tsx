import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { useUnsavedChanges } from '@/hooks/useUnsavedChanges';
import { DeleteUserForm } from './Partials/DeleteUserForm';
import { UpdatePasswordForm } from './Partials/UpdatePasswordForm';
import { UpdateProfileInformationForm } from './Partials/UpdateProfileInformationForm';
import { WorkspaceForm } from './Partials/WorkspaceForm';

export default function Edit({ mustVerifyEmail, status }: { mustVerifyEmail: boolean; status?: string }) {
    const { auth: { user }, workspace } = usePage().props;
    const [personal, setPersonal] = useState<{ name: string; email: string } | null>(null);
    const [company, setCompany] = useState<string | null>(null);
    const [passwordDirty, setPasswordDirty] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [deleteDirty, setDeleteDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const personalDirty = personal !== null && (personal.name !== user.name || personal.email !== user.email);
    const companyDirty = company !== null && company !== workspace?.name;
    const dirty = personalDirty || companyDirty || passwordDirty;
    const guard = useUnsavedChanges(dirty || deleteDirty, busy, () => {
        setPersonal(null);
        setCompany(null);
        setDeleting(false);
        setDeleteDirty(false);
    });
    const controls = { busy, setBusy, allowSubmission: guard.allowSubmission };

    return (
        <AuthenticatedLayout>
            <Head title="Профиль и компания" />
            <div className="mx-auto max-w-[1392px] px-4 py-6 wrap-anywhere sm:px-7 sm:py-9 xl:px-10">
                <header className="mb-6 sm:mb-8">
                    <h1 className="text-[1.7rem] font-semibold tracking-tight sm:text-4xl">Профиль и компания</h1>
                    <p className="mt-2 text-sm leading-6 text-ash">Изменения в каждом разделе сохраняются отдельно.</p>
                </header>
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <div className="grid min-w-0 gap-5">
                        <UpdateProfileInformationForm controls={controls} draft={personal} change={setPersonal}
                            dirty={personalDirty} mustVerifyEmail={mustVerifyEmail} status={status} />
                        <WorkspaceForm controls={controls} draft={company} change={setCompany} dirty={companyDirty} />
                    </div>
                    <div className="grid min-w-0 gap-5">
                        <UpdatePasswordForm controls={controls} setDirty={setPasswordDirty} />
                        <DeleteUserForm controls={controls} open={deleting && !guard.confirming}
                            setOpen={setDeleting} setDirty={setDeleteDirty} dirty={dirty} />
                    </div>
                </div>
            </div>
            <Dialog open={guard.confirming} onOpenChange={open => { if (!open) guard.continueEditing(); }}>
                <DialogContent showCloseButton={false} className="signal max-h-[95dvh] overflow-y-auto bg-raised wrap-anywhere">
                    <DialogHeader>
                        <DialogTitle>Уйти без сохранения?</DialogTitle>
                        <DialogDescription>Несохранённые данные форм будут потеряны.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="flex-col">
                        <Button className="h-auto min-h-11 whitespace-normal" onClick={guard.continueEditing}>Продолжить редактирование</Button>
                        <Button variant="outline" className="h-auto min-h-11 whitespace-normal" onClick={guard.discard}>Не сохранять</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
