<?php
/**
 * Car directory <-> articles, linked automatically from the article title. No editor step.
 *
 * Every content type is linked (news, programs, interviews, infographics, videos, podcasts); news only
 * when it is in the Cars department (CAR_LINK_DEPARTMENT_TYPES). An item is read once, when it is saved:
 * its title is searched for a make, then for one of that make's models, then for a year. What is found
 * is stored on it:
 *   _car_link_term  one row per car_make term id (the make, plus the model when the title names one)
 *   _car_link_year  the year in the title, when there is one
 * Trims and body types are never matched: article titles do not name them.
 *
 * The rules lean toward no link over a wrong link:
 * - whole words only, both sides normalised (car_link_normalize());
 * - the longest name wins and takes its words, so «واي» is not found inside «بي واي دي»;
 * - a glued prefix letter (و ب ل ك ف ال) only before names of 5 letters or more: «وفيات» is not فيات;
 * - makes named after an ordinary word need a model right after or a car word right before
 *   (inc/cars/article-link-names.php, which also holds the extra spellings);
 * - a model is searched only among the models of a make found in the same title, and a model that is
 *   a number or 3 characters or fewer («مازدا 6», «MG 5») only right after the make.
 *
 * The car_make taxonomy is NOT attached to the article post types: the car filter and the compare
 * lists rely on its term counts.
 *
 * Display: car_content_sections() on trim, model-year, model and make pages (one section per content
 * type, as on the home page); render_article_cars() on the article.
 * Old items: `wp cars link-articles [--dry-run] [--out=<file>]`.
 */

if (!defined('ABSPATH')) {
    exit;
}

const CAR_LINK_TERM_META = '_car_link_term';
const CAR_LINK_YEAR_META = '_car_link_year';
const CAR_LINK_DEPARTMENT = 'cars';
/**
 * Content types that must be in the Cars department to be linked. News is: outside the department its titles
 * name makes for other reasons (rally sponsors, Xiaomi phones, «كي بي إم جي»). Programs, interviews,
 * infographics, videos and podcasts are linked from any department: they are rarely filed under Cars.
 */
const CAR_LINK_DEPARTMENT_TYPES = ['post'];
const CAR_ARTICLES_LIMIT = 4;
const CAR_LINK_PREFIXES = ['وال', 'بال', 'لل', 'ال', 'و', 'ب', 'ل', 'ك', 'ف'];
const CAR_LINK_PREFIX_MIN = 5;

// ---------------------------------------------------------------------------
// Text
// ---------------------------------------------------------------------------

/** Title or name as plain words separated by one space: no markup, marks, punctuation or letter variants. */
function car_link_normalize(string $text): string
{
    $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = strtr($text, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        'ـ' => '',
    ]);
    $text = normalize_entity_text($text);
    $text = (string) preg_replace('/\p{M}+/u', '', $text);
    $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** Number of letters and digits in a name. */
function car_link_length(string $name): int
{
    return mb_strlen(str_replace(' ', '', $name));
}

// ---------------------------------------------------------------------------
// Name index: every name a make or a model can be found by
// ---------------------------------------------------------------------------

/**
 * ['makes' => first word => [[words, make id, ordinary, prefix ok], ...],
 *  'models' => make id => first word => [[words, model id, risky, prefix ok], ...]], longest name first.
 * Rebuilt when the car data version, this file or the names file changes, and when a car_make term changes.
 */
