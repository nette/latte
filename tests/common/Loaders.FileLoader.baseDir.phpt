<?php

/**
 * Test: FileLoader does not read files outside the base directory.
 */

declare(strict_types=1);

use Latte\Loaders\FileLoader;
use Tester\Assert;


require __DIR__ . '/../bootstrap.php';


$temp = getTempDir();
mkdir("$temp/base/sub", 0777, true);
file_put_contents("$temp/base/main.latte", 'main');
file_put_contents("$temp/base/sub/inner.latte", 'inner');
file_put_contents("$temp/secret.txt", 'secret');

$outside = [
	'../secret.txt',
	'/../secret.txt',
	'//../secret.txt',
	'\..\secret.txt',
	'\\\..\\\secret.txt',
	'./../secret.txt',
	'.//../secret.txt',
	'sub/../../secret.txt',
	'sub//../../secret.txt',
	'sub/..//../secret.txt',
	"sub\n/../../secret.txt",
	'..',
	'/..',
];


foreach (["$temp/base", "$temp/base/", "$temp/base//", "$temp\\base\\", "$temp/base/sub/.."] as $baseDir) {
	$loader = new FileLoader($baseDir);

	Assert::same('main', $loader->getContent('main.latte'));
	Assert::same('main', $loader->getContent('/main.latte'));
	Assert::same('main', $loader->getContent('sub/../main.latte'));
	Assert::same('main', $loader->getContent('sub//../main.latte'));
	Assert::same('inner', $loader->getContent('sub//inner.latte'));
	Assert::same('inner', $loader->getContent($loader->getReferredName('sub/inner.latte', 'main.latte')));
	Assert::same('main', $loader->getContent($loader->getReferredName('../main.latte', 'sub/inner.latte')));

	foreach ($outside as $name) {
		Assert::exception(function () use ($loader, $name) {
			$loader->getContent($name);
		}, Latte\RuntimeException::class, "Template '%A%' is not within the allowed path '%a%'.");

		Assert::exception(function () use ($loader, $name) {
			$loader->getContent($loader->getReferredName($name, 'main.latte'));
		}, Latte\RuntimeException::class, "Template '%A%' is not within the allowed path '%a%'.");
	}

	Assert::exception(function () use ($loader) { // slashes behind a colon are kept
		$loader->getContent('x://../../../secret.txt');
	}, Latte\RuntimeException::class);
}


// directory with the same prefix is outside
mkdir("$temp/base2");
file_put_contents("$temp/base2/x.latte", 'x');
Assert::exception(function () use ($temp) {
	(new FileLoader("$temp/base"))->getContent('../base2/x.latte');
}, Latte\RuntimeException::class, "Template '%A%' is not within the allowed path '%a%'.");


// tags of a template
file_put_contents("$temp/base/include.latte", '{include "/../secret.txt"}');
file_put_contents("$temp/base/layout.latte", '{layout "sub//../../secret.txt"}');
$latte = new Latte\Engine;
$latte->setLoader(new FileLoader("$temp/base/"));
foreach (['include.latte', 'layout.latte', '/../secret.txt'] as $name) {
	Assert::exception(function () use ($latte, $name) {
		$latte->renderToString($name);
	}, Latte\RuntimeException::class, "Template '%A%' is not within the allowed path '%a%'.");
}
