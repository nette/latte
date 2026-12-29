<?php declare(strict_types=1);

/**
 * Test: Latte\Engine::enablePhpLinter()
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();
$template = '{if $a[]}{/if}'; // fatal error in PHP

$latte->enablePhpLinter(PHP_BINARY);
Assert::exception(
	fn() => $latte->compile($template),
	Latte\CompileException::class,
	'Error in template: Cannot use [] for reading (on line 1 at column 1)',
);

$latte->enablePhpLinter(null);
Assert::noError(fn() => $latte->compile($template));

Assert::exception(
	fn() => $latte->enablePhpLinter(''),
	LogicException::class,
	'Path to the PHP binary cannot be empty.',
);
