<?php declare(strict_types=1);

/**
 * n:class
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

$template = <<<'EOD'

	{foreach [1,2,3] as $foo}
		<b n:class="$iterator->even ? even">item</b>
	{/foreach}

	<p n:foreach="[1, 2, 3] as $foo" n:class="$iterator->even ? even">{$foo}</p>

	<p n:class="foo, (false ? first), odd, (true ? foo : bar)">n:class</p>

	<p n:class="false ? first">n:class empty</p>

	<p n:class="true ? bem--modifier">n:class with BEM</p>

	EOD;

Assert::matchFile(
	__DIR__ . '/expected/n-class.php',
	$latte->compile($template),
);

Assert::match(
	<<<'XX'

			<b>item</b>
			<b class="even">item</b>
			<b>item</b>

		<p>1</p>
		<p class="even">2</p>
		<p>3</p>

		<p class="foo odd">n:class</p>

		<p>n:class empty</p>

		<p class="bem--modifier">n:class with BEM</p>
		XX,
	$latte->renderToString($template),
);


Assert::same(
	'<div class="a b"></div>',
	$latte->renderToString('<div n:class="$classes"></div>', ['classes' => ['a', 'b']]),
);
Assert::same(
	'<div class="first active a&amp;b last"></div>',
	$latte->renderToString('<div n:class="first, $classes, last"></div>', [
		'classes' => ['active' => true, 'hidden' => false, 'first', 'a&b', 'a&b'],
	]),
);
Assert::same(
	'<div></div>',
	$latte->renderToString('<div n:class="$classes"></div>', ['classes' => [null, false, '', 'hidden' => false]]),
);
Assert::same(
	'<div class="a b"></div>',
	$latte->renderToString('<div n:class="...$classes"></div>', ['classes' => ['a', 'b', 'a']]),
);
Assert::same(
	'<div class="active b"></div>',
	$latte->renderToString('<div n:class="...$classes"></div>', ['classes' => ['active' => true, 'hidden' => false, 'b']]),
);


Assert::exception(
	fn() => $latte->compile('<div n:class/>'),
	Latte\CompileException::class,
	'Missing arguments in n:class (on line 1 at column 6)',
);


Assert::exception(
	fn() => $latte->compile('<div n:inner-class/>'),
	Latte\CompileException::class,
	'Unexpected attribute n:inner-class, did you mean n:inner-last? (on line 1 at column 6)',
);
