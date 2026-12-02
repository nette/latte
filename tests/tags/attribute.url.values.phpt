<?php declare(strict_types=1);

/**
 * Test: values of a URL attribute in href={...} and in n:attr.
 */

use Latte\Runtime\TrustedUrl;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class StringableUrl implements Stringable
{
	public function __toString(): string
	{
		return '/str';
	}
}


function renderUrl(string $template, mixed $value, ?string $warning = null): string
{
	$latte = createLatte();
	$render = fn() => $latte->renderToString($template, ['x' => $value]);
	if ($warning === null) {
		return $render();
	}

	$res = null;
	Assert::error(function () use ($render, &$res) {
		$res = $render();
	}, E_USER_WARNING, $warning);
	return $res;
}


$forms = [
	'expr' => '<a href={$x}>',
	'n:attr' => '<a n:attr="href => $x">',
];

foreach ($forms as $name => $template) {
	test("$name: valid values", function () use ($template) {
		Assert::same('<a href="/ok">', renderUrl($template, '/ok'));
		Assert::same('<a href="">', renderUrl($template, 'javascript:alert(1)'));
		Assert::same('<a>', renderUrl($template, null));
		Assert::same('<a href="123">', renderUrl($template, 123));
		Assert::same('<a href="/str">', renderUrl($template, new StringableUrl));
		Assert::same('<a href="javascript:alert(1)">', renderUrl($template, new TrustedUrl('javascript:alert(1)')));
	});

	test("$name: invalid values", function () use ($template) {
		Assert::same('<a>', renderUrl($template, [1, 2], "Invalid value for attribute 'href': array is not allowed."));
		Assert::same('<a>', renderUrl($template, new stdClass, "Invalid value for attribute 'href': stdClass is not allowed."));
	});
}

test('expr: bool', function () use ($forms) {
	Assert::same('<a>', renderUrl($forms['expr'], true, "Invalid value for attribute 'href': bool is not allowed."));
	Assert::same('<a>', renderUrl($forms['expr'], false, "Invalid value for attribute 'href': bool is not allowed."));
});

test('n:attr: bool toggles the attribute', function () use ($forms) {
	Assert::same('<a href>', renderUrl($forms['n:attr'], true));
	Assert::same('<a>', renderUrl($forms['n:attr'], false));
});
