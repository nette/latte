<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{

	public function main(array $ʟ_args): void
	{
%A%
		echo '<p>Included file #1</p>

';
		$this->createTemplate('include2.latte', ['localvar' => 20] + $this->getNamedParameters(), 'include')->renderToContentType('html') /* pos 3:1 */;
		echo "\n";
		$this->createTemplate('../include3.latte', $this->getNamedParameters(), 'include')->renderToContentType('html') /* pos 5:1 */;
		echo '
<textarea>';
		ob_start(fn() => '');
		try {
			echo '
pre
';
		} finally {
			echo LR\HtmlHelpers::sanitizeTextContent(ob_get_clean(), 'textarea');
		}
		echo '</textarea>

Parent: ';
		echo LR\HtmlHelpers::escapeText(($this->global->fn->info)($this, )) /* pos 11:9 */;
		echo "\n";
	}
}
