<?php

namespace Aprog\Services;

use Aprog\Exceptions\AprogException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * --- Слава Україні 🇺🇦 ---
 *
 * --------------------------------------------------------------------------
 *  TelegramService — Повноцінний сервіс для Telegram Bot API для надсилання текстових повідомлень
 * --------------------------------------------------------------------------
 *
 * Copyright (c) 2025 AlexProger
 */
class Telegram
{
    protected string $botToken;

    public function __construct(?string $token = null)
    {
        $botToken = $token ?? config('telegram.token');

        if (!is_string($botToken) || trim($botToken) === '') {
            throw new RuntimeException("Telegram token не задано!");
        }

        $this->botToken = $botToken;
    }

    /**
     * Базовий запит до Telegram API
     */
    protected function request(string $method, array $params): array
    {
        $url = "https://api.telegram.org/bot{$this->botToken}/{$method}";
        // Надсилання повідомлення не є ідемпотентним: помилка відповіді може означати, що
        // Telegram отримав повідомлення, тому не повторюємо запит автоматично.
        $params = array_filter($params, fn($v) => !is_null($v));

        try {
            $response = Http::timeout(10)->post($url, $params);
        } catch (Throwable) {
            blockLogError('Telegram API: помилка з’єднання.');
            throw new RuntimeException('Не вдалося звернутись до Telegram API');
        }

        $data = $response->json();
        if ($response->successful() && is_array($data) && ($data['ok'] ?? null) === true) {
            return $data;
        }

        // Відповіді та винятки можуть містити токени або текст повідомлень.
        blockLogError('Telegram API: запит завершився помилкою (HTTP ' . $response->status() . ').');
        throw new RuntimeException('Telegram API повернув помилку');
    }

    /**
     * Відправити текстове повідомлення
     * @throws AprogException
     */
    public function message(
        string $text,
        int|string|null $chatId = null,
        ?string $parseMode = null,
        bool $disableWebPagePreview = false
    ): array {
        try {
            return $this->request('sendMessage', [
                'chat_id' => $this->resolveChatId($chatId),
                'text' => $text,
                'parse_mode' => $this->sanitizeParseMode($parseMode),
                'disable_web_page_preview' => $disableWebPagePreview,
            ]);
        } catch (Throwable $e) {
            throw new AprogException($e->getMessage());
        }
    }

    protected function sanitizeParseMode(?string $parseMode): ?string
    {
        $allowed = config('telegram.mods');

        if (!$parseMode) return null;

        if (in_array($parseMode, $allowed, true)) {
            return $parseMode;
        }

        blockLogError("Непідтримуваний parse_mode. Буде скасовано.");
        return null;
    }

    protected function resolveChatId(int|string|null $chatId): int|string
    {
        $finalId = $chatId ?? config('telegram.user_id');

        if (!$finalId) {
            blockLogError("Не вказано chat_id для Telegram");
            throw new RuntimeException("Не вказано chat_id для Telegram");
        }

        return $finalId;
    }
}
