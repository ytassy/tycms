<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Models\Redirect;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Administration des redirections du Space courant.
 *
 * Le Space vient de la session, jamais d'un identifiant fourni par le
 * navigateur. Une redirection d'un autre Space n'est ni lisible ni modifiable
 * depuis cet écran.
 */
final class WFRedirect extends BaseWF
{
    use TraitAllHelpers;

    /** @return array{spaceId:int,canManage:bool,items:list<array<string,mixed>>} */
    public function listForCurrentSpace(): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertCanManage($spaceId);

        return [
            'spaceId' => $spaceId,
            'canManage' => true,
            'items' => array_map($this->serialize(...), $this->coreRedirectHelper->listForSpace($spaceId)),
        ];
    }

    /** @return array{id:int,item:array<string,mixed>} */
    public function save(?int $id, object $input): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertCanManage($spaceId);

        $existing = null;
        if ($id !== null) {
            $existing = $this->coreRedirectHelper->find($id, $spaceId);
            if ($existing === null) {
                ExceptionResponse::throwWarning('Cette redirection est introuvable dans cet espace.');
            }
        }

        $source = $this->normalizeSource((string) ($input->source ?? ''));
        $target = $this->normalizeTarget((string) ($input->target ?? ''));
        $status = $this->normalizeStatus((int) ($input->status ?? 0));
        $active = (bool) ($input->active ?? true);

        if ($source === $target) {
            ExceptionResponse::throwWarning('La source et la destination doivent être différentes.');
        }

        if ($this->coreRedirectHelper->existsSource($spaceId, $source, $existing?->id)) {
            ExceptionResponse::throwWarning('Une redirection utilise déjà ce chemin source dans cet espace.');
        }

        $userId = (int) ($this->session->getUserId() ?? 0);

        $redirect = $existing === null
            ? $this->coreRedirectHelper->create($spaceId, $source, $target, $status, $active, $userId)
            : $this->coreRedirectHelper->update($existing, $source, $target, $status, $active, $userId);

        return ['id' => $redirect->id, 'item' => $this->serialize($redirect)];
    }

    public function delete(int $id): void
    {
        $spaceId = $this->currentSpaceId();
        $this->assertCanManage($spaceId);

        $redirect = $this->coreRedirectHelper->find($id, $spaceId);
        if ($redirect === null) {
            ExceptionResponse::throwWarning('Cette redirection est introuvable dans cet espace.');
        }

        $this->coreRedirectHelper->delete($redirect);
    }

    private function currentSpaceId(): int
    {
        $space = $this->coreSpaceHelper->getCurrentSpace();
        if ($space === null) {
            ExceptionResponse::throwDanger('Aucun espace courant.');
        }

        return $space->id;
    }

    private function assertCanManage(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::REDIRECT_MANAGE, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne pouvez pas gérer les redirections de cet espace.');
        }
    }

    private function normalizeSource(string $source): string
    {
        try {
            return $this->coreRedirectHelper->normalizeSource($source);
        } catch (\InvalidArgumentException) {
            ExceptionResponse::throwWarning('Chemin source invalide. Indiquez un chemin interne, query comprise.');
        }
    }

    private function normalizeTarget(string $target): string
    {
        try {
            return $this->coreRedirectHelper->normalizeTarget($target);
        } catch (\InvalidArgumentException) {
            ExceptionResponse::throwWarning('Destination invalide. Indiquez une URL interne sans hôte.');
        }
    }

    private function normalizeStatus(int $status): int
    {
        try {
            return $this->coreRedirectHelper->normalizeStatus($status);
        } catch (\InvalidArgumentException) {
            ExceptionResponse::throwWarning('Le code de redirection doit être 301 ou 302.');
        }
    }

    /** @return array<string,mixed> */
    private function serialize(Redirect $redirect): array
    {
        return [
            'id' => $redirect->id,
            'spaceId' => $redirect->space_id,
            'source' => $redirect->source_path,
            'target' => $redirect->target_path,
            'status' => $redirect->status_code,
            'active' => $redirect->active,
            'hits' => $redirect->hits,
            'lastHitAt' => $redirect->last_hit_at?->format(DATE_ATOM),
            'created' => $redirect->created->format(DATE_ATOM),
        ];
    }
}
