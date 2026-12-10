<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers\Admin;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;

/**
 * API de la page d'administration « Journal ».
 *
 * La permission `SYS_EVENT_READ` dépend du Space demandé : elle est contrôlée
 * dans `WFAdminJournal`, pas par un attribut statique. Les filtres viennent de
 * la query et sont validés avant la requête SQL.
 */
#[Controller(name: 'administrator_api_journal_', isApi: true, path: 'administrator/api/journal')]
final class AdminJournalController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'context', path: '', methods: [RequestMethod::GET])]
    public function context(): ApiResponse
    {
        return new ApiResponse($this->wfAdminJournal->context());
    }

    #[ControllerMethod(name: 'events', path: 'events', methods: [RequestMethod::GET])]
    public function events(): ApiResponse
    {
        return new ApiResponse($this->wfAdminJournal->events($this->filters()));
    }

    #[ControllerMethod(name: 'event', path: 'events/{id}', methods: [RequestMethod::GET], where: ['id' => '\d+'])]
    public function event(int $id): ApiResponse
    {
        return new ApiResponse($this->wfAdminJournal->eventDetail($id));
    }

    #[ControllerMethod(name: 'deliveries', path: 'deliveries', methods: [RequestMethod::GET])]
    public function deliveries(): ApiResponse
    {
        return new ApiResponse($this->wfAdminJournal->deliveries($this->filters()));
    }

    /** @return array<string, mixed> */
    private function filters(): array
    {
        return [
            'spaceId' => $this->request->query('space_id'),
            'type' => $this->request->query('type'),
            'category' => $this->request->query('category'),
            'actorId' => $this->request->query('actor_id'),
            'channel' => $this->request->query('channel'),
            'status' => $this->request->query('status'),
            'from' => $this->request->query('from'),
            'to' => $this->request->query('to'),
            'page' => $this->request->query('page'),
            'perPage' => $this->request->query('per_page'),
        ];
    }
}
