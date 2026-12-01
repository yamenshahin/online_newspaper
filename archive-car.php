<?php
/**
 * Car post type archive (/car-directory/): the filter page.
 */
get_header();
?>
<main class="site-main bg-white pb-24">
    <?php
    get_template_part(
        'template-parts/sections/cars_section',
        null,
        [
            'section' => [
                'section_title' => __('Car Directory', 'hello-elementor-child'),
                'subtitle' => __('Find your car by make, model, year, price and specifications', 'hello-elementor-child'),
                'posts_limit' => CAR_FILTER_PER_PAGE,
            ],
            'department' => function_exists('get_cars_department') ? get_cars_department() : null, // header icon
        ]
    );
    // under the filter: budget, body types, brands, origins (same layout as on the cars department)
    get_template_part('template-parts/sections/car_home_section', null, ['section' => ['section_title' => __('Car Directory', 'hello-elementor-child'), 'hide_header' => true]]);
    ?>
</main>
<?php
get_footer();
