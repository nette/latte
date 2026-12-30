<?php declare(strict_types=1);

/**
 * Test: <script> and <style> inside <svg> and <math>, whose content the browser parses as markup.
 */

use Latte\Loaders\StringLoader;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $template, string $x, array $templates = []): string
{
	$latte = createLatte();
	$latte->setLoader(new StringLoader(['main' => $template] + $templates));
	return $latte->renderToString('main', ['x' => $x]);
}


/** The browser must read exactly the $code from the element and find no other element. */
function assertCode(string $code, string $html, string $element = 'script'): void
{
	if (class_exists(Dom\HTMLDocument::class)) {
		$doc = Dom\HTMLDocument::createFromString("<!doctype html><body>$html<p>end</p>", LIBXML_NOERROR);
		Assert::same($code, $doc->getElementsByTagName($element)->item(0)->textContent);
		Assert::same(0, $doc->getElementsByTagName('img')->length);
		Assert::same('BODY', $doc->getElementsByTagName('p')->item(0)->parentNode->nodeName);
	}
}


const Code = 'if (a < b && c > 0) { s = "<img src=x>&amp;</script>"; }';
const Encoded = 'if (a &lt; b &amp;&amp; c &gt; 0) { s = "&lt;img src=x&gt;&amp;amp;&lt;/script&gt;"; }';


test('value', function () {
	foreach (['svg', 'math'] as $parent) {
		foreach (['<img src=x>', '&quot;;alert(1)//', '</script><img src=x>', ']]><img src=x>'] as $x) {
			$html = render("<$parent><script>a = {\$x}</script></$parent>", $x);
			assertCode('a = ' . Latte\Runtime\Helpers::escapeJs($x), $html);
			$html = render("<$parent><script><![CDATA[a = {\$x}]]></script></$parent>", $x);
			assertCode('a = ' . Latte\Runtime\Helpers::escapeJs($x), $html);
			$html = render("<$parent><style>a { content: '{\$x}' }</style></$parent>", $x);
			assertCode("a { content: '" . Latte\Runtime\Helpers::escapeCss($x) . "' }", $html, 'style');
		}
	}
});


test('code printed by |noescape', function () {
	Assert::same('<svg><script>' . Encoded . '</script></svg>', $html = render('<svg><script>{$x|noescape}</script></svg>', Code));
	assertCode(Code, $html);

	$html = render('<svg><g><style>{$x|noescape}</style></g></svg>', 'a > b::after { content: "<img src=x>" }');
	assertCode('a > b::after { content: "<img src=x>" }', $html, 'style');

	$html = render('<math><script>{$x|noescape}</script></math>', Code);
	assertCode(Code, $html);
});


test('code in CDATA', function () {
	$html = render('<svg><script><![CDATA[{$x|noescape}]]></script></svg>', Code);
	Assert::same('<svg><script><![CDATA[' . Code . ']]></script></svg>', $html);
	assertCode(Code, $html);

	$html = render('<svg><script><![CDATA[{$x|noescape}]]></script></svg>', 'a[b[0]]>1; "<img src=x>"');
	assertCode('a[b[0]]>1; "<img src=x>"', $html);
});


test('value and code in CDATA stay in the section', function () {
	$x = ']]><img src=x>';
	$files = ['js' => '{contentType javascript}a[b[0]]>1; "<img src=x>"', 'csv' => 'a'];
	assertCode('a,' . $x, render('<svg><script type="text/csv"><![CDATA[a,{$x}]]></script></svg>', $x));
	assertCode('a,' . $x, render('<svg><script type="text/csv"><![CDATA[a,{$x|noescape}]]></script></svg>', $x));
	assertCode('a[b[0]]>1; "<img src=x>"', render('<svg><script><![CDATA[{include file js}]]></script></svg>', $x, $files));
	assertCode("//\n$x\n//", render("<svg><script>//<![CDATA[\n{\$x|noescape}\n//]]></script></svg>", $x));
	assertCode("/**/ $x /**/", render('<svg><style>/*<![CDATA[*/ {$x|noescape} /*]]>*/</style></svg>', $x), 'style');
});


