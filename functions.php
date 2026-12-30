<?php
/**
 * Theme functions and definitions.
 */

if (!defined('ABSPATH')) {
	exit;
}

define('HELLO_ELEMENTOR_CHILD_VERSION', '2.0.0');

// ---------------------------------------------------------------------------
// Includes
// ---------------------------------------------------------------------------
$theme_inc = get_stylesheet_directory() . '/inc';
require_once $theme_inc . '/department-context.php';
require_once $theme_inc . '/shortcodes/department-footer.php';
require_once $theme_inc . '/taxonomy-helpers.php';
require_once $theme_inc . '/editors.php'; // editors: byline of single views, the newsroom's editor for items without one
require_once $theme_inc . '/ai-bar.php'; // news articles: "discuss this story with AI" links under the byline
require_once $theme_inc . '/section-grid.php'; // posts/interviews/videos/podcasts/program tabs sections: 1 + 4 featured grid
require_once $theme_inc . '/shared-sections.php'; // site-wide sections: header, most read / watched, editors' picks, opinion, archive row
require_once $theme_inc . '/youtube-shorts.php'; // short videos section: the channel's Shorts feed
require_once $theme_inc . '/cars/directory.php'; // car directory: nested URLs, price pages, body-type order
require_once $theme_inc . '/cars/helpers.php'; // car directory: display helpers (tiles, strips, prices, counts, gallery)
require_once $theme_inc . '/cars/fields.php'; // car directory: Car_Spec_Renderer (ACF group -> spec sections)
require_once $theme_inc . '/cars/compare.php'; // car comparison section: picker lists, REST routes, the side-by-side table
require_once $theme_inc . '/cars/highlights.php'; // cars of the week section: the weekly pick and its cards
require_once $theme_inc . '/cars/admin.php'; // car edit forms: currency dropdown from car_currencies(), no fixed currency sign
require_once get_stylesheet_directory() . '/inc/cars.php';
if (defined('WP_CLI') && WP_CLI) {
	require_once $theme_inc . '/cars/cli.php'; // wp cars purge | import-pack | apply-keep | paths | prices
	require_once $theme_inc . '/faq-cli.php';  // wp faq convert | restore: old FAQ shortcodes → <details class="faq-item">
	require_once $theme_inc . '/program-video-cli.php'; // wp program-video embed | restore: old video/tweet field → top of the content
}
require_once $theme_inc . '/cars/article-links.php'; // cars <-> articles: links read from the article title, wp cars link-articles
require_once $theme_inc . '/site-search.php';
require_once $theme_inc . '/related-content.php';
require_once $theme_inc . '/submissions/registry.php';      // entity submissions: taxonomy registry, depth rules, /submission-parents
require_once $theme_inc . '/submissions/roles.php';         // entity submissions: submitter role, dashboard lockout, login redirect
require_once $theme_inc . '/submissions/post-type.php';     // entity submissions: user_submits CPT, admin screens, ACF group matching
require_once $theme_inc . '/submissions/form.php';          // entity submissions: [entity_submit] [entity_account], acf_form, validation
require_once $theme_inc . '/submissions/approval.php';      // entity submissions: publish → term, reject → trash
require_once $theme_inc . '/submissions/notifications.php'; // entity submissions: e-mails, daily digest

// Translations: languages/{locale}.mo (source strings are English, the Arabic site uses ar.mo).
add_action('after_setup_theme', function () {
	load_child_theme_textdomain('hello-elementor-child', get_stylesheet_directory() . '/languages');
	// Classic Editor (Visual tab): FAQ items (<details class="faq-item">) shown open so their answers can be edited.
	add_editor_style('assets/css/editor-style.css');
});

// Front-end AJAX (admin-ajax.php) answers with HTML that visitors see. WordPress counts that file as wp-admin and
// would build the answer in the language a logged-in user picked for their dashboard (English source strings
// for an English dashboard): use the site's language instead. Only for actions open to visitors
// (wp_ajax_nopriv_*); the dashboard's own heartbeat keeps the user's language.
add_action('admin_init', function () {
	if (!wp_doing_ajax()) {
		return;
	}
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? wp_unslash($_REQUEST['action']) : '';
	if ($action !== '' && $action !== 'heartbeat' && has_action('wp_ajax_nopriv_' . $action) && determine_locale() !== get_locale()) {
		switch_to_locale(get_locale());
	}
}, 1);

// ACF field groups, post types and taxonomies (acf-json) translate through the theme domain.
// Not on ACF's own editors (field groups, post types, taxonomies, their list/sync and AJAX): they would show the
// translated labels, and saving would write the Arabic into acf-json instead of the English source strings.
add_filter('acf/settings/l10n_textdomain', fn() => is_acf_definition_screen() ? '' : 'hello-elementor-child');

function is_acf_definition_screen(): bool
{
	static $result = null;
	if (null !== $result) {
		return $result;
	}
	if (!is_admin()) {
		return $result = false;
	}
	$acf_types = ['acf-field-group', 'acf-post-type', 'acf-taxonomy', 'acf-ui-options-page'];
	if (wp_doing_ajax()) {
		$action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
		return $result = (bool) preg_match('#^acf/(field_group|post_type|taxonomy|ui_options_page)/#', $action);
	}
	global $pagenow;
	$type = isset($_REQUEST['post_type']) ? sanitize_key(wp_unslash($_REQUEST['post_type'])) : '';
	if ('' === $type && in_array($pagenow, ['post.php', 'post-new.php'], true)) {
		$id = isset($_REQUEST['post']) ? (int) $_REQUEST['post'] : (isset($_POST['post_ID']) ? (int) $_POST['post_ID'] : 0);
		$type = $id ? (string) get_post_type($id) : 'post';
	}
	if (in_array($pagenow, ['post.php', 'post-new.php', 'edit.php'], true)) {
		return $result = in_array($type, $acf_types, true);
	}
	// ACF tools page (export / import).
	return $result = ('admin.php' === $pagenow && isset($_GET['page']) && 'acf-tools' === $_GET['page']);
}

