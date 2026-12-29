<?php declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$latte = createLatte();
$latte->addFunction('myFunc', fn($x, $y = 1) => $x * $y);
$latte->addFunction('aware', fn(Latte\Runtime\Template $template, $x, $y) => $x . $y);
$latte->addFunction('increment', function (int &$x, int $by = 1): void { $x += $by; });
$latte->addFunction('info', fn(string $info) => $info);


// first-class callable is the function itself
Assert::same('6', $latte->renderToString('{var $fn = myFunc(...)}{=$fn(2, 3)}'));
Assert::same('6', $latte->renderToString('{var $fn = myFunc(...)}{=$fn(y: 3, x: 2)}'));
Assert::same('2,4', $latte->renderToString('{=array_map(myFunc(...), [1, 2], [2, 2])|implode: ","}'));
Assert::same('x', $latte->renderToString('{=info(...)(info: "x")}'));
Assert::same('6', $latte->renderToString('{var $n = 1}{do increment(...)($n, 5)}{$n}'));
Assert::same('5,7', $latte->renderToString('{var $a = [5, 6]}{do array_walk($a, increment(...))}{$a|implode: ","}')); // adds the key


test('a dynamic method is a valid callback', function () {
	$engine = createLatte();
	$object = new class {
		public function __call(string $name, array $args): string
		{
			return $name . $args[0];
		}
	};
	$engine->addFunction('example', [$object, 'dynamic']);
	Assert::same('dynamic1', $engine->renderToString('{=example(1)}'));
});


test('a change in template binding changes the compiled class', function () {
	$engine = createLatte();
	$template = '{var $f = example(...)}{$f("x")}';
	$engine->addFunction('example', fn(string $x) => "plain-$x");
	$class = $engine->getTemplateClass($template);
	Assert::same('plain-x', $engine->renderToString($template));
	$engine->addFunction('example', fn(Latte\Runtime\Template $template, string $x) => "bound-$x");
	Assert::notSame($class, $engine->getTemplateClass($template));
	if (PHP_VERSION_ID >= 80600) {
		Assert::same('bound-x', $engine->renderToString($template));
	} else {
		Assert::exception(fn() => $engine->renderToString($template), Latte\CompileException::class);
	}
});


if (PHP_VERSION_ID < 80600) {
	Assert::exception( // the template has to be bound
		fn() => $latte->compile('{=aware(...)}'),
		Latte\CompileException::class,
		"Partial application of custom function 'aware' requires PHP 8.6%A%",
	);
	exit;
}

Assert::same('6', $latte->renderToString('{var $fn = myFunc(?, 3)}{=$fn(2)}'));
Assert::same('6', $latte->renderToString('{var $fn = myFunc(2, ...)}{=$fn(3)}'));
Assert::same('ab', $latte->renderToString('{var $fn = aware(...)}{=$fn("a", "b")}'));
Assert::same('ab', $latte->renderToString('{var $fn = aware(?, y: "b")}{=$fn("a")}'));
Assert::same('ab', $latte->renderToString('{var $fn = aware(y: ?, x: "a")}{=$fn("b")}'));


// sandbox
$latte->setPolicy((new Latte\Sandbox\SecurityPolicy)->allowTags(['var', '='])->allowFunctions(['myFunc']));
$latte->setSandboxMode();

Assert::same('6', $latte->renderToString('{var $fn = myFunc(?, 3)}{=$fn(2)}'));
Assert::same('6', $latte->renderToString('{var $fn = myFunc(...)}{=$fn(2, 3)}'));

Assert::exception(
	fn() => $latte->compile('{var $fn = aware(?, "b")}'),
	Latte\SecurityViolationException::class,
	'Function aware() is not allowed%A%',
);
