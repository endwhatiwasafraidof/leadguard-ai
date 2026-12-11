<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Auth\RegisterWorkspaceOwnerAction;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = app(RegisterWorkspaceOwnerAction::class)->execute('Студия веб-разработки «Вектор»', 'Александр Балтовский', 'owner@leadguard.demo', 'password');
        $workspaceId = $owner->workspace_id;
        $subscription = Subscription::where('workspace_id', $workspaceId)->firstOrFail();
        $subscription->update(['plan' => 'pro', 'leads_limit' => 500, 'leads_used' => 7]);
        $owner->workspace->update(['plan' => 'pro']);
        $integration = TelegramIntegration::create(['workspace_id' => $workspaceId, 'bot_username' => 'vector_agency_lead_bot', 'bot_token' => '000000000:DEMO_TOKEN_REPLACE_IN_SETTINGS', 'webhook_secret' => Str::random(48), 'manager_chat_id' => '123456789', 'is_active' => true]);
        $knowledge = [
            ['Лендинг под ключ', 'pricing', 'От 65 000 ₽. Дизайн, адаптивная вёрстка, форма заявки и подключение аналитики.'],
            ['Интернет-магазин', 'pricing', 'От 180 000 ₽. Каталог, корзина, оплата и интеграция доставки.'],
            ['Telegram-бот', 'pricing', 'От 45 000 ₽. Сценарии диалога, приём заявок и интеграция с CRM.'],
            ['Сроки разработки', 'faq', 'Лендинг — от 10 рабочих дней, магазин — от 30, бот — от 7. Срок фиксируем после согласования задачи.'],
            ['Условия оплаты', 'general', 'Работаем по договору. 50% предоплата, 50% после приёмки. Передаём исходники и предоставляем 30 дней поддержки.'],
        ];
        foreach ($knowledge as $index => [$title, $category, $content]) {
            KnowledgeItem::create(['workspace_id' => $workspaceId, 'title' => $title, 'category' => $category, 'content' => $content, 'is_active' => true, 'sort_order' => $index]);
        }
        $clients = [
            ['Дмитрий Соколов', 'dmitry_stroy', 'hot', 92, '+7 (913) 555-34-12', '90 000 ₽', 'Лендинг для строительной компании. Запуск через три недели, готов обсудить договор.'],
            ['Анна Крылова', 'anna_shop', 'hot', 88, '+7 (916) 555-20-18', '250 000 ₽', 'Интернет-магазин косметики на 300 товаров. Нужны онлайн-оплата и доставка.'],
            ['Елена Морозова', 'elena_marketing', 'warm', 62, null, '60 000 ₽', 'Интересуется Telegram-ботом для записи клиентов. Согласует проект с руководителем.'],
            ['Артём Волков', 'artem_coffee', 'warm', 53, null, '70 000 ₽', 'Лендинг кофейни. Уточняет состав работ, выбирает подрядчика.'],
            ['Мария Лебедева', 'maria_design', 'cold', 28, null, null, 'Запрашивает портфолио. Задача и бюджет пока не определены.'],
            ['Сергей Орлов', 'sergey_start', 'cold', 20, null, null, 'Планирует запуск бизнеса осенью. Сравнивает варианты сайта.'],
            ['Рекламная рассылка', 'promo_channel', 'spam', 5, null, null, 'Нерелевантная массовая реклама продвижения канала.'],
        ];
        foreach ($clients as $index => [$name, $username, $temperature, $score, $phone, $budget, $summary]) {
            $last = now()->subMinutes(12 + $index * 37);
            $lead = Lead::create(['workspace_id' => $workspaceId, 'telegram_integration_id' => $integration->id, 'external_chat_id' => (string) (901001 + $index), 'client_name' => $name, 'telegram_username' => $username, 'phone' => $phone, 'score' => $score, 'temperature' => $temperature, 'status' => match ($temperature) {
                'hot' => 'handoff', 'warm' => 'qualifying', 'spam' => 'closed', default => 'new'
            }, 'ai_summary' => $summary, 'extracted_data' => array_filter(['phone' => $phone, 'budget' => $budget], fn (?string $value): bool => $value !== null), 'last_message_at' => $last]);
            $dialogue = $temperature === 'hot' ? [
                'Здравствуйте! '.$summary,
                'Добрый день! Расскажите, что нужно включить в проект и какой бюджет вы планируете?',
                'Бюджет '.$budget.'. Нужны дизайн, адаптивная версия и сбор заявок.',
                'Выполняем такие проекты по договору, оплата 50/50. Оставьте телефон для обсуждения деталей.',
                'Мой номер '.$phone.'. Можно позвонить завтра после 11:00.',
                'Спасибо! Зафиксировал задачу, бюджет и контакт. Менеджер свяжется с вами для согласования.',
            ] : [$temperature === 'spam' ? 'Предлагаем раскрутку канала, быстрый заработок!' : $summary, $temperature === 'spam' ? 'Спасибо. Здесь принимаются обращения по разработке сайтов и ботов.' : 'Спасибо за интерес! Уточните задачу и удобный способ связи — поможем подобрать решение.'];
            foreach ($dialogue as $position => $text) {
                $client = $position % 2 === 0;
                $at = $last->copy()->subMinutes(count($dialogue) - 1 - $position);
                Message::create(['workspace_id' => $workspaceId, 'lead_id' => $lead->id, 'direction' => $client ? 'incoming' : 'outgoing', 'sender_type' => $client ? 'client' : 'ai', 'content' => $text, 'ai_metadata' => $client ? null : ['driver' => 'demo'], 'created_at' => $at, 'updated_at' => $at]);
            }
        }
        Payment::create(['workspace_id' => $workspaceId, 'subscription_id' => $subscription->id, 'provider' => 'demo', 'external_payment_id' => 'demo-seed-'.Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'amount' => 1990, 'currency' => 'RUB', 'status' => 'succeeded', 'paid_at' => now(), 'payload' => ['plan' => 'pro', 'leads_limit' => 500]]);
    }
}
