<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers\Admin;

use Throwable;
use YTassy\Tycms\CoreExts\Core\Controllers\CoreController;
use YTassy\Tycms\Lib\Markdown\MarkdownConverter;
use YTassy\Tycms\Lib\Markdown\MarkdownLimitException;
use YTassy\Tycms\Lib\Markdown\MarkdownRenderer;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API utilitaire de conversion Markdown, réservée aux utilisateurs connectés.
 *
 * Elle n'est liée à aucune extension : LMS, Blog et outils internes partagent
 * la même configuration de taille et les mêmes règles de shortcodes.
 */
#[Controller(name: 'administrator_api_markdown_', isApi: true, path: 'administrator/api/markdown')]
final class AdminMarkdownController extends CoreController
{
    #[ControllerMethod(name: 'convert', path: 'convert', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function convert(object $data): ApiResponse
    {
        if ($this->session->getUserId() === null) {
            ExceptionResponse::throwWarning('Connectez-vous pour utiliser la conversion Markdown.');
        }

        $direction = (string) ($data->direction ?? '');
        $content = $data->content ?? null;
        if (!is_string($content)) {
            ExceptionResponse::throwWarning('Le contenu à convertir est invalide.');
        }

        $maxBytes = (int) $this->app->getConf()->markdown_max_input_bytes;
        if (strlen($content) > $maxBytes) {
            ExceptionResponse::throwWarning(sprintf(
                'Le contenu dépasse la limite de %s octets.',
                number_format($maxBytes, 0, ',', ' '),
            ));
        }

        $converted = null;
        try {
            $converted = match ($direction) {
                'markdown_to_html' => (new MarkdownRenderer($maxBytes))->render($content),
                'html_to_markdown' => (new MarkdownConverter($maxBytes))->convert($content),
                default => null,
            };
        } catch (MarkdownLimitException) {
            ExceptionResponse::throwWarning(sprintf(
                'Le contenu dépasse la limite de %s octets.',
                number_format($maxBytes, 0, ',', ' '),
            ));
        } catch (Throwable) {
            ExceptionResponse::throwWarning('La conversion Markdown a échoué.');
        }

        if ($converted === null) {
            ExceptionResponse::throwWarning('Direction de conversion inconnue.');
        }

        return new ApiResponse([
            'content' => $converted,
            'direction' => $direction,
        ]);
    }
}
