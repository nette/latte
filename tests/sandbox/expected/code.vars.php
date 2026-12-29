<?php declare(strict_types=1);
%A%
		echo 'vars

';
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->offset($var)['x']) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->prop($this->global->sandbox->offset($var)['' . change(...$this->global->sandbox->args('change', [10 + inner()]))], 'prop')->prop) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->method($this->global->sandbox->offset($var)[0 + 1], 'method')->method()) /* pos %d%:%d% */;
		echo '
-';
%A%
