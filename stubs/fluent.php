<?php
/**
 * The parts of FluentCRM this plugin extends, for PHPStan only (FluentCRM itself is a separate plugin).
 *
 * @package Flotille\Bridge_To_Fluent
 */

namespace FluentCrm\App\Services\Funnel {

	/**
	 * FluentCRM's automation step.
	 */
	abstract class BaseAction {
		/** @var string */
		protected $actionName;
		/** @var int */
		protected $priority = 10;
		public function __construct() {}
		/** @return array<string, mixed> */
		abstract public function getBlock();
		/** @return array<string, mixed> */
		abstract public function getBlockFields();
		/**
		 * @param mixed $subscriber
		 * @param mixed $sequence
		 * @param mixed $funnelSubscriberId
		 * @param mixed $funnelMetric
		 * @return void
		 */
		abstract public function handle( $subscriber, $sequence, $funnelSubscriberId, $funnelMetric );
	}

	/**
	 * FluentCRM's automation trigger.
	 */
	abstract class BaseTrigger {
		/** @var string */
		protected $triggerName;
		/** @var int */
		protected $actionArgNum = 1;
		/** @var int */
		protected $priority = 10;
		public function __construct() {}
		/** @return array<string, mixed> */
		abstract public function getTrigger();
		/** @return array<string, mixed> */
		abstract public function getFunnelSettingsDefaults();
		/**
		 * @param mixed $funnel
		 * @return array<string, mixed>
		 */
		abstract public function getSettingsFields( $funnel );
		/**
		 * @param mixed $funnel
		 * @param mixed $originalArgs
		 * @return void
		 */
		abstract public function handle( $funnel, $originalArgs );
		/**
		 * @param mixed $funnel
		 * @return array<string, mixed>
		 */
		public function getFunnelConditionDefaults( $funnel ) { return array(); }
		/**
		 * @param mixed $funnel
		 * @return array<string, mixed>
		 */
		public function getConditionFields( $funnel ) { return array(); }
	}

	/**
	 * FluentCRM's automation helpers.
	 */
	class FunnelHelper {
		/**
		 * @param mixed  $funnelSubId
		 * @param mixed  $sequenceId
		 * @param string $status
		 * @return void
		 */
		public static function changeFunnelSubSequenceStatus( $funnelSubId, $sequenceId, $status = 'complete' ) {}
		/**
		 * @param mixed $emailOrUserId
		 * @return object|null
		 */
		public static function getSubscriber( $emailOrUserId ) { return null; }
		/**
		 * @param mixed $funnelId
		 * @param mixed $subscriberId
		 * @return bool
		 */
		public static function ifAlreadyInFunnel( $funnelId, $subscriberId ) { return false; }
		/**
		 * @param mixed        $funnelId
		 * @param array<mixed> $subscriberIds
		 * @return void
		 */
		public static function removeSubscribersFromFunnel( $funnelId, $subscriberIds ) {}
	}

	/**
	 * FluentCRM's automation runner.
	 */
	class FunnelProcessor {
		/**
		 * @param mixed        $funnel
		 * @param array<mixed> $subscriberData
		 * @param array<mixed> $funnelSubArgs
		 * @param mixed        $subscriber
		 * @return mixed
		 */
		public function startFunnelSequence( $funnel, $subscriberData, $funnelSubArgs = array(), $subscriber = false ) { return null; }
	}
}

namespace FluentCart\App\Models {

	/**
	 * FluentCart's coupon model.
	 *
	 * @property int|null $id
	 */
	class Coupon {
		/**
		 * @param array<string, mixed> $attributes
		 * @return static
		 */
		public function fill( array $attributes ) { return $this; }
		/** @return bool */
		public function save() { return true; }
		/**
		 * @param string $column
		 * @param mixed  $value
		 * @return CouponQuery
		 */
		public static function where( $column, $value ) { return new CouponQuery(); }
	}

	/**
	 * A query of FluentCart's coupons.
	 */
	class CouponQuery {
		/** @return Coupon|null */
		public function first() { return null; }
	}
}

namespace {
	/**
	 * FluentCRM's API.
	 *
	 * @param string $key Part of the API.
	 * @return mixed
	 */
	function FluentCrmApi( $key ) { return null; }
}
