<?php declare(strict_types=1);

/**
 * Test: iterating and counting an object is subject to the policy.
 */

use Latte\Loaders\StringLoader;
use Latte\Runtime\{FilterInfo, Template};
use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Items implements IteratorAggregate, Countable
{
	public static array $calls = [];


	public function getIterator(): Iterator
	{
		self::$calls[] = 'getIterator';
		return new ArrayIterator(['k' => 'a', 'l' => 'b']);
	}


	public function count(): int
	{
		self::$calls[] = 'count';
		return 2;
	}
}


class Uncountable implements IteratorAggregate
{
	public function getIterator(): Iterator
	{
		return new ArrayIterator(['a', 'b']);
	}
}


class ItemsIterator extends ArrayIterator
{
	public function current(): mixed
	{
		Items::$calls[] = 'current';
		return parent::current();
	}
}


class Tools
{
	public function first(iterable $items): string
	{
		return first($items);
	}


	public static function second(string $a, iterable ...$items): string
	{
		return first($items['items'] ?? $items[0]);
	}


	public function __invoke(Traversable $items): string
	{
		return first($items);
	}


	public function untyped($items): string
	{
		return first($items);
	}
}


function first(iterable $items): string
{
	foreach ($items as $item) {
		return $item;
	}
}


function render(string $template, array $methods = [], array $params = []): string
{
	$latte = createLatte();
	$latte->setLoader(new StringLoader(['main' => $template, 'inner' => '{foreach $o as $v}{$v}{/foreach}{$k ?? null}']));
	$latte->setPolicy(SecurityPolicy::createSafePolicy()
		->allowTags(SecurityPolicy::All)
		->allowFilters(SecurityPolicy::All)
		->allowFunctions([
			'count', 'sizeof', 'iterator_to_array', 'iterator_count', 'array_map', 'implode', 'trim', 'first', 'group',
			'typed', 'nullable', 'countable', 'both', 'aware', 'untyped',
		])
		->allowMethods(Tools::class, SecurityPolicy::All)
		->allowMethods(Traversable::class, $methods));
	$latte->setSandboxMode();
	$latte->addFunction('typed', fn(string $a, iterable $items) => first($items));
	$latte->addFunction('nullable', fn(string|Traversable|null $items) => first($items));
	$latte->addFunction('countable', fn(Countable|array $items) => count($items));
	$latte->addFunction('aware', fn(Template $template, iterable $items) => first($items));
	$latte->addFunction('untyped', fn($items) => first($items));
	$latte->addFilter('typed', fn(iterable $items, ?iterable $others = null) => first($others ?? $items));
	$latte->addFilter('info', fn(FilterInfo $info, $items) => is_string($items) ? $items : first($items));
	$latte->addFilterLoader(fn(string $name) => $name === 'loaded' ? fn(iterable $items) => first($items) : null);
	Items::$calls = [];
	return $latte->renderToString('main', $params + [
		'o' => new Items, 't' => new Tools, 'arr' => ['o' => new Items], 'closure' => fn(iterable $items) => first($items),
	]);
}


