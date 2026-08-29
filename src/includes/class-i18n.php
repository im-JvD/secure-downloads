<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_i18n {

	public function load_plugin_textdomain(): void {
		load_plugin_textdomain(
			'secure-downloads',
			false,
			dirname( SD_PLUGIN_BASENAME ) . '/languages/'
		);
	}
}
