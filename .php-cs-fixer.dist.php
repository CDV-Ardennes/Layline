<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'vendor', 'config/secrets'])
    // Generated, or rewritten as a whole by Flex and importmap:require
    ->notPath(['config/reference.php', 'config/bundles.php', 'importmap.php'])
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        'declare_strict_types' => true,
        'blank_line_after_opening_tag' => false,
    ])
    ->setRiskyAllowed(true)
    ->setFinder($finder)
;
