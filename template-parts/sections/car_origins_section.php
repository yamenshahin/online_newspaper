<?php
/**
 * Flexible Content: car brands by country of origin, one flag tile per origin (its page lists the makes), the
 * number of brands and a button to the car directory. The last block of car_home_section as a section of its own,
 * for the front page and the departments; skipped on entity term archives (get_term_archive_skip_layouts()).
 * Header of the posts sections (render_shared_section_header(): icon, h2, brand count badge, subtitle).
 * The wrapper carries `car-directory`: the component CSS of the tiles and grids is scoped to it.
 */

if (!function_exists('car_origins_with_makes')) {
    return;
}

$section = $args['section'] ?? [];

if (!empty($section)) {
    $section_title = $section['section_title'] ?? '';
    $subtitle = $section['subtitle'] ?? '';
} else {
    $section_title = get_sub_field('section_title');
    $subtitle = get_sub_field('subtitle');
}

$section_title = trim((string) $section_title) ?: __('Car Directory', 'hello-elementor-child');
$subtitle = trim((string) $subtitle) ?: __('All car brands by country of origin', 'hello-elementor-child');

$origins = car_origins_with_makes();
if (!$origins) {
    return;
}
?>

<section
    class="car-directory car-origins w-full px-margin-mobile lg:px-margin py-space-lg border-b border-surface-container-highest/30 last:border-0">
    <?php
    render_shared_section_header([
        'title' => $section_title,
        'subtitle' => $subtitle,
        'badge' => n_makes(array_sum(array_column($origins, 1))),
        'department' => $args['department'] ?? null,
    ]);

    car_grid(array_map(static fn(array $origin): string => car_origin_tile($origin[0], $origin[1]), $origins));
    ?>

    <?php car_more_cars_button(); ?>
</section>
