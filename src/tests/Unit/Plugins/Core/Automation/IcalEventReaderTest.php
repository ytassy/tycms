<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\DateValue;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalEventReader;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalException;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaAssertions;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class IcalEventReaderTest extends FrameworkTestCase
{
    use ReturnSchemaAssertions;

    #[Test]
    public function singleUtcEventIsReturnedInDisplayTimezone(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:utc-1@example.test
DTSTART:20260310T090000Z
DTEND:20260310T093000Z
SUMMARY:Visio
LOCATION:Salle 2
END:VEVENT
ICS);

        self::assertCount(1, $events);
        self::assertSame('2026-03-10T10:00:00+01:00', $events[0]['start']->format(DATE_ATOM));
        self::assertSame('2026-03-10T10:30:00+01:00', $events[0]['end']->format(DATE_ATOM));
        self::assertSame('utc-1@example.test', $events[0]['uid']);
        self::assertSame('Visio', $events[0]['summary']);
        self::assertSame('Salle 2', $events[0]['location']);
        self::assertFalse($events[0]['allDay']);
        self::assertFalse($events[0]['recurring']);
    }

    #[Test]
    public function weeklyRecurrenceKeepsLocalWallClockAcrossDst(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:weekly@example.test
DTSTART;TZID=Europe/Paris:20260302T100000
DTEND;TZID=Europe/Paris:20260302T110000
RRULE:FREQ=WEEKLY;BYDAY=MO;COUNT=6
SUMMARY:Réunion hebdo
END:VEVENT
ICS);

        self::assertCount(6, $events);
        self::assertSame('2026-03-02T10:00:00+01:00', $events[0]['start']->format(DATE_ATOM));
        // Le 30 mars suit le passage à l'heure d'été : l'heure locale reste 10 h.
        self::assertSame('2026-03-30T10:00:00+02:00', $events[4]['start']->format(DATE_ATOM));
        self::assertSame('2026-03-30T11:00:00+02:00', $events[4]['end']->format(DATE_ATOM));
        self::assertTrue($events[4]['recurring']);
    }

    #[Test]
    public function exdateAndMovedOverrideAreApplied(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:weekly@example.test
DTSTART;TZID=Europe/Paris:20260302T100000
DTEND;TZID=Europe/Paris:20260302T110000
RRULE:FREQ=WEEKLY;BYDAY=MO;COUNT=6
EXDATE;TZID=Europe/Paris:20260316T100000
SUMMARY:Réunion hebdo
END:VEVENT
BEGIN:VEVENT
UID:weekly@example.test
RECURRENCE-ID;TZID=Europe/Paris:20260323T100000
DTSTART;TZID=Europe/Paris:20260323T140000
DTEND;TZID=Europe/Paris:20260323T153000
SUMMARY:Réunion déplacée
END:VEVENT
ICS);

        self::assertCount(5, $events);
        self::assertSame(
            ['2026-03-02T10:00:00+01:00', '2026-03-09T10:00:00+01:00', '2026-03-23T14:00:00+01:00',
                '2026-03-30T10:00:00+02:00', '2026-04-06T10:00:00+02:00'],
            array_map(static fn (array $event): string => $event['start']->format(DATE_ATOM), $events),
        );
        self::assertSame('Réunion déplacée', $events[2]['summary']);
        self::assertSame('2026-03-23T15:30:00+01:00', $events[2]['end']->format(DATE_ATOM));
    }

    #[Test]
    public function allDayEventKeepsCivilDateAndExclusiveEnd(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:allday@example.test
DTSTART;VALUE=DATE:20260401
DTEND;VALUE=DATE:20260402
SUMMARY:Portes ouvertes
END:VEVENT
ICS);

        self::assertCount(1, $events);
        self::assertSame('2026-04-01T00:00:00+02:00', $events[0]['start']->format(DATE_ATOM));
        self::assertSame('2026-04-02T00:00:00+02:00', $events[0]['end']->format(DATE_ATOM));
        self::assertTrue($events[0]['allDay']);
    }

    #[Test]
    public function allDayRecurrenceKeepsCivilDatesAcrossDst(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:allday-rec@example.test
DTSTART;VALUE=DATE:20260327
DTEND;VALUE=DATE:20260328
RRULE:FREQ=DAILY;COUNT=4
SUMMARY:Journée
END:VEVENT
ICS, from: '2026-03-26', to: '2026-04-02');

        self::assertCount(4, $events);
        self::assertSame(
            ['2026-03-27', '2026-03-28', '2026-03-29', '2026-03-30'],
            array_map(static fn (array $event): string => $event['start']->format('Y-m-d'), $events),
        );
        self::assertTrue($events[3]['allDay']);
        self::assertSame('2026-03-31', $events[3]['end']->format('Y-m-d'));
    }

    #[Test]
    public function windowsTimezoneIdIsResolved(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VTIMEZONE
TZID:Romance Standard Time
BEGIN:STANDARD
DTSTART:16010101T030000
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=10
END:STANDARD
BEGIN:DAYLIGHT
DTSTART:16010101T020000
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=3
END:DAYLIGHT
END:VTIMEZONE
BEGIN:VEVENT
UID:windows@example.test
DTSTART;TZID=Romance Standard Time:20260310T100000
DTEND;TZID=Romance Standard Time:20260310T110000
SUMMARY:Réunion Outlook
END:VEVENT
ICS);

        self::assertCount(1, $events);
        self::assertSame('2026-03-10T10:00:00+01:00', $events[0]['start']->format(DATE_ATOM));
    }

    #[Test]
    public function summaryFiltersIgnoreCase(): void
    {
        $feed = <<<'ICS'
BEGIN:VEVENT
UID:hello@example.test
DTSTART;TZID=Europe/Paris:20260310T100000
DTEND;TZID=Europe/Paris:20260310T110000
SUMMARY:Atelier HelloAsso
END:VEVENT
BEGIN:VEVENT
UID:interne@example.test
DTSTART;TZID=Europe/Paris:20260311T100000
DTEND;TZID=Europe/Paris:20260311T110000
SUMMARY:Réunion interne
END:VEVENT
ICS;

        $included = $this->read($feed, include: 'helloasso');
        self::assertCount(1, $included);
        self::assertSame('Atelier HelloAsso', $included[0]['summary']);

        $excluded = $this->read($feed, exclude: 'interne');
        self::assertCount(1, $excluded);
        self::assertSame('Atelier HelloAsso', $excluded[0]['summary']);
    }

    #[Test]
    public function cancelledOccurrencesAreSkipped(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:weekly@example.test
DTSTART;TZID=Europe/Paris:20260302T100000
DTEND;TZID=Europe/Paris:20260302T110000
RRULE:FREQ=WEEKLY;COUNT=3
SUMMARY:Réunion hebdo
END:VEVENT
BEGIN:VEVENT
UID:weekly@example.test
RECURRENCE-ID;TZID=Europe/Paris:20260309T100000
DTSTART;TZID=Europe/Paris:20260309T100000
DTEND;TZID=Europe/Paris:20260309T110000
STATUS:CANCELLED
SUMMARY:Réunion annulée
END:VEVENT
BEGIN:VEVENT
UID:annule@example.test
DTSTART;TZID=Europe/Paris:20260312T100000
DTEND;TZID=Europe/Paris:20260312T110000
STATUS:CANCELLED
SUMMARY:Événement annulé
END:VEVENT
ICS);

        self::assertCount(2, $events);
        self::assertSame(
            ['2026-03-02T10:00:00+01:00', '2026-03-16T10:00:00+01:00'],
            array_map(static fn (array $event): string => $event['start']->format(DATE_ATOM), $events),
        );
    }

    #[Test]
    public function overrideMovedIntoWindowIsIncludedWhenItsRecurrenceIdIsOutside(): void
    {
        // La fenêtre commence le 1er février. L'occurrence du 30 mars est
        // déplacée au 15 février : son RECURRENCE-ID est après la fenêtre,
        // donc l'itérateur principal s'arrête avant de la voir.
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:deplace@example.test
DTSTART;TZID=Europe/Paris:20260105T100000
DTEND;TZID=Europe/Paris:20260105T110000
RRULE:FREQ=WEEKLY;BYDAY=MO;COUNT=20
SUMMARY:Réunion
END:VEVENT
BEGIN:VEVENT
UID:deplace@example.test
RECURRENCE-ID;TZID=Europe/Paris:20260330T100000
DTSTART;TZID=Europe/Paris:20260215T150000
DTEND;TZID=Europe/Paris:20260215T160000
SUMMARY:Réunion avancée
END:VEVENT
ICS, from: '2026-02-14', to: '2026-02-16');

        self::assertCount(1, $events);
        self::assertSame('2026-02-15T15:00:00+01:00', $events[0]['start']->format(DATE_ATOM));
        self::assertSame('Réunion avancée', $events[0]['summary']);
    }

    #[Test]
    public function maxResultsCapsSortedEvents(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:daily@example.test
DTSTART;TZID=Europe/Paris:20260310T100000
DTEND;TZID=Europe/Paris:20260310T110000
RRULE:FREQ=DAILY;COUNT=5
SUMMARY:Quotidien
END:VEVENT
ICS, max: 3);

        self::assertCount(3, $events);
        self::assertSame('2026-03-10T10:00:00+01:00', $events[0]['start']->format(DATE_ATOM));
        self::assertSame('2026-03-12T10:00:00+01:00', $events[2]['start']->format(DATE_ATOM));
    }

    #[Test]
    public function pastAndFutureEventsOutsideWindowAreExcluded(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:past@example.test
DTSTART;TZID=Europe/Paris:20260110T100000
DTEND;TZID=Europe/Paris:20260110T110000
SUMMARY:Passé
END:VEVENT
BEGIN:VEVENT
UID:future@example.test
DTSTART;TZID=Europe/Paris:20260610T100000
DTEND;TZID=Europe/Paris:20260610T110000
SUMMARY:Futur
END:VEVENT
BEGIN:VEVENT
UID:ongoing@example.test
DTSTART;TZID=Europe/Paris:20260101T100000
DTEND;TZID=Europe/Paris:20261231T110000
SUMMARY:En cours
END:VEVENT
ICS, from: '2026-02-01', to: '2026-03-01');

        self::assertCount(1, $events);
        self::assertSame('En cours', $events[0]['summary']);
    }

    #[Test]
    public function pastEventInsideWindowIsReturned(): void
    {
        // La fenêtre peut commencer avant maintenant : un événement antérieur
        // est retourné comme les autres.
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:past@example.test
DTSTART;TZID=Europe/Paris:20260115T100000
DTEND;TZID=Europe/Paris:20260115T110000
SUMMARY:Rétrospective
END:VEVENT
ICS, from: '2026-01-01', to: '2026-02-01');

        self::assertCount(1, $events);
        self::assertSame('Rétrospective', $events[0]['summary']);
    }

    #[Test]
    public function unknownTimezoneMakesFeedUnreadable(): void
    {
        $reader = new IcalEventReader($this->createApplication());
        $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nUID:x\n"
            . "DTSTART;TZID=Mars/Olympus:20260110T100000\n"
            . "DTEND;TZID=Mars/Olympus:20260110T110000\nSUMMARY:Inconnu\n"
            . "END:VEVENT\nEND:VCALENDAR\n";

        try {
            $reader->read(
                $ics,
                new DateTimeImmutable('2026-01-01', new DateTimeZone('Europe/Paris')),
                new DateTimeImmutable('2026-02-01', new DateTimeZone('Europe/Paris')),
                'Europe/Paris',
            );
        } catch (IcalException $exception) {
            self::assertSame('invalid_feed', $exception->failureCode);

            return;
        }

        self::fail('Un TZID inconnu doit rendre le flux illisible.');
    }

    #[Test]
    public function invalidFeedThrows(): void
    {
        $reader = new IcalEventReader($this->createApplication());

        $this->expectException(IcalException::class);

        $reader->read(
            "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\npas une propriété\nEND:VEVENT\nEND:VCALENDAR",
            new DateTimeImmutable('2026-01-01', new DateTimeZone('Europe/Paris')),
            new DateTimeImmutable('2026-02-01', new DateTimeZone('Europe/Paris')),
            'Europe/Paris',
        );
    }

    #[Test]
    public function eventShapeMatchesTheActionSchema(): void
    {
        $events = $this->read(<<<'ICS'
BEGIN:VEVENT
UID:schema-1@example.test
DTSTART;TZID=Europe/Paris:20260310T100000
DTEND;TZID=Europe/Paris:20260310T110000
SUMMARY:Réunion
DESCRIPTION:Contenu
LOCATION:Salle
END:VEVENT
ICS);

        foreach ($events as &$event) {
            $event['start'] = new DateValue($event['start']);
            $event['end'] = new DateValue($event['end']);
        }
        unset($event);

        $this->assertActionOutputMatchesSchema('ical::listEvents', $events);
    }

    /** @return list<array<string, mixed>> */
    private function read(
        string $vevents,
        string $from = '2026-01-01',
        string $to = '2027-01-01',
        string $include = '',
        string $exclude = '',
        int $max = 100,
    ): array {
        $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Tycms test//EN\n" . $vevents . "\nEND:VCALENDAR\n";

        $reader = new IcalEventReader($this->createApplication());

        return $reader->read(
            $ics,
            new DateTimeImmutable($from, new DateTimeZone('Europe/Paris')),
            new DateTimeImmutable($to, new DateTimeZone('Europe/Paris')),
            'Europe/Paris',
            $include,
            $exclude,
            $max,
        );
    }
}
