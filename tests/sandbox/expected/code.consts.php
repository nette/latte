<?php
%A%
		echo 'consts

';
		echo LR\Filters::escapeHtmlText(\Name\MyClass::CONST) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->constant($obj, 'CONST')::CONST) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->constant($obj, 'CONST')::CONST) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call($this->global->sandbox->constant($obj, 'CONST')::CONST, [])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call($this->global->sandbox->offset($this->global->sandbox->constant($obj, 'CONST')::CONST)[0], [])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call($this->global->sandbox->offset(namespace\CONST)[0], [])) /* line %d% */;
		echo '
-';
%A%
