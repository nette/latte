<?php
%A%
final class Template%a% extends Latte\Runtime\Template
{

	public function main(array $ʟ_args): void
	{
%A%
		echo "\n";
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 2 */ {
			echo '	';
			if ($ʟ_it->isFirst()) /* line 3 */ {
				echo '(';
			}
			echo ' ';
			echo LR\Filters::escapeHtmlText($person) /* line 3 */;
			if (!$ʟ_it->isLast()) /* line 3 */ {
				echo ', ';
			}
			echo ' ';
			if ($ʟ_it->isLast()) /* line 3 */ {
				echo ')';
			}
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 7 */ {
			echo '	';
			if ($ʟ_it->isFirst()) /* line 8 */ {
				echo '(';
			} else /* line 8 */ {
				echo '[';
			}
			echo ' ';
			echo LR\Filters::escapeHtmlText($person) /* line 8 */;
			if (!$ʟ_it->isLast()) /* line 8 */ {
				echo ', ';
			} else /* line 8 */ {
				echo ';';
			}
			echo ' ';
			if ($ʟ_it->isLast()) /* line 8 */ {
				echo ')';
			} else /* line 8 */ {
				echo ']';
			}
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 12 */ {
			echo '	';
			if ($ʟ_it->isFirst(2)) /* line 13 */ {
				echo '(';
			}
			echo ' ';
			echo LR\Filters::escapeHtmlText($person) /* line 13 */;
			if (!$ʟ_it->isLast(2)) /* line 13 */ {
				echo ', ';
			}
			echo ' ';
			if ($ʟ_it->isLast(2)) /* line 13 */ {
				echo ')';
			}
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 17 */ {
			echo '	';
			if ($ʟ_it->isFirst(1)) /* line 18 */ {
				echo '(';
			}
			echo ' ';
			echo LR\Filters::escapeHtmlText($person) /* line 18 */;
			if (!$ʟ_it->isLast(1)) /* line 18 */ {
				echo ', ';
			}
			echo ' ';
			if ($ʟ_it->isLast(1)) /* line 18 */ {
				echo ')';
			}
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 22 */ {
			if ($ʟ_it->isFirst(0)) /* line 23 */ {
				echo '	<span>(</span>';
			}
			echo ' ';
			echo LR\Filters::escapeHtmlText($person) /* line 23 */;
			if (!$ʟ_it->isLast()) /* line 23 */ {
				echo '<span>, </span>';
			}
			echo ' ';
			if ($ʟ_it->isLast()) /* line 23 */ {
				echo '<span>)</span>
';
			}

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator($people, $ʟ_it ?? null) as $person) /* line 27 */ {
			echo '<p class="';
			if ($ʟ_it->isFirst()) /* line 27 */ {
				echo '$person';
			}
			echo '"></p>
';

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
%A%
