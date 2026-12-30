<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\HtmlHelpers::sanitizeTextContent
 * @phpIni pcre.jit=0
 */

use Latte\Runtime\HtmlHelpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


Assert::same('', HtmlHelpers::sanitizeTextContent('', 'title'));
Assert::same('a &lt;/title> &lt;/TITLE x', HtmlHelpers::sanitizeTextContent('a </title> </TITLE x', 'title'));
Assert::same('&lt;/title>', HtmlHelpers::sanitizeTextContent('</title>', 'Title'));
Assert::same('<title> </textarea> < /title </titl', HtmlHelpers::sanitizeTextContent('<title> </textarea> < /title </titl', 'title'));

// invalid UTF-8
Assert::same("\xE3\x80 &lt;/title", HtmlHelpers::sanitizeTextContent("\xE3\x80 </title", 'title'));


test('long content', function () {
	assertFast(function () {
		foreach (['<', '</', '</textare', '</TEXTARE', "<\n/TEXTAREA"] as $s) {
			$s = str_repeat($s, 100_000);
			Assert::true(HtmlHelpers::sanitizeTextContent($s, 'textarea') === $s);
		}
		Assert::true(
			HtmlHelpers::sanitizeTextContent(str_repeat('</TEXTAREA', 100_000), 'textarea') === str_repeat('&lt;/TEXTAREA', 100_000),
		);
	});
});
