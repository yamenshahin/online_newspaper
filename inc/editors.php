<?php
/**
 * Editors (taxonomy `post_editor`): the byline of single views and the newsroom's own editor.
 *
 * Most items carry no editor. They are credited to the newsroom, which is an editor like the others: the
 * Editors term named TEAM_EDITOR_NAME. Its name is printed wherever an item without an editor shows one, and its
 * page (taxonomy-post_editor.php) lists those items beside the ones given to it by hand. Until that term is added
 * in the dashboard, items without an editor show "Tafaol Saudi" as plain text and nothing here changes a query.
 */

/**
 * Name of the Editors term that stands for the newsroom. The term is found by this name, so renaming it in the
 * dashboard unlinks it: rename it here too.
 */
const TEAM_EDITOR_NAME = 'فريق تفاعل السعودية';

/** The newsroom's editor term, or null while it has not been added. */
function get_team_editor(): ?WP_Term
{
    static $team = false;
    if (!taxonomy_exists('post_editor')) {
        return null; // too early in the request: do not remember this answer
    }
    if ($team === false) {
        $term = get_term_by('name', TEAM_EDITOR_NAME, 'post_editor');
        $team = $term instanceof WP_Term ? $term : null;
    }
    return $team;
}

function is_team_editor(WP_Term $term): bool
{
    $team = get_team_editor();
    return $team && $term->taxonomy === $team->taxonomy && (int) $term->term_id === (int) $team->term_id;
}

/** Name printed for an item without an editor. */
function get_team_editor_name(): string
{
    $team = get_team_editor();
    return $team ? $team->name : __('Tafaol Saudi', 'hello-elementor-child');
}

/**
 * Byline of a single view: the item's first Editor term, or the newsroom's editor for an item without one,
 * linked to the editor's page (taxonomy-post_editor.php). Plain text while there is no term to link to, or while
 * editor pages are switched off (the taxonomy's "publicly queryable" setting in ACF).
 */
function render_post_byline($post = null): void
{
    $post = get_post($post);
    if (!$post) {
        return;
    }

    $editors = get_the_terms($post->ID, 'post_editor');
    $editor = (!empty($editors) && !is_wp_error($editors)) ? reset($editors) : get_team_editor();
    if (!$editor instanceof WP_Term || $editor->name === '') {
        echo '<span>' . esc_html__('Tafaol Saudi', 'hello-elementor-child') . '</span>';
        return;
    }

    $url = is_taxonomy_viewable('post_editor') ? get_term_link($editor) : '';
    if ($url === '' || is_wp_error($url)) {
        echo '<span>' . esc_html($editor->name) . '</span>';
        return;
    }

    echo '<a href="' . esc_url($url) . '" class="text-gray-500 hover:text-primary transition-colors">' . esc_html($editor->name) . '</a>';
}

// ---------------------------------------------------------------------------
// The newsroom's editor also stands for the items without an editor
// ---------------------------------------------------------------------------

/**
 * A filter on the newsroom's editor also takes the items without an editor, in every query of the public site:
 * the sections of its page and of a department filtered by it, the "More" lists, the term archive itself.
 * The dashboard keeps the exact filter.
 *
 * The clauses are rewritten on `parse_tax_query`, where WordPress has gathered them from `tax_query` and from
 * the ?post_editor= query variable alike. That action also runs earlier, while the query is parsed and its flags
 * are set: a rewrite there would hide the clause from is_tax(), so it waits for the run that builds the SQL,
 * which `pre_get_posts` announces.
 */
function mark_query_for_team_editor_scope(WP_Query $query): void
{
    $query->team_editor_scope_pending = !$query->is_singular; // singular queries never build a tax query
}
add_action('pre_get_posts', 'mark_query_for_team_editor_scope', 1);

function include_uncredited_items_in_team_editor_queries(WP_Query $query): void
{
    if (empty($query->team_editor_scope_pending)) {
        return;
    }
    $query->team_editor_scope_pending = false;

    if ((is_admin() && !wp_doing_ajax()) || !$query->tax_query instanceof WP_Tax_Query || empty($query->tax_query->queries)) {
        return;
    }
    $team = get_team_editor();
    if (!$team) {
        return;
    }

    $changed = false;
    $queries = widen_team_editor_clauses($query->tax_query->queries, $team, $changed);
    if ($changed) {
        $query->tax_query = new WP_Tax_Query($queries);
    }
}
add_action('parse_tax_query', 'include_uncredited_items_in_team_editor_queries');

/**
 * Replaces each clause that asks for the newsroom's editor by "(that editor OR no editor at all)", at any depth.
 *
 * A clause for that one term gets the operator AND: for a single term it means the same as IN, and WordPress
 * writes it as a subquery, where IN inside an OR joins every term of every post (150 ms against 190 ms for the
 * newest posts out of 20,000). Its field and terms stay as they came, so the queried term of an archive is
 * found as before.
 *
 * @param array $queries Clauses as WP_Tax_Query keeps them (WP_Tax_Query::$queries).
 * @param bool  $changed Set to true when a clause was replaced.
 */
