<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\WF;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Workflow d'administration du suivi.
 *
 * Le seul endpoint d'administration de ce lot concerne GeoLite2. Il est
 * réservé à ROOT : la clé MaxMind et le fichier appartiennent à
 * l'installation, pas à un Space délégable.
 */
final class WFTracking extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitTrackingHelpers;

    /** @return array<string, mixed> */
    public function maxMindStatus(): array
    {
        $this->assertRoot();

        return $this->trackingMaxMindUpdater->status();
    }

    /** @return array<string, mixed> */
    public function updateMaxMind(): array
    {
        $this->assertRoot();

        try {
            return $this->trackingMaxMindUpdater->update(true);
        } catch (Throwable $exception) {
            ExceptionResponse::throwWarning(
                'La mise à jour GeoLite2 a échoué : ' . mb_substr($exception->getMessage(), 0, 300),
            );
        }
    }

    private function assertRoot(): void
    {
        if (!$this->coreAclHelper->isRoot()) {
            throw new AccessDeniedException();
        }
    }
}
