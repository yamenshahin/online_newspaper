<?php
/**
 * Car directory display helpers: the building blocks of every car screen (home section, origin,
 * make, model, model-year, trim, body-type and price-range pages).
 *
 * Builders (car_tile(), car_term_tile(), car_post_tile(), car_pill(), car_img(), ...) RETURN html,
 * renderers (car_section_header(), car_strip(), car_grid(), car_breadcrumbs(), car_price_table(), ...)
 * ECHO it. Everything is escaped here, so templates print a builder's output as is.
 *
 * Markup is the live theme's vocabulary (tokens, cards, pills). The `data-car-*` hooks drive
 * assets/js/car-directory.js; the `.car-*` classes are styled in src/input.css (@layer components,
 * scoped under the `.car-directory` class the templates put on their <main>).
 *
 * Data access lives in inc/cars/directory.php (paths, URLs, price ranges, body-type order).
 */

if (!defined('ABSPATH')) {
    exit;
}

// ---------------------------------------------------------------------------
// Screens, cache generation, images
// ---------------------------------------------------------------------------

/** True on every car directory screen: trim, model year, the directory archive, its taxonomies and price pages. */
function is_car_directory_screen(): bool
{
    return is_singular(['car', 'car_model_year'])
        || is_post_type_archive('car')
        || is_tax(array_keys(car_directory_taxonomies()))
        || (bool) get_query_var('car_price');
}

/** Cache generation of the car data: bump the `car_directory_data_version` option after an import. */
function car_directory_data_version(): string
{
    return sanitize_key((string) get_option('car_directory_data_version', '1')) ?: '1';
}

/** `wp cars visibility --mode=images` is on: cars without photos are drafts and terms without published cars are hidden. */
function car_visibility_images(): bool
{
    return get_option('car_visibility', 'all') === 'images';
}

/** The terms that have published cars, when car_visibility_images(); all of them otherwise. @param WP_Term[] $terms @return WP_Term[] */
function car_visible_terms(array $terms): array
{
    return car_visibility_images() ? array_values(array_filter($terms, static fn(WP_Term $t) => car_term_count($t) > 0)) : $terms;
}

/** Shared placeholder (16:9 car silhouette) for every missing car / term image. */
function car_placeholder_url(): string
{
    return get_stylesheet_directory_uri() . '/assets/images/car-placeholder.svg';
}

/** Featured image of a car / model-year post, or the placeholder. */
function car_image_url(int $post_id, string $size = 'large'): string
{
    $url = has_post_thumbnail($post_id) ? (string) get_the_post_thumbnail_url($post_id, $size) : '';
    return $url ?: car_placeholder_url();
}

/**
 * Photo of a car for a card: the featured image, else the first photo of its gallery (a car can have only a
 * gallery); '' when it has neither, so car_img() prints the placeholder.
 */
function car_card_image_url(int $post_id, string $size = 'medium_large'): string
{
    $url = has_post_thumbnail($post_id) ? (string) get_the_post_thumbnail_url($post_id, $size) : '';
    if ($url !== '') {
        return $url;
    }
    $gallery = array_values(array_filter(array_map('intval', (array) get_field('gallery', $post_id, false))));
    return $gallery ? (string) wp_get_attachment_image_url($gallery[0], $size) : '';
}

/** Logo of a make / origin / body-type term (ACF `logo` attachment), or the placeholder. */
function car_term_image_url(WP_Term $term, string $size = 'medium'): string
{
    $logo = (int) get_term_meta($term->term_id, 'logo', true);
    $url = $logo ? (string) wp_get_attachment_image_url($logo, $size) : '';
    return $url ?: car_placeholder_url();
}

/** <img>; an empty $url (or the placeholder URL) renders the tinted placeholder. */
function car_img(string $url, string $alt, string $class = '', string $loading = 'lazy'): string
{
    $placeholder = $url === '' || $url === car_placeholder_url();
    return sprintf(
        '<img src="%s" alt="%s" loading="%s" decoding="async" class="%s">',
        esc_url($placeholder ? car_placeholder_url() : $url),
        esc_attr($alt),
        esc_attr($loading),
        esc_attr(trim($class . ($placeholder ? ' car-img-placeholder' : '')))
    );
}

/** Utility classes that give editor HTML (descriptions, reviews) paragraph / list / heading rhythm. */
function car_rich_text_classes(): string
{
    return 'car-rich-text [&_p]:mb-4 [&_p:last-child]:mb-0 [&_ul]:mb-4 [&_ul]:list-disc [&_ul]:ps-6 [&_ol]:mb-4 [&_ol]:list-decimal [&_ol]:ps-6 [&_li]:mb-1'
        . ' [&_h2]:mt-6 [&_h2]:mb-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h4]:mt-4 [&_h4]:mb-2 [&_h4]:font-semibold'
        . ' [&_a]:text-primary [&_a]:underline [&_strong]:font-semibold [&_img]:rounded-xl [&_table]:w-full [&_td]:p-2 [&_th]:p-2';
}

// ---------------------------------------------------------------------------
// Hierarchy: origin > make > model > model year > trim
// ---------------------------------------------------------------------------

/** ['origin' => WP_Term|null, 'make' => WP_Term|null, 'model' => WP_Term|null] of a car or model-year post. */
function car_post_terms(int $post_id): array
{
    $out = ['origin' => null, 'make' => null, 'model' => null];
    $makes = wp_get_object_terms($post_id, 'car_make');
    foreach (is_wp_error($makes) ? [] : $makes as $t) {
        $out[$t->parent ? 'model' : 'make'] = $t;
    }
    if ($out['model'] && !$out['make']) {
        $parent = get_term($out['model']->parent, 'car_make');
        $out['make'] = $parent instanceof WP_Term ? $parent : null;
    }
    $origins = wp_get_object_terms($post_id, 'car_origin');
    $out['origin'] = (!is_wp_error($origins) && $origins) ? $origins[0] : ($out['make'] ? car_make_origin($out['make']) : null);
    return $out;
}

/** The origin of a make (`_car_origin` term meta holds the origin slug). */
function car_make_origin(WP_Term $make): ?WP_Term
{
    $slug = (string) get_term_meta($make->term_id, '_car_origin', true);
    $term = $slug ? get_term_by('slug', $slug, 'car_origin') : null;
    return $term instanceof WP_Term ? $term : null;
}

/** Makes of an origin, most cars first. @return WP_Term[] */
function car_origin_makes(WP_Term $origin): array
{
    $makes = get_terms([
        'taxonomy' => 'car_make',
        'parent' => 0,
        'hide_empty' => false,
        'meta_key' => '_car_origin',
        'meta_value' => $origin->slug,
    ]);
    return is_wp_error($makes) ? [] : car_visible_terms(car_sort_by_count($makes));
}

/**
 * Every origin that has makes, with its number of makes, most cars first (the staging home page's order:
 * سيارات يابانية first). @return array<int, array{0: WP_Term, 1: int}>
 */
