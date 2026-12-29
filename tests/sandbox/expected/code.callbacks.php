<?php declare(strict_types=1);
%A%
		echo 'callbacks

';
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($var, [])) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($var, [])) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call(['a', 'b'], [])) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($this->global->sandbox->offset(['trim'])[0], [])) /* pos %d%:%d% */;
		echo '
-';
%A%
