<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Page;

use YTassy\Tycms\CoreExts\Automation\Traits\TraitAutomationHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Résolution des scénarios référencés par un composant de page.
 *
 * Le bouton de page et le composant HTML de scénario partagent le même contrat :
 * scénario actif, version publiée, déclencheur attendu et, lorsque le rendu
 * l'exige, mode Auteur avec un auteur publié. Le cache est limité à la requête.
 */
final class PageScenarioHelper extends BaseHelper
{
    use TraitAutomationHelpers;

    /** @var array<string, object|null> */
    private array $publishedCache = [];

    public function automationEnabled(): bool
    {
        return isset($this->app->getExtensions()['plg_automation']);
    }

    /**
     * Scénario utilisable pour un déclencheur, ou null.
     *
     * `$requireAuthor` impose le mode Auteur et un auteur publié : c'est le
     * contrat d'une exécution transitoire, qui tourne avec les droits de
     * l'auteur et jamais avec ceux du visiteur.
     */
    public function findPublished(
        int $spaceId,
        string $key,
        string $triggerId,
        bool $requireAuthor = false,
    ): ?object {
        if (!$this->automationEnabled()
            || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $key) !== 1) {
            return null;
        }

        $cacheKey = $spaceId . ':' . $triggerId . ':' . ($requireAuthor ? 'author' : 'trigger') . ':' . $key;

        if (array_key_exists($cacheKey, $this->publishedCache)) {
            return $this->publishedCache[$cacheKey];
        }

        $scenario = $this->automationRepository->findScenarioByKey($spaceId, $key);
        $published = null;

        if ($scenario !== null && (string) $scenario->status === 'active') {
            $trigger = $this->automationRepository->findTrigger((int) $scenario->id);
            $authorReady = !$requireAuthor
                || ((string) $scenario->principal_mode === 'author'
                    && (int) ($scenario->execution_user_id ?? 0) > 0);

            if ($trigger !== null
                && (string) $trigger->trigger_id === $triggerId
                && (int) $trigger->enabled === 1
                && $authorReady
                && $this->automationRepository->findPublishedVersion((int) $scenario->id) !== null) {
                $published = $scenario;
            }
        }

        return $this->publishedCache[$cacheKey] = $published;
    }

    /** Refuse une clé qui ne pourra jamais produire de contenu. */
    public function assertScenarioKey(
        int $spaceId,
        string $key,
        string $triggerId,
        string $triggerLabel,
        bool $requireAuthor = false,
    ): void {
        if (!$this->automationEnabled()) {
            ExceptionResponse::throwWarning('L’automatisation n’est pas disponible.');
        }

        if (preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $key) !== 1) {
            ExceptionResponse::throwWarning('Clé de scénario invalide.');
        }

        $scenario = $this->automationRepository->findScenarioByKey($spaceId, $key);

        if ($scenario === null || (string) $scenario->status !== 'active') {
            ExceptionResponse::throwWarning('Scénario introuvable ou inactif.');
        }

        $trigger = $this->automationRepository->findTrigger((int) $scenario->id);

        if ($trigger === null
            || (string) $trigger->trigger_id !== $triggerId
            || (int) $trigger->enabled !== 1) {
            ExceptionResponse::throwWarning(
                'Le scénario doit avoir le déclencheur « ' . $triggerLabel . ' ».',
            );
        }

        if (!$requireAuthor) {
            return;
        }

        if ((string) $scenario->principal_mode !== 'author') {
            ExceptionResponse::throwWarning('Le scénario doit utiliser le mode Auteur.');
        }

        if ((int) ($scenario->execution_user_id ?? 0) <= 0) {
            ExceptionResponse::throwWarning('Le scénario n’a pas d’auteur publié.');
        }
    }

    /**
     * Choix proposés dans l'éditeur.
     *
     * L'appelant contrôle la permission de lecture des automatisations ; ce
     * helper ne renvoie que des scénarios actifs, publiés et exécutables.
     *
     * @return list<array{value:string, label:string}>
     */
    public function choices(int $spaceId, string $triggerId, bool $requireAuthor = true): array
    {
        if (!$this->automationEnabled()) {
            return [];
        }

        $options = [];

        foreach ($this->automationRepository->findActiveScenariosForTrigger($spaceId, $triggerId) as $row) {
            if ($requireAuthor
                && ((string) $row->principal_mode !== 'author'
                    || (int) ($row->execution_user_id ?? 0) <= 0)) {
                continue;
            }

            $options[] = [
                'value' => (string) $row->scenario_key,
                'label' => (string) $row->scenario_name,
            ];
        }

        return $options;
    }
}
