<?php declare(strict_types=1);
%A%
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator([0, 1, 2, 3], $ʟ_it ?? null) as $item) /* pos 2:1 */ {
			echo '	pre ';
			echo LR\HtmlHelpers::escapeText($item) /* pos 3:6 */;
			echo "\n";
			do /* pos 4:2 */ {
				if (!$ʟ_it->hasNext() || !($item % 2)) /* pos 4:2 */ {
					break;
				}
				$ʟ_it->next();
				[, $item] = [$ʟ_it->key(), $ʟ_it->current()];
				echo '		inner ';
				echo LR\HtmlHelpers::escapeText($item) /* pos 5:9 */;
				echo "\n";

			}
			while (true);
			echo '	post ';
			echo LR\HtmlHelpers::escapeText($item) /* pos 7:7 */;
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '
---

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator([0, 1, 2, 3], $ʟ_it ?? null) as $item) /* pos 12:1 */ {
			echo '	pre ';
			echo LR\HtmlHelpers::escapeText($item) /* pos 13:6 */;
			echo "\n";
			do /* pos 14:2 */ {
				echo '		inner ';
				echo LR\HtmlHelpers::escapeText($item) /* pos 15:9 */;
				echo "\n";

				if (!$ʟ_it->hasNext() || !($item % 2)) /* pos 16:2 */ {
					break;
				}
				$ʟ_it->next();
				[, $item] = [$ʟ_it->key(), $ʟ_it->current()];
			}
			while (true);
			echo '	post ';
			echo LR\HtmlHelpers::escapeText($item) /* pos 17:7 */;
			echo "\n";

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '
---

';
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator(['a' => [0], 'b' => [1], 'c' => [2]], $ʟ_it ?? null) as $key => [$i]) /* pos 22:1 */ {
			echo '	pre ';
			echo LR\HtmlHelpers::escapeText($key) /* pos 23:6 */;
			echo ' ';
			echo LR\HtmlHelpers::escapeText($i) /* pos 23:13 */;
			echo "\n";
			do /* pos 24:2 */ {
				echo '		inner ';
				echo LR\HtmlHelpers::escapeText($key) /* pos 25:9 */;
				echo ' ';
				echo LR\HtmlHelpers::escapeText($i) /* pos 25:16 */;
				echo "\n";

				if (!$ʟ_it->hasNext() || !(true)) /* pos 26:2 */ {
					break;
				}
				$ʟ_it->next();
				[$key, [$i]] = [$ʟ_it->key(), $ʟ_it->current()];
			}
			while (true);
			echo '	post ';
			echo LR\HtmlHelpers::escapeText($key) /* pos 27:7 */;
			echo ' ';
			echo LR\HtmlHelpers::escapeText($i) /* pos 27:14 */;
			echo "\n";

		}
%A%
