<?php declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

$template = <<<'EOD'
	Escaped: {$hello}
	Non-escaped: {$hello|noescape}
	Escaped expression: {='<' . 'b' . '>Putin is a war criminal' . '</b>'}
	Non-escaped expression: {='<' . 'b' . '>Zelensky is hero' . '</b>'|noescape}
	Array access: {$people[1]}
	Condition: {$hello ? yes} {=$hello ? yes}
	Array: {$hello ? ([a, b, c])|join} {=[a, b, $hello ? c]|join}

	filter: {$hello ?|lower}
	{$hello |truncate:"10"|lower}
	{$hello |types , '' , ""	,	"$hello"  }
	EOD;

Assert::match(
	<<<'XX'
		%A%
				echo 'Escaped: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = $hello, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 1:10 */;
				echo '
		Non-escaped: ';
				echo $hello /* pos 2:14 */;
				echo '
		Escaped expression: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = '<' . 'b' . '>Putin is a war criminal' . '</b>', 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 3:21 */;
				echo '
		Non-escaped expression: ';
				echo '<' . 'b' . '>Zelensky is hero' . '</b>' /* pos 4:25 */;
				echo '
		Array access: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = $people[1], 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 5:15 */;
				echo '
		Condition: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = $hello ? 'yes' : null, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 6:12 */;
				echo ' ';
				echo (LR\Helpers::convertTrusted($ʟ_val = $hello ? 'yes' : null, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 6:27 */;
				echo '
		Array: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = ($this->filters->join)($hello ? ['a', 'b', 'c'] : null), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 7:8 */;
				echo ' ';
				echo (LR\Helpers::convertTrusted($ʟ_val = ($this->filters->join)(['a', 'b', $hello ? 'c' : null]), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 7:36 */;
				echo '

		filter: ';
				echo (LR\Helpers::convertTrusted($ʟ_val = (($ʟ_tmp = $hello) === null ? null : ($this->filters->lower)($ʟ_tmp)), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 9:9 */;
				echo "\n";
				echo (LR\Helpers::convertTrusted($ʟ_val = ($this->filters->lower)(($this->filters->truncate)($hello, '10')), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 10:1 */;
				echo "\n";
				echo (LR\Helpers::convertTrusted($ʟ_val = ($this->filters->types)($hello, '', '', "{$hello}"), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 11:1 */;
		%A%
		XX,
	$latte->compile($template),
);