// ACF translates its post types / taxonomies only when they load from acf-json, not the copies synced to the
// database (stored as already validated). Translate their labels when WordPress registers them instead; ACF's
// stored settings stay untouched.
function translate_acf_registered_labels(array $args, string $key): array
{
	// Not cached: ACF's list fills up while it registers (JSON-only items first, then the database ones).
	$is_acf = function_exists('acf_get_acf_post_types')
		&& (in_array($key, wp_list_pluck(acf_get_acf_post_types(), 'post_type'), true)
			|| in_array($key, wp_list_pluck(acf_get_acf_taxonomies(), 'taxonomy'), true));
	if (!$is_acf) {
		return $args;
	}
	// The database copies store "&" as "&amp;"; the catalogue has the plain text.
	$translate = static fn(string $text): string => __(str_replace('&amp;', '&', $text), 'hello-elementor-child'); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
	foreach (['label', 'description'] as $field) {
		if (!empty($args[$field]) && is_string($args[$field])) {
			$args[$field] = $translate($args[$field]);
		}
	}
	foreach ((array) ($args['labels'] ?? []) as $name => $label) {
		if (is_string($label) && $label !== '') {
			$args['labels'][$name] = $translate($label);
		}
	}
	return $args;
}
add_filter('register_post_type_args', 'translate_acf_registered_labels', 10, 2);
add_filter('register_taxonomy_args', 'translate_acf_registered_labels', 10, 2);

// ACF's own "Select" placeholder has no Arabic in its language pack: use the theme's.
add_filter('acf/prepare_field/type=select', function ($field) {
	if (is_array($field) && empty($field['placeholder'])) {
		$field['placeholder'] = __('Choose…', 'hello-elementor-child');
	}
	return $field;
});
// ---------------------------------------------------------------------------
// Assets
// ---------------------------------------------------------------------------

function hello_elementor_child_scripts_styles()
{
	$theme_dir = get_stylesheet_directory();
	$theme_uri = get_stylesheet_directory_uri();

	// Single merged, minified CSS file (Tailwind v4 + Font Awesome + Custom Styles)
	$css_path = $theme_dir . '/assets/css/style.min.css';
	if (file_exists($css_path)) {
		wp_enqueue_style(
			'hello-elementor-child-main',
			$theme_uri . '/assets/css/style.min.css',
			[],
			filemtime($css_path)
		);
	}

	// Material Symbols and Font Awesome are self-hosted and compiled into style.min.css.

	// Filters JS
	$filters_path = $theme_dir . '/assets/js/filters.js';

	if (file_exists($filters_path)) {
		wp_enqueue_script(
			'hello-elementor-child-filters',
			$theme_uri . '/assets/js/filters.js',
			[],
			filemtime($filters_path),
			true
		);

		// Entity browse: groups load on demand, search runs on the server
		wp_localize_script(
			'hello-elementor-child-filters',
			'helloEntityNav',
			[
				'navUrl' => esc_url_raw(rest_url('hello/v1/entity-nav')),
				'searchUrl' => esc_url_raw(rest_url('hello/v1/entity-search')),
				'showMore' => __('Show more', 'hello-elementor-child'),
				'showLess' => __('Show less', 'hello-elementor-child'),
			]
		);

		// Cars directory AJAX
		wp_localize_script(
			'hello-elementor-child-filters',
			'CarsFilter',
			[
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('cars_filter_nonce'),
				'baseUrl' => esc_url_raw(
					get_cars_filter_base_url()
				),
			]
		);
	}
}
add_action('wp_enqueue_scripts', 'hello_elementor_child_scripts_styles', 20);

/** Car directory behaviour (gallery, lightbox, strips, sortable tables): car screens only. */
function enqueue_car_directory_script()
{
	if (!function_exists('is_car_directory_screen') || !is_car_directory_screen()) {
		return;
	}
	$path = get_stylesheet_directory() . '/assets/js/car-directory.js';
	if (file_exists($path)) {
		wp_enqueue_script(
			'hello-elementor-child-car-directory',
			get_stylesheet_directory_uri() . '/assets/js/car-directory.js',
			[],
			filemtime($path),
			true
		);
		wp_localize_script('hello-elementor-child-car-directory', 'helloCarDirectory', [
			'gallery' => __('Photo gallery', 'hello-elementor-child'),
			'close' => __('Close', 'hello-elementor-child'),
			'previous' => __('Previous', 'hello-elementor-child'),
			'next' => __('Next', 'hello-elementor-child'),
			/* translators: %d: photo number */
			'photo' => __('Photo %d', 'hello-elementor-child'),
		]);
	}
}
add_action('wp_enqueue_scripts', 'enqueue_car_directory_script', 20);


// ---------------------------------------------------------------------------
// Font preloads
// ---------------------------------------------------------------------------

// Preload the icon font so ligature icons don't stay invisible (font-display: block)
// while style.min.css is parsed. The URL must match the url() in src/input.css exactly,
// otherwise the browser downloads the font twice. Bump ?v= in both places whenever the
// font file is replaced, or browsers keep the old cached subset (icons show as words).
function hello_elementor_child_preload_fonts()
{
	printf(
		'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
		esc_url(get_stylesheet_directory_uri() . '/assets/fonts/material-symbols-outlined.woff2?v=2')
	);
}
add_action('wp_head', 'hello_elementor_child_preload_fonts', 1);


