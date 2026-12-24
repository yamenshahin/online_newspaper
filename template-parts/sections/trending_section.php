<?php
/**
 * Flexible Content: Most talked about + most watched (inc/shared-sections.php)
 * Works on the Homepage (the whole site) and on Department pages (only that department's items).
 *
 * A coloured band across the page: a numbered list beside the most watched videos (get_most_viewed_ids()). On the
 * homepage the list is the entities and events most written about, each with its kind and its number of items
 * (get_most_covered_entities()); it replaced "most read", which job posts filled. On a department page it is that
 * department's most read articles, each with its label and its age: a reader who opens a department gets its
 * stories, not entities that lead out of it. Both lists look at the items published in the last `period_days`
 * days and are cached for a few minutes. The list's title is fixed, the row's `read_title` field is not read.
 * The band is the brand purple (--color-brand-purple, src/input.css) on the homepage and the default primary
 * colour (--color-primary-default) on every department: a fixed green, not the department's own colour, which
 * replaces --color-primary on its pages. The colour reaches the edges of the window although <main> is boxed: a
 * box-shadow carries it, clipped to the band's own height. Accent text (rank numbers, icons) is a light tint of
 * the page's primary colour, so of the department's colour on its pages.
 * Hidden while the page is filtered by a taxonomy.
 */

if (!function_exists('get_most_covered_entities') || has_active_section_filter()) {
    return;
}

$department = $args['department'] ?? null;
$section = $args['section'] ?? [];

if (!empty($section)) {
    $watched_title = $section['watched_title'] ?? '';
    $period_days = $section['period_days'] ?? 0;
} else {
    $watched_title = get_sub_field('watched_title');
    $period_days = get_sub_field('period_days');
}

$period_days = max(1, (int) ($period_days ?: 7)); // rows saved without a value get the default
$talked_title = __('Most talked about', 'hello-elementor-child');
$watched_title = trim((string) $watched_title) ?: __('Most watched', 'hello-elementor-child');

// On a department page both lists rank that department's items only; on the homepage, the whole site's.
$scope = $department instanceof WP_Term ? $department : null;

// First list: the department's most read articles on its page, the entities most written about on the homepage.
$most_read = $scope ? get_posts_in_order(get_most_viewed_ids(['post'], 8, $period_days, $scope)) : [];
$most_talked = $scope ? [] : get_most_covered_entities(8, $period_days);
// Videos come out less often than articles: a week alone would rarely fill the list.
$most_watched = get_posts_in_order(get_most_viewed_ids(['video', 'program', 'interview'], 3, max(30, $period_days), $scope));

$has_first_list = $most_read || $most_talked;
if (!$has_first_list && !$most_watched) {
    return;
}

// Band colour: the brand purple on the homepage, the default primary colour on every department.
$band_class = $department instanceof WP_Term ? '[--band-bg:var(--color-primary-default)]' : '[--band-bg:var(--color-brand-purple)]';

// Two columns of four, read downwards (1-4, then 5-8); a short list stays in one column.
$talked_list_classes = max(count($most_read), count($most_talked)) > 4
    ? 'grid grid-cols-1 gap-x-space-xl md:grid-flow-col md:grid-cols-2 md:grid-rows-4'
    : 'grid grid-cols-1';
?>

