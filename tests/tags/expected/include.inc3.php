<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{

	public function main(array $ʟ_args): void
	{
%A%
		echo '<p>Included file #3 (';
		echo (LR\Helpers::convertTrusted($ʟ_val = $localvar, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo ', ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $hello, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo ')</p>
';
	}
}