function car_origins_with_makes(): array
{
    $origins = get_terms(['taxonomy' => 'car_origin', 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC']);
    $list = [];
    foreach (is_wp_error($origins) ? [] : $origins as $origin) {
        $makes = count(car_origin_makes($origin));
        if ($makes) {
            $list[] = [$origin, $makes];
        }
    }
    return $list;
}

/** Models of a make, most cars first. @return WP_Term[] */
function car_make_models(WP_Term $make): array
{
    $models = get_terms(['taxonomy' => 'car_make', 'parent' => $make->term_id, 'hide_empty' => false]);
    return is_wp_error($models) ? [] : car_visible_terms(car_sort_by_count($models));
}

/** Terms of one taxonomy by published-car count (desc), then name. @param WP_Term[] $terms @return WP_Term[] */
function car_sort_by_count(array $terms): array
{
    if (!$terms) {
        return [];
    }
    $counts = car_term_counts(reset($terms)->taxonomy); // get_terms() with hide_empty can leave gaps in the keys
    usort($terms, static fn(WP_Term $a, WP_Term $b) => (($counts[$b->term_id] ?? 0) <=> ($counts[$a->term_id] ?? 0)) ?: strcmp($a->name, $b->name));
    return $terms;
}

/** Model-year posts of a model, newest first (sub-families excluded: they hang under their year). @return WP_Post[] */
function car_model_years(WP_Term $model): array
{
    return get_posts([
        'post_type' => 'car_model_year',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'tax_query' => [['taxonomy' => 'car_make', 'terms' => $model->term_id]],
        'meta_query' => [['key' => '_car_page_type', 'value' => 'model_year']],
        'meta_key' => 'model_year',
        'orderby' => ['meta_value_num' => 'DESC', 'title' => 'ASC'],
    ]);
}

/** Cars that are their own model-year page (`_car_is_yearleaf`), newest first. @return WP_Post[] */
function car_yearleaf_cars(WP_Term $model): array
{
    return get_posts([
        'post_type' => 'car',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'tax_query' => [['taxonomy' => 'car_make', 'terms' => $model->term_id]],
        'meta_query' => [['key' => '_car_is_yearleaf', 'value' => '1']],
        'meta_key' => 'model_year',
        'orderby' => ['meta_value_num' => 'DESC', 'title' => 'ASC'],
    ]);
}

/** Sub-family pages of a model year (`_car_parent_year`). @return WP_Post[] */
function car_subfamilies(int $year_id): array
{
    return get_posts([
        'post_type' => 'car_model_year',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'meta_query' => [['key' => '_car_parent_year', 'value' => (string) $year_id]],
        'orderby' => 'title',
        'order' => 'ASC',
    ]);
}

/** Trims of a model year in source order (the `trims` relationship keeps the import order). @return WP_Post[] */
function car_year_trims(int $year_id): array
{
    $ids = array_values(array_filter(array_map('intval', (array) get_field('trims', $year_id, false))));
    if (!$ids) {
        return [];
    }
    return get_posts(['post_type' => 'car', 'post__in' => $ids, 'orderby' => 'post__in', 'posts_per_page' => -1, 'no_found_rows' => true]);
}

/** The model-year post a trim belongs to (`parent_model_year` relationship); 0 for year-leaf cars. */
function car_parent_year_id(int $car_id): int
{
    $raw = get_field('parent_model_year', $car_id, false);
    return (int) (is_array($raw) ? ($raw[0] ?? 0) : $raw);
}

/** Full name stored by the import on makes / models (`_car_full_name`), or the term name. */
function car_term_title(WP_Term $term): string
{
    return (string) get_term_meta($term->term_id, '_car_full_name', true) ?: $term->name;
}

/** Term link, '' on error. */
function car_term_url(WP_Term $term): string
{
    $url = get_term_link($term);
    return is_wp_error($url) ? '' : $url;
}

/** Title without the parent's name ("تويوتا كامري 2026" -> "2026"), $fallback when nothing is left. */
function car_short_title(WP_Post $post, array $strip, string $fallback = ''): string
{
    $short = trim(str_replace(array_filter($strip), '', get_the_title($post)));
    if ($short !== '') {
        return $short;
    }
    return $fallback !== '' ? $fallback : get_the_title($post);
}

/**
 * One car per model: its cheapest current trim (model year >= this year - 1), like the source's
 * price-range and body-type pages. $args: price_min, price_max (exclusive, 0 = open), tax_query.
 * Cached for an hour per data version.
 *
 * @return WP_Post[] cheapest first
 */
function car_cheapest_per_model(array $args): array
{
    return array_values(array_filter(array_map('get_post', car_cheapest_per_model_ids($args))));
}

/** IDs behind car_cheapest_per_model() (cheapest first); counts use these without loading the posts. */
function car_cheapest_per_model_ids(array $args): array
{
    $cache_key = 'car_cpm_' . md5(wp_json_encode($args) . wp_date('Y') . car_directory_data_version());
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }
    global $wpdb;
    // Two key -> value maps (meta_key is indexed) filtered in PHP: a meta_query with three postmeta
    // self-joins over ~5,000 cars costs seconds.
    $map = static function (string $key) use ($wpdb): array {
        $out = [];
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
             WHERE m.meta_key = %s AND m.meta_value <> '' AND p.post_type = 'car' AND p.post_status = 'publish'",
            $key
        ), ARRAY_N) as [$id, $v]) {
            if (is_numeric($v)) {
                $out[(int) $id] = $v + 0;
            }
        }
        return $out;
    };
    $min_year = (int) wp_date('Y') - 1;
    $years = array_filter($map('model_year'), static fn($y) => $y >= $min_year);
    // riyal prices only (some trims are priced in another currency), and no import glitches like "1"
    $prices = array_diff_key(array_filter($map('price'), static fn($p) => $p >= 1000), array_flip(car_foreign_price_ids()));
    $ids = array_keys($years);
    if (isset($args['price_min'])) {
        $lo = max(1, (int) $args['price_min']);
        $hi = (int) ($args['price_max'] ?? 0);
        $ids = array_values(array_filter($ids, static fn($id) => isset($prices[$id]) && $prices[$id] >= $lo && (!$hi || $prices[$id] < $hi)));
    }
    if (!empty($args['tax_query']) && $ids) {
        $ids = get_posts(['post_type' => 'car', 'post__in' => $ids, 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'tax_query' => $args['tax_query']]);
    }
    $model_of = [];
    foreach (array_chunk($ids, 1000) as $chunk) {
        foreach ($wpdb->get_results("SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr
            JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            WHERE tt.taxonomy = 'car_make' AND tt.parent <> 0 AND tr.object_id IN (" . implode(',', array_map('intval', $chunk)) . ')') as $r) {
            $model_of[(int) $r->object_id] = (int) $r->term_id;
        }
    }
    $best = [];
    foreach ($ids as $id) {
        $key = $model_of[$id] ?? "car{$id}";
        $price = $prices[$id] ?? PHP_INT_MAX;
        $year = $years[$id];
        // newest model year wins, then the lowest price
        if (!isset($best[$key]) || $year > $best[$key][1] || ($year === $best[$key][1] && $price < $best[$key][2])) {
            $best[$key] = [$id, $year, $price];
        }
    }
    usort($best, static fn($a, $b) => $a[2] <=> $b[2]);
    $ids = array_column($best, 0);
    set_transient($cache_key, $ids, HOUR_IN_SECONDS);
    return $ids;
}

// ---------------------------------------------------------------------------
// Counts (published cars only: term counts also include model-year posts)
// ---------------------------------------------------------------------------

/** Published cars per term of a taxonomy (term_id => count), cached for a day per data version. */
function car_term_counts(string $taxonomy): array
{
    static $memo = [];
    if (isset($memo[$taxonomy])) {
        return $memo[$taxonomy];
    }
    $key = 'car_term_counts_' . sanitize_key($taxonomy) . '_' . car_directory_data_version();
    $counts = get_transient($key);
    if (!is_array($counts)) {
        global $wpdb;
        $counts = [];
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_id, COUNT(DISTINCT tr.object_id) AS n FROM {$wpdb->term_relationships} tr
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
             JOIN {$wpdb->posts} p ON p.ID = tr.object_id
             WHERE tt.taxonomy = %s AND p.post_type = 'car' AND p.post_status = 'publish' GROUP BY tt.term_id",
            $taxonomy
        )) as $r) {
            $counts[(int) $r->term_id] = (int) $r->n;
        }
        set_transient($key, $counts, DAY_IN_SECONDS);
    }
    return $memo[$taxonomy] = $counts;
}

