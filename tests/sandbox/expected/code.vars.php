<?php
%A%
		echo 'vars

';
		echo LR\Filters::escapeHtmlText($this->global->sandbox->offset($var)['x']) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->prop($this->global->sandbox->offset($var)['' . change(...$this->global->sandbox->args('change', [10 + inner()]))], 'prop')->prop) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->callMethod($this->global->sandbox->offset($var)[0 + 1], 'method', [], false)) /* line %d% */;
		echo '
-';
%A%
