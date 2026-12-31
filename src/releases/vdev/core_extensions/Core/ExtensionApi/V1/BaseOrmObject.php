<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsOrm\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;
use YTassy\Tycms\DB\ORM\BaseOrmObject as ORMBaseOrmObject;
use YTassy\Tycms\DB\ORM\FieldDef;

/** Base publique des objets ORM d’extension, avec contrôle ACL par les services V1. */
class BaseOrmObject extends ORMBaseOrmObject
{
    use TraitCoreServices;

    protected function getExtensionService(string $contract): object
    {
        return $this->_app->getExtensionService($contract);
    }

    protected function serializeField(FieldDef $field): bool
    {
        foreach ($field->attributes as $attr) {
            if (!$attr instanceof Acl) {
                continue;
            }

            // Les deux conditions déclarées sont cumulatives ; une ACL vide n'autorise rien.
            if ($attr->globalRole === null && $attr->globalPermission === null) {
                return false;
            }

            if ($attr->globalRole !== null
                && !$this->coreServices->acl()->hasGlobalRole($attr->globalRole, $attr->spaceId)) {
                return false;
            }

            if ($attr->globalPermission !== null
                && !$this->coreServices->acl()->hasGlobalPermission(
                    $attr->globalPermission,
                    $attr->spaceId,
                )) {
                return false;
            }
        }

        return true;
    }
}
