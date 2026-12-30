<?php declare(strict_types=1);

/**
 * Test: error in compiled template is converted to CompileException.
 */

use Latte\Compiler\Nodes\{AuxiliaryNode, TemplateNode};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('ParseError thrown by eval is converted to CompileException with source', function () {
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
		'Error in template: %a%',
	);
	Assert::type(ParseError::class, $e->getPrevious());
});


test('CompileError thrown by eval', function () {
	$latte = createLatte();
	$e = Assert::exception(
		fn() => $latte->renderToString('{var $f = fn(static $x) => 1}'),
		Latte\CompileException::class,
		'Error in template: %a%static%a%',
	);
	Assert::type(CompileError::class, $e->getPrevious()); // ParseError in PHP 8.2
});
