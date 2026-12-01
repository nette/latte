<?php declare(strict_types=1);

/**
 * Test: filters |escapeHtml, |escapeJs, |escapeXml, |escapeCss, |escapeICal and |escapeHtmlComment
 * convert trusted content like a print into their content type.
 */

use Latte\Runtime\{TrustedCss, TrustedHtml, TrustedJavaScript, TrustedXml};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = new Latte\Engine;
$nette = Nette\Utils\Html::el('b')->setText('a & b');


test('|escapeHtml', function () use ($latte, $nette) {
	Assert::same('&lt;b&gt;', $latte->invokeFilter('escapeHtml', ['<b>']));
	Assert::same('<b>', $latte->invokeFilter('escapeHtml', [new TrustedHtml('<b>')]));
	Assert::same('<b>a &amp; b</b>', $latte->invokeFilter('escapeHtml', [$nette]));
	Assert::same('a &lt; b', $latte->invokeFilter('escapeHtml', [new TrustedJavaScript('a < b')]));
});


test('|escapeJs', function () use ($latte) {
	Assert::same('"<b>"', $latte->invokeFilter('escapeJs', ['<b>']));
	Assert::same('[1,"<\/b>"]', $latte->invokeFilter('escapeJs', [[1, '</b>']]));
	Assert::same('"<b>"', $latte->invokeFilter('escapeJs', [new TrustedHtml('<b>')]));
	Assert::same('a < b', $latte->invokeFilter('escapeJs', [new TrustedJavaScript('a < b')]));
	Assert::exception(
		fn() => $latte->invokeFilter('escapeJs', [new TrustedCss('a {}')]),
		Latte\RuntimeException::class,
		'Cannot print Latte\Runtime\TrustedCss in context JS, content type CSS cannot be converted to it.',
	);
});


test('|escapeXml', function () use ($latte, $nette) {
	Assert::same('&lt;b/&gt;', $latte->invokeFilter('escapeXml', ['<b/>']));
	Assert::same('<b/>', $latte->invokeFilter('escapeXml', [new TrustedXml('<b/>')]));
	Assert::same('<b/>', $latte->invokeFilter('escapeXml', [new TrustedHtml('<b/>')]));
	Assert::same('&lt;b&gt;a &amp;amp; b&lt;/b&gt;', $latte->invokeFilter('escapeXml', [$nette])); // a plain string in XML
});


test('|escapeCss', function () use ($latte) {
	Assert::same('a \{\}', $latte->invokeFilter('escapeCss', ['a {}']));
	Assert::same('a {}', $latte->invokeFilter('escapeCss', [new TrustedCss('a {}')]));
	Assert::exception(
		fn() => $latte->invokeFilter('escapeCss', [new TrustedJavaScript('a')]),
		Latte\RuntimeException::class,
		'Cannot print Latte\Runtime\TrustedJavaScript in context CSS, content type JS cannot be converted to it.',
	);
	Assert::error(
		fn() => Assert::same('\<b\>', $latte->invokeFilter('escapeCss', [new TrustedHtml('<b>')])),
		E_USER_DEPRECATED,
		'Printing Latte\Runtime\TrustedHtml in context CSS is deprecated, it will throw an exception because content type HTML cannot be converted to it.',
	);
});


test('|escapeICal', function () use ($latte) {
	Assert::same('a\;b', $latte->invokeFilter('escapeICal', ['a;b']));
	Assert::exception(
		fn() => $latte->invokeFilter('escapeICal', [new TrustedXml('<a/>')]),
		Latte\RuntimeException::class,
		'Cannot print Latte\Runtime\TrustedXml in context ICAL, content type XML cannot be converted to it.',
	);
	Assert::error(
		fn() => Assert::same('a\;b', $latte->invokeFilter('escapeICal', [new TrustedHtml('a;b')])),
		E_USER_DEPRECATED,
		'Printing Latte\Runtime\TrustedHtml in context ICAL is deprecated, it will throw an exception because content type HTML cannot be converted to it.',
	);
});


test('|escapeHtmlComment', function () use ($latte) {
	Assert::same(' - - >', $latte->invokeFilter('escapeHtmlComment', ['-->']));
	Assert::same('<b>- - ', $latte->invokeFilter('escapeHtmlComment', [new TrustedHtml('<b>--')]));
	Assert::same('a - -  b', $latte->invokeFilter('escapeHtmlComment', [new TrustedJavaScript('a -- b')]));
});
