%A%
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator([1, 2, 3], $ʟ_it ?? null) as $foo) /* pos 2:1 */ {
			echo '	<b';
			echo Latte\Essential\Nodes\NClassNode::formatAttribute([$iterator->even ? 'even' : null]) /* pos 3:5 */;
			echo '>item</b>
';

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo "\n";
		foreach ($iterator = $ʟ_it = new Latte\Essential\CachingIterator([1, 2, 3], $ʟ_it ?? null) as $foo) /* pos 6:4 */ {
			echo '<p';
			echo Latte\Essential\Nodes\NClassNode::formatAttribute([$iterator->even ? 'even' : null]) /* pos 6:34 */;
			echo '>';
			echo LR\HtmlHelpers::escapeText($foo) /* pos 6:67 */;
			echo '</p>
';

		}
		$iterator = $ʟ_it = $ʟ_it->getParent();

		echo '
<p';
		echo Latte\Essential\Nodes\NClassNode::formatAttribute(['foo', false ? 'first' : null, 'odd', true ? 'foo' : 'bar']) /* pos 8:4 */;
		echo '>n:class</p>

<p';
		echo Latte\Essential\Nodes\NClassNode::formatAttribute([false ? 'first' : null]) /* pos 10:4 */;
		echo '>n:class empty</p>

<p';
		echo Latte\Essential\Nodes\NClassNode::formatAttribute([true ? 'bem--modifier' : null]) /* pos 12:4 */;
		echo '>n:class with BEM</p>
';
%A%
