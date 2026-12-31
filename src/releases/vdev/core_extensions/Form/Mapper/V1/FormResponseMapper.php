<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Mapper\V1;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseView;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;

/** Passage explicite d’une réponse ORM vers son DTO public V1. */
final class FormResponseMapper
{
    private function __construct()
    {
    }

    public static function toView(FormResponse $response): FormResponseView
    {
        return new FormResponseView(
            $response->id,
            $response->space_id,
            $response->form_id,
            $response->version_id,
            $response->respondent_user_id,
            $response->status,
            $response->submitted_at,
            $response->created,
            $response->updated,
            $response->created_by,
            $response->updated_by,
        );
    }
}
