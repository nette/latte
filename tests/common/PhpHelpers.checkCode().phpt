<?php declare(strict_types=1);

/**
 * Test: Latte\Compiler\PhpHelpers::checkCode()
 */

use Latte\Compiler\PhpHelpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function check(string $code): void
{
	PhpHelpers::checkCode(PHP_BINARY, $code, 'template');
}


Assert::noError(fn() => check('<?php echo 1;'));
Assert::noError(fn() => check('<?php function f($a = 1, $b) {}')); // only deprecated

$e = Assert::exception(
	fn() => check("<?php\nunset(\$this);"),
	Latte\CompileException::class,
	'Error in generated code: Cannot unset $this (on line 2)',
);
Assert::same("<?php\nunset(\$this);", $e->sourceCode);
Assert::same('template', $e->sourceName);

Assert::exception(
	fn() => check('<?php echo <b>;'),
	Latte\CompileException::class,
	'Error in generated code: Parse error: syntax error, unexpected token "<" (on line 1)',
);

Assert::exception(
	fn() => check("<?php\nfunction f(\$a = 1, \$b) {}\nunset(\$this);"),
	Latte\CompileException::class,
	'Error in generated code: Cannot unset $this (on line 3)',
);

Assert::exception(
	fn() => @PhpHelpers::checkCode(__DIR__ . '/missing-php', '', 'template'), // @ PHP warns that the binary does not exist
	Latte\CompileException::class,
	'Unable to check that the generated PHP is correct.',
);
