<?php declare(strict_types=1);

/**
 * Test: argument for a parameter of type callable is checked like a call in the template, other arguments are data.
 */

use Latte\Runtime\{FilterInfo, Template};
use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Tools
{
	public static array $log = [];


	public function each(callable $cb, string $s = 'x'): string
	{
		return $cb($s);
	}


	public static function run(callable $cb, string $s = 'x'): string
	{
		return $cb($s);
	}


	public function untyped($cb): string
	{
		return is_array($cb) ? 'array' : gettype($cb);
	}


	public static function secret(string $s = ''): string
	{
		self::$log[] = $s;
		return 'secret';
	}


	public function __call(string $name, array $args): string
	{
		return $name . json_encode($args);
	}
}


class Invokable
{
	public function __invoke(string $s = ''): string
	{
		return Tools::secret($s);
	}
}


function secret(string $s = ''): string
{
	return Tools::secret($s);
}


function render(string $template, ?callable $setup = null): string
{
	$latte = createLatte();
	$policy = SecurityPolicy::createSafePolicy()
		->allowFilters(SecurityPolicy::All)
		->allowFunctions([
			'array_map', 'strtoupper', 'implode', 'in_array', 'json_encode', 'custom',
			'nullable', 'union', 'variadic', 'untyped', 'aware', 'own', 'array_filter', 'usort',
		])
		->allowMethods(Tools::class, ['each', 'run', 'untyped', 'magic']);
	$latte->setContentType(Latte\ContentType::Text);
	$latte->setPolicy($policy);
	$latte->setSandboxMode();
	$latte->addFunction('custom', fn(string $a, callable $cb) => $cb($a));
	$latte->addFunction('nullable', fn(?callable $cb = null) => $cb ? $cb('x') : 'null');
	$latte->addFunction(
		'union',
		fn(callable|string|int|array $cb) => is_string($cb) || is_int($cb) || is_array($cb) ? json_encode($cb) : $cb('x'),
	);
	$latte->addFunction('variadic', fn(string $a, callable ...$cbs) => implode(',', array_map(fn($cb) => $cb($a), $cbs)));
	$latte->addFunction('untyped', fn($cb) => json_encode($cb));
	$latte->addFunction('aware', fn(Template $template, callable $cb) => $cb('x'));
	$latte->addFunction('own', fn(string $s) => "own($s)");
	$latte->addFilter('apply', fn(string $s, callable $cb) => $cb($s));
	$latte->addFilter('applyInfo', fn(FilterInfo $info, string $s, callable $cb) => $cb($s));
	$setup && $setup($latte, $policy);
	return $latte->renderToString($template, [
		'tools' => new Tools,
		'invokable' => new Invokable,
		'closure' => fn(string $s) => "closure($s)",
		'taking' => fn(callable $cb) => $cb('x'),
		'none' => null,
		'item' => (object) ['secret' => 'x'],
	]);
}


/** Templates in which CB stands for the callback. */
function callSites(): array
{
	return [
		'{=implode(",", array_map(CB, [x]))}', '{=implode(",", array_map(...["callback" => CB, "array" => [x]]))}',
		'{=implode(",", array_map(...[CB, [x]]))}',
		'{custom(x, CB)}', '{custom(cb: CB, a: x)}', '{nullable(CB)}',
		'{union(CB)}', '{variadic(x, CB)}', '{variadic(x, foo: CB)}', '{aware(CB)}',
		'{=x|apply: CB}', '{=x|applyInfo: CB}', '{=x|apply: cb: CB}', '{block|applyInfo: CB}x{/block}', '{=[x]|map: CB|implode}',
		'{$tools->each(CB)}', '{$tools->each(s: x, cb: CB)}', '{$tools->{"ea" . "ch"}(CB)}',
		'{$tools?->each(CB)}', '{=Tools::run(CB)}', '{=[$tools, each](CB)}',
		'{="Tools::run"(CB)}', '{="array_map"(CB, [x])|implode}',
		'{var $f = array_map(...)}{=$f(CB, [x])|implode}', '{var $f = $tools->each(...)}{$f(CB)}',
		'{var $f = custom(...)}{$f(x, CB)}', '{$taking(CB)}',
		'{var $f = array_map(...)}{=array_map($f, [CB], [[x]])[0]|implode}',
		'{=array_map("array_map", [CB], [[x]])[0]|implode}', '{=array_map($taking, [CB])|implode}',
	];
}


