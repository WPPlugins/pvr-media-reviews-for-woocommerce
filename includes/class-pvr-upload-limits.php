<?php
/**
 * PVREV_Upload_Limits class
 *
 * Manages PHP upload limit detection, file writing (.htaccess / .user.ini),
 * safe rollback, delayed verification via WP-Cron, and operation logging.
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Upload_Limits {

    /** @var string Marker for the PVREV block in .htaccess */
    const HTACCESS_BEGIN_MARKER = '# BEGIN PVREV PHP Limits';
    const HTACCESS_END_MARKER   = '# END PVREV PHP Limits';

    /** @var string Option key for current limits status (pending|applied|failed) */
    const STATUS_OPTION = 'pvr_limits_status';

    /** @var string Option key for operation log */
    const LOG_OPTION = 'pvr_limits_log';

    /** @var int Maximum backups to keep */
    const MAX_BACKUPS = 3;

    /** @var int Delay before verifying .user.ini changes (seconds) */
    const USER_INI_VERIFY_DELAY = 360;

    /** @var string Cron hook for delayed .user.ini verification */
    const CRON_HOOK = 'pvrev_verify_upload_limits';

    /**
     * Detect the current PHP SAPI type and return a normalized environment label.
     *
     * @return string One of 'apache', 'fpm', or 'other'.
     */
    public static function detect_php_sapi(): string {
        $sapi = function_exists( 'php_sapi_name' ) ? php_sapi_name() : '';

        if ( 'apache2handler' === $sapi ) {
            return 'apache';
        }

        if ( false !== strpos( $sapi, 'fpm' ) ) {
            return 'fpm';
        }

        if ( 'cgi-fcgi' === $sapi ) {
            return 'cgi';
        }

        if ( 'litespeed' === $sapi ) {
            return 'litespeed';
        }

        return 'other';
    }

    /**
     * Return the SAPI label string for display purposes.
     *
     * @return string Human-readable SAPI description.
     */
    public static function get_sapi_label(): string {
        $sapi = function_exists( 'php_sapi_name' ) ? php_sapi_name() : 'unknown';

        $map = [
            'apache2handler' => 'Apache (mod_php)',
            'fpm-fcgi'       => 'PHP-FPM',
            'cgi-fcgi'       => 'CGI/FastCGI',
            'litespeed'      => 'LiteSpeed',
            'cli'            => 'CLI',
        ];

        return isset( $map[ $sapi ] ) ? $map[ $sapi ] : $sapi;
    }

    /**
     * Check whether .htaccess writing is safe for the current environment.
     *
     * @return bool True when SAPI is Apache mod_php or LiteSpeed.
     */
    public static function is_htaccess_writable_safe(): bool {
        $htaccess_path = ABSPATH . '.htaccess';

        if ( ! file_exists( $htaccess_path ) || ! wp_is_writable( $htaccess_path ) ) {
            return false;
        }

        return in_array( self::detect_php_sapi(), [ 'apache', 'litespeed' ], true );
    }

    /**
     * Check whether .user.ini writing is viable for the current environment.
     *
     * @return bool True when SAPI is 'fpm' and the directory or file is writable.
     */
    public static function is_user_ini_writable(): bool {
        $ini_path = ABSPATH . '.user.ini';

        if ( file_exists( $ini_path ) ) {
            return wp_is_writable( $ini_path );
        }

        return wp_is_writable( ABSPATH );
    }

    /**
     * Get the recommended write method based on SAPI detection.
     *
     * - .htaccess (php_value): Apache mod_php and LiteSpeed (LSAPI reads .htaccess).
     * - .user.ini: PHP-FPM and CGI/FastCGI (user_ini.filename scanning).
     *
     * @return string One of 'htaccess', 'user_ini', or 'none'.
     */
    public static function get_recommended_method(): string {
        $sapi = self::detect_php_sapi();

        if ( in_array( $sapi, [ 'apache', 'litespeed' ], true ) && self::is_htaccess_writable_safe() ) {
            return 'htaccess';
        }

        if ( in_array( $sapi, [ 'fpm', 'cgi' ], true ) && self::is_user_ini_writable() ) {
            return 'user_ini';
        }

        return 'none';
    }

    /**
     * Read current PHP ini values for the upload-related directives.
     *
     * @return array<string, string> Associative array of directive => current value.
     */
    public static function get_current_values(): array {
        $directives = [
            'upload_max_filesize',
            'post_max_size',
            'memory_limit',
            'max_execution_time',
            'max_input_time',
        ];

        $values = [];
        foreach ( $directives as $directive ) {
            $raw = @ini_get( $directive );
            $values[ $directive ] = ( false === $raw || '' === $raw ) ? '—' : $raw;
        }

        return $values;
    }

    /**
     * Parse .user.ini and return key => value pairs.
     *
     * @param string $path Full path to .user.ini.
     * @return array<string, string>
     */
    public static function parse_user_ini( string $path ): array {
        $config  = [];
        $content = @file_get_contents( $path );
        if ( false === $content ) {
            return $config;
        }

        $lines = explode( "\n", $content );
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line || ';' === ( $line[0] ?? '' ) || '[' === ( $line[0] ?? '' ) ) {
                continue;
            }
            if ( false !== strpos( $line, '=' ) ) {
                $parts = explode( '=', $line, 2 );
                $config[ trim( $parts[0] ) ] = trim( $parts[1] );
            }
        }

        return $config;
    }

    /**
     * Parse the PVR block from .htaccess content.
     *
     * @param string $content Full .htaccess content.
     * @return array<string, string> Directive => value pairs extracted from the PVR block.
     */
    public static function parse_htaccess_block( string $content ): array {
        $directives = [];

        $pattern = '/# BEGIN PVREV PHP Limits\b.*?# END PVREV PHP Limits/s';
        if ( ! preg_match( $pattern, $content, $matches ) ) {
            return $directives;
        }

        $block  = $matches[0];
        $lines  = explode( "\n", $block );
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( 0 === strpos( $line, 'php_value ' ) ) {
                $parts = explode( ' ', $line, 3 );
                if ( isset( $parts[1], $parts[2] ) ) {
                    $directives[ $parts[1] ] = $parts[2];
                }
            }
        }

        return $directives;
    }

    /**
     * Strip the PVR block from .htaccess content, returning everything else.
     *
     * @param string $content Full .htaccess content.
     * @return string Content without the PVR limits block.
     */
    public static function strip_htaccess_block( string $content ): string {
        $pattern = '/\n?# BEGIN PVREV PHP Limits\b.*?# END PVREV PHP Limits\n?/s';
        $cleaned = preg_replace( $pattern, '', $content );
        return false !== $cleaned ? rtrim( $cleaned ) . "\n" : $content;
    }

    /**
     * Create a backup of .htaccess, keeping only the last MAX_BACKUPS.
     *
     * @param string $htaccess_path Full path to .htaccess.
     * @return string|false Backup file path on success, false on failure.
     */
    public static function backup_htaccess( string $htaccess_path ) {
        if ( ! file_exists( $htaccess_path ) ) {
            return false;
        }

        $timestamp = gmdate( 'Y-m-d-His' );
        $backup    = $htaccess_path . '.pvr-backup-' . $timestamp;

        if ( ! @copy( $htaccess_path, $backup ) ) {
            return false;
        }

        self::cleanup_old_backups( $htaccess_path );

        return $backup;
    }

    /**
     * Remove old PVR backups, keeping only the most recent MAX_BACKUPS.
     *
     * @param string $htaccess_path Full path to .htaccess.
     * @return void
     */
    private static function cleanup_old_backups( string $htaccess_path ): void {
        $dir       = dirname( $htaccess_path );
        $basename  = basename( $htaccess_path );
        $backups   = glob( $dir . '/' . $basename . '.pvr-backup-*' );

        if ( ! is_array( $backups ) || count( $backups ) <= self::MAX_BACKUPS ) {
            return;
        }

        usort( $backups, 'strcmp' );
        $to_remove = array_slice( $backups, 0, count( $backups ) - self::MAX_BACKUPS );

        foreach ( $to_remove as $old_backup ) {
            wp_delete_file( $old_backup );
        }
    }

    /**
     * Write the PVR limits block into .htaccess using WP_Filesystem.
     *
     * Existing content is preserved. Only the PVR block is replaced or appended.
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return array{success: bool, error: string} Result with optional error message.
     */
    public static function write_htaccess_limits( array $values ): array {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        if ( ! function_exists( 'request_filesystem_credentials' ) ) {
            return [ 'success' => false, 'error' => 'WP_Filesystem not available.' ];
        }

        if ( ! WP_Filesystem() ) {
            return [ 'success' => false, 'error' => 'Could not initialize WP_Filesystem.' ];
        }

        global $wp_filesystem;

        $htaccess_path = ABSPATH . '.htaccess';

        if ( ! $wp_filesystem->exists( $htaccess_path ) ) {
            return [ 'success' => false, 'error' => '.htaccess file does not exist.' ];
        }

        if ( ! $wp_filesystem->is_writable( $htaccess_path ) ) {
            return [ 'success' => false, 'error' => '.htaccess file is not writable.' ];
        }

        $content = $wp_filesystem->get_contents( $htaccess_path );
        if ( false === $content ) {
            return [ 'success' => false, 'error' => 'Could not read .htaccess content.' ];
        }

        $begin = self::HTACCESS_BEGIN_MARKER;
        $end   = self::HTACCESS_END_MARKER;

        // No <IfModule> wrapper: this method only runs when SAPI is apache2handler
        // (mod_php is guaranteed active), and IfModule does not support wildcards —
        // "<IfModule mod_php*.c>" never matches, silently disabling all php_value lines.
        $block  = $begin . "\n";
        foreach ( $values as $key => $value ) {
            $block .= 'php_value ' . $key . ' ' . $value . "\n";
        }
        $block .= $end;

        if ( false !== strpos( $content, $begin ) ) {
            $pattern = '/# BEGIN PVREV PHP Limits\b.*?# END PVREV PHP Limits/s';
            $content = preg_replace( $pattern, $block, $content );
        } else {
            $content = rtrim( $content ) . "\n\n" . $block . "\n";
        }

        $written = $wp_filesystem->put_contents( $htaccess_path, $content, FS_CHMOD_FILE );
        if ( false === $written ) {
            return [ 'success' => false, 'error' => 'WP_Filesystem could not write .htaccess.' ];
        }

        return [ 'success' => true, 'error' => '' ];
    }

    /**
     * Restore .htaccess from the most recent PVR backup.
     *
     * @return bool True if restored successfully.
     */
    public static function restore_htaccess_from_backup(): bool {
        $htaccess_path = ABSPATH . '.htaccess';
        $backups       = glob( $htaccess_path . '.pvr-backup-*' );

        if ( ! is_array( $backups ) || empty( $backups ) ) {
            return false;
        }

        usort( $backups, 'strcmp' );
        $latest = end( $backups );

        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( ! WP_Filesystem() ) {
            return false;
        }

        global $wp_filesystem;

        $backup_content = $wp_filesystem->get_contents( $latest );
        if ( false === $backup_content ) {
            return false;
        }

        return false !== $wp_filesystem->put_contents( $htaccess_path, $backup_content, FS_CHMOD_FILE );
    }

    /**
     * Verify whether the server is still responding correctly after writing .htaccess.
     *
     * Makes an HTTP request to the site home and checks for WP_Error or 5xx status.
     *
     * @return array{ok: bool, status: int, error: string}
     */
    public static function verify_server_after_htaccess(): array {
        $url = home_url( '/' );

        $response = wp_remote_get( $url, [
            'timeout'    => 10,
            'sslverify'  => false,
            'user-agent' => 'PVR-Upload-Limits-Check/1.0',
        ] );

        if ( is_wp_error( $response ) ) {
            return [
                'ok'     => false,
                'status' => 0,
                'error'  => $response->get_error_message(),
            ];
        }

        $status = wp_remote_retrieve_response_code( $response );

        return [
            'ok'     => $status < 500,
            'status' => $status,
            'error'  => '',
        ];
    }

    /**
     * Write limits to .user.ini using WP_Filesystem, preserving existing non-PVR keys.
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return array{success: bool, error: string}
     */
    public static function write_user_ini_limits( array $values ): array {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        if ( ! function_exists( 'request_filesystem_credentials' ) ) {
            return [ 'success' => false, 'error' => 'WP_Filesystem not available.' ];
        }

        if ( ! WP_Filesystem() ) {
            return [ 'success' => false, 'error' => 'Could not initialize WP_Filesystem.' ];
        }

        global $wp_filesystem;

        $ini_path = ABSPATH . '.user.ini';

        $existing = [];
        if ( $wp_filesystem->exists( $ini_path ) ) {
            $existing_content = $wp_filesystem->get_contents( $ini_path );
            if ( false !== $existing_content ) {
                $existing = self::parse_user_ini_content( $existing_content );
            }
        }

        $config = [];
        foreach ( $existing as $k => $v ) {
            if ( ! isset( $values[ $k ] ) ) {
                $config[ $k ] = $v;
            }
        }

        foreach ( $values as $key => $value ) {
            $config[ $key ] = $value;
        }

        $lines = [ '; PVR Plugin — PHP limits configuration' ];
        foreach ( $config as $key => $value ) {
            $lines[] = $key . ' = ' . $value;
        }

        $content = implode( "\n", $lines ) . "\n";
        $written = $wp_filesystem->put_contents( $ini_path, $content, FS_CHMOD_FILE );

        if ( false === $written ) {
            return [ 'success' => false, 'error' => 'WP_Filesystem could not write .user.ini.' ];
        }

        return [ 'success' => true, 'error' => '' ];
    }

    /**
     * Parse .user.ini content from a string.
     *
     * @param string $content Raw file content.
     * @return array<string, string>
     */
    private static function parse_user_ini_content( string $content ): array {
        $config = [];
        $lines  = explode( "\n", $content );
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line || ';' === ( $line[0] ?? '' ) || '[' === ( $line[0] ?? '' ) ) {
                continue;
            }
            if ( false !== strpos( $line, '=' ) ) {
                $parts                       = explode( '=', $line, 2 );
                $config[ trim( $parts[0] ) ] = trim( $parts[1] );
            }
        }
        return $config;
    }

    /**
     * Schedule a delayed verification event for .user.ini changes.
     *
     * @param int $expected_mb Expected upload_max_filesize in MB after changes.
     * @return void
     */
    public static function schedule_verification( int $expected_mb ): void {
        update_option( self::STATUS_OPTION, 'pending' );
        update_option( 'pvr_limits_expected_mb', $expected_mb );

        if ( wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }

        wp_schedule_single_event(
            time() + self::USER_INI_VERIFY_DELAY,
            self::CRON_HOOK,
            [ $expected_mb ]
        );
    }

    /**
     * Verify that the expected upload limits have been applied.
     *
     * @param int $expected_mb Expected upload_max_filesize in MB.
     * @return bool True if limits meet or exceed the expected value.
     */
    public static function verify_limits_applied( int $expected_mb ): bool {
        $current_bytes = wp_max_upload_size();
        $expected_bytes = $expected_mb * 1024 * 1024;

        return $current_bytes >= $expected_bytes;
    }

    /**
     * Cron callback: verify .user.ini changes and update status.
     *
     * @param int $expected_mb Expected upload_max_filesize in MB.
     * @return void
     */
    public static function cron_verify_limits( int $expected_mb = 0 ): void {
        if ( 0 === $expected_mb ) {
            $expected_mb = absint( get_option( 'pvr_limits_expected_mb', 50 ) );
        }

        $applied = self::verify_limits_applied( $expected_mb );

        update_option( self::STATUS_OPTION, $applied ? 'applied' : 'failed' );

        self::log_operation( $applied ? 'verify_success' : 'verify_failed', [
            'expected_mb' => $expected_mb,
            'wp_max_upload' => wp_max_upload_size(),
        ] );
    }

    /**
     * Apply upload limits using the appropriate method for the current SAPI.
     *
     * This is the main entry point called by the AJAX handler.
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return array{success: bool, method: string, message: string, html: bool}
     */
    public static function apply_limits( array $values ): array {
        $method = self::get_recommended_method();

        if ( 'htaccess' === $method ) {
            return self::apply_via_htaccess( $values );
        }

        if ( 'user_ini' === $method ) {
            return self::apply_via_user_ini( $values );
        }

        return [
            'success' => false,
            'method'  => 'none',
            'message' => '',
            'html'    => true,
        ];
    }

    /**
     * Apply limits via .htaccess with backup, write, verify, and rollback.
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return array{success: bool, method: string, message: string, html: bool}
     */
    private static function apply_via_htaccess( array $values ): array {
        $htaccess_path = ABSPATH . '.htaccess';

        $backup_path = self::backup_htaccess( $htaccess_path );
        if ( false === $backup_path ) {
            self::log_operation( 'backup_failed', [] );
            return [
                'success' => false,
                'method'  => 'htaccess',
                'message' => self::get_htaccess_backup_error(),
                'html'    => true,
            ];
        }

        $write_result = self::write_htaccess_limits( $values );
        if ( ! $write_result['success'] ) {
            self::log_operation( 'write_failed', [ 'error' => $write_result['error'] ] );
            return [
                'success' => false,
                'method'  => 'htaccess',
                'message' => $write_result['error'],
                'html'    => false,
            ];
        }

        $check = self::verify_server_after_htaccess();
        if ( ! $check['ok'] ) {
            self::restore_htaccess_from_backup();
            self::log_operation( 'rollback', [
                'status' => $check['status'],
                'error'  => $check['error'],
            ] );

            return [
                'success' => false,
                'method'  => 'htaccess',
                'message' => self::get_htaccess_rollback_message(),
                'html'    => true,
            ];
        }

        self::log_operation( 'htaccess_written', [
            'directives' => $values,
        ] );

        return [
            'success' => true,
            'method'  => 'htaccess',
            'message' => self::get_htaccess_success_message(),
            'html'    => false,
        ];
    }

    /**
     * Apply limits via .user.ini with delayed verification scheduling.
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return array{success: bool, method: string, message: string, html: bool}
     */
    private static function apply_via_user_ini( array $values ): array {
        $write_result = self::write_user_ini_limits( $values );
        if ( ! $write_result['success'] ) {
            self::log_operation( 'write_failed', [ 'error' => $write_result['error'] ] );
            return [
                'success' => false,
                'method'  => 'user_ini',
                'message' => $write_result['error'],
                'html'    => false,
            ];
        }

        $upload_max = isset( $values['upload_max_filesize'] ) ? $values['upload_max_filesize'] : '50M';
        $expected_mb = (int) self::convert_to_bytes( $upload_max ) / ( 1024 * 1024 );

        self::schedule_verification( (int) $expected_mb );
        self::log_operation( 'user_ini_written', [
            'directives' => $values,
            'expected_mb' => $expected_mb,
        ] );

        $ttl    = (int) @ini_get( 'user_ini.cache_ttl' );
        $ttl    = $ttl > 0 ? $ttl : 300;
        $wait   = (int) ceil( $ttl / 60 );

        return [
            'success' => true,
            'method'  => 'user_ini',
            'message' => sprintf(
                /* translators: 1: wait time in minutes */
                __( 'PHP limits written via .user.ini. Changes will take effect within approximately %1$d minute(s) after PHP cache reload.', 'pvr-media-reviews-for-woocommerce' ),
                max( 1, $wait )
            ),
            'html' => false,
        ];
    }

    /**
     * Log an operation to the pvr_limits_log option.
     *
     * @param string $action Action identifier.
     * @param array  $data   Additional data.
     * @return void
     */
    public static function log_operation( string $action, array $data = [] ): void {
        $log = get_option( self::LOG_OPTION, [] );
        if ( ! is_array( $log ) ) {
            $log = [];
        }

        $log[] = [
            'action'    => $action,
            'timestamp' => gmdate( 'Y-m-d H:i:s' ),
            'sapi'      => function_exists( 'php_sapi_name' ) ? php_sapi_name() : 'unknown',
            'data'      => $data,
        ];

        if ( count( $log ) > 50 ) {
            $log = array_slice( $log, -50 );
        }

        update_option( self::LOG_OPTION, $log, false );
    }

    /**
     * Get the last log entries.
     *
     * @param int $limit Number of entries to return.
     * @return array
     */
    public static function get_log( int $limit = 10 ): array {
        $log = get_option( self::LOG_OPTION, [] );
        if ( ! is_array( $log ) ) {
            return [];
        }
        return array_slice( array_reverse( $log ), 0, $limit );
    }

    /**
     * Get the current limits status.
     *
     * @return string One of 'pending', 'applied', 'failed', or ''.
     */
    public static function get_status(): string {
        $status = get_option( self::STATUS_OPTION, '' );
        return in_array( $status, [ 'pending', 'applied', 'failed' ], true ) ? $status : '';
    }

    /**
     * Get the recommended limits values based on the max video size setting.
     *
     * @return array<string, string> Directive => recommended value.
     */
    public static function get_recommended_values(): array {
        $max_video_mb = max( 500, (int) get_option( 'pvr_max_video_size_mb', 500 ) );

        return [
            'upload_max_filesize'  => '500M',
            'post_max_size'        => '550M',
            'memory_limit'         => '600M',
            'max_execution_time'   => '300',
            'max_input_time'       => '300',
        ];
    }

    /**
     * Get the limit directives metadata for display and form rendering.
     *
     * @return array<int, array{key: string, post_key: string, label: string, description: string, recommended: string, help: string}>
     */
    public static function get_limits_meta(): array {
        $recommended = self::get_recommended_values();
        $max_video_mb = max( 500, (int) get_option( 'pvr_max_video_size_mb', 500 ) );

        return [
            [
                'key'         => 'upload_max_filesize',
                'post_key'    => 'pvr_upload_max_filesize',
                'label'       => 'upload_max_filesize',
                'description' => __( 'Maximum size of a single uploaded file.', 'pvr-media-reviews-for-woocommerce' ),
                'recommended' => $recommended['upload_max_filesize'],
                'help'        => sprintf(
                    /* translators: %d is the max video size in MB */
                    __( 'Must be at least %d MB to match your max video size setting.', 'pvr-media-reviews-for-woocommerce' ),
                    $max_video_mb
                ),
            ],
            [
                'key'         => 'post_max_size',
                'post_key'    => 'pvr_post_max_size',
                'label'       => 'post_max_size',
                'description' => __( 'Maximum size of all POST data combined.', 'pvr-media-reviews-for-woocommerce' ),
                'recommended' => $recommended['post_max_size'],
                'help'        => __( 'Should be larger than upload_max_filesize.', 'pvr-media-reviews-for-woocommerce' ),
            ],
            [
                'key'         => 'memory_limit',
                'post_key'    => 'pvr_memory_limit',
                'label'       => 'memory_limit',
                'description' => __( 'Maximum memory a script can allocate.', 'pvr-media-reviews-for-woocommerce' ),
                'recommended' => $recommended['memory_limit'],
                'help'        => __( 'Required for image processing and video compression.', 'pvr-media-reviews-for-woocommerce' ),
            ],
            [
                'key'         => 'max_execution_time',
                'post_key'    => 'pvr_max_execution_time',
                'label'       => 'max_execution_time',
                'description' => __( 'Maximum time in seconds a script is allowed to run.', 'pvr-media-reviews-for-woocommerce' ),
                'recommended' => $recommended['max_execution_time'],
                'help'        => __( 'Important for large file uploads and video processing.', 'pvr-media-reviews-for-woocommerce' ),
            ],
            [
                'key'         => 'max_input_time',
                'post_key'    => 'pvr_max_input_time',
                'label'       => 'max_input_time',
                'description' => __( 'Maximum time in seconds for parsing input data.', 'pvr-media-reviews-for-woocommerce' ),
                'recommended' => $recommended['max_input_time'],
                'help'        => __( 'Affects large file upload processing.', 'pvr-media-reviews-for-woocommerce' ),
            ],
        ];
    }

    /**
     * Check if a directive value meets or exceeds the recommended value.
     *
     * @param string $directive   Directive name.
     * @param string $current     Current value.
     * @param string $recommended Recommended value.
     * @return bool
     */
    public static function is_limit_sufficient( string $directive, string $current, string $recommended ): bool {
        if ( '—' === $current ) {
            return false;
        }

        if ( 'max_execution_time' === $directive || 'max_input_time' === $directive ) {
            return (int) $current >= (int) $recommended;
        }

        return self::convert_to_bytes( $current ) >= self::convert_to_bytes( $recommended );
    }

    /**
     * Convert a PHP ini value (with K/M/G suffix) to bytes.
     *
     * @param string $value Value like "64M", "1G", "1024K", or plain number.
     * @return int Bytes.
     */
    public static function convert_to_bytes( string $value ): int {
        $value = trim( $value );
        if ( '' === $value ) {
            return 0;
        }

        $last = strtolower( $value[ strlen( $value ) - 1 ] );
        $num  = (int) $value;

        switch ( $last ) {
            case 'g':
                $num *= 1024;
                // fall through
            case 'm':
                $num *= 1024;
                // fall through
            case 'k':
                $num *= 1024;
                break;
        }

        return $num;
    }

    /**
     * Validate a single INI directive value.
     *
     * @param string $directive Directive name.
     * @param string $value     Value to validate.
     * @return bool True if valid.
     */
    public static function validate_ini_value( string $directive, string $value ): bool {
        if ( 'max_execution_time' === $directive || 'max_input_time' === $directive ) {
            return is_numeric( $value ) && (int) $value >= 0;
        }

        return (bool) preg_match( '/^\d+[KMG]?$/i', $value );
    }

    /**
     * Unschedule the verification cron hook on plugin deactivation.
     * Also clears the legacy pre-1.0.8 hook name if present.
     *
     * @return void
     */
    public static function clear_scheduled_cron(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
        wp_clear_scheduled_hook( 'pvr_verify_upload_limits' );
    }

    /**
     * Get the HTML message for .htaccess backup failure.
     *
     * @return string
     */
    private static function get_htaccess_backup_error(): string {
        return '<div class="pvr-notice pvr-notice--error">'
            . '<p><strong>' . esc_html__( 'Automatic .htaccess modification failed.', 'pvr-media-reviews-for-woocommerce' ) . '</strong></p>'
            . '<p>' . esc_html__( 'Could not create a backup of .htaccess. Please increase PHP limits manually.', 'pvr-media-reviews-for-woocommerce' ) . '</p>'
            . '</div>';
    }

    /**
     * Get the HTML message for .htaccess rollback after server error.
     *
     * @return string
     */
    private static function get_htaccess_rollback_message(): string {
        return '<div class="pvr-notice pvr-notice--error">'
            . '<p><strong>' . esc_html__( 'Automatic .htaccess modification caused a server error and was reverted.', 'pvr-media-reviews-for-woocommerce' ) . '</strong></p>'
            . '<p>' . esc_html__( 'Please increase PHP limits manually. See the manual configuration instructions below.', 'pvr-media-reviews-for-woocommerce' ) . '</p>'
            . '</div>';
    }

    /**
     * Get the success message for .htaccess write.
     *
     * @return string
     */
    private static function get_htaccess_success_message(): string {
        return sprintf(
            /* translators: %s is the method name */
            __( 'PHP limits written via %s. Changes are active immediately.', 'pvr-media-reviews-for-woocommerce' ),
            '.htaccess'
        );
    }
}
