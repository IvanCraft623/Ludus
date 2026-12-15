<?php

// Same rules as the library, without its license header: the examples are meant to be copied.
$rules = (require __DIR__ . '/../.php-cs-fixer.php')->getRules();
unset($rules['header_comment']);

return (new PhpCsFixer\Config)
	->setRiskyAllowed(true)
	->setRules($rules)
	->setFinder(PhpCsFixer\Finder::create()->in(__DIR__)->exclude('vendor'))
	->setIndent("\t")
	->setLineEnding("\n")
	->setUsingCache(false);
