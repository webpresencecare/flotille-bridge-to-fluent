<?php
/**
 * Points block on the site (dynamic: WordPress calls this file for each block).
 *
 * @package Flotille\Bridge_To_Fluent
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in render_points().
echo Flotille\Bridge_To_Fluent\Blocks::render_points( $attributes );
