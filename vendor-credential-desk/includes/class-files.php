<?php
/**
 * Private credential file validation and streaming.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Files
 */
class VCD_Files {

	/**
	 * Allowed MIME types and extensions.
	 *
	 * @return array
	 */
	public static function allowed_mimes() {
		return array(
			'pdf'  => 'application/pdf',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
		);
	}

	/**
	 * Store an uploaded file after strict validation.
	 *
	 * @param array $file $_FILES entry.
	 * @param int   $vendor_id Vendor.
	 * @return array|WP_Error Metadata on success.
	 */
	public function store_upload( $file, $vendor_id ) {
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			return new WP_Error( 'vcd_no_file', __( 'Choose a PDF, JPG, or PNG file to upload.', 'vendor-credential-desk' ) );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'vcd_upload_error', $this->upload_error( (int) $file['error'] ) );
		}
		$settings = vcd_settings();
		$max_size = max( 1, (int) $settings['max_upload_mb'] ) * MB_IN_BYTES;
		if ( ! isset( $file['size'] ) || (int) $file['size'] <= 0 || (int) $file['size'] > $max_size ) {
			return new WP_Error( 'vcd_file_size', sprintf( __( 'The file must be larger than zero and no more than %d MB.', 'vendor-credential-desk' ), (int) $settings['max_upload_mb'] ) );
		}
		if ( ! isset( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) && ! defined( 'VCD_TESTING' ) ) {
			return new WP_Error( 'vcd_upload_source', __( 'The upload could not be verified. Please try again.', 'vendor-credential-desk' ) );
		}

		$original = isset( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '';
		$extension = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );
		$mimes     = self::allowed_mimes();
		if ( ! isset( $mimes[ $extension ] ) ) {
			return new WP_Error( 'vcd_file_type', __( 'Only PDF, JPG, and PNG files are accepted.', 'vendor-credential-desk' ) );
		}

		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $original, $mimes );
		if ( empty( $checked['type'] ) || empty( $checked['ext'] ) || $checked['type'] !== $mimes[ $extension ] ) {
			return new WP_Error( 'vcd_file_mime', __( 'The file contents do not match its extension.', 'vendor-credential-desk' ) );
		}

		$detected = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$detected = finfo_file( $finfo, $file['tmp_name'] );
				finfo_close( $finfo );
			}
		}
		if ( $detected && ! in_array( $detected, array( 'application/pdf', 'image/jpeg', 'image/png', 'application/octet-stream' ), true ) ) {
			return new WP_Error( 'vcd_file_content', __( 'The file contains an unsupported data type.', 'vendor-credential-desk' ) );
		}
		if ( 'pdf' === $extension ) {
			$handle = fopen( $file['tmp_name'], 'rb' );
			$header = $handle ? fread( $handle, 5 ) : '';
			if ( $handle ) {
				fclose( $handle );
			}
			if ( '%PDF-' !== $header ) {
				return new WP_Error( 'vcd_pdf_header', __( 'The PDF file has an invalid document header.', 'vendor-credential-desk' ) );
			}
		} else {
			$image = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $image || $image[2] !== ( 'png' === $extension ? IMAGETYPE_PNG : IMAGETYPE_JPEG ) ) {
				return new WP_Error( 'vcd_image', __( 'The image could not be read or does not match its extension.', 'vendor-credential-desk' ) );
			}
		}

		$directory = $this->vendor_directory( $vendor_id, true );
		if ( is_wp_error( $directory ) ) {
			return $directory;
		}
		$filename = wp_generate_password( 40, false, false ) . '.' . $extension;
		$key      = 'vendor-' . (int) $vendor_id . '/' . $filename;
		$target   = $directory . '/' . $filename;
		$moved    = is_uploaded_file( $file['tmp_name'] ) ? move_uploaded_file( $file['tmp_name'], $target ) : rename( $file['tmp_name'], $target );
		if ( ! $moved ) {
			return new WP_Error( 'vcd_file_move', __( 'The file passed validation but could not be saved. Check private-directory permissions.', 'vendor-credential-desk' ) );
		}
		@chmod( $target, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		return array(
			'file_key'      => $key,
			'original_name' => $original,
			'mime_type'     => $mimes[ $extension ],
			'file_size'     => (int) $file['size'],
		);
	}

	/**
	 * Absolute vendor directory.
	 *
	 * @param int  $vendor_id Vendor.
	 * @param bool $create Create if absent.
	 * @return string|WP_Error
	 */
	public function vendor_directory( $vendor_id, $create = false ) {
		$base = WP_CONTENT_DIR . '/vcd-private';
		$dir  = $base . '/vendor-' . (int) $vendor_id;
		if ( $create && ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return new WP_Error( 'vcd_mkdir', __( 'The private upload directory could not be created.', 'vendor-credential-desk' ) );
			}
			if ( ! file_exists( $base . '/.htaccess' ) ) {
				@file_put_contents( $base . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			}
			if ( ! file_exists( $base . '/web.config' ) ) {
				$xml = '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>';
				@file_put_contents( $base . '/web.config', $xml ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			}
			if ( ! file_exists( $base . '/index.php' ) ) {
				@file_put_contents( $base . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		return $dir;
	}

	/**
	 * Resolve a known file key safely.
	 *
	 * @param string $key Stored key.
	 * @return string|false
	 */
	public function absolute_path( $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/^vendor-\d+\/[a-zA-Z0-9]{20,64}\.(pdf|jpg|jpeg|png)$/', $key ) ) {
			return false;
		}
		$base = realpath( WP_CONTENT_DIR . '/vcd-private' );
		$path = realpath( WP_CONTENT_DIR . '/vcd-private/' . $key );
		if ( ! $base || ! $path || 0 !== strpos( $path, $base . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			return false;
		}
		return $path;
	}

	/**
	 * Stream a file and exit.
	 *
	 * @param object $version Version row.
	 * @return void
	 */
	public function stream( $version ) {
		$path = $this->absolute_path( $version->file_key );
		if ( ! $path ) {
			status_header( 404 );
			esc_html_e( 'The requested file is unavailable. Contact the site administrator.', 'vendor-credential-desk' );
			exit;
		}
		$name = $version->original_name ? $version->original_name : 'credential-' . $version->id;
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Upload error copy.
	 *
	 * @param int $code PHP upload error.
	 * @return string
	 */
	private function upload_error( $code ) {
		$messages = array(
			UPLOAD_ERR_INI_SIZE   => __( 'The file exceeds the server upload limit.', 'vendor-credential-desk' ),
			UPLOAD_ERR_FORM_SIZE  => __( 'The file exceeds the form limit.', 'vendor-credential-desk' ),
			UPLOAD_ERR_PARTIAL    => __( 'The file was only partially uploaded. Please try again.', 'vendor-credential-desk' ),
			UPLOAD_ERR_NO_TMP_DIR => __( 'The server is missing a temporary upload directory.', 'vendor-credential-desk' ),
			UPLOAD_ERR_CANT_WRITE => __( 'The server could not write the uploaded file.', 'vendor-credential-desk' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'The upload failed. Please try again.', 'vendor-credential-desk' );
	}
}
