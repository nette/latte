<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{

	public function main(array $ʟ_args): void
	{
%A%
		$this->createTemplate((LR\Helpers::stringOrNull($ʟ_tmp = true ? 'inc' : '') ?? throw new InvalidArgumentException(sprintf('Template name must be a string, %s given.', get_debug_type($ʟ_tmp)))), $this->getNamedParameters(), 'includeblock')->renderToContentType('html') /* pos 2:1 */;
		echo "\n";
		$this->renderBlock('test', [], 'html') /* pos 4:1 */;
	}
}
