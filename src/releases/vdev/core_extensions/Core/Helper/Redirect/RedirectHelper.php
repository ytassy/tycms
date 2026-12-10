<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Redirect;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Models\Redirect;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Response\Response;

/**
 * Résolution et persistance des redirections d’URL internes.
 *
 * Une source est comparée exactement au chemin demandé, query incluse. Le
 * système ne suit jamais une chaîne de redirections côté serveur : le
 * navigateur reçoit une seule réponse 301/302.
 */
final class RedirectHelper extends BaseHelper
{
    private const MAX_PATH_LENGTH = 1024;

    /**
     * Normaliser et contrôler un chemin source.
     *
     * La query reste telle quelle : l’ordre des paramètres fait partie de la
     * correspondance exacte produite par l’import ou l’administration.
     */
    public function normalizeSource(string $source): string
    {
        if ($source === '' || mb_strlen($source) > self::MAX_PATH_LENGTH
            || !str_starts_with($source, '/')
            || str_starts_with($source, '//')
            || str_contains($source, '#')
            || str_contains($source, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $source) === 1) {
            throw new \InvalidArgumentException('Chemin source de redirection invalide.');
        }

        return $source;
    }

    /** Contrôler une destination interne, sans hôte ni segment parent. */
    public function normalizeTarget(string $target): string
    {
        $path = parse_url($target, PHP_URL_PATH);
        $hasParentSegment = is_string($path)
            && array_intersect(explode('/', rawurldecode($path)), ['..', '.']) !== [];

        if ($target === '' || mb_strlen($target) > self::MAX_PATH_LENGTH
            || !RedirectResponse::isInternalUrl($target)
            || $hasParentSegment
            || preg_match('/[\x00-\x1f\x7f]/', rawurldecode($target)) === 1) {
            throw new \InvalidArgumentException('Destination de redirection invalide.');
        }

        return $target;
    }

    public function normalizeStatus(int $status): int
    {
        if (!in_array($status, [301, 302], true)) {
            throw new \InvalidArgumentException('Code de redirection invalide.');
        }

        return $status;
    }

    public function sourceHash(string $source): string
    {
        return hash('sha256', $source);
    }

    /**
     * Réponse de secours pour une route introuvable.
     *
     * Seules les requêtes HTML GET/HEAD sont concernées. Une erreur de lecture
     * de la table ne doit pas transformer une 404 en erreur 500.
     */
    public function responseForRequest(Request $request): ?Response
    {
        if (!in_array($request->method, [RequestMethod::GET, RequestMethod::HEAD], true)
            || !$request->isHtmlExpected()) {
            return null;
        }

        $space = $this->coreSpaceHelper->getCurrentSpace();
        if ($space === null) {
            return null;
        }

        try {
            $redirect = $this->findActive($space->id, $this->sourceFromRequest($request));
        } catch (\Throwable $exception) {
            // Une base pas encore migrée ou une lecture impossible reste une
            // 404 normale. Le détail n’est utile qu’en développement.
            if ($this->in_debug) {
                $this->logWarning(
                    'Lecture des redirections impossible.',
                    ['exception' => $exception::class, 'message' => $exception->getMessage()],
                    'REDIRECT_LOOKUP_FAILED',
                );
            }
            return null;
        }

        if ($redirect === null) {
            return null;
        }

        try {
            $response = $redirect->status_code === 302
                ? RedirectResponse::found($redirect->target_path)
                : RedirectResponse::movedPermanently($redirect->target_path);
        } catch (\InvalidArgumentException $exception) {
            // Une ligne modifiée hors de l'écran ne doit pas produire une 500.
            if ($this->in_debug) {
                $this->logWarning(
                    'Destination de redirection invalide en base.',
                    ['redirect_id' => $redirect->id],
                    'REDIRECT_INVALID_TARGET',
                );
            }
            return null;
        }

        $this->recordHit($redirect);

        return $response;
    }

    public function sourceFromRequest(Request $request): string
    {
        $uri = $request->uri;
        $fragment = strpos($uri, '#');
        if ($fragment !== false) {
            $uri = substr($uri, 0, $fragment);
        }

        // WebRequest fournit déjà la query dans l’URI. Les requêtes construites
        // en test peuvent la garder dans le tableau `query`.
        if (!str_contains($uri, '?') && $request->query !== []) {
            $query = http_build_query($request->query, '', '&', PHP_QUERY_RFC3986);
            if ($query !== '') {
                $uri .= '?' . $query;
            }
        }

        return $uri === '' ? '/' : $uri;
    }

    public function findActive(int $spaceId, string $source): ?Redirect
    {
        return $this->db->selectOrmOneOrNull(
            Redirect::class,
            'SELECT * FROM redirects WHERE space_id = % AND source_hash = % AND active = 1 LIMIT 1',
            [$spaceId, $this->sourceHash($source)],
        );
    }

    /** @return list<Redirect> */
    public function listForSpace(int $spaceId): array
    {
        return $this->db->selectOrm(
            Redirect::class,
            'SELECT * FROM redirects WHERE space_id = % ORDER BY source_path, id',
            [$spaceId],
        );
    }

    public function find(int $id, int $spaceId): ?Redirect
    {
        return $this->db->selectOrmOneOrNull(
            Redirect::class,
            'SELECT * FROM redirects WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );
    }

    public function existsSource(int $spaceId, string $source, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM redirects WHERE space_id = % AND source_hash = %';
        $values = [$spaceId, $this->sourceHash($source)];

        if ($excludeId !== null) {
            $sql .= ' AND id <> %';
            $values[] = $excludeId;
        }

        return $this->db->selectOneOrNull($sql . ' LIMIT 1', $values) !== null;
    }

    public function create(int $spaceId, string $source, string $target, int $statusCode, bool $active, int $userId): Redirect
    {
        $this->db->execute(
            'INSERT INTO redirects
                (space_id, source_path, source_hash, target_path, status_code, active, created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %)',
            [$spaceId, $source, $this->sourceHash($source), $target, $statusCode, $active ? 1 : 0, $userId, $userId],
        );

        $redirect = $this->find((int) $this->db->getLastInsertId(), $spaceId);
        if ($redirect === null) {
            throw new \RuntimeException('Redirection créée mais introuvable.');
        }

        return $redirect;
    }

    public function update(Redirect $redirect, string $source, string $target, int $statusCode, bool $active, int $userId): Redirect
    {
        $this->db->execute(
            'UPDATE redirects
                SET source_path = %, source_hash = %, target_path = %, status_code = %, active = %, modified_by = %
              WHERE id = % AND space_id = %',
            [
                $source, $this->sourceHash($source), $target, $statusCode, $active ? 1 : 0, $userId,
                $redirect->id, $redirect->space_id,
            ],
        );

        $updated = $this->find($redirect->id, $redirect->space_id);
        if ($updated === null) {
            throw new \RuntimeException('Redirection modifiée mais introuvable.');
        }

        return $updated;
    }

    public function delete(Redirect $redirect): void
    {
        $this->db->execute(
            'DELETE FROM redirects WHERE id = % AND space_id = %',
            [$redirect->id, $redirect->space_id],
        );
    }

    private function recordHit(Redirect $redirect): void
    {
        try {
            $this->db->execute(
                'UPDATE redirects SET hits = hits + 1, last_hit_at = now() WHERE id = %',
                [$redirect->id],
            );
        } catch (\Throwable $exception) {
            if ($this->in_debug) {
                $this->logWarning(
                    'Compteur de redirection non mis à jour.',
                    ['exception' => $exception::class],
                    'REDIRECT_HIT_FAILED',
                );
            }
        }
    }
}