// ---------------------------------------------------------------------------
// Referrer policy
// ---------------------------------------------------------------------------

// Cloudflare sends "Referrer-Policy: same-origin" for the live site, so other sites get no Referer from our
// pages. YouTube refuses to play an embed without one ("Video player configuration error", Error 153). The
// player's own referrerpolicy attribute is not enough in Safari: the lazy loader (EWWW) fills in the iframe's
// src after the frame exists, and for that navigation WebKit uses the page's policy, not the attribute. So the
// videos played in Chrome and Firefox and failed on every iPhone. A meta tag replaces the header's policy for
// the page: other sites get the origin only (https://tafaol.sa/), the browsers' own default.
function print_referrer_policy_meta()
{
	echo '<meta name="referrer" content="strict-origin-when-cross-origin">' . "\n";
}
add_action('wp_head', 'print_referrer_policy_meta', 0);

// Completely disable Elementor from printing its default Google Fonts (Roboto / Roboto Slab)
add_filter('elementor/frontend/print_google_fonts', '__return_false');

// Fallback to ensure any manually registered Google Font handles are removed
function dequeue_roboto_fonts()
{
	wp_dequeue_style('google-fonts-roboto');
	wp_deregister_style('google-fonts-roboto');
	wp_dequeue_style('roboto');
	wp_deregister_style('roboto');
}
add_action('wp_enqueue_scripts', 'dequeue_roboto_fonts', 999);

// Remove Block Library RTL styles
// Completely force-remove all block styles (including RTL and global inline styles)
add_action('wp_enqueue_scripts', function () {
	// 1. Dequeue the primary block library sheet
	wp_dequeue_style('wp-block-library');
	wp_dequeue_style('wp-block-library-rtl');

	// 2. Deregister it completely so dependencies can't pull it back in
	wp_deregister_style('wp-block-library');
	wp_deregister_style('wp-block-library-rtl');

	// 3. Remove Gutenberg core theme styles if present
	wp_dequeue_style('wp-block-library-theme');

	// 4. Remove modern WordPress inline global styles and classic themes fallback
	wp_dequeue_style('global-styles');
	wp_dequeue_style('classic-theme-styles');
	wp_dequeue_style('core-block-supports');
}, 999); // Priority 999 ensures this fires dead last, overwriting WordPress defaults


// Remove Elementor Post styles for footer and default kit
function remove_elementor_post_stylesheet()
{
	wp_dequeue_style('elementor-post-173742');
	wp_deregister_style('elementor-post-173742');

	wp_dequeue_style('elementor-post-16');
	wp_deregister_style('elementor-post-16');
}
add_action('wp_enqueue_scripts', 'remove_elementor_post_stylesheet', 100);

// ---------------------------------------------------------------------------
// Query vars
// ---------------------------------------------------------------------------
add_filter('query_vars', function ($vars) {
	$vars[] = 'view';
	return $vars;
});

// ---------------------------------------------------------------------------
// Admin UI
// ---------------------------------------------------------------------------
add_action('admin_head', function () {
	// ACF on/off switches (Editorial Flags, section toggles) in an RTL admin: the two labels follow the text
	// direction but the slider is placed with left / right, so it covered the wrong label ("No" showed while on,
	// and the white "Yes" sat on the light side). Lay the switch out left to right, and fix the label colours.
	// Not on ACF's own screens (field group editor): their switches are small pills without labels.
	echo '<style>body:not(.acf-admin-page) .acf-switch{direction:ltr}'
		. 'body:not(.acf-admin-page) .acf-switch.-on{background-color:#135e96 !important;border-color:#0a4b78 !important}'
		. 'body:not(.acf-admin-page) .acf-switch .acf-switch-on{color:#fff !important;text-shadow:none !important}'
		. 'body:not(.acf-admin-page) .acf-switch .acf-switch-off{color:#1d2327 !important;text-shadow:none !important}</style>';

	// The car directory taxonomies keep their (imported) description field.
	$taxonomy = isset($_GET['taxonomy']) ? sanitize_key((string) $_GET['taxonomy']) : '';
	if ($taxonomy !== '' && !array_key_exists($taxonomy, car_directory_taxonomies())) {
		echo '<style>.term-description-wrap { display: none !important; }</style>';
	}
});

add_action('init', function () {
	foreach (get_post_types() as $post_type) {
		unregister_taxonomy_for_object_type('category', $post_type);
		unregister_taxonomy_for_object_type('post_tag', $post_type);
	}
}, 20);

add_action('admin_menu', function () {
	remove_submenu_page('edit.php', 'edit-tags.php?taxonomy=post_tag');
	remove_submenu_page('edit.php', 'edit-tags.php?taxonomy=category');
});

// ---------------------------------------------------------------------------
// Permalinks: /{post-type}/{id}/ and /news/{id}/
// ---------------------------------------------------------------------------
add_filter('post_type_link', function ($permalink, $post) {
	$targets = ['program', 'infographic', 'interview', 'video', 'podcast', 'reel'];
	if (in_array($post->post_type, $targets, true)) {
		return home_url($post->post_type . '/' . $post->ID . '/');
	}
	return $permalink;
}, 10, 2);

add_action('init', function () {
	$targets = ['program', 'infographic', 'interview', 'video', 'podcast', 'reel'];
	foreach ($targets as $post_type) {
		add_rewrite_rule(
			'^' . $post_type . '/([0-9]+)/?$',
			'index.php?post_type=' . $post_type . '&p=$matches[1]',
			'top'
		);
	}
});

