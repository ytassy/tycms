<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Controller;

use YTassy\Tycms\CoreExts\Automation\Traits\TraitAutomationWF;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Security\ExtensionApi\V1\AnnotationsController\SecurityDoNotCheckPatterns;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\NoTransaction;

/**
 * Endpoint du serveur MCP (JSON-RPC 2.0, transport Streamable HTTP).
 *
 * La route est sans CSRF : elle authentifie le demandeur par jeton d'API. Le
 * WAF est désactivé car elle reçoit du code destiné au langage de scénario.
 * La réponse est un JSON-RPC brut, jamais l'enveloppe API du CMS.
 */
#[Controller(name: 'automation_mcp', isApi: true, path: 'ai/mcp', withoutCsrf: true)]
#[SecurityDoNotCheckPatterns]
final class AutomationMcpController extends BaseController
{
    use TraitAutomationWF;

    /**
     * La route ne doit pas ouvrir de transaction : l'exécution possède sa
     * propre transaction dans une Application isolée. Une transaction de route
     * retiendrait les verrous de l'audit (FK vers le Space) et bloquerait les
     * actions qui verrouillent le Space, notamment dans le Space racine.
     */
    #[NoTransaction]
    #[ControllerMethod(name: 'endpoint', path: '', methods: [RequestMethod::POST])]
    public function endpoint(): Response
    {
        return $this->wfAutomationMcp->endpoint($this->request);
    }

    /**
     * Guide lisible : architecture d'exécution et syntaxe du langage.
     *
     * GET authentifié par le même jeton d'API que l'endpoint JSON-RPC, pour
     * qu'un humain ou un agent puisse lire la documentation dans un navigateur
     * ou avec curl, sans passer par un appel d'outil.
     */
    #[ControllerMethod(name: 'guide', path: 'guide', methods: [RequestMethod::GET])]
    public function guide(): Response
    {
        return $this->wfAutomationMcp->guide($this->request);
    }

    /** Référence complète : guide, fonctions standard et actions métier. */
    #[ControllerMethod(name: 'reference', path: 'reference', methods: [RequestMethod::GET])]
    public function reference(): Response
    {
        return $this->wfAutomationMcp->reference($this->request);
    }
}
