<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use Google\Service\Sheets;
use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GoogleSheetsListSheetsAction;
use YTassy\Tycms\CoreExts\Core\Automation\Support\GoogleSheetsClient;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaAssertions;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class GoogleSheetsListSheetsActionTest extends FrameworkTestCase
{
    use ReturnSchemaAssertions;

    #[Test]
    public function listsSheetsWithTheExpectedShape(): void
    {
        $app = $this->createApplication();
        $fakeSheets = $this->fakeSheets();

        // Le client réel reste utilisé ; seul le service Google est remplacé
        // dans son cache privé pour éviter tout appel réseau.
        $client = new GoogleSheetsClient($app);
        (new \ReflectionProperty(GoogleSheetsClient::class, 'services'))
            ->setValue($client, [1 => $fakeSheets]);
        $shared = (new \ReflectionProperty(Application::class, 'sharedExtensionsClasses'))
            ->getValue($app);
        $shared[GoogleSheetsClient::class] = $client;
        (new \ReflectionProperty(Application::class, 'sharedExtensionsClasses'))
            ->setValue($app, $shared);

        $result = (new GoogleSheetsListSheetsAction($app))->execute($this->context(), [
            'spreadsheetId' => 'spreadsheet-test',
        ]);

        self::assertCount(1, $result);
        self::assertSame('Données', $result[0]['title']);
        $this->assertActionOutputMatchesSchema('google_sheets::listSheets', $result);
    }

    private function fakeSheets(): Sheets
    {
        $grid = new class {
            public function getRowCount(): int
            {
                return 100;
            }

            public function getColumnCount(): int
            {
                return 12;
            }
        };

        $properties = new class($grid) {
            public function __construct(private readonly object $grid)
            {
            }

            public function getSheetId(): int
            {
                return 42;
            }

            public function getTitle(): string
            {
                return 'Données';
            }

            public function getIndex(): int
            {
                return 0;
            }

            public function getGridProperties(): object
            {
                return $this->grid;
            }
        };

        $sheet = new class($properties) {
            public function __construct(private readonly object $properties)
            {
            }

            public function getProperties(): object
            {
                return $this->properties;
            }
        };

        $spreadsheet = new class($sheet) {
            public function __construct(private readonly object $sheet)
            {
            }

            public function getSheets(): array
            {
                return [$this->sheet];
            }
        };

        $spreadsheets = new class($spreadsheet) {
            public function __construct(private readonly object $spreadsheet)
            {
            }

            public function get(string $spreadsheetId, array $options = []): object
            {
                return $this->spreadsheet;
            }
        };

        return new class($spreadsheets) extends Sheets {
            public function __construct(private readonly object $fakeSpreadsheets)
            {
                $this->spreadsheets = $this->fakeSpreadsheets;
            }
        };
    }

    private function context(): ActionContext
    {
        $position = new SourcePosition(0, 1, 1);

        return new ActionContext(
            principalType: AutomationPrincipalType::SERVICE,
            principalId: 1,
            spaceId: 1,
            runId: 10,
            scenarioId: 0,
            versionId: 0,
            span: new SourceSpan($position, $position),
        );
    }
}
