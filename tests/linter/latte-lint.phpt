<?php declare(strict_types=1);

/**
 * Test: latte-lint shows a line only when it belongs to the template.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

if (str_contains(PHP_BINARY, 'phpdbg')) {
	Tester\Environment::skip('Is not compatible with phpdbg');
}


function lint(string $template): string
{
	$file = getTempDir() . '/page.latte';
	file_put_contents($file, $template);
	exec(
		escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../bin/latte-lint') . ' ' . escapeshellarg($file) . ' 2>&1',
		$output,
		$code,
	);
	Assert::same(1, $code);
	return implode("\n", $output);
}


Assert::match(
	"%A%page.latte:3:1    Error in template: Cannot use [] for reading (on line 3 at column 1)\n%A%",
	lint("<p>\n\n{if \$a[]}{/if}\n"),
);

Assert::match(
	"%A%page.latte:2:1    Unexpected tag {unknown} (on line 2 at column 1)\n%A%",
	lint("<p>\n{unknown}\n"),
);

Assert::match( // the expression is on another line of the generated code than the position
	"%A%page.latte    Error in generated code: Cannot use [] for reading (on line %d%)\n%A%",
	lint("<p>\n{= \$a[] . 'x\ny'}\n"),
);
