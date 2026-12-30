<?php declare(strict_types=1);

/**
 * Test: error of an expression refused by PHP points to the tag that holds it.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();
$latte->addExtension(new Latte\Essential\RawPhpExtension);

foreach ([ // the expression is on the second line
	"\n{=%expr%}",
	"\n{\$a|truncate: %expr%}",
	"<a\nhref=\"{=%expr%}\">x</a>",
	"<a\ntitle={=%expr%}>x</a>",
	"<a\nn:class=\"%expr%\">x</a>",
	"<a\nn:attr=\"title: %expr%\">x</a>",
	"<p\nn:tag=\"%expr%\">x</p>",
	"\n<p n:tag-if=\"%expr%\">x</p>",
	"\n<p n:if=\"%expr%\">x</p>",
	"\n{if %expr%}x{/if}",
	"{if \$a}\n{elseif %expr%}x{/if}",
	"{if}x\n{/if %expr%}",
	"{if}x{else}y\n{/if %expr%}",
	"\n{switch %expr%}{case 1}x{/switch}",
	"{switch \$a}\n{case %expr%}x{/switch}",
	"\n{foreach [%expr%] as \$i}x{/foreach}",
	"\n{for \$i = %expr%; \$i < 1; \$i++}x{/for}",
	"\n{for \$i = 0; \$i < %expr%; \$i++}x{/for}",
	"\n{for \$i = 0; \$i < 1; \$i = %expr%}x{/for}",
	"\n{while %expr%}x{/while}",
	"{while}x\n{/while %expr%}",
	"{foreach \$a as \$i}\n{iterateWhile %expr%}x{/iterateWhile}{/foreach}",
	"{foreach \$a as \$i}{iterateWhile}x\n{/iterateWhile %expr%}{/foreach}",
	"{foreach \$a as \$i}\n{ifchanged %expr%}x{/ifchanged}{/foreach}",
	"{foreach \$a as \$i}\n{ifchanged %expr%}x{else}y{/ifchanged}{/foreach}",
	"{foreach \$a as \$i}\n{breakIf %expr%}{/foreach}",
	"\n{var \$x = %expr%}",
	"\n{capture \$x[%expr%]}x{/capture}",
	"\n{capture \$x|truncate: %expr%}x{/capture}",
	"\n{parameters \$x = %expr%}{\$x}",
	"\n{define foo, \$x = %expr%}{\$x}{/define}",
	"\n{define \"a\$a\" . %expr%}x{/define}",
	"\n{block|truncate: %expr%}x{/block}",
	"\n{block foo|truncate: %expr%}x{/block}",
	"\n{block \"a\$a\" . %expr%}x{/block}",
	"\n{block \"a\$a\"|truncate: %expr%}x{/block}",
	"\n{include file %expr%}",
	"\n{include 'x.latte', a: %expr%}",
	"\n{include 'x.latte'|truncate: %expr%}",
	"\n{include foo from %expr%}",
	"\n{embed file %expr%}{/embed}",
	"\n{layout %expr%}",
	"\n{layout 'x.latte', a: %expr%}",
	"\n{import %expr%}",
	"\n{php \$x = %expr%}",
] as $template) {
	$e = Assert::exception(
		fn() => $latte->createTemplate(str_replace('%expr%', '(fn(static $x) => 1)', $template)),
		Latte\CompileException::class,
		'Error in template: %a%',
	);
	Assert::same(2, $e->position->line, $template);
}