function widen_team_editor_clauses(array $queries, WP_Term $team, bool &$changed): array
{
    $no_editor = ['taxonomy' => $team->taxonomy, 'operator' => 'NOT EXISTS'];

    foreach ($queries as $key => $clause) {
        if ($key === 'relation' || !is_array($clause)) {
            continue;
        }
        if (!isset($clause['taxonomy'])) { // a nested group
            $queries[$key] = widen_team_editor_clauses($clause, $team, $changed);
            continue;
        }
        if (!is_team_editor_clause($clause, $team)) {
            continue;
        }
        if (count((array) $clause['terms']) === 1) {
            $clause['operator'] = 'AND';
            $clause['include_children'] = false; // AND counts the terms: a child term would never match
        }
        $queries[$key] = ['relation' => 'OR', $clause, $no_editor];
        $changed = true;
    }

    return $queries;
}

/** Whether a tax query clause asks for items of the newsroom's editor (by id, slug or name). */
function is_team_editor_clause(array $clause, WP_Term $team): bool
{
    if (($clause['taxonomy'] ?? '') !== $team->taxonomy || !in_array(strtoupper($clause['operator'] ?? 'IN'), ['IN', 'AND'], true)) {
        return false;
    }

    foreach ((array) ($clause['terms'] ?? []) as $value) {
        switch ($clause['field'] ?? 'term_id') {
            case 'slug':
                // Stored slugs are percent-encoded; a slug from the address bar arrives decoded.
                $matches = sanitize_title((string) $value) === $team->slug;
                break;
            case 'name':
                $matches = (string) $value === $team->name;
                break;
            case 'term_taxonomy_id':
                $matches = (int) $value === (int) $team->term_taxonomy_id;
                break;
            default:
                $matches = (int) $value === (int) $team->term_id;
        }
        if ($matches) {
            return true;
        }
    }
    return false;
}

/**
 * The newsroom's editor is what an item without an editor gets, so there is nothing to tick: it is left out of
 * the Editors box on the edit screen and in Quick Edit ("All Editors", "Most Used" and the parent list alike).
 * It stays on the Editors screen itself, where its profile is filled in, and a post's own editors are listed
 * as they are.
 */
function hide_team_editor_from_editor_boxes(array $args, $taxonomies): array
{
    static $resolving = false; // finding the term runs a term query, which comes back through this filter

    if ($resolving || !is_admin() || (array) $taxonomies !== ['post_editor'] || !empty($args['object_ids']) || !empty($args['include'])) {
        return $args;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->base, ['post', 'edit'], true)) {
        return $args;
    }

    $resolving = true;
    $team = get_team_editor();
    $resolving = false;

    if ($team) {
        $args['exclude'] = array_merge(wp_parse_id_list($args['exclude'] ?? []), [(int) $team->term_id]);
    }
    return $args;
}
add_filter('get_terms_args', 'hide_team_editor_from_editor_boxes', 10, 2);

/**
 * Departments holding items of the newsroom's editor (its own and the ones without an editor), sorted by name:
 * what get_departments_for_filter_term() returns for the other terms. That function lists the ids of a term's
 * items first, which here would be most of the site, so this asks each department whether it has one such item.
 *
 * @return WP_Term[]
 */
function get_team_editor_departments(WP_Term $team): array
{
    global $wpdb;

    $post_types = get_content_post_types();
    $params = array_merge($post_types, [(int) $team->term_taxonomy_id, $team->taxonomy]);
    $sql = "
        SELECT dt.term_id
        FROM {$wpdb->term_taxonomy} dt
        WHERE dt.taxonomy = 'department'
          AND EXISTS (
            SELECT 1
            FROM {$wpdb->term_relationships} dr
            INNER JOIN {$wpdb->posts} p ON p.ID = dr.object_id
            WHERE dr.term_taxonomy_id = dt.term_taxonomy_id
              AND p.post_status = 'publish'
              AND p.post_type IN (" . implode(',', array_fill(0, count($post_types), '%s')) . ")
              AND (
                EXISTS (
                    SELECT 1 FROM {$wpdb->term_relationships} er
                    WHERE er.object_id = p.ID AND er.term_taxonomy_id = %d
                )
                OR NOT EXISTS (
                    SELECT 1 FROM {$wpdb->term_relationships} er
                    INNER JOIN {$wpdb->term_taxonomy} et ON et.term_taxonomy_id = er.term_taxonomy_id
                    WHERE er.object_id = p.ID AND et.taxonomy = %s
                )
              )
          )
    ";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are built above.
    $dept_ids = $wpdb->get_col($wpdb->prepare($sql, $params));

    $departments = [];
    foreach ($dept_ids as $dept_id) {
        $department = get_term((int) $dept_id, 'department');
        if ($department instanceof WP_Term) {
            $departments[] = $department;
        }
    }
    usort($departments, static fn(WP_Term $a, WP_Term $b): int => strcasecmp($a->name, $b->name));

    return $departments;
}
