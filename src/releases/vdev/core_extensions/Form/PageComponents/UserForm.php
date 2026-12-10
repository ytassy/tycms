<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageComponent;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormCaptchaContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormSubmissionToken;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;
use YTassy\Tycms\Lib\Forms\Form;

/**
 * Composant de page « Formulaire utilisateur ».
 *
 * La page ne copie jamais les questions : elle référence un formulaire publié
 * du même Space. Le rendu public relit la version publiée actuelle et émet un
 * jeton signé ; les modes aperçu et canevas restent inertes.
 */
final class UserForm extends PageComponent
{
    use TraitFormHelpers;

    public static function getId(): string
    {
        return 'form.user-form';
    }

    public static function getLabel(): string
    {
        return 'Formulaire utilisateur';
    }

    public static function getCategory(): string
    {
        return 'Formulaires';
    }

    public static function getDefaultData(): array
    {
        return ['form_id' => null];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'form_id' => ['type' => ['integer', 'null']],
            ],
        ];
    }

    public static function getPublicVueComponentName(): ?string
    {
        return 'form/user-form';
    }

    public function getGeneralForm(PageEditContext $context): ?Form
    {
        $choices = $this->publishedChoices($context->spaceId);

        return new Form($this, [
            'id' => 'page.component.form.user-form',
            'version' => 1,
            'sections' => [[
                'id' => 'general',
                'label' => 'Formulaire utilisateur',
                'fields' => [[
                    'name' => 'form_id',
                    'type' => 'core.select',
                    'label' => 'Formulaire publié',
                    'required' => true,
                    'options' => $choices,
                ]],
            ]],
        ]);
    }

    public function getEditContext(PageEditContext $context): array
    {
        return ['plg_form_published_forms' => $this->publishedChoices($context->spaceId)];
    }

    public function validateData(object $data, PageNormalizationContext $context): void
    {
        $definition = $this->formDefinitionHelper->findById((int) ($data->form_id ?? 0));

        // La référence doit rester un formulaire publié du Space de la page.
        $this->assert(
            $definition !== null
                && $definition->status === 'active'
                && $definition->space_id === $context->spaceId
                && $definition->published_version_id !== null,
            'Le formulaire choisi doit être publié dans cet espace.',
        );
    }

    public function getPublicProps(object $node, PageRenderContext $context): object
    {
        $definition = $this->formDefinitionHelper->findById((int) ($node->props->form_id ?? 0));

        if ($definition === null || $definition->status !== 'active'
            || $definition->space_id !== $context->spaceId
            || $definition->published_version_id === null) {
            return (object) ['unavailable' => true];
        }

        $version = $this->formVersionHelper->findById($definition->published_version_id);

        if ($version === null || $version->status !== 'published' || $version->form_id !== $definition->id) {
            return (object) ['unavailable' => true];
        }

        $plugin = $this->formPlugin();

        if ($plugin === null) {
            return (object) ['unavailable' => true];
        }

        $content = $this->formVersionHelper->decode($version->content);
        $public = $context->mode === PageRenderMode::PUBLIC;
        $ownerId = 'page:' . $context->page->id . ';node:' . $node->id;

        try {
            $prepared = $plugin->getPublicRuntime()->prepare(
                $content,
                $context->locale,
                $context->spaceId,
                [],
                [
                    'form_id' => $definition->id,
                    'version_id' => $version->id,
                    'owner_extension' => 'plg_form',
                    'owner_type' => 'page-component',
                    'owner_id' => $ownerId,
                    'visitor_user_id' => $this->session->getUserId(),
                    'run_preparation' => $public,
                ],
            );
        } catch (FormRuntimeException) {
            // Préparation ou options dynamiques indisponibles : version indisponible.
            return (object) ['unavailable' => true];
        }

        $token = '';

        // Le contexte du challenge est toujours dérivé du jeton, jamais d'un
        // identifiant reçu du navigateur. En aperçu, aucun challenge n'est créé.
        $claims = [
            'form_id' => $definition->id,
            'version_id' => $version->id,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => $ownerId,
        ];

        if ($public) {
            $service = new FormSubmissionToken((string) ($this->app->getConf()->secret ?? ''));
            $token = $service->issue([
                ...$claims,
                'session_fingerprint' => $service->sessionFingerprint($this->session->getCsrfToken()),
            ]);
        }

        return (object) [
            'content' => $prepared['content'],
            'initial_answers' => $prepared['initial_answers'],
            'token' => $token,
            'mode' => $public ? 'create' : 'preview',
            'locale' => $context->locale,
            'space_id' => $context->spaceId,
            'captcha' => FormCaptchaContext::publicPayload($content, $claims),
            'success_message' => $this->localizedSetting($content, 'success_message', $context),
            'previous_label' => $this->localizedSetting($content, 'previous_label', $context),
            'next_label' => $this->localizedSetting($content, 'next_label', $context),
        ];
    }

    public function render(object $node, PageRenderContext $context): string
    {
        if ($context->mode === PageRenderMode::PUBLIC) {
            return '<p class="user-form-loading" role="status">Chargement du formulaire…</p>';
        }

        return '<p class="text-body-secondary mb-0">Formulaire utilisateur</p>';
    }

    /** @return list<array{value: int, label: string}> */
    private function publishedChoices(int $spaceId): array
    {
        $choices = [];

        foreach ($this->formDefinitionHelper->listBySpaceIds([$spaceId]) as $definition) {
            if ($definition->status !== 'active' || $definition->published_version_id === null) {
                continue;
            }

            $choices[] = ['value' => $definition->id, 'label' => $definition->admin_title];
        }

        return $choices;
    }

    /** @param array<string, mixed> $content */
    private function localizedSetting(array $content, string $key, PageRenderContext $context): string
    {
        $selected = LocalizedText::resolve($content['settings'][$key] ?? '', $context->locale);

        return $this->coreLanguageProjectionHelper->projectLocalizedTextValue(
            $selected,
            $context->locale,
            $context->spaceId,
        );
    }

    private function formPlugin(): ?Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        return $plugin instanceof Plugin ? $plugin : null;
    }
}
