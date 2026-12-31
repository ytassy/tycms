<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;

/**
 * Envoie un message aux canaux de scénario configurés dans le Space.
 *
 * Retourne vrai uniquement si tous les canaux demandés ont accepté le message.
 * Un échec est signalé au scénario, sans interrompre le run par lui-même.
 */
final class NotifyAction extends CoreAutomationAction
{
    /** @var list<string> */
    private const CHANNELS = ['telegram', 'slack', 'discord'];

    public function execute(ActionContext $context, array $params): mixed
    {
        $message = ActionArguments::assertString($params['message'] ?? null, $context->span);

        if (trim($message) === '') {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Le message de notification est vide.',
                $context->span,
            );
        }

        $title = $params['title'] ?? null;

        if ($title !== null) {
            $title = ActionArguments::assertString($title, $context->span);
        }

        $title = is_string($title) && trim($title) !== '' ? trim($title) : 'Automatisation';
        $channels = $this->channels($params['channels'] ?? null, $context);

        try {
            $result = $this->getExtensionService(AutomationServices::class)->notifications()->sendScenario(
                $context->spaceId,
                $title,
                $message,
                $channels,
            );
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }

        return $result['sent'] !== [] && $result['failed'] === [];
    }

    /** @return list<string>|null */
    private function channels(mixed $value, ActionContext $context): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Le paramètre channels doit être une liste de canaux.',
                $context->span,
            );
        }

        $channels = [];

        foreach ($value as $channel) {
            $channel = strtolower(trim(ActionArguments::assertString($channel, $context->span)));

            if (!in_array($channel, self::CHANNELS, true)) {
                throw ActionArguments::error(
                    AutomationActionErrorCode::INVALID_ARGUMENT,
                    'Canal de notification inconnu : ' . $channel . '.',
                    $context->span,
                );
            }

            $channels[$channel] = true;
        }

        return array_keys($channels);
    }
}
