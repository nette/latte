<?php declare(strict_types=1);

/**
 * Test: clone runs __clone() only when the policy allows it.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Plain
{
	public int $value = 1;
}


class Cloneable
{
	public int $value = 1;


	public function __clone()
	{
		$this->value++;
	}
}


$latte = createLatte();
$latte->setSandboxMode();
$policy = SecurityPolicy::createSafePolicy()
	->allowProperties(Plain::class, ['value'])
	->allowProperties(Cloneable::class, ['value']);
$latte->setPolicy($policy);

$plain = new Plain;
Assert::same('2 1', $latte->renderToString('{var $c = clone $obj}{do $c->value = 2}{$c->value} {$obj->value}', ['obj' => $plain]));

Assert::exception(
	fn() => $latte->renderToString('{=(clone $obj)->value}', ['obj' => new Cloneable]),
	Latte\SecurityViolationException::class,
	'Calling Cloneable::__clone() is not allowed.',
);

$policy->allowMethods(Cloneable::class, ['__clone']);
Assert::same('2', $latte->renderToString('{=(clone $obj)->value}', ['obj' => new Cloneable]));
