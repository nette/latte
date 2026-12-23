<?php declare(strict_types=1);

/**
 * Test: functions forbidden in the sandbox regardless of the policy.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function createSandbox(): Latte\Engine
{
	$latte = createLatte();
	$latte->setPolicy(SecurityPolicy::createSafePolicy()->allowFunctions(['filter_var', 'call_user_func', 'array_udiff', 'trim']));
	$latte->setSandboxMode();
	return $latte;
}


const Message = 'Function %a%() is always forbidden in the sandbox, register a custom function instead%A%';


test('call', function () {
	Assert::exception(
		fn() => createSandbox()->compile('{filter_var("1", 1024, [options => trim])}'),
		Latte\SecurityViolationException::class,
		'Function filter_var() is always forbidden in the sandbox, register a custom function instead (on line 1 at column 2)',
	);
	foreach (['{Filter_Var(1)}', '{call_user_func(trim, a)}', '{=array_udiff([], [], trim)}', '{do filter_var(...)}'] as $template) {
		Assert::exception(fn() => createSandbox()->compile($template), Latte\SecurityViolationException::class, Message);
	}
});


test('call by a name in string', function () {
	foreach (['{="filter_var"(1)}', '{="FILTER_VAR"(1)}', '{do "filter_var"(...)}'] as $template) {
		Assert::exception(fn() => createSandbox()->renderToString($template), Latte\SecurityViolationException::class, Message);
	}
});


test('function that is not allowed', function () {
	Assert::exception(
		fn() => createSandbox()->compile('{ob_start()}'),
		Latte\SecurityViolationException::class,
		'Function ob_start() is not allowed (on line 1 at column 2)',
	);
});


test('all functions allowed', function () {
	$latte = createLatte();
	$latte->setPolicy(@SecurityPolicy::createSafePolicy()->allowFunctions(SecurityPolicy::All)); // @ is deprecated
	$latte->setSandboxMode();
	foreach (['{filter_var(1)}', '{\filter_var(1)}', '{="\\\filter_var"(1)}'] as $template) {
		Assert::exception(fn() => $latte->renderToString($template), Latte\SecurityViolationException::class, Message);
	}
});


test('custom function of the same name', function () {
	$latte = createSandbox();
	$latte->addFunction('filter_var', fn($s) => "custom $s");
	Assert::same('custom 1', $latte->renderToString('{filter_var(1)}'));
	Assert::same('custom 1', $latte->renderToString('{="filter_var"(1)}'));
});


test('outside the sandbox', function () {
	Assert::same('1', createLatte()->renderToString('{filter_var(1)}'));
});
