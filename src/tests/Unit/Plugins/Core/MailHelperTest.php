<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use InvalidArgumentException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use YTassy\Tycms\Exceptions\ApplicationException;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Crypt\CryptHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MailAdminHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MailHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MailLogHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Template\TemplateHelper;
use YTassy\Tycms\CoreExts\Core\Models\Config;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\CoreExts\MainTemplate\Template as MainTemplate;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class MailHelperTest extends FrameworkTestCase
{
    public function testCurrentSpaceConfiguresHtmlAndAllAddressTypes(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [$space->id => $space], $mailer);

        self::assertTrue($helper->sendRawHtml(
            ['to@example.test' => 'Destinataire', 'second@example.test'],
            'Sujet éè',
            '<p>Bonjour <strong>éè</strong></p>',
            cc: 'cc@example.test',
            bcc: ['bcc@example.test'],
            replyTo: ['reply@example.test' => 'Réponse'],
            attachments: [['path' => __FILE__, 'name' => 'preuve.php']],
        ));

        self::assertTrue($mailer->sent);
        self::assertSame('smtp.example.test', $mailer->params['mail_smtp_host']);
        self::assertSame(465, $mailer->params['mail_smtp_port']);
        self::assertSame('ssl', $mailer->params['mail_smtp_secure']);
        self::assertTrue($mailer->params['mail_smtp_auth']);
        self::assertSame('smtp-user', $mailer->params['mail_smtp_user']);
        self::assertSame('smtp-pass', $mailer->password);
        self::assertSame('source@example.test', $mailer->from()[0]->getAddress());
        self::assertSame('Source', $mailer->from()[0]->getName());
        self::assertSame('Sujet éè', $mailer->subject());
        self::assertSame('<p>Bonjour <strong>éè</strong></p>', $mailer->html());
        self::assertNotEmpty($mailer->text());
        self::assertCount(2, $mailer->to());
        self::assertCount(1, $mailer->cc());
        self::assertCount(1, $mailer->bcc());
        self::assertCount(1, $mailer->replyTo());
        self::assertCount(1, $mailer->attachments());
    }

    public function testExplicitSpaceAndDisabledSending(): void
    {
        $app = $this->createMailApplication();
        $current = $this->space($app, 1);
        $source = $this->space($app, 2);
        $source->params = array_merge((array) $source->params, [
            'mail_smtp_host' => 'other.example.test',
            'mail_smtp_secure' => 'tls',
            'mail_smtp_port' => 587,
            'mail_smtp_auth' => false,
        ]);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $current, [1 => $current, 2 => $source], $mailer);

        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>', 2));
        self::assertSame('other.example.test', $mailer->params['mail_smtp_host']);
        self::assertSame('tls', $mailer->params['mail_smtp_secure']);
        self::assertFalse($mailer->params['mail_smtp_auth']);

        $source->params = (object) array_merge($source->params, ['mail_smtp_secure' => '', 'mail_smtp_port' => 25]);
        $plainMailer = new RecordingTransport();
        $helper = $this->helper($app, $current, [1 => $current, 2 => $source], $plainMailer);
        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>', $source));
        self::assertSame('', $plainMailer->params['mail_smtp_secure']);

        $source->params = (object) array_merge((array) $source->params, ['mail_online' => false]);
        $disabledMailer = new RecordingTransport();
        $helper = $this->helper($app, $current, [1 => $current, 2 => $source], $disabledMailer);
        self::assertFalse($helper->sendHtml('to@example.test', 'Sujet', '<p>HTML</p>', $source));
        self::assertFalse($disabledMailer->sent);
    }

    public function testUnknownSpaceAndIncompleteConfigurationFailBeforeSending(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer);

        try {
            $helper->sendHtml('to@example.test', 'Sujet', '<p>HTML</p>', 99);
            self::fail('Un espace inconnu doit être refusé.');
        } catch (InvalidArgumentException) {
            self::assertFalse($mailer->sent);
        }

        $space->params = array_merge((array) $space->params, ['mail_smtp_host' => '']);
        $this->expectException(ApplicationException::class);
        $helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>');
    }

    public function testSmtpPasswordIsEncryptedOnSaveAndDecryptedForSending(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer);
        $adminHelper = $this->adminHelper($app, $mailer);

        $params = $adminHelper->protectSmtpPassword((array) $space->params, 'nouveau-secret');
        self::assertSame(1, $params['mail_smtp_pass_key_version']);
        self::assertNotSame('nouveau-secret', $params['mail_smtp_pass']);
        self::assertSame($params, $adminHelper->protectSmtpPassword($params, ''));
        $space->params = $params;
        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>'));
        self::assertSame('nouveau-secret', $mailer->password);

        $legacy = (array) $space->params;
        $legacy['mail_smtp_pass'] = 'ancien-secret';
        unset($legacy['mail_smtp_pass_key_version']);
        $upgraded = $adminHelper->protectSmtpPassword($legacy, '');
        self::assertSame(1, $upgraded['mail_smtp_pass_key_version']);
        self::assertNotSame('ancien-secret', $upgraded['mail_smtp_pass']);
        $space->params = $upgraded;
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer);
        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>'));
        self::assertSame('ancien-secret', $mailer->password);
    }

    #[Group('SEC-041')]
    public function testAdminMailKeepsThePasswordOnlyForTheSameConnection(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 2);
        $space->title = '<Espace test>';
        $mailer = new RecordingTransport();
        $adminHelper = $this->adminHelper($app, $mailer);
        $stored = $adminHelper->protectSmtpPassword((array) $space->params, 'secret-stocke');
        $space->params = $stored;

        self::assertTrue($adminHelper->sendTestHtml($space, 'test@example.test', [
            'mail_online' => true,
            'mail_from_name' => 'Nom temporaire',
            'mail_smtp_port' => '465',
            'mail_smtp_pass' => '',
        ]));
        self::assertSame('smtp.example.test', $mailer->params['mail_smtp_host']);
        self::assertSame('Nom temporaire', $mailer->from()[0]->getName());
        self::assertSame('secret-stocke', $mailer->password);
        self::assertSame($stored, $space->params);
        self::assertStringContainsString('&lt;Espace test&gt;', $mailer->html());

        $newMailer = new RecordingTransport();
        $adminHelper = $this->adminHelper($app, $newMailer);
        self::assertTrue($adminHelper->sendTestHtml($space, 'test@example.test', [
            'mail_smtp_host' => 'brouillon.example.test',
            'mail_smtp_pass' => 'secret-nouveau',
        ]));
        self::assertSame('brouillon.example.test', $newMailer->params['mail_smtp_host']);
        self::assertSame('secret-nouveau', $newMailer->password);
        self::assertSame($stored, $space->params);
    }

    #[Group('SEC-041')]
    #[DataProvider('smtpConnectionChanges')]
    public function testChangingAnAuthenticatedConnectionRequiresANewPassword(array $change): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 2);
        $mailer = new RecordingTransport();
        $helper = $this->adminHelper($app, $mailer);
        $stored = $helper->protectSmtpPassword((array) $space->params, 'secret-stocke');
        $space->params = $stored;

        try {
            $helper->sendTestHtml($space, 'test@example.test', $change);
            self::fail('La prévisualisation a accepté l’ancien mot de passe.');
        } catch (ExceptionResponse) {
            self::assertFalse($mailer->sent);
        }

        $this->expectException(ExceptionResponse::class);
        $helper->protectSmtpPassword(array_replace($stored, $change), '', $stored);
    }

    public static function smtpConnectionChanges(): iterable
    {
        yield 'serveur' => [['mail_smtp_host' => 'autre.example.test']];
        yield 'port' => [['mail_smtp_port' => 587]];
        yield 'mode TLS' => [['mail_smtp_secure' => 'tls']];
        yield 'compte' => [['mail_smtp_user' => 'autre-compte']];
    }

    #[Group('SEC-041')]
    public function testSwitchingToAnotherUnauthenticatedConnectionDropsTheStoredPassword(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 2);
        $space->title = 'Espace de test';
        $mailer = new RecordingTransport();
        $helper = $this->adminHelper($app, $mailer);
        $stored = $helper->protectSmtpPassword((array) $space->params, 'secret-stocke');
        $space->params = $stored;

        $change = ['mail_smtp_host' => 'sans-auth.example.test', 'mail_smtp_auth' => false];
        $updated = $helper->protectSmtpPassword(array_replace($stored, $change), '', $stored);
        self::assertSame('', $updated['mail_smtp_pass']);
        self::assertSame(0, $updated['mail_smtp_pass_key_version']);

        self::assertTrue($helper->sendTestHtml($space, 'test@example.test', $change));
        self::assertFalse($mailer->params['mail_smtp_auth']);
        self::assertSame('', $mailer->password);
    }

    public function testGlobalMailSwitchBlocksRegularAndAdminSending(): void
    {
        $app = $this->createApplication();
        $app->getConf()->mailonline = false;
        $space = $this->space($app, 1);
        $space->title = 'Espace de test';

        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer);
        self::assertFalse($helper->sendHtml('to@example.test', 'Sujet', '<p>HTML</p>'));
        self::assertFalse($mailer->sent);

        $adminMailer = new RecordingTransport();
        $adminHelper = $this->adminHelper($app, $adminMailer);
        self::assertFalse($adminHelper->sendTestHtml($space, 'to@example.test', [
            'mail_online' => true,
            'mail_smtp_host' => 'brouillon.example.test',
        ]));
        self::assertFalse($adminHelper->sendTemplateTestHtml($space, 'to@example.test', (object) [], 'default'));
        self::assertFalse($adminMailer->sent);
    }

    public function testDefaultBlankAndRawModesUseTheSourceSpaceTemplate(): void
    {
        $app = $this->createMailApplication();
        $current = $this->space($app, 1);
        $source = $this->space($app, 2);
        $source->title = 'Espace source';
        $source->params['main_host'] = 'source.example.test';
        $config = new Config($app);
        $config->params = (object) [
            'logo_email' => '/medias/source/logo.png',
            'email_default_outer_background' => '#EAEAEA',
            'email_footer_text' => '© {space} {year}',
        ];
        $template = new MainTemplate($app);
        $templateHelper = $this->createStub(TemplateHelper::class);
        $selected = [];
        $templateHelper->method('getTemplateAndExtension')->willReturnCallback(
            static function (string $name, ?int $spaceId) use ($config, $template, &$selected): array {
                $selected[] = [$name, $spaceId];
                return [$config, $template];
            }
        );
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $current, [1 => $current, 2 => $source], $mailer, $templateHelper);

        self::assertTrue($helper->sendHtml('to@example.test', 'Sujet', '<p>Bonjour</p>', 2));
        self::assertSame([['tpl_main', 2]], $selected);
        self::assertStringContainsString('https://source.example.test/medias/source/logo.png', $mailer->html());
        self::assertStringContainsString('© Espace source ' . date('Y'), $mailer->html());
        self::assertStringContainsString('#EAEAEA', $mailer->html());
        self::assertStringContainsString('<p>Bonjour</p>', $mailer->html());
        self::assertStringNotContainsString('.email-content', $mailer->text());

        self::assertTrue($helper->sendBlankHtml('to@example.test', 'Sujet', '<p>Simple</p>', 2));
        self::assertSame([['tpl_main', 2], ['tpl_main', 2]], $selected);
        self::assertStringContainsString('<p>Simple</p>', $mailer->html());
        self::assertStringNotContainsString('logo.png', $mailer->html());
        self::assertStringNotContainsString('<table', $mailer->html());

        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>Brut</p>', 2));
        self::assertSame('<p>Brut</p>', $mailer->html());
        self::assertCount(2, $selected);
    }

    public function testTemplatedModesAbsolutizeRelativeMediaUrlsButRawModeDoesNot(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $space->title = 'Espace source';
        $space->params['main_host'] = 'source.example.test';
        $config = new Config($app);
        $config->params = (object) [
            'email_default_outer_background' => '#EAEAEA',
        ];
        $templateHelper = $this->createStub(TemplateHelper::class);
        $templateHelper->method('getTemplateAndExtension')
            ->willReturn([$config, new MainTemplate($app)]);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer, $templateHelper);
        $html = '<p><img src="/medias/source/photo.jpg" alt="Photo"></p>';

        self::assertTrue($helper->sendDefaultHtml('to@example.test', 'Sujet', $html));
        self::assertStringContainsString(
            'https://source.example.test/medias/source/photo.jpg',
            $mailer->html(),
        );

        // Le mode raw ne doit pas réécrire le HTML fourni.
        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', $html));
        self::assertSame($html, $mailer->html());
    }

    public function testTemplateMailPreviewUsesDraftPresentationAndSavedSmtpSettings(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 3);
        $space->title = 'Espace test';
        $space->params['main_host'] = 'preview.example.test';
        $templateHelper = $this->createStub(TemplateHelper::class);
        $templateHelper->method('getTemplateExtension')->willReturn(new MainTemplate($app));
        $mailer = new RecordingTransport();
        $adminHelper = $this->adminHelper($app, $mailer, $templateHelper);

        self::assertTrue($adminHelper->sendTemplateTestHtml($space, 'preview@example.test', (object) [
            'email_default_outer_background' => '#AABBCC',
            'email_blank_background' => '#DDEEFF',
        ], 'default'));
        self::assertSame('source@example.test', $mailer->from()[0]->getAddress());
        self::assertSame('smtp.example.test', $mailer->params['mail_smtp_host']);
        self::assertStringContainsString('#AABBCC', $mailer->html());
        self::assertStringContainsString('https://preview.example.test', $mailer->html());

        self::assertTrue($adminHelper->sendTemplateTestHtml($space, 'preview@example.test', (object) [
            'email_blank_background' => '#DDEEFF',
        ], 'blank'));
        self::assertStringContainsString('#DDEEFF', $mailer->html());
        self::assertStringNotContainsString('<table', $mailer->html());
    }

    public function testTemplatedMailRequiresTheSourceSpaceMainHost(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $helper = $this->helper($app, $space, [1 => $space], $mailer);

        $this->expectException(ApplicationException::class);
        $this->expectExceptionMessage('domaine principal');
        $helper->sendDefaultHtml('to@example.test', 'Sujet', '<p>HTML</p>');
    }

    public function testUnknownRenderModeIsRejected(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $helper = $this->helper($app, $space, [1 => $space], new RecordingTransport());

        $this->expectException(InvalidArgumentException::class);
        $helper->sendHtml('to@example.test', 'Sujet', '<p>HTML</p>', renderMode: 'unknown');
    }

    public function testSuccessfulSendCreatesProcessingThenDoneLog(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $logHelper = new RecordingMailLogHelper($app);
        $helper = $this->helper($app, $space, [1 => $space], $mailer, null, $logHelper);

        self::assertTrue($helper->sendRawHtml(
            ['to@example.test' => 'Destinataire'],
            'Sujet',
            '<p>HTML</p>',
            secrets: ['secret-value'],
        ));

        self::assertCount(1, $logHelper->added);
        self::assertSame(1, $logHelper->added[0]['space_id']);
        self::assertSame(MailLogHelper::KIND_HTML, $logHelper->added[0]['kind']);
        self::assertSame(['secret-value'], $logHelper->added[0]['secrets']);
        self::assertSame('source@example.test', $logHelper->added[0]['from_email']);
        self::assertCount(1, $logHelper->done);
        self::assertSame(1, $logHelper->done[0]['logId']);
        self::assertSame([], $logHelper->failed);
    }

    public function testTransportExceptionMarksTheLogAndIsRethrown(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $mailer = new RecordingTransport();
        $mailer->failure = new TransportException('550 refusé');
        $logHelper = new RecordingMailLogHelper($app);
        $helper = $this->helper($app, $space, [1 => $space], $mailer, null, $logHelper);

        try {
            $helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>');
            self::fail('Une exception SMTP doit remonter.');
        } catch (TransportException $exception) {
            self::assertSame('550 refusé', $exception->getMessage());
        }

        self::assertCount(1, $logHelper->failed);
        self::assertSame('SMTP_SEND_FAILED', $logHelper->failed[0]['errorCode']);
        self::assertSame('550 refusé', $logHelper->failed[0]['errorMessage']);
    }

    public function testJournalFailureDoesNotBlockTheSend(): void
    {
        $app = $this->createMailApplication();
        $space = $this->space($app, 1);
        $logHelper = new RecordingMailLogHelper($app);
        $logHelper->addFailure = new \RuntimeException('db down');
        $helper = $this->helper($app, $space, [1 => $space], new RecordingTransport(), null, $logHelper);

        self::assertTrue($helper->sendRawHtml('to@example.test', 'Sujet', '<p>HTML</p>'));
        self::assertSame([], $logHelper->added);
        self::assertSame([], $logHelper->done);
    }

    public function testKnownSensitiveVariablesAreCollectedForMasking(): void
    {
        self::assertSame(
            ['mot-de-passe', 'https://example.test/reset/jeton'],
            MailHelper::sensitiveVariableValues([
                'initial_password' => 'mot-de-passe',
                'reset_url' => 'https://example.test/reset/jeton',
                'first_name' => 'Alice',
            ]),
        );

        self::assertSame([], MailHelper::sensitiveVariableValues([
            'initial_password' => '',
            'reset_url' => null,
        ]));
    }

    private function createMailApplication(): Application
    {
        $app = $this->createApplication();
        $app->getConf()->mailonline = true;

        return $app;
    }

    private function space(Application $app, int $id): Space
    {
        $space = new Space($app);
        $space->id = $id;
        $space->template = 'tpl_main';
        $space->params = [
            'mail_online' => true,
            'mailer' => 'smtp',
            'mail_from' => 'source@example.test',
            'mail_from_name' => 'Source',
            'mail_smtp_host' => 'smtp.example.test',
            'mail_smtp_port' => 465,
            'mail_smtp_secure' => 'ssl',
            'mail_smtp_auth' => true,
            'mail_smtp_user' => 'smtp-user',
            'mail_smtp_pass' => 'smtp-pass',
        ];

        return $space;
    }

    /** @param array<int, Space> $spaces */
    private function helper(
        Application $app, Space $current, array $spaces, RecordingTransport $mailer,
        ?TemplateHelper $templateHelper = null, ?MailLogHelper $logHelper = null,
    ): MailHelper
    {
        $spaceHelper = $this->createStub(SpaceHelper::class);
        $spaceHelper->method('getCurrentSpace')->willReturn($current);
        $spaceHelper->method('getSpacesByIds')->willReturnCallback(
            static fn (array $ids): array => array_intersect_key($spaces, array_flip($ids))
        );

        $cryptHelper = new CryptHelper($app);
        $logHelper ??= new RecordingMailLogHelper($app);

        return new class($app, $spaceHelper, $cryptHelper, $mailer, $templateHelper, $logHelper) extends MailHelper {
            public function __construct(
                Application $app,
                private SpaceHelper $spaceHelper,
                private CryptHelper $cryptHelper,
                private RecordingTransport $mailer,
                private ?TemplateHelper $templateHelper,
                private MailLogHelper $logHelper,
            ) {
                parent::__construct($app);
            }

            public function getSharedExtensionsClass(string $className): BaseApplicationItem
            {
                return match ($className) {
                    CryptHelper::class => $this->cryptHelper,
                    MailLogHelper::class => $this->logHelper,
                    TemplateHelper::class => $this->templateHelper ?? throw new \LogicException('TemplateHelper non simulé.'),
                    default => $this->spaceHelper,
                };
            }

            public array $transportParams = [];

            protected function createTransport(array $params, string $password): TransportInterface
            {
                $this->transportParams = $params;
                $this->mailer->params = $params;
                $this->mailer->password = $password;

                return $this->mailer;
            }
        };
    }

    private function adminHelper(Application $app, RecordingTransport $mailer, ?TemplateHelper $templateHelper = null): MailAdminHelper
    {
        $logHelper = new RecordingMailLogHelper($app);

        return new class($app, $mailer, $templateHelper, $logHelper) extends MailAdminHelper {
            public function __construct(
                Application $app,
                private RecordingTransport $mailer,
                private ?TemplateHelper $templateHelper,
                private MailLogHelper $logHelper,
            )
            {
                parent::__construct($app);
            }

            public function getSharedExtensionsClass(string $className): BaseApplicationItem
            {
                return match ($className) {
                    MailLogHelper::class => $this->logHelper,
                    TemplateHelper::class => $this->templateHelper
                        ?? throw new \LogicException('TemplateHelper non simulé.'),
                    default => parent::getSharedExtensionsClass($className),
                };
            }

            public array $transportParams = [];

            protected function createTransport(array $params, string $password): TransportInterface
            {
                $this->transportParams = $params;
                $this->mailer->params = $params;
                $this->mailer->password = $password;

                return $this->mailer;
            }
        };
    }
}