<section
    class="w-full px-margin-mobile lg:px-margin py-space-xl bg-[color:var(--band-bg)] text-inverse-on-surface shadow-[0_0_0_100vmax_var(--band-bg)] [clip-path:inset(0_-100vmax)] [--band-accent:color-mix(in_srgb,var(--color-primary)_45%,white)] <?php echo esc_attr($band_class); ?>">
    <div class="grid grid-cols-1 gap-space-xl lg:grid-cols-12">

        <?php if ($has_first_list): ?>
            <div class="<?php echo $most_watched ? 'lg:col-span-7' : 'lg:col-span-12'; ?>">
                <div class="mb-space-md flex items-center gap-space-sm">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/10 text-lg text-[color:var(--band-accent)]">
                        <i class="fas fa-arrow-trend-up" aria-hidden="true"></i>
                    </span>
                    <h2 class="font-headline-sm text-headline-sm text-white md:font-headline-lg md:text-headline-lg">
                        <?php echo esc_html($talked_title); ?>
                    </h2>
                </div>

                <ol class="<?php echo esc_attr($talked_list_classes); ?>">
                    <?php foreach ($most_read as $index => $story):
                        $label = get_story_label($story->ID);
                        ?>
                        <li class="group flex items-start gap-space-md border-b border-white/10 py-space-md">
                            <span class="w-10 shrink-0 text-center text-4xl font-bold leading-none text-[color:var(--band-accent)]" aria-hidden="true">
                                <?php echo esc_html(number_format_i18n($index + 1)); ?>
                            </span>
                            <div class="min-w-0 text-start">
                                <div class="mb-1 flex flex-wrap items-center gap-x-space-sm text-xs text-white/60">
                                    <?php if ($label !== ''): ?>
                                        <span class="font-bold"><?php echo esc_html($label); ?></span>
                                    <?php endif; ?>
                                    <time datetime="<?php echo esc_attr(get_the_date('c', $story)); ?>"><?php echo esc_html(get_story_time_ago($story->ID)); ?></time>
                                </div>
                                <h3 class="m-0 text-base font-bold leading-snug text-white md:text-lg">
                                    <a href="<?php echo esc_url(get_permalink($story)); ?>"
                                        class="line-clamp-2 transition-colors group-hover:text-[color:var(--band-accent)]"><?php echo esc_html(get_the_title($story)); ?></a>
                                </h3>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php foreach ($most_talked as $index => $entity):
                        $kind = get_taxonomy($entity['taxonomy']);
                        $items = n_items($entity['count']);
                        if ($entity['days'] === 7) { // a widened period (too few entities in a week) gets no period
                            /* translators: %s: a number of items, e.g. "6 items" */
                            $items = sprintf(__('%s this week', 'hello-elementor-child'), $items);
                        }
                        ?>
                        <li class="group flex items-start gap-space-md border-b border-white/10 py-space-md">
                            <span class="w-10 shrink-0 text-center text-4xl font-bold leading-none text-[color:var(--band-accent)]" aria-hidden="true">
                                <?php echo esc_html(number_format_i18n($index + 1)); ?>
                            </span>
                            <div class="min-w-0 text-start">
                                <div class="mb-1 flex flex-wrap items-center gap-x-space-sm text-xs text-white/60">
                                    <?php if ($kind): ?>
                                        <span class="font-bold"><?php echo esc_html($kind->labels->name); ?></span>
                                    <?php endif; ?>
                                    <span><?php echo esc_html($items); ?></span>
                                </div>
                                <h3 class="m-0 text-base font-bold leading-snug text-white md:text-lg">
                                    <a href="<?php echo esc_url($entity['link']); ?>"
                                        class="line-clamp-2 transition-colors group-hover:text-[color:var(--band-accent)]"><?php echo esc_html($entity['name']); ?></a>
                                </h3>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endif; ?>

        <?php if ($most_watched): ?>
            <div class="<?php echo $has_first_list ? 'lg:col-span-5' : 'lg:col-span-12'; ?>">
                <div class="mb-space-md flex items-center gap-space-sm">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/10 text-base text-[color:var(--band-accent)]">
                        <i class="fas fa-play" aria-hidden="true"></i>
                    </span>
                    <h2 class="font-headline-sm text-headline-sm text-white md:font-headline-lg md:text-headline-lg">
                        <?php echo esc_html($watched_title); ?>
                    </h2>
                </div>

                <div class="flex flex-col">
                    <?php foreach ($most_watched as $story):
                        $label = get_story_label($story->ID);
                        ?>
                        <article class="group flex items-center gap-space-md border-b border-white/10 py-space-md">
                            <a href="<?php echo esc_url(get_permalink($story)); ?>" tabindex="-1" aria-hidden="true"
                                class="relative block aspect-video w-32 shrink-0 overflow-hidden rounded-xl bg-white/10 sm:w-40">
                                <?php
                                if (has_post_thumbnail($story)) {
                                    echo get_the_post_thumbnail($story, 'medium', [
                                        'class' => 'absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105',
                                        'alt' => '',
                                        'loading' => 'lazy',
                                    ]);
                                }
                                ?>
                                <span class="absolute inset-0 flex items-center justify-center bg-black/15">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-sm text-primary shadow-sm">
                                        <i class="fas fa-play" aria-hidden="true"></i>
                                    </span>
                                </span>
                            </a>
                            <div class="min-w-0 text-start">
                                <?php if ($label !== ''): ?>
                                    <span class="mb-1 block text-xs font-bold text-white/60"><?php echo esc_html($label); ?></span>
                                <?php endif; ?>
                                <h3 class="m-0 text-base font-bold leading-snug text-white">
                                    <a href="<?php echo esc_url(get_permalink($story)); ?>"
                                        class="line-clamp-2 transition-colors group-hover:text-[color:var(--band-accent)]"><?php echo esc_html(get_the_title($story)); ?></a>
                                </h3>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>
</section>
