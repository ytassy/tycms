<?php

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\DiagramShortCode;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Config\FormsHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Crypt\CryptHelper;
use YTassy\Tycms\CoreExts\Core\Helper\UserHelper;
use YTassy\Tycms\CoreExts\Core\Models\User;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class ShortCodeTest extends FrameworkTestCase
{
    /** @param list<int> $roles */
    private function helper(?User $user = null, array $roles = []): ShortCodeTestHelper
    {
        $app = $this->createApplication();
        $helper = new ShortCodeTestHelper($app);
        $users = $this->createStub(UserHelper::class);
        $users->method('getUser')->willReturn($user);
        $acl = $this->createStub(AclHelper::class);
        $acl->method('hasGlobalRole')->willReturnCallback(
            static fn(int $roleId, int|\YTassy\Tycms\CoreExts\Core\Models\Space|null $space = null): bool
                => in_array($roleId, $roles, true),
        );
        $helper->services = [
            UserHelper::class => $users,
            CryptHelper::class => new CryptHelper($app),
            AclHelper::class => $acl,
        ];
        return $helper;
    }

    public function testConnectedUserValuesAreEscapedAndNameCombinesBothParts(): void
    {
        $user = new User($this->createApplication());
        $user->id = 12;
        $user->first_name = ' <Ada> ';
        $user->last_name = ' Lovelace ';
        $user->email = 'ada@example.test';
        $html = $this->helper($user)->applyShortCodes('<p>[[USER_name]] / [[USER_id]] / [[USER_email]]</p>', 7);
        self::assertSame('<p>&lt;Ada&gt; Lovelace / 12 / ada@example.test</p>', $html);
    }

    public function testAnonymousUserShortcodesAreEmpty(): void
    {
        self::assertSame('<p>//</p>', $this->helper()->applyShortCodes('<p>[[USER_name]]/[[USER_id]]/[[USER_email]]</p>', 7));
    }

    public function testAttributesCodeCommentsAndUnknownShortcodesStayLiteral(): void
    {
        $source = '<p title="[[USER_name]]">[[VAR_test]] {{USER_name}}</p>'
            . '<pre>[[USER_id]]</pre><code>[[USER_name]]</code><!-- [[USER_email]] -->';
        $html = $this->helper()->applyShortCodes($source, 7);
        self::assertStringContainsString('title="[[USER_name]]"', $html);
        self::assertStringContainsString('[[VAR_test]] {{USER_name}}', $html);
        self::assertStringContainsString('<pre>[[USER_id]]</pre>', $html);
        self::assertStringContainsString('<code>[[USER_name]]</code>', $html);
        self::assertStringContainsString('<!-- [[USER_email]] -->', $html);
    }

    public function testDiagramKeepsIndentationAndDoesNotExpandUserInsideItsSource(): void
    {
        $helper = $this->helper();
        $helper->params = (object) ['mermaid_default_theme' => 'forest', 'mermaid_default_sketch' => '0'];
        $html = $helper->applyShortCodes('<p>[[DIAGRAM,width=600px]]</p><p>mindmap</p>'
            . '<p>&nbsp; root(([[USER_name]]))</p><p>[[/DIAGRAM]]</p>', 7);
        self::assertStringContainsString('data-shortcode-diagram="1"', $html);
        self::assertStringContainsString('data-mermaid-theme="forest"', $html);
        self::assertStringContainsString('width:600px', $html);
        self::assertStringContainsString("mindmap\n  root(([[USER_name]]))", $html);
        self::assertSame("mindmap\n  root(([[USER_name]]))", self::diagramSource($html));

        // Le second passage conserve le diagramme : même source, mêmes attributs.
        // La comparaison porte sur ce qui est rendu, pas sur la sérialisation HTML
        // brute : libxml ajoute ou retire la valeur vide d'un attribut booléen selon
        // sa version (« hidden » ou « hidden="" »), sans changer le rendu.
        $second = $helper->applyShortCodes($html, 7);
        self::assertSame(self::diagramSource($html), self::diagramSource($second));
        self::assertSame(self::diagramAttributes($html), self::diagramAttributes($second));
        self::assertSame(1, substr_count($second, 'data-shortcode-diagram="1"'));
    }

    /** Source brute du diagramme, telle qu'elle sera rendue par Mermaid. */
    private static function diagramSource(string $html): string
    {
        preg_match('~<pre class="tytools-mermaid-source"[^>]*>(.*?)</pre>~s', $html, $match);
        return html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Attributs de la balise du diagramme, dans l'ordre du rendu. */
    private static function diagramAttributes(string $html): array
    {
        preg_match('~<div id="[^"]+" class="tytools-mermaid"[^>]*>~', $html, $match);
        preg_match_all('~([a-z-]+)="([^"]*)"~', $match[0] ?? '', $attributes, PREG_SET_ORDER);
        return array_values(array_filter(array_map(
            static fn(array $attribute): string|false => str_starts_with($attribute[1], 'data-')
                ? $attribute[1] . '=' . $attribute[2]
                : false,
            $attributes
        ), static fn(string|false $attribute): bool => $attribute !== false));
    }

    public function testDiagramRejectsUnknownAndRepeatedOptions(): void
    {
        foreach (['space=2', 'width=10px,width=20px', 'theme=invalid', 'wrapwidth=1'] as $options) {
            $html = DiagramShortCode::replace('[[DIAGRAM,' . $options . ']]flowchart LR A-->B[[/DIAGRAM]]');
            self::assertStringContainsString('Impossible de préparer', $html);
            self::assertStringNotContainsString('data-shortcode-diagram', $html);
        }
    }

    public function testDiagramOptionsSurviveTheRichTextSanitizer(): void
    {
        $html = HtmlSanitizer::sanitize(
            '<p>[[DIAGRAM,width=70%]]</p><p>flowchart LR</p><p>A--&gt;B</p><p>[[/DIAGRAM]]</p>',
        );
        $html = $this->helper()->applyShortCodes($html, 7);

        self::assertStringContainsString('data-shortcode-diagram="1"', $html);
        self::assertStringContainsString('width:70%', $html);
        self::assertStringNotContainsString('Impossible de préparer', $html);
    }

    public function testEachDiagramHasADistinctIdAndEscapedSource(): void
    {
        $html = $this->helper()->applyShortCodes('[[DIAGRAM]]flowchart LR A[&lt;img src=x onerror=alert(1)&gt;]--&gt;B[[/DIAGRAM]]'
            . '[[DIAGRAM]]flowchart LR C--&gt;D[[/DIAGRAM]]', 7);
        preg_match_all('/id="(tytools-mermaid-[a-f0-9]+)"/', $html, $matches);
        self::assertCount(2, array_unique($matches[1]));
        self::assertStringContainsString('&lt;img', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testRoleConditionsHideContentAccordingToTheUsersRoles(): void
    {
        $helper = $this->helper(null, [5]);
        $html = $helper->applyShortCodes(
            '[[IF_ROLE,5]]Visible [[IF_ROLE,6]]caché[[/IF_ROLE]]encore[[/IF_ROLE]] [[IF_ROLE,6]]Masqué[[/IF_ROLE]]',
            7,
        );

        self::assertStringContainsString('Visible', $html);
        self::assertStringContainsString('encore', $html);
        self::assertStringNotContainsString('caché', $html);
        self::assertStringNotContainsString('Masqué', $html);
    }

    public function testRoleNamesAreResolvedThroughTheExtension(): void
    {
        $helper = $this->helper(null, [5]);
        $helper->roleMap = ['Membre' => 5];

        self::assertStringContainsString(
            'Visible',
            $helper->applyShortCodes('[[IF_ROLE,Membre]]Visible[[/IF_ROLE]]', 7),
        );
        self::assertStringNotContainsString(
            'Masqué',
            $helper->applyShortCodes('[[IF_ROLE,Inconnu]]Masqué[[/IF_ROLE]]', 7),
        );
    }

    public function testPrintVisibilityAndPrintButton(): void
    {
        $html = $this->helper()->applyShortCodes(
            '[[PRINT_ONLY]]Papier[[/PRINT_ONLY]][[NO_PRINT_ONLY]]Écran[[/NO_PRINT_ONLY]][[PRINT_BTN,ma-classe,Imprimer la fiche]]',
            7,
        );

        self::assertStringContainsString('<span class="print-only">Papier</span>', $html);
        self::assertStringContainsString('<span class="d-print-none">Écran</span>', $html);
        self::assertStringContainsString('data-tycms-print', $html);
        self::assertStringContainsString('ma-classe', $html);
        self::assertStringContainsString('Imprimer la fiche', $html);
    }

    public function testLinkShortcodeRendersAExternalCardAndRejectsUnsafeSchemes(): void
    {
        $helper = $this->helper();
        $html = $helper->applyShortCodes('[[LINK,https://example.test/page,Mon lien]]', 7);

        self::assertStringContainsString('class="tycms-link-card"', $html);
        self::assertStringContainsString('href="https://example.test/page"', $html);
        self::assertStringContainsString('Mon lien', $html);
        self::assertStringContainsString('fa-paperclip', $html);

        $unsafe = $helper->applyShortCodes('[[LINK,javascript:alert(1),Cliquez]]', 7);
        self::assertStringNotContainsString('javascript:', $unsafe);
        self::assertStringNotContainsString('href=', $unsafe);
        self::assertStringContainsString('Cliquez', $unsafe);
    }

    public function testNotesAreCollectedInANumberedFooter(): void
    {
        $html = $this->helper()->applyShortCodes(
            'Texte[[NOTE,Note <strong>importante</strong>]] suite[[NOTE,Seconde note]]',
            7,
        );

        self::assertStringContainsString('<sup class="tycms-note-ref">1</sup>', $html);
        self::assertStringContainsString('<sup class="tycms-note-ref">2</sup>', $html);
        self::assertStringContainsString('class="tycms-notes"', $html);
        self::assertStringContainsString('<li>Note <strong>importante</strong></li>', $html);
        self::assertStringContainsString('<li>Seconde note</li>', $html);
    }

    public function testTabsRenderBootstrapMarkupAndAPrintableFlatVersion(): void
    {
        $html = $this->helper()->applyShortCodes(
            '[[TABS]][[TAB, Premier]]Contenu A[[/TAB]][[TAB, Second]]Contenu B[[/TAB]][[/TABS]]',
            7,
        );

        self::assertStringContainsString('class="tycms-tabs d-print-none"', $html);
        self::assertStringContainsString('data-bs-toggle="tab"', $html);
        self::assertStringContainsString('class="tab-pane fade show active"', $html);
        self::assertStringContainsString('Premier', $html);
        self::assertStringContainsString('Second', $html);
        self::assertStringContainsString('Contenu A', $html);
        self::assertStringContainsString('Contenu B', $html);
        self::assertStringContainsString('tycms-tabs-print print-only', $html);
    }

    public function testVideoExtendsToYoutubeAndDirectMedia(): void
    {
        $helper = $this->helper();

        $youtube = $helper->applyShortCodes('[[VIDEO,https://www.youtube.com/watch?v=abcdefghijk]]', 7);
        self::assertStringContainsString('https://www.youtube.com/embed/abcdefghijk', $youtube);

        $direct = $helper->applyShortCodes('[[VIDEO,https://example.test/video.mp4]]', 7);
        self::assertStringContainsString('<video controls', $direct);

        $audio = $helper->applyShortCodes('[[AUDIO,https://example.test/audio.mp3]]', 7);
        self::assertStringContainsString('<audio controls', $audio);
    }

    public function testBunnyTokensAreStoredAsJsonAndPreservedForTheAuthorizedEditor(): void
    {
        $helper = $this->helper();
        $helper->params = (object) [];
        $saved = $helper->prepareConfiguration(7, ['video_bunny_tokens' => '{"123":"test-secret"}']);
        self::assertSame('{"123":"test-secret"}', $saved['video_bunny_tokens']);
        self::assertArrayNotHasKey('video_bunny_tokens_encrypted', $saved);
        $helper->params = (object) $saved;
        self::assertSame($saved, $helper->prepareConfiguration(7, ['video_bunny_tokens' => '']));
        $editable = $helper->configurationForEditor(7, $saved);
        self::assertArrayNotHasKey('video_bunny_tokens_encrypted', $editable);
        self::assertSame(['123' => 'test-secret'], json_decode($editable['video_bunny_tokens'], true, 32, JSON_THROW_ON_ERROR));
        self::assertSame('{}', $helper->prepareConfiguration(7, ['video_bunny_tokens' => '{}'])['video_bunny_tokens']);
    }

    public function testPreviouslyEncryptedBunnyTokensAreReadableAndMigrated(): void
    {
        $helper = $this->helper();
        $legacy = ['video_bunny_tokens_encrypted' => $helper->services[CryptHelper::class]
            ->encrypt('{"123":"test-secret"}', 'shortcodes:bunny:7')];
        $helper->params = (object) $legacy;

        $editable = $helper->configurationForEditor(7, $legacy);
        self::assertSame(['123' => 'test-secret'], json_decode($editable['video_bunny_tokens'], true, 32, JSON_THROW_ON_ERROR));
        self::assertSame('{"123":"test-secret"}', $helper->prepareConfiguration(7, ['video_bunny_tokens' => ''])['video_bunny_tokens']);
        self::assertStringContainsString('token=', $helper->applyShortCodes('[[VIDEO, bunny:123/abc-def]]', 7));
    }

    public function testBunnySignatureUsesOnlyTheConfiguredLibraryAndNeverLeaksItsSecret(): void
    {
        $helper = $this->helper();
        $helper->params = (object) $helper->prepareConfiguration(7, ['video_bunny_tokens' => '{"123":"test-secret"}']);
        $html = $helper->applyShortCodes('[[VIDEO, bunny:123/abc-def]]', 7);
        self::assertStringNotContainsString('test-secret', $html);
        preg_match('/token=([a-f0-9]+)&amp;expires=([0-9]+)/', $html, $matches);
        self::assertSame(hash('sha256', 'test-secret' . 'abc-def' . $matches[2]), $matches[1]);
        self::assertStringNotContainsString('token=', $helper->applyShortCodes('[[VIDEO, bunny:456/abc-def]]', 7));
        self::assertStringContainsString('[[VIDEO, bunny:123/abc" onload=bad]]', $helper->applyShortCodes('[[VIDEO, bunny:123/abc" onload=bad]]', 7));
    }

    public function testFormProvidesOnlyPublicDefaultsAndKeepsSecretsEmpty(): void
    {
        $form = (new FormsHelper($this->createApplication()))->getConfigForm();
        $defaults = $form->getDefaultValues();
        self::assertSame('95%', $defaults['mermaid_default_width']);
        self::assertSame('', $defaults['video_bunny_tokens']);
        self::assertTrue($form->validateSubmittedValues((object) $defaults)->isValid());
        $defaults['mermaid_default_wrapwidth'] = 40.5;
        self::assertFalse($form->validateSubmittedValues((object) $defaults)->isValid());
    }
}

class ShortCodeTestHelper extends ShortCodeHelper
{
    public object $params;
    public array $services = [];
    /** @var array<string,int> */
    public array $roleMap = [];

    public function configuration(int $spaceId): object { return $this->params ?? (object) []; }
    public function getSharedExtensionsClass(string $className): BaseApplicationItem { return $this->services[$className]; }

    protected function resolveRoleId(string $role, int $spaceId): ?int
    {
        if (ctype_digit($role)) {
            return (int) $role;
        }

        return $this->roleMap[$role] ?? null;
    }
}
