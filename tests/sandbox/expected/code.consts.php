<?php declare(strict_types=1);
%A%
		echo 'consts

';
		echo LR\HtmlHelpers::escapeText(\Name\MyClass::CONST) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->constant($obj, 'CONST')::CONST) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->constant($obj, 'CONST')::CONST) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($this->global->sandbox->constant($obj, 'CONST')::CONST, [])) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($this->global->sandbox->offset($this->global->sandbox->constant($obj, 'CONST')::CONST)[0], [])) /* pos %d%:%d% */;
		echo "\n";
		echo LR\HtmlHelpers::escapeText($this->global->sandbox->call($this->global->sandbox->offset(\CONST)[0], [])) /* pos %d%:%d% */;
		echo '
-';
%A%
