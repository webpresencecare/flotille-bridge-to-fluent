<?php
/**
 * Blocks: registers every block built into build/blocks/ (one folder per block, each with its block.json) from the
 * manifest the build writes (build/blocks/blocks-manifest.php): WordPress reads one PHP file instead of a block.json
 * per block. The two steps of `wp_register_block_types_from_metadata_collection()` are done here, so each registered
 * block is at hand for its script translations.
 *
 * The Points block (`flotille-bridge-to-fluent/points`) is rendered here: the logged-in member's balance, the
 * rewards they can redeem (on the shop site), and their recent history. Visitors get a link to log in.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use WP_Block_Metadata_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration and the Points block's output.
 */
final class Blocks {

	/** The Points block's store (Interactivity API). */
	public const STORE = 'flotille-bridge-to-fluent/points';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the built blocks and their script translations.
	 *
	 * @return void
	 */
	public static function register(): void {
		$path = FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/build/blocks';
		if ( ! is_readable( $path . '/blocks-manifest.php' ) ) {
			return;
		}
		wp_register_block_metadata_collection( $path, $path . '/blocks-manifest.php' );
		foreach ( WP_Block_Metadata_Registry::get_collection_block_metadata_files( $path ) as $file ) {
			$block = register_block_type_from_metadata( $file );
			// Core gives the editor scripts the text domain; the translations path is the plugin's own folder.
			foreach ( false === $block ? array() : $block->editor_script_handles as $handle ) {
				wp_set_script_translations( $handle, 'flotille-bridge-to-fluent', FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/languages' );
			}
		}
	}

	/**
	 * The Points block's HTML (called by its render.php).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_points( array $attributes ): string {
		if ( ! Settings::part( 'points' ) ) {
			return '';
		}
		$user = get_current_user_id();
		if ( $user < 1 ) {
			return sprintf(
				'<div %1$s><p><a href="%2$s">%3$s</a></p></div>',
				get_block_wrapper_attributes(),
				esc_url( wp_login_url( (string) get_permalink() ) ),
				esc_html__( 'Log in to see your points.', 'flotille-bridge-to-fluent' )
			);
		}

		$balance = Ledger::balance( $user );
		/* translators: %s: a number of points. */
		$template = __( 'Your points: %s', 'flotille-bridge-to-fluent' );
		wp_interactivity_state(
			self::STORE,
			array(
				'balance'         => $balance,
				'balanceTemplate' => $template,
				'locale'          => str_replace( '_', '-', determine_locale() ),
				'url'             => rest_url( Routes::REST_NAMESPACE . '/points/redeem' ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'busy'            => false,
				'message'         => '',
				'code'            => '',
				// Derived state, as the server renders it (view.js computes the same in the browser).
				'balanceText'     => sprintf( $template, number_format_i18n( $balance ) ),
				'hasMessage'      => false,
				'cannotAfford'    => static function () use ( $balance ): bool {
					$context = wp_interactivity_get_context();
					return $balance < (int) ( $context['cost'] ?? 0 );
				},
				'notConfirming'   => static function (): bool {
					return empty( wp_interactivity_get_context()['confirming'] );
				},
				'done'            => __( 'Here is your code. Enter it at checkout.', 'flotille-bridge-to-fluent' ),
				'doneEmailed'     => __( 'Here is your code. It is also on its way to your email. Enter it at checkout.', 'flotille-bridge-to-fluent' ),
				'failed'          => __( 'Something went wrong. Please try again.', 'flotille-bridge-to-fluent' ),
			)
		);

		$html = sprintf(
			'<p class="flotille-bridge-to-fluent-points-balance" data-wp-text="state.balanceText">%s</p>',
			esc_html( sprintf( $template, number_format_i18n( $balance ) ) )
		);
		if ( ! isset( $attributes['showRewards'] ) || ! empty( $attributes['showRewards'] ) ) {
			$html .= self::rewards_html( $balance );
		}
		if ( ! isset( $attributes['showHistory'] ) || ! empty( $attributes['showHistory'] ) ) {
			$count = is_numeric( $attributes['historyCount'] ?? null ) ? max( 1, min( 50, (int) $attributes['historyCount'] ) ) : 10;
			$html .= self::history_html( $user, $count );
		}
		$wrapper = get_block_wrapper_attributes( array( 'data-wp-interactive' => self::STORE ) );
		return sprintf( '<div %1$s>%2$s</div>', $wrapper, $html );
	}

	/**
	 * The rewards: Redeem buttons on the shop site, a link to it elsewhere.
	 *
	 * @param int $balance The member's balance.
	 * @return string
	 */
	private static function rewards_html( int $balance ): string {
		$rewards = Settings::all()['points']['rewards'];
		if ( ! $rewards ) {
			return '';
		}
		$html = '<h3>' . esc_html__( 'Rewards', 'flotille-bridge-to-fluent' ) . '</h3>';
		if ( ! Rewards::available_here() ) {
			$page = Settings::part( 'account' ) ? Account::url( 'points' ) : '';
			$page = '' !== $page ? $page : Settings::points_page_url();
			$shop = '' !== $page ? $page : ( is_multisite() ? get_home_url( Settings::shop_site() ) : home_url() );
			return $html . sprintf(
				'<p>%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Rewards are redeemed on the shop site.', 'flotille-bridge-to-fluent' ),
				esc_url( $shop ),
				esc_html( Rest::site_name( Settings::shop_site() ) )
			);
		}
		$html .= '<ul class="flotille-bridge-to-fluent-points-rewards">';
		foreach ( $rewards as $reward ) {
			$context = array(
				'id'         => $reward['id'],
				'cost'       => $reward['cost'],
				'confirming' => false,
			);
			$cost    = sprintf(
				/* translators: %s: a number of points. */
				_n( '%s point', '%s points', $reward['cost'], 'flotille-bridge-to-fluent' ),
				number_format_i18n( $reward['cost'] )
			);
			$html .= sprintf(
				'<li data-wp-context="%1$s"><span class="flotille-bridge-to-fluent-points-reward-name">%2$s (%3$s)</span>'
				. '<button type="button" class="wp-element-button" data-wp-bind--hidden="context.confirming" data-wp-bind--disabled="state.cannotAfford" data-wp-on--click="actions.ask"%4$s>%5$s</button>'
				. '<span hidden data-wp-bind--hidden="state.notConfirming">%6$s <button type="button" class="wp-element-button" data-wp-bind--disabled="state.busy" data-wp-on--click="actions.redeem">%7$s</button> <button type="button" data-wp-on--click="actions.cancel">%8$s</button></span></li>',
				esc_attr( (string) wp_json_encode( $context ) ),
				esc_html( Rewards::label( $reward ) ),
				esc_html( $cost ),
				$balance < $reward['cost'] ? ' disabled' : '',
				esc_html__( 'Redeem', 'flotille-bridge-to-fluent' ),
				/* translators: %s: a number of points, for example "500 points". */
				esc_html( sprintf( __( 'Spend %s?', 'flotille-bridge-to-fluent' ), $cost ) ),
				esc_html__( 'Confirm', 'flotille-bridge-to-fluent' ),
				esc_html__( 'Cancel', 'flotille-bridge-to-fluent' )
			);
		}
		$html .= '</ul>';
		$html .= '<div role="status" aria-live="polite"><p hidden data-wp-bind--hidden="!state.hasMessage" data-wp-text="state.message"></p>'
			. '<p hidden class="flotille-bridge-to-fluent-points-code" data-wp-bind--hidden="!state.code" data-wp-text="state.code"></p></div>';
		return $html;
	}

