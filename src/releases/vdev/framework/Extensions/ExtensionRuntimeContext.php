<?php

declare(strict_types=1);

namespace YTassy\Tycms\Extensions;

/** Contexte de disponibilité fourni par le chargeur avant l’ajout d’une extension. */
final readonly class ExtensionRuntimeContext
{
    /**
     * @param list<int> $supportedApiVersions
     * @param array<string, mixed> $ownMetadata
     * @param array<string, array<string, mixed>> $extensions
     * @param list<string> $coreExtensions
     */
    public function __construct(
        public string $cmsVersion,
        public string $phpVersion,
        public int $phpVersionId,
        public bool $isDevRelease,
        public array $supportedApiVersions,
        public array $ownMetadata,
        public array $extensions,
        public array $coreExtensions,
    ) {}
}