/** Published cars in a term (a make's count includes its models' cars: cars carry both terms). */
function car_term_count(WP_Term $term): int
{
    return car_term_counts($term->taxonomy)[$term->term_id] ?? 0;
}

/** Published cars in the whole directory. */
function car_total_count(): int
{
    return (int) wp_count_posts('car')->publish;
}

// ---------------------------------------------------------------------------
// Formatting: numbers, prices, Arabic number agreement
// ---------------------------------------------------------------------------

/** "1,234" / "2.8"; non-numeric values are returned as they are. */
function format_number($n): string
{
    if (!is_numeric($n)) {
        return (string) $n;
    }
    $n += 0;
    return is_float($n) && floor($n) != $n ? rtrim(rtrim(number_format($n, 2), '0'), '.') : number_format((float) $n);
}

/** "185,150 ر.س" ('' when there is no price; the riyal sign is missing from most fonts, so the abbreviation is used). */
function format_sar($n): string
{
    return is_numeric($n) && $n > 0 ? sar_text(format_number($n)) : '';
}

/** An amount (already formatted) followed by the riyal abbreviation. */
function sar_text(string $amount): string
{
    /* translators: %s: amount */
    return sprintf(__('%s SAR', 'hello-elementor-child'), $amount);
}

/** The site's own currency: budget pages, the price filter and every price range are in it. */
const CAR_BASE_CURRENCY = 'SAR';

/**
 * Every currency a car price can be in: code => label (the dropdown of the car edit form) and amount format.
 * The only place that names them: the dropdown, every printed price and the riyal-only lists read this table.
 * A new currency is one more line here (plus its Arabic in languages/ar.po).
 *
 * @return array<string, array{label: string, format: string}>
 */
function car_currencies(): array
{
    return [
        'SAR' => [
            'label' => __('Saudi riyal', 'hello-elementor-child'),
            /* translators: %s: amount */
            'format' => __('%s SAR', 'hello-elementor-child'),
        ],
        'USD' => [
            'label' => __('US dollar', 'hello-elementor-child'),
            /* translators: %s: amount */
            'format' => __('%s US dollars', 'hello-elementor-child'),
        ],
        'EUR' => [
            'label' => __('Euro', 'hello-elementor-child'),
            /* translators: %s: amount */
            'format' => __('%s euros', 'hello-elementor-child'),
        ],
        'GBP' => [
            'label' => __('Pound sterling', 'hello-elementor-child'),
            /* translators: %s: amount */
            'format' => __('%s pounds sterling', 'hello-elementor-child'),
        ],
        'AED' => [
            'label' => __('UAE dirham', 'hello-elementor-child'),
            /* translators: %s: amount */
            'format' => __('%s UAE dirhams', 'hello-elementor-child'),
        ],
    ];
}

/** A currency code from car_currencies(); anything else (empty, unknown) is the site's own currency. */
function car_currency_code($code): string
{
    $code = is_string($code) ? strtoupper(trim($code)) : '';
    return isset(car_currencies()[$code]) ? $code : CAR_BASE_CURRENCY;
}

/**
 * Currency of a car's amounts (`price_currency`). Its price, its own price table and the stored price lists
 * that name it all use it; costs worked out with Saudi tariffs (home charging) stay in riyals.
 */
function car_currency(int $post_id): string
{
    return car_currency_code(get_post_meta($post_id, 'price_currency', true));
}

/**
 * IDs of the cars priced in another currency than the site's own, cached per data version: left out wherever
 * prices are compared or listed in riyals (budget pages, price filter, weekly picks).
 */
function car_foreign_price_ids(): array
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }
    $key = 'car_foreign_price_ids_' . car_directory_data_version();
    $ids = get_transient($key);
    if (!is_array($ids)) {
        global $wpdb;
        $codes = array_diff(array_keys(car_currencies()), [CAR_BASE_CURRENCY]);
        $ids = $codes ? array_map('intval', $wpdb->get_col(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'price_currency' AND meta_value IN ('" . implode("','", array_map('esc_sql', $codes)) . "')"
        )) : [];
        set_transient($key, $ids, DAY_IN_SECONDS);
    }
    return $memo = $ids;
}

/** Old name of car_foreign_price_ids(): kept so files uploaded one at a time never call a missing function. */
function car_usd_ids(): array
{
    return car_foreign_price_ids();
}

/** An amount in a currency of car_currencies() ('' when there is no amount). */
function format_price($n, string $currency): string
{
    if (!is_numeric($n) || $n <= 0) {
        return '';
    }
    return sprintf(car_currencies()[car_currency_code($currency)]['format'], format_number($n));
}

/** A car's price in its own currency; '' when it has none. */
function car_price_text(int $post_id): string
{
    return format_price(get_field('price', $post_id), car_currency($post_id));
}

/*
 * Counts ("N سيارة"). Arabic number agreement comes from the ar plural forms (0, 1, 2, 3-10, 11-99, 100+).
 */
function n_cars(int $n): string
{
    /* translators: %s: number of cars */
    return sprintf(_n('%s car', '%s cars', $n, 'hello-elementor-child'), number_format_i18n($n));
}

function n_models(int $n): string
{
    /* translators: %s: number of models */
    return sprintf(_n('%s model', '%s models', $n, 'hello-elementor-child'), number_format_i18n($n));
}

function n_makes(int $n): string
{
    /* translators: %s: number of brands */
    return sprintf(_n('%s brand', '%s brands', $n, 'hello-elementor-child'), number_format_i18n($n));
}

function n_trims(int $n): string
{
    /* translators: %s: number of trims */
    return sprintf(_n('%s trim', '%s trims', $n, 'hello-elementor-child'), number_format_i18n($n));
}

function n_years(int $n): string
{
    /* translators: %s: number of model years */
    return sprintf(_n('%s model year', '%s model years', $n, 'hello-elementor-child'), number_format_i18n($n));
}

function n_images(int $n): string
{
    /* translators: %s: number of photos */
    return sprintf(_n('%s photo', '%s photos', $n, 'hello-elementor-child'), number_format_i18n($n));
}

// ---------------------------------------------------------------------------
// Breadcrumbs, title row, section wrapper + header
// ---------------------------------------------------------------------------

/** [label, url] crumbs for origin > make > model (only the terms given). */
function car_term_crumbs(?WP_Term $origin, ?WP_Term $make, ?WP_Term $model): array
{
    $crumbs = [];
    foreach ([$origin, $make, $model] as $t) {
        if ($t instanceof WP_Term) {
            $crumbs[] = [$t->name, car_term_url($t)];
        }
    }
    return $crumbs;
}

