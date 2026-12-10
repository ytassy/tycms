<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support\Ical;

use DateTimeImmutable;
use DateTimeZone;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\NoInstancesException;
use Sabre\VObject\Settings;
use Sabre\VObject\TimeZoneUtil;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Lecture d'un flux iCal et expansion des occurrences dans une fenêtre.
 *
 * Le parseur et le moteur de récurrence viennent de `sabre/vobject` : RFC 5545,
 * RRULE/EXDATE/RDATE, RECURRENCE-ID, VTIMEZONE, changements d'heure, DURATION
 * et journées entières y sont déjà traités. Cette classe ne garde que la
 * logique métier : fenêtre, filtres, annulations, overrides déplacés et sortie
 * normalisée.
 *
 * Les occurrences sont calculées dans le fuseau de l'événement puis ramenées
 * dans le fuseau d'affichage. Une récurrence hebdomadaire à 10 h reste donc à
 * 10 h locales après un changement d'heure, au lieu de glisser d'une heure.
 */
final class IcalEventReader extends BaseHelper
{
    /**
     * Budget global d'itérations pour un flux.
     *
     * Une règle ancienne sans fin oblige à parcourir les occurrences depuis
     * DTSTART. Ce plafond protège le worker d'une règle pathologique
     * (`FREQ=SECONDLY`) sans bloquer un agenda communautaire réel.
     */
    private const MAX_ITERATIONS = 500_000;

    /** Propriétés dont un TZID influence l'instant calculé. */
    private const DATED_PROPERTIES = ['DTSTART', 'DTEND', 'DUE', 'EXDATE', 'RDATE', 'RECURRENCE-ID'];

    /**
     * @return list<array{
     *     uid:string,
     *     summary:string,
     *     description:string,
     *     location:string,
     *     start:DateTimeImmutable,
     *     end:DateTimeImmutable,
     *     all_day:bool,
     *     recurring:bool
     * }>
     *
     * @throws IcalException
     */
    public function read(
        string $ics,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $timeZone,
        string $filterKeyword = '',
        string $filterKeywordNo = '',
        int $maxResults = 100,
    ): array {
        $displayZone = new DateTimeZone($timeZone);
        $calendar = $this->parse($ics);

        $events = [];
        $seen = [];
        $iterations = 0;

        // La bibliothèque plafonne par défaut le nombre d'occurrences d'un
        // itérateur. Une règle qui dure depuis plusieurs années le dépasserait
        // alors que la fenêtre demandée est courte : le budget global ci-dessus
        // prend le relais, puis l'ancienne valeur est restaurée.
        $previousMaxRecurrences = Settings::$maxRecurrences;
        Settings::$maxRecurrences = -1;

        try {
            foreach ($this->groupEvents($calendar) as $uid => $group) {
                $master = $group['master'];
                $overrides = $group['overrides'];

                // CalDAV autorise des occurrences orphelines : sans maître,
                // chacune est traitée comme un événement isolé.
                if ($master === null) {
                    foreach ($overrides as $override) {
                        $this->appendEvent(
                            $uid, $override, false, $displayZone, $from, $to, 0,
                            $filterKeyword, $filterKeywordNo, $events, $seen,
                        );
                    }

                    continue;
                }

                // Une série annulée ne produit aucune occurrence, même si des
                // overrides traînent encore dans le flux.
                if ($this->isCancelled($master)) {
                    continue;
                }

                $recurring = isset($master->RRULE) || isset($master->RDATE);

                if (!$recurring) {
                    $this->appendEvent(
                        $uid, $master, false, $displayZone, $from, $to, 0,
                        $filterKeyword, $filterKeywordNo, $events, $seen,
                    );

                    foreach ($overrides as $override) {
                        $this->appendEvent(
                            $uid, $override, false, $displayZone, $from, $to, 0,
                            $filterKeyword, $filterKeywordNo, $events, $seen,
                        );
                    }

                    continue;
                }

                $masterDuration = $this->durationSeconds($master, $displayZone);

                $this->collectRecurring(
                    $calendar, $uid, $masterDuration, $displayZone, $from, $to,
                    $filterKeyword, $filterKeywordNo, $events, $seen, $iterations,
                );

                $this->collectMovedOverrides(
                    $uid, $overrides, $masterDuration, $displayZone, $from, $to,
                    $filterKeyword, $filterKeywordNo, $events, $seen,
                );
            }
        } finally {
            Settings::$maxRecurrences = $previousMaxRecurrences;
        }

        // L'itérateur suit l'ordre des RECURRENCE-ID ; une occurrence déplacée
        // peut donc arriver après une occurrence plus tardive. Le tri final est
        // la seule garantie d'ordre pour le scénario.
        usort($events, static function (array $first, array $second): int {
            return $first['start'] <=> $second['start']
                ?: $first['end'] <=> $second['end'];
        });

        return array_slice($events, 0, $maxResults);
    }

