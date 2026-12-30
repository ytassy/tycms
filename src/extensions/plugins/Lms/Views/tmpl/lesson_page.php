<?php

use YTassy\Tycms\Tools\HtmlTools;

/**
 * Page leçon : barre latérale, contenu (ou portail d'acceptation) et
 * navigation précédent / suivant avec la case de validation au centre.
 *
 * @var array<string,mixed> $data
 */

$course = $data['course'];
$lesson = $data['lesson'];
$acceptance = $data['acceptance'];
$previous = $data['previous'];
$next = $data['next'];
$state = $lesson['state'];
$blocked = $acceptance !== null;

$checkClass = $state['validated'] ? ($state['modified'] ? 'is-updated' : 'is-done') : '';
$checkIcon = $state['validated'] ? 'fa-circle-check' : 'fa-circle';
?>

<div class="lms-layout lms-lesson">
    <?php require __DIR__ . '/_lesson_sidebar.php'; ?>

    <div class="lms-main">
        <div class="d-flex justify-content-between align-items-start gap-3">
            <h1 class="lms-lesson-title h2"><?= HtmlTools::escape($lesson['title']) ?></h1>

            <div class="d-flex align-items-center gap-2">
                <?php if (!$blocked): ?>
                    <div data-page-vue="lms/lesson-check" data-page-props="<?= HtmlTools::escape(json_encode(
                        ['lessonId' => (int) $lesson['id'], 'inline' => true],
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                    )) ?>">
                        <i class="fa-solid <?= $checkIcon ?> lms-check <?= $checkClass ?> fa-lg" aria-hidden="true"></i>
                    </div>
                <?php endif; ?>

                <?php if ($data['canEdit']): ?>
                    <a class="small" href="/administrator#/lms/lessons/<?= (int) $lesson['id'] ?>" title="Modifier la leçon">
                        <i class="fa-solid fa-gear" aria-hidden="true"></i>
                        <span class="visually-hidden">Modifier la leçon</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($state['validated'] && $state['modified']): ?>
            <p class="lms-notice-updated">Cette leçon a été modifiée depuis votre validation.</p>
        <?php endif; ?>

        <div class="lms-lesson-toolbar d-flex flex-wrap align-items-center gap-2 mb-3">
            <?php if (!$state['loggedIn'] && !$blocked): ?>
                <span class="text-body-secondary small">Vos coches restent dans ce navigateur tant que vous n’êtes pas connecté.</span>
            <?php endif; ?>

            <?php if (!$blocked): ?>
                <div data-page-vue="lms/voice-button" data-page-props="<?= HtmlTools::escape(json_encode(
                    ['target' => '#lms-lesson-content'],
                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                )) ?>">
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Écouter</button>
                </div>
                <div data-page-vue="lms/print-button" data-page-props="{}">
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Imprimer</button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($lesson['videoUrl'] !== null && !$blocked): ?>
            <p><a href="<?= HtmlTools::escape($lesson['videoUrl']) ?>" rel="noopener noreferrer" target="_blank">Vidéo de la leçon</a></p>
        <?php endif; ?>

        <?php if ($blocked): ?>
            <section class="lms-lesson-acceptance card mb-4">
                <div class="card-body">
                    <div class="lms-acceptance-message"><?= $acceptance['messageHtml'] ?? '' ?></div>

                    <?php if (!$acceptance['loggedIn']): ?>
                        <p class="mb-0"><a href="/login-fb">Connectez-vous</a> pour accéder aux documents préalables et lire la leçon.</p>
                    <?php endif; ?>
                </div>
            </section>
        <?php else: ?>
            <div id="lms-lesson-content" class="lms-lesson-content"><?= $lesson['content'] ?></div>
        <?php endif; ?>

        <nav class="lms-lesson-nav" aria-label="Navigation des leçons">
            <?php if ($previous !== null): ?>
                <a class="btn btn-primary" href="<?= HtmlTools::escape($previous['url']) ?>">
                    <i class="fa-solid fa-caret-left me-1" aria-hidden="true"></i> Précédent
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-primary" disabled>
                    <i class="fa-solid fa-caret-left me-1" aria-hidden="true"></i> Précédent
                </button>
            <?php endif; ?>

            <div class="lms-lesson-nav-center">
                <span><?= HtmlTools::escape($lesson['title']) ?> :</span>
                <?php if (!$blocked): ?>
                    <div data-page-vue="lms/lesson-check" data-page-props="<?= HtmlTools::escape(json_encode(
                        ['lessonId' => (int) $lesson['id'], 'inline' => true],
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                    )) ?>">
                        <i class="fa-solid <?= $checkIcon ?> lms-check <?= $checkClass ?> fa-lg" aria-hidden="true"></i>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($next !== null): ?>
                <a class="btn btn-primary" href="<?= HtmlTools::escape($next['url']) ?>">
                    Suivant <i class="fa-solid fa-caret-right ms-1" aria-hidden="true"></i>
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-primary" disabled>
                    Suivant <i class="fa-solid fa-caret-right ms-1" aria-hidden="true"></i>
                </button>
            <?php endif; ?>
        </nav>
    </div>
</div>
