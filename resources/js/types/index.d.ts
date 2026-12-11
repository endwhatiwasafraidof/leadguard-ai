import type { Subscription, Workspace } from './models';

export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    workspace_id: number | null;
    role: string;
    telegram_chat_id: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    flash: { success: string | null; error: string | null };
    workspace: Pick<Workspace, 'id' | 'name' | 'slug' | 'plan'> | null;
    subscription: Pick<Subscription, 'plan' | 'status' | 'leads_limit' | 'leads_used' | 'ends_at'> | null;
    auth: {
        user: User;
    };
};
