<?php
/**
 * Privacy: the exporter lists the member's points history, the eraser deletes it.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Privacy;

/**
 * @covers \Flotille\Bridge_To_Fluent\Privacy
 */
class PrivacyTest extends Bridge_TestCase {

	public function test_export_and_erase(): void {
		$user  = $this->user( 'subscriber' );
		$email = get_userdata( $user )->user_email;
		Ledger::add( $user, 10, 'manual', array( 'note' => 'Welcome gift' ) );
		Ledger::add( $this->user( 'subscriber' ), 3, 'manual' );

		$this->assertArrayHasKey( Privacy::ID, apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$export = Privacy::export( $email );
		$this->assertCount( 1, $export['data'] );
		$this->assertTrue( $export['done'] );
		$this->assertStringContainsString( 'Welcome gift', (string) wp_json_encode( $export['data'] ) );

		$erase = Privacy::erase( $email );
		$this->assertTrue( $erase['items_removed'] );
		$this->assertSame( 0, Ledger::entries( array( 'user' => $user ) )['total'] );
		$this->assertSame( 1, Ledger::entries()['total'], 'Other members keep theirs.' );
		$this->assertSame( array(), Privacy::export( 'nobody@example.com' )['data'] );
	}
}
