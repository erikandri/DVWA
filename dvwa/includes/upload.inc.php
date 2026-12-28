<?php

/**
 * Return the private upload directory only when it is outside the document root.
 */
function dvwaUploadDirectory() {
	global $_DVWA;

	$directory = $_DVWA[ 'upload_dir' ] ?? ( getenv( 'DVWA_UPLOAD_DIR' ) ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dvwa-uploads' );
	if( !is_string( $directory ) || $directory === '' ) {
		return false;
	}

	if( !is_dir( $directory ) && !@mkdir( $directory, 0700, true ) && !is_dir( $directory ) ) {
		return false;
	}

	$realDirectory = realpath( $directory );
	$documentRoot = realpath( $_SERVER[ 'DOCUMENT_ROOT' ] ?? '' );
	if( $documentRoot === false && defined( 'DVWA_WEB_PAGE_TO_ROOT' ) ) {
		$documentRoot = realpath( getcwd() . DIRECTORY_SEPARATOR . DVWA_WEB_PAGE_TO_ROOT );
	}
	if( $realDirectory === false || $documentRoot === false ) {
		return false;
	}

	$documentRoot = rtrim( $documentRoot, DIRECTORY_SEPARATOR );
	if( $documentRoot === '' || $realDirectory === $documentRoot || strpos( $realDirectory, $documentRoot . DIRECTORY_SEPARATOR ) === 0 ) {
		return false;
	}

	if( !@chmod( $realDirectory, 0700 ) ) {
		return false;
	}
	$permissions = @fileperms( $realDirectory );
	if( $permissions === false || ( $permissions & 0077 ) !== 0 || !is_writable( $realDirectory ) ) {
		return false;
	}

	return $realDirectory;
}

/**
 * Validate, decode, and re-encode an uploaded JPEG or PNG into private storage.
 */
function dvwaStoreUploadedImage( $file ) {
	if( !is_array( $file ) || ( $file[ 'error' ] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || !isset( $file[ 'tmp_name' ] ) || !is_string( $file[ 'tmp_name' ] ) || !is_uploaded_file( $file[ 'tmp_name' ] ) ) {
		return false;
	}

	$size = @filesize( $file[ 'tmp_name' ] );
	if( $size === false || $size < 1 || $size > 100000 ) {
		return false;
	}

	$imageInfo = @getimagesize( $file[ 'tmp_name' ] );
	if( $imageInfo === false || !isset( $imageInfo[ 0 ], $imageInfo[ 1 ], $imageInfo[ 2 ], $imageInfo[ 'mime' ] ) ) {
		return false;
	}

	$allowedTypes = array(
		IMAGETYPE_JPEG => array( 'image/jpeg', '.jpg' ),
		IMAGETYPE_PNG  => array( 'image/png', '.png' ),
	);
	if( !isset( $allowedTypes[ $imageInfo[ 2 ] ] ) || $imageInfo[ 'mime' ] !== $allowedTypes[ $imageInfo[ 2 ] ][ 0 ] ) {
		return false;
	}

	$finfo = new finfo( FILEINFO_MIME_TYPE );
	if( $finfo->file( $file[ 'tmp_name' ] ) !== $allowedTypes[ $imageInfo[ 2 ] ][ 0 ] ) {
		return false;
	}

	$width = $imageInfo[ 0 ];
	$height = $imageInfo[ 1 ];
	if( $width < 1 || $height < 1 || $width > 4096 || $height > 4096 || $width * $height > 5000000 || !function_exists( 'imagecreatefromstring' ) ) {
		return false;
	}

	$imageData = @file_get_contents( $file[ 'tmp_name' ] );
	$image = $imageData === false ? false : @imagecreatefromstring( $imageData );
	unset( $imageData );
	if( $image === false ) {
		return false;
	}

	$directory = dvwaUploadDirectory();
	if( $directory === false ) {
		imagedestroy( $image );
		return false;
	}

	$tempPath = @tempnam( $directory, '.dvwa-upload-' );
	if( $tempPath === false ) {
		imagedestroy( $image );
		return false;
	}

	if( $imageInfo[ 2 ] === IMAGETYPE_PNG ) {
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$encoded = @imagepng( $image, $tempPath, 6 );
	}
	else {
		$encoded = @imagejpeg( $image, $tempPath, 90 );
	}
	imagedestroy( $image );

	$saved = false;
	if( $encoded && @chmod( $tempPath, 0600 ) ) {
		try {
			$fileName = bin2hex( random_bytes( 16 ) ) . $allowedTypes[ $imageInfo[ 2 ] ][ 1 ];
			$saved = @rename( $tempPath, $directory . DIRECTORY_SEPARATOR . $fileName );
		}
		catch( Throwable $exception ) {
			$saved = false;
		}
	}

	if( file_exists( $tempPath ) ) {
		@unlink( $tempPath );
	}

	return $saved;
}

/**
 * Handle uploads consistently at every configured security level.
 */
function dvwaHandleImageUpload( $file ) {
	global $html;

	if( isset( $_POST[ 'Upload' ] ) ) {
		checkToken( $_POST[ 'user_token' ] ?? '', $_SESSION[ 'session_token' ] ?? null, 'index.php' );
		if( dvwaStoreUploadedImage( $file ) ) {
			$html .= '<pre>Image uploaded successfully.</pre>';
		}
		else {
			$html .= '<pre>Your image was not uploaded. We can only accept JPEG or PNG images smaller than 100 KB.</pre>';
		}
	}

	generateSessionToken();
}

?>
