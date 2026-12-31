<?php

namespace YTassy\Tycms\CoreExts\Core\Helper\ShortCode;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Models\Config;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Shortcodes;
use YTassy\Tycms\Tools\HtmlTools;

class ShortCodeHelper extends BaseHelper implements Shortcodes
{
    private array $configurations = [];

    /** Le HTML éditorial doit être purifié avant cet appel ; le résultat ne se stocke pas. */
    public function applyShortCodes(string $html, ?int $spaceId = null): string
    {
        if (!str_contains($html, '[[')) return $html;
        if (strlen($html) > 500000) throw new RuntimeException('Contenu de shortcodes trop volumineux.');

        $spaceId ??= $this->coreSpaceHelper->getCurrentSpace()->id;
        $params = $this->configuration($spaceId);
        $protected = [];
        $prefix = 'tf-shortcode-' . bin2hex(random_bytes(12)) . '-';
        $literal = $prefix . 'literal';
        $protect = static function (string $value) use (&$protected, $prefix): string {
            $key = $prefix . count($protected);
            $protected[$key] = $value;
            return $key;
        };

        // Masquer les attributs et les zones techniques avant tout remplacement de texte.
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body === null) return $html;
        $this->protectLiterals($body, $literal);
        $html = '';
        foreach ($body->childNodes as $node) $html .= $dom->saveHTML($node);

        // Les sources Mermaid sont opaques : USER et VIDEO n'y sont jamais interprétés.
        $count = 0;
        $html = DiagramShortCode::replace($html, $params, static function (string $diagram) use ($protect, &$count): string {
            return ++$count <= 50 ? $protect($diagram) : $protect('<p>Nombre maximal de diagrammes dépassé.</p>');
        });
        $html = $this->applyRoleConditions($html, $spaceId);
        $html = $this->applyPrintVisibility($html);
        $user = null;
        $loadedUser = false;
        $html = preg_replace_callback('~\[\[(USER_(?:name|email|id)|(?:VIDEO|AUDIO)\s*,\s*[^\[\]]+)\]\]~i',
            function (array $match) use ($params, $spaceId, &$user, &$loadedUser): string {
                if (str_starts_with(strtoupper($match[1]), 'USER_')) {
                    if (!$loadedUser) {
                        $user = $this->coreUserHelper->getUser();
                        $loadedUser = true;
                    }
                    if ($user === null || $user->id < 1) return '';
                    $value = match (strtolower(substr($match[1], 5))) {
                        'name' => trim(trim($user->first_name) . ' ' . trim($user->last_name)),
                        'email' => $user->email,
                        'id' => (string) $user->id,
                        default => '',
                    };
                    return HtmlTools::escape($value);
                }
                return $this->video($match[0], $params, $spaceId);
            }, $html);
        $html = $this->applyLinks($html);
        $html = $this->applyPrintButtons($html);
        $html = $this->applyNotes($html);
        $html = TabsShortCode::replace($html);

