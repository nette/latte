<?php declare(strict_types=1);

/**
 * Test: JavaScript in HTML
 */

use Latte\Runtime\Html;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

Assert::match(
	'<script></script> <div></div>',
	$latte->renderToString('<script /> <div />'),
);

Assert::match(
	'<script>"\u003C\u003E"</script>',
	$latte->renderToString('<script>{="<>"}</script>'),
);

Assert::match(
	'<script>"\u003C/" "]]\u003E" "\u003C!" </script>',
	$latte->renderToString('<script>{="</"} {="]]>"} {="<!"} </script>'),
);

Assert::match(
	'<script></script>&lt;&gt;',
	$latte->renderToString('<script></script>{="<>"}'),
);

Assert::match(
	'<script>123</script>',
	$latte->renderToString('<script>{=123}</script>'),
);

Assert::match(
	'<script>[1,2,3]</script>',
	$latte->renderToString('<script>{=[1,2,3]}</script>'),
);

Assert::exception(
	fn() => $latte->compile('<script>"{=123|noescape}"</script>'),
	Latte\CompileException::class,
	'Do not place print statement {...} inside quotes in JavaScript (on line 1 at column 10)',
);

Assert::exception(
	fn() => $latte->compile('<script> "{$var}" </script>'),
	Latte\CompileException::class,
	'Do not place print statement {...} inside quotes in JavaScript (on line 1 at column 11)',
);

Assert::exception(
	fn() => $latte->compile("<script> '{\$var}' </script>"),
	Latte\CompileException::class,
	'Do not place print statement {...} inside quotes in JavaScript (on line 1 at column 11)',
);

// Test that PrintNode with following non-quote text is allowed
Assert::noError(
	fn() => $latte->compile('<script>{=$foo}test</script>'),
);

// Test that quotes in other contexts (not script tags) are allowed
Assert::noError(
	fn() => $latte->compile('<div>{=$foo}"test"</div>'),
);

Assert::match(
	'<script id="&lt;&gt;"></script>',
	$latte->renderToString('<script id="{="<>"}"></script>'),
);

Assert::match(
	'<script type="TEXT/X-JAVASCRIPT">"\u003C\u003E"</script>',
	$latte->renderToString('<script type="TEXT/X-JAVASCRIPT">{="<>"}</script>'),
);

Assert::match(
	'<script type="module">"\u003C\u003E"</script>',
	$latte->renderToString('<script type="module">{="<>"}</script>'),
);

Assert::match( // GDPR usage, see #282
	'<script type="text/plain">"\u003C\u003E"</script>',
	$latte->renderToString('<script type="text/plain">{="<>"}</script>'),
);

Assert::match(
	'<script type="application/json">{ foo:"\u003C\u003E" }</script>',
	$latte->renderToString('<script type="application/json">{ foo:{="<>"} }</script>'),
);

Assert::match(
	'<script type="application/ld+json">{ foo:"\u003C\u003E" }</script>',
	$latte->renderToString('<script type="application/ld+json">{ foo:{="<>"} }</script>'),
);

Assert::match(
	'<script type="importmap">{ foo:"\u003C\u003E" }</script>',
	$latte->renderToString('<script type="importmap">{ foo:{="<>"} }</script>'),
);

Assert::match(
	'<script type="">{ foo:"\u003C\u003E" }</script>',
	$latte->renderToString('<script type="">{ foo:{="<>"} }</script>'),
);

Assert::match(
	'<script type>{ foo:"\u003C\u003E" }</script>',
	$latte->renderToString('<script type>{ foo:{="<>"} }</script>'),
);

// whitespace around type is ignored like in browsers
Assert::match(
	'<script type=" text/javascript ">"\u003C\u003E"</script>',
	$latte->renderToString('<script type=" text/javascript ">{="<>"}</script>'),
);

// dynamic type attribute is treated as JavaScript
Assert::match(
	'<script type="text/javascript">"\u003C\u003E"</script>',
	$latte->renderToString('<script type="{$type}">{="<>"}</script>', ['type' => 'text/javascript']),
);

Assert::match(
	'<script type="a-b">"\u003C\u003E"</script>',
	$latte->renderToString('<script type="a-{$x}">{="<>"}</script>', ['x' => 'b']),
);

// trim inside <script>
Assert::match(
	'<script>123;</script>',
	$latte->renderToString('<script>{block|trim}  123;  {/block}</script>'),
);

Assert::match(
	'<script> "\u003Cdiv title=\u0027\u003C/script\u003E\u0027\u003E\u003C/div\u003E" </script>',
	$latte->renderToString(
		'<script> {$foo} </script>',
		['foo' => new Html("<div title='</script>'></div>")],
	),
);


// attributes
Assert::match(
	'<div onclick="&quot;\u003C\u003E&quot;"></div>',
	$latte->renderToString('<div onclick="{="<>"}"></div>'),
);

Assert::match(
	'<div onclick="[1,2,3]"></div>',
	$latte->renderToString('<div onclick="{=[1,2,3]}"></div>'),
);

// no escape
Assert::match(
	'<script><\/script></script>',
	$latte->renderToString('<script>{="</script>"|noescape}</script>'),
);
