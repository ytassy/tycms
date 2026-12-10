<?php

use YTassy\Tycms\Tools\HtmlTools;

/**
 * Barre latérale commune à la fiche cours et à la page leçon.
 *
 * Affiche le titre du cours, la progression, l'avertissement « leçons
 * modifiées » et l'arborescence des topics. Chaque case est un formulaire de
 * validation qui revient sur la page courante.
 *
 * @var array<string,mixed> $data
 * @var string $pageUrl
 */

$course = $data['course'];
$topics = $data['topics'] ?? [];
$progress = $data['progress'] ?? null;
$loggedIn = !empty($data['loggedIn']);
$total = is_array($progress) ? (int) $progress['total'] : 0;
$completed = is_array($progress) ? (int) $progress['completed'] : 0;
$percent = $total > 0 ? (int) round($completed * 100 / $total) : 0;

// État rendu par le serveur, lu une seule fois par les composants Vue de la page.
$statuses = [];
$lessonIds = [];
foreach ($topics as $topic) {
    foreach ($topic['lessons'] as $item) {
        $lessonIds[] = (int) $item['id'];
        if (!empty($item['validated'])) {
            $statuses[(string) $item['id']] = !empty($item['modified']) ? 2 : 1;
        }
    }
}

$stateJson = json_encode(
    ['loggedIn' => $loggedIn, 'statuses' => (object) $statuses],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
);

// Case de validation : racine Vue, avec une coche de repli sans JavaScript.
$checkNode = static function (array $item): string {
    $status = !empty($item['validated']) ? (!empty($item['modified']) ? 2 : 1) : null;
    $props = json_encode(['lessonId' => (int) $item['id']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $fallback = $status === 1
        ? '<i class="fa-solid fa-circle-check lms-check is-done" aria-hidden="true"></i>'
        : '<i class="fa-regular fa-circle-check lms-check" aria-hidden="true"></i>';
    if ($status === 2) {
        $fallback = '<i class="fa-solid fa-circle-check lms-check is-updated" aria-hidden="true"></i>';
    }

    return '<div data-page-vue="lms/lesson-check" data-page-props="' . HtmlTools::escape($props) . '">'
        . $fallback . '</div>';
};
?>

<aside class="lms-sidebar">
    <a class="lms-sidebar-course-title d-block" href="<?= HtmlTools::escape($course['url'] ?? '#') ?>">
        <?= HtmlTools::escape($course['title'] ?? '') ?>
    </a>

    <?php if ($lessonIds !== []): ?>
        <div data-page-vue="lms/course-progress" data-page-props="<?= HtmlTools::escape(json_encode(
            ['lessonIds' => $lessonIds],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        )) ?>">
            <div class="lms-progress" role="progressbar" aria-valuenow="<?= $percent ?>"
                 aria-valuemin="0" aria-valuemax="100">
                <div class="lms-progress-bar" style="width:<?= $percent ?>%"></div>
                <span class="lms-progress-label"><?= $percent ?>%</span>
            </div>
        </div>
    <?php endif; ?>

    <script type="application/json" id="lms-lesson-state"><?= $stateJson ?></script>

    <?php if (!empty($data['modifiedAny'])): ?>
        <p class="lms-notice-updated">Des leçons ont été modifiées depuis votre dernière venue.</p>
    <?php endif; ?>

    <div class="lms-topics">
        <?php foreach ($topics as $topic): ?>
            <?php
            // Le topic de la leçon courante reste ouvert, les autres restent repliés.
            $open = false;
            foreach ($topic['lessons'] as $item) {
                if ($item['current']) {
                    $open = true;
                }
            }
            ?>
            <details class="lms-topic"<?= $open ? ' open' : '' ?>>
                <summary><?= HtmlTools::escape($topic['title']) ?></summary>
                <?php foreach ($topic['lessons'] as $item): ?>
                    <div class="lms-lesson-row<?= $item['current'] ? ' is-current' : '' ?><?= $item['locked'] ? ' is-locked' : '' ?>">
                        <?php if ($item['locked']): ?>
                            <span><?= HtmlTools::escape($item['title']) ?></span>
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <?php elseif ($item['current']): ?>
                            <span aria-current="page"><?= HtmlTools::escape($item['title']) ?></span>
                        <?php else: ?>
                            <?php
                            // Le lien couvre toute la ligne ; la coche reste au-dessus de lui.
                            ?>
                            <a class="stretched-link" href="<?= HtmlTools::escape($item['url']) ?>"><?= HtmlTools::escape($item['title']) ?></a>
                        <?php endif; ?>

                        <?php if (!$item['locked']): ?>
                            <div class="lms-row-action"><?= $checkNode($item) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </div>
</aside>
