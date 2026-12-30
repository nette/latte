<?php declare(strict_types=1);

/**
 * Test: Latte\Essential\Filters and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

use Latte\ContentType;
use Latte\Essential\Filters;
use Latte\Runtime\FilterInfo;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('run of spaces inside the string', function () {
	$s = 'a' . str_repeat(' ', 50_000) . 'a';
	assertFast(fn() => Assert::same($s, Filters::trim(new FilterInfo(ContentType::Text), " $s ")));
});


test('elements without the end tag', function () {
	$s = str_repeat('<textarea> </pre>', 20_000);
	assertFast(fn() => Assert::same("\t$s", Filters::indent(new FilterInfo(ContentType::Html), $s)));
});


test('run of newlines at the end', function () {
	$s = 'a' . str_repeat("\n", 30_000);
	assertFast(fn() => Assert::same("\t$s", Filters::indent(new FilterInfo(ContentType::Text), $s)));
	assertFast(fn() => Assert::same("\t$s", Filters::indent(new FilterInfo(ContentType::Html), $s)));
});
