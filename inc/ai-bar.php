<?php
/**
 * "Ask your AI assistant about this story" bar on news articles (single.php, under the date and the byline).
 *
 * Four plain links, one per assistant. Each opens the assistant with a ready prompt: the story's title, its
 * address and a request to sum it up and name the newspaper as the source. The site sends nothing itself and
 * no script is involved: the prompt travels in the link's query string, when a reader clicks.
 *
 * The bar is painted in the department's colour (bg-primary: on an article, --color-primary is its department's).
 * The label on it is white or dark, whichever reads better on that colour.
 *
 * Icons: assets/images/ai/*.svg, one path each, taken from @lobehub/icons-static-svg 1.107.0 (MIT licence) and
 * rewrapped so they take the colour of the text. They are the assistants' own marks.
 */

/**
 * The assistants, in button order: name => [address ending where the encoded prompt goes, icon file name].
 * The Gemini button opens Google's AI Mode (udm=50), a Google address that accepts a prompt.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function get_ai_bar_assistants(): array
{
    return [
        'ChatGPT' => ['https://chatgpt.com/?hints=search&q=', 'chatgpt'],
        'Gemini' => ['https://www.google.com/search?udm=50&aep=11&q=', 'gemini'],
        'Claude' => ['https://claude.ai/new?q=', 'claude'],
        'Grok' => ['https://grok.com/?q=', 'grok'],
    ];
}

/** The prompt handed to the assistant: where the story is, then what to do with it. */
function get_ai_bar_prompt(WP_Post $post): string
{
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    $title = html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    /* translators: %s: site name */
    $opening = sprintf(__('Read this story from %s and discuss it with me:', 'hello-elementor-child'), $site);
    /* translators: 1: site name, 2: site domain */
    $request = sprintf(__('Sum up its main points, then explain its background and what it means for the reader. Name %1$s (%2$s) as the source when you cite it.', 'hello-elementor-child'), $site, $host);

    return $opening . "\n«" . $title . "»\n" . get_permalink($post) . "\n\n" . $request;
}

/**
 * Text class that reads on a background of the given colour: white where white reaches a contrast of 4.5,
 * otherwise white or near-black, whichever contrasts more (a pale department colour gets dark text).
 * No colour (the theme's default green) or an unknown format: white.
 */
function get_text_class_on_color(string $hex): string
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
        return 'text-white';
    }

    $luminance = 0.0;
    foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
        $channel = hexdec(substr($hex, $i * 2, 2)) / 255;
        $luminance += $weight * ($channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4);
    }
    $on_white = 1.05 / ($luminance + 0.05);
    $on_dark = ($luminance + 0.05) / 0.061; // against text-gray-900

    return ($on_white >= 4.5 || $on_white >= $on_dark) ? 'text-white' : 'text-gray-900';
}

/** Prints the bar for a published news post; nothing for other content or for a draft no assistant can open. */
function render_ai_bar($post = null): void
{
    $post = get_post($post);
    if (!$post || 'post' !== $post->post_type || 'publish' !== $post->post_status) {
        return;
    }

    $prompt = rawurlencode(get_ai_bar_prompt($post));
    $label = __('Ask your AI assistant about this story', 'hello-elementor-child');
    $label_class = get_text_class_on_color(get_department_theme_color());
    $icons_dir = get_stylesheet_directory() . '/assets/images/ai/';
    ?>
    <aside aria-label="<?php echo esc_attr($label); ?>"
        class="mt-6 mx-auto max-w-2xl flex flex-col md:flex-row items-center justify-center md:justify-between gap-3 rounded-2xl bg-primary px-2 md:px-4 py-3">
        <span class="text-sm font-bold <?php echo esc_attr($label_class); ?>"><?php echo esc_html($label); ?></span>
        <?php // Tight sides and gaps on a phone: the four pills stay on one row down to a 360 px screen. ?>
        <div class="flex flex-wrap items-center justify-center gap-1 sm:gap-2">
            <?php
            // esc_attr(), not esc_url(): esc_url() drops the prompt's line breaks (%0A), and the address would run
            // into the next sentence. Safe here: a fixed https address above plus a percent-encoded prompt.
            foreach (get_ai_bar_assistants() as $name => [$address, $icon]):
                $icon_path = $icons_dir . $icon . '.svg';
                ?>
                <a href="<?php echo esc_attr($address . $prompt); ?>" target="_blank" rel="nofollow noopener noreferrer"
                    class="inline-flex items-center gap-1 h-8 px-2 md:px-4 rounded-full bg-white text-xs font-semibold text-gray-700 shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all duration-300">
                    <?php
                    if (is_readable($icon_path)) {
                        echo file_get_contents($icon_path); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the theme's own one-path SVG
                    }
                    ?>
                    <span><?php echo esc_html($name); ?></span>
                    <span class="sr-only"><?php esc_html_e('(opens in a new window)', 'hello-elementor-child'); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </aside>
    <?php
}