function car_link_index(): array
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }
    $names_file = __DIR__ . '/article-link-names.php';
    $signature = car_directory_data_version() . '|' . filemtime($names_file) . '|' . filemtime(__FILE__);
    $cached = get_transient('car_link_index');
    if (is_array($cached) && ($cached['signature'] ?? '') === $signature) {
        return $memo = $cached['index'];
    }

    $extra = require $names_file;
    $terms = get_terms(['taxonomy' => 'car_make', 'hide_empty' => false]);
    $terms = is_wp_error($terms) ? [] : $terms;
    $index = ['makes' => [], 'models' => []];
    $add = static function (array &$bucket, string $name, int $id, bool $flag, int $min = 2): void {
        if (car_link_length($name) < $min) {
            return;
        }
        $words = explode(' ', $name);
        $bucket[$words[0]][$name . '|' . $id] = [$words, $id, $flag, car_link_length($name) >= CAR_LINK_PREFIX_MIN];
        if (count($words) === 2 && car_link_length($name) >= 6) { // «لاند روفر» is also written «لاندروفر»
            $joined = $words[0] . $words[1];
            $bucket[$joined][$joined . '|' . $id] ??= [[$joined], $id, $flag, true];
        }
    };

    $own_names = []; // make id => its directory names
    foreach ($terms as $make) {
        if ($make->parent) {
            continue;
        }
        $words = explode(' ', car_link_normalize($make->name));
        // «بي ام دبليو BMW»: the Arabic words and the Latin words are two names
        $arabic = implode(' ', array_filter($words, static fn(string $w): bool => !preg_match('/^[a-z0-9]+$/', $w)));
        $latin = implode(' ', array_filter($words, static fn(string $w): bool => (bool) preg_match('/^[a-z0-9]+$/', $w)));
        $own = array_values(array_unique(array_filter([$arabic, $latin, car_link_normalize(str_replace('-', ' ', $make->slug))])));
        $own_names[$make->term_id] = $own;
        $ordinary = isset($extra['ordinary'][$make->slug]);
        foreach ($own as $name) {
            $add($index['makes'], $name, $make->term_id, $ordinary);
        }
        foreach (array_merge($extra['spellings'][$make->slug] ?? [], $extra['ordinary'][$make->slug] ?? []) as $name) {
            $add($index['makes'], car_link_normalize($name), $make->term_id, false);
        }
    }

    foreach ($terms as $model) {
        if (!$model->parent || !isset($own_names[$model->parent])) {
            continue;
        }
        $names = [car_link_normalize($model->name)];
        $slug = car_link_normalize(str_replace('-', ' ', $model->slug));
        if (preg_match('/^[a-z]+( [a-z]+)*$/', $slug) && car_link_length($slug) >= 4) {
            $names[] = $slug; // the Latin spelling («camry»); slugs with digits carry make prefixes and suffixes
        }
        foreach ($names as $i => $name) {
            foreach ($own_names[$model->parent] as $make_name) { // «تويوتا كامري» -> «كامري»
                if (str_starts_with($name . ' ', $make_name . ' ')) {
                    $names[$i] = $name = trim(mb_substr($name, mb_strlen($make_name)));
                } elseif (str_ends_with(' ' . $name, ' ' . $make_name)) {
                    $names[$i] = $name = trim(mb_substr($name, 0, -mb_strlen($make_name)));
                }
            }
        }
        foreach ($names as $name) { // «cx 5» = «cx5», «x5» = «x 5»
            $names[] = (string) preg_replace('/(?<=[a-z]) (?=\d)|(?<=\d) (?=[a-z])/', '', $name);
            $names[] = (string) preg_replace('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/', ' ', $name);
        }
        $index['models'][$model->parent] ??= [];
        foreach (array_unique(array_filter($names)) as $name) {
            // Risky on its own: a bare number («6», «500»), or a short name with no digit in it («IS», «ون»).
            // A code that mixes letters and digits («Q5», «CX5», «500e») is safe once its make is in the title.
            $risky = !preg_match('/\p{L}/u', $name) || (car_link_length($name) <= 3 && !preg_match('/\d/', $name));
            $add($index['models'][$model->parent], $name, $model->term_id, $risky, 1); // «مازدا 6»
        }
    }

    $longest_first = static function (array &$bucket): void {
        foreach ($bucket as $first => $list) {
            usort($list, static fn(array $a, array $b): int => (count($b[0]) <=> count($a[0])) ?: (mb_strlen(implode('', $b[0])) <=> mb_strlen(implode('', $a[0]))));
            $bucket[$first] = $list;
        }
    };
    $longest_first($index['makes']);
    foreach ($index['models'] as $make_id => $bucket) {
        $longest_first($index['models'][$make_id]);
    }

    set_transient('car_link_index', ['signature' => $signature, 'index' => $index], DAY_IN_SECONDS);
    return $memo = $index;
}