/** Crumbs of a car or model-year post down to the post itself (the last item has no url). */
function car_post_crumbs(int $post_id): array
{
    $t = car_post_terms($post_id);
    $crumbs = car_term_crumbs($t['origin'], $t['make'], $t['model']);
    if (get_post_type($post_id) === 'car') {
        $year_id = car_parent_year_id($post_id);
        if ($year_id) {
            $grand = (int) get_post_meta($year_id, '_car_parent_year', true); // sub-family: year > sub-family
            if ($grand) {
                $crumbs[] = [get_the_title($grand), get_permalink($grand)];
            }
            $crumbs[] = [get_the_title($year_id), get_permalink($year_id)];
        }
    } elseif ($grand = (int) get_post_meta($post_id, '_car_parent_year', true)) {
        $crumbs[] = [get_the_title($grand), get_permalink($grand)];
    }
    $crumbs[] = [get_the_title($post_id), ''];
    return $crumbs;
}

/** الرئيسية › دليل السيارات › ...; $items = [[label, url|''], ...], the last one is the current page. */
function car_breadcrumbs(array $items): void
{
    $crumbs = array_merge([[__('Home', 'hello-elementor-child'), home_url('/')], [__('Car Directory', 'hello-elementor-child'), car_directory_url()]], $items);
    $last = count($crumbs) - 1;
    echo '<nav class="car-crumbs mb-4 flex flex-wrap items-center gap-1 text-body-sm text-on-surface-variant" aria-label="' . esc_attr__('Breadcrumb', 'hello-elementor-child') . '">';
    foreach ($crumbs as $i => [$label, $url]) {
        if ($i) {
            echo '<i class="fas fa-angle-left text-xs" aria-hidden="true"></i>';
        }
        if ($i === $last) {
            echo '<span class="font-semibold text-on-surface" aria-current="page">' . esc_html($label) . '</span>';
        } elseif ($url && !is_wp_error($url)) {
            echo '<a class="transition-colors hover:text-primary" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        } else {
            echo '<span>' . esc_html($label) . '</span>';
        }
    }
    echo '</nav>';
}

/** Page title on the right, parent links as pills on the left (the source layout). $parents = [[label, url], ...]. */
function car_title_row(string $title, array $parents = [], string $eyebrow = ''): void
{
    echo '<div class="car-title-row mb-6 flex flex-col gap-space-sm border-b border-surface-container-high pb-4 md:flex-row md:items-start md:justify-between">';
    echo '<div class="flex flex-col gap-space-xs text-start">';
    if ($eyebrow !== '') {
        echo '<span class="font-label-caps text-label-caps uppercase tracking-widest text-primary">' . esc_html($eyebrow) . '</span>';
    }
    echo '<h1 class="font-headline-sm text-headline-sm text-on-background md:font-headline-lg md:text-headline-lg">' . esc_html($title) . '</h1></div>';
    $pills = [];
    foreach (array_reverse($parents) as [$label, $url]) {
        if ($url && !is_wp_error($url)) {
            $pills[] = car_pill($label, $url, 'soft');
        }
    }
    if ($pills) {
        echo '<div class="flex flex-wrap gap-2 md:justify-end md:pt-2">' . implode('', $pills) . '</div>';
    }
    echo '</div>';
}

/** <section class="w-full px-margin-mobile lg:px-margin py-space-xl ..."> - pair with car_section_close(). */
function car_section_open(string $class = '', string $id = ''): void
{
    echo '<section class="' . esc_attr(trim('car-section w-full px-margin-mobile lg:px-margin py-space-xl ' . $class)) . '"' . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . '>';
}

function car_section_close(): void
{
    echo '</section>';
}

/**
 * Live section header: eyebrow + h2 (+ count pill, + "more" link). $count is already formatted
 * (n_cars(12)); $tag lets a page use h3 for sub-sections.
 */
function car_section_header(string $title, string $eyebrow = '', string $count = '', string $more_url = '', string $more_label = '', string $tag = 'h2'): void
{
    $more_label = $more_label !== '' ? $more_label : __('More', 'hello-elementor-child');
    $tag = in_array($tag, ['h2', 'h3', 'h4', 'div'], true) ? $tag : 'h2';
    echo '<div class="car-section-header mb-space-lg flex flex-col justify-between gap-space-md md:flex-row md:items-end">';
    echo '<div class="flex flex-col gap-space-xs text-start">';
    if ($eyebrow !== '') {
        echo '<span class="font-label-caps text-label-caps uppercase tracking-widest text-primary">' . esc_html($eyebrow) . '</span>';
    }
    echo '<div class="flex flex-wrap items-center gap-space-sm">';
    echo "<{$tag} class=\"font-headline-sm text-headline-sm text-on-background md:font-headline-lg md:text-headline-lg\">" . esc_html($title) . "</{$tag}>";
    if ($count !== '') {
        echo '<span class="rounded-full bg-primary-container px-space-sm py-0.5 font-label-caps text-label-caps font-bold text-on-primary">' . esc_html($count) . '</span>';
    }
    echo '</div></div>';
    if ($more_url !== '') {
        // shrink-0 + nowrap: beside a long headline the link kept its own line instead of breaking in two
        echo '<a href="' . esc_url($more_url) . '" class="inline-flex shrink-0 items-center gap-1.5 self-start whitespace-nowrap text-base font-medium text-primary transition-opacity hover:opacity-70 md:self-auto md:text-lg">'
            . '<span>' . esc_html($more_label) . '</span><i class="fas fa-angle-left" aria-hidden="true"></i></a>';
    }
    echo '</div>';
}

/** "Show more cars" button closing a section outside the directory: opens the car directory. */
function car_more_cars_button(): void
{
    echo '<div class="mt-space-xl flex justify-center"><a href="' . esc_url(get_cars_archive_url()) . '"'
        . ' class="inline-flex items-center justify-center rounded-full bg-primary px-6 py-3 text-sm font-bold text-white shadow-sm transition-all hover:opacity-90">'
        . esc_html__('Show more cars', 'hello-elementor-child') . '</a></div>';
}

/** Dashed empty state. */
function car_empty_state(string $text): void
{
    echo '<p class="car-empty rounded-2xl border border-dashed border-surface-container-highest px-6 py-8 text-center text-on-surface-variant">' . esc_html($text) . '</p>';
}

// ---------------------------------------------------------------------------
// Grids
// ---------------------------------------------------------------------------

/**
 * Wrapping grid of small tiles, start-aligned like the rest of the site; every tile is visible, no slider. $wide = 150px tiles instead of 118px.
 */
function car_strip(array $tiles_html, bool $wide = false): void
{
    car_grid($tiles_html, $wide ? 'tiles-wide' : 'tiles');
}

/**
 * Tile grid. $variant: 'default' (210px columns), 'wide' (280px), 'logos' (130px), 'cols-6' / 'cols-9' (6 / 9 columns on desktop,
 * 3 on tablets, 2 on phones), 'tiles' / 'tiles-wide' (wrapping 118px / 150px tiles).
 * $empty is shown (dashed) when there are no tiles.
 */
function car_grid(array $tiles_html, string $variant = 'default', string $empty = ''): void
{
    if (!$tiles_html) {
        if ($empty !== '') {
            car_empty_state($empty);
        }
        return;
    }
    $classes = ['default' => 'car-grid', 'wide' => 'car-grid car-grid-wide', 'logos' => 'car-grid car-grid-logos', 'cols-6' => 'car-grid car-grid-6', 'cols-9' => 'car-grid car-grid-9', 'tiles' => 'car-grid-tiles', 'tiles-wide' => 'car-grid-tiles car-grid-tiles-wide'];
    echo '<div class="' . esc_attr($classes[$variant] ?? $classes['default']) . '">' . implode('', $tiles_html) . '</div>';
}

