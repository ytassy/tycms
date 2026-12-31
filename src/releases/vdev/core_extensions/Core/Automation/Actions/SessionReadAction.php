<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\Helper\Session\BrowserSessionPropertyHelper;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;

/**
 * Lit une donnée de la session du navigateur du Space du run.
 *
 * La lecture est une action `read` : elle reste permise en simulation, mais
 * elle ne voit que le contenu déjà présent avant la requête courante, jamais
 * la valeur écrite par le scénario en cours de requête.
 */
final class SessionReadAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $key = ActionArguments::assertString($params['key'] ?? null, $context->span);
        $default = $params['default'] ?? null;
        $path = $params['path'] ?? '';

        if (!is_string($path)) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Le chemin de lecture doit être une chaîne.',
                $context->span,
            );
        }

        try {
            $value = $this->getSharedExtensionsClass(BrowserSessionPropertyHelper::class)->read(
                $context->spaceId,
                $key,
                $default,
                $context,
            );
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }

        // Un chemin vide lit la donnée entière ; un chemin absent retombe sur
        // la valeur par défaut fournie par le scénario.
        if ($path !== '') {
            return $this->getSharedExtensionsClass(BrowserSessionPropertyHelper::class)->path($value, $path) ?? $default;
        }

        return $value;
    }
}
