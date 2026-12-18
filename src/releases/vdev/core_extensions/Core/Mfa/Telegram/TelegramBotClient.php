<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Telegram;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Accès minimal à l'API Bot Telegram, sans dépendance à la session.
 *
 * Les méthodes publiques construisent les charges utiles documentées ; la
 * classe HTTP ne fait que l'appel fixe. Les tests remplacent l'implémentation
 * HTTP dans le registre partagé.
 */
abstract class TelegramBotClient extends BaseHelper
{
    /** @param array<string,mixed> $payload
     *  @return array{ok:bool,result:mixed,error_code:int,description:string}
     */
    abstract public function call(string $token, string $method, array $payload = [], int $timeout = 5): array;

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function getMe(string $token): array
    {
        return $this->call($token, 'getMe', [], 5);
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function deleteWebhook(string $token, bool $dropPendingUpdates = false): array
    {
        return $this->call($token, 'deleteWebhook', [
            'drop_pending_updates' => $dropPendingUpdates,
        ], 5);
    }

    /**
     * @param array<string,mixed> $replyMarkup
     * @return array{ok:bool,result:mixed,error_code:int,description:string}
     */
    public function sendMessage(string $token, string $chatId, string $text, array $replyMarkup = []): array
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, 4096, 'UTF-8'),
            'disable_web_page_preview' => true,
        ];
        if ($replyMarkup !== []) {
            $payload['reply_markup'] = $replyMarkup;
        }

        return $this->call($token, 'sendMessage', $payload, 5);
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function getUpdates(string $token, int $offset, int $limit = 20): array
    {
        return $this->call($token, 'getUpdates', [
            'offset' => max(0, $offset),
            'timeout' => 0,
            'limit' => max(1, min(100, $limit)),
            'allowed_updates' => ['message', 'callback_query'],
        ], 5);
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function answerCallbackQuery(string $token, string $callbackQueryId, string $text, bool $alert = false): array
    {
        return $this->call($token, 'answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => mb_substr($text, 0, 200, 'UTF-8'),
            'show_alert' => $alert,
        ], 5);
    }

    /**
     * @param array<string,mixed> $replyMarkup
     * @return array{ok:bool,result:mixed,error_code:int,description:string}
     */
    public function editMessageReplyMarkup(string $token, string $chatId, int $messageId, array $replyMarkup): array
    {
        return $this->call($token, 'editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup,
        ], 5);
    }
}
