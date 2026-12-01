<?php declare(strict_types=1);

/**
 * Test: Helpers::guessTemplatePosition() names the template file in errors triggered while compiling or rendering it
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('deprecation while compiling names the template file', function () {
	$latte = new Latte\Engine;
	Assert::error(
		fn() => $latte->compile(__DIR__ . '/templates/deprecated.latte'),
		E_USER_DEPRECATED,
		"Positional argument after a named argument is deprecated (in '...%ds%templates%ds%deprecated.latte' on line 2 at column 21)",
	);
});


test('deprecation while compiling names the template file of a loader with base directory', function () {
	$latte = new Latte\Engine;
	$latte->setLoader(new Latte\Loaders\FileLoader(__DIR__ . '/templates'));
	Assert::error(
		fn() => $latte->compile('deprecated.latte'),
		E_USER_DEPRECATED,
		"Positional argument after a named argument is deprecated (in '...%ds%templates%ds%deprecated.latte' on line 2 at column 21)",
	);
});


test('deprecation of a missing comma names the template file', function () {
	$latte = new Latte\Engine;
	$latte->addExtension(new class extends Latte\Extension {
		public function getTags(): array
		{
			return ['foo' => function (Latte\Compiler\Tag $tag) {
				$tag->parser->parseUnquotedStringOrExpression();
				$tag->parser->consumeCommaBeforeArguments(strict: false);
				$tag->parser->parseArguments();
				return new Latte\Compiler\Nodes\NopNode;
			}];
		}
	});
	Assert::error(
		fn() => $latte->compile(__DIR__ . '/templates/missing-comma.latte'),
		E_USER_DEPRECATED,
		"Missing comma before tag arguments in '...%ds%templates%ds%missing-comma.latte' on line 1 at column 11.",
	);
});


test('deprecation while compiling a template that is not a file has only the position', function () {
	$latte = new Latte\Engine;
	$latte->setLoader(new Latte\Loaders\StringLoader);
	Assert::error(
		fn() => $latte->compile('{define foo}{/define}{include foo, a: 1, 2}'),
		E_USER_DEPRECATED,
		'Positional argument after a named argument is deprecated (on line 1 at column 42)',
	);
});


test('warning while rendering names the template file', function () {
	$latte = new Latte\Engine;
	$latte->setCacheDirectory(getTempDir()); // is required to output position
	$latte->setFeature(Latte\Feature::MigrationWarnings);
	Assert::error(
		fn() => $latte->renderToString(__DIR__ . '/templates/warning.latte'),
		E_USER_WARNING,
		"Behavior change for attribute 'title' with value null: previously it rendered as title=\"\", now the attribute is omitted (in '...%ds%templates%ds%warning.latte' on line 1 at column 17)",
	);
});
