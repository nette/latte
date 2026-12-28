<?php declare(strict_types=1);

/**
 * Test: content-aware filter returning an HTML object at the end of {block}, {capture} and {include}.
 */

use Latte\Runtime\{FilterInfo, Html};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();
$latte->addFilter('bold', fn(FilterInfo $info, string $s) => new Html("<b>$s</b>"));


test('the object is HTML whatever type the content had', function () use ($latte) {
	Assert::same('<b>text</b>', $latte->renderToString('{block|bold}text{/block}'));
	Assert::same('<b>text</b>', $latte->renderToString('{block x|bold}text{/block}'));
	Assert::same('<b>a &amp; b</b>', $latte->renderToString('{block|stripHtml|bold}a &amp;amp; b{/block}'));
	Assert::same('<b>text</b>', $latte->renderToString('{block|stripHtml|bold|trim}text{/block}'));
	Assert::same('<b>text</b>', $latte->renderToString('{capture $x|bold}text{/capture}{$x}'));
	Assert::same('[<b>text</b>]', $latte->renderToString('[{include x|bold}]{define x}text{/define}'));
});


test('it is converted to the context', function () use ($latte) {
	Assert::same('<p title="a&amp;b"></p>', $latte->renderToString('<p title="{block|bold}a&b{/block}"></p>'));
	Assert::same('<textarea><b>text</b></textarea>', $latte->renderToString('<textarea>{block|bold}text{/block}</textarea>'));
	Assert::same('text', $latte->renderToString('{contentType text}{block|bold}text{/block}'));
});


test('another filter gets it as HTML', function () use ($latte) {
	$latte->addFilter('notice', fn(FilterInfo $info, string $s) => new Html('<b class="notice">' . $s . '</b>'));
	foreach (['notice', 'notice|trim'] as $filters) {
		Assert::same(
			'<iframe srcdoc="&lt;b class=&quot;notice&quot;&gt;text&lt;/b&gt;"></iframe>',
			$latte->renderToString('<iframe srcdoc="{block|' . $filters . '}text{/block}"></iframe>'),
		);
	}
});
