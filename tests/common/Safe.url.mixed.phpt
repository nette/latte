<?php declare(strict_types=1);

/**
 * Test: auto-safe URL composed of several parts.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $template, mixed ...$params): string
{
	return createLatte()->renderToString($template, $params);
}


test('unsafe URL at the beginning', function () {
	$js = 'javascript:alert(1)';
	Assert::same('<a href="#x">', render('<a href="{$u}#x">', u: $js));
	Assert::same('<a href="/x">', render('<a href="{$u}/x">', u: $js));
	Assert::same('<a href=" ">', render('<a href=" {$u}">', u: $js));
	Assert::same('<a href="&Tab;">', render('<a href="&Tab;{$u}">', u: $js));
	Assert::same('<a href="x">', render('<a href={$u}x>', u: $js));
	Assert::same('<a href="">', render('<a href="{$u|noescape}">', u: $js));
	Assert::same('<form action="?x">', render('<form action="{$u}?x">', u: $js));
	Assert::same('<object data="/x"></object>', render('<object data="{$u}/x"></object>', u: $js));
	Assert::same('<a title="javascript:alert(1)/x">', render('<a title="{$u}/x">', u: $js));
});


test('scheme split into parts', function () {
	Assert::same('<a href="java">', render('<a href="{$a}{$b}">', a: 'java', b: 'script:alert(1)'));
	Assert::same('<a href="javascript">', render('<a href="{$a}{$b}">', a: 'javascript', b: ':alert(1)'));
	Assert::same('<a href="java">', render('<a href="java{$a}">', a: 'script:alert(1)'));
	Assert::same('<a href="">', render('<a href="{$a}{$b}">', a: null, b: 'javascript:alert(1)'));
});


test('safe scheme in a part of its own', function () {
	Assert::same('<a href="https://nette.org/cs">', render('<a href="{$a}{$b}/cs">', a: 'https://', b: 'nette.org'));
	Assert::same('<a href="https://nette.org">', render('<a href="{$a}//{$b}">', a: 'https:', b: 'nette.org'));
	Assert::same('<a href="mailto:a@b.cz">', render('<a href="{$a}{$b}">', a: 'mailto:', b: 'a@b.cz'));
	Assert::same('<a href="https:">', render('<a href="{$a}{$b}">', a: 'https:', b: 'javascript:alert(1)'));
});


test('parts inside tags', function () {
	$js = 'javascript:alert(1)';
	Assert::same('<a href="">', render('<a href="{if true}{$u}{/if}">', u: $js));
	Assert::same('<a href="#x">', render('<a href="{if false}/{else}{$u}{/if}#x">', u: $js));
	Assert::same('<a href="">', render('<a href="{if false}/{/if}{$u}">', u: $js));
	Assert::same('<a href="">', render('<a href="{foreach [1] as $_}{$u}{/foreach}">', u: $js));
	Assert::same('<a href="">', render('<a href="{block x}{$u}{/block}">', u: $js));
});


test('parts behind the scheme are not checked', function () {
	Assert::same('<a href="https://x.cz:80/a/b">', render('<a href="{$u}/b">', u: 'https://x.cz:80/a'));
	Assert::same('<a href="/b">', render('<a href="{$u}/b">', u: ''));
	Assert::same('<a href="/?t=12:30">', render('<a href="/?t={$t}">', t: '12:30'));
	Assert::same('<a href="https://x.cz/?t=12:30">', render('<a href="{$u}?t={$t}">', u: 'https://x.cz/', t: '12:30'));
	Assert::same('<a href="/?a&amp;t=12:30">', render('<a href="{$u}&amp;t={$t}">', u: '/?a', t: '12:30'));
	Assert::same('<a href="/?a=12:30">', render('<a href="{if true}/?a={$t}{/if}">', t: '12:30'));
	Assert::same('<a href="https://x.cz">', render('<a href="{$s}://x.cz">', s: 'https'));
	Assert::same('<img src="data:image/png;base64,a:b">', render('<img src="data:image/png;base64,{$i}">', i: 'a:b'));
});


test('check is turned off for a single part', function () {
	Assert::same('<a href="app:x#y">', render('<a href="{$u|nocheck}#y">', u: 'app:x'));
	Assert::same('<a href="/x">', render('<a href="/{$u|nocheck}">', u: 'x'));
	Assert::same('<a href="/x">', render('<a href="/{if true}{$u|nocheck}{/if}">', u: 'x'));
	Assert::same('<a href="a?b=app:x">', render('<a href="{$a}?b={$u|noCheck}">', a: 'a', u: 'app:x'));
	Assert::same('<a href="a#x">', render('<a href="{if true}{$a}#{$u|nocheck}{/if}">', a: 'a', u: 'x'));
	Assert::same('<a href="app:x#y">', render('<a href="{$u|noCheck}#y">', u: 'app:x'));
	Assert::match(
		'<img src="data:%a%;base64,b2s=">',
		render('<img src="{if true}{$i|dataStream}{else}/no.png{/if}">', i: 'ok'),
	);
	Assert::same('<a href="">', render('<a href="{if false}{$a|nocheck}{else}{$b}{/if}">', a: '', b: 'app:x'));
});


test('XML is not checked', function () {
	Assert::same('<a href="app:x#y"/>', render('{contentType xml}<a href="{$u}#y"/>', u: 'app:x'));
});


test('|nocheck is subject to the sandbox policy', function () {
	$latte = createLatte();
	$latte->setPolicy(Latte\Sandbox\SecurityPolicy::createSafePolicy());
	$latte->setSandboxMode();
	Assert::same('<a href="#x">', $latte->renderToString('<a href="{$u}#x">', ['u' => 'javascript:alert(1)']));
	Assert::exception(
		fn() => $latte->compile('<a href="{$u|nocheck}#x">'),
		Latte\SecurityViolationException::class,
		'Filter |nocheck is not allowed%a%',
	);
});
