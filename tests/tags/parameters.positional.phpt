<?php declare(strict_types=1);

/**
 * Test: positional arguments belong only to the template or block they are passed to.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $main, string $middle, array $params = []): string
{
	$latte = createLatte();
	$latte->setPolicy(Latte\Sandbox\SecurityPolicy::createSafePolicy()->allowTags(['include', 'parameters']));
	$latte->setLoader(new Latte\Loaders\StringLoader([
		'main' => $main,
		'middle.latte' => $middle,
		'inner.latte' => '{parameters $a, $b = "-"}{$a} {$b}',
		'block.latte' => '{define inner, $a, $b = "-"}{$a} {$b}{/define}',
	]));
	return $latte->renderToString('main', $params);
}


test('positional argument reaches the template', function () {
	Assert::same('outer', render('{include middle.latte, outer}', '{parameters $x}{$x}'));
});


test('included template does not inherit it', function () {
	$main = '{include middle.latte, outer, outer}';
	Assert::same('inner -', render($main, '{include inner.latte, a: inner}'));
	Assert::same('inner -', render($main, '{include inner.latte, inner}'));
	Assert::same(' -', render($main, '{include inner.latte}'));
	Assert::same('inner -', render($main, '{include inner from block.latte, a: inner}'));
	Assert::same('inner -', render($main, '{include inner from block.latte, inner}'));
});


test('embedded and sandboxed template do not pass it on', function () {
	Assert::same('inner -', render('{embed middle.latte, outer, outer}{/embed}', '{include inner.latte, a: inner}'));
	Assert::same('inner -', render('{sandbox middle.latte, outer, outer}', '{include inner.latte, a: inner}'));
});


test('named parameters are inherited', function () {
	Assert::same('inner B', render('{include middle.latte, outer}', '{include inner.latte, a: inner}', ['a' => 'A', 'b' => 'B']));
	Assert::same('inner B', render('{include middle.latte, outer}', '{include inner from block.latte, inner}', ['a' => 'A', 'b' => 'B']));
});
