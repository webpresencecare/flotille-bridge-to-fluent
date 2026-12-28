<?php
/**
 * REST routes: who may call them, and what they answer.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Routes;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Rest
 */
class RestTest extends Bridge_TestCase {

	/**
	 * A request's response.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route after the namespace.
	 * @param array<string, mixed> $params Parameters.
	 * @return WP_REST_Response
	 */
	private function call( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/' . Routes::REST_NAMESPACE . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		return rest_do_request( $request );
	}

	/**
	 * A user who manages the plugin (a network administrator on a network).
	 *
	 * @return int
	 */
	private function manager(): int {
		return $this->user( 'administrator', is_multisite() );
	}

	public function test_redeem_is_for_logged_in_members_only(): void {
		$this->assertSame( 401, $this->call( 'POST', '/points/redeem', array( 'reward' => 'x' ) )->get_status() );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 404, $this->call( 'POST', '/points/redeem', array( 'reward' => 'x' ) )->get_status(), 'An unknown reward.' );
		Settings::update( array( 'parts' => array( 'points' => false ) ) );
		$this->assertSame( 404, $this->call( 'POST', '/points/redeem', array( 'reward' => 'x' ) )->get_status(), 'Points switched off.' );
	}

	public function test_adjust_needs_a_manager_and_a_reason(): void {
		$member = $this->user( 'subscriber' );
		wp_set_current_user( $this->user( 'administrator' ) );
		if ( is_multisite() ) {
			$this->assertSame(
				403,
				$this->call(
					'POST',
					'/points/adjust',
					array(
						'user'   => $member,
						'points' => 5,
						'reason' => 'x',
					)
				)->get_status(),
				'A site administrator does not change the network’s points.'
			);
		}
		wp_set_current_user( $this->manager() );
		$this->assertSame(
			400,
			$this->call(
				'POST',
				'/points/adjust',
				array(
					'user'   => $member,
					'points' => 5,
					'reason' => ' ',
				)
			)->get_status()
		);
		$this->assertSame(
			400,
			$this->call(
				'POST',
				'/points/adjust',
				array(
					'user'   => $member,
					'points' => 0,
					'reason' => 'x',
				)
			)->get_status()
		);
		$response = $this->call(
			'POST',
			'/points/adjust',
			array(
				'user'   => $member,
				'points' => -5,
				'reason' => 'Correction',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( -5, $response->get_data()['balance'] );
		$row = Ledger::entries( array( 'user' => $member ) )['items'][0];
		$this->assertSame( 'Correction', $row['note'] );
		$this->assertSame( get_current_user_id(), $row['actor_id'] );
	}

	public function test_entries_with_names_and_total(): void {
		$member = $this->user( 'subscriber' );
		Ledger::add( $member, 10, 'post', array( 'ref' => 'post/1/1' ) );
		Ledger::add( $member, 3, 'manual', array( 'note' => 'Gift' ) );
		wp_set_current_user( $this->manager() );
		$response = $this->call( 'GET', '/points/entries', array( 'per_page' => 1 ) );
		$this->assertSame( '2', $response->get_headers()['X-WP-Total'] );
		$item = $response->get_data()[0];
		$this->assertSame( get_userdata( $member )->display_name, $item['member'] );
		$this->assertSame( 'Gift', $item['note'] );
		$this->assertNotSame( '', $item['event_label'] );
		$this->assertSame( 1, count( $this->call( 'GET', '/points/entries', array( 'event' => 'post' ) )->get_data() ) );
	}

	public function test_members_search_the_network(): void {
		$member = self::factory()->user->create( array( 'display_name' => 'Zebulon Quill' ) );
		wp_set_current_user( $this->manager() );
		$found = $this->call( 'GET', '/members', array( 'search' => 'Zebulon' ) )->get_data();
		$this->assertSame( array( $member ), array_column( $found, 'id' ) );
		$this->assertSame( array(), $this->call( 'GET', '/members' )->get_data() );
	}

	public function test_settings_are_checked_on_save(): void {
		wp_set_current_user( $this->manager() );
		$response = $this->call(
			'POST',
			'/settings',
			array(
				'settings' => array(
					'parts' => array( 'dates' => true ),
					'dates' => array( 'hours' => -3 ),
				),
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['settings']['parts']['dates'] );
		$this->assertSame( 1, $response->get_data()['settings']['dates']['hours'] );
		$this->assertArrayHasKey( 'post', $response->get_data()['events'] );
	}
}
