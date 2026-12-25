<?php declare(strict_types=1);

use Latte\Compiler\PhpHelpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


Assert::match(
	<<<'XX'
		<?php echo 'xy';
		XX,
	PhpHelpers::optimizeEcho(<<<'XX'
		<?php echo 'x'; echo 'y';
		XX),
);


Assert::same(
	"<?php echo 'xy'; echo f(1); echo 'z'; echo 'a' . 'b';",
	PhpHelpers::optimizeEcho("<?php echo 'x'; echo 'y'; echo f(1); echo 'z'; echo 'a' . 'b';"),
);


Assert::match(
	<<<'XX'
		<?php echo "\\n"; echo 'x'; echo "\\n"; echo 'y';
		XX,
	PhpHelpers::optimizeEcho(<<<'XX'
		<?php echo "\\n"; echo 'x'; echo "\\n"; echo 'y';
		XX),
);


test('the only statement of a control structure is not merged', function () {
	foreach (['if ($x)', 'if ($x) { } else', 'foreach ($a as $b)', 'while (f())'] as $control) {
		Assert::same(
			"<?php echo 'ab'; $control echo 'c'; echo 'de';",
			PhpHelpers::optimizeEcho("<?php echo 'a'; echo 'b'; $control echo 'c'; echo 'd'; echo 'e';"),
		);
	}

	Assert::same(
		"<?php if (\$x) { echo 'ab'; } else { echo 'cd'; }  echo 'ef';",
		PhpHelpers::optimizeEcho("<?php if (\$x) { echo 'a'; echo 'b'; } else { echo 'c'; echo 'd'; }  echo 'e'; echo 'f';"),
	);
	Assert::same(
		"<?php if (\$x): echo 'ab'; endif; /* c */ echo 'cd';",
		PhpHelpers::optimizeEcho("<?php if (\$x): echo 'a'; echo 'b'; endif; /* c */ echo 'c'; echo 'd';"),
	);
});


test('only a backslash and an apostrophe are escaped in a string', function () {
	Assert::same(
		<<<'XX'
			<?php echo 'C:\\new it\'s \\ \\0';
			XX,
		PhpHelpers::optimizeEcho(<<<'XX'
			<?php echo 'C:\new'; echo ' it\'s'; echo ' \\ \0';
			XX),
	);
});


test('a string that is not printed stays', function () {
	Assert::same("<?php echo 'a'; 'b'; echo 'c';", PhpHelpers::optimizeEcho("<?php echo 'a'; 'b'; echo 'c';"));
});
