<?php

/**
 * Footer branding block for Elementor shortcode.
 */
function render_department_footer_branding(): string
{
    $context = get_context_department();
    $fallback = get_fallback_department();
    $primary = $context instanceof WP_Term ? $context : $fallback;

    $label = get_department_field_with_fallback('footer_label', $context);
    if (is_department_field_empty($label) && $primary instanceof WP_Term) {
        $label = $primary->name;
    }

    $logo = get_department_field_with_fallback('footer_logo', $context);
    if (is_department_field_empty($logo)) {
        $logo = get_department_field_with_fallback('department_logo', $context);
    }

    $social = get_department_field_with_fallback('social_links', $context);

    $logo_id = 0;
    if (is_array($logo) && !empty($logo['ID'])) {
        $logo_id = (int) $logo['ID'];
    } elseif (is_numeric($logo)) {
        $logo_id = (int) $logo;
    }

    ob_start();
    ?>
    <div class="department-footer-branding text-start">
        <?php if (!is_department_field_empty($label)): ?>
            <h3 class="text-lg font-bold text-white mb-3">
                <?php echo esc_html($label); ?>
            </h3>
        <?php endif; ?>

        <?php if ($logo_id): ?>
            <div class="mb-4">
                <?php
                echo wp_get_attachment_image($logo_id, 'medium', false, [
                    'class' => 'h-12 w-auto object-contain',
                ]);
                ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Contact info field as HTML: one escaped line per line of the field. A phone number gets dir="ltr" so its
 * "+" stays in front of the digits inside right-to-left text.
 */
function format_footer_contact_info(string $text): string
{
    $lines = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $lines[] = preg_replace('/\+?\d[\d\s\-]{6,}\d/u', '<span dir="ltr">$0</span>', esc_html($line));
    }

    return implode('<br>', $lines);
}

/**
 * Footer social icons, then the contact info under them, for Elementor shortcode.
 */
function render_department_footer_social(): string
{
    $context = get_context_department();
    $social = get_department_field_with_fallback('social_links', $context);
    $has_social = !empty($social) && is_array($social);

    $contact = get_department_field_with_fallback('contact_info', $context);
    $contact = is_string($contact) ? format_footer_contact_info($contact) : '';

    if (!$has_social && $contact === '') {
        return '';
    }

    ob_start();
    ?>
    <div class="department-footer-social">
        <?php if ($has_social): ?>
            <p class="text-sm font-semibold text-white mb-3">
                <?php esc_html_e('Follow us', 'hello-elementor-child'); ?>
            </p>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($social as $row):
                    $url = $row['link'] ?? '';
                    $platform = $row['platform'] ?? 'fas fa-globe';
                    if (!$url) {
                        continue;
                    }
                    ?>
                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"
                        class="w-10 h-10 inline-flex items-center justify-center rounded-full bg-white text-gray-800 hover:bg-gray-900 hover:text-white transition-colors duration-300 shadow-sm">
                        <i class="<?php echo esc_attr($platform); ?>"></i>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($contact !== ''): ?>
            <p class="text-sm font-semibold text-white mb-3<?php echo $has_social ? ' mt-6' : ''; ?>">
                <?php esc_html_e('Contact us', 'hello-elementor-child'); ?>
            </p>
            <div class="text-sm text-white/80 leading-relaxed">
                <?php echo $contact; // Escaped line by line in format_footer_contact_info(). ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Copyright line under the footer columns ("© <year> <site name>. All rights reserved.") for an Elementor
 * shortcode widget. The year is the current one in the site's timezone.
 */
function render_site_copyright(): string
{
    $text = sprintf(
        /* translators: 1: current year, 2: site name. */
        __('© %1$s %2$s. All rights reserved.', 'hello-elementor-child'),
        wp_date('Y'),
        get_bloginfo('name')
    );

    return '<p class="site-copyright m-0 border-t border-white/15 py-5 text-center text-sm text-balance text-white/80">' . esc_html($text) . '</p>';
}

add_shortcode('department_footer_branding', static function () {
    return render_department_footer_branding();
});

add_shortcode('department_footer_social', static function () {
    return render_department_footer_social();
});

add_shortcode('site_copyright', static function () {
    return render_site_copyright();
});