<?php
%A%
		echo 'functions

';
		echo LR\Filters::escapeHtmlText(func()) /* line %d% */;
		echo '
';
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call('func', [])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call('fu' . 'nc', [])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText(\func()) /* line %d% */;
		echo '
';
		echo LR\Filters::escapeHtmlText(ns\func()) /* line %d% */;
		echo '
';
		echo LR\Filters::escapeHtmlText($this->global->sandbox->prop(func(), 'prop')->prop) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call(func(), [])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call(func(...$this->global->sandbox->args('func', [$this->global->sandbox->prop($a, 'prop')->prop])), [func()])) /* line %d% */;
		echo "\n";
		echo LR\Filters::escapeHtmlText($this->global->sandbox->call($this->global->sandbox->offset(func())['x'], [])) /* line %d% */;
		echo '
-';
%A%
