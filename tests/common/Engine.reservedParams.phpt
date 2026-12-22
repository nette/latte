<?php declare(strict_types=1);

/**
 * Test: positional parameters and those named like $this and internal variables are dropped.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


const Reserved = ['this' => 'x', 'ʟ_it' => 'x', 'ʟ_try' => 'x', 'ʟ_loc' => 'x'];
const Template = '{foreach [1, 2] as $i}{$i}{sep},{/sep}{/foreach} {try}a{/try} {ifchanged 1}b{/ifchanged} {$a}';


test('array of parameters', function () {
	$latte = createLatte();
	$params = Reserved + ['a' => 'A', 16 => 'x'];

	Assert::same('1,2 a b A', $latte->renderToString(Template, $params));

	ob_start();
	$latte->render(Template, $params);
	Assert::same('1,2 a b A', ob_get_clean());
});


test('object with parameters', function () {
	$params = (object) (Reserved + ['a' => 'A']);
	Assert::same('1,2 a b A', createLatte()->renderToString(Template, $params));
	Assert::same('x', $params->ʟ_it);
});


test('single block', function () {
	Assert::same(
		'1,2 a b A',
		createLatte()->renderToString('{block content}' . Template . '{/block}', Reserved + ['a' => 'A'], 'content'),
	);
});


test('positional parameters are dropped', function () {
	$template = '{parameters $a, $b = "-"}{$a} {$b}';
	$params = [0 => 'x', 1 => 'x', 'a' => 'A'];
	$latte = createLatte();
	Assert::same('A -', $latte->renderToString($template, $params));
	Assert::same('A -', $latte->renderToString($template, (object) $params));

	ob_start();
	$latte->render($template, $params);
	Assert::same('A -', ob_get_clean());
});


test('positional parameters of a single block are kept', function () {
	$template = '{define a, $a, $b}{$a} {$b}{/define}';
	$latte = createLatte();
	Assert::same('1 2', $latte->renderToString($template, [1, 2], 'a'));

	ob_start();
	$latte->render($template, [1, 2], 'a');
	Assert::same('1 2', ob_get_clean());
});


test('related templates', function () {
	$latte = createLatte();
	$latte->setLoader(new Latte\Loaders\StringLoader([
		'main' => '{extends layout.latte}{block a}'
			. Template
			. ' {include inc.latte} {embed embed.latte}{block b}'
			. Template
			. '{/block}{/embed}{/block}',
		'layout.latte' => Template . ' | {include a}',
		'inc.latte' => '| ' . Template . ' |',
		'embed.latte' => '{block b}{/block}',
	]));
	Assert::same(
		'1,2 a b A | 1,2 a b A | 1,2 a b A | 1,2 a b A',
		$latte->renderToString('main', Reserved + ['a' => 'A']),
	);
});


test('other parameters are kept', function () {
	$params = null;
	$latte = createLatte();
	$latte->addFunction('params', function () use (&$params) {
		$params = func_get_args();
	});
	$latte->renderToString('{do params($_this, $This, $thisArg, $ʟ)}', ['_this' => 1, 'This' => 2, 'thisArg' => 3, 'ʟ' => 4] + Reserved);
	Assert::same([1, 2, 3, 4], $params);
});
