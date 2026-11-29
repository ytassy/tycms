<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\Captcha\PowCaptchaProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\CaptchaException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\ICaptchaProvider;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * Création d'un challenge de captcha de preuve de travail.
 *
 * La route est publique mais limitée : elle ne reçoit qu'un usage et un
 * contexte technique non sensible. La difficulté, l'expiration et la
 * persistance restent internes au fournisseur Core.
 */
#[Controller(name: 'core_api_captcha_', isApi: true, path: 'core/api/captcha')]
final class CaptchaController extends BaseController
{
    #[ControllerMethod(name: 'pow_challenge', path: 'pow/challenge', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'purpose', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'context', required: false, varType: VarType::STRING)]
    public function challenge(string $purpose, ?string $context = null): ApiResponse
    {
        try {
            $challenge = $this->captchaProvider()->createChallenge($purpose, $this->decodeContext($context));
        } catch (CaptchaException $exception) {
            return $this->refusal($exception);
        }

        return new ApiResponse($challenge->toArray());
    }

    /**
     * Décode un contexte JSON plat et borné.
     *
     * @return array<string, scalar|null>
     */
    private function decodeContext(?string $encoded): array
    {
        if ($encoded === null || trim($encoded) === '') {
            return [];
        }

        if (strlen($encoded) > 4_096) {
            throw new CaptchaException('invalid_context');
        }

        $decoded = json_decode($encoded, true);

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new CaptchaException('invalid_context');
        }

        if (count($decoded) > 20) {
            throw new CaptchaException('invalid_context');
        }

        $context = [];

        foreach ($decoded as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $key) !== 1) {
                throw new CaptchaException('invalid_context');
            }

            if ($value === null || is_bool($value) || is_int($value)) {
                $context[$key] = $value;
                continue;
            }

            if (is_float($value) && is_finite($value)) {
                $context[$key] = $value;
                continue;
            }

            if (!is_string($value) || mb_strlen($value) > 191) {
                throw new CaptchaException('invalid_context');
            }

            $context[$key] = $value;
        }

        return $context;
    }

    private function captchaProvider(): ICaptchaProvider
    {
        $provider = $this->app->getOrAddSharedExtensionsClass(PowCaptchaProvider::class);

        if (!$provider instanceof ICaptchaProvider) {
            throw new CaptchaException('captcha_unavailable');
        }

        return $provider;
    }

    /** Traduit un refus interne en réponse générique. */
    private function refusal(CaptchaException $exception): ApiResponse
    {
        $status = match ($exception->errorCode) {
            'throttled' => 429,
            'captcha_unavailable' => 503,
            'invalid_purpose' => 400,
            default => 400,
        };

        if ($exception->errorCode === 'captcha_unavailable') {
            $this->logWarning('Captcha indisponible.', [], 'FORM_CAPTCHA_UNAVAILABLE', 'form');
        }

        return new ApiResponse([
            'error' => true,
            'message' => $status === 429
                ? 'Trop de demandes. Réessayez dans quelques minutes.'
                : 'Le captcha est indisponible.',
        ], $status);
    }
}