test('object cannot be iterated or counted without permission', function () {
	$iterating = [
		'{foreach $o as $v}{$v}{/foreach}' => 'ab',
		'{foreach $o as $k => $v}{$k}{$iterator->counter}{/foreach}' => 'k1l2',
		'{foreach $arr[o] as &$v}{$v}{/foreach}' => null,
		'<b n:foreach="$o as $v">{$v}</b>' => '<b>a</b><b>b</b>',
		'{foreach [$o] as $x}{foreach $x as $v}{$v}{/foreach}{/foreach}' => 'ab',
		'{sandbox inner, o: $o}' => 'ab',
		'{sandbox inner, ...$o, o: []}' => null,
		'{define a, $x}{foreach $x as $v}{$v}{/foreach}{/define}{include a, $o}' => 'ab',
		'{define a, $x, $y}{$y}{/define}{include a, ...[...$o]}' => null,

		'{=implode("", [...$o])}' => PHP_VERSION_ID < 80100 ? null : 'ab',
		'{=implode("", [1, ...$arr[o]])}' => PHP_VERSION_ID < 80100 ? null : '1ab',
		'{=implode(...["", [...$o]])}' => PHP_VERSION_ID < 80100 ? null : 'ab',
		'{=Tools::second("", ...[$o])}' => 'a',
		'{=(fn(...$x) => implode("", $x))(...$o)}' => PHP_VERSION_ID < 80100 ? null : 'ab',

		'{=iterator_to_array($o)[k]}' => 'a',
		'{=iterator_to_array(iterator: $o)[k]}' => 'a',
		'{=iterator_to_array(...)($o)[k]}' => 'a',
		'{="iterator_to_array"($o)[k]}' => 'a',
		'{=iterator_count($o)}' => '2',
		'{=array_map("iterator_count", [$o])[0]}' => '2',
		'{=array_map(iterator_count(...), [$o])[0]}' => '2',
		'{=array_map(fn($x) => [...$x], [$o])[0][k]}' => PHP_VERSION_ID < 80100 ? null : 'a',
		'{=array_map([$t, "first"], [$o])[0]}' => 'a',
		'{=array_map($t, [$o])[0]}' => 'a',
		'{=array_map($closure, [$o])[0]}' => 'a',

		'{=first($o)}' => 'a',
		'{=first(...)($o)}' => 'a',
		'{=typed("", $o)}' => 'a',
		'{=typed(a: "", items: $o)}' => 'a',
		'{=nullable($o)}' => 'a',
		'{=aware($o)}' => 'a',
		'{=$t->first($o)}' => 'a',
		'{=$t->first(...)($o)}' => 'a',
		'{=Tools::second("", $o)}' => 'a',
		'{=Tools::second("", items: $o)}' => 'a',
		'{=$t($o)}' => 'a',
		'{=$closure($o)}' => 'a',

		'{$o|first}' => 'a',
		'{=($arr[o]|first)}' => 'a',
		'{foreach ($o|batch: 1) as $b}{$b|first}{/foreach}' => 'ab',
		'{foreach ($o|sort) as $v}{$v}{/foreach}' => 'ab',
		'{foreach ($o|reverse) as $v}{$v}{/foreach}' => 'ba',
		'{foreach ($o|filter: fn($v) => true) as $v}{$v}{/foreach}' => 'ab',
		'{$o|typed}' => 'a',
		'{=[]|typed: $o}' => 'a',
		'{$o|loaded}' => 'a',
	];
	foreach ($iterating as $template => $expected) {
		Assert::exception(
			fn() => render($template, ['count']),
			Latte\SecurityViolationException::class,
			'Calling Items::getIterator() is not allowed.',
		);
		Assert::same([], Items::$calls, $template);
		if ($expected !== null) {
			Assert::same($expected, render($template, ['getIterator']), $template);
		}
	}

	$counting = [
		'{=count($o)}', '{=\\count($o)}', '{=COUNT($o)}', '{=sizeof($arr[o])}', '{=count(...)($o)}', '{=array_map("count", [$o])[0]}',
		'{=countable($o)}', '{$o|length}', '{=($o|length)}',
	];
	foreach ($counting as $template) {
		Assert::exception(
			fn() => render($template, ['getIterator']),
			Latte\SecurityViolationException::class,
			'Calling Items::count() is not allowed.',
		);
		Assert::same([], Items::$calls, $template);
		Assert::same('2', render($template, ['count']), $template);
		Assert::same(['count'], Items::$calls, $template);
	}
});


test('object that cannot be counted is iterated', function () {
	Assert::same('2', render('{$o|length}', ['getIterator'], ['o' => new Uncountable]));
	Assert::exception(
		fn() => render('{$o|length}', ['count'], ['o' => new Uncountable]),
		Latte\SecurityViolationException::class,
		'Calling Uncountable::getIterator() is not allowed.',
	);
});


if (PHP_VERSION_ID >= 80100) {
	test('type requiring both interfaces needs both methods', function () {
		$both = eval('return fn(Countable&Traversable $x) => count($x) . first($x);');
		Assert::same('2a', render('{=$both($o)}', ['count', 'getIterator'], ['both' => $both]));
		foreach ([['count', 'getIterator'], ['getIterator', 'count']] as [$allowed, $missing]) {
			Assert::exception(
				fn() => render('{=$both($o)}', [$allowed], ['both' => $both]),
				Latte\SecurityViolationException::class,
				"Calling Items::$missing() is not allowed.",
			);
		}
	});
}


