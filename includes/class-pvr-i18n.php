<?php
defined( 'ABSPATH' ) || exit;

class PVREV_I18n {
	/**
	 * Language => relative path to JSON catalog.
	 *
	 * @var array<string, string>
	 */
	private static $catalog_files = [
		'en' => 'languages/pvr-media-reviews-for-woocommerce-en_US.json',
		'ru' => 'languages/pvr-media-reviews-for-woocommerce-ru_RU.json',
	];

	/**
	 * @var string|null
	 */
	private static $language = null;

	/**
	 * @var array<string, string>|null
	 */
	private static $active_catalog = null;

	public static function init() {
		self::load_textdomain();
		add_filter( 'gettext', [ __CLASS__, 'translate' ], 20, 3 );
		add_filter( 'gettext_with_context', [ __CLASS__, 'translate_with_context' ], 20, 4 );
	}

	private static function load_textdomain() {
		// Text domain is loaded automatically by WordPress.org hosting.
	}

	public static function translate( $translated, $text, $domain ) {
		return self::translate_string( $translated, $text, $domain );
	}

	public static function translate_with_context( $translated, $text, $context, $domain ) {
		unset( $context );
		return self::translate_string( $translated, $text, $domain );
	}

	private static function translate_string( $translated, $text, $domain ) {
		if ( 'pvr-media-reviews-for-woocommerce' !== $domain ) {
			return $translated;
		}

		if ( ! is_string( $text ) || '' === $text ) {
			return $translated;
		}

		// Keep translations from MO/PHP language packs when available.
		if ( is_string( $translated ) && $translated !== $text ) {
			return $translated;
		}

		$catalog = self::get_active_catalog();
		if ( isset( $catalog[ $text ] ) ) {
			return $catalog[ $text ];
		}

		return $translated;
	}

	private static function get_language() {
		if ( null !== self::$language ) {
			return self::$language;
		}

		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$prefer_site_locale_in_admin = apply_filters( 'pvrev_i18n_prefer_site_locale_in_admin', true );
		if ( is_admin() && $prefer_site_locale_in_admin && function_exists( 'get_locale' ) ) {
			$site_locale = get_locale();
			if ( is_string( $site_locale ) && '' !== $site_locale ) {
				$locale = $site_locale;
			}
		}
		$locale = strtolower( str_replace( '-', '_', (string) $locale ) );

	$default_language = apply_filters( 'pvrev_i18n_default_language', 'en' );
	$locale_map = apply_filters(
		'pvrev_i18n_locale_map',
			[
				'ru' => 'ru',
				'en' => 'en',
			]
		);

		$language = $default_language;
		if ( is_array( $locale_map ) ) {
			foreach ( $locale_map as $prefix => $mapped_language ) {
				$prefix = strtolower( (string) $prefix );
				if ( '' !== $prefix && 0 === strpos( $locale, $prefix ) ) {
					$language = (string) $mapped_language;
					break;
				}
			}
		}

		self::$language = (string) apply_filters( 'pvrev_i18n_current_language', $language, $locale );
		return self::$language;
	}

	private static function get_active_catalog() {
		if ( null !== self::$active_catalog ) {
			return self::$active_catalog;
		}

		$language = self::get_language();
		$catalogs = apply_filters( 'pvrev_i18n_catalogs', [] );
		if ( is_array( $catalogs ) && isset( $catalogs[ $language ] ) && is_array( $catalogs[ $language ] ) ) {
			self::$active_catalog = $catalogs[ $language ];
			return self::$active_catalog;
		}

		$catalog_files = apply_filters( 'pvrev_i18n_catalog_files', self::$catalog_files );
		if ( ! is_array( $catalog_files ) || empty( $catalog_files[ $language ] ) ) {
			self::$active_catalog = [];
			return self::$active_catalog;
		}

		$file_path = PVREV_PLUGIN_DIR . ltrim( (string) $catalog_files[ $language ], '/\\' );
		if ( ! is_readable( $file_path ) ) {
			self::$active_catalog = [];
			return self::$active_catalog;
		}

		$raw_catalog = file_get_contents( $file_path );
		if ( ! is_string( $raw_catalog ) || '' === $raw_catalog ) {
			self::$active_catalog = [];
			return self::$active_catalog;
		}

		$decoded = json_decode( $raw_catalog, true );
		if ( ! is_array( $decoded ) ) {
			self::$active_catalog = [];
			return self::$active_catalog;
		}

		$catalog = [];
		foreach ( $decoded as $source => $translation ) {
			if ( is_string( $source ) && '' !== $source && is_string( $translation ) ) {
				$catalog[ $source ] = $translation;
			}
		}

		self::$active_catalog = apply_filters( 'pvrev_i18n_catalog', $catalog, $language );
		if ( ! is_array( self::$active_catalog ) ) {
			self::$active_catalog = [];
		}

		return self::$active_catalog;
	}
}
