<?php
require_once __DIR__ . '/../resources/includes/i18n.php';

/** The Avalonia Port Challenge award, as a small linked badge for a dark hero. Pass extra classes such as an animation. */
function argo_award_badge(string $extraClasses = ''): string
{
    $classes = $extraClasses === '' ? '' : ' ' . htmlspecialchars($extraClasses);
    ob_start();
?>
    <a class="hero-award<?= $classes ?>"
       href="https://avaloniaui.net/blog/avalonia-port-challenge-winners"
       target="_blank" rel="noopener">
        <svg class="hero-award-laurel" viewBox="4.7 3 48.1 89.7" aria-hidden="true">
            <g id="hero-award-branch">
                <path class="hero-award-stem" d="M39.3 88.8A44.0 44.0 0 0 1 42.1 9.8"/>
                <path class="hero-award-leaves" d="M35.4 86.5C30.3 82.4 21.9 83.8 18.4 87.7C22.4 91.0 31.0 91.2 35.4 86.5ZM30.2 82.4C33.8 77.0 31.6 68.7 27.4 65.6C24.5 69.9 25.1 78.4 30.2 82.4ZM25.7 77.6C22.3 72.5 14.4 71.4 10.2 74.0C12.8 78.1 20.4 80.6 25.7 77.6ZM22.0 72.2C26.7 68.3 27.1 60.3 24.2 56.3C20.3 59.4 18.5 67.2 22.0 72.2ZM19.1 66.3C17.5 60.8 10.6 57.6 6.2 58.7C7.4 63.2 13.5 67.6 19.1 66.3ZM17.2 60.0C22.5 57.8 25.0 50.7 23.5 46.4C19.1 48.0 15.3 54.5 17.2 60.0ZM16.1 53.5C16.2 48.1 11.0 43.4 6.7 43.2C6.5 47.5 10.8 53.1 16.1 53.5ZM16.1 46.9C21.5 46.5 25.7 40.8 25.5 36.5C21.2 36.8 16.0 41.5 16.1 46.9ZM17.1 40.4C18.6 35.6 15.3 30.0 11.5 28.7C10.1 32.5 12.4 38.6 17.1 40.4ZM19.0 34.1C23.9 35.2 29.1 31.4 30.1 27.5C26.2 26.5 20.3 29.3 19.0 34.1ZM21.8 28.2C24.5 24.4 23.1 18.5 20.1 16.3C17.8 19.3 18.1 25.3 21.8 28.2ZM25.5 22.7C29.5 25.1 35.2 23.1 37.1 19.9C33.9 17.9 28.0 18.8 25.5 22.7ZM29.9 17.9C33.4 15.3 33.7 9.8 31.6 7.0C28.8 9.0 27.4 14.4 29.9 17.9ZM35.0 13.8C37.9 16.9 43.5 16.7 46.0 14.4C43.7 11.8 38.3 11.0 35.0 13.8ZM42.1 9.8C45.8 11.2 50.2 8.7 51.2 5.7C48.3 4.5 43.5 6.1 42.1 9.8Z"/>
            </g>
        </svg>
        <span class="hero-award-text">
            <span class="hero-award-title"><?= t('award.title') ?></span>
            <span class="hero-award-event">Avalonia Port Challenge 2026</span>
        </span>
        <svg class="hero-award-laurel hero-award-laurel-right" viewBox="4.7 3 48.1 89.7" aria-hidden="true">
            <use href="#hero-award-branch"/>
        </svg>
    </a>
<?php
    return ob_get_clean();
}
