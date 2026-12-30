<?php declare(strict_types=1);
%A%
final class Template%a% extends Latte\Runtime\Template
{
	public const Blocks = [
		['title' => ['blockTitle', 'html/rcdata'], 'sidebar' => 'blockSidebar'],
	];


	public function main(array $ʟ_args): void
	{
		extract($ʟ_args);
		unset($ʟ_args);

		echo '<!DOCTYPE html>
<head>
	<title>';
		ob_start(fn() => '');
		try {
			$this->renderBlock('title', get_defined_vars(), function ($s, $type) {
				$ʟ_fi = new LR\FilterInfo($type);
				return LR\Helpers::convertTo($ʟ_fi, 'html/rcdata', $this->filters->filterContent('upper', $ʟ_fi, $this->filters->filterContent('stripHtml', $ʟ_fi, $s))) /* pos 4:9 */;
			}) /* pos %d%:%d% */;
		} finally {
			echo LR\HtmlHelpers::sanitizeTextContent(ob_get_clean(), 'title');
		}
		echo '</title>
</head>

<body>
	<div id="sidebar">
';
		$this->renderBlock('sidebar', get_defined_vars()) /* pos %d%:%d% */;
		echo '	</div>

	<div id="content">
';
		$this->renderBlock('content', [], 'html') /* pos %d%:%d% */;
		echo "\n";
		$this->renderBlock('content', [], function ($s, $type) {
			$ʟ_fi = new LR\FilterInfo($type);
			return LR\Helpers::convertTo($ʟ_fi, 'html', $this->filters->filterContent('upper', $ʟ_fi, $this->filters->filterContent('stripHtml', $ʟ_fi, $s))) /* pos 19:3 */;
		}) /* pos %d%:%d% */;
		echo '	</div>
</body>
</html>
Parent: ';
		echo LR\HtmlHelpers::escapeText(($this->global->fn->info)($this, )) /* pos %d%:%d% */;
		echo "\n";
	}


	public function prepare(): array
	{
		extract($this->params);

		$class ??= array_key_exists('class', get_defined_vars()) ? null : null;
		$namespace ??= array_key_exists('namespace', get_defined_vars()) ? null : null;
		$top ??= array_key_exists('top', get_defined_vars()) ? null : true /* pos 1:1 */;
		return get_defined_vars();
	}


	/** {block title|stripHtml|upper} on line %d% */
	public function blockTitle(array $ʟ_args): void
	{
		echo 'My website';
	}


	/** {block sidebar} on line %d% */
	public function blockSidebar(array $ʟ_args): void
	{
		echo '		<ul>
			<li><a href="/">Homepage</a></li>
		</ul>
';
	}
}
