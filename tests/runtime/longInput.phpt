<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\Filters, HtmlHelpers and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

use Latte\Runtime\{Filters, HtmlHelpers};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('name of a tag in upper case', function () {
	assertFast(function () {
		$n = 200_000;
		Assert::true(Filters::convertJSToHtmlRawText(str_repeat('</SCRIPT', $n)) === str_repeat('<\/SCRIPT', $n));
		Assert::true(Filters::convertJSToHtmlRawText(str_repeat('</STYLE', $n)) === str_repeat('<\/STYLE', $n));
		Assert::true(Filters::convertHtmlToHtmlRawText(str_repeat('</SCRIPT', $n)) === str_repeat('</x-SCRIPT', $n));
		Assert::true(HtmlHelpers::sanitizeDataBlock(str_repeat('</SCRIPT', $n)) === str_repeat('<\/SCRIPT', $n));
		Assert::true(HtmlHelpers::sanitizeDataBlock('<!--' . str_repeat('<SCRIPT', $n)) === '<!--' . str_repeat('<\SCRIPT', $n));
	});
});