        return str_replace($literal, '[[', strtr($html, $protected));
    }

    /**
     * Contenu conditionnel par rôle TyCMS.
     *
     * Le nom ou l'identifiant est résolu dans le Space de l'appelant et ses
     * ancêtres. Le contenu est retiré avant les autres shortcodes : un bloc
     * masqué ne doit pas déclencher de diagramme, de note ou d'écriture.
     */
    private function applyRoleConditions(string $html, int $spaceId): string
    {
        for ($pass = 0; $pass < 10; $pass++) {
            $changed = false;
            $result = preg_replace_callback(
                '~\[\[IF_ROLE,([^\[\]]+)\]\](?<content>(?:(?!\[\[IF_ROLE).)*?)\[\[/IF_ROLE\]\]~is',
                function (array $match) use ($spaceId, &$changed): string {
                    $changed = true;
                    $role = trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $roleId = $this->resolveRoleId($role, $spaceId);

                    if ($roleId === null) {
                        return '';
                    }

                    return $this->coreAclHelper->hasGlobalRole($roleId, $spaceId) ? $match['content'] : '';
                },
                $html,
            );
            if ($result === null) {
                break;
            }
            $html = $result;
            if (!$changed) {
                break;
            }
        }

        return $html;
    }

    protected function resolveRoleId(string $role, int $spaceId): ?int
    {
        $role = trim($role);
        if ($role === '') {
            return null;
        }
        if (ctype_digit($role)) {
            return (int) $role;
        }

        $spaceIds = $this->coreSpaceHelper->getSpaceIdsWithParents($spaceId);
        if ($spaceIds === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($spaceIds), '%'));
        $row = $this->db->selectOneOrNull(
            'SELECT id FROM acl_roles WHERE name = % AND space_id IN (' . $placeholders
            . ') ORDER BY space_id DESC LIMIT 1',
            [$role, ...$spaceIds],
        );

        return $row === null ? null : (int) $row->id;
    }

    private function applyPrintVisibility(string $html): string
    {
        $html = preg_replace_callback(
            '~\[\[PRINT_ONLY\]\](?<content>.*?)\[\[/PRINT_ONLY\]\]~is',
            static fn(array $match): string => '<span class="print-only">' . $match['content'] . '</span>',
            $html,
        ) ?? $html;

        return preg_replace_callback(
            '~\[\[NO_PRINT_ONLY\]\](?<content>.*?)\[\[/NO_PRINT_ONLY\]\]~is',
            static fn(array $match): string => '<span class="d-print-none">' . $match['content'] . '</span>',
            $html,
        ) ?? $html;
    }

    private function applyLinks(string $html): string
    {
        return preg_replace_callback(
            '~\[\[LINK,([^,\]]+)(?:,(.*?))?\]\]~is',
            function (array $match): string {
                $url = trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $title = trim(html_entity_decode($match[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $external = preg_match('~^https?://~i', $url) === 1;

                if (!$external && preg_match('~^/(?!/)~', $url) !== 1) {
                    return HtmlTools::escape($title !== '' ? $title : $url);
                }
                if ($title === '') {
                    $title = $url;
                }

                $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
                $icon = 'fa-solid fa-paperclip';
                if (str_contains($host, 'youtube.com') || $host === 'youtu.be') {
                    $icon = 'fa-brands fa-youtube';
                } elseif (str_contains($host, 'facebook.com')) {
                    $icon = 'fa-brands fa-facebook';
                } elseif (str_contains($host, 'whatsapp.com')) {
                    $icon = 'fa-brands fa-whatsapp';
                }

                $target = $external ? ' target="_blank" rel="noopener noreferrer"' : '';
                return '<a class="tycms-link-card" href="' . HtmlTools::escape($url) . '"' . $target . '>'
                    . '<span class="tycms-link-card-icon" aria-hidden="true"><i class="' . $icon . '"></i></span>'
                    . '<span class="tycms-link-card-body">'
                    . '<span class="tycms-link-card-title">' . HtmlTools::escape($title) . '</span>'
                    . '<span class="tycms-link-card-url">' . HtmlTools::escape($url) . '</span>'
                    . '</span></a>';
            },
            $html,
        ) ?? $html;
    }

    private function applyPrintButtons(string $html): string
    {
        return preg_replace_callback(
            '~\[\[PRINT_BTN(?:,([^,\]]*))?(?:,(.*?))?\]\]~is',
            function (array $match): string {
                $class = trim(preg_replace('/[^a-zA-Z0-9 _-]/', '', $match[1] ?? '') ?? '');
                $label = trim(html_entity_decode($match[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($label === '') {
                    $label = 'Imprimer';
                }

                return '<button type="button" class="tycms-print-button btn btn-sm btn-outline-secondary d-print-none'
                    . ($class !== '' ? ' ' . $class : '') . '" data-tycms-print>'
                    . HtmlTools::escape($label) . '</button>';
            },
            $html,
        ) ?? $html;
    }

    private function applyNotes(string $html): string
    {
        $notes = [];
        $html = preg_replace_callback(
            '~\[\[NOTE,(.*?)\]\]~is',
            function (array $match) use (&$notes): string {
                $notes[] = $match[1];
                return '<sup class="tycms-note-ref">' . count($notes) . '</sup>';
            },
            $html,
        ) ?? $html;

        if ($notes === []) {
            return $html;
        }

        return $html . '<div class="tycms-notes"><hr><ol>'
            . implode('', array_map(static fn(string $note): string => '<li>' . $note . '</li>', $notes))
            . '</ol></div>';
    }

    private function protectLiterals(DOMNode $node, string $literal, bool $skip = false): void
    {
        if ($node instanceof DOMElement) {
            $skip = $skip || in_array(strtolower($node->tagName),
                ['script', 'style', 'pre', 'code', 'textarea', 'template', 'svg', 'math', 'iframe'], true);
            foreach ($node->attributes as $attribute) {
                // Certains anciens contenus portent un & nu dans un href. La
                // lecture DOM émet alors un avertissement libxml ; le navigateur
                // tolère cette URL, on garde donc la valeur sans bruit.
                @$attribute->value = str_replace('[[', $literal, @$attribute->value);
            }
        } elseif ($skip || $node->nodeType === XML_COMMENT_NODE) {
            $node->nodeValue = str_replace('[[', $literal, $node->nodeValue ?? '');
        }
        foreach ($node->childNodes as $child) $this->protectLiterals($child, $literal, $skip);
    }

    public function configuration(int $spaceId): object
    {
        if (!isset($this->configurations[$spaceId])) {
            $conf = $this->db->selectOrmOneOrNull(Config::class,
                'SELECT * FROM config WHERE extension = % AND space_id = %', ['plg_core', $spaceId]);
            $this->configurations[$spaceId] = $conf->params ?? (object) [];
        }
        return $this->configurations[$spaceId];
    }

    /** Le WF doit vérifier le droit d'édition du Space avant d'appeler cette méthode. */
    public function configurationForEditor(int $spaceId, array $params): array
    {
        $tokens = $this->bunnyTokens($params, $spaceId);
        unset($params['video_bunny_tokens_encrypted']);
        $params['video_bunny_tokens'] = json_encode((object) $tokens,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $params;
    }

    public function prepareConfiguration(int $spaceId, array $params): array
    {
        $input = trim((string) ($params['video_bunny_tokens'] ?? ''));
        // Un champ vide conserve la configuration ; une sauvegarde migre les
        // anciennes valeurs chiffrées vers le JSON simple demandé.
        $tokens = $input === '' ? $this->bunnyTokens((array) $this->configuration($spaceId), $spaceId)
            : self::parseBunnyTokens($input);
        $params['video_bunny_tokens'] = json_encode((object) $tokens, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        unset($params['video_bunny_tokens_encrypted']);
        unset($this->configurations[$spaceId]);
        return $params;
    }

    /** @return array<string,string> */
    private static function parseBunnyTokens(string $input): array
    {
        try { $tokens = json_decode($input, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Les clés Bunny doivent être un objet JSON.'); }
        if (!is_array($tokens) || !str_starts_with(trim($input), '{') || count($tokens) > 100) {
            throw new RuntimeException('Les clés Bunny doivent être un objet JSON de 100 bibliothèques maximum.');
        }
        foreach ($tokens as $id => $token) {
            if (!preg_match('/^[1-9][0-9]{0,14}$/D', (string) $id) || !is_string($token)
                || trim($token) === '' || strlen($token) > 1024) {
                throw new RuntimeException('Identifiant ou clé Bunny invalide.');
            }
        }
        return $tokens;
    }

    /** @return array<string,string> */
    private function bunnyTokens(array $params, int $spaceId): array
    {
        $plain = $params['video_bunny_tokens'] ?? null;
        if (is_string($plain) && $plain !== '') return self::parseBunnyTokens($plain);

        // Les anciens secrets restent lisibles jusqu'à la prochaine sauvegarde.
        $encrypted = $params['video_bunny_tokens_encrypted'] ?? '';
        return is_string($encrypted) && $encrypted !== ''
            ? self::parseBunnyTokens($this->coreCryptHelper->decrypt($encrypted, 'shortcodes:bunny:' . $spaceId)) : [];
    }

    private function video(string $shortcode, object $params, int $spaceId): string
    {
        if (!preg_match('~^\[\[(VIDEO|AUDIO)\s*,\s*(.*?)\s*\]\]$~isD', $shortcode, $match)) {
            return $shortcode;
        }

        $type = strtoupper($match[1]);
        $source = trim(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $height = (string) ($params->video_bunny_height ?? '500px');
        if (!preg_match('/^[1-9][0-9]{0,3}(?:px|vh|%)$/D', $height)) $height = '500px';

        if (str_starts_with($source, 'bunny:')) {
            if (!preg_match('~^bunny:([1-9][0-9]{0,14})/([a-z0-9-]{1,100})$~iD', $source, $bunny)) {
                return $shortcode;
            }

            return $this->videoIframe($this->bunnyUrl($bunny[1], $bunny[2], $spaceId), $height, 'Lecteur vidéo Bunny');
        }

        $youtube = $this->youtubeEmbedUrl($source);
        if ($youtube !== null) {
            return $this->videoIframe($youtube, $height, 'Lecteur vidéo');
        }

        if (preg_match('~^https?://~i', $source) !== 1) {
            return $shortcode;
        }

        if ($type === 'AUDIO') {
            return '<audio controls src="' . HtmlTools::escape($source) . '"></audio>';
        }

        if (preg_match('~\.(mp4|webm|ogv|mov)(?:[?#].*)?$~i', $source) === 1) {
            return '<video controls src="' . HtmlTools::escape($source) . '" style="width:100%;max-width:100%"></video>';
        }

        return '<a class="tycms-link-card" href="' . HtmlTools::escape($source)
            . '" target="_blank" rel="noopener noreferrer">'
            . '<span class="tycms-link-card-icon" aria-hidden="true"><i class="fa-solid fa-video"></i></span>'
            . '<span class="tycms-link-card-body"><span class="tycms-link-card-title">Vidéo</span>'
            . '<span class="tycms-link-card-url">' . HtmlTools::escape($source) . '</span></span></a>';
    }

    private function videoIframe(string $url, string $height, string $title): string
    {
        return '<iframe title="' . HtmlTools::escape($title) . '" src="' . HtmlTools::escape($url)
            . '" style="width:100%;height:' . $height . '" loading="lazy" allowfullscreen'
            . ' allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture; fullscreen"></iframe>';
    }

    private function youtubeEmbedUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $videoId = null;

        if ($host === 'youtu.be') {
            $videoId = trim($parts['path'] ?? '', '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if (isset($parts['query'])) {
                parse_str($parts['query'], $query);
                $videoId = isset($query['v']) && is_string($query['v']) ? $query['v'] : null;
            }

            if ($videoId === null && preg_match('~/(?:embed|shorts)/([A-Za-z0-9_-]{6,})~', $parts['path'] ?? '', $matches) === 1) {
                $videoId = $matches[1];
            }
        }

        if (!is_string($videoId) || preg_match('/^[A-Za-z0-9_-]{6,}$/', $videoId) !== 1) {
            return null;
        }

        return 'https://www.youtube.com/embed/' . rawurlencode($videoId) . '?rel=0';
    }
    /** Générer un lien lecteur sans transmettre la clé de bibliothèque au navigateur. */
    public function bunnyUrl(string $libraryId, string $videoId, int $spaceId): string
    {
        if (!preg_match('/^[1-9][0-9]{0,14}$/D', $libraryId) || !preg_match('/^[a-z0-9-]{1,100}$/iD', $videoId)) {
            throw new RuntimeException('Identifiants Bunny invalides.');
        }
        $params = $this->configuration($spaceId);
        $url = 'https://player.mediadelivery.net/embed/' . $libraryId . '/' . $videoId . '?autoplay=false&preload=false';
        $tokens = $this->bunnyTokens((array) $params, $spaceId);
        if (isset($tokens[$libraryId])) {
            $expires = time() + max(900, min(604800, (int) ($params->video_bunny_expire ?? 7200)));
            $url .= '&token=' . hash('sha256', $tokens[$libraryId] . $videoId . $expires) . '&expires=' . $expires;
        }
        return $url;
    }

}
