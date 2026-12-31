<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions as CorePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsController\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;

/**
 * API d'administration du suivi d'audience.
 *
 * Ce lot ne fournit que le statut et la mise à jour du fichier GeoLite2. Les
 * datasets seront exposés dans un lot séparé, sans écran de visualisation.
 */
#[Controller(name: 'administrator_api_tracking_', isApi: true, path: 'administrator/api/tracking')]
final class TrackingAdminController extends BaseController
{
    use TraitTrackingWF;

    #[ControllerMethod(name: 'maxmind_status', path: 'maxmind/status')]
    #[Acl(globalPermission: CorePermissions::ROOT, spaceId: 1)]
    public function maxMindStatus(): ApiResponse
    {
        return new ApiResponse($this->wfTracking->maxMindStatus());
    }

    #[ControllerMethod(name: 'maxmind_update', path: 'maxmind/update', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: CorePermissions::ROOT, spaceId: 1)]
    public function updateMaxMind(): ApiResponse
    {
        // Télécharger et extraire une archive peut dépasser la limite PHP
        // ordinaire. C'est un meilleur effort : si l'hébergeur coupe la
        // requête, le CRON horaire reprendra la mise à jour.
        if (function_exists('set_time_limit')) {
            @set_time_limit(240);
        }

        return new ApiResponse($this->wfTracking->updateMaxMind());
    }
}
