<?php
/**
 * Car edit forms in wp-admin: the currency of a price is never fixed by the form.
 *
 *  - The currency dropdown lists car_currencies() (inc/cars/helpers.php), and the value the car already has is
 *    always one of the options: saving the form can no longer change a car's currency by itself.
 *  - The amount fields carry no fixed currency sign; the dropdown next to them says which one it is.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Amount fields of the car and model-year groups (acf-json): price, price-table rows, lowest / highest price. */
const CAR_AMOUNT_FIELD_KEYS = [
    'field_f22a7b6688d8f', // car: price
    'field_655c4defeb844', // car: price table row
    'field_a6ada55ae7f23', // model year: lowest price
    'field_480c9e3d202ab', // model year: highest price
    'field_726e8e1633acc', // model year: price table row
];

add_filter('acf/prepare_field/name=price_currency', function ($field) {
    if (!is_array($field)) {
        return $field;
    }
    $choices = [];
    foreach (car_currencies() as $code => $currency) {
        $choices[$code] = $currency['label'];
    }
    $stored = is_scalar($field['value'] ?? null) ? trim((string) $field['value']) : '';
    if ($stored === '') {
        $field['value'] = CAR_BASE_CURRENCY;
    } elseif (!isset($choices[$stored])) {
        $choices[$stored] = $stored; // a code the table does not know yet: keep it, never replace it silently
    }
    $field['choices'] = $choices;
    $field['allow_null'] = 0;
    return $field;
});

add_filter('acf/prepare_field/type=number', function ($field) {
    if (is_array($field) && in_array($field['key'] ?? '', CAR_AMOUNT_FIELD_KEYS, true)) {
        $field['append'] = '';
    }
    return $field;
});