add_filter('post_link', function ($permalink, $post) {
	if ('post' === $post->post_type) {
		return home_url('news/' . $post->ID . '/');
	}
	return $permalink;
}, 10, 2);

add_action('init', function () {
	add_rewrite_rule('^news/([0-9]+)/?$', 'index.php?p=$matches[1]', 'top');
});

// ---------------------------------------------------------------------------
// Content registry
// ---------------------------------------------------------------------------
function get_content_post_types(): array
{
	return [
		'post',
		'program',
		'interview',
		'infographic',
		'video',
		'podcast',
	];
}

function get_filterable_taxonomies(): array
{
	return [
		'government_entity',
		'private_entity',
		'speaker_influencer',
		'geographic',
		'program_series',
		'event',
		'international_entity',
		'post_editor',
	];
}

function is_content_post_type(string $slug): bool
{
	return in_array($slug, get_content_post_types(), true);
}

// ---------------------------------------------------------------------------
// Department helpers (queries / UI)
// ---------------------------------------------------------------------------
function get_department_intersected_terms(int $department_id, string $taxonomy, int $limit = 0): array
{
	global $wpdb;

	$department_posts = $wpdb->get_col(
		$wpdb->prepare(
			"
			SELECT tr.object_id
			FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE tt.taxonomy = 'department'
			AND tt.term_id = %d
			",
			$department_id
		)
	);

	if (empty($department_posts)) {
		return [];
	}

	$post_ids = array_map('intval', $department_posts);
	$placeholders = implode(',', array_fill(0, count($post_ids), '%d'));

	$sql = "
		SELECT tt.term_id, COUNT(tr.object_id) AS post_count
		FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
		WHERE tt.taxonomy = %s
		AND tr.object_id IN ($placeholders)
		GROUP BY tt.term_id
		ORDER BY post_count DESC
	";

	$query = $wpdb->prepare($sql, array_merge([$taxonomy], $post_ids));

	if ($limit > 0) {
		$query .= $wpdb->prepare(' LIMIT %d', $limit);
	}

	$results = $wpdb->get_results($query);
	if (empty($results)) {
		return [];
	}

	$output = [];
	foreach ($results as $row) {
		$term = get_term((int) $row->term_id, $taxonomy);
		if ($term && !is_wp_error($term)) {
			$output[] = [
				'term' => $term,
				'count' => (int) $row->post_count,
			];
		}
	}

	return $output;
}

function get_departments_for_filter_term(WP_Term $filter_term): array
{
	global $wpdb;

	// The newsroom's editor also stands for the items without an editor (inc/editors.php).
	if (is_team_editor($filter_term)) {
		return get_team_editor_departments($filter_term);
	}

	$post_types = get_content_post_types();
	$pt_placeholders = implode(',', array_fill(0, count($post_types), '%s'));

	$sql = "
		SELECT DISTINCT tr.object_id
		FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
		INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
		WHERE tt.taxonomy = %s
		  AND tt.term_id = %d
		  AND p.post_status = 'publish'
		  AND p.post_type IN ($pt_placeholders)
	";

	$params = array_merge([$filter_term->taxonomy, (int) $filter_term->term_id], $post_types);
	$post_ids = $wpdb->get_col($wpdb->prepare($sql, $params));

	if (empty($post_ids)) {
		return [];
	}

	$post_ids = array_map('intval', $post_ids);
	$id_ph = implode(',', array_fill(0, count($post_ids), '%d'));

	$sql2 = "
		SELECT DISTINCT tt.term_id
		FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
		WHERE tt.taxonomy = 'department'
		  AND tr.object_id IN ($id_ph)
	";

	$dept_ids = $wpdb->get_col($wpdb->prepare($sql2, $post_ids));
	if (empty($dept_ids)) {
		return [];
	}

	$departments = [];
	foreach ($dept_ids as $dept_id) {
		$t = get_term((int) $dept_id, 'department');
		if ($t && !is_wp_error($t)) {
			$departments[] = $t;
		}
	}

	usort(
		$departments,
		static function ($a, $b) {
			return strcasecmp($a->name, $b->name);
		}
	);

	return $departments;
}

function render_department_icon($department = null)
{
	$fallback_url = get_stylesheet_directory_uri() . '/assets/images/department-icon.png';
	$icon_url = $fallback_url;
	$alt_text = '';

	if ($department instanceof WP_Term) {
		$acf_icon = get_field('department_icon', $department);
		if (is_array($acf_icon) && !empty($acf_icon['url'])) {
			$icon_url = $acf_icon['url'];
			$alt_text = $acf_icon['alt'] ?: $department->name;
		} elseif (is_numeric($acf_icon) && !empty($acf_icon)) {
			$icon_url = wp_get_attachment_image_url($acf_icon, 'thumbnail');
			$alt_text = $department->name;
		}
	}

	echo '<img src="' . esc_url($icon_url) . '" alt="' . esc_attr($alt_text) . '" class="w-8 h-8 md:w-10 md:h-10 object-contain shrink-0" />';
}

// ---------------------------------------------------------------------------
// Department chrome (logo + primary color)
// ---------------------------------------------------------------------------
add_filter('theme_mod_custom_logo', 'dynamic_department_custom_logo');