final class RecordingTransport implements TransportInterface
{
    public bool $sent = false;

    public ?Email $message = null;

    /** @var array<string, mixed> */
    public array $params = [];

    public string $password = '';

    public ?\Throwable $failure = null;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->sent = true;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->message = $message instanceof Email ? $message : null;

        return null;
    }

    public function html(): string
    {
        $body = $this->message?->getHtmlBody();

        return is_string($body) ? $body : '';
    }

    public function text(): string
    {
        $body = $this->message?->getTextBody();

        return is_string($body) ? $body : '';
    }

    public function subject(): string
    {
        return $this->message?->getSubject() ?? '';
    }

    /** @return list<\Symfony\Component\Mime\Address> */
    public function from(): array
    {
        return $this->message?->getFrom() ?? [];
    }

    /** @return list<\Symfony\Component\Mime\Address> */
    public function to(): array
    {
        return $this->message?->getTo() ?? [];
    }

    /** @return list<\Symfony\Component\Mime\Address> */
    public function cc(): array
    {
        return $this->message?->getCc() ?? [];
    }

    /** @return list<\Symfony\Component\Mime\Address> */
    public function bcc(): array
    {
        return $this->message?->getBcc() ?? [];
    }

    /** @return list<\Symfony\Component\Mime\Address> */
    public function replyTo(): array
    {
        return $this->message?->getReplyTo() ?? [];
    }

    public function attachments(): array
    {
        return $this->message?->getAttachments() ?? [];
    }

    public function __toString(): string
    {
        return 'recording';
    }
}

