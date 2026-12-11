<?php
/** @var array $mfaProps */
use YTassy\Tycms\Tools\HtmlTools;
$mfaJson = json_encode($mfaProps, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="card card-login shadow-sm border-0" style="max-width:640px">
    <div class="card-body p-4 p-sm-5">
        <h1 class="h4 fw-bold mb-3">Vérification en deux étapes</h1>
        <div data-page-vue="core/mfa-challenge" data-page-props="<?= HtmlTools::escape($mfaJson) ?>">
            <p role="status">Chargement de la vérification…</p>
            <noscript>Activez JavaScript pour poursuivre la connexion.</noscript>
        </div>
    </div>
</div>
