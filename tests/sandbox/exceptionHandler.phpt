<?php

declare(strict_types=1);

use Tester\Assert;


require __DIR__ . '/../bootstrap.php';


$latte = new Latte\Engine;
$latte->setExceptionHandler(function () use (&$args) {
	$args = func_get_args();
});
$latte->setPolicy((new Latte\Sandbox\SecurityPolicy)->allowTags(['=']));
$latte->setLoader(new Latte\Loaders\StringLoader([
	'main' => 'before {sandbox inc.latte} after',
	'inc.latte' => 'included',
]));

Assert::same(
	'before  after',
	$latte->renderToString('main')
);
Assert::type(LogicException::class, $args[0]);
Assert::same(
	'Sandbox is disabled because it is not secure in Latte 2. Please upgrade to the latest version of Latte.',
	$args[0]->getMessage()
);
Assert::type(Latte\Runtime\Template::class, $args[1]);
