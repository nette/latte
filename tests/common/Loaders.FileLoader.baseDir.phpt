<?php declare(strict_types=1);

/**
 * Test: FileLoader does not read files outside the base directory.
 */

use Latte\Loaders\FileLoader;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


/** every file exists and contains its own path */
class MemoryStream
{
	public $context;
	private string $data;


	public function stream_open(string $path): bool
	{
		$this->data = strtr($path, '\\', '/');
		return true;
	}


	public function stream_read(): string
	{
		[$res, $this->data] = [$this->data, ''];
		return $res;
	}


	public function stream_eof(): bool
	{
		return $this->data === '';
	}


	public function stream_stat(): array
	{
		return [];
	}


	public function url_stat(): array
	{
		return ['mode' => 0o100644];
	}
}


$temp = getTempDir();
mkdir("$temp/base/sub", recursive: true);
file_put_contents("$temp/base/main.latte", 'main');
file_put_contents("$temp/base/sub/inner.latte", 'inner');
file_put_contents("$temp/secret.txt", 'secret');

const Outside = [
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
	Assert::same('inner', $loader->getContent('sub//inner.latte'));
	Assert::same('inner', $loader->getContent($loader->getReferredName('sub/inner.latte', 'main.latte')));
	Assert::same('main', $loader->getContent($loader->getReferredName('../main.latte', 'sub/inner.latte')));

	foreach (Outside as $name) {
		Assert::exception(
			fn() => $loader->getContent($name),
			Latte\RuntimeException::class,
			"Template '%A%' is not within the allowed path '%a%'.",
		);
		Assert::exception(
			fn() => $loader->getContent($loader->getReferredName($name, 'main.latte')),
			Latte\RuntimeException::class,
			"Template '%A%' is not within the allowed path '%a%'.",
		);
	}
}


test('directory with the same prefix is outside', function () use ($temp) {
	mkdir("$temp/base2");
	file_put_contents("$temp/base2/x.latte", 'x');
	$loader = new FileLoader("$temp/base");
	Assert::exception(
		fn() => $loader->getContent('../base2/x.latte'),
		Latte\RuntimeException::class,
		"Template '%A%' is not within the allowed path '%a%'.",
	);
});


test('base directory must be absolute', function () {
	foreach (['', '.', './', '..', '../', 'templates', './templates', 'c:templates'] as $baseDir) {
		Assert::exception(
			fn() => new FileLoader($baseDir),
			InvalidArgumentException::class,
			"Base directory must be an absolute path, '$baseDir' given.",
		);
	}
});


test('base directory in a stream', function () {
	stream_wrapper_register('memory', MemoryStream::class);
	foreach (['memory://root/base', 'memory://root/base/'] as $baseDir) {
		$loader = new FileLoader($baseDir);
		Assert::same('memory://root/base/main.latte', $loader->getContent('main.latte'));
		Assert::same('memory://root/base/main.latte', $loader->getContent('sub//../main.latte'));
		Assert::exception(
			fn() => $loader->getContent('/../secret.txt'),
			Latte\RuntimeException::class,
			"Template '%a%' is not within the allowed path 'memory://root%a%'.",
		);
	}

	$loader = new FileLoader;
	Assert::same(
		'memory://root/base/inner.latte',
		strtr($loader->getReferredName('inner.latte', 'memory://root/base/main.latte'), '\\', '/'),
	);
});


test('tags of a template', function () use ($temp) {
	file_put_contents("$temp/base/include.latte", '{include "/../secret.txt"}');
	file_put_contents("$temp/base/layout.latte", '{layout "sub//../../secret.txt"}');
	$latte = createLatte();
	$latte->setLoader(new FileLoader("$temp/base/"));
	foreach (['include.latte', 'layout.latte', '/../secret.txt'] as $name) {
		Assert::exception(
			fn() => $latte->renderToString($name),
			Latte\RuntimeException::class,
			"Template '%A%' is not within the allowed path '%a%'.",
		);
	}
});
