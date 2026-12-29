<?php declare(strict_types=1);

/**
 * Test: unquoted string with a dash or a dot cannot be printed as a name in PHP code.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/Policy.Logger.php';


class Size
{
	public const Width = 100;


	public static function get(int $a = 1, int $b = 2): int
	{
		return $a - $b;
	}
}


function assertInvalidName(string $name, string $template): void
{
	$latte = createLatte();
	$latte->addExtension(new Latte\Essential\TranslatorExtension(fn(...$args) => ''));
	$latte->setPolicy(new PolicyLogger); // allows everything
	foreach ([false, true] as $sandbox) {
		$latte->setSandboxMode($sandbox);
		Assert::exception(
			fn() => $latte->compile($template),
			Latte\CompileException::class,
			"Invalid name '$name'%A?%",
		);
	}
}


test('constant', function () {
	assertInvalidName('null.include', '{=null.include[x]}');
	assertInvalidName('null-include', '{=null-include[x]}');
	assertInvalidName('Size-include', '{=Size-include::Width}');
	assertInvalidName('Width-include', '{=Size::/**/Width-include[x]}');
});


test('function, method and property', function () {
	assertInvalidName('counter.include', '{=$obj->/**/counter.include[x]}');
	assertInvalidName('Size.include', '{=$obj instanceof Size.include}');

	$latte = createLatte();
	Assert::exception(
		fn() => $latte->compile('{=$obj->/**/counter.system(id)}'),
		Latte\CompileException::class,
		"Invalid name 'counter.system'%A?%",
	);
	Assert::exception(fn() => $latte->compile('{=trim.system(id)}'), Latte\CompileException::class, "Invalid name 'trim.system'%A?%");
	Assert::exception(fn() => $latte->compile('{=new Size.include}'), Latte\CompileException::class, "Invalid name 'Size.include'%A?%");
});


test('name of a class and static method is passed to the sandbox as a string', function () {
	$templates = [
		'get.system' => '{=Size::/**/get.system(id)}',
		'Size.include' => '{=Size.include::get()}',
	];
	foreach ($templates as $name => $template) {
		$latte = createLatte();
		Assert::exception(fn() => $latte->compile($template), Latte\CompileException::class, "Invalid name '$name'%A?%");

		$latte->setPolicy(SecurityPolicy::createSafePolicy()->allowMethods(Size::class, SecurityPolicy::All));
		$latte->setSandboxMode();
		Assert::exception(fn() => $latte->renderToString($template), Latte\SecurityViolationException::class, 'Invalid callable.');
	}
});


test('filter, argument and type', function () {
	assertInvalidName('upper.system', '{=id|upper.system}');
	assertInvalidName('int.system', '{=(fn(int.system $x) => 1)|upper}');
});


test('name of an argument is passed to the sandbox as a string', function () {
	$latte = createLatte();
	$latte->addExtension(new Latte\Essential\TranslatorExtension(fn(...$args) => ''));
	$template = '{_hello, "a: system(id), b" => 2}';
	Assert::exception(fn() => $latte->compile($template), Latte\CompileException::class, "Invalid name 'a: system(id), b'%A?%");

	$latte->setPolicy(new PolicyLogger);
	$latte->setSandboxMode();
	Assert::contains("'translate', ['a: system(id), b' => 2])", $latte->compile($template));
});


test('subtraction from a constant and names in strings', function () {
	$latte = createLatte();
	Assert::same('90', $latte->renderToString('{=Size::Width-10}'));
	Assert::same('-8', $latte->renderToString('{=ArrayObject::ARRAY_AS_PROPS-10}'));
	Assert::same('2px', $latte->renderToString('{=ArrayObject::ARRAY_AS_PROPS.px}'));
	Assert::same('-3', $latte->renderToString('{=Size::get(b: 4)}'));
	Assert::same('Size', $latte->renderToString('{=Size::class}'));
	Assert::same('foo-bar foo.bar', $latte->renderToString('{=foo-bar} {=foo.bar}'));
	Assert::same('1 A-B', $latte->renderToString('{=[a-b => 1][a-b]} {=strtoupper(a-b)}'));
});