function dynamic_department_custom_logo($default_logo_id)
{
	if (is_admin()) {
		return $default_logo_id;
	}

	$department = get_context_department();
	if (!$department instanceof WP_Term) {
		return $default_logo_id;
	}

	$image_data = get_field('department_logo', $department);
	if (is_array($image_data) && !empty($image_data['ID'])) {
		return (int) $image_data['ID'];
	}
	if (is_numeric($image_data) && !empty($image_data)) {
		return (int) $image_data;
	}

	return $default_logo_id;
}

add_action('wp_head', 'dynamic_department_theme_color');

function dynamic_department_theme_color()
{
	if (is_admin()) {
		return;
	}

	$department = get_context_department();
	if (!$department instanceof WP_Term) {
		return;
	}

	$color = get_field('department_color', $department);
	if (empty($color)) {
		return;
	}

	echo "<!-- Dynamic Department Accent Color -->\n<style>\n:root {\n";
	echo '  --color-primary: ' . esc_attr($color) . " !important;\n";
	echo '  --color-primary-container: ' . esc_attr($color) . " !important;\n";
	echo "}\n</style>\n";
}

// ---------------------------------------------------------------------------
// ACF Layout Engine: hide layouts by screen
// ---------------------------------------------------------------------------
add_filter('acf/load_field/name=department_sections', function ($field) {
	if (!is_admin()) {
		return $field;
	}

	$is_page_screen = false;

	$post_id = isset($_GET['post']) ? (int) $_GET['post'] : 0;
	if ($post_id && get_post_type($post_id) === 'page') {
		$is_page_screen = true;
	} elseif (isset($_GET['post_type']) && $_GET['post_type'] === 'page') {
		$is_page_screen = true;
	}

	if (!$is_page_screen) {
		return $field;
	}

	$layouts_to_hide = ['social_section'];

	if (!empty($field['layouts']) && is_array($field['layouts'])) {
		foreach ($field['layouts'] as $key => $layout) {
			$name = $layout['name'] ?? '';
			if (in_array($name, $layouts_to_hide, true)) {
				unset($field['layouts'][$key]);
			}
		}
		$field['layouts'] = array_values($field['layouts']);
	}

	return $field;
});


/**
 * -------------------------------------------------
 * POST DATES (KSA TIME)
 * Renders the publish date and, when it falls on a later day, the last
 * update date. Both are shown in Asia/Riyadh regardless of the site timezone.
 * -------------------------------------------------
 */
function render_post_dates($post = null): void
{
	$post = get_post($post);
	if (!$post) {
		return;
	}

	$timezone = new DateTimeZone('Asia/Riyadh');
	$format = get_option('date_format');

	$published = get_post_timestamp($post, 'date');
	$modified = get_post_timestamp($post, 'modified');
	if (!$published) {
		return;
	}

	$published_label = wp_date($format, $published, $timezone);
	?>
	<time datetime="<?php echo esc_attr(wp_date('c', $published, $timezone)); ?>">
		<?php echo esc_html(sprintf(__('Published on %s', 'hello-elementor-child'), $published_label)); ?>
	</time>
	<?php
	if (!$modified || $modified <= $published) {
		return;
	}

	$modified_label = wp_date($format, $modified, $timezone);
	if ($modified_label === $published_label) {
		return;
	}
	?>
	<span>&bull;</span>
	<time datetime="<?php echo esc_attr(wp_date('c', $modified, $timezone)); ?>">
		<?php echo esc_html(sprintf(__('Last updated %s', 'hello-elementor-child'), $modified_label)); ?>
	</time>
	<?php
}

/**
 * -------------------------------------------------
 * DYNAMIC CPT LABELS ENGINE
 * Fetches the post type title and subtitle from the 
 * Homepage ACF 'department_sections' flexible content.
 * -------------------------------------------------
 */
function get_dynamic_cpt_labels(string $post_type): array
{
	// Use a static cache so we only loop through the ACF data once per post type per page load
	static $cache = [];

	if (isset($cache[$post_type])) {
		return $cache[$post_type];
	}

	$title = '';
	$subtitle = '';

	$layout_map = [
		'post' => 'posts_section',
		'interview' => 'interviews_section',
		'program' => 'program_series_section',
		'infographic' => 'infographics_section',
		'video' => 'videos_section',
		'podcast' => 'podcasts_section',
	];

	$target_layout = $layout_map[$post_type] ?? $post_type . 's_section';
	$front_page_id = get_option('page_on_front');

	if ($front_page_id) {
		$sections = get_field('department_sections', $front_page_id);
		if (is_array($sections)) {
			foreach ($sections as $sec) {
				if (($sec['acf_fc_layout'] ?? '') === $target_layout) {
					$title = wp_strip_all_tags($sec['section_title'] ?? '');
					$subtitle = $sec['subtitle'] ?? '';
					break;
				}
			}
		}
	}

	$pt_obj = get_post_type_object($post_type);

	// Fallbacks if ACF is empty
	if (empty($title)) {
		$title = $pt_obj ? $pt_obj->labels->singular_name : $post_type;
	}

	if (empty($subtitle) && $pt_obj && !empty($pt_obj->description)) {
		$subtitle = $pt_obj->description;
	}

	$cache[$post_type] = [
		'title' => $title,
		'subtitle' => $subtitle,
	];

	return $cache[$post_type];
}

/**
 * DYNAMIC TAXONOMY LABELS ENGINE
 * Uses hardcoded labels for core taxonomies (event, government_entity, private_entity, international_entity),
 * and dynamically fetches titles/subtitles from Homepage ACF for all others.
 */
