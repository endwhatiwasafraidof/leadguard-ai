<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Auth\RegisterWorkspaceOwnerAction;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use App\Models\TelegramIntegration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $registerAction = new RegisterWorkspaceOwnerAction();

        $owner = $registerAction->execute(
            companyName: 'Студия веб-разработки «Вектор»',
            ownerName: 'Александр Балтовский',
            email: 'owner@leadguard.demo',
            plainPassword: 'password',
        );

        $workspaceId = $owner->workspace_id;

        $integration = TelegramIntegration::create([
            'workspace_id' => $workspaceId,
            'bot_username' => 'vector_agency_lead_bot',
            'bot_token' => '000000000:DEMO_TOKEN_REPLACE_IN_SETTINGS',
            'webhook_secret' => Str::random(48),
            'manager_chat_id' => '123456789',
            'is_active' => true,
        ]);

        KnowledgeItem::insert([
            [
                'workspace_id' => $workspaceId,
                'title' => 'Разработка корпоративного сайта / лендинга',
                'category' => 'pricing',
                'content' => 'Срок разработки от 10 рабочих дней. Стоимость от 65 000 ₽. Включены дизайн, адаптивная вёрстка, подключение CRM и базовое SEO.',
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'workspace_id' => $workspaceId,
                'title' => 'Разработка Telegram-бота и мини-приложения',
                'category' => 'pricing',
                'content' => 'Срок от 7 дней. Стоимость от 45 000 ₽. Интеграция с ЮKassa, Google Таблицами, Bitrix24 и AmoCRM.',
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'workspace_id' => $workspaceId,
                'title' => 'График работы и условия оплаты',
                'category' => 'faq',
                'content' => 'Работаем по договору с ИП и ООО (без НДС). Оплата 50% предоплата, 50% после приёмки проекта. На связи Пн–Пт с 10:00 до 19:00 МСК.',
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $hotLead = Lead::create([
            'workspace_id' => $workspaceId,
            'telegram_integration_id' => $integration->id,
            'external_chat_id' => '901001',
            'telegram_username' => 'dmitry_stroy',
            'client_name' => 'Дмитрий Соколов',
            'phone' => '+7 (913) 555-34-12',
            'score' => 92,
            'temperature' => 'hot',
            'status' => 'qualified',
            'ai_summary' => 'Нужен лендинг для строительной компании к следующему понедельнику. Бюджет 90 000 ₽, оставил телефон.',
            'extracted_data' => ['budget' => '90 000 ₽', 'urgent' => true, 'niche' => 'Строительство'],
            'last_message_at' => now()->subMinutes(12),
        ]);

        Message::create([
            'workspace_id' => $workspaceId,
            'lead_id' => $hotLead->id,
            'direction' => 'incoming',
            'sender_type' => 'client',
            'content' => 'Добрый день! Сколько стоит лендинг под ключ? Нужно срочно запустить рекламу, бюджет около 90 тыс, мой номер +7 (913) 555-34-12.',
        ]);

        Message::create([
            'workspace_id' => $workspaceId,
            'lead_id' => $hotLead->id,
            'direction' => 'outgoing',
            'sender_type' => 'ai',
            'content' => "По вашему вопросу (Разработка корпоративного сайта / лендинга): Срок разработки от 10 рабочих дней. Стоимость от 65 000 ₽.\n\nСпасибо, зафиксировал все детали! Передал вашу заявку персональному менеджеру, скоро свяжемся.",
            'ai_metadata' => ['driver' => 'demo', 'score' => 92],
        ]);

        $warmLead = Lead::create([
            'workspace_id' => $workspaceId,
            'telegram_integration_id' => $integration->id,
            'external_chat_id' => '901002',
            'telegram_username' => 'elena_marketing',
            'client_name' => 'Елена Морозова',
            'score' => 55,
            'temperature' => 'warm',
            'status' => 'qualifying',
            'ai_summary' => 'Интересуется Telegram-ботом с приёмом оплаты. Бюджет и телефон ещё не уточнены.',
            'extracted_data' => ['matched_topic' => 'Разработка Telegram-бота и мини-приложения'],
            'last_message_at' => now()->subHours(2),
        ]);

        Message::create([
            'workspace_id' => $workspaceId,
            'lead_id' => $warmLead->id,
            'direction' => 'incoming',
            'sender_type' => 'client',
            'content' => 'Привет! Делаете ботов для Telegram с оплатой картой?',
        ]);
    }
}