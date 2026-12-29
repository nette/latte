<?php declare(strict_types=1);

// Types that are keywords

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

foreach (['mixed', 'callable', 'self', 'parent', 'array', 'iterable', '?callable', 'callable|int', '\\Foo', 'Foo'] as $type) {
	Assert::contains("fn($type \$x) => 1", $latte->compile("{=(fn($type \$x) => 1) ? 1}"), $type);
}

foreach (['mixed', 'void', 'static', 'never', 'callable'] as $type) {
	Assert::contains("fn(): $type => 1", $latte->compile("{=(fn(): $type => 1) ? 1}"), $type);
}

Assert::same('6', $latte->renderToString('{=(fn(callable $f, mixed $x): mixed => $f($x))(fn($x) => $x * 2, 3)}'));
