<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use DateTimeImmutable;
use DateTimeZone;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\DateValue;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalEventReader;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalException;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalFetcher;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Lit un flux iCal public et retourne ses occurrences dans une fenêtre.
 *
 * Les paramètres reprennent l'ancien `fillDatesFromCalendar` : horizon en
 * jours, filtres sur le titre. Les formats de libellé et de valeur disparaissent :
 * le scénario reçoit des dates typées et les formate lui-même.
 */
final class IcalListEventsAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        try {
            $url = $this->calendarUrl($params, $context);
            $timeZone = $this->timeZone($params, $context);
            $daysMax = $this->daysParam($params, 'days_max', 30, $context);
            $daysMin = $this->daysParam($params, 'days_min', 0, $context);
            $maxResults = $this->intParam($params, 'max_results', 100, 1, 500, $context);
            $filterKeyword = $this->keyword($params, 'filter_keyword', $context);
            $filterKeywordNo = $this->keyword($params, 'filter_keyword_no', $context);

            $now = new DateTimeImmutable('now', new DateTimeZone($timeZone));
            $from = $now->modify('-' . $daysMin . ' days');
            $to = $now->modify('+' . $daysMax . ' days');

            $content = $this->fetcher()->fetch($url);
            $events = $this->reader()->read(
                $content,
                $from,
                $to,
                $timeZone,
                $filterKeyword,
                $filterKeywordNo,
                $maxResults,
            );

            return array_map(static fn (array $event): array => [
                ...$event,
                'start' => new DateValue($event['start']),
                'end' => new DateValue($event['end']),
            ], $events);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }

    /**
     * Message contrôlé et journal technique pour un flux iCal en échec.
     */
    protected function actionException(\Throwable $exception, ActionContext $context): AutomationActionException
    {
        if (!$exception instanceof IcalException) {
            return parent::actionException($exception, $context);
        }

        $this->logError(
            'Le calendrier iCal n’a pas pu être lu.',
            [
                'space_id' => $context->spaceId,
                'http_status' => $exception->httpStatus ?: null,
                'curl_errno' => $exception->curlErrno ?: null,
            ],
            $this->logCode($exception->failureCode),
            'automation',
        );

        // La cause interne reste dans le journal ; le flux et l'URL n'y sont
        // jamais recopiés.
        if ($exception->getPrevious() !== null) {
            $this->logException($exception->getPrevious());
        }

        return ActionArguments::error(
            AutomationActionErrorCode::ACTION_FAILED,
            $this->userMessage($exception),
            $context->span,
        );
    }

    private function logCode(string $failureCode): string
    {
        return match ($failureCode) {
            'address_refused' => 'ICAL_ADDRESS_REFUSED',
            'dns_failed' => 'ICAL_DNS_FAILED',
            'http_error' => 'ICAL_FETCH_ERROR',
            'too_large' => 'ICAL_RESPONSE_TOO_LARGE',
            'invalid_feed' => 'ICAL_PARSE_ERROR',
            'too_many_occurrences' => 'ICAL_EXPANSION_LIMIT',
            default => 'ICAL_URL_REFUSED',
        };
    }

    private function userMessage(IcalException $exception): string
    {
        return match ($exception->failureCode) {
            'address_refused' => 'L’adresse du calendrier est interne ou réservée ; elle est refusée.',
            'dns_failed' => 'Le nom d’hôte du calendrier est introuvable.',
            'http_error' => 'Le calendrier n’a pas répondu correctement'
                . ($exception->httpStatus > 0 ? ' (HTTP ' . $exception->httpStatus . ').' : '.'),
            'too_large' => 'Le flux iCal dépasse la taille maximale autorisée.',
            'invalid_feed' => 'Le flux iCal est illisible.',
            'too_many_occurrences' => 'Le flux iCal contient trop d’occurrences sur la période ; réduisez days_min ou days_max.',
            default => 'L’URL du calendrier est invalide.',
        };
    }

    /** @param array<string, mixed> $params */
    private function calendarUrl(array $params, ActionContext $context): string
    {
        $url = trim(ActionArguments::assertString($params['url'] ?? null, $context->span));

        if ($url === '') {
            ExceptionResponse::throwWarning('L’URL du calendrier est obligatoire.');
        }

        return $url;
    }

    /** @param array<string, mixed> $params */
    private function timeZone(array $params, ActionContext $context): string
    {
        $value = $params['time_zone'] ?? null;

        if ($value === null || $value === '') {
            return in_array($context->timezone, timezone_identifiers_list(), true)
                ? $context->timezone
                : 'UTC';
        }

        if (!is_string($value) || !in_array($value, timezone_identifiers_list(), true)) {
            ExceptionResponse::throwWarning('Fuseau horaire du calendrier invalide.');
        }

        return $value;
    }

    /** @param array<string, mixed> $params */
    private function keyword(array $params, string $name, ActionContext $context): string
    {
        $value = $params[$name] ?? '';

        if (!is_string($value)) {
            throw ActionArguments::typeError('string', $value, $context->span);
        }

        $value = trim($value);

        if (mb_strlen($value) > 255) {
            ExceptionResponse::throwWarning('Un filtre de titre dépasse 255 caractères.');
        }

        return $value;
    }

    /**
     * Période en jours : aucune borne haute, seulement un entier positif.
     *
     * @param array<string, mixed> $params
     */
    private function daysParam(array $params, string $name, int $default, ActionContext $context): int
    {
        $value = $params[$name] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        $integer = ActionArguments::assertInt($value, $context->span);

        if ($integer < 0) {
            ExceptionResponse::throwWarning('La période du calendrier ne peut pas être négative.');
        }

        return $integer;
    }

    /** @param array<string, mixed> $params */
    private function intParam(
        array $params,
        string $name,
        int $default,
        int $minimum,
        int $maximum,
        ActionContext $context,
    ): int {
        $value = $params[$name] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        $integer = ActionArguments::assertInt($value, $context->span);

        if ($integer < $minimum || $integer > $maximum) {
            ExceptionResponse::throwWarning('Valeur hors limites pour ' . $name . '.');
        }

        return $integer;
    }

    protected function fetcher(): IcalFetcher
    {
        /** @var IcalFetcher $fetcher */
        $fetcher = $this->getSharedExtensionsClass(IcalFetcher::class);

        return $fetcher;
    }

    protected function reader(): IcalEventReader
    {
        /** @var IcalEventReader $reader */
        $reader = $this->getSharedExtensionsClass(IcalEventReader::class);

        return $reader;
    }
}
