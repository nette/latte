<?php declare(strict_types=1);

/**
 * Test: content of an element that the browser reads as text cannot end it
 */

use Latte\Loaders\StringLoader;
use Latte\Runtime\Html;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


const Elements = ['textarea', 'title', 'noscript', 'iframe', 'xmp', 'noembed', 'noframes'];


function render(string|array $templates, mixed ...$params): string
{
	$latte = createLatte();
	$latte->setLoader(new StringLoader(is_array($templates) ? $templates : ['main' => $templates]));
	return $latte->renderToString('main', $params);
}


/** The only end tag of the element is the last one. */
function assertClosed(string $element, string $html): void
{
	Assert::same(strlen($html) - strlen("</$element>"), stripos($html, "</$element"), $html);
}


test('value in a comment, attribute and block of data', function () {
	foreach (Elements as $el) {
		foreach ([
			'<!-- {$x} -->',
			'<p><svg><!-- {$x} --></svg></p>',
			'<b data-x={[$x]}></b>',
			'<b x={$x|json}></b>',
			'<b n:attr="data-x => [$x]"></b>',
			'<b title="{$x|noescape}"></b>',
			'<script type="text/csv">{$x}</script>',
			'<svg><script type="text/csv"><![CDATA[{$x}]]></script></svg>',
		] as $content) {
			assertClosed($el, render("<$el>$content</$el>", x: "</$el><img>"));
			assertClosed($el, render("<$el>$content</$el>", x: '</' . strtoupper($el) . '><img>'));
		}
	}

	Assert::same(
		'<textarea><!-- &lt;/textarea><img> --></textarea>',
		render('<textarea><!-- {$x} --></textarea>', x: '</textarea><img>'),
	);
	Assert::same(
		'<noscript><b data-x=\'["&lt;/noscript><img>"]\'></b></noscript>',
		render('<noscript><b data-x={[$x]}></b></noscript>', x: '</noscript><img>'),
	);
});


test('end tag composed of several outputs', function () {
	foreach (Elements as $el) {
		assertClosed($el, render("<$el><!-- {\$a}{\$b} --></$el>", a: '</' . $el[0], b: substr($el, 1) . '><img>'));
		assertClosed($el, render("<$el><!-- {\$a}{\$b}{\$c} --></$el>", a: '<', b: '/', c: "$el><img>"));
		assertClosed($el, render("<$el><!-- <{\$a} --></$el>", a: "/$el><img>"));
		assertClosed($el, render("<$el><!-- </{\$a} --></$el>", a: "$el><img>"));
	}
});


test('content from elsewhere', function () {
	foreach (Elements as $el) {
		$x = "</$el><img>";
		assertClosed($el, strstr(render("{define foo}<!-- {\$x} -->{/define}<$el>{include foo}</$el>", x: $x), "<$el"));
		assertClosed($el, render(['main' => "<$el>{include file part, x: \$x}</$el>", 'part' => '<!-- {$x} -->'], x: $x));
		assertClosed(
			$el,
			render(['main' => '{layout lay}{block foo}<!-- {$x} -->{/block}', 'lay' => "<$el>{block foo}{/block}</$el>"], x: $x),
		);
		assertClosed($el, render("{capture \$c}<!-- {\$x} -->{/capture}<$el>{\$c}</$el>", x: $x));
		assertClosed($el, render("<$el>{\$x}</$el>", x: new Html("<!-- $x -->")));
	}
});


test('content is kept', function () {
	$html = '<noscript><iframe src="/ns.html"></iframe><img alt="a &lt; b"><!-- <b></b> --></noscript>';
	Assert::same($html, render($html));
	Assert::same(
		'<textarea><ul><li>1</li><li>2</li></ul> &lt;b&gt;</textarea>',
		render('<textarea><ul><li n:foreach="[1, 2] as $i">{$i}</li></ul> {="<b>"}</textarea>'),
	);
	Assert::same('<TextArea><!-- a < b --></TextArea>', render('<TextArea><!-- {="a < b"} --></TextArea>'));
	Assert::same('<p><!-- </p></textarea> --></p>', render('<p><!-- {$x} --></p>', x: '</p></textarea>'));
	Assert::same('<title><!-- </title> --></title>', render('{contentType xml}<title><!-- {$x} --></title>', x: '</title>'));
});


test('exception inside and jumps', function () {
	$level = ob_get_level();
	Assert::exception(
		fn() => render('<title>{$a}{=$b()}</title>', a: 'a', b: fn() => throw new Exception('failed')),
		Exception::class,
		'failed',
	);
	Assert::same($level, ob_get_level());

	Assert::same(
		'<title>1</title><title></title>',
		render('{foreach [1, 2, 3] as $i}<title>{breakIf $i === 2}{$i}</title>{/foreach}'),
	);
	Assert::same(
		'failed',
		render('{try}<title>a{rollback}</title>{else}failed{/try}'),
	);
});