// ---------------------------------------------------------------------------
// Tiles (builders: return html)
// ---------------------------------------------------------------------------

/**
 * Card frame of a tile. Utilities beat @layer components in Tailwind v4, so the frame-less (car-tile-logo)
 * and current (is-current) variants are decided here rather than overridden in CSS.
 */
function car_tile_frame(string $class): string
{
    if (str_contains($class, 'car-tile-logo')) {
        return 'rounded-2xl border border-transparent p-3 transition-all hover:border-surface-container-high';
    }
    $border = str_contains($class, 'is-current') ? 'border-primary' : 'border-surface-container-high hover:border-primary';
    return "rounded-2xl border {$border} bg-surface-container-lowest p-3 shadow-sm transition-all hover:shadow-lg";
}

/**
 * Generic tile: image + title (+ subtitle, price, badge). $img_html comes from car_img();
 * $class adds a variant: car-tile-big (96px image), car-tile-logo (no frame), car-tile-body, is-current.
 */
function car_tile(string $url, string $img_html, string $title, string $sub = '', string $price = '', string $class = '', string $badge = ''): string
{
    return sprintf(
        '<a class="car-tile group relative flex flex-col items-center justify-center gap-1 text-center %s %s" href="%s">%s<span class="car-tile-img">%s</span><span class="car-tile-title font-semibold leading-snug text-on-background transition-colors group-hover:text-primary">%s</span>%s%s</a>',
        car_tile_frame($class),
        esc_attr($class),
        esc_url($url),
        $badge !== '' ? '<span class="car-tile-badge rounded-full bg-primary px-2 font-label-pill text-label-pill text-on-primary">' . esc_html($badge) . '</span>' : '',
        $img_html,
        esc_html($title),
        $sub !== '' ? '<span class="text-body-sm text-on-surface-variant">' . esc_html($sub) . '</span>' : '',
        $price !== '' ? '<span class="font-semibold text-primary">' . esc_html($price) . '</span>' : ''
    );
}

/** Make / model / origin tile with the term logo (placeholder until the logos are uploaded). */
function car_term_tile(WP_Term $term, string $class = '', string $label = ''): string
{
    return car_tile(car_term_url($term), car_img(car_term_image_url($term), $term->name, 'car-tile-pic'), $label !== '' ? $label : $term->name, '', '', $class);
}

/** Make tile of the brand grids: the frameless logo, the name and "N سيارة" under it. */
function car_make_tile(WP_Term $make): string
{
    $count = car_term_count($make);
    return car_tile(car_term_url($make), car_img(car_term_image_url($make), $make->name, 'car-tile-pic'), $make->name, $count > 0 ? n_cars($count) : '', '', 'car-tile-logo');
}

/** Country code of an origin (by origin slug), '' for origins without a country: names the flag and picture files. */
function car_origin_code(WP_Term $origin): string
{
    $codes = ['japanese-cars' => 'jp', 'chinese-cars' => 'cn', 'german-cars' => 'de', 'american-cars' => 'us', 'korean-cars' => 'kr', 'british-cars' => 'gb', 'french-cars' => 'fr', 'italian-cars' => 'it', 'european-cars' => 'eu'];
    return $codes[$origin->slug] ?? '';
}

/**
 * Country flag of an origin (assets/images/flags/, by origin slug; a globe for origins without one):
 * 48px high by default, 28px ($small) beside the origin headings of the all-brands page.
 */
function car_origin_flag(WP_Term $origin, bool $small = false): string
{
    $code = car_origin_code($origin);
    if ($code !== '') {
        return sprintf(
            '<img src="%s" alt="" width="72" height="48" loading="lazy" decoding="async" class="%s w-auto shrink-0 rounded-md object-cover shadow-sm ring-1 ring-black/10">',
            esc_url(get_stylesheet_directory_uri() . "/assets/images/flags/{$code}.svg"),
            $small ? 'h-7' : 'h-12'
        );
    }
    return '<span class="flex shrink-0 items-center justify-center rounded-md bg-surface-container text-primary ' . ($small ? 'h-7 w-[2.625rem] text-base' : 'h-12 w-[4.5rem] text-2xl') . '"><i class="fas fa-globe" aria-hidden="true"></i></span>';
}

/**
 * Picture of an origin: a car painted with the country's flag (assets/images/origins/, 560x315 on white;
 * other.webp, a globe car, for origins without a country). mix-blend-multiply melts its white into the tile.
 */
function car_origin_picture(WP_Term $origin): string
{
    return sprintf(
        '<img src="%s" alt="" width="560" height="315" loading="lazy" decoding="async" class="h-full w-full object-contain mix-blend-multiply transition-transform duration-300 group-hover:scale-105">',
        esc_url(get_stylesheet_directory_uri() . '/assets/images/origins/' . (car_origin_code($origin) ?: 'other') . '.webp')
    );
}

/** Origin tile: the flag-painted car, the origin name and "N علامة · N سيارة". Links to the origin page, which lists its makes. */
function car_origin_tile(WP_Term $origin, int $makes): string
{
    $sub = implode(' · ', array_filter([$makes ? n_makes($makes) : '', ($count = car_term_count($origin)) ? n_cars($count) : '']));
    return car_tile(car_term_url($origin), car_origin_picture($origin), $origin->name, $sub, '', 'car-tile-origin');
}

/** Body-type tile: the source icon (term logo) once attached, the placeholder silhouette until then. */
function car_body_tile(WP_Term $body, string $sub = '', string $class = ''): string
{
    return car_tile(car_term_url($body), car_img(car_term_image_url($body), $body->name, 'car-tile-pic'), $body->name, $sub, '', trim('car-tile-big car-tile-body ' . $class));
}

/** Model-year / trim tile with the post's featured image; $label overrides the title (e.g. "2026"). */
function car_post_tile(WP_Post $post, string $label = '', string $badge = ''): string
{
    return car_tile(get_permalink($post), car_img(car_image_url($post->ID, 'medium'), get_the_title($post), 'car-tile-pic'), $label !== '' ? $label : get_the_title($post), '', '', '', $badge);
}

/** Listing card (price-range / body-type pages, rivals): "Make Model", "Trim Year", price. */
function car_listing_tile(WP_Post $car): string
{
    $t = car_post_terms($car->ID);
    $name = $t['model'] ? trim(($t['make']->name ?? '') . ' ' . $t['model']->name) : get_the_title($car);
    $trim = (string) get_field('trim_name', $car->ID);
    $year = (string) get_field('model_year', $car->ID);
    $sub = trim($year !== '' && str_contains($trim, $year) ? $trim : "{$trim} {$year}"); // year-leaf cars: the trim name is the year
    return car_tile(get_permalink($car), car_img(car_image_url($car->ID, 'medium'), $name, 'car-tile-pic'), $name, $sub, car_price_text($car->ID) ?: __('No price', 'hello-elementor-child'), 'car-tile-big');
}

/**
 * One budget card per price range (car_price_ranges()): the range in thousands as the big figure, the unit,
 * a price-level bar (position among the ranges) and the number of models listed in it (same models as the
 * range page). Empty ranges are faded; $current gets the is-current frame.
 */
