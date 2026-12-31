<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Page;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationTriggers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageRenderContext;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Exécute le scénario d'un composant de page et purifie le HTML produit.
 *
 * Le runner transitoire ne crée ni run, ni step, ni événement outbox. Il
 * n'accepte que les actions pures ou de lecture et exécute le scénario avec les
 * droits de son auteur. Le résultat est une chaîne HTML purifiée avant d'entrer
 * dans la page publique.
 */
final class PageScenarioHtmlHelper extends BaseHelper
{
    public const TRIGGER_ID = CoreAutomationTriggers::PAGE_COMPONENT_RENDER;

    /** @var array<string, true> Évite de répéter le même diagnostic à chaque nœud. */
    private array $logged = [];

    private PageScenarioHelper $scenarios {
        get => $this->getSharedExtensionsClass(PageScenarioHelper::class);
    }

    /**
     * Rendu public ou aperçu d'un nœud lié à un scénario.
     *
     * @throws \Throwable Uniquement pour les erreurs inattendues du moteur ;
     *                    les indisponibilités ordinaires produisent une chaîne vide.
     */
    public function render(PageRenderContext $context, object $node, string $scenarioKey): string
    {
        $scenario = $this->scenarios->findPublished(
            $context->spaceId,
            $scenarioKey,
            self::TRIGGER_ID,
            true,
        );

        if ($scenario === null) {
            $this->logOnce(
                'PAGE_SCENARIO_HTML_UNAVAILABLE',
                'Le scénario du composant de page est indisponible.',
                $context->spaceId,
                true,
            );

            return '';
        }

        $userId = $this->session->getUserId();

        // Le visiteur n'est qu'une donnée d'entrée : le scénario s'exécute avec
        // les droits de son auteur, comme la préparation d'affichage des formulaires.
        $payload = [
            'page' => ['id' => (int) $context->page->id],
            'component' => ['id' => (string) $node->id],
            'locale' => $context->locale,
            'actor' => [
                'type' => $userId !== null && $userId > 0 ? 'user' : 'anonymous',
                'id' => $userId !== null && $userId > 0 ? $userId : null,
            ],
        ];

        try {
            $result = $this->getExtensionService(AutomationServices::class)->runner()->runTransient(
                $context->spaceId,
                self::TRIGGER_ID,
                $scenarioKey,
                $payload,
            );
        } catch (\Throwable $exception) {
            $this->logOnce(
                'PAGE_SCENARIO_HTML_FAILED',
                'Le scénario du composant de page a échoué.',
                $context->spaceId,
                true,
            );
            $this->logException($exception);

            return '';
        }

        return $this->htmlFromResult($result, $context->spaceId);
    }

    /**
     * Contrôle le résultat du runner et purifie la chaîne HTML.
     *
     * @param array<string, mixed> $result
     */
    public function htmlFromResult(array $result, int $spaceId = 0): string
    {
        if (($result['status'] ?? '') !== 'success') {
            $this->logOnce(
                'PAGE_SCENARIO_HTML_FAILED',
                'Le scénario du composant de page n’a pas produit de contenu.',
                $spaceId,
                true,
            );

            return '';
        }

        $output = $result['output'] ?? null;

        if (!is_string($output)) {
            // Une map ou un nombre n'est pas un contenu HTML : le scénario doit
            // renvoyer une chaîne, même vide.
            $this->logOnce(
                'PAGE_SCENARIO_HTML_INVALID_OUTPUT',
                'Le scénario du composant de page n’a pas renvoyé de chaîne HTML.',
                $spaceId,
                false,
            );

            return '';
        }

        if (trim($output) === '') {
            return '';
        }

        return HtmlSanitizer::sanitize($output);
    }

    /** Un seul diagnostic par code et par Space pendant le rendu de la page. */
    private function logOnce(string $code, string $message, int $spaceId, bool $error): void
    {
        $key = $code . ':' . $spaceId;

        if (isset($this->logged[$key])) {
            return;
        }

        $this->logged[$key] = true;

        if ($error) {
            $this->logError($message, ['space_id' => $spaceId], $code, 'automation');

            return;
        }

        $this->logWarning($message, ['space_id' => $spaceId], $code, 'automation');
    }
}
