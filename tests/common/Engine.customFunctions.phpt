<?php declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

// global function
$latte->addFunction('fnc', 'trim');
Assert::same('aa', $latte->invokeFunction('fnc', ['  aa  ']));
Assert::same(
	'abc',
	$latte->renderToString('{fnc(" abc ")}'),
);


// static method
$latte->addFunction('fnc', 'Latte\Essential\Filters::reverse');
Assert::same(
	' cba ',
	$latte->renderToString('{fnc(" abc ")}'),
);


// static method 2
$latte->addFunction('fnc', [Latte\Essential\Filters::class, 'reverse']);
Assert::same(
	' cba ',
	$latte->renderToString('{fnc(" abc ")}'),
);


// object method
class Test
{
	public function m($val)
	{
		return $val * 2;
	}
}

$latte->addFunction('fnc', [new Test, 'm']);
Assert::same(
	'246',
	$latte->renderToString('{fnc(123)}'),
);


// closure
$latte->addFunction('fnc', fn($val) => $val * 2);
Assert::same(
	'246',
	$latte->renderToString('{fnc(123)}'),
);


// case insensitive
$latte->addFunction('fNC', 'trim');
Assert::same(
	'abc',
	$latte->renderToString('{fNC(" abc ")}'),
);

Assert::error(
	fn() => $latte->compile('{Fnc(123)}'),
	E_USER_WARNING,
	"Case mismatch on function name 'Fnc', correct name is 'fNC'.",
);


// invoke function
Assert::exception(
	fn() => $latte->invokeFunction('unknown', []),
	LogicException::class,
	"Function 'unknown' is not defined.",
);


test('first-class callable', function () {
	$latte = createLatte();
	$latte->addFunction('own', fn(string $a, string $b = '') => "own $a$b");
	$latte->addFunction('aware', fn(Latte\Runtime\Template $template, string $a) => $template->getName() . $a);
	Assert::same('own ab', $latte->renderToString('{=own(...)("a", "b")}'));
	Assert::same('own ba', $latte->renderToString('{=own(...)(b: "a", a: "b")}'));
	Assert::same('own x', $latte->renderToString('{=array_map(own(...), ["x"])[0]}'));
	Assert::contains('own(...)', $latte->renderToString('{=aware(...)("own(...)")}'));
});
