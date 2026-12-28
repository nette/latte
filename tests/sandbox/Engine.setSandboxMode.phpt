<?php

declare(strict_types=1);

use Tester\Assert;


require __DIR__ . '/../bootstrap.php';


$latte = new Latte\Engine;
$latte->setLoader(new Latte\Loaders\StringLoader);
$latte->setPolicy((new Latte\Sandbox\SecurityPolicy)->allowTags(['=']));

Assert::same('hello', $latte->renderToString('{var $abc}{="trim"("hello ")}'));


Assert::exception(function () use ($latte) {
	$latte->setSandboxMode();
}, LogicException::class, 'Sandbox is disabled because it is not secure in Latte 2. Please upgrade to the latest version of Latte.');

Assert::same($latte, $latte->setSandboxMode(false));
