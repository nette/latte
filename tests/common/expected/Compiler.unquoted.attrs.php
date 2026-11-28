<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{

	public function main(array $ʟ_args): void
	{
%A%
		echo '<span title=hello></span>

<span';
		echo LR\HtmlHelpers::formatAttribute(' title', $x) /* pos %d%:%d% */;
		echo LR\HtmlHelpers::formatListAttribute(' class', $x) /* pos %d%:%d% */;
		echo '></span>

<span';
		echo LR\HtmlHelpers::formatAttribute(' title', $x) /* pos %d%:%d% */;
		echo ' ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/tag') ?? LR\HtmlHelpers::escapeTag($ʟ_val)) /* pos %d%:%d% */;
		echo '></span>

<span title="';
		if (true) /* pos %d%:%d% */ {
			echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		} else /* pos %d%:%d% */ {
			echo 'item';
		}
		echo '"></span>

<span ';
		echo (LR\Helpers::convertTrusted($ʟ_val = 'title', 'html/tag') ?? LR\HtmlHelpers::escapeTag($ʟ_val)) /* pos %d%:%d% */;
		echo '="';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		echo '"></span>

<span attr="c';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		echo 'd"></span>

<span';
		echo LR\HtmlHelpers::formatJsAttribute(' onclick', $x) /* pos %d%:%d% */;
		echo ' ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/tag') ?? LR\HtmlHelpers::escapeTag($ʟ_val)) /* pos %d%:%d% */;
		echo '></span>

<span onclick="c';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/attr/js') ?? LR\HtmlHelpers::escapeAttr(LR\Helpers::escapeJs($ʟ_val))) /* pos %d%:%d% */;
		echo 'd"></span>

<span attr';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/tag') ?? LR\HtmlHelpers::escapeTag($ʟ_val)) /* pos %d%:%d% */;
		echo 'b="c';
		echo (LR\Helpers::convertTrusted($ʟ_val = $x, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		echo 'd"></span>
';
	}
}
