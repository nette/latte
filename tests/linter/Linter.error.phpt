<?php declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

if (str_contains(PHP_BINARY, 'phpdbg')) {
	Tester\Environment::skip('Is not compatible with phpdbg');
}


$latte = createLatte();
$latte->enablePhpLinter(PHP_BINARY);

Assert::exception(
	fn() => $latte->compile('{= [&$x] = []}'),
	Latte\CompileException::class,
	'Error in template: Cannot assign %a% (on line 1 at column 1)',
);
