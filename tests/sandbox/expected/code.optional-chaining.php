<?php
%A%
		echo 'optional chaining

';
		echo LR\Filters::escapeHtmlText($this->global->sandbox->prop($obj, 'prop')?->prop) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->prop($obj ?? null, 'prop')?->prop) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText((($ʟ_object%d% = $obj) === null ? null : $this->global->sandbox->callMethod($ʟ_object%d%, 'bar', []))) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText((($ʟ_object%d% = $obj ?? null) === null ? null : $this->global->sandbox->callMethod($ʟ_object%d%, 'bar', []))) /* line %d% */;
		echo '
-';
%A%