function clear_car_link_index(): void
{
    delete_transient('car_link_index');
}
add_action('created_car_make', 'clear_car_link_index');
add_action('edited_car_make', 'clear_car_link_index');
add_action('delete_car_make', 'clear_car_link_index');

/** The name of $bucket that starts at word $i: [id, number of words, flag], the longest one; null when none does. */
function car_link_match_at(array $words, int $i, array $bucket): ?array
{
    $word = $words[$i];
    $firsts = [[$word, false]];
    foreach (CAR_LINK_PREFIXES as $prefix) {
        if (str_starts_with($word, $prefix) && mb_strlen($word) > mb_strlen($prefix) + 1) {
            $firsts[] = [mb_substr($word, mb_strlen($prefix)), true];
        }
    }
    $best = null;
    foreach ($firsts as [$first, $stripped]) {
        foreach ($bucket[$first] ?? [] as [$name, $id, $flag, $prefix_ok]) {
            $length = count($name);
            if (($stripped && !$prefix_ok) || $i + $length > count($words)) {
                continue;
            }
            for ($k = 1; $k < $length; $k++) {
                if ($words[$i + $k] !== $name[$k]) {
                    continue 2;
                }
            }
            if (!$best || $length > $best[1]) {
                $best = [$id, $length, $flag];
            }
            break; // longest first: the first name that fits is the longest for this reading of the word
        }
    }
    // «لاند كروزر» in the title, «لاندكروزر» in the directory: two words that make one long name
    if (!$best && isset($words[$i + 1]) && mb_strlen($word . $words[$i + 1]) >= 6) {
        foreach ($bucket[$word . $words[$i + 1]] ?? [] as [$name, $id, $flag]) {
            if (count($name) === 1) {
                return [$id, 2, $flag];
            }
        }
    }
    return $best;
}

// ---------------------------------------------------------------------------
// Matching
// ---------------------------------------------------------------------------

/**
 * Makes, models and year named in a title.
 *
 * @return array{makes: int[], models: int[], year: int} car_make term ids
 */
function car_match_title(string $title): array
{
    $out = ['makes' => [], 'models' => [], 'year' => 0];
    $text = car_link_normalize($title);
    if ($text === '') {
        return $out;
    }
    $words = explode(' ', $text);
    $count = count($words);
    $index = car_link_index();

    // Makes: left to right, the longest name at each word; its words are taken.
    $taken = array_fill(0, $count, 0); // word => make id whose name covers it
    $hits = [];
    for ($i = 0; $i < $count;) {
        $hit = car_link_match_at($words, $i, $index['makes']);
        if (!$hit) {
            $i++;
            continue;
        }
        [$make_id, $length, $ordinary] = $hit;
        $end = $i + $length - 1;
        if ($ordinary && !car_link_ordinary_counts($words, $i, $end, $index['models'][$make_id] ?? [])) {
            $i++;
            continue;
        }
        for ($k = $i; $k <= $end; $k++) {
            $taken[$k] = $make_id;
        }
        $hits[$make_id] = true;
        $i = $end + 1;
    }
    if (!$hits) {
        return $out;
    }
    $out['makes'] = array_keys($hits);

    // Models of those makes: a named model anywhere in the title, a number or short one right after its make.
    foreach ($out['makes'] as $make_id) {
        $bucket = $index['models'][$make_id] ?? [];
        for ($i = 0; $bucket && $i < $count;) {
            // words taken by another make are off limits; the make's own are not («ميني كوبر» names the model too)
            $hit = $taken[$i] && $taken[$i] !== $make_id ? null : car_link_match_at($words, $i, $bucket);
            if ($hit && (!$hit[2] || ($i > 0 && $taken[$i - 1] === $make_id))) {
                $out['models'][$hit[0]] = true;
                $i += $hit[1];
            } else {
                $i++;
            }
        }
    }
    $out['models'] = array_keys($out['models']);

    $newest = (int) wp_date('Y') + 2;
    foreach ($words as $word) {
        if (preg_match('/^20\d\d$/', $word) && (int) $word >= 2010 && (int) $word <= $newest) {
            $out['year'] = (int) $word;
            break;
        }
    }
    return $out;
}

