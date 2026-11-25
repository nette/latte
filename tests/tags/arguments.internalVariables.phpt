<?php declare(strict_types=1);

/**
 * Test: arguments passed to another template or block cannot set internal variables.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function createEngine(string $main): Latte\Engine
{
	$latte = createLatte();
	$latte->setLoader(new Latte\Loaders\StringLoader([
		'main' => $main,
		'inc.latte' => '{$a ?? null}{ifchanged 1}x{/ifchanged}',
		'block.latte' => '{define b}{$a ?? null}{ifchanged 1}x{/ifchanged}{/define}',
	]));
	return $latte;
}


test('named argument is refused at compile time', function () {
	$templates = [
		'{define b}{/define}{include b, ʟ_loc: 1}' => 32,
		'{define b}{/define}{include block b, ʟ_loc: 1}' => 38,
		'{block b}{include this, ʟ_loc: 1}{/block}' => 25,
		'{block b}{include parent, ʟ_loc: 1}{/block}' => 27,
		'{include inc.latte, ʟ_loc: 1}' => 21,
		'{include file inc.latte, ʟ_loc: 1}' => 26,
		'{include b from block.latte, ʟ_loc: 1}' => 30,
		'{import block.latte, ʟ_loc: 1}' => 22,
		'{embed inc.latte, ʟ_loc: 1}{/embed}' => 19,
		'{define b}{/define}{embed b, ʟ_loc: 1}{/embed}' => 30,
		'{layout inc.latte, ʟ_loc: 1}' => 20,
		'{sandbox inc.latte, ʟ_loc: 1}' => 21,
		"{include inc.latte, 'ʟ_loc' => 1}" => 21,
	];
	foreach ($templates as $template => $column) {
		Assert::exception(
			fn() => createEngine($template)->compile('main'),
			Latte\CompileException::class,
			"Forbidden variable \$ʟ_loc (on line 1 at column $column)",
		);
	}
});


test('unpacked or dynamic key is refused at runtime', function () {
	$templates = [
		'{define b}{/define}{include b, ...[ʟ_loc: 1]}',
		'{include inc.latte, ...$args}',
		'{include inc.latte, $key => 1}',
		'{embed inc.latte, ...$args}{/embed}',
		'{layout inc.latte, ...$args}',
	];
	foreach ($templates as $template) {
		Assert::exception(
			fn() => createEngine($template)->renderToString('main', ['args' => ['ʟ_loc' => 1], 'key' => 'ʟ_loc']),
			Latte\RuntimeException::class,
			'Forbidden variable $ʟ_loc.',
		);
	}
});


test('unpacked key is refused in the sandbox', function () {
	$latte = createEngine('{include inc.latte, ...$args}');
	$policy = new Latte\Sandbox\SecurityPolicy;
	$policy->allowTags($policy::All);
	$latte->setPolicy($policy);
	$latte->setSandboxMode();
	Assert::exception(
		fn() => $latte->renderToString('main', ['args' => ['ʟ_loc' => 1]]),
		Latte\RuntimeException::class,
		'Forbidden variable $ʟ_loc.',
	);
});


test('other arguments are passed', function () {
	Assert::same('1x', createEngine('{define b}{$a}{/define}{include b, ...$args}x')->renderToString('main', ['args' => ['a' => 1]]));
	Assert::same('1x', createEngine('{include inc.latte, ...$args}')->renderToString('main', ['args' => ['a' => 1]]));
	Assert::same('1x', createEngine('{include inc.latte, $key => 1}')->renderToString('main', ['key' => 'a']));
	Assert::same('1x', createEngine('{include inc.latte, a: 1}')->renderToString('main'));
});
