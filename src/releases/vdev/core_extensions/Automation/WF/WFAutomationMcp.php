<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\WF;

use YTassy\Tycms\CoreExts\Automation\Mcp\McpProtocol;
use YTassy\Tycms\CoreExts\Automation\Traits\TraitAutomationHelpers;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;

/**
 * Point d'entrée métier du serveur MCP.
 *
 * Le workflow ne porte plus le protocole : `McpProtocol` (helpers partagés) le
 * gère. Ce point d'entrée garde la frontière WF pour l'adaptation HTTP et les
 * futurs contrôles transverses.
 */
final class WFAutomationMcp extends BaseWF
{
    use TraitAutomationHelpers;

    public function endpoint(Request $request): Response
    {
        return $this->mcpProtocol->handle($request);
    }

    /**
     * Guide Markdown, servi après vérification du même jeton que l'endpoint.
     *
     * L'authentification est faite ici, dans le WF : la route GET reste sans
     * session ni CSRF, comme `POST /ai/mcp`.
     */
    public function guide(Request $request): Response
    {
        if ($this->documentContext($request) === null) {
            return $this->authenticationRequired();
        }

        return $this->mcpProtocol->guideDocument();
    }

    /** Référence Markdown complète (guide, fonctions standard, actions). */
    public function reference(Request $request): Response
    {
        $context = $this->documentContext($request);

        if ($context === null) {
            return $this->authenticationRequired();
        }

        return $this->mcpProtocol->referenceDocument(
            isset($context['user_id']) ? (int) $context['user_id'] : null,
            isset($context['space_id']) ? (int) $context['space_id'] : null,
        );
    }

    /**
     * Contexte d'authentification des documents.
     *
     * Deux modes, strictement distincts, sont acceptés pour lire la
     * documentation (routes GET, sans effet, donc sans CSRF) :
     *
     * - mode session : une session ROOT ouverte, pour la lecture humaine dans
     *   un navigateur ; le jeton n'est alors pas exigé, et le contexte porte le
     *   compte et le Space de la session ;
     * - mode jeton : un jeton d'API de compte de service, pour un client MCP ;
     *   le contexte porte le compte et le Space d'exécution du jeton.
     *
     * Aucun mode ne s'additionne à l'autre : chacun suffit seul, et la même
     * requête qui échoue aux deux est refusée en 401. Une session ordinaire ne
     * suffit jamais, la documentation décrivant le moteur et ses actions.
     *
     * Le contexte permet à la référence d'indiquer les actions autorisées pour
     * le compte. Un tableau vide signifie « authentifié, contexte inconnu ».
     *
     * @return array<string, mixed>|null
     */
    private function documentContext(Request $request): ?array
    {
        // Mode session ROOT : aucun jeton n'est lu dans ce cas.
        if ($this->isRootSession()) {
            $userId = $this->session->getUserId();
            $spaceId = $this->session->getSpaceId();

            return $userId !== null && $spaceId !== null
                ? ['user_id' => $userId, 'space_id' => $spaceId]
                : [];
        }

        // Mode jeton : la seule preuve d'identité restante. `resolveToken()`
        // vérifie le hachage, l'expiration, la révocation et le compte.
        return $this->mcpProtocol->resolveToken($request);
    }

    /**
     * Une session ROOT ouverte donne lecture sans jeton.
     *
     * `AclHelper` résout le principal depuis la session de l'Application ;
     * hors exécution MCP, c'est la session HTTP du navigateur.
     */
    private function isRootSession(): bool
    {
        try {
            return $this->coreServices->acl()->isRoot();
        } catch (\Throwable) {
            // Aucune session utilisable : on passe au mode jeton, sans exposer
            // la cause au client.
            return false;
        }
    }

    private function authenticationRequired(): Response
    {
        return new Response(
            ['Content-Type' => 'text/plain; charset=utf-8', 'WWW-Authenticate' => 'Bearer'],
            'Authentification requise : session ROOT ou jeton d’API.',
            401,
        );
    }
}