function car_price_range_tiles(string $current = ''): array
{
    $ranges = car_price_ranges();
    $steps = count($ranges);
    $tiles = [];
    $i = 0;
    foreach ($ranges as $slug => [$label, $min, $max]) {
        $i++;
        $k = static fn(int $amount): string => number_format_i18n($amount / 1000);
        if ($min && $max) {
            $prefix = '';
            $figure = $k($min) . '–' . $k($max); // en dash: keeps "from" on the reading side in RTL
        } else {
            $prefix = $max ? __('Under', 'hello-elementor-child') : __('Over', 'hello-elementor-child');
            $figure = $k($max ?: $min);
        }
        $models = count(car_cheapest_per_model_ids(['price_min' => $min, 'price_max' => $max]));
        $bar = '';
        for ($s = 1; $s <= $steps; $s++) {
            $bar .= '<span class="h-1 flex-1 rounded-full ' . ($s <= $i ? 'bg-primary' : 'bg-surface-container-high') . '"></span>';
        }
        $class = trim(($slug === $current ? 'is-current' : '') . ($models ? '' : ' opacity-60'));
        $tiles[] = sprintf(
            '<a class="car-tile car-budget-tile group flex flex-col items-center justify-center gap-1 text-center %s %s" href="%s" aria-label="%s">'
            . '<span class="min-h-5 text-body-sm text-on-surface-variant">%s</span>'
            . '<span class="font-headline-sm text-headline-sm font-bold leading-none text-on-background transition-colors group-hover:text-primary">%s</span>'
            . '<span class="text-body-sm text-on-surface-variant">%s</span>'
            . '<span class="mt-2 flex w-full max-w-24 gap-0.5" aria-hidden="true">%s</span>'
            . '<span class="mt-1 text-body-sm font-semibold %s">%s</span></a>',
            car_tile_frame($class),
            esc_attr($class),
            esc_url(car_price_range_url($slug)),
            esc_attr(sar_text($label)),
            esc_html($prefix),
            esc_html($figure),
            esc_html__('thousand SAR', 'hello-elementor-child'),
            $bar,
            $models ? 'text-primary' : 'text-on-surface-variant',
            esc_html($models ? n_models($models) : __('Coming soon', 'hello-elementor-child'))
        );
    }
    return $tiles;
}

/** One tile per body type in the source order; $with_counts adds "N سيارة" under the name. */
function car_body_type_tiles(bool $with_counts = false, string $current = ''): array
{
    $tiles = [];
    foreach (car_body_types_ordered() as $b) {
        $tiles[] = car_body_tile($b, $with_counts ? n_cars(car_term_count($b)) : '', $b->slug === $current ? 'is-current' : '');
    }
    return $tiles;
}

/** Model page: one tile per model year, then the year-leaf cars, labelled with what is left of the title ("2026", "GTI 2023"). */
function car_model_year_tiles(WP_Term $model): array
{
    $strip = array_unique([car_term_title($model), $model->name]);
    $tiles = [];
    foreach (car_model_years($model) as $y) {
        $tiles[] = car_post_tile($y, car_short_title($y, $strip, (string) get_field('model_year', $y->ID)));
    }
    foreach (car_yearleaf_cars($model) as $car) {
        $tiles[] = car_post_tile($car, car_short_title($car, $strip, (string) get_field('model_year', $car->ID)));
    }
    return $tiles;
}

/** Model-year page: sub-family tiles (badge "فئة فرعية") then the trims, labelled by trim name. */
function car_year_tiles(int $year_id): array
{
    $title = get_the_title($year_id);
    $tiles = [];
    foreach (car_subfamilies($year_id) as $s) {
        $tiles[] = car_post_tile($s, car_short_title($s, [$title]), __('Sub-family', 'hello-elementor-child'));
    }
    foreach (car_year_trims($year_id) as $car) {
        $tiles[] = car_post_tile($car, (string) get_field('trim_name', $car->ID) ?: get_the_title($car));
    }
    return $tiles;
}

// ---------------------------------------------------------------------------
// Pills and chips
// ---------------------------------------------------------------------------

/** Pill (link when $url is given). $variant: primary | soft | outline | dark; $prefix is a muted label ("السنة"). */
function car_pill(string $label, string $url = '', string $variant = 'soft', string $prefix = ''): string
{
    $variants = [
        'primary' => 'bg-primary text-on-primary',
        'soft' => 'bg-surface-container text-on-surface transition-colors hover:bg-primary hover:text-on-primary',
        'outline' => 'border border-surface-container-highest bg-surface-container-lowest text-on-surface transition-colors hover:border-primary hover:text-primary',
        'dark' => 'bg-inverse-surface text-inverse-on-surface',
    ];
    $class = 'car-pill inline-flex items-center gap-1 whitespace-nowrap rounded-full px-3 py-1 text-sm font-semibold ' . ($variants[$variant] ?? $variants['soft']);
    $inner = ($prefix !== '' ? '<span class="font-normal opacity-70">' . esc_html($prefix) . '</span> ' : '') . esc_html($label);
    return $url !== ''
        ? '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . $inner . '</a>'
        : '<span class="' . esc_attr($class) . '">' . $inner . '</span>';
}

/** Where a chip goes: origins, makes, models and body types have their own pages; the other facets open the filter. */
function car_chip_url(WP_Term $t): string
{
    if (in_array($t->taxonomy, ['car_origin', 'car_make', 'body_type'], true)) {
        return car_term_url($t);
    }
    foreach (get_car_filter_taxonomies() as $param => $facet) {
        if ($facet['taxonomy'] === $t->taxonomy && $param !== 'f_model') {
            return add_query_arg($param . ($facet['multi'] ? '[]' : ''), $t->slug, get_cars_archive_url());
        }
    }
    return car_term_url($t);
}

/** Taxonomy chips of a post: one pill per term, prefixed with the taxonomy's singular label. */
function car_chips(int $post_id, array $taxonomies, bool $with_labels = true): void
{
    $pills = [];
    foreach ($taxonomies as $tax) {
        $obj = get_taxonomy($tax);
        $terms = wp_get_object_terms($post_id, $tax);
        foreach (is_wp_error($terms) ? [] : $terms as $t) {
            $pills[] = car_pill($t->name, car_chip_url($t), 'soft', $with_labels && $obj ? (string) $obj->labels->singular_name : '');
        }
    }
    if ($pills) {
        echo '<div class="car-chips flex flex-wrap gap-2">' . implode('', $pills) . '</div>';
    }
}

// ---------------------------------------------------------------------------
// Description (read more), highlights, price box, gallery
// ---------------------------------------------------------------------------

/** Editor HTML clamped to two lines with a "read more" toggle when longer than $limit characters. */
function car_description(string $html, int $limit = 160): void
{
    $text = trim(wp_strip_all_tags($html));
    if ($text === '') {
        return;
    }
    static $n = 0;
    $id = 'car-desc-' . ++$n;
    $long = mb_strlen($text) > $limit;
    echo '<div class="car-desc mb-6 text-body-base text-on-surface ' . esc_attr(car_rich_text_classes()) . ($long ? ' car-clamp' : '') . '" id="' . esc_attr($id) . '"' . ($long ? ' data-car-clamp' : '') . '>'
        . wpautop(wp_kses_post($html)) . '</div>';
    if ($long) {
        echo '<button type="button" class="car-more -mt-4 mb-6 text-sm font-semibold text-primary transition-opacity hover:opacity-70" data-car-more aria-expanded="false" aria-controls="' . esc_attr($id) . '" data-label-open="' . esc_attr__('Hide', 'hello-elementor-child') . '" data-label-closed="' . esc_attr__('...Read more', 'hello-elementor-child') . '">' . esc_html__('...Read more', 'hello-elementor-child') . '</button>';
    }
}

