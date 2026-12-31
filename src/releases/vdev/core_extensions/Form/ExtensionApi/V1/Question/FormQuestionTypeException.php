<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/**
 * Configuration ou valeur de question refusée par un type.
 *
 * Le code est stable et destiné à l'interface ; le chemin désigne le nœud ou
 * la clé fautive dans le contenu pour que le validateur puisse le rapporter
 * sans analyser un message traduit.
 */
final class FormQuestionTypeException extends \InvalidArgumentException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $path = '',
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode, 0, $previous);
    }
}