/**
 * Journal en mémoire : les tests vérifient le contrat de MailHelper sans base.
 */
final class RecordingMailLogHelper extends MailLogHelper
{
    public bool $enabled = true;

    public ?\Throwable $addFailure = null;

    /** @var list<array<string, mixed>> */
    public array $added = [];

    /** @var list<array<string, mixed>> */
    public array $done = [];

    /** @var list<array<string, mixed>> */
    public array $failed = [];

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function add(
        ?int $spaceId,
        string $kind,
        string|array $to,
        string $subject,
        string $bodyHtml,
        string|array $cc = [],
        string|array $bcc = [],
        array $attachments = [],
        ?string $templateKey = null,
        ?string $locale = null,
        array $secrets = [],
        ?int $jobId = null,
        ?int $userId = null,
        ?string $fromEmail = null,
        ?string $fromName = null,
    ): ?int {
        if ($this->addFailure !== null) {
            throw $this->addFailure;
        }

        $this->added[] = [
            'space_id' => $spaceId,
            'kind' => $kind,
            'to' => $to,
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'cc' => $cc,
            'bcc' => $bcc,
            'attachments' => $attachments,
            'template_key' => $templateKey,
            'locale' => $locale,
            'secrets' => $secrets,
            'job_id' => $jobId,
            'user_id' => $userId,
            'from_email' => $fromEmail,
            'from_name' => $fromName,
        ];

        return count($this->added);
    }

    public function markDone(
        int $logId,
        ?string $messageId,
        ?string $bodyText,
        array $secrets,
        int $durationMs,
    ): void {
        $this->done[] = compact('logId', 'messageId', 'bodyText', 'secrets', 'durationMs');
    }

    public function markFailed(
        int $logId,
        string $errorCode,
        ?string $errorClass,
        ?string $errorMessage,
        ?string $bodyText,
        array $secrets,
        int $durationMs,
    ): void {
        $this->failed[] = compact(
            'logId', 'errorCode', 'errorClass', 'errorMessage', 'bodyText', 'secrets', 'durationMs',
        );
    }
}
