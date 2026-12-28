<?php declare(strict_types=1);

/**
 * Test: strings of a sandboxed template cannot become PHP code.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function forbidden(): string
{
	Assert::fail('Forbidden function was called.');
}


function createSandbox(): Latte\Engine
{
	$latte = createLatte();
	$latte->setPolicy(SecurityPolicy::createSafePolicy());
	$latte->setSandboxMode();
	return $latte;
}


test('placeholder of the code generator in a string', function () {
	$latte = createSandbox();
	$php = '.forbidden().';
	foreach (['%0.node', '%1.node', '%1.raw', '%1.dump', '%1.args', '%2.line', '%0.modify(1)', '%0.escape(1)', '%node', '%raw'] as $s) {
		Assert::same($php, $latte->renderToString("{='$php'|replace: '$s', ''}"));
		Assert::same("$s-$s", $latte->renderToString("{='$s'|replace: 'x', '$s'}-{\$x|replace: 'x', '$s'}", ['x' => 'x']));
		Assert::same("<a title=\"$php\">", $latte->renderToString("<a title={='$php'|replace: '$s', ''}>"));
		Assert::same("<a title=\"$php \">", $latte->renderToString("<a title=\"{='$php'|replace: '$s', ''} \">"));
		Assert::same("<a href=\"$php\">", $latte->renderToString("<a href={='$php'|replace: '$s', ''}>"));
		Assert::same($php, $latte->renderToString("{block|replace: '$s', ''}$php{/block}"));
	}
});
