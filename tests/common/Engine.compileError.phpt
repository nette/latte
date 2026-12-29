<?php declare(strict_types=1);

/**
 * Test: code refused by PHP is reported as CompileException pointing to the template.
 */

use Latte\Compiler\Nodes\{AuxiliaryNode, TemplateNode};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('code without the position in the template', function () {
	$latte = new Latte\Engine;
	$latte->setLoader(new Latte\Loaders\StringLoader(['main' => 'ok']));
	$latte->addExtension(new class extends Latte\Extension {
		public function getPasses(): array
		{
			return [
				'injectInvalidCode' => function (TemplateNode $node) {
					$node->main->append(new AuxiliaryNode(fn() => 'this is not valid PHP;'));
				},
			];
		}
	});

	$e = Assert::exception(
		fn() => $latte->renderToString('main'),
		Latte\CompileException::class,
		'Error in generated code: %a% (on line %d%)',
	);
	Assert::type(ParseError::class, $e->getPrevious());
	Assert::contains('this is not valid PHP', explode("\n", $e->sourceCode)[$e->position->line - 1]);
	Assert::same('main (compiled)', $e->sourceName);
});


$template = "<p>\n{var \$f = fn(static \$x) => 1}";

test('without cache', function () use ($template) {
	$latte = createLatte();
	$e = Assert::exception(
		fn() => $latte->renderToString($template),
		Latte\CompileException::class,
		'Error in template: %a%static%a% (on line 2 at column 1)',
	);
	Assert::type(CompileError::class, $e->getPrevious()); // ParseError in PHP 8.2
	Assert::same($template, $e->sourceCode);
	Assert::same($template, $e->sourceName);
});


test('with cache, when the file is created and when it already exists', function () use ($template) {
	$dir = getTempDir();
	Tester\Helpers::purge($dir); // IDs of processes are reused
	for ($i = 0; $i < 2; $i++) {
		$latte = createLatte();
		$latte->setCacheDirectory($dir);
		$e = Assert::exception(
			fn() => $latte->renderToString($template),
			Latte\CompileException::class,
			'Error in template: %a%static%a% (on line 2 at column 1)',
		);
		Assert::type(CompileError::class, $e->getPrevious());
		Assert::same($template, $e->sourceCode);
		Assert::count(1, glob("$dir/*.php"));
	}
});


test('compiled file without the template', function () use ($template) {
	$dir = getTempDir();
	file_put_contents("$dir/page.latte", $template);
	$render = function () use ($dir) {
		$latte = new Latte\Engine;
		$latte->setCacheDirectory($dir);
		$latte->setAutoRefresh(false);
		$latte->renderToString("$dir/page.latte");
	};
	Assert::exception($render, Latte\CompileException::class, 'Error in template: %a%');

	unlink("$dir/page.latte");
	$e = Assert::exception(
		$render,
		Latte\CompileException::class,
		'Error in generated code: %a%static%a% (on line %d%)',
	);
	Assert::type(CompileError::class, $e->getPrevious());
	Assert::contains('static $x', explode("\n", $e->sourceCode)[$e->position->line - 1]);
});
