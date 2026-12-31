<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;
use YTassy\Tycms\Routing\Annotation\NoTransaction;

/**
 * Routes publiques du consentement au suivi.
 *
 * Le cookie d'opt-out est HttpOnly, SameSite=Lax et limité au domaine courant.
 * Aucune donnée de visite n'est écrite sur ces routes : elles sont sous
 * /tracking, un préfixe ignoré par le collecteur.
 */
#[Controller(name: 'tracking_public_', isApi: false, path: 'tracking')]
final class TrackingPublicController extends BaseController
{
    private const OPT_OUT_COOKIE = 'ty_tracking_optout';

    private const RETENTION_SECONDS = 390 * 86400;

    #[ControllerMethod(name: 'optout', path: 'optout', methods: [RequestMethod::GET])]
    #[NoTransaction]
    public function optOut(): RedirectResponse
    {
        $this->setCookie(self::OPT_OUT_COOKIE, '1', time() + self::RETENTION_SECONDS);
        $this->deleteVisitorCookies();

        return new RedirectResponse($this->redirectTarget());
    }

    /**
     * Réactivation volontaire. Contrairement au refus, elle est protégée par
     * le CSRF : une image distante ne doit pas pouvoir retirer le cookie de
     * non-suivi d'un visiteur.
     */
    #[ControllerMethod(name: 'optin', path: 'optin', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'csrf_token', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'redirect', required: false, varType: VarType::STRING)]
    #[NoTransaction]
    public function optIn(string $csrf_token, ?string $redirect = null): RedirectResponse
    {
        if (!$this->session->verifyCsrfToken($csrf_token)) {
            throw new ExceptionResponse(new Response(
                ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
                'Requête refusée.',
                403,
            ));
        }

        // Retirer le refus suffit : la prochaine page vue recréera une session
        // si le suivi est actif pour ce Space.
        $this->setCookie(self::OPT_OUT_COOKIE, '', time() - 3600);

        return new RedirectResponse($this->redirectTarget($redirect));
    }

    /**
     * Destination interne uniquement : pas de schéma, d'hôte, de remontée de
     * dossier ni de caractère de contrôle. La classe RedirectResponse applique
     * la même règle une seconde fois.
     */
    private function redirectTarget(?string $submitted = null): string
    {
        $redirect = $submitted ?? $this->request?->query('redirect', '/');
        if (!is_string($redirect)) {
            return '/';
        }

        $redirect = trim($redirect);
        if ($redirect === '' || strlen($redirect) > 500
            || !str_starts_with($redirect, '/') || str_starts_with($redirect, '//')
            || str_contains($redirect, '\\') || str_contains($redirect, '..')
            || preg_match('/[\x00-\x20\x7f]/', $redirect) === 1) {
            return '/';
        }

        return $redirect;
    }

    private function deleteVisitorCookies(): void
    {
        foreach (array_keys((array) ($this->request->cookies ?? [])) as $name) {
            if (is_string($name) && preg_match('/^ty_vid_\d+$/D', $name) === 1) {
                $this->setCookie($name, '', time() - 3600);
            }
        }
    }

    private function setCookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => (bool) ($this->request->is_https ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
