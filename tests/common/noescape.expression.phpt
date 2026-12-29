<?php declare(strict_types=1);

/**
 * Test: |noescape converts the whole expression to string.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

foreach ([
	'<p>%s</p>',
	'<textarea>%s</textarea>',
	'<title>%s</title>',
	'<p title="%s"></p>',
	'<iframe srcdoc="%s"></iframe>',
	'<p onclick="%s"></p>',
	'<script>%s</script>',
	'<style>%s</style>',
	'<script type="text/html">%s</script>',
	'<script type="text/csv">%s</script>',
] as $context) {
	foreach ([
		'$x ?? 5' => '5',
		'$x + 1' => '1',
		'$x ? 1 : 2' => '2',
		'(false or true) ? 7 : 8' => '7',
		'5' => '5',
	] as $expr => $expected) {
		Assert::same(
			sprintf($context, $expected),
			$latte->renderToString(sprintf($context, "{=$expr|noescape}"), ['x' => null]),
			"$context $expr",
		);
	}
}
