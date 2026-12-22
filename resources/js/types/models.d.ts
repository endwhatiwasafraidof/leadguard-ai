export type JsonValue = string | number | boolean | null | JsonValue[] | { [key: string]: JsonValue };
export type LeadTemperature = 'hot' | 'warm' | 'cold' | 'spam';
export type LeadStatus = 'new' | 'qualifying' | 'qualified' | 'handoff' | 'closed';
export type KnowledgeCategory = 'pricing' | 'faq' | 'general';
export type BillingPlan = 'free' | 'pro' | 'business';
export interface Payment extends Timestamps {
    id: number;
    workspace_id: number;
    subscription_id: number | null;
    provider: 'demo' | 'yookassa';
    external_payment_id: string | null;
    idempotency_key: string;
    amount: string;
    currency: string;
    status: string;
    confirmation_url: string | null;
    payload: Record<string, JsonValue> | null;
    paid_at: string | null;
}
export type BillingPayment = Pick<Payment, 'id' | 'amount' | 'currency' | 'status' | 'paid_at' | 'created_at'> & { plan: BillingPlan | null };
export interface Tariff { name: string; price: number; leads_limit: number }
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
// Internal delivery records expose only their ID if serialized.
export interface ManagerDelivery {
    id: number;
}
export interface ManagerDeliveryAttempt {
    id: number;
}
export interface Message extends Timestamps {
    id: number;
    workspace_id: number;
    lead_id: number;
    direction: 'incoming' | 'outgoing';
    sender_type: 'client' | 'ai' | 'manager';
    content: string;
    telegram_message_id: string | null;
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
    bot_id: number | null;
    config_version: number;
    bot_username: string | null;
    manager_chat_id: string | null;
    is_active: boolean;
    last_webhook_at: string | null;
}
export interface TelegramSettings extends Pick<TelegramIntegration, 'bot_username' | 'manager_chat_id' | 'is_active' | 'last_webhook_at'> {
    has_token: boolean;
    identity_verified: boolean;
    webhook_url: string;
}
export type DashboardTelegram = Pick<TelegramIntegration, 'bot_username'> & { active: boolean };
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
