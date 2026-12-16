<?php declare(strict_types=1);

/**
 * Test: attribute type can be used only once in <script>
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $template, mixed ...$params): string
{
	return createLatte()->renderToString($template, $params + ['x' => 'alert(1)']);
}


test('type written twice', function () {
	$message = 'Attribute type is used multiple times in <script> (on line 1 at column %d%)';
	foreach ([
		'<script type="module" type="text/html">{$x}</script>',
		'<script type={$t} TYPE="text/html">{$x}</script>',
		'<script {if true}type="module"{/if} type="text/html">{$x}</script>',
		'<script {if true}type={$t}{/if} type="text/html">{$x}</script>',
		'<script type="text/html" {if true}type="module"{/if}>{$x}</script>',
	] as $template) {
		Assert::exception(
			fn() => createLatte()->compile($template),
			Latte\CompileException::class,
			$message,
		);
	}
});


test('type printed by n:attr next to the written one', function () {
	foreach ([
		'<script n:attr="type => $t" type="text/html">{$x}</script>',
		'<script type="text/html" n:attr="type => $t">{$x}</script>',
		'<script n:attr="[type => $t]" type="text/html">{$x}</script>',
	] as $template) {
		Assert::exception(
			fn() => render($template, t: 'module'),
			Latte\RuntimeException::class,
			"Attribute 'type' in n:attr is already present in <script>.",
		);
	}

	Assert::exception(
		fn() => render('<script n:attr="$attrs" type="text/html">{$x}</script>', attrs: ['TYPE' => 'module']),
		Latte\RuntimeException::class,
		"Attribute 'TYPE' in n:attr is already present in <script>.",
	);
	Assert::same(
		'<script id="a" type="text/html">alert(1)</script>',
		render('<script n:attr="id => a, type => null" type="text/html">{$x}</script>'),
	);
});


test('a single type', function () {
	Assert::same(
		'<script type="module">"alert(1)"</script>',
		render('<script n:attr="type => $t">{$x}</script>', t: 'module'),
	);
	Assert::same(
		'<script type="module">"alert(1)"</script>',
		render('<script {if true}type="module"{else}type="text/html"{/if}>{$x}</script>'),
	);
	Assert::same(
		'<script data-a=\'{"type":1}\' type="text/html">alert(1)</script>',
		render('<script data-a={[type => 1]} type="text/html">{$x}</script>'),
	);
});


test('other elements', function () {
	Assert::same(
		'<input type="a" type="text">',
		render('<input n:attr="type => a" type="text">'),
	);
});