function get_dynamic_taxonomy_labels(string $taxonomy): array
{
	// Static cache prevents multiple database lookups per page load
	static $cache = [];

	if (isset($cache[$taxonomy])) {
		return $cache[$taxonomy];
	}

	// Hardcoded overrides
	$hardcoded_map = [
		'government_entity' => [
			'title' => __('Saudi Government Entities', 'hello-elementor-child'),
			'subtitle' => __('Sort content by government entity', 'hello-elementor-child'),
		],
		'private_entity' => [
			'title' => __('Private Sector', 'hello-elementor-child'),
			'subtitle' => __('Sort content by private sector', 'hello-elementor-child'),
		],
		'event' => [
			'title' => __('Events', 'hello-elementor-child'),
			'subtitle' => __('Sort content by event', 'hello-elementor-child'),
		],
		'international_entity' => [
			'title' => __('International Entities', 'hello-elementor-child'),
			'subtitle' => __('Sort content by international entity', 'hello-elementor-child'),
		],
	];

	if (isset($hardcoded_map[$taxonomy])) {
		$cache[$taxonomy] = $hardcoded_map[$taxonomy];
		return $cache[$taxonomy];
	}

	$title = '';
	$subtitle = '';

	// Map remaining taxonomies to their exact ACF Flexible Content layout names
	$layout_map = [
		'speaker_influencer' => 'speakers_section',
		'geographic' => 'geographic_section',
	];

	$target_layout = $layout_map[$taxonomy] ?? '';
	$front_page_id = get_option('page_on_front');

	if ($target_layout && $front_page_id) {
		$sections = get_field('department_sections', $front_page_id);
		if (is_array($sections)) {
			foreach ($sections as $sec) {
				if (($sec['acf_fc_layout'] ?? '') === $target_layout) {
					$title = wp_strip_all_tags($sec['section_title'] ?? '');
					$subtitle = $sec['subtitle'] ?? '';
					break;
				}
			}
		}
	}

	// Fallback to standard WP taxonomy labels if ACF is empty
	if (empty($title)) {
		$tax_obj = get_taxonomy($taxonomy);
		$title = $tax_obj ? $tax_obj->labels->singular_name : $taxonomy;
	}

	$cache[$taxonomy] = [
		'title' => $title,
		'subtitle' => $subtitle,
	];

	return $cache[$taxonomy];
}

/**
 * Clean up legacy WordPress captions and hardcoded image dimensions globally.
 */
add_filter('the_content', function ($content) {
	// 1. Completely remove the old caption shortcode, keeping only the image and text to make it flexible/responsive
	$content = preg_replace('/\[caption[^\]]*\](<img[^>]+>)(.*?)\[\/caption\]/is', '<div class="my-8">$1<p class="text-center text-sm text-gray-500 mt-2">$2</p></div>', $content);

	// 2. Remove the hardcoded width and height attributes directly from the img tags
	$content = preg_replace('/(<img[^>]+)(width|height)="\d*"\s?/i', '$1', $content);

	// 3. Remove the inline width styles forced by WordPress captions
	$content = preg_replace('/style="[^"]*width:\s*\d+px;?[^"]*"/', '', $content);

	return $content;
}, 20);


/**
 * -------------------------------------------------
 * 1. CACHE-SAFE POST VIEWS TRACKER (REST API)
 * -------------------------------------------------
 */
add_action('rest_api_init', function () {
	register_rest_route('newspapersite/v1', '/track-view/(?P<id>\d+)', [
		'methods' => 'POST',
		'callback' => 'newspapersite_track_post_view_api',
		'permission_callback' => '__return_true',
	]);
});

function newspapersite_track_post_view_api($request)
{
	$post_id = (int) $request['id'];

	if (!$post_id || get_post_status($post_id) !== 'publish') {
		return new WP_Error('invalid_post', 'Invalid Post ID', ['status' => 404]);
	}

	// Basic bot filtering
	$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
	if (preg_match('/bot|crawl|slurp|spider|mediapartners|facebookexternalhit/i', $user_agent)) {
		return rest_ensure_response(['success' => false, 'reason' => 'bot']);
	}

	$count = (int) get_post_meta($post_id, 'post_views_count', true);
	$new_count = $count + 1;
	update_post_meta($post_id, 'post_views_count', $new_count);

	return rest_ensure_response(['success' => true, 'views' => $new_count]);
}

/**
 * -------------------------------------------------
 * 2. FRONTEND SCRIPT (loaded via wp_footer)
 * -------------------------------------------------
 */
add_action('wp_footer', function () {
	if (!is_singular()) {
		return;
	}

	$post_id = get_queried_object_id();
	?>
	<script>
		document.addEventListener("DOMContentLoaded", function () {
			const postId = <?php echo (int) $post_id; ?>;
			const sessionKey = 'viewed_post_' + postId;

			if (!sessionStorage.getItem(sessionKey) && !/bot|crawl|spider|robot/i.test(navigator.userAgent)) {
				fetch('<?php echo esc_url(rest_url('newspapersite/v1/track-view/' . $post_id)); ?>', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' }
				})
					.then(response => response.json())
					.then(result => {
						if (result.success) {
							sessionStorage.setItem(sessionKey, '1');
						}
					})
					.catch(() => { });
			}
		});
	</script>
	<?php
});

/**
 * -------------------------------------------------
 * 3. ADMIN UI: READ-ONLY META BOX
 * -------------------------------------------------
 */
add_action('add_meta_boxes', function () {
	$post_types = ['post', 'infographic', 'interview', 'video', 'podcast', 'program'];

	foreach ($post_types as $post_type) {
		add_meta_box(
			'post_view_count',
			__('Post Views', 'hello-elementor-child'),
			function ($post) {
				$count = (int) get_post_meta($post->ID, 'post_views_count', true);
				echo '<p style="font-size: 24px; font-weight: 600; margin: 8px 0; color: #2271b1;">' . esc_html(number_format_i18n($count)) . '</p>';
				echo '<p class="description">' . esc_html__('Total unique session views by real users.', 'hello-elementor-child') . '</p>';
			},
			$post_type,
			'side',
			'high'
		);
	}
});

