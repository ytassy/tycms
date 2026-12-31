<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1;

use YTassy\Tycms\CoreExts\Core\Helper\Language\LanguageProjectionHelper;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormPublicRuntime as FormPublicRuntimeContract;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Runtime\FormPreparationService;
use YTassy\Tycms\CoreExts\Form\Plugin;

/**
 * Prépare une version pour un affichage public.
 *
 * Le service produit une projection de présentation et les valeurs initiales ;
 * il ne décide d'aucune ACL et ne persiste rien. Les conditions sont livrées ;
 * les options dynamiques ne le sont pas encore : une version qui en dépend est
 * déclarée indisponible plutôt que rendue dans un état faux.
 */
final class FormPublicRuntime implements FormPublicRuntimeContract
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * Refuse une version qui dépend d'un lot non livré.
     *
     * @param array<string, mixed> $content
     *
     * @throws FormRuntimeException
     */
    public function assertAvailable(array $content): void
    {
        // Une option dynamique sans scénario de préparation ne peut pas être
        // rendue : elle ne doit jamais devenir un champ libre.
        $displayScenario = $content['automations']['display_scenario'] ?? null;

        foreach ($this->questions($content) as $question) {
            if (($question['config']['options_source']['mode'] ?? null) === 'automation'
                && !is_string($displayScenario)) {
                throw new FormRuntimeException('dynamic_options_unavailable');
            }
        }
    }

    /**
     * @param array<string, mixed> $content Contenu validé d'une version.
     * @param array<string, mixed> $existingAnswers Valeurs d'une réponse autorisée.
     * @return array{content: array<string, mixed>, initial_answers: array<string, mixed>}
     *
     * @throws FormRuntimeException quand la version dépend d'un lot non livré
     */
    public function prepare(
        array $content,
        string $locale,
        int $spaceId,
        array $existingAnswers = [],
        array $preparationContext = [],
    ): array {
        $content = $this->prepareRuntimeContent($content, $locale, $spaceId, $preparationContext);
        $this->assertAvailable($content);

        // Le contenu décodé porte des maps localisées sous forme de tableaux ;
        // le helper Core attend un objet pour sélectionner la variante.
        $localize = fn (mixed $value, string $target): string => $this->languageHelper()
            ->projectLocalizedTextValue(is_array($value) ? (object) $value : $value, $target, $spaceId);

        $answers = $this->plugin->getContentDefaults()->initialAnswers($content, $locale);

        // Les valeurs d'une réponse existante remplacent les défauts, sans
        // ajouter de clé absente de la version.
        foreach ($existingAnswers as $questionId => $value) {
            if (array_key_exists($questionId, $answers)) {
                $answers[$questionId] = $value;
            }
        }

        return [
            'content' => $this->plugin->getContentProjector()->project($content, $locale, $localize),
            'initial_answers' => $answers,
        ];
    }

    /**
     * Applique la préparation d'affichage à une copie du contenu.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function prepareRuntimeContent(
        array $content,
        string $locale,
        int $spaceId,
        array $context = [],
    ): array {
        $service = $this->plugin->getApp()->getOrAddSharedExtensionsClass(FormPreparationService::class);

        return $service->prepare($content, $locale, $spaceId, $context);
    }

    /**
     * @param array<string, mixed> $content
     * @return list<array<string, mixed>>
     */
    private function questions(array $content): array
    {
        $questions = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) === 'question') {
                        $questions[] = $element;
                    }
                }
            }
        }

        return $questions;
    }

    private function languageHelper(): LanguageProjectionHelper
    {
        return $this->plugin->getApp()->getOrAddSharedExtensionsClass(LanguageProjectionHelper::class);
    }
}