test('forbidden callback is refused at every call site', function () {
	foreach (callSites() as $template) {
		foreach (['"secret"', '"\\\\secret"', '[$tools, secret]', '["Tools", "secret"]', '"Tools::secret"', '$invokable'] as $callback) {
			Tools::$log = [];
			Assert::exception(
				fn() => render(str_replace('CB', $callback, $template)),
				Latte\SecurityViolationException::class,
				'Calling %a% is not allowed.',
			);
			Assert::same([], Tools::$log);
		}
	}
});


test('allowed callback is called at every call site', function () {
	foreach (callSites() as $template) {
		foreach ([
			'"strtoupper"' => 'X',
			'strtoupper(...)' => 'X',
			'$closure' => 'closure(x)',
			'"own"' => 'own(x)',
			'(fn($s) => "fn($s)")' => 'fn(x)',
		] as $callback => $res) {
			if (
				($template === '{union(CB)}' && $callback === '"own"') // not a PHP callable, so it is a string
				|| (str_contains($template, '|map') && str_contains($callback, 'strtoupper')) // |map passes more arguments
			) {
				continue;
			}
			Assert::same($res, render(str_replace('CB', $callback, $template)), str_replace('CB', $callback, $template));
		}
	}

	Assert::same('secret', render('{custom(x, $invokable)}', fn($latte, $policy) => $policy->allowMethods(Invokable::class, ['__invoke'])));
	Assert::same('secret', render('{custom(x, [$tools, secret])}', fn($latte, $policy) => $policy->allowMethods(Tools::class, ['secret'])));
});


test('data are not checked', function () {
	foreach ([
		'{=implode(",", ["Tools", "secret"])}' => 'Tools,secret',
		'{=in_array("a", ["Tools", "secret"]) ? yes : no}' => 'no',
		'{="xy"|replace: ["x", "y"], "z"}' => 'zz',
		'{untyped(["Tools", "secret"])}{untyped("secret")}' => '["Tools","secret"]"secret"',
		'{$tools->untyped([$tools, "secret"])}' => 'array',
		'{$tools->magic(["Tools", "secret"])}' => 'magic[["Tools","secret"]]',
		'{="strtoupper"("secret")}' => 'SECRET',
		'{variadic(a: x)}' => '',
		'{nullable()}{nullable(null)}{nullable($none)}' => 'nullnullnull',
		'{union("not a function")}{union(5)}{union([1, 2, 3])}{union("own")}' => '"not a function"5[1,2,3]"own"',
	] as $template => $res) {
		Assert::same($res, render($template), $template);
	}
});


test('function forbidden in the sandbox', function () {
	Assert::exception(
		fn() => render(
			'{=array_map("call_user_func", ["secret"])|implode}',
			fn($latte, $policy) => $policy->allowFunctions(['call_user_func']),
		),
		Latte\SecurityViolationException::class,
		'Function call_user_func() is always forbidden%a%',
	);
});


test('object converted to string', function () {
	foreach ([
		'{union($s)}',
		'{custom(x, $s)}',
		'{=x|apply: $s}',
		'{do ([$item, $item]|sort: by: $s)}',
		'{do ([$item]|group: $s)}',
	] as $template) {
		Assert::exception(
			fn() => render('{capture $s}secret{/capture}' . $template, fn($latte) => $latte->setStrictTypes(false)),
			Latte\SecurityViolationException::class,
			'%a%secret%a% is not allowed.',
		);
	}
});


class Label
{
	public function __toString(): string
	{
		return 'label';
	}


	public function self(self|callable $item): string
	{
		return get_debug_type($item);
	}
}


class SubLabel extends Label
{
	public function parent(callable|parent $item): string
	{
		return get_debug_type($item);
	}
}


test('object accepted by self and parent', function () {
	Assert::same('Label SubLabel Label Closure', render(
		'{=label()->self(label())} {=label()->self(sub())} {=sub()->parent(label())} {=sub()->parent("strtoupper")}',
		function ($latte, $policy) {
			$policy->allowFunctions(['label', 'sub', 'strtoupper']);
			$policy->allowMethods(Label::class, ['self', 'parent']);
			$latte->addFunction('label', fn() => new Label);
			$latte->addFunction('sub', fn() => new SubLabel);
		},
	));
});


