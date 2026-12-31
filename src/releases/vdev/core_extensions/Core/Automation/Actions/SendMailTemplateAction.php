<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobQueue;
use YTassy\Tycms\CoreExts\Core\Mail\SendMailTemplateJobHandler;

/** Envoie un modèle d'e-mail déclaré dans le Space du run. */
final class SendMailTemplateAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $template = ActionArguments::assertString($params['template'] ?? null, $context->span);
        $to = ActionArguments::assertString($params['to'] ?? null, $context->span);
        $vars = $params['vars'] ?? [];

        if (!is_array($vars)) {
            throw ActionArguments::typeError('array', $vars, $context->span);
        }

        try {
            $this->queue()->enqueue(
                SendMailTemplateJobHandler::create($template, $to, $vars, $context->spaceId),
            );
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }

        return true;
    }

    /** Le scénario n'envoie plus le message : il le confie à la file. */
    private function queue(): JobQueue
    {
        /** @var JobQueue $queue */
        $queue = $this->getSharedExtensionsClass(JobQueue::class);

        return $queue;
    }
}