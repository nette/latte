<?php declare(strict_types=1);

/**
 * Test: loop tags use the iterator of {foreach}, not an object assigned to $iterator.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class FakeIterator
{
	public array $calls = [];


	public function __call(string $name, array $args): mixed
	{
		$this->calls[] = $name;
		return true;
	}


	public function __get(string $name): mixed
	{
		$this->calls[] = $name;
		return true;
	}
}


$plain = createLatte();
$sandboxed = createLatte();
$sandboxed->setPolicy(SecurityPolicy::createSafePolicy());
$sandboxed->setSandboxMode();


foreach (['plain' => $plain, 'sandbox' => $sandboxed] as $mode => $latte) {
	test("object assigned to \$iterator is not used ($mode)", function () use ($latte) {
		$templates = [
			'first' => ['{foreach [1, 2] as $i}{var $iterator = $obj}{first}x{/first}{/foreach}', 'x'],
			'last' => ['{foreach [1, 2] as $i}{var $iterator = $obj}{last}x{/last}{/foreach}', 'x'],
			'sep' => ['{foreach [1, 2] as $i}{var $iterator = $obj}{sep}x{/sep}{/foreach}', 'x'],
			'skipIf' => ['{foreach [1, 2] as $i}{var $iterator = $obj}{skipIf $i === 1}{$i}{/foreach}', '2'],
			'iterateWhile' => ['{foreach [1, 2] as $i}{var $iterator = $obj}({iterateWhile true}{/iterateWhile}){/foreach}', '()'],
			'iterateWhile post-test' => [
				'{foreach [1, 2] as $i}{var $iterator = $obj}({iterateWhile}{$i}{/iterateWhile true}){/foreach}',
				'(12)',
			],
			'iterateWhile condition' => [
				'{foreach [1, 2] as $i}({iterateWhile ($iterator = $obj) || true}{/iterateWhile}){/foreach}',
				'()',
			],
			'else' => ['{foreach [1, 2] as $i}{var $iterator = $obj}{else}x{/foreach}', ''],
			'loop variable' => ['{foreach [1, 2] as $iterator}{first}x{/first}{/foreach}', 'x'],
		];

		foreach ($templates as $name => [$template, $expected]) {
			$obj = new FakeIterator;
			Assert::same($expected, $latte->renderToString($template, ['obj' => $obj]), $name);
			Assert::same([], $obj->calls, $name);
		}
	});
}


test('loop tags work in the sandbox', function () use ($sandboxed) {
	Assert::same(
		'[1,2,3]',
		$sandboxed->renderToString('{foreach [1, 2, 3] as $i}{first}[{/first}{$i}{sep},{/sep}{last}]{/last}{/foreach}'),
	);

	Assert::same(
		'13',
		$sandboxed->renderToString('{foreach [1, 2, 3] as $i}{skipIf $i === 2}{$i}{/foreach}'),
	);

	Assert::same(
		'(1 2 )(3)',
		$sandboxed->renderToString('{foreach [1, 2, 3] as $i}({iterateWhile}{$i}{sep} {/sep}{/iterateWhile $i < 2}){/foreach}'),
	);

	Assert::same(
		'(12)(3)',
		$sandboxed->renderToString('{foreach [1, 2, 3] as $i}({$i}{iterateWhile $i < 2}{$i}{/iterateWhile}){/foreach}'),
	);

	Assert::same(
		'empty',
		$sandboxed->renderToString('{foreach [] as $i}{$i}{else}empty{/foreach}'),
	);

	Assert::same(
		'a1,a2;b1,b2',
		$sandboxed->renderToString('{foreach [a, b] as $x}{foreach [1, 2] as $i}{$x}{$i}{sep},{/sep}{/foreach}{sep};{/sep}{/foreach}'),
	);

	Assert::same(
		'[1][2]',
		$sandboxed->renderToString('{foreach [1, 2] as $i}{block item}{first}[1]{else}[{$i}]{/first}{/block}{/foreach}'),
	);
});
