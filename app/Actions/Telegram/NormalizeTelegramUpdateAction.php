<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use JsonException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class NormalizeTelegramUpdateAction
{
    private const MAX_TELEGRAM_ID = 4_503_599_627_370_495;

    /** @return array<string, mixed>|null Null acknowledges a delivery the worker does not process. */
    public function execute(string $body): ?array
    {
        try {
            $update = json_decode($body, associative: false, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BadRequestHttpException;
        }
        if (! $update instanceof stdClass || ! is_int($update->update_id ?? null) || $update->update_id < 1) {
            throw new BadRequestHttpException;
        }

        if (! property_exists($update, 'message')) {
            // Telegram adds new object-valued update types. Their internal schema is not consumed here.
            foreach ($update as $value) {
                if ($value instanceof stdClass) {
                    return null;
                }
            }
            throw new BadRequestHttpException;
        }

        $message = $update->message;
        if (! $message instanceof stdClass || ! is_int($message->message_id ?? null) || $message->message_id < 0
            || ! ($message->chat ?? null) instanceof stdClass || ! $this->validId($message->chat->id ?? null)) {
            throw new BadRequestHttpException;
        }
        if (! property_exists($message, 'text')) {
            return null;
        }
        $from = $message->from ?? null;
        if (! $from instanceof stdClass || ! $this->validId($from->id ?? null) || $from->id < 1
            || ! is_bool($from->is_bot ?? null) || ! is_string($from->first_name ?? null) || $from->first_name === ''
            || ! is_string($message->text) || trim($message->text) === '' || mb_strlen($message->text) > 4096) {
            throw new BadRequestHttpException;
        }
        $sender = ['first_name' => $from->first_name, 'is_bot' => $from->is_bot];
        foreach (['last_name', 'username'] as $field) {
            if (property_exists($from, $field)) {
                if (! is_string($from->$field) || mb_strlen($from->$field) > 255) {
                    throw new BadRequestHttpException;
                }
                $sender[$field] = $from->$field;
            }
        }
        if (mb_strlen(trim($from->first_name.' '.($sender['last_name'] ?? ''))) > 255 || mb_strlen($from->first_name) > 255) {
            throw new BadRequestHttpException;
        }
        if ($from->is_bot || $message->message_id === 0) {
            return null;
        }

        return ['message' => [
            'message_id' => $message->message_id, 'chat' => ['id' => $message->chat->id],
            'from' => $sender, 'text' => $message->text,
        ]];
    }

    private function validId(mixed $id): bool
    {
        return is_int($id) && $id !== 0 && abs($id) <= self::MAX_TELEGRAM_ID;
    }
}