	/**
	 * The member's recent history.
	 *
	 * @param int $user_id Member.
	 * @param int $count   Most rows.
	 * @return string
	 */
	private static function history_html( int $user_id, int $count ): string {
		$rows = Ledger::entries(
			array(
				'user'     => $user_id,
				'per_page' => $count,
			)
		);
		$html = '<h3>' . esc_html__( 'Recent points', 'flotille-bridge-to-fluent' ) . '</h3>';
		if ( ! $rows['items'] ) {
			return $html . '<p>' . esc_html__( 'No points yet.', 'flotille-bridge-to-fluent' ) . '</p>';
		}
		$html .= '<ul class="flotille-bridge-to-fluent-points-history">';
		foreach ( $rows['items'] as $row ) {
			$html .= sprintf(
				'<li><span class="flotille-bridge-to-fluent-points-change">%1$s</span><span>%2$s</span><time datetime="%3$s">%4$s</time></li>',
				esc_html( Crm::signed( $row['points'] ) ),
				esc_html( self::member_text( $row ) ),
				esc_attr( gmdate( 'c', (int) strtotime( $row['created_at'] . ' UTC' ) ) ),
				esc_html( Crm::date( $row['created_at'] ) )
			);
		}
		return $html . '</ul>';
	}

	/**
	 * A history row as the member sees it: the event, the note of rewards and manual changes, and the coupon code of
	 * a reward (it is theirs).
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string
	 */
	public static function member_text( array $row ): string {
		$text = Crm::describe( $row );
		if ( Points::REDEEM === $row['event'] && '' !== $row['detail'] && $row['points'] < 0 ) {
			/* translators: 1: reward, 2: coupon code. */
			$text = sprintf( __( '%1$s (code %2$s)', 'flotille-bridge-to-fluent' ), $text, $row['detail'] );
		}
		return $text;
	}
}