test('object accepted by another type of the parameter is passed as it is', function () {
	Assert::same('<b>x</b>', render(
		'{capture $s}<b>x</b>{/capture}{=html($s)}',
		function ($latte, $policy) {
			$policy->allowFunctions(['html']);
			$latte->setContentType(Latte\ContentType::Html);
			$latte->addFunction('html', fn(callable|string|Latte\Runtime\HtmlStringable $x) => $x);
		},
	));

	$size = fn(callable|(ArrayAccess&Countable) $x) => count($x);
	Assert::same('2', render(
		'{=size(object())}',
		function ($latte, $policy) use ($size) {
			$policy->allowFunctions(['size', 'object'])->allowMethods(ArrayObject::class, ['count']);
			$latte->addFunction('size', $size);
			$latte->addFunction('object', fn() => new class ([1, 2]) extends ArrayObject {
				public function __toString(): string
				{
					return 'x';
				}
			});
		},
	));
});


test('value that is not callable', function () {
	foreach (['"nonexistent"', '5', '[1, 2]'] as $value) {
		Assert::exception(
			fn() => render("{custom(x, $value)}"),
			Latte\SecurityViolationException::class,
			'Invalid callable.',
		);
	}
});


test('registered function takes precedence over the PHP one under every notation', function () {
	$setup = fn($latte) => $latte->addFunction('strtoupper', fn(string $s) => "mine($s)");
	foreach ([
		'{strtoupper(x)}',
		'{="strtoupper"(x)}',
		'{custom(x, "strtoupper")}',
		'{custom(x, strtoupper(...))}',
		'{=[x]|map: "strtoupper"|implode}',
	] as $template) {
		Assert::same('mine(x)', render($template, $setup), $template);
	}
});


test('registered function is called whatever case its name is written in', function () {
	$setup = fn($latte) => $latte->addFunction('strtoupper', fn(string $s) => "mine($s)");
	foreach ([
		'{STRTOUPPER(x)}',
		'{="StrToUpper"(x)}',
		'{custom(x, "STRTOUPPER")}',
		'{custom(x, STRTOUPPER(...))}',
	] as $template) {
		Assert::same('mine(x)', @render($template, $setup), $template); // @ case mismatch is reported
	}
});


test('filter whose filtered value would be called', function () {
	Assert::exception(
		fn() => render('{="secret"|call}', fn($latte) => $latte->addFilter('call', fn(callable $cb) => $cb())),
		Latte\SecurityViolationException::class,
		'Filter |call calls the filtered value%a%',
	);
	Assert::exception(
		fn() => render('{="secret"|call}', fn($latte) => $latte->addFilter('call', fn(FilterInfo $info, callable $cb) => $cb())),
		Latte\SecurityViolationException::class,
		'Filter |call calls the filtered value%a%',
	);
});


test('filter from a loader', function () {
	$setup = fn($latte) => @$latte->addFilterLoader( // @ is deprecated
		fn($name) => $name === 'loaded' ? fn(string $s, callable $cb) => $cb($s) : null,
	);
	Assert::same('X', render('{=x|loaded: "strtoupper"}', $setup));
	Assert::exception(
		fn() => render('{=x|loaded: "secret"}', $setup),
		Latte\SecurityViolationException::class,
		'Calling secret() is not allowed.',
	);
	Assert::exception(
		fn() => render('{="secret"|called}', fn($latte) => @$latte->addFilterLoader( // @ is deprecated
			fn($name) => $name === 'called' ? fn(callable $cb) => $cb() : null,
		)),
		Latte\SecurityViolationException::class,
		'Filter |called calls the filtered value%a%',
	);
});


test('object of a chain of calls is printed once', function () {
	$count = 0;
	$node = new Latte\Compiler\Nodes\Php\Expression\AuxiliaryNode(function () use (&$count) {
		$count++;
		return '$x';
	});
	for ($i = 0; $i < 5; $i++) {
		$node = new Latte\Sandbox\Nodes\MethodCallNode(new Latte\Compiler\Nodes\Php\Expression\MethodCallNode(
			$node,
			new Latte\Compiler\Nodes\Php\IdentifierNode('foo'),
			[new Latte\Compiler\Nodes\Php\ArgumentNode(new Latte\Compiler\Nodes\Php\Scalar\StringNode('a'))],
		));
	}
	$node->print(new Latte\Compiler\PrintContext);
	Assert::same(1, $count);
});


test('object is evaluated once and cannot be replaced by an argument', function () {
	Assert::same('X', render('{var $i = 0}{=[$tools, null][$i++]->each("strtoupper")}'));
	Assert::exception(
		fn() => render('{var $x = $tools}{=$x->each(($x = null) ?? "secret")}'),
		Latte\SecurityViolationException::class,
		'Calling secret() is not allowed.',
	);
});
