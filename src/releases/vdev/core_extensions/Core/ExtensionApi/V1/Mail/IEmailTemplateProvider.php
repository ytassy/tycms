<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Mail;

interface IEmailTemplateProvider
{
    /** @return list<EmailTemplateDefinition> */
    public function emailTemplates(): array;
}