test('end of the CDATA section composed of several parts', function () {
	$render = function (string $template, ...$params): string {
		$latte = createLatte();
		$latte->setLoader(new StringLoader);
		return $latte->renderToString($template, $params);
	};
	$parts = ['a]]', '><img src=x>', 'a]', ']><img src=x>', ']', '>', ''];
	foreach ($parts as $a) {
		foreach ($parts as $b) {
			$html = $render('<svg><script type="text/csv"><![CDATA[{$a}{$b}]]></script></svg>', a: $a, b: $b);
			assertCode($a . $b, $html);
			$html = $render('<svg><script><![CDATA[a]{$a|noescape}]{$b|noescape}>]]></script></svg>', a: $a, b: $b);
			assertCode("a]$a]$b>", $html);
			$html = $render('<svg><script><![CDATA[{$a}{$b|noescape}]]></script></svg>', a: [[$a]], b: $b);
			assertCode(Latte\Runtime\Helpers::escapeJs([[$a]]) . $b, $html);
			$html = $render('<svg><style><![CDATA[{$a}{$b|noescape}]]></style></svg>', a: $a, b: $b);
			assertCode(Latte\Runtime\Helpers::escapeCss($a) . $b, $html, 'style');
		}
	}
});


test('CDATA section inside a tag', function () {
	$x = 'a && "<img src=x>"';
	assertCode($x, render('<svg><style>{block a}<![CDATA[{$x|noescape}]]>{/block}</style></svg>', $x), 'style');
	assertCode($x, render('<svg><script>{if $x}<![CDATA[{$x|noescape}]]>{else}<![CDATA[]]>{/if}</script></svg>', $x));
	assertCode("/* a */ $x", render('<svg><script>/* a */ <![CDATA[{$x|noescape}]]></script></svg>', $x));
	assertCode("//><!--\n$x\n//--><!", render("<svg><script><!--//--><![CDATA[//><!--\n{\$x|noescape}\n//--><!]]></script></svg>", $x));

	foreach ([
		'{if $x}a]]>{/if}{$x}', '{if $x}a{/if}{$x}]]>{$x}', '{if $x}{$x}]]>{$x}{/if}', '{foreach [1, 2] as $i}{$x}]]>{/foreach}',
	] as $template) {
		$html = render('<svg><script type="text/csv"><![CDATA[' . $template . '</script></svg>', $x);
		if (class_exists(Dom\HTMLDocument::class)) {
			Assert::null(Dom\HTMLDocument::createFromString("<!doctype html><body>$html", LIBXML_NOERROR)->querySelector('img'), $template);
		}
	}
	$html = render('<svg><script type="text/csv">{if !$x}<![CDATA[{/if}{$x}]]></script></svg>', $x);
	assertCode("$x]]>", $html);
});


test('print outside of the CDATA section', function () {
	$x = '<img src=x>';
	assertCode($x . 'a', render('<svg><script>{$x|noescape}<![CDATA[a]]></script></svg>', $x));
	assertCode($x . 'a', render('<svg><script type="text/csv">{$x}<![CDATA[a]]></script></svg>', $x));
	assertCode('a' . $x, render('<svg><script><![CDATA[a]]>{$x|noescape}</script></svg>', $x));
});


test('code shared by CDATA, <script> in SVG and HTML', function () {
	$define = '{define c}1 ]]> 0{$x|noescape}{/define}';
	$x = ' && "<img src=x>" ]]> 1';
	$code = '1 ]]> 0' . $x;
	$cdata = '<svg><script><![CDATA[{include c}]]></script></svg>';
	assertCode($code, render("<svg><script>{include c}</script></svg><svg><style></style></svg>{* *}<script>$define</script>", $x));
	assertCode($code, render("$cdata<script>$define</script>", $x));
	assertCode('1 && 2', render("$cdata<svg><script>{define c}1 &amp;&amp; 2{/define}</script></svg>", $x));

	$define = '<svg><script><![CDATA[{define c}{$x|noescape}{/define}]]></script></svg>';
	Assert::contains("<script>$x</script><svg>", render("<script>{include c}</script>$define", $x));
	assertCode($x, render("<svg><script>{include c}</script></svg>$define", $x));
});


test('data block', function () {
	$html = render('<svg><script type="text/csv">{$x}</script></svg>', 'a,<img src=x>,&amp;');
	Assert::same('<svg><script type="text/csv">a,&lt;img src=x&gt;,&amp;amp;</script></svg>', $html);
	assertCode('a,<img src=x>,&amp;', $html);

	$html = render('<svg><script type="text/csv">{$x|noescape}</script></svg>', 'a,<img src=x>');
	assertCode('a,<img src=x>', $html);
});


