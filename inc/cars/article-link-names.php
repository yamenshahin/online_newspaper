<?php
/**
 * Names the article matcher (inc/cars/article-links.php) cannot read from the car directory itself.
 * Keys are car_make slugs of makes. Spellings are written the way articles write them; case, hamzas,
 * tashkeel and punctuation do not matter (both sides are normalised before comparing).
 *
 * A make is already known by its directory name (Arabic part and Latin part) and by its slug.
 */

if (!defined('ABSPATH')) {
    exit;
}

return [
    // Other spellings of a make that articles use.
    'spellings' => [
        'tesla' => ['تسلا'],
        'chevrolet' => ['شيفروليه', 'شيفروليت', 'شفروليت', 'شيفرولية'],
        'porsche' => ['بورشه'],
        'volkswagen' => ['فولكس فاجن', 'فولكسفاجن', 'فولكس فاغن', 'فولكسفاغن', 'فولكس واغن', 'فولكسواجن'],
        'land-rover' => ['لاند روفر', 'رينج روفر', 'رنج روفر', 'range rover'],
        'alfa-romeo' => ['الفا روميو'],
        'mercedes' => ['مرسيدس بنز', 'مرسيدس امج', 'مرسيدس مايباخ'],
        'bugatti' => ['بوغاتي'],
        'lamborghini' => ['لامبورغيني', 'لمبرجيني', 'لمبورجيني'],
        'jaguar' => ['جاغوار', 'جاجوار'],
        'maserati' => ['ماسيراتي', 'مازراتي'],
        'mclaren' => ['ماكلارين'],
        'hyundai' => ['هونداي', 'هيونداى'],
        'lexus' => ['ليكزس', 'لكزز'],
        'mitsubishi' => ['متسوبيشي', 'ميتسوبيشى'],
        'genesis' => ['جينيسس', 'جينسيس', 'جنسيس', 'جينيسيز'],
        'infiniti' => ['انفنيتي', 'انفينتي'],
        'rolls-royce' => ['رولزرويس', 'رولز رويز'],
        'citroen' => ['ستروين'],
        'koenigsegg' => ['كوينيجسيغ', 'كوينيغسيغ'],
        'pagani' => ['باغاني'],
        'acura' => ['اكورا'],
        'ssangyong' => ['سانج يونج', 'سانغ يونغ', 'سانج يونغ'],
        'gac' => ['جي اي سي', 'جي ايه سي'],
        'dongfeng' => ['دونغ فينغ', 'دونج فنج', 'دونغفينغ', 'دونجفينج'],
        'changan' => ['شانغان', 'تشانجان', 'تشانغان'],
        'great-wall' => ['جريت وال', 'غريت وول', 'جرايت وول'],
        'hongqi' => ['هونغ تشي', 'هونج تشي', 'هونغتشي'],
        'lucid-motors' => ['lucid'],
        'lynk-co' => ['لينك اند كو', 'لينك كو'],
        'aurus' => ['اورس', 'اوروس الروسية', 'سيارات اوروس'], // not «اوروس» alone: that is the Lamborghini Urus
        'lada' => ['لادا'],
        'tata' => ['تاتا موتورز'], // not «تاتا» alone: Tata's other companies are in the news too
        'mitsubishi-fuso' => ['فوزو'],
    ],

    // Makes whose directory name is an ordinary word (سير, ميني, تانك, "smart", "man"...).
    // Their directory names count only with one of their own models right after the name, or a car word
    // (شركة، سيارة، سيارات، علامة، مركبة، مركبات) right before it. The spellings listed here always count.
    'ordinary' => [
        'ceer' => ['ceer', 'سير موتورز', 'سير للسيارات'],
        'exeed' => ['exeed'],
        'avatar' => ['avatr'],
        'jeep' => ['jeep'],
        'wey' => ['wey'],
        'baw' => ['baw'],
        'faw' => ['faw'],
        'jac' => ['jac'],
        'baic' => ['baic'],
        'seat' => ['سيات'],
        'man' => ['شاحنات مان'],
        'smart' => [],
        'mini' => ['ميني كوبر', 'mini cooper'],
        'tank' => [],
        'ram' => [],
        'ora' => [],
        'karry' => [],
        'victory' => [],
        'mercury' => [],
        'polaris' => [],
    ],
];
