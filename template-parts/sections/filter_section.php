<?php
/**
 * Flexible Content: filter_section
 * Combined government + private entity browser.
 */
$department = $args['department'] ?? null;

get_template_part('template-parts/entities/entity-browse-section', null, ['department' => $department]);
