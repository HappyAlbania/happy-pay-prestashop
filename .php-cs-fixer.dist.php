<?php
/**
 * PrestaShop's coding standard, the same rules as prestashop/php-dev-tools.
 */
return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        'blank_line_after_opening_tag' => false,
        'cast_spaces' => ['space' => 'single'],
        'concat_space' => ['spacing' => 'one'],
        'error_suppression' => ['mute_deprecation_error' => false, 'noise_remaining_usages' => false],
        'function_to_constant' => false,
        'no_alias_functions' => false,
        'no_superfluous_phpdoc_tags' => false,
        'non_printable_character' => true,
        'phpdoc_align' => ['align' => 'left'],
        'phpdoc_summary' => false,
        'protected_to_private' => false,
        'psr_autoloading' => false,
        'self_accessor' => false,
        'visibility_required' => ['elements' => ['property', 'method']],
        'yoda_style' => false,
    ])
    ->setFinder(PhpCsFixer\Finder::create()->in(__DIR__))
    ->setRiskyAllowed(true)
    ->setUsingCache(false);