/**
 * -------------------------------------------------
 * 4. ADMIN UI: POST LIST COLUMNS + SORTING
 * -------------------------------------------------
 */
$target_cpts = ['post', 'infographic', 'interview', 'video', 'podcast', 'program'];

foreach ($target_cpts as $cpt) {
	add_filter("manage_{$cpt}_posts_columns", function ($columns) {
		$columns['post_views'] = __('Views', 'hello-elementor-child');
		return $columns;
	});

	add_action("manage_{$cpt}_posts_custom_column", function ($column, $post_id) {
		if ($column === 'post_views') {
			$count = (int) get_post_meta($post_id, 'post_views_count', true);
			echo esc_html(number_format_i18n($count));
		}
	}, 10, 2);

	add_filter("manage_edit-{$cpt}_sortable_columns", function ($columns) {
		$columns['post_views'] = 'post_views_count';
		return $columns;
	});
}

add_action('pre_get_posts', function ($query) {
	if (!is_admin() || !$query->is_main_query()) {
		return;
	}

	if ($query->get('orderby') === 'post_views_count') {
		$query->set('meta_key', 'post_views_count');
		$query->set('orderby', 'meta_value_num');
	}
});

/**
 * Shortcode to display a WordPress menu as plain horizontal links.
 * Usage: [plain_menu name="Footer Menu"] or [plain_menu location="footer"]
 */
add_shortcode('plain_menu', function ($atts) {
	$atts = shortcode_atts([
		'name' => '',
		'location' => '',
		'class' => '',
	], $atts, 'plain_menu');

	$args = [
		'echo' => false,
		'container' => 'nav',
		'container_class' => 'plain-links-nav ' . esc_attr($atts['class']),
		'menu_class' => 'plain-links-list',
		'fallback_cb' => false,
		'depth' => 1, // Single-level flat links only
	];

	if (!empty($atts['name'])) {
		$args['menu'] = $atts['name'];
	} elseif (!empty($atts['location'])) {
		$args['theme_location'] = $atts['location'];
	}

	$html = wp_nav_menu($args);

	return $html ?: '';
});

/**
 * Disable Rank Math Virtual Robots.txt
 */
add_filter('rank_math/tools/robots_txt', '__return_false');

/**
 * Share image (og:image / twitter:image) when Rank Math found none:
 * the term's ACF image on term archives, the first gallery photo on posts without a featured image.
 */
function add_share_image_fallback($image): void
{
	if ($image->has_images()) {
		return;
	}

	$image_id = 0;
	if (is_tax()) {
		$term = get_queried_object();
		// 'logo' first: program series keep an old taxonomy_image value from before that field was removed.
		foreach (['logo', 'taxonomy_image', 'department_logo', 'image', 'photo'] as $field) {
			$value = get_field($field, $term, false);
			if ($image_id = (int) (is_array($value) ? ($value['ID'] ?? 0) : $value)) {
				break;
			}
		}
	} elseif (is_singular()) {
		$gallery = (array) get_field('gallery', get_queried_object_id(), false);
		$image_id = (int) ($gallery[0] ?? 0);
	}

	// add_image(), not add_image_by_id(): Rank Math drops images under 200px, and entity logos are often smaller.
	$src = $image_id ? wp_get_attachment_image_src($image_id, 'full') : false;
	if ($src) {
		$image->add_image([
			'id'     => $image_id,
			'url'    => $src[0],
			'width'  => $src[1],
			'height' => $src[2],
			'type'   => get_post_mime_type($image_id),
			'alt'    => get_post_meta($image_id, '_wp_attachment_image_alt', true) ?: single_term_title('', false) ?: get_the_title(),
		]);
	}
}
add_action('rank_math/opengraph/facebook/add_additional_images', 'add_share_image_fallback');
add_action('rank_math/opengraph/twitter/add_additional_images', 'add_share_image_fallback');


/**
 * Admin terms list: show ACF detailed_description instead of native Description.
 */
add_action('admin_init', function () {
	$taxonomies = get_taxonomies(['public' => true], 'names');

	// Optional: only your custom taxonomies
	// $taxonomies = [ 'department', 'government_entity', 'private_entity', 'speaker_influencer', 'geographic', 'program_series', 'event' ];

	foreach ($taxonomies as $taxonomy) {
		if (array_key_exists($taxonomy, car_directory_taxonomies())) {
			continue; // car directory terms show their imported description
		}
		add_filter("manage_edit-{$taxonomy}_columns", 'hello_replace_term_description_column');
		add_filter("manage_{$taxonomy}_custom_column", 'hello_render_term_detailed_description_column', 10, 3);
	}
});

/**
 * Replace core "description" column with detailed_description.
 *
 * @param array $columns
 * @return array
 */
function hello_replace_term_description_column(array $columns): array
{
	$out = [];

	foreach ($columns as $key => $label) {
		if ($key === 'description') {
			$out['detailed_description'] = __('Detailed Description', 'hello-elementor-child');
			continue;
		}
		// Drop a duplicate ACF auto-column if present
		if ($key === 'detailed_description' && isset($out['detailed_description'])) {
			continue;
		}
		$out[$key] = $label;
	}

	// If core description was already removed, still ensure our column exists
	if (!isset($out['detailed_description'])) {
		// Insert before slug when possible
		$with = [];
		foreach ($out as $key => $label) {
			if ($key === 'slug') {
				$with['detailed_description'] = __('Detailed Description', 'hello-elementor-child');
			}
			$with[$key] = $label;
		}
		$out = $with;
		if (!isset($out['detailed_description'])) {
			$out['detailed_description'] = __('Detailed Description', 'hello-elementor-child');
		}
	}

	return $out;
}

