<?php
/**
 * TRIM — cuts the empty transparent border off cut-out photos (PNG / WebP), so every piece is shown equally large.
 * Runs once per photo: right after an upload in the studio, or the first time the shop shows an older photo.
 * The uploaded file itself is kept; the cropped copy is saved next to it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mta_trim( $id ) {
	if ( get_post_meta( $id, '_mta_trim', true ) || ! function_exists( 'imagecrop' ) ) {
		return;
	}
	update_post_meta( $id, '_mta_trim', 'done' ); // first, so a photo that fails is never tried on every visit
	$file = get_attached_file( $id );
	$type = get_post_mime_type( $id );
	if ( ! in_array( $type, array( 'image/png', 'image/webp' ), true ) || ! $file || ! is_file( $file ) ) {
		return;
	}
	$size = getimagesize( $file );
	if ( ! $size || $size[0] * $size[1] > 16000000 ) {
		return;
	}
	wp_raise_memory_limit( 'image' );
	$im = 'image/png' === $type ? @imagecreatefrompng( $file ) : @imagecreatefromwebp( $file ); // phpcs:ignore
	if ( ! $im ) {
		return;
	}
	imagepalettetotruecolor( $im );
	$w = imagesx( $im );
	$h = imagesy( $im );

	// Look at a small copy: quick, and single stray pixels do not count.
	$k     = max( 1, max( $w, $h ) / 240 );
	$sw    = max( 1, (int) round( $w / $k ) );
	$sh    = max( 1, (int) round( $h / $k ) );
	$small = imagecreatetruecolor( $sw, $sh );
	imagealphablending( $small, false );
	imagefill( $small, 0, 0, imagecolorallocatealpha( $small, 0, 0, 0, 127 ) );
	imagecopyresampled( $small, $im, 0, 0, 0, 0, $sw, $sh, $w, $h );
	$x0 = $sw;
	$y0 = $sh;
	$x1 = -1;
	$y1 = -1;
	for ( $y = 0; $y < $sh; $y++ ) {
		for ( $x = 0; $x < $sw; $x++ ) {
			if ( ( ( imagecolorat( $small, $x, $y ) >> 24 ) & 127 ) < 112 ) { // 127 = fully transparent
				$x0 = min( $x0, $x );
				$x1 = max( $x1, $x );
				$y0 = min( $y0, $y );
				$y1 = max( $y1, $y );
			}
		}
	}
	if ( $x1 < 0 ) {
		return; // nothing visible
	}
	$left   = max( 0, (int) floor( ( $x0 - 1 ) * $w / $sw ) );
	$top    = max( 0, (int) floor( ( $y0 - 1 ) * $h / $sh ) );
	$right  = min( $w, (int) ceil( ( $x1 + 2 ) * $w / $sw ) );
	$bottom = min( $h, (int) ceil( ( $y1 + 2 ) * $h / $sh ) );
	if ( ( $right - $left ) > 0.97 * $w && ( $bottom - $top ) > 0.97 * $h ) {
		return; // already tight
	}
	imagealphablending( $im, false );
	$cut = imagecreatetruecolor( $right - $left, $bottom - $top );
	imagealphablending( $cut, false );
	imagesavealpha( $cut, true );
	imagecopy( $cut, $im, 0, 0, $left, $top, $right - $left, $bottom - $top );

	$name = wp_unique_filename( dirname( $file ), preg_replace( '/\.\w+$/', '', wp_basename( $file ) ) . '-cut.' . pathinfo( $file, PATHINFO_EXTENSION ) );
	$new  = dirname( $file ) . '/' . $name;
	$ok   = 'image/png' === $type ? imagepng( $cut, $new, 6 ) : imagewebp( $cut, $new, 88 );
	if ( ! $ok ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	update_attached_file( $id, $new );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $new ) );
	update_post_meta( $id, '_mta_trim', wp_basename( $file ) ); // name of the untouched upload
}

/** Older photos: at most two per page view, so nobody waits long. */
function mta_trim_later( $id ) {
	static $n = 0;
	if ( $n < 2 && ! get_post_meta( $id, '_mta_trim', true ) ) {
		$n++;
		mta_trim( $id );
	}
}
