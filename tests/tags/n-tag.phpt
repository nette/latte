<?php declare(strict_types=1);

/**
 * n:tag
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

Assert::match(
	'<span>Content</span>',
	$latte->renderToString('<div n:tag="span">Content</div>'),
);


Assert::match(
	'<span></span>',
	$latte->renderToString('<DIV n:tag="span"></DIV>'),
);


Assert::match(
	<<<'XX'
			<h1
		class="a" title="b">
				<h2></h2>
			</h1>
		XX,
	$latte->renderToString(
		<<<'XX'
				<div
			class="a" n:tag="h1" title="b">
					<div n:tag="h2"></div
				>
				</div>
			XX,
	),
);


Assert::match(
	'<br class="a" title="b">',
	$latte->renderToString('<img class="a" n:tag="br" title="b">'),
);


Assert::match(
	'<br/>',
	$latte->renderToString('<img n:tag="br"/>'),
);


Assert::match(
	'<script/>',
	$latte->renderToString('{contentType xml}<img n:tag="script"/>'),
);


// no change
Assert::match(
	'<img/>',
	$latte->renderToString('<img n:tag="null"/>'),
);


Assert::match(
	<<<'XX'
		%A%
				$ʟ_tag = '';
				$ʟ_tmp = LR\HtmlHelpers::validateTagChange('h' . 1, 'div') /* pos 1:57 */;
				$ʟ_tag = '</' . $ʟ_tmp . '>' . $ʟ_tag;
				echo '<', $ʟ_tmp;
				echo ' class="bar" ';
				if (isset($id)) /* pos 1:18 */ {
					echo 'id="content"';
				}

				echo '>';
				$ʟ_tags[0] = $ʟ_tag;
				echo $ʟ_tags[0];
		%A%
		XX,
	$latte->compile('<div class="bar" {ifset $id}id="content"{/ifset} n:tag="h . 1"></div>'),
);


Assert::match(
	<<<'XX'
		%A%
				$ʟ_tmp = LR\HtmlHelpers::validateTagChange('b' . 'r', 'img') /* pos 1:25 */;
				echo '<', $ʟ_tmp;
				echo ' class="bar"></img>';
		%A%
		XX,
	$latte->compile('<img class="bar" n:tag="b . r"></img>'),
);


Assert::exception(
	fn() => $latte->compile('<div n:tag/>'),
	Latte\CompileException::class,
	'Missing arguments in n:tag (on line 1 at column 6)',
);


Assert::exception(
	fn() => $latte->compile('<div n:inner-tag/>'),
	Latte\CompileException::class,
	'Unexpected attribute n:inner-tag, did you mean n:inner-try? (on line 1 at column 6)',
);


Assert::exception(
	fn() => $latte->renderToString('<div n:tag="1"></div>'),
	Latte\RuntimeException::class,
	'Tag name must be string, int given',
);


Assert::exception(
	fn() => $latte->compile('<script n:tag="foo"></script>'),
	Latte\CompileException::class,
	'Attribute n:tag is not allowed in <script> or <style> (on line 1 at column 9)',
);


Assert::exception(
	fn() => $latte->compile('<STYLE n:tag="foo"></STYLE>'),
	Latte\CompileException::class,
	'Attribute n:tag is not allowed in <script> or <style> (on line 1 at column 8)',
);


Assert::exception(
	fn() => $latte->renderToString('<div n:tag="\'SCRIPT\'"></div>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <SCRIPT>',
);


Assert::exception(
	fn() => $latte->renderToString('<div n:tag="style"></div>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <style>',
);


Assert::exception(
	fn() => $latte->renderToString('<textarea n:tag="div"></textarea>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <div>',
);

Assert::exception(
	fn() => $latte->renderToString('<div n:tag="textarea"></div>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <textarea>',
);

Assert::exception(
	fn() => $latte->renderToString('<textarea n:tag="title"></textarea>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <title>',
);

Assert::exception(
	fn() => $latte->renderToString('<{$tag}></{$tag}>', ['tag' => 'noscript']),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <noscript>',
);

Assert::same('<Title></Title>', $latte->renderToString('<title n:tag="Title"></title>'));


// elements whose attributes or content are escaped by their name
foreach ([
	'<div n:tag="$tag" data="{$x}"></div>' => 'object',
	'<{$tag} data="{$x}"></{$tag}>' => 'OBJECT',
	'<object n:tag="$tag" data="{$x}"></object>' => 'div',
	'<div n:tag="$tag"><script type="text/csv">{$x}</script></div>' => 'svg',
	'<svg n:tag="$tag"><script type="text/csv">{$x}</script></svg>' => 'math',
	'<svg><foreignObject n:tag="$tag"><script type="text/csv">{$x}</script></foreignObject></svg>' => 'g',
	'<math><mtext n:tag="$tag"><script type="text/csv">{$x}</script></mtext></math>' => 'mrow',
] as $template => $tag) {
	Assert::exception(
		fn() => $latte->renderToString($template, ['tag' => $tag, 'x' => 'x']),
		Latte\RuntimeException::class,
		"Forbidden: Cannot change element to <$tag>",
	);
}

Assert::same('<svg><circle></circle></svg>', $latte->renderToString('<svg><path n:tag="circle"></path></svg>'));
Assert::same('<object data="/x"></object>', $latte->renderToString('<object n:tag="null" data="/x"></object>'));
Assert::same('<object data="/x"></object>', $latte->renderToString('<object n:tag-if="true" data="/x"></object>'));


Assert::exception(
	fn() => $latte->renderToString('<span n:tag="br"></span>'),
	Latte\RuntimeException::class,
	'Forbidden: Cannot change element to <br>',
);