/**
 * Render ACF detailed_description in the admin terms table.
 *
 * @param string $content
 * @param string $column_name
 * @param int    $term_id
 * @return string
 */
function hello_render_term_detailed_description_column($content, $column_name, $term_id)
{
	if ($column_name !== 'detailed_description') {
		return $content;
	}

	$term = get_term((int) $term_id);
	if (!$term instanceof WP_Term || is_wp_error($term)) {
		return '—';
	}

	$acf_key = $term->taxonomy . '_' . $term->term_id;
	$text = get_field('detailed_description', $acf_key);

	if ($text === null || $text === false || $text === '') {
		$text = get_field('detailed_description', $term);
	}

	if (empty($text)) {
		return '—';
	}

	$plain = wp_strip_all_tags((string) $text);
	$plain = preg_replace('/\s+/u', ' ', $plain);
	$plain = trim($plain);

	if ($plain === '') {
		return '—';
	}

	// Short preview in the list table
	return esc_html(wp_html_excerpt($plain, 120, '…'));
}


/**
 * Admin posts list: Department column (+ Program Series on program).
 */
add_action('init', function () {
	$post_types = function_exists('get_content_post_types')
		? get_content_post_types()
		: ['post', 'program', 'interview', 'infographic', 'video', 'podcast'];

	foreach ($post_types as $post_type) {
		add_filter("manage_{$post_type}_posts_columns", 'hello_admin_posts_taxonomy_columns');
		add_action("manage_{$post_type}_posts_custom_column", 'hello_admin_posts_taxonomy_column_content', 10, 2);
	}
}, 20);

/**
 * @param array $columns
 * @return array
 */
function hello_admin_posts_taxonomy_columns(array $columns): array
{
	$new = [];

	foreach ($columns as $key => $label) {
		$new[$key] = $label;

		// Insert after title
		if ($key === 'title') {
			$new['tax_department'] = __('Department', 'hello-elementor-child');

			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if ($screen && $screen->post_type === 'program') {
				$new['tax_program_series'] = __('Program Series', 'hello-elementor-child');
			}
		}
	}

	// Fallback if title column missing
	if (!isset($new['tax_department'])) {
		$new['tax_department'] = __('Department', 'hello-elementor-child');
	}

	return $new;
}

/**
 * @param string $column
 * @param int    $post_id
 */
function hello_admin_posts_taxonomy_column_content(string $column, int $post_id): void
{
	if ($column === 'tax_department') {
		echo hello_admin_format_post_terms($post_id, 'department');
		return;
	}

	if ($column === 'tax_program_series') {
		echo hello_admin_format_post_terms($post_id, 'program_series');
	}
}

/**
 * Linked term names for a post + taxonomy (admin list).
 */
function hello_admin_format_post_terms(int $post_id, string $taxonomy): string
{
	$terms = get_the_terms($post_id, $taxonomy);

	if (empty($terms) || is_wp_error($terms)) {
		return '—';
	}

	$links = [];
	foreach ($terms as $term) {
		$url = add_query_arg(
			[
				$taxonomy => $term->slug,
				'post_type' => get_post_type($post_id),
			],
			admin_url('edit.php')
		);

		// Prefer native filter URL when taxonomy is registered for this post type
		$filter_url = admin_url(
			'edit.php?post_type=' . rawurlencode((string) get_post_type($post_id))
			. '&' . rawurlencode($taxonomy) . '=' . rawurlencode($term->slug)
		);

		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url($filter_url),
			esc_html($term->name)
		);
	}

	return implode(', ', $links);
}

/**
 * AJAX: Cars directory filter
 */
add_action('wp_ajax_cars_filter', 'cars_ajax_filter');
add_action('wp_ajax_nopriv_cars_filter', 'cars_ajax_filter');

function cars_ajax_filter()
{
	check_ajax_referer('cars_filter_nonce', 'nonce');

	// Force the correct base URL (never trust the AJAX request URL)
	$base_url = isset($_POST['base_url'])
		? esc_url_raw(wp_unslash($_POST['base_url']))
		: get_cars_filter_base_url();

	// Put received filters into $_GET so existing helpers work
	$filters = isset($_POST['filters']) && is_array($_POST['filters']) ? wp_unslash($_POST['filters']) : [];
	$_GET = array_merge($_GET, $filters);

	$state = get_car_filter_state();
	$query = query_cars_directory([
		'posts_per_page' => min(48, max(1, absint($_POST['per_page'] ?? 0) ?: CAR_FILTER_PER_PAGE)),
		'paged' => $state['paged'] ?: 1,
	]);

	$ctx = [
		'state' => $state,
		'base_url' => $base_url,   // ← use the real one
		'query' => $query,
	];

	ob_start();
	get_template_part('template-parts/cars/filter', 'chips', $ctx);
	$chips_html = ob_get_clean();

	ob_start();
	get_template_part('template-parts/cars/results', null, $ctx);
	$results_html = ob_get_clean();

	wp_send_json_success([
		'chips' => $chips_html,
		'results' => $results_html,
	]);
}


//  Disable WordPress 404 text-slug guessing completely
add_filter( 'do_redirect_guess_404_permalink', '__return_false' );