<?php

use YTassy\Tycms\Tools\HtmlTools;

/**
 * Fiche cours : barre latérale de progression et contenu de présentation.
 *
 * @var array<string,mixed> $data
 */

$course = $data['course'];
$price = (float) $course['price'];
$salePrice = $course['salePrice'];
$displayPrice = $salePrice !== null && $salePrice > 0 && $salePrice < $price ? $salePrice : $price;
$currency = (string) $course['currency'];

$formatPrice = static function (float $amount, string $code): string {
    $formatted = number_format($amount, 2, ',', ' ');

    return $code === 'EUR' ? $formatted . ' €' : $formatted . ' ' . $code;
};

// Une image média reste un chemin interne ; une valeur absolue n'est jamais rendue.
$image = is_string($course['image']) ? $course['image'] : '';
$image = str_starts_with($image, '/') && !str_starts_with($image, '//') ? $image : '';

$videoUrl = is_string($course['videoUrl']) ? $course['videoUrl'] : '';
$videoUrl = preg_match('/^https?:\/\//i', $videoUrl) === 1 ? $videoUrl : '';

$pageUrl = (string) ($data['pageUrl'] ?? '');
?>

<div class="lms-layout lms-course">
    <?php require __DIR__ . '/_lesson_sidebar.php'; ?>

    <div class="lms-main">
        <?php if ($image !== ''): ?>
            <div class="lms-course-banner">
                <img src="<?= HtmlTools::escape($image) ?>" class="img-fluid"
                     alt="<?= HtmlTools::escape($course['title']) ?>" loading="lazy">
            </div>
        <?php endif; ?>

        <h1 class="lms-course-title h2">
            <?= HtmlTools::escape($course['title']) ?>
            <?php if ($course['canEdit']): ?>
                <a class="ms-2 small" href="/administrator#/lms/courses" title="Modifier le cours">
                    <i class="fa-solid fa-gear" aria-hidden="true"></i>
                    <span class="visually-hidden">Modifier le cours</span>
                </a>
            <?php endif; ?>
        </h1>

        <?php if ($course['shortDescription'] !== ''): ?>
            <p class="lead"><?= HtmlTools::escape($course['shortDescription']) ?></p>
        <?php endif; ?>

        <p class="d-flex flex-wrap align-items-center gap-3">
            <?php if ($price > 0): ?>
                <span class="badge text-bg-primary">
                    <?php if ($displayPrice < $price): ?>
                        <s class="me-1"><?= HtmlTools::escape($formatPrice($price, $currency)) ?></s>
                    <?php endif; ?>
                    <?= HtmlTools::escape($formatPrice($displayPrice, $currency)) ?>
                </span>
            <?php else: ?>
                <span class="badge text-bg-success">Gratuit</span>
            <?php endif; ?>

            <?php if ($videoUrl !== ''): ?>
                <a href="<?= HtmlTools::escape($videoUrl) ?>" rel="noopener noreferrer" target="_blank">Vidéo de présentation</a>
            <?php endif; ?>

            <?php if (is_array($data['firstLesson'] ?? null)): ?>
                <a class="btn btn-sm btn-primary" href="<?= HtmlTools::escape($data['firstLesson']['url']) ?>">
                    Commencer : <?= HtmlTools::escape($data['firstLesson']['title']) ?>
                </a>
            <?php endif; ?>
        </p>

        <?php if ($course['locked']): ?>
            <div class="alert alert-info" role="status">
                <p class="mb-1">Ce cours est payant. Ses leçons gratuites restent accessibles ; les autres s’ouvrent après l’achat.</p>
                <?php if ($course['canEdit']): ?>
                    <p class="mb-0 small">En tant qu’administrateur, vous pouvez accorder l’accès en créant une commande payée dans l’écran Commandes.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($course['description'] !== ''): ?>
            <div class="lms-course-description"><?= $course['description'] ?></div>
        <?php elseif (($data['topics'] ?? []) === []): ?>
            <p class="text-body-secondary">Le programme de ce cours sera bientôt disponible.</p>
        <?php endif; ?>
    </div>
</div>