test('expression is converted to string as a whole', function () {
	$latte = createLatte();
	$latte->setLoader(new StringLoader);
	foreach (['script type="text/csv"', 'script', 'style'] as $tag) {
		$end = strtok($tag, ' ');
		foreach (['{$x ?? 5|noescape}' => '5', '{$x + 1|noescape}' => '1', '{$x ?? 5}' => '5', '{$x + 1}' => '1'] as $print => $expected) {
			Assert::same("<svg><$tag>$expected</$end></svg>", $latte->renderToString("<svg><$tag>$print</$end></svg>", ['x' => null]));
		}
	}
});


test('included code', function () {
	$js = ['js' => '{contentType javascript}if (a < 1) { b = {$x} }', 'text' => '{contentType text}{$x|noescape}'];
	$html = render('<svg><script>{include file js}</script></svg>', '<img src=x>', $js);
	assertCode('if (a < 1) { b = ' . Latte\Runtime\Helpers::escapeJs('<img src=x>') . ' }', $html);

	$html = render('<svg><script>a = {include file text}</script></svg>', '<img src=x>', $js);
	assertCode('a = ' . Latte\Runtime\Helpers::escapeJs('<img src=x>'), $html);

	$html = render('<svg><script>{include b}</script></svg><script>{define b}if (a < 1) {}{/define}</script>', '');
	assertCode('if (a < 1) {}', $html);

	Assert::same(
		'<svg><script></script></svg><script>if (a < 1) { b = "\u003C" }</script>',
		render('<svg><script>{define b}if (a &lt; 1) { b = {$x} }{/define}</script></svg><script>{include b}</script>', '<'),
	);
	Assert::same(
		'<svg><style></style></svg><style>a > b {}</style>',
		render('<svg><style>{define b}a > b {}{/define}</style></svg><style>{include b}</style>', ''),
	);
	Assert::same(
		'<svg><script type="text/csv"></script></svg><script type="text/csv">a,<</script>',
		render('<svg><script type="text/csv">{define b}a,{$x}{/define}</script></svg><script type="text/csv">{include b}</script>', '<'),
	);
});


test('captured code', function () {
	Assert::same(
		'<svg><style>a &gt; b</style></svg>',
		render('<svg><style>{capture $c|trim} a > b {/capture}{$c|noescape}</style></svg>', ''),
	);
});


test('HTML in <script>', function () {
	Assert::same(
		'<svg><script type="text/html"><b title="&quot; onclick=&quot;x">&lt;</b></script></svg>',
		render('<svg><script type="text/html"><b title="{$x}">{="<"}</b></script></svg>', '" onclick="x'),
	);
});


test('HTML inside SVG and MathML', function () {
	foreach ([
		'svg' => ['foreignObject', 'desc', 'title', 'g><foreignObject><div'],
		'math' => ['mi', 'mo', 'mn', 'ms', 'mtext', 'mrow><mtext><b'],
	] as $parent => $elements) {
		foreach ($elements as $element) {
			$end = implode('></', array_reverse(explode('><', $element)));
			Assert::same(
				"<$parent><$element><script>a < 1 && <\\/script></script></$end></$parent>",
				render("<$parent><$element><script>{\$x|noescape}</script></$end></$parent>", 'a < 1 && </script>'),
			);
		}
	}
	Assert::same('<svg></svg><script>a < 1</script>', render('<svg></svg><script>{$x|noescape}</script>', 'a < 1'));
});


test('elements that do not lead back to HTML', function () {
	foreach ([
		'math' => ['annotation-xml', 'foreignObject', 'desc', 'title', 'mi><mglyph', 'mi><malignmark', 'mtext><svg', 'annotation-xml><svg'],
		'svg' => ['mi', 'mtext', 'annotation-xml', 'desc><math', 'foreignObject><svg'],
	] as $parent => $elements) {
		foreach ($elements as $element) {
			$end = implode('></', array_reverse(explode('><', $element)));
			$html = render("<$parent><$element><script type=\"text/csv\">{\$x}</script></$end></$parent>", 'a,<img src=x>,&amp;');
			Assert::contains('a,&lt;img src=x&gt;,&amp;amp;', $html);
			assertCode('a,<img src=x>,&amp;', $html);
		}
	}
});
