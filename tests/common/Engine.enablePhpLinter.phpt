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
	'Error in generated code: Cannot use [] for reading%a%',
);

$latte->enablePhpLinter(null);
Assert::noError(fn() => $latte->compile($template));

Assert::exception(
	fn() => $latte->enablePhpLinter(''),
	LogicException::class,
	'Path to the PHP binary cannot be empty.',
);
