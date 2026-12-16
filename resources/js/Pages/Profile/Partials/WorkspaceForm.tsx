import { usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { AuthField } from '@/Components/AuthFields';
import { useProfileRequest, type ProfileControls } from '../useProfileRequest';
import { hint, panel, SectionTitle, SubmitRow } from './FormParts';

export function WorkspaceForm({ controls, draft, change, dirty }: {
    controls: ProfileControls; draft: string | null; change: (name: string | null) => void; dirty: boolean;
}) {
    const { workspace, auth: { user } } = usePage().props;
    const request = useProfileRequest(controls);
    const title = <SectionTitle icon={Building2} text="Компания" />;

    if (!workspace) return <section className={panel}>{title}<p className={hint}>К аккаунту не привязана компания.</p></section>;
    if (user.role !== 'owner') {
        return (
            <section className={panel}>
                {title}
                <p className="font-medium">{workspace.name}</p>
                <p className={hint}>Изменить название компании может только владелец.</p>
            </section>
        );
    }

    const name = draft ?? workspace.name;
    return (
        <form className={panel} ref={request.form} onSubmit={event => {
            event.preventDefault();
            if (dirty) request.submit('patch', route('profile.workspace.update'), { name }, 'Название сохранено', () => change(null));
        }}>
            {title}
            <AuthField name="company_name" label="Название компании" autoComplete="organization" maxLength={120}
                value={name} onChange={event => { request.clear(); change(event.target.value); }}
                disabled={request.sending} error={request.errors.name} />
            <p className={hint}>Новое название увидят все участники компании.</p>
            <SubmitRow {...request} label="Сохранить название" disabled={!dirty || controls.busy} />
        </form>
    );
}