    /**
     * @throws IcalException
     */
    private function parse(string $ics): VCalendar
    {
        try {
            $calendar = Reader::read($ics);
        } catch (\Throwable $exception) {
            throw new IcalException('invalid_feed', previous: $exception);
        }

        if (!$calendar instanceof VCalendar) {
            throw new IcalException('invalid_feed');
        }

        $this->assertKnownTimezones($calendar);

        return $calendar;
    }

    /**
     * Refuse un TZID que le moteur ne sait pas résoudre.
     *
     * `sabre/vobject` retombe sinon sur le fuseau par défaut de PHP, ce qui
     * produirait des heures silencieusement fausses. Un TZID IANA, un nom
     * Windows courant ou un VTIMEZONE avec `X-LIC-LOCATION` sont reconnus.
     *
     * @throws IcalException
     */
    private function assertKnownTimezones(VCalendar $calendar): void
    {
        $timezones = [];

        foreach ($calendar->select('VEVENT') as $event) {
            foreach (self::DATED_PROPERTIES as $name) {
                foreach ($event->select($name) as $property) {
                    $tzid = $property['TZID'] ?? null;

                    if ($tzid !== null && (string) $tzid !== '') {
                        $timezones[(string) $tzid] = true;
                    }
                }
            }
        }

        foreach (array_keys($timezones) as $tzid) {
            try {
                TimeZoneUtil::getTimeZone($tzid, $calendar, true);
            } catch (\Throwable $exception) {
                throw new IcalException('invalid_feed', previous: $exception);
            }
        }
    }

    /**
     * Regroupe les VEVENT par UID, en séparant le maître des overrides.
     *
     * @return array<string, array{master: ?VEvent, overrides: list<VEvent>}>
     */
    private function groupEvents(VCalendar $calendar): array
    {
        $groups = [];

        foreach ($calendar->select('VEVENT') as $event) {
            $uid = trim((string) ($event->UID ?? ''));

            // Un UID absent empêche tout regroupement : un identifiant local
            // suffit pour traiter l'événement comme une occurrence isolée.
            if ($uid === '') {
                $uid = 'sans-uid-' . spl_object_id($event);
            }

            $groups[$uid] ??= ['master' => null, 'overrides' => []];

            if (isset($event->{'RECURRENCE-ID'})) {
                $groups[$uid]['overrides'][] = $event;
            } elseif ($groups[$uid]['master'] === null) {
                $groups[$uid]['master'] = $event;
            }
        }

        return $groups;
    }

    /**
     * Parcourt les occurrences d'une règle dans l'ordre des RECURRENCE-ID.
     *
     * @param array<string, array<int, true>> $seen
     * @param list<array<string, mixed>> $events
     *
     * @throws IcalException
     */
    private function collectRecurring(
        VCalendar $calendar,
        string $uid,
        int $masterDuration,
        DateTimeZone $zone,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $filterKeyword,
        string $filterKeywordNo,
        array &$events,
        array &$seen,
        int &$iterations,
    ): void {
        try {
            $iterator = new EventIterator($calendar, $uid, $zone);
        } catch (NoInstancesException) {
            // Une règle sans occurrence valide (par exemple un 31 février)
            // n'est pas une erreur de flux.
            return;
        } catch (\Throwable $exception) {
            throw new IcalException('invalid_feed', previous: $exception);
        }

        try {
            while ($iterator->valid()) {
                $event = $iterator->getEventObject();
                $recurrenceId = $this->recurrenceId($event, $zone);

                if ($recurrenceId === null) {
                    break;
                }

                // Les occurrences sont émises dans l'ordre des RECURRENCE-ID.
                // Au-delà de la fenêtre, une occurrence déplacée vers l'intérieur
                // est rattrapée par la passe dédiée aux overrides.
                if ($recurrenceId >= $to) {
                    break;
                }

                if (++$iterations > self::MAX_ITERATIONS) {
                    throw new IcalException('too_many_occurrences');
                }

                $this->appendEvent(
                    $uid, $event, true, $zone, $from, $to, $masterDuration,
                    $filterKeyword, $filterKeywordNo, $events, $seen,
                );

                $iterator->next();
            }
        } catch (IcalException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new IcalException('invalid_feed', previous: $exception);
        }
    }

    /**
     * Rattrape les occurrences déplacées que l'itérateur n'a pas atteintes.
     *
     * Une occurrence dont le RECURRENCE-ID est avant la fenêtre peut avoir été
     * déplacée à l'intérieur, et inversement. La passe principale s'arrête au
     * bord de la fenêtre : cette passe compare donc directement le DTSTART des
     * overrides, sans doublon grâce à l'ensemble `$seen`.
     *
     * @param list<VEvent> $overrides
     * @param array<string, array<int, true>> $seen
     * @param list<array<string, mixed>> $events
     */
    private function collectMovedOverrides(
        string $uid,
        array $overrides,
        int $masterDuration,
        DateTimeZone $zone,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $filterKeyword,
        string $filterKeywordNo,
        array &$events,
        array &$seen,
    ): void {
        foreach ($overrides as $override) {
            $this->appendEvent(
                $uid, $override, true, $zone, $from, $to, $masterDuration,
                $filterKeyword, $filterKeywordNo, $events, $seen,
            );
        }
    }

