<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{
%A%
	public function main(array $ʟ_args): void
	{
		extract($ʟ_args);
		unset($ʟ_args);

		echo "\n";
		ob_start(fn() => '') /* pos %d%:%d% */;
		try {
			$this->renderBlock('bar', get_defined_vars()) /* pos %d%:%d% */;
		} finally {
			$ʟ_tmp = ob_get_length() ? new LR\Html(ob_get_clean()) : ob_get_clean();
		}
		$ʟ_fi = new LR\FilterInfo('html');
		$foo = $ʟ_tmp /* pos 4:1 */;

		echo "\n";
		$this->renderBlock('content', get_defined_vars()) /* pos %d%:%d% */;
	}


	public function prepare(): array
	{
		extract($this->params);

		$this->parentName = 'layout.latte' /* pos 2:1 */;
		return get_defined_vars();
	}
%A%
}
