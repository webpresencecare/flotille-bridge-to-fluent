/**
 * FluentCommunity dates: shows real dates instead of "3 days ago" in FluentCommunity's portal, always (absolute
 * mode) or once a post or comment is older than a number of hours (smart mode).
 *
 * FluentCommunity formats its relative dates with dayjs's `from()` and `fromNow()`; this script wraps both once
 * dayjs is there. A classic script on purpose: FluentCommunity's portal is its own application, not made of blocks,
 * so the Interactivity API has nothing to attach to. The settings come from
 * `window.flotilleBridgeToFluentDates` (mode, hours, format).
 */
( function () {
	const config = window.flotilleBridgeToFluentDates || {};
	const hours = Number( config.hours ) > 0 ? Number( config.hours ) : 168;

	function format() {
		if ( config.format ) {
			return config.format;
		}
		const portal = window.fluentComAdmin || {};
		return portal.date_time_formatter || 'YYYY-MM-DD HH:mm';
	}

	function recent( date, other ) {
		return (
			'smart' === config.mode &&
			Math.abs( other.diff( date, 'hour' ) ) < hours
		);
	}

	function patch() {
		const dayjs = window.dayjs;
		if (
			! dayjs ||
			! dayjs.prototype ||
			'function' !== typeof dayjs.prototype.from ||
			dayjs.prototype.flotilleBridgeToFluent
		) {
			return Boolean(
				dayjs &&
				dayjs.prototype &&
				dayjs.prototype.flotilleBridgeToFluent
			);
		}
		const proto = dayjs.prototype;
		const from = proto.from;
		const fromNow = proto.fromNow;

		proto.from = function ( compared, withoutSuffix ) {
			try {
				const other =
					dayjs.isDayjs && dayjs.isDayjs( compared )
						? compared
						: dayjs( compared );
				return recent( this, other )
					? from.call( this, compared, withoutSuffix )
					: this.format( format() );
			} catch {
				return from.call( this, compared, withoutSuffix );
			}
		};
		proto.fromNow = function ( withoutSuffix ) {
			try {
				return recent( this, dayjs() )
					? fromNow.call( this, withoutSuffix )
					: this.format( format() );
			} catch {
				return fromNow.call( this, withoutSuffix );
			}
		};
		proto.flotilleBridgeToFluent = true;
		return true;
	}

	if ( ! patch() ) {
		// FluentCommunity loads dayjs after this script: try for 20 seconds.
		let tries = 0;
		const timer = window.setInterval( () => {
			tries++;
			if ( patch() || tries > 200 ) {
				window.clearInterval( timer );
			}
		}, 100 );
	}
} )();
