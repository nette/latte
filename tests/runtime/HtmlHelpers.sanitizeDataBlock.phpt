<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\HtmlHelpers::sanitizeDataBlock
 */

use Latte\Runtime\HtmlHelpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


Assert::same('', HtmlHelpers::sanitizeDataBlock(''));
Assert::same('< & \' " > </p> </style>', HtmlHelpers::sanitizeDataBlock('< & \' " > </p> </style>'));
Assert::same('foo <\/script> <\/SCRIPT', HtmlHelpers::sanitizeDataBlock('foo </script> </SCRIPT'));
Assert::same('foo <\/script>', HtmlHelpers::sanitizeDataBlock('foo <\/script>'));

// <script> in a comment
Assert::same('<!--<\script>', HtmlHelpers::sanitizeDataBlock('<!--<script>'));
Assert::same("<!-- \n <\\SCRIPT <\\script -->", HtmlHelpers::sanitizeDataBlock("<!-- \n <SCRIPT <script -->"));
Assert::same('<!-- <\/script> <\script -->', HtmlHelpers::sanitizeDataBlock('<!-- </script> <script -->'));
Assert::same('<!-- a --> <script> <!-- b -->', HtmlHelpers::sanitizeDataBlock('<!-- a --> <script> <!-- b -->'));

// invalid UTF-8
Assert::same("foo \xE3\x80\x22 bar", HtmlHelpers::sanitizeDataBlock("foo \xE3\x80\x22 bar"));

// long input
foreach (['<', '</', '</scrip', '<!-', '<!--', '<!-- <', '--'] as $s) {
	$s = str_repeat($s, 10_000);
	Assert::same($s, HtmlHelpers::sanitizeDataBlock($s));
}
Assert::same(str_repeat('<!--<\script', 10_000), HtmlHelpers::sanitizeDataBlock(str_repeat('<!--<script', 10_000)));


test('long content', function () {
	foreach (['<!--' . str_repeat('-', 2_000_000), str_repeat('<!-- <a> -->', 200_000), '<!--' . str_repeat('<!', 1_000_000)] as $s) {
		Assert::true(HtmlHelpers::sanitizeDataBlock($s) === $s);
	}
});
