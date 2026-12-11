<?php
/** @var string $token */
/** @var bool $valid */
/** @var string $csrfToken */
use YTassy\Tycms\Tools\HtmlTools;
?>
<div class="card card-login shadow-sm border-0" style="max-width:600px">
    <div class="card-body p-4 p-sm-5">
        <h1 class="h4 fw-bold mb-3">Validation de l’adresse e-mail</h1>
        <?php if (!$valid): ?>
            <p role="alert">Ce lien de validation est invalide ou a expiré.</p>
            <p>Connectez-vous avec votre mot de passe : un nouveau lien sera envoyé si nécessaire.</p>
            <a href="/login-fb" class="btn btn-outline-secondary">Retour à la connexion</a>
        <?php else: ?>
            <p>Validez l’adresse e-mail de votre compte pour pouvoir vous connecter.</p>
            <form method="post" action="/verify-email/<?= HtmlTools::escape($token) ?>">
                <input type="hidden" name="csrf_token" value="<?= HtmlTools::escape($csrfToken) ?>">
                <button type="submit" class="btn btn-primary">Valider mon adresse</button>
            </form>
        <?php endif; ?>
    </div>
</div>
