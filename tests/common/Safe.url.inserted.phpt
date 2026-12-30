<?php declare(strict_types=1);

/**
 * Test: auto-safe URL with content inserted by other tags.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function render(string $template, array $files = []): string
{
	$latte = createLatte();
	$latte->setLoader(new Latte\Loaders\StringLoader(['main' => $template] + $files));
	$latte->setPolicy(Latte\Sandbox\SecurityPolicy::createSafePolicy());
	return $latte->renderToString('main', ['js' => 'javascript:alert(1)', 'app' => 'app:x']);
}


test('included block', function () {
	$define = '{define b}{$js}{/define}';
	Assert::same('<a href="">', render('<a href="{include b}">' . $define));
	Assert::same('<a href="">', render('<a href={include b}>' . $define));
	Assert::same('<a href=" #x">', render('<a href=" {include b}#x">' . $define));
	Assert::same('<a href="">', render('<a href="{include b|noescape}">' . $define));
	Assert::same('<a href="">', render('<a href="{include b|trim}">' . $define));
	Assert::same('<a href="">', render('<a href="{include b from lib}">', ['lib' => $define]));
	Assert::same('<a href="">', render('<a href="{if true}{include b}{/if}">' . $define));
	Assert::same('<a href="">', render('<a href="{if false}/{/if}{include b}">' . $define));
	Assert::same('<object data=""></object>', render('<object data="{include b}"></object>' . $define));
	Assert::same('<a title="javascript:alert(1)">', render('<a title="{include b}">' . $define));
});


test('included, sandboxed & embedded file', function () {
	Assert::same('<a href="">', render('<a href="{include file f}">', ['f' => '{$js}']));
	Assert::same('<a href="">', render('<a href="{include file f|noescape}">', ['f' => '{$js}']));
	Assert::same('<a href="">', render('<a href="{sandbox f, js: $js}">', ['f' => '{$js}']));
	Assert::same('<a href="">', render('<a href="{embed file f}{block a}1{/block}{/embed}">', ['f' => 'javascript:{block a}{/block}']));
});


test('block overridden by a child template', function () {
	$layout = '<a href="{block url}/default{/block}">';
	Assert::same('<a href="">', render('{layout lay}{block url}{$js}{/block}', ['lay' => $layout]));
	Assert::same('<a href="/child">', render('{layout lay}{block url}/child{/block}', ['lay' => $layout]));
	Assert::same('<a href="/default">', render('{layout lay}{block url}{include parent}{/block}', ['lay' => $layout]));
	Assert::same(
		'<a href="/?javascript:alert(1)">',
		render('{layout lay}{block url}{$js}{/block}', ['lay' => '<a href="/?{block url}{/block}">']),
	);
});


test('scheme split into parts', function () {
	Assert::same('<a href="java">', render('<a href="{include a}{include b}">{define a}java{/define}{define b}script:x{/define}'));
	Assert::same('<a href="java">', render('<a href="java{include b}">{define b}script:x{/define}'));
	Assert::same('<a href="">', render('<a href="{include b}">{define b}javascript&colon;x{/define}'));
	Assert::same('<a href="">', render('<a href="{include b}">{define b}java&#10;script:x{/define}'));
	Assert::same('<a href="">', render('<a href="{=\'javascript&colon;x\'|noescape}">'));
	Assert::same('<a href="">', render('<a href="{=\'javascript&#58x\'|noescape}">'));
	Assert::same('<a href="">', render('<a href="{=\'javascript&#x3a/x\'|noescape}">'));
});


test('control characters in front of the scheme', function () {
	Assert::same('<a href="">', render('<a href="{=\'&#1;javascript:x\'|noescape}">'));
	Assert::same('<a href="">', render('<a href="{include b|noescape}">{define b}&#x1F;javascript:{="x"}{/define}'));
	Assert::same('<a href="&#13;">', render('<a href="&#13;{$js}">'));
	Assert::same('<a href="&#x01;">', render('<a href="&#x01;{include b}">{define b}{$js}{/define}'));
	Assert::same('<a href="&#127;javascript:alert(1)">', render('<a href="&#127;{$js}">')); // not skipped by browsers
});


test('content of a block printed in one place and included into another', function () {
	Assert::same('<a href="/?javascript:alert(1)"><a href="">', render('<a href="/?{block b}{$js}{/block}"><a href="{include b}">'));
	Assert::same('<a title="javascript:alert(1)"><a href="">', render('<a title="{block b}{$js}{/block}"><a href="{include b}">'));
	Assert::same('<a href="/a"><a href="/a">', render('<a href="{block b}/a{/block}"><a href="{include b}">'));
	Assert::same(
		'<a href="/a?x&amp;y" title="/a?x&amp;y">/a?x&amp;y',
		render('<a href="{block b}/a?x&amp;y{/block}" title="{include b}">{include b}'),
	);
	Assert::same('<a href="app:x">', render('<a href="{block b}app:{="x"}{/block}">')); // the scheme is written by the author
});


test('safe URL', function () {
	$layout = ['lay' => '<a href="{block url}/{/block}">'];
	Assert::same('<a href="detail?time=12:30">', render('{layout lay}{block url}detail?time={="12:30"}{/block}', $layout));
	Assert::same('<a href="wiki/Help:Contents">', render('{layout lay}{block url}wiki/Help:Contents{/block}', $layout));
	$url = 'https://nette.org/?a=1&amp;b=2:3';
	Assert::same("<a href=\"$url\">", render('<a href="{include b}">{define b}' . $url . '{/define}'));
	Assert::same("<a href=\"\n\t$url\n\">", render("<a href=\"{include b}\">{define b}\n\t$url\n{/define}"));
	Assert::same('<a href="/detail?a:b">', render('<a href="/detail{include b}">{define b}?a:b{/define}'));
	Assert::same('<a href="/?a:b">', render('<a href="{if true}/?{include b}{/if}">{define b}a:b{/define}'));
});


test('check is turned off by |nocheck', function () {
	Assert::same('<a href="app:x">', render('<a href="{include b|nocheck}">{define b}{$app}{/define}'));
	Assert::same('<a href="app:x">', render('<a href="{include file f|noCheck|noescape}">', ['f' => '{$app}']));
	Assert::same('<a href="app:x">', render('{layout lay}{block url}{$app}{/block}', ['lay' => '<a href="{block url|nocheck}{/block}">']));
	Assert::same('<a href="">', render('<a href="{block url|nocheck}{$app}{/block}">')); // the print is checked on its own
	Assert::same('<a href="app:x">', render('<a href="{$app|nocheck|noescape}">'));
});


test('a tag may have a private modifier unrelated to filters', function () {
	$latte = createLatte();
	$latte->addExtension(new class extends Latte\Extension {
		public function getTags(): array
		{
			return ['linkPart' => fn(Latte\Compiler\Tag $tag) => new class extends Latte\Compiler\Nodes\StatementNode {
				private string $modifier = 'profile';


				public function print(Latte\Compiler\PrintContext $context): string
				{
					return $context->format('echo %dump;', $this->modifier);
				}


				public function &getIterator(): Generator
				{
					false && yield;
				}
			}];
		}
	});
	Assert::same('<a href="/profile">', $latte->renderToString('<a href="/{linkPart}">'));
});


test('XML is not checked', function () {
	Assert::same('<a href="app:x"/>', render('{contentType xml}<a href="{include b}"/>{define b}{$app}{/define}'));
});
