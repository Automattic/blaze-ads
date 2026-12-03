<?php
/**
 * Class Jetpack_Connect_Handler_Test
 *
 * @package BlazeAds\Tests
 */

namespace BlazeAds\Tests;

use Automattic\Jetpack\Connection\Manager;
use BlazeAds\Exceptions\API_Exception;
use BlazeAds\Jetpack_Connect_Handler;
use BlazeAds\Tests\Framework\BA_Unit_Test_Case;
use WP_Error;

/**
 * Jetpack Connect Handler Test.
 *
 * Tests the Jetpack_Connect_Handler class.
 */
class Jetpack_Connect_Handler_Test extends BA_Unit_Test_Case {

	/**
	 * The merchant's Connect click forces a fresh registration attempt, so Jetpack Connection's
	 * retry backoff (9.11+) cannot hand back a previous failure instead.
	 *
	 * @covers \BlazeAds\Jetpack_Connect_Handler::start_connection
	 */
	public function test_start_connection_forces_registration() {
		$manager = $this->createMock( Manager::class );
		$manager->method( 'is_connected' )->willReturn( false );
		$manager->expects( $this->once() )
			->method( 'try_registration' )
			->with( true, true )
			->willReturn( new WP_Error( 'registration_failed', 'Registration failed' ) );

		$handler = new Jetpack_Connect_Handler();
		$this->set_connection_manager( $handler, $manager );

		$this->expectException( API_Exception::class );
		$handler->start_connection( admin_url() );
	}

	/**
	 * Replaces the handler's private connection manager.
	 *
	 * @param Jetpack_Connect_Handler $handler The handler.
	 * @param Manager                 $manager The connection manager to use.
	 */
	private function set_connection_manager( Jetpack_Connect_Handler $handler, Manager $manager ): void {
		$property = new \ReflectionProperty( Jetpack_Connect_Handler::class, 'connection_manager' );
		$property->setAccessible( true );
		$property->setValue( $handler, $manager );
	}
}
