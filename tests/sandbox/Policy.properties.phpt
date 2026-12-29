<?php declare(strict_types=1);

use Tester\{Assert, Expect};

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/Policy.Logger.php';


class MyClass
{
	public static $static = 1;
	public $bar = 1;
}


$latte = createLatte();
$latte->setCacheDirectory(getTempDir());

$policy = new PolicyLogger;
$latte->setPolicy($policy);
$latte->setSandboxMode();

$template = <<<'EOD'
	{var $class = MyClass}
	{=\MyClass::$static}
	{=$class::$static}

	{var $prop = bar}
	{=$obj -> bar}
	{=$obj->$prop}
	EOD;

$latte->compile($template);
Assert::equal(
	[
		'tags' => Expect::type('array'),
	],
	$policy->log,
);


$latte->renderToString($template, ['obj' => new MyClass]);
Assert::equal(
	[
		'tags' => Expect::type('array'),
		'properties' => [
			['MyClass', 'static'],
			['MyClass', 'static'],
			['MyClass', 'bar'],
			['MyClass', 'bar'],
		],
	],
	$policy->log,
);


Assert::same('1', $latte->renderToString('{=$obj instanceof $obj->bar}', ['obj' => (object) ['bar' => stdClass::class]]));
