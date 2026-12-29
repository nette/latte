<?php declare(strict_types=1);

/**
 * Test: operator ?-> works in the sandbox like outside of it.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Item
{
	public $null;
	public $self;
	public $list = ['x' => 'X'];


	public function __construct()
	{
		$this->self = $this;
	}


	public function self(mixed $arg = null): self
	{
		return $this;
	}


	public function null(): mixed
	{
		return null;
	}


	public function __toString(): string
	{
		return 'item';
	}
}


$plain = createLatte();
$sandbox = createLatte();
$sandbox->setPolicy(SecurityPolicy::createSafePolicy()->allowMethods(Item::class, ['*'])->allowProperties(Item::class, ['*']));
$sandbox->setSandboxMode();

$render = function (Latte\Engine $latte, string $template): string {
	try {
		return $latte->renderToString($template, ['null' => null, 'item' => new Item]);
	} catch (Error|ErrorException $e) {
		return $e->getMessage();
	}
};

$links = ['->self()', '?->self()', '->null()', '?->null()', '->self', '?->self', '->null', '?->null', '->list[x]', '?->list[x]'];
foreach (['$null', '$item'] as $root) {
	foreach ($links as $first) {
		foreach ($links as $second) {
			if ($root === '$item' && (str_contains($first, 'null') || str_contains($first, '[x]'))) {
				continue;
			}
			$template = '{=' . $root . $first . $second . '}';
			$expected = @$render($plain, $template); // @ reading a property of null
			Assert::same($expected, @$render($sandbox, $template), $template); // @ reading a property of null
		}
	}
}

Assert::same('', $sandbox->renderToString('{$null?->self()}', ['null' => null]));
Assert::same('', $sandbox->renderToString('{$null?->self()->self()->self}', ['null' => null]));
Assert::same('', $sandbox->renderToString('{$null?->self($null->self()->self)}', ['null' => null])); // arguments are not evaluated
Assert::same('item', $sandbox->renderToString('{$item?->self($item->self)}', ['item' => new Item]));
Assert::same('item', $sandbox->renderToString('{=($item ?: $null)?->self()}', ['item' => new Item, 'null' => null]));
Assert::exception(
	fn() => $sandbox->renderToString('{$null->self()}', ['null' => null]),
	Error::class,
	'Call to a member function self() on null',
);
