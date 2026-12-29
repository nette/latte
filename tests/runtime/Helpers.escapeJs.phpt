<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\Helpers::escapeJs
 */

use Latte\Runtime\Helpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Test implements Latte\Runtime\HtmlStringable
{
	public function __toString(): string
	{
		return '<br>';
	}
}

Assert::same('null', Helpers::escapeJs(null));
Assert::same('""', Helpers::escapeJs(''));
Assert::same('1', Helpers::escapeJs(1));
Assert::same('"string"', Helpers::escapeJs('string'));
Assert::same('"\u003C/tag"', Helpers::escapeJs('</tag'));
Assert::same('"\u2028 \u2029 ]]\u003E \u003C!"', Helpers::escapeJs("\u{2028} \u{2029} ]]> <!"));
Assert::same('"\u003Cbr\u003E"', Helpers::escapeJs(new Test));
Assert::same('"\u003Cbr\u003E"', Helpers::escapeJs(new Latte\Runtime\Html('<br>')));

// characters with a meaning outside the literal are written as codes
$s = '<!--<script></script> &lt; ]]> \'; `${x}` */ // $1';
$res = Helpers::escapeJs([$s => $s]);
Assert::same(0, preg_match("#[<>&'`$]|\\*/#", $res));
Assert::same([$s => $s], json_decode($res, associative: true));
Assert::same('"https://nette.org/a/"', Helpers::escapeJs('https://nette.org/a/'));

// invalid UTF-8
Assert::same("\"foo \u{FFFD} bar\"", Helpers::escapeJs("foo \u{D800} bar")); // invalid codepoint high surrogates
Assert::same("\"foo \u{FFFD}\\\" bar\"", Helpers::escapeJs("foo \xE3\x80\x22 bar")); // stripped UTF
