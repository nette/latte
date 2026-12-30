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

		echo 'named arguments


a) ';
		$this->renderBlock('test', [1, 'var1' => 2] + [], 'html') /* pos %d%:%d% */;
		echo '

b) ';
		$this->renderBlock('test', ['var2' => 1] + [], 'html') /* pos %d%:%d% */;
		echo '

c) ';
		$this->renderBlock('test', ['hello' => 1] + [], 'html') /* pos %d%:%d% */;
		echo '

d) ';
		$this->renderBlock('test', ['var2' => 1, 2] + [], 'html') /* pos %d%:%d% */;
		echo ' // invalid';
	}


	/** {define test $var1, $var2, $var3} on line %d% */
	public function blockTest(array $ʟ_args): void
	{
		extract($this->params);
		$var1 = $ʟ_args[0] ?? $ʟ_args['var1'] ?? null /* pos 3:14 */;
		$var2 = $ʟ_args[1] ?? $ʟ_args['var2'] ?? null /* pos 3:21 */;
		$var3 = $ʟ_args[2] ?? $ʟ_args['var3'] ?? null /* pos 3:28 */;
		unset($ʟ_args);

		echo '	Variables ';
		echo LR\HtmlHelpers::escapeText($var1) /* pos %d%:%d% */;
		echo ', ';
		echo LR\HtmlHelpers::escapeText($var2) /* pos %d%:%d% */;
		echo ', ';
		echo LR\HtmlHelpers::escapeText($var3) /* pos %d%:%d% */;
		echo "\n";
	}
}