    /**
     * Ajoute une occurrence si elle est visible, dans la fenêtre et non déjà vue.
     *
     * @param array<string, array<int, true>> $seen
     * @param list<array<string, mixed>> $events
     */
    private function appendEvent(
        string $uid,
        VEvent $event,
        bool $recurring,
        DateTimeZone $zone,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $fallbackSeconds,
        string $filterKeyword,
        string $filterKeywordNo,
        array &$events,
        array &$seen,
    ): void {
        if ($this->isCancelled($event)) {
            return;
        }

        [$start, $allDay] = $this->start($event, $zone);
        $recurrenceId = $this->recurrenceId($event, $zone) ?? $start;

        // Une occurrence déjà produite par la passe principale ne doit pas
        // revenir par la passe des overrides.
        if (isset($seen[$uid][$recurrenceId->getTimestamp()])) {
            return;
        }

        $end = $this->end($event, $start, $allDay, $zone, $fallbackSeconds);

        if (!$this->overlaps($start, $end, $from, $to)) {
            return;
        }

        $summary = (string) ($event->SUMMARY ?? '');

        if (!$this->matches($summary, $filterKeyword, $filterKeywordNo)) {
            return;
        }

        $events[] = [
            'uid' => $uid,
            'summary' => $summary,
            'description' => (string) ($event->DESCRIPTION ?? ''),
            'location' => (string) ($event->LOCATION ?? ''),
            'start' => $start,
            'end' => $end,
            'all_day' => $allDay,
            'recurring' => $recurring,
        ];

        $seen[$uid][$recurrenceId->getTimestamp()] = true;
    }

    /**
     * Début normalisé dans le fuseau d'affichage.
     *
     * Une journée entière reste un minuit local : la convertir dans un autre
     * fuseau décalerait la date civile.
     *
     * @return array{0: DateTimeImmutable, 1: bool}
     */
    private function start(VEvent $event, DateTimeZone $zone): array
    {
        $property = $event->DTSTART ?? null;

        if ($property === null) {
            throw new IcalException('invalid_feed');
        }

        $allDay = !$property->hasTime();
        $start = $property->getDateTime($zone);

        if ($start === null) {
            throw new IcalException('invalid_feed');
        }

        return [$allDay ? $start : $start->setTimezone($zone), $allDay];
    }

    /**
     * Fin normalisée, avec la durée du maître en secours pour un override.
     */
    private function end(
        VEvent $event,
        DateTimeImmutable $start,
        bool $allDay,
        DateTimeZone $zone,
        int $fallbackSeconds,
    ): DateTimeImmutable {
        if (isset($event->DTEND)) {
            $end = $event->DTEND->getDateTime($zone);

            if ($end === null) {
                throw new IcalException('invalid_feed');
            }

            return $allDay ? $end : $end->setTimezone($zone);
        }

        if (isset($event->DURATION)) {
            return $start->add($event->DURATION->getDateInterval());
        }

        // Sans DTEND ni DURATION : une journée entière dure un jour, un
        // événement horaire est instantané (RFC 5545).
        return $allDay
            ? $start->modify('+1 day')
            : $start->modify('+' . max(0, $fallbackSeconds) . ' seconds');
    }

    /** Durée du maître en secondes, utilisée pour un override sans fin propre. */
    private function durationSeconds(VEvent $master, DateTimeZone $zone): int
    {
        [$start, $allDay] = $this->start($master, $zone);
        $end = $this->end($master, $start, $allDay, $zone, 0);

        return max(0, $end->getTimestamp() - $start->getTimestamp());
    }

    /** RECURRENCE-ID d'une occurrence, ou null pour un événement isolé. */
    private function recurrenceId(VEvent $event, DateTimeZone $zone): ?DateTimeImmutable
    {
        $property = $event->{'RECURRENCE-ID'} ?? null;

        if ($property === null) {
            return null;
        }

        return $property->getDateTime($zone);
    }

    /**
     * Une occurrence est visible si elle chevauche la fenêtre.
     *
     * Un événement instantané exactement au début de la fenêtre reste inclus.
     */
    private function overlaps(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): bool {
        if ($start >= $to) {
            return false;
        }

        if ($end > $from) {
            return true;
        }

        return $end == $start && $start >= $from;
    }

    /** Filtres sur le titre, sans tenir compte de la casse. */
    private function matches(string $summary, string $include, string $exclude): bool
    {
        if ($include !== '' && mb_stripos($summary, $include) === false) {
            return false;
        }

        if ($exclude !== '' && mb_stripos($summary, $exclude) !== false) {
            return false;
        }

        return true;
    }

    private function isCancelled(VEvent $event): bool
    {
        return strtoupper(trim((string) ($event->STATUS ?? ''))) === 'CANCELLED';
    }
}
