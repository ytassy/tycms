<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job;

use InvalidArgumentException;

/**
 * Déclaration d'un type de job fourni par une extension.
 *
 * Le type est immuable et validé à la construction : un identifiant mal formé,
 * une classe de handler qui n'implémente pas le contrat ou des bornes hors
 * limites échouent au démarrage, jamais à l'exécution d'un job.
 *
 * Le payload n'est pas décrit ici. Le handler valide ce qu'il reçoit, car un
 * type peut évoluer sans migration de la file.
 */
final class JobType
{
    /** Durée attendue minimale d'un job, en secondes. */
    public const MIN_TIME_MIN = 1;

    /** Durée attendue maximale : au-delà, le job ne tiendrait pas dans un tick. */
    public const MIN_TIME_MAX = 20;

    /** Plafond de tentatives admis par un type. */
    public const MAX_ATTEMPTS_MAX = 10;

    /** Bornes de priorité : la valeur reste un entier réglable sur toute l'échelle. */
    public const PRIORITY_MIN = 0;

    public const PRIORITY_MAX = 100;

    /**
     * Niveaux nommés, proposés aux types.
     *
     * Ils ne sont qu'un vocabulaire : une priorité intermédiaire reste admise,
     * la colonne et la validation acceptant tout entier de 0 à 100.
     */
    public const PRIORITY_LOW = 20;

    public const PRIORITY_NORMAL = 50;

    public const PRIORITY_HIGH = 80;

    /** Identifiant stable « extension.job », en minuscules. */
    public const ID_PATTERN = '/\A[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\z/';

    /** Longueur maximale de la colonne `type`. */
    public const ID_MAX_LENGTH = 100;

    /** Constantes que le handler doit déclarer pour `for()`. */
    private const HANDLER_METADATA = ['JOB_TYPE', 'JOB_LABEL', 'JOB_MIN_TIME', 'JOB_MAX_ATTEMPTS'];

    /**
     * Constantes facultatives : une priorité absente vaut `PRIORITY_NORMAL`,
     * ce qui laisse les handlers déjà écrits fonctionner sans modification.
     */
    private const HANDLER_OPTIONAL_METADATA = ['JOB_PRIORITY'];

    public readonly string $id;

    public readonly string $label;

    /** @var class-string<IJobHandler> */
    public readonly string $handlerClass;

    /** Durée attendue de l'exécution : condition de démarrage et bail. */
    public readonly int $minTime;

    public readonly int $maxAttempts;

    /** Priorité par défaut des jobs de ce type, surchargeable à l'enfilement. */
    public readonly int $priority;

    /**
     * @param class-string<IJobHandler> $handlerClass
     */
    public function __construct(
        string $id,
        string $label,
        string $handlerClass,
        int $minTime = 5,
        int $maxAttempts = 3,
        int $priority = self::PRIORITY_NORMAL,
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1 || strlen($id) > self::ID_MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'Identifiant de job invalide : "%s". Format attendu : extension.job en minuscules.',
                $id,
            ));
        }

        if (trim($label) === '') {
            throw new InvalidArgumentException(sprintf('Le type de job "%s" doit avoir un libellé.', $id));
        }

        // Refuser tôt une classe absente évite un job qui échoue à chaque tick.
        // Le handler étend `BaseJobHandler`, qui porte le contrat et fournit
        // l'Application isolée du principal au moment de l'exécution.
        if (!class_exists($handlerClass)
            || !is_subclass_of($handlerClass, BaseJobHandler::class)) {
            throw new InvalidArgumentException(sprintf(
                'Le handler du job "%s" doit étendre %s.',
                $id,
                BaseJobHandler::class,
            ));
        }

        if ($minTime < self::MIN_TIME_MIN || $minTime > self::MIN_TIME_MAX) {
            throw new InvalidArgumentException(sprintf(
                'min_time du job "%s" hors limites (%d-%d).',
                $id,
                self::MIN_TIME_MIN,
                self::MIN_TIME_MAX,
            ));
        }

        if ($maxAttempts < 0 || $maxAttempts > self::MAX_ATTEMPTS_MAX) {
            throw new InvalidArgumentException(sprintf(
                'max_attempts du job "%s" hors limites (0-%d).',
                $id,
                self::MAX_ATTEMPTS_MAX,
            ));
        }

        if ($priority < self::PRIORITY_MIN || $priority > self::PRIORITY_MAX) {
            throw new InvalidArgumentException(sprintf(
                'priorité du job "%s" hors limites (%d-%d).',
                $id,
                self::PRIORITY_MIN,
                self::PRIORITY_MAX,
            ));
        }

        $this->id = $id;
        $this->label = trim($label);
        $this->handlerClass = $handlerClass;
        $this->minTime = $minTime;
        $this->maxAttempts = $maxAttempts;
        $this->priority = $priority;
    }

    /**
     * Construit le type depuis les constantes déclarées par le handler.
     *
     * Les métadonnées vivent à côté du code qu'elles décrivent et
     * l'enregistrement tient en une ligne. Chaque constante manquante produit
     * un message explicite plutôt qu'une erreur fatale à l'exécution.
     *
     * @param class-string<BaseJobHandler> $handlerClass
     */
    public static function for(string $handlerClass): self
    {
        if (!class_exists($handlerClass)) {
            throw new InvalidArgumentException(sprintf('Handler de job introuvable : "%s".', $handlerClass));
        }

        foreach (self::HANDLER_METADATA as $constant) {
            if (!defined($handlerClass . '::' . $constant)) {
                throw new InvalidArgumentException(sprintf(
                    'Le handler "%s" doit déclarer la constante %s.',
                    $handlerClass,
                    $constant,
                ));
            }
        }

        // Les métadonnées facultatives sont lues seulement si elles existent :
        // un handler sans priorité garde la priorité normale.
        foreach (self::HANDLER_OPTIONAL_METADATA as $constant) {
            if (defined($handlerClass . '::' . $constant) && !is_int(constant($handlerClass . '::' . $constant))) {
                throw new InvalidArgumentException(sprintf(
                    'La constante %s du handler "%s" doit être un entier.',
                    $constant,
                    $handlerClass,
                ));
            }
        }

        return new self(
            (string) constant($handlerClass . '::JOB_TYPE'),
            (string) constant($handlerClass . '::JOB_LABEL'),
            $handlerClass,
            (int) constant($handlerClass . '::JOB_MIN_TIME'),
            (int) constant($handlerClass . '::JOB_MAX_ATTEMPTS'),
            defined($handlerClass . '::JOB_PRIORITY')
                ? (int) constant($handlerClass . '::JOB_PRIORITY')
                : self::PRIORITY_NORMAL,
        );
    }

    /** Extension propriétaire du type, déduite du préfixe. */
    public function producer(): string
    {
        return explode('.', $this->id, 2)[0];
    }
}