test('Iterator has no getIterator(), the method current() has to be allowed', function () {
	foreach ([
		'{foreach $o as $v}{$v}{/foreach}',
		'{=(fn(...$x) => implode("", $x))(...$o)}',
		'{=implode("", iterator_to_array($o))}',
	] as $template) {
		$params = ['o' => new ItemsIterator(['a', 'b'])];
		Assert::exception(
			fn() => render($template, ['getIterator'], $params),
			Latte\SecurityViolationException::class,
			'Calling ItemsIterator::current() is not allowed.',
		);
		Assert::same([], Items::$calls);
		Assert::same('ab', render($template, ['current'], $params));
	}
});


test('arrays, generators and results of filters need no permission', function () {
	$generator = fn() => ['o' => (function () {
		yield 'a';
		yield 'b';
	})()];
	foreach ([
		'{foreach $o as $v}{$v}{/foreach}', '{=(fn(...$x) => implode("", $x))(...$o)}', '{foreach ($o|sort) as $v}{$v}{/foreach}',
		'{foreach ($o|batch: 2) as $b}{=implode("", $b)}{/foreach}', '{foreach (($o|sort)|filter: fn($v) => true) as $v}{$v}{/foreach}',
	] as $template) {
		Assert::same('ab', render($template, params: $generator()), $template);
		Assert::same('ab', render($template, params: ['o' => ['a', 'b']]), $template);
	}
	Assert::same('2', render('{$o|length}', params: ['o' => ['a', 'b']]));
	Assert::same('2', render('{$o|sort|length}', params: $generator()));
	Assert::same('2121', render('{foreach [1, 2] as $x}{$iterator->count()}{foreach [3] as $y}{$iterator->counter}{/foreach}{/foreach}'));
});


test('template is compiled again when the type of a filter changes', function () {
	$classes = [];
	foreach ([
		fn(string $s) => $s,
		fn(iterable $s) => first($s),
		fn(callable $s) => $s(),
		fn(FilterInfo $info, iterable $s) => first($s),
	] as $filter) {
		$latte = createLatte();
		$latte->setPolicy(SecurityPolicy::createSafePolicy());
		$latte->setSandboxMode();
		$latte->addFilter('sample', $filter);
		$classes[] = $latte->getTemplateClass('');
	}
	Assert::notSame($classes[0], $classes[1]);
	Assert::notSame($classes[0], $classes[2]);
	Assert::same($classes[1], $classes[3]);
});


test('filter without a signature does not matter until it is used', function () {
	$latte = createLatte();
	$latte->setLoader(new StringLoader);
	$latte->setPolicy(SecurityPolicy::createSafePolicy());
	$latte->setSandboxMode();
	$latte->addFilter('magic', [new class {
		public function __call(string $name, array $args): mixed
		{
			return $args[0];
		}
	}, 'magic']);
	Assert::same('a', $latte->renderToString('{="a"}'));
});


test('iterating does not reveal a property that is not allowed', function () {
	$policy = SecurityPolicy::createSafePolicy()->allowProperties(ArrayObject::class, ['title']);
	$latte = createLatte();
	$latte->setPolicy($policy);
	$latte->setSandboxMode();
	$row = new ArrayObject(['title' => 'title', 'password' => 'secret'], ArrayObject::ARRAY_AS_PROPS);
	Assert::same('title', $latte->renderToString('{$row->title}', ['row' => $row]));
	foreach ([
		'{$row->password}', '{$row[password]}', '{foreach $row as $v}{$v}{/foreach}', '{=[...$row][password]}',
		'{foreach ($row|reverse) as $v}{$v}{/foreach}', '{$row|first}',
	] as $template) {
		Assert::exception(fn() => $latte->renderToString($template, ['row' => $row]), Latte\SecurityViolationException::class);
	}
});


test('function without the type is not recognized', function () {
	Assert::same('a', render('{=untyped($o)}'));
	Assert::same('a', render('{=$t->untyped($o)}'));
});
