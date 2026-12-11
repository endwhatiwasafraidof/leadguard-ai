export type JsonValue = string | number | boolean | null | JsonValue[] | { [key: string]: JsonValue };
export type LeadTemperature = 'hot' | 'warm' | 'cold' | 'spam';
export type LeadStatus = 'new' | 'qualifying' | 'qualified' | 'handoff' | 'closed';
export type KnowledgeCategory = 'pricing' | 'faq' | 'general';
interface Timestamps {
    created_at: string;
    updated_at: string;
}
export interface Workspace extends Timestamps {
    id: number;
    name: string;
    slug: string;
    plan: string;
    settings: Record<string, JsonValue> | null;
}
export interface Subscription extends Timestamps {
    id: number;
    workspace_id: number;
    plan: string;
    status: 'active' | 'past_due' | 'canceled';
    leads_limit: number;
    leads_used: number;
    starts_at: string;
    ends_at: string | null;
    auto_renew: boolean;
}
export interface Lead extends Timestamps {
    id: number;
    workspace_id: number;
    telegram_integration_id: number | null;
    external_chat_id: string;
    telegram_username: string | null;
    client_name: string | null;
    phone: string | null;
    email: string | null;
    score: number;
    temperature: LeadTemperature;
    status: LeadStatus;
    ai_summary: string | null;
    extracted_data: Record<string, JsonValue> | null;
    last_message_at: string | null;
    messages?: Message[];
}
export interface Message extends Timestamps {
    id: number;
    workspace_id: number;
    lead_id: number;
    direction: 'incoming' | 'outgoing';
    sender_type: 'client' | 'ai' | 'manager';
    content: string;
    telegram_message_id: string | null;
    ai_metadata: Record<string, JsonValue> | null;
}
export interface KnowledgeItem extends Timestamps {
    id: number;
    workspace_id: number;
    title: string;
    category: KnowledgeCategory;
    content: string;
    is_active: boolean;
    sort_order: number;
}
// Only public serialized fields: credentials are hidden by the model.
export interface TelegramIntegration extends Timestamps {
    id: number;
    workspace_id: number;
    bot_username: string | null;
    manager_chat_id: string | null;
    is_active: boolean;
    last_webhook_at: string | null;
}
export interface TelegramSettings extends Pick<TelegramIntegration, 'bot_username' | 'manager_chat_id' | 'is_active' | 'last_webhook_at'> {
    has_token: boolean;
    webhook_url: string;
}
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
