<?php declare(strict_types=1);

/**
 * Test: content of <script> with data cannot end the element
 */

use Latte\Runtime\Html;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $template, mixed ...$params): string
{
	return createLatte()->renderToString($template, $params);
}


test('end tag composed of several outputs', function () {
	Assert::same(
		'<script type="text/csv"><\/script><img></script>',
		render('<script type="text/csv">{$a}{$b}</script>', a: '</scr', b: 'ipt><img>'),
	);
	Assert::same(
		'<script type="text/csv"><\/script><img></script>',
		render('<script type="text/csv">{$a}{$b}{$c}</script>', a: '<', b: '/', c: 'script><img>'),
	);
	Assert::same(
		'<script type="text/csv"><\/script><img></script>',
		render('<script type="text/csv">{$a|noescape}{$b|noescape}</script>', a: '</scr', b: 'ipt><img>'),
	);
	Assert::same(
		'<script type="text/html"><\/script><img></script>',
		render('<script type="text/html">{$a}{$b}</script>', a: new Html('</scr'), b: new Html('ipt><img>')),
	);
});


test('end tag composed of template and output', function () {
	Assert::same(
		'<script type="application/xml"><\/script><img>></script>',
		render('<script type="application/xml"></{$a}></script>', a: 'script><img>'),
	);
	Assert::same(
		'<script type="text/csv"><\/script><img></script>',
		render('<script type="text/csv">{foreach $a as $x}{$x}{/foreach}</script>', a: ['</s', 'cript><img>']),
	);
});


test('<script> in a comment', function () {
	Assert::same(
		'<script type="text/csv"><!--<\script></script>',
		render('<script type="text/csv">{$a}</script>', a: '<!--<script>'),
	);
	Assert::same(
		'<script type="text/csv"><!--<\script></script>',
		render('<script type="text/csv">{$a}{$b}</script>', a: '<!--<scr', b: 'ipt>'),
	);
});


test('content is kept', function () {
	Assert::same(
		'<script type="image/svg+xml"><svg><style>a</style><script href="a"/></svg></script>',
		render('<script type="image/svg+xml"><svg><style>{$a}</style><script href="{$a}"/></svg></script>', a: 'a'),
	);
	Assert::same(
		'<script type="text/csv">a<</script>',
		render('<script type="text/csv">{$a}{$b}</script>', a: 'a', b: '<'),
	);
});


test('exception inside and n:tag-if', function () {
	$level = ob_get_level();
	Assert::exception(
		fn() => render('<script type="text/csv">{$a}{=$b()}</script>', a: 'a', b: fn() => throw new Exception('failed')),
		Exception::class,
		'failed',
	);
	Assert::same($level, ob_get_level());

	Assert::same(
		'a<script type="text/csv">1</script><script type="text/csv">2</script>',
		render('a{foreach [1, 2, 3] as $i}<script type="text/csv" n:if="$i < 3">{$i}{breakIf $i === 2}</script>{/foreach}'),
	);
});
