<?php declare(strict_types=1);

use Latte\Compiler\{TagLexer, TagParser};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function parseExpression(string $code): array
{
	$parser = new TagParser((new TagLexer)->tokenize($code));
	return [exportAST($parser->parseExpression()), $parser->stream->peek()->text];
}


test('expression ends before the token that does not belong to it', function () {
	foreach ([
		'$a|filter' => ['$a', '|'],
		'$a as $b' => ['$a', 'as'],
		'$a, $b' => ['$a', ','],
		'1 + 2 * $a)' => ['1 + 2 * $a', ')'],
		'f(1, [2, 3]) $b' => ['f(1, [2, 3])', '$b'],
		'[[$a, $b], [$c]] = $d|filter' => ['[[$a, $b], [$c]] = $d', '|'],
	] as $code => [$expression, $next]) {
		Assert::same([parseExpression($expression)[0], $next], parseExpression($code));
	}
});


test('deprecation is triggered once', function () {
	Assert::error(
		fn() => parseExpression('FOO|filter'),
		E_USER_DEPRECATED,
		"Using unqualified constant 'FOO' is deprecated. Use '\\FOO' with a leading backslash on line 1 at column 1",
	);
});


test('unexpected token inside the expression', function () {
	Assert::exception(fn() => parseExpression('(1|2'), Latte\CompileException::class, 'Unexpected end (on line 1 at column 5)');
	Assert::exception(fn() => parseExpression('(1 $a)'), Latte\CompileException::class, "Unexpected '\$a' (on line 1 at column 4)");
	Assert::exception(fn() => parseExpression('1 + |filter'), Latte\CompileException::class, "Unexpected '|' (on line 1 at column 5)");
});
