<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{
	public const Blocks = [
		['test' => 'blockTest'],
	];


	public function main(array $ʟ_args): void
	{
		extract($ʟ_args);
		unset($ʟ_args);

		echo 'default values


a) ';
		$this->renderBlock('test', [1] + [], 'html') /* pos %d%:%d% */;
		echo '

b) ';
		$this->renderBlock('test', ['var1' => 1] + [], 'html') /* pos %d%:%d% */;
	}


	/** {define test $var1 = 0, $var2 = [1, 2, 3], $var3 = 10} on line %d% */
	public function blockTest(array $ʟ_args): void
	{
		extract($this->params);
		$var1 = $ʟ_args[0] ?? $ʟ_args['var1'] ?? 0 /* pos 3:14 */;
		$var2 = $ʟ_args[1] ?? $ʟ_args['var2'] ?? [1, 2, 3] /* pos 3:25 */;
		$var3 = $ʟ_args[2] ?? $ʟ_args['var3'] ?? 10 /* pos 3:44 */;
		unset($ʟ_args);

		echo '	Variables ';
		echo LR\HtmlHelpers::escapeText($var1) /* pos %d%:%d% */;
		echo ', ';
		echo LR\HtmlHelpers::escapeText(($this->filters->implode)($var2)) /* pos %d%:%d% */;
		echo ', ';
		echo LR\HtmlHelpers::escapeText($var3) /* pos %d%:%d% */;
		echo "\n";
	}
}