/** أبرز المواصفات: the `highlights` repeater as a grid of label / value cards. */
function car_highlights(int $post_id): void
{
    $rows = array_filter((array) get_field('highlights', $post_id), static fn($h) => is_array($h) && trim((string) ($h['value'] ?? '')) !== '');
    if (!$rows) {
        return;
    }
    echo '<div class="car-highlights mb-8">';
    foreach ($rows as $h) {
        echo '<div class="rounded-xl border border-surface-container-high bg-surface-container-lowest px-4 py-3">'
            . '<div class="text-body-sm text-on-surface-variant">' . esc_html((string) ($h['label'] ?? '')) . '</div>'
            . '<div class="font-semibold text-on-background">' . esc_html((string) $h['value']) . '</div></div>';
    }
    echo '</div>';
}

/** Price box of a trim: label (يبدأ من), amount, VAT line, warranty. */
function car_price_box(int $post_id): void
{
    $price = get_field('price', $post_id);
    $has = is_numeric($price) && $price > 0;
    echo '<div class="car-price-box flex flex-col gap-1 rounded-2xl border border-surface-container-high bg-surface-container-lowest p-6 shadow-sm">';
    echo '<span class="font-label-caps text-label-caps uppercase tracking-widest text-primary">' . esc_html($has && get_field('price_is_starting_from', $post_id) ? __('Price starts from', 'hello-elementor-child') : __('Price', 'hello-elementor-child')) . '</span>';
    if ($has) {
        echo '<span class="font-headline-sm text-headline-sm text-primary md:font-headline-lg md:text-headline-lg">' . esc_html(car_price_text($post_id)) . '</span>';
        echo '<span class="text-body-sm text-on-surface-variant">' . esc_html(get_field('vat_included', $post_id) ? __('VAT included', 'hello-elementor-child') : __('Excluding VAT', 'hello-elementor-child')) . '</span>';
    } else {
        echo '<span class="font-title-editorial text-title-editorial text-on-surface-variant">' . esc_html__('No published price', 'hello-elementor-child') . '</span>';
    }
    $warranty = trim((string) get_field('warranty', $post_id));
    if ($warranty !== '') {
        echo '<div class="mt-2 text-body-base text-on-surface"><span class="font-semibold">' . esc_html__('Warranty:', 'hello-elementor-child') . '</span> ' . esc_html($warranty) . '</div>';
    }
    echo '</div>';
}

/**
 * Gallery images of a post: the featured image first, then the `gallery` field.
 * @return array<int, array{thumb: string, large: string, full: string}> (empty when there are no images)
 */
function car_gallery_images(int $post_id): array
{
    $ids = array_values(array_filter(array_map('intval', (array) get_field('gallery', $post_id, false))));
    $featured = (int) get_post_thumbnail_id($post_id);
    if ($featured && !in_array($featured, $ids, true)) {
        array_unshift($ids, $featured);
    }
    $out = [];
    foreach ($ids as $id) {
        $thumb = (string) wp_get_attachment_image_url($id, 'thumbnail');
        $large = (string) wp_get_attachment_image_url($id, 'large');
        $full = (string) wp_get_attachment_url($id);
        if ($large === '' && $full === '') {
            continue;
        }
        $out[] = ['thumb' => $thumb ?: $large ?: $full, 'large' => $large ?: $full, 'full' => $full ?: $large];
    }
    return $out;
}

/** Trim hero gallery: main image (placeholder when empty), counter, expand button, thumbnails; opened full screen by the JS. */
function car_gallery(int $post_id, string $title = ''): void
{
    $title = $title !== '' ? $title : get_the_title($post_id);
    $pics = car_gallery_images($post_id);
    $main = $pics[0]['large'] ?? car_placeholder_url();
    echo '<div class="car-gallery" data-car-gallery>';
    echo '<div class="car-gallery-main relative aspect-video overflow-hidden rounded-2xl bg-surface-container' . ($pics ? ' car-gallery-zoom' : '') . '"' . ($pics ? ' data-car-open title="' . esc_attr__('View full size', 'hello-elementor-child') . '"' : '') . '>';
    printf(
        '<img class="h-full w-full object-contain%s" src="%s" alt="%s" loading="eager" decoding="async" data-car-main%s>',
        $pics ? '' : ' car-img-placeholder',
        esc_url($main),
        esc_attr($title),
        $pics ? ' data-orig="' . esc_url($pics[0]['full']) . '"' : ''
    );
    if ($pics) {
        echo '<span class="car-gallery-count car-ltr" data-car-count>1 / ' . count($pics) . '</span>';
        echo '<button type="button" class="car-gallery-expand" data-car-open aria-label="' . esc_attr__('View full size', 'hello-elementor-child') . '"><i class="fas fa-expand" aria-hidden="true"></i></button>';
    }
    echo '</div>';
    if (count($pics) > 1) {
        echo '<div class="car-thumbs" data-car-thumbs>';
        foreach ($pics as $i => $p) {
            printf(
                '<button type="button" class="car-thumb%s" data-full="%s" data-orig="%s" data-index="%d" aria-label="%s"><img class="car-thumb-pic" src="%s" alt="%s" loading="lazy" decoding="async"></button>',
                $i === 0 ? ' is-active' : '',
                esc_url($p['large']),
                esc_url($p['full']),
                $i,
                /* translators: 1: photo number, 2: number of photos */
                esc_attr(sprintf(__('Photo %1$d of %2$d', 'hello-elementor-child'), $i + 1, count($pics))),
                esc_url($p['thumb']),
                esc_attr($title . ' - ' . ($i + 1))
            );
        }
        /* translators: %s: number of photos ("12 photos") */
        $hint = sprintf(__('%s in the gallery - click a photo to view it full size', 'hello-elementor-child'), n_images(count($pics)));
        echo '</div><p class="mt-2 text-body-sm text-on-surface-variant">' . esc_html($hint) . '</p>';
    }
    echo '</div>';
}

// ---------------------------------------------------------------------------
// Price tables (sortable)
// ---------------------------------------------------------------------------

/** A price-table cell of a car: [number for sorting, text in its own currency] - see car_price_table(). */
function car_price_cell(int $post_id): array
{
    $price = get_field('price', $post_id);
    return [is_numeric($price) ? $price + 0 : null, car_price_text($post_id)];
}

/**
 * Sortable price table under a section header. $header[0] is the name column, the rest are price
 * cells: a number (printed as SAR) or a [number, text] pair from car_price_cell() (printed as given).
 *
 * @param string[] $header
 * @param array<int, array{0: string, 1: string, 2?: mixed}> $rows name, url ('' = plain text), then price cells
 */
