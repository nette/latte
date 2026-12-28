<?php

/**
 * Test: {sandbox file}
 */

declare(strict_types=1);

use Tester\Assert;


require __DIR__ . '/../bootstrap.php';


$latte = new Latte\Engine;
$latte->setPolicy((new Latte\Sandbox\SecurityPolicy)->allowTags(['=']));
$latte->setLoader(new Latte\Loaders\StringLoader([
	'main' => 'before {sandbox inc.latte} after',
	'inc.latte' => 'included',
]));


Assert::exception(function () use ($latte) {
	$latte->renderToString('main');
}, LogicException::class, 'Sandbox is disabled because it is not secure in Latte 2. Please upgrade to the latest version of Latte.');
