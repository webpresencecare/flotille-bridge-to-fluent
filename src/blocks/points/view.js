/**
 * Points block in the member's browser (Interactivity API). The server renders everything, translated; this store
 * only redeems: a first click asks to confirm, the second spends the points through the plugin's REST route (the
 * member is the logged-in user, never a parameter), then shows the coupon code and the new balance.
 *
 * State (from the server, wp_interactivity_state): balance, url (the route), nonce, texts.
 * Context of each reward: id, cost, confirming, busy.
 */
import { getContext, store } from '@wordpress/interactivity';

const { state } = store( 'flotille-bridge-to-fluent/points', {
	state: {
		get canAfford() {
			const context = getContext();
			return state.balance >= context.cost && ! state.busy;
		},
		get cannotAfford() {
			return ! state.canAfford;
		},
		get notConfirming() {
			return ! getContext().confirming;
		},
		get balanceText() {
			return state.balanceTemplate.replace(
				'%s',
				new Intl.NumberFormat( state.locale ).format( state.balance )
			);
		},
		get hasMessage() {
			return '' !== state.message;
		},
	},
	actions: {
		ask() {
			getContext().confirming = true;
		},
		cancel() {
			getContext().confirming = false;
		},
		*redeem() {
			const context = getContext();
			state.busy = true;
			state.message = '';
			state.code = '';
			try {
				const response = yield window.fetch( state.url, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.nonce,
					},
					body: JSON.stringify( { reward: context.id } ),
				} );
				const data = yield response.json();
				if ( ! response.ok ) {
					state.message =
						data && data.message ? data.message : state.failed;
				} else {
					state.balance = data.balance;
					state.code = data.code;
					state.message = data.emailed
						? state.doneEmailed
						: state.done;
				}
			} catch {
				state.message = state.failed;
			}
			context.confirming = false;
			state.busy = false;
		},
	},
} );
