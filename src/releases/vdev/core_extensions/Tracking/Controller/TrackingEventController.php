<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;

/**
 * Endpoint du script navigateur.
 *
 * Le beacon est sans CSRF : la clé de session aléatoire et l'appartenance de
 * la page à cette session servent de capacité. Les types, tailles et valeurs
 * sont bornés dans le récepteur. Le script lui-même est un asset Core statique.
 */
#[Controller(name: 'tracking_event_', isApi: true, path: 'tracking', withoutCsrf: true)]
final class TrackingEventController extends BaseController
{
    use TraitTrackingHelpers;

    #[ControllerMethod(name: 'event', path: 'api/event', methods: [RequestMethod::POST])]
    public function event(): Response
    {
        $status = $this->trackingEventReceiver->receive($this->request);

        return new Response([
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ], '', $status);
    }

}
