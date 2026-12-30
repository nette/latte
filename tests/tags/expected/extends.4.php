<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{
	public const Blocks = [
		['content' => 'blockContent'],
	];


	public function main(array $ʟ_args): void
	{
%A%
		$this->renderBlock('content', get_defined_vars()) /* pos %d%:%d% */;
	}


	public function prepare(): array
	{
		extract($this->params);

		$this->parentName = true ? $ext : 'undefined' /* pos 2:1 */;
		return get_defined_vars();
	}


	/** {block content} on line %d% */
	public function blockContent(array $ʟ_args): void
	{
		echo '	Content
';
	}
}
