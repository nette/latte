<?php declare(strict_types=1);

/**
 * Test: Compile errors.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

Assert::exception(
	fn() => $latte->compile("a\x00b"),
	Latte\CompileException::class,
	'Template contains control character \x0 (on line 1 at column 2)',
);

Assert::exception(
	fn() => $latte->compile('{'),
	Latte\CompileException::class,
	'Unexpected end, expecting end of Latte tag started on line 1 at column 1 (on line 1 at column 2)',
);

Assert::exception(
	fn() => $latte->compile('{foo'),
	Latte\CompileException::class,
	'Unexpected end, expecting end of Latte tag started on line 1 at column 1 (on line 1 at column 5)',
);

Assert::exception(
	fn() => $latte->compile("{* \n'abc}"),
	Latte\CompileException::class,
	'Unexpected end, expecting end of Latte comment started on line 1 at column 1 (on line 2 at column 6)',
);

Assert::exception(
	fn() => $latte->compile('{syntax double} {{a'),
	Latte\CompileException::class,
	'Unexpected end, expecting end of Latte tag started on line 1 at column 17 (on line 1 at column 20)',
);

Assert::exception(
	fn() => $latte->compile('{syntax double} {{a } b'),
	Latte\CompileException::class,
	"Unexpected '} b' (on line 1 at column 21)",
);

Assert::exception(
	fn() => $latte->compile('<! foo'),
	Latte\CompileException::class,
	'Unexpected end, expecting end of HTML tag (on line 1 at column 7)',
);

Assert::exception(
	fn() => $latte->compile("<a href='xx{* xx *}>"),
	Latte\CompileException::class,
	"Unexpected end, expecting ', end of HTML attribute started on line 1 at column 9 (on line 1 at column 21)",
);

Assert::exception(
	fn() => $latte->compile("<a n:href='xx>"),
	Latte\CompileException::class,
	"Unexpected end, expecting ', end of n:attribute started on line 1 at column 11 (on line 1 at column 15)",
);

Assert::exception(
	fn() => $latte->compile('<!-- xxx'),
	Latte\CompileException::class,
	'Unexpected end, expecting end of HTML comment started on line 1 at column 1 (on line 1 at column 9)',
);

Assert::exception(
	fn() => $latte->compile('Block{/block}'),
	Latte\CompileException::class,
	"Unexpected '{' (on line 1 at column 6)",
);

Assert::exception(
	fn() => $latte->compile("{var \n'abc}"),
	Latte\CompileException::class,
	'Unterminated string (on line 2 at column 1)',
);

Assert::exception(
	fn() => $latte->compile('{contentType xml}<a n:if=1></A>'),
	Latte\CompileException::class,
	"Unexpected '</A>', expecting </a> for element started on line 1 at column 18 (on line 1 at column 28)",
);

Assert::exception(
	fn() => $latte->compile('<a {if}n:href>'),
	Latte\CompileException::class,
	'Attribute n:href must not appear inside {tags} (on line 1 at column 8)',
);

Assert::exception(
	fn() => $latte->compile('<a></a foo>'),
	Latte\CompileException::class,
	"Unexpected 'foo', expecting end of HTML tag (on line 1 at column 8)",
);

Assert::exception(
	fn() => $latte->compile('<{if 1}{/if}>'),
	Latte\CompileException::class,
	'Only expression can be used as a HTML tag name (on line 1 at column 2)',
);

Assert::exception(
	fn() => $latte->compile('<{$foo}>'),
	Latte\CompileException::class,
	'Unexpected end, expecting </{$foo}> for element started on line 1 at column 1 (on line 1 at column 9)',
);

Assert::exception(
	fn() => $latte->compile('<{$foo}></{$bar}>'),
	Latte\CompileException::class,
	"Unexpected '</{\$bar}>', expecting </{\$foo}> for element started on line 1 at column 1 (on line 1 at column 9)",
);

Assert::exception(
	fn() => $latte->compile('<{$foo}>...</{if 1}{/if}>'),
	Latte\CompileException::class,
	'Only expression can be used as a HTML tag name (on line 1 at column 14)',
);

Assert::exception(
	fn() => $latte->compile('<a>...</{$foo}>'),
	Latte\CompileException::class,
	"Unexpected '</{\$foo}>', expecting </a> for element started on line 1 at column 1 (on line 1 at column 7)",
);

Assert::exception(
	fn() => $latte->compile('<{$foo}><span></{$foo}>'),
	Latte\CompileException::class,
	"Unexpected '</{\$foo}>', expecting </span> for element started on line 1 at column 9 (on line 1 at column 15)",
);

Assert::exception(
	fn() => $latte->compile('<{$foo}></span></{$foo}>'),
	Latte\CompileException::class,
	"Unexpected '</span>', expecting </{\$foo}> for element started on line 1 at column 1 (on line 1 at column 9)",
);

Assert::exception(
	fn() => $latte->compile('</{$foo}>'), // bogus tag
	Latte\CompileException::class,
	"Unexpected '{', expecting HTML name (on line 1 at column 3)",
);

Assert::exception(
	fn() => $latte->compile('<span title={if true}a b{/if}></span>'),
	Latte\CompileException::class,
	"Unexpected ' ', expecting {/if} (on line 1 at column 23)",
);

Assert::exception(
	fn() => $latte->compile('<span title={if true}"a"{/if}></span>'),
	Latte\CompileException::class,
	'Unexpected \'"\', expecting {/if} (on line 1 at column 22)',
);

Assert::exception(
	fn() => $latte->compile('<span {if true}title{/if}=a></span>'),
	Latte\CompileException::class,
	"Unexpected '=', expecting end of HTML tag (on line 1 at column 26)",
);

Assert::exception(
	fn() => $latte->compile('<span title{if true}{/if}=a></span>'),
	Latte\CompileException::class,
	"Unexpected '=', expecting end of HTML tag (on line 1 at column 26)",
);

Assert::exception(
	fn() => $latte->compile('<a n:href n:href>'),
	Latte\CompileException::class,
	'Found multiple attributes n:href (on line 1 at column 11)',
);

Assert::match(
	'<div c=comment -->',
	$latte->renderToString('<div c=comment {="--"}>'),
);

Assert::exception(
	fn() => $latte->compile('<a n:inner-syntax>'),
	Latte\CompileException::class,
	'Use n:syntax instead of n:inner-syntax (on line 1 at column 4)',
);

Assert::exception(
	fn() => $latte->compile('<a n:class class>'),
	Latte\CompileException::class,
	'It is not possible to combine class with n:class (on line 1 at column 4)',
);

Assert::exception(
	fn() => $latte->compile('<p title=""</p>'),
	Latte\CompileException::class,
	"Unexpected '</p>' (on line 1 at column 12)",
);

Assert::exception(
	fn() => $latte->compile('<p title=>'),
	Latte\CompileException::class,
	"Unexpected '>' (on line 1 at column 10)",
);

Assert::exception(
	fn() => $latte->compile('<a {$foo}<'),
	Latte\CompileException::class,
	"Unexpected '<' (on line 1 at column 10)",
);

Assert::exception(
	fn() => $latte->compile('{time() /}'),
	Latte\CompileException::class,
	'Unexpected /} in tag {=time() /} (on line 1 at column 1)',
);


// <script> & <style> must be closed
Assert::exception(
	fn() => $latte->compile('<STYLE>'),
	Latte\CompileException::class,
	'Unexpected end, expecting </STYLE> for element started on line 1 at column 1 (on line 1 at column 8)',
);

Assert::exception(
	fn() => $latte->compile('<script>'),
	Latte\CompileException::class,
	'Unexpected end, expecting </script> for element started on line 1 at column 1 (on line 1 at column 9)',
);

Assert::noError(
	fn() => $latte->compile('{contentType xml}<script>'),
);


// brackets balancing
Assert::exception(
	fn() => $latte->compile('{=)}'),
	Latte\CompileException::class,
	"Unexpected ')' (on line 1 at column 3)",
);

Assert::exception(
	fn() => $latte->compile('{=[(])}'),
	Latte\CompileException::class,
	"Unexpected ']' (on line 1 at column 5)",
);


// forbidden keywords
Assert::exception(
	fn() => $latte->compile('{= function test() }'),
	Latte\CompileException::class,
	"Unexpected 'test' (on line 1 at column 13)",
);

Assert::exception(
	fn() => $latte->compile('{= class test }'),
	Latte\CompileException::class,
	"Unexpected 'test' (on line 1 at column 10)",
);

Assert::exception(
	fn() => $latte->compile('{= return}'),
	Latte\CompileException::class,
	"Unexpected 'return' (on line 1 at column 4)",
);

Assert::noError( // prints 'yield'
	fn() => $latte->compile('{= yield}'),
);

Assert::exception(
	fn() => $latte->compile('{= yield $x}'),
	Latte\CompileException::class,
	"Unexpected '\$x' (on line 1 at column 10)",
);

Assert::exception(
	fn() => $latte->compile('{=`whoami`}'),
	Latte\CompileException::class,
	"Unexpected '`' (on line 1 at column 3)",
);

Assert::exception(
	fn() => $latte->compile('{$ʟ_tmp}'),
	Latte\CompileException::class,
	'Forbidden variable $ʟ_tmp (on line 1 at column 2)',
);

Assert::error(
	fn() => $latte->compile('{$__tmp}'),
	E_USER_DEPRECATED,
	'Using the $__tmp variable in the template is deprecated (on line 1 at column 2)',
);

Assert::error(
	fn() => $latte->compile('{$this}'),
	E_USER_DEPRECATED,
	'Using the $this variable in the template is deprecated (on line 1 at column 2)',
);

Assert::exception(
	fn() => $latte->compile('{$GLOBALS}'),
	Latte\CompileException::class,
	'Forbidden variable $GLOBALS (on line 1 at column 2)',
);


// unclosed macros
Assert::exception(
	fn() => $latte->compile('{if 1}'),
	Latte\CompileException::class,
	'Unexpected end, expecting {/if} (on line 1 at column 7)',
);

Assert::exception(
	fn() => $latte->compile('<p n:if=1><span n:if=1>'),
	Latte\CompileException::class,
	'Unexpected end, expecting </span> for element started on line 1 at column 11 (on line 1 at column 24)',
);

Assert::exception(
	fn() => $latte->compile('<p n:if=1><span n:if=1></i>'),
	Latte\CompileException::class,
	"Unexpected '</i>', expecting </span> for element started on line 1 at column 11 (on line 1 at column 24)",
);

Assert::exception(
	fn() => $latte->compile('{/if}'),
	Latte\CompileException::class,
	"Unexpected '{' (on line 1 at column 1)",
);

Assert::exception(
	fn() => $latte->compile('{if 1}{/foreach}'),
	Latte\CompileException::class,
	'Unexpected {/foreach}, expecting {/if} (on line 1 at column 7)',
);

Assert::exception(
	fn() => $latte->compile('{if 1}{/if 2}'),
	Latte\CompileException::class,
	"Unexpected '2', expecting end of tag in {/if} (on line 1 at column 12)",
);

Assert::exception(
	fn() => $latte->compile('<span n:if=1>{foreach $a as $b}</span>'),
	Latte\CompileException::class,
	'Unexpected end, expecting {/foreach} (on line 1 at column 39)',
);

Assert::exception(
	fn() => $latte->compile('<span n:if=1>{/if}'),
	Latte\CompileException::class,
	"Unexpected '{/if', expecting </span> for element started on line 1 at column 1 (on line 1 at column 14)",
);

Assert::exception(
	fn() => $latte->compile('{="\400"}'),
	Latte\CompileException::class,
	'Octal escape sequence \400 is greater than \377',
);

Assert::exception(
	fn() => $latte->compile(<<<'XX'
				{foreach [] as $item}
					<li><a n:tag-if="$iterator->odd"></li>
				{/foreach}
		XX),
	Latte\CompileException::class,
	"Unexpected '</li>', expecting </a> for element started on line 2 at column 8 (on line 2 at column 37)",
);

Assert::exception(
	fn() => $latte->compile('{0|escape}'),
	Latte\CompileException::class,
	"Filter 'escape' is not allowed (on line 1 at column 3)",
);

Assert::exception(
	fn() => $latte->compile('{$foo?->foo(...)}'),
	Latte\CompileException::class,
	'Cannot combine nullsafe operator with Closure creation (on line 1 at column 2)',
);

Assert::exception(
	fn() => $latte->compile('{$foo?->bar[0]->foo(...)}'),
	Latte\CompileException::class,
	'Cannot combine nullsafe operator with Closure creation (on line 1 at column 2)',
);