function car_price_table(string $title, array $header, array $rows, string $eyebrow = ''): void
{
    if (!$rows) {
        return;
    }
    $eyebrow = $eyebrow !== '' ? $eyebrow : __('Price list', 'hello-elementor-child');
    car_section_header($title, $eyebrow);
    echo '<div class="car-table-scroll overflow-hidden rounded-xl border border-surface-container-high bg-surface-container-lowest shadow-xs">';
    echo '<table class="car-price-table w-full text-start" data-car-sortable><thead><tr class="border-b border-surface-container-high bg-surface-container-low">';
    foreach ($header as $i => $h) {
        echo $i
            ? '<th class="car-sort cursor-pointer select-none whitespace-nowrap px-4 py-3 text-center font-semibold text-on-surface-variant" scope="col" data-sort="num" role="button" tabindex="0" aria-sort="none">' . esc_html($h) . ' <i class="fas fa-sort text-xs" aria-hidden="true"></i></th>'
            : '<th class="px-4 py-3 text-start font-semibold text-on-surface-variant" scope="col">' . esc_html($h) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        [$name, $url] = $r;
        echo '<tr class="odd:bg-surface-container-low"><td class="px-4 py-3 font-semibold text-on-surface">'
            . ($url ? '<a class="transition-colors hover:text-primary" href="' . esc_url($url) . '">' . esc_html((string) $name) . '</a>' : esc_html((string) $name)) . '</td>';
        foreach (array_slice($r, 2) as $v) {
            [$num, $text] = is_array($v) ? [$v[0] ?? null, (string) ($v[1] ?? '')] : [$v, format_sar($v)];
            echo '<td class="px-4 py-3 text-center text-on-surface" data-v="' . esc_attr(is_numeric($num) ? (string) $num : '') . '">' . esc_html($text !== '' ? $text : '—') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

/**
 * Price table stored on origin / make / model terms (`_car_price_table`), names linked to our pages.
 * A row is printed in its own `currency` when it has one; else in the currency of the trim it names
 * ($currency_by_name, name => car_currency()); else in the site's own.
 */
function car_term_price_table(WP_Term $term, array $link_by_name = [], array $currency_by_name = []): void
{
    $json = (string) get_term_meta($term->term_id, '_car_price_table', true);
    $data = $json ? json_decode($json, true) : null;
    if (empty($data['rows']) || !is_array($data['rows'])) {
        return;
    }
    $rows = [];
    $has_price = false;
    foreach ($data['rows'] as $r) {
        if (!is_array($r) || trim((string) ($r['name'] ?? '')) === '') {
            continue;
        }
        $cells = array_key_exists('price_min', $r) ? [$r['price_min'] ?? null, $r['price_max'] ?? null] : [$r['price'] ?? null];
        $has_price = $has_price || array_filter($cells, 'is_numeric');
        $currency = !empty($r['currency']) ? car_currency_code($r['currency']) : ($currency_by_name[$r['name']] ?? CAR_BASE_CURRENCY);
        $cells = array_map(static fn($v) => [is_numeric($v) ? $v + 0 : null, format_price($v, $currency)], $cells);
        $rows[] = array_merge([(string) $r['name'], (string) ($link_by_name[$r['name']] ?? '')], $cells);
    }
    if (!$has_price) {
        return;
    }
    $header = !empty($data['header']) && is_array($data['header']) ? array_map('strval', $data['header']) : (count($rows[0]) > 3
        ? [__('Model', 'hello-elementor-child'), __('Lowest price', 'hello-elementor-child'), __('Highest price', 'hello-elementor-child')]
        : [__('Trim', 'hello-elementor-child'), __('Price', 'hello-elementor-child')]);
    car_price_table(!empty($data['heading']) ? (string) $data['heading'] : __('Latest price list', 'hello-elementor-child'), $header, $rows);
}

// ---------------------------------------------------------------------------
// Siblings / rivals (from the source page, resolved to our own posts only)
// ---------------------------------------------------------------------------

/**
 * Sibling / rival posts of a car: the `_car_siblings` source links resolved to our own published
 * posts by `_car_path`, in one query (lookup_car_path() costs ~0.6s per call on the full postmeta
 * table) and cached for a day per data version. Links that do not resolve are dropped: never a link
 * to the source. Same-model posts are "trims", the rest "rivals"; the source order is kept.
 *
 * @return array{trims: int[], rivals: int[]}
 */
function car_sibling_ids(int $post_id): array
{
    $key = 'car_siblings_' . $post_id . '_' . car_directory_data_version();
    $cached = get_transient($key);
    if (is_array($cached) && isset($cached['trims'], $cached['rivals'])) {
        return $cached;
    }
    $out = ['trims' => [], 'rivals' => []];
    $siblings = json_decode((string) get_post_meta($post_id, '_car_siblings', true), true);
    $paths = [];
    foreach (is_array($siblings) ? $siblings : [] as $s) {
        $path = strtolower(trim(rawurldecode((string) wp_parse_url((string) ($s['url'] ?? ''), PHP_URL_PATH)), '/'));
        if ($path !== '') {
            $paths[$path] = true;
        }
    }
    if ($paths) {
        global $wpdb;
        $placeholders = implode(',', array_fill(0, count($paths), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.meta_value AS path, p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
             WHERE m.meta_key = %s AND m.meta_value IN ({$placeholders}) AND p.post_status = 'publish' AND p.post_type IN ('car', 'car_model_year')",
            array_merge([CAR_PATH_META], array_keys($paths))
        ));
        $by_path = [];
        foreach ($rows as $r) {
            $by_path[$r->path] = (int) $r->ID;
        }
        $ids = array_values(array_unique(array_filter(array_map(static fn($p) => $by_path[$p] ?? 0, array_keys($paths)), static fn($id) => $id && $id !== $post_id)));
        if ($ids) {
            get_posts(['post_type' => ['car', 'car_model_year'], 'post__in' => $ids, 'posts_per_page' => -1, 'no_found_rows' => true]); // prime post, meta and term caches
            $model = car_post_terms($post_id)['model'];
            foreach ($ids as $id) {
                $out[$model && has_term($model->term_id, 'car_make', $id) ? 'trims' : 'rivals'][] = $id;
            }
        }
    }
    set_transient($key, $out, DAY_IN_SECONDS);
    return $out;
}

/**
 * Tiles of car_sibling_ids(): listing tiles for trims, post tiles for model-year pages.
 *
 * @return array{trims: array<int, string>, rivals: array<int, string>} post id => tile html
 */
function car_sibling_tiles(int $post_id): array
{
    $groups = ['trims' => [], 'rivals' => []];
    $ids = car_sibling_ids($post_id);
    $all = array_merge($ids['trims'], $ids['rivals']);
    if ($all) {
        get_posts(['post_type' => ['car', 'car_model_year'], 'post__in' => $all, 'posts_per_page' => -1, 'no_found_rows' => true]); // prime the caches
    }
    foreach ($ids as $k => $list) {
        foreach ($list as $id) {
            $post = get_post($id);
            if ($post instanceof WP_Post && $post->post_status === 'publish') {
                $groups[$k][$id] = $post->post_type === 'car' ? car_listing_tile($post) : car_post_tile($post);
            }
        }
    }
    return $groups;
}

/** "فئات أخرى من <model>" and "سيارات منافسة" sections (header + wide grid), only when there is something to show. */
function car_siblings(int $post_id): void
{
    $groups = car_sibling_tiles($post_id);
    if (!$groups['trims'] && !$groups['rivals']) {
        return;
    }
    $model = car_post_terms($post_id)['model'];
    $labels = [
        /* translators: %s: model name */
        'trims' => sprintf(__('Other trims of %s', 'hello-elementor-child'), $model ? $model->name : __('the model', 'hello-elementor-child')),
        'rivals' => __('Rival cars', 'hello-elementor-child'),
    ];
    foreach ($groups as $k => $tiles) {
        if (!$tiles) {
            continue;
        }
        echo '<div class="car-siblings car-siblings-' . esc_attr($k) . ' mt-space-xl">';
        car_section_header($labels[$k], __('You may also like', 'hello-elementor-child'), n_cars(count($tiles)));
        car_grid(array_values($tiles), 'wide');
        echo '</div>';
    }
}