/** An ordinary-word make name counts with one of its models right after it, or a car word right before it. */
function car_link_ordinary_counts(array $words, int $start, int $end, array $models): bool
{
    if (isset($words[$end + 1]) && car_link_match_at($words, $end + 1, $models)) {
        return true;
    }
    if ($start === 0) {
        return false;
    }
    $before = $words[$start - 1];
    foreach (array_merge([''], CAR_LINK_PREFIXES) as $prefix) {
        if (in_array($prefix === '' ? $before : (str_starts_with($before, $prefix) ? mb_substr($before, mb_strlen($prefix)) : ''), ['شركه', 'سياره', 'سيارات', 'علامه', 'مركبه', 'مركبات'], true)) {
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------------------
// Storage
// ---------------------------------------------------------------------------

/** The article is in the Cars department (or in one of its sub-departments). */
function car_link_in_department(int $post_id): bool
{
    $department = get_term_by('slug', CAR_LINK_DEPARTMENT, 'department');
    $terms = $department ? get_the_terms($post_id, 'department') : false;
    foreach (is_array($terms) ? $terms : [] as $term) {
        if ($term->term_id === $department->term_id || term_is_ancestor_of($department->term_id, $term->term_id, 'department')) {
            return true;
        }
    }
    return false;
}

/** Bumped whenever an article's links change: the cached blocks are keyed by it. */
function car_article_links_version(): int
{
    return (int) get_option('car_article_links_version', 1);
}

/**
 * Reads the item's title and stores its links; anything that is not published content, and news outside
 * the Cars department, ends with no links. With $dry nothing is written.
 *
 * @return array{makes: int[], models: int[], year: int, changed: bool}
 */
function car_link_article(int $post_id, bool $dry = false): array
{
    $post = get_post($post_id);
    $match = ['makes' => [], 'models' => [], 'year' => 0];
    if ($post && $post->post_status === 'publish' && in_array($post->post_type, get_content_post_types(), true)
        && (!in_array($post->post_type, CAR_LINK_DEPARTMENT_TYPES, true) || car_link_in_department($post_id))) {
        $match = car_match_title($post->post_title);
    }
    $new = array_merge($match['makes'], $match['models']);
    $old = array_map('intval', (array) get_post_meta($post_id, CAR_LINK_TERM_META));
    sort($new);
    sort($old);
    $match['changed'] = $new !== $old || $match['year'] !== (int) get_post_meta($post_id, CAR_LINK_YEAR_META, true);
    if ($match['changed'] && !$dry) {
        delete_post_meta($post_id, CAR_LINK_TERM_META);
        foreach ($new as $term_id) {
            add_post_meta($post_id, CAR_LINK_TERM_META, $term_id);
        }
        if ($match['year']) {
            update_post_meta($post_id, CAR_LINK_YEAR_META, $match['year']);
        } else {
            delete_post_meta($post_id, CAR_LINK_YEAR_META);
        }
        update_option('car_article_links_version', car_article_links_version() + 1);
    }
    return $match;
}

// After the terms are saved too, so the department is the one just chosen.
add_action('wp_after_insert_post', static function (int $post_id, WP_Post $post): void {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !in_array($post->post_type, get_content_post_types(), true)) {
        return;
    }
    car_link_article($post_id);
}, 10, 2);

// ---------------------------------------------------------------------------
// Reading the links
// ---------------------------------------------------------------------------

/**
 * Published items linked to a make or model term, newest first; those naming $year come first.
 * $type limits them to one content type.
 *
 * @return int[]
 */
function car_linked_article_ids(int $term_id, int $limit, int $year = 0, array $exclude = [], string $type = ''): array
{
    global $wpdb;
    $types = $type !== '' ? [$type] : get_content_post_types();
    $args = [];
    $sql = "SELECT p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id";
    if ($year) {
        $sql .= " LEFT JOIN {$wpdb->postmeta} y ON y.post_id = p.ID AND y.meta_key = %s AND y.meta_value = %s";
        array_push($args, CAR_LINK_YEAR_META, (string) $year);
    }
    $sql .= " WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_status = 'publish' AND p.post_type IN (" . implode(',', array_fill(0, count($types), '%s')) . ')';
    array_push($args, CAR_LINK_TERM_META, (string) $term_id, ...$types);
    if ($exclude) {
        $sql .= ' AND p.ID NOT IN (' . implode(',', array_map('intval', $exclude)) . ')';
    }
    $sql .= ' ORDER BY ' . ($year ? '(y.meta_id IS NOT NULL) DESC, ' : '') . 'p.post_date DESC LIMIT %d';
    $args[] = $limit;
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are built above.
    return array_map('intval', $wpdb->get_col($wpdb->prepare($sql, $args)));
}

/**
 * The content sections of a car page, in page order: content type => [title, the pill beside the title].
 * They mirror the home page sections (template-parts/sections/), but every title says "latest" and names
 * the car («أحدث الأخبار عن تويوتا»): a car page shows only the newest four of each type, not everything.
 * %s in a title is the brand or model name.
 */
function car_content_section_types(): array
{
    return [
        /* translators: %s: brand or model name */
        'post' => [_x('Latest news about %s', 'car page section', 'hello-elementor-child'), __('Continuous updates', 'hello-elementor-child')],
        /* translators: %s: brand or model name */
        'video' => [_x('Latest videos about %s', 'car page section', 'hello-elementor-child'), __('Video coverage', 'hello-elementor-child')],
        /* translators: %s: brand or model name */
        'infographic' => [_x('Latest infographics about %s', 'car page section', 'hello-elementor-child'), __('Interactive numbers', 'hello-elementor-child')],
        /* translators: %s: brand or model name */
        'interview' => [_x('Latest interviews about %s', 'car page section', 'hello-elementor-child'), __('Long sessions', 'hello-elementor-child')],
        /* translators: %s: brand or model name */
        'program' => [_x('Latest program episodes about %s', 'car page section', 'hello-elementor-child'), __('New episodes', 'hello-elementor-child')],
    ];
}

/**
 * Content for a car page, per content type: the items on the model first (its year first), topped up with
 * those on the make. Types with nothing are left out. Cached for 12 hours per links version.
 *
 * @return array<string, array{ids: int[], own: int}> `own` = how many of the ids are on the model itself
 */
function car_content_for(?WP_Term $model, ?WP_Term $make, int $year = 0, int $limit = CAR_ARTICLES_LIMIT): array
{
    $key = 'car_content_' . ($model ? $model->term_id : 0) . '_' . ($make ? $make->term_id : 0) . "_{$year}_{$limit}_" . car_article_links_version();
    $cached = get_transient($key);
    if (is_array($cached)) {
        return $cached;
    }
    $found = [];
    foreach (array_keys(car_content_section_types()) as $type) {
        $own = $model ? car_linked_article_ids($model->term_id, $limit, $year, [], $type) : [];
        $more = $make && count($own) < $limit ? car_linked_article_ids($make->term_id, $limit - count($own), 0, $own, $type) : [];
        if ($own || $more) {
            $found[$type] = ['ids' => array_merge($own, $more), 'own' => count($own)];
        }
    }
    set_transient($key, $found, 12 * HOUR_IN_SECONDS);
    return $found;
}

// ---------------------------------------------------------------------------
// Display
// ---------------------------------------------------------------------------

/**
 * Car pages: one section per content type that has something about the model (or the make), like the
 * sections of the home page (news, videos, infographics, interviews, programs).
 * Each is a plain 4-column grid of that type's own cards: the newest four for this car, titled
 * «أحدث … عن <the car>» and with no «المزيد» link.
 * Full-width sections: call it outside the page's padded <article>.
 */
function car_content_sections(?WP_Term $model, ?WP_Term $make, int $year = 0): void
{
    $found = car_content_for($model, $make, $year);
    if (!$found) {
        return;
    }
    global $post;
    $outer = $post;
    foreach (car_content_section_types() as $type => [$title, $pill]) {
        $items = empty($found[$type]) ? [] : get_posts([
            'post_type' => $type,
            'post__in' => $found[$type]['ids'],
            'orderby' => 'post__in',
            'posts_per_page' => count($found[$type]['ids']),
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ]);
        if (!$items) {
            continue;
        }
        // Named after the model only when at least one item is about the model itself.
        $about = $model && $found[$type]['own'] ? car_term_title($model) : ($make ? $make->name : '');
        // The grids of the home page sections; four columns whatever the number of cards.
        $grid = in_array($type, ['infographic', 'program'], true) ? 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-gutter' : get_section_grid_classes('grid', CAR_ARTICLES_LIMIT);
        ?>
        <section class="car-content-section w-full px-margin-mobile lg:px-margin py-space-xl">
            <div class="flex flex-col gap-space-xs text-start mb-space-lg">
                <div class="flex items-center gap-space-xs">
                    <?php render_department_icon(null); ?>
                    <h2 class="font-headline-lg text-headline-lg text-on-background">
                        <?php echo esc_html(sprintf($title, $about)); ?>
                    </h2>
                    <span
                        class="px-space-sm py-0.5 rounded-full bg-primary-container text-on-primary font-label-caps text-label-caps font-bold shrink-0 whitespace-nowrap"><?php echo esc_html($pill); ?></span>
                </div>
            </div>

            <div class="<?php echo esc_attr($grid); ?>">
                <?php
                foreach ($items as $post) {
                    setup_postdata($post);
                    get_template_part('template-parts/cards/card', $type);
                }
                ?>
            </div>
        </section>
        <?php
    }
    $post = $outer;
    if ($outer instanceof WP_Post) {
        setup_postdata($outer);
    }
}

/** The page an article's model link opens: the model-year page of $year, else the newest year; null when the model has none. */
function car_article_model_target(WP_Term $model, int $year): ?WP_Post
{
    foreach ([car_model_years($model), car_yearleaf_cars($model)] as $pages) {
        foreach ($year ? $pages : [] as $page) {
            if ((int) get_field('model_year', $page->ID) === $year) {
                return $page;
            }
        }
        if ($pages) {
            return $pages[0];
        }
    }
    return null;
}

/**
 * Tiles for an article: one per named model; a make named without a model gets its logo tile, and when
 * it is the only car in the title, its most popular models after it. Six tiles at most.
 *
 * @param int[] $term_ids car_make term ids stored on the article
 * @return string[]
 */
function car_article_car_tiles(array $term_ids, int $year): array
{
    $makes = $models = [];
    foreach ($term_ids as $term_id) {
        $term = get_term($term_id, 'car_make');
        if (!$term instanceof WP_Term || (car_visibility_images() && car_term_count($term) === 0)) {
            continue;
        }
        if ($term->parent) {
            $models[] = $term;
        } else {
            $makes[] = $term;
        }
    }
    $tiles = [];
    $with_model = [];
    foreach ($models as $model) {
        $with_model[$model->parent] = true;
        $page = car_article_model_target($model, $year);
        $tiles[] = $page ? car_post_tile($page) : car_term_tile($model, car_term_title($model));
    }
    $bare = array_values(array_filter($makes, static fn(WP_Term $make): bool => !isset($with_model[$make->term_id])));
    foreach (array_slice($bare, 0, 3) as $make) {
        $tiles[] = car_make_tile($make);
        if (!$models && count($bare) === 1) {
            foreach (array_slice(car_make_models($make), 0, 5) as $model) {
                $tiles[] = car_term_tile($model);
            }
        }
    }
    return array_slice($tiles, 0, 6);
}

/** Article page: the cars its title names, as car directory tiles. Prints nothing for an article with no link. */
function render_article_cars(): void
{
    $post_id = (int) get_the_ID();
    $term_ids = array_map('intval', (array) get_post_meta($post_id, CAR_LINK_TERM_META));
    if (!$term_ids) {
        return;
    }
    $key = "article_cars_{$post_id}_" . car_article_links_version() . '_' . car_directory_data_version();
    $tiles = get_transient($key);
    if (!is_array($tiles)) {
        $tiles = car_article_car_tiles($term_ids, (int) get_post_meta($post_id, CAR_LINK_YEAR_META, true));
        set_transient($key, $tiles, 12 * HOUR_IN_SECONDS);
    }
    if (!$tiles) {
        return;
    }
    ?>
    <section class="car-directory w-full px-margin-mobile lg:px-margin pt-space-xl" aria-labelledby="article-cars-title">
        <div class="flex items-center gap-space-xs mb-space-lg">
            <?php render_department_icon(get_context_department()); ?>
            <h2 id="article-cars-title" class="font-headline-lg text-headline-lg text-on-background">
                <?php esc_html_e('In the car directory', 'hello-elementor-child'); ?>
            </h2>
        </div>
        <?php car_grid($tiles, 'cols-6'); // tiles are built and escaped by inc/cars/helpers.php ?>
    </section>
    <?php
}

// ---------------------------------------------------------------------------
// WP-CLI: wp cars link-articles
// ---------------------------------------------------------------------------

/**
 * Links every article of the Cars department to the cars its title names. Safe to run again.
 *
 * ## OPTIONS
 *
 * [--dry-run]
 * : Change nothing, only report.
 *
 * [--out=<file>]
 * : Write one line per linked article (make > model | year | title) to this UTF-8 file.
 *
 * @when after_wp_load
 */
function car_link_articles_command(array $args, array $assoc): void
{
    global $wpdb;
    $dry = !empty($assoc['dry-run']);
    $department = get_term_by('slug', CAR_LINK_DEPARTMENT, 'department');
    if (!$department) {
        WP_CLI::error('No department with the slug "' . CAR_LINK_DEPARTMENT . '".');
    }
    $in_department = get_objects_in_term(array_merge([$department->term_id], get_term_children($department->term_id, 'department')), 'department');
    $linked = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", CAR_LINK_TERM_META)); // to clear stale links
    $free_types = array_values(array_diff(get_content_post_types(), CAR_LINK_DEPARTMENT_TYPES)); // linked from any department
    $free = $free_types ? get_posts(['post_type' => $free_types, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true]) : [];
    $ids = array_values(array_unique(array_map('intval', array_merge($in_department, $linked, $free))));
    sort($ids);

    $lines = [];
    $per_make = [];
    $totals = ['checked' => 0, 'make' => 0, 'model' => 0, 'changed' => 0];
    foreach ($ids as $id) {
        $post = get_post($id);
        if (!$post || !in_array($post->post_type, get_content_post_types(), true)) {
            continue;
        }
        $match = car_link_article($id, $dry);
        $totals['checked']++;
        $totals['changed'] += $match['changed'] ? 1 : 0;
        if (!$match['makes']) {
            continue;
        }
        $totals['make']++;
        $totals['model'] += $match['models'] ? 1 : 0;
        $names = [];
        foreach ($match['makes'] as $make_id) {
            $make = get_term($make_id, 'car_make');
            $per_make[$make->name] = ($per_make[$make->name] ?? 0) + 1;
            $models = array_filter(array_map(static fn(int $model_id) => get_term($model_id, 'car_make'), $match['models']), static fn($model) => $model instanceof WP_Term && $model->parent === $make_id);
            $names[] = $make->name . ($models ? ' > ' . implode(' + ', wp_list_pluck($models, 'name')) : '');
        }
        $lines[] = implode(' & ', $names) . ' | ' . ($match['year'] ?: '-') . ' | ' . $post->post_title;
    }
    sort($lines);
    arsort($per_make);

    if (!empty($assoc['out'])) {
        $report = sprintf("checked %d | with a make %d | with a model %d\n\n", $totals['checked'], $totals['make'], $totals['model']);
        foreach ($per_make as $name => $n) {
            $report .= "{$name}: {$n}\n";
        }
        file_put_contents($assoc['out'], $report . "\n" . implode("\n", $lines) . "\n");
    }
    WP_CLI::success(sprintf(
        '%s%d articles checked: %d name a make, %d of them a model. %d %s.',
        $dry ? '[dry run] ' : '',
        $totals['checked'],
        $totals['make'],
        $totals['model'],
        $totals['changed'],
        $dry ? 'would change' : 'changed'
    ));
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('cars link-articles', 'car_link_articles_command');
}
