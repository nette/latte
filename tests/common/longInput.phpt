<?php declare(strict_types=1);

/**
 * Test: compilation and time linear to the length of template.
 */

use Latte\Compiler\Nodes\{FragmentNode, TextNode};
use Latte\Compiler\PhpHelpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('many fragments appended to a fragment', function () {
	$fragment = new FragmentNode;
	$item = new FragmentNode([new TextNode('a'), new TextNode('b')]);
	assertFast(function () use ($fragment, $item) {
		for ($i = 0; $i < 70_000; $i++) {
			$fragment->append($item);
		}
	});
	Assert::count(140_000, $fragment->children);
});


test('many echo statements', function () {
	$code = '<?php ' . str_repeat("echo '<b></b><b></b>'; ", 60_000);
	$expected = "<?php echo '" . str_repeat('<b></b><b></b>', 60_000) . "'; ";
	assertFast(fn() => Assert::same($expected, PhpHelpers::optimizeEcho($code)));
});
