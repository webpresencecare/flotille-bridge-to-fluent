/**
 * Points screen: network totals, the whole points history (DataViews, read from the server page by page) and the
 * Adjust points form (a member, points, a reason). Everything goes through the plugin's REST routes.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Card,
	CardBody,
	Modal,
	Notice,
	TextControl,
} from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews/wp';
import { createRoot, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import { MemberPicker } from '../shared/member-picker';
import '../shared/screen.scss';

const BASE = '/flotille-bridge-to-fluent/v1';
const CONFIG = window.flotilleBridgeToFluent || {};
const NUMBER = new Intl.NumberFormat();

function signed( points ) {
	return ( points > 0 ? '+' : '' ) + NUMBER.format( points );
}

function Totals( { totals } ) {
	if ( ! totals ) {
		return null;
	}
	const items = [
		[ __( 'Points earned', 'flotille-bridge-to-fluent' ), totals.earned ],
		[ __( 'Points spent', 'flotille-bridge-to-fluent' ), totals.spent ],
		[ __( 'Points held', 'flotille-bridge-to-fluent' ), totals.held ],
		[
			__( 'Members with points', 'flotille-bridge-to-fluent' ),
			totals.members,
		],
		[
			__( 'Rewards redeemed', 'flotille-bridge-to-fluent' ),
			totals.redeemed,
		],
	];
	return (
		<dl className="flotille-bridge-to-fluent-totals">
			{ items.map( ( [ label, value ] ) => (
				<div key={ label }>
					<dt>{ label }</dt>
					<dd>{ NUMBER.format( value ) }</dd>
				</div>
			) ) }
		</dl>
	);
}

function Adjust( { onClose, onSaved, member } ) {
	const [ user, setUser ] = useState( member || 0 );
	const [ points, setPoints ] = useState( '' );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const number = parseInt( points, 10 );
	const valid =
		user > 0 &&
		Number.isInteger( number ) &&
		0 !== number &&
		Math.abs( number ) <= 100000 &&
		'' !== reason.trim();

	const save = async () => {
		setBusy( true );
		setError( '' );
		try {
			const result = await apiFetch( {
				path: `${ BASE }/points/adjust`,
				method: 'POST',
				data: { user, points: number, reason },
			} );
			onSaved(
				sprintf(
					/* translators: %s: the member's new balance. */
					__(
						'Points saved. New balance: %s.',
						'flotille-bridge-to-fluent'
					),
					NUMBER.format( result.balance )
				)
			);
		} catch ( failure ) {
			setError( failure.message );
			speak( failure.message, 'assertive' );
			setBusy( false );
		}
	};

	return (
		<Modal
			title={ __( 'Adjust points', 'flotille-bridge-to-fluent' ) }
			onRequestClose={ onClose }
		>
			<div className="flotille-bridge-to-fluent-form">
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<MemberPicker
					label={ __( 'Member', 'flotille-bridge-to-fluent' ) }
					value={ user }
					onChange={ setUser }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					label={ __(
						'Points to add (a minus sign removes them)',
						'flotille-bridge-to-fluent'
					) }
					value={ points }
					onChange={ setPoints }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Reason (kept in the history, and shown to the member)',
						'flotille-bridge-to-fluent'
					) }
					value={ reason }
					maxLength={ 255 }
					onChange={ setReason }
				/>
				<Button
					__next40pxDefaultSize
					variant="primary"
					isBusy={ busy }
					disabled={ ! valid || busy }
					accessibleWhenDisabled
					onClick={ save }
				>
					{ __( 'Save', 'flotille-bridge-to-fluent' ) }
				</Button>
			</div>
		</Modal>
	);
}

function App() {
	const [ view, setView ] = useState( {
		type: 'table',
		page: 1,
		perPage: 20,
		search: '',
		filters: [],
		fields: [ 'member', 'points', 'what', 'site', 'actor' ],
		titleField: 'date',
	} );
	const [ member, setMember ] = useState( CONFIG.user || 0 );
	const [ rows, setRows ] = useState( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ totals, setTotals ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ notice, setNotice ] = useState( null );
	const [ adjusting, setAdjusting ] = useState( false );
	const [ events, setEvents ] = useState( [] );
	const [ refresh, setRefresh ] = useState( 0 );

	useEffect( () => {
		apiFetch( { path: `${ BASE }/settings` } )
			.then( ( payload ) =>
				setEvents(
					Object.entries( payload.events )
						.map( ( [ value, event ] ) => ( {
							value,
							label: event.label,
						} ) )
						.concat( [
							{
								value: 'manual',
								label: __(
									'Changed by hand',
									'flotille-bridge-to-fluent'
								),
							},
							{
								value: 'automation',
								label: __(
									'FluentCRM automation',
									'flotille-bridge-to-fluent'
								),
							},
							{
								value: 'redeem',
								label: __(
									'Reward',
									'flotille-bridge-to-fluent'
								),
							},
						] )
				)
			)
			.catch( () => {} );
	}, [] );

	useEffect( () => {
		apiFetch( { path: `${ BASE }/points/summary` } )
			.then( setTotals )
			.catch( () => {} );
	}, [ refresh ] );

	useEffect( () => {
		const eventFilter = view.filters.find(
			( filter ) => 'event' === filter.field
		);
		setLoading( true );
		apiFetch( {
			path: addQueryArgs( `${ BASE }/points/entries`, {
				page: view.page,
				per_page: view.perPage,
				search: view.search || undefined,
				event: eventFilter?.value || undefined,
				user: member || undefined,
			} ),
			parse: false,
		} )
			.then( async ( response ) => {
				setTotal( Number( response.headers.get( 'X-WP-Total' ) ) || 0 );
				setRows( await response.json() );
			} )
			.catch( () =>
				setNotice( {
					status: 'error',
					message: __(
						'The history could not be loaded.',
						'flotille-bridge-to-fluent'
					),
				} )
			)
			.finally( () => setLoading( false ) );
	}, [ view, member, refresh ] );

	const fields = useMemo(
		() => [
			{
				id: 'date',
				label: __( 'Date', 'flotille-bridge-to-fluent' ),
				getValue: ( { item } ) => item.date,
				enableHiding: false,
				enableSorting: false,
			},
			{
				id: 'member',
				label: __( 'Member', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				render: ( { item } ) => (
					<Button
						variant="link"
						onClick={ () => {
							setMember( item.user_id );
							setView( ( current ) => ( {
								...current,
								page: 1,
							} ) );
						} }
					>
						{ item.member }
					</Button>
				),
			},
			{
				id: 'points',
				label: __( 'Points', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				render: ( { item } ) => signed( item.points ),
			},
			{
				id: 'event',
				label: __( 'Event', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				elements: events,
				filterBy: { operators: [ 'is' ] },
				getValue: ( { item } ) => item.event,
				render: ( { item } ) => item.event_label,
			},
			{
				id: 'what',
				label: __( 'Note', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				render: ( { item } ) =>
					[ item.note, item.detail ].filter( Boolean ).join( ' · ' ),
			},
			{
				id: 'site',
				label: __( 'Site', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				getValue: ( { item } ) => item.site,
			},
			{
				id: 'actor',
				label: __( 'Changed by', 'flotille-bridge-to-fluent' ),
				enableSorting: false,
				getValue: ( { item } ) => item.actor,
			},
		],
		[ events ]
	);

	const chosen = member
		? rows.find( ( row ) => row.user_id === member )
		: null;

	return (
		<div className="flotille-bridge-to-fluent-screen">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<Totals totals={ totals } />
			<div className="flotille-bridge-to-fluent-actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ () => setAdjusting( true ) }
				>
					{ __( 'Adjust points', 'flotille-bridge-to-fluent' ) }
				</Button>
				{ member > 0 && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () => setMember( 0 ) }
					>
						{ chosen
							? sprintf(
									/* translators: %s: a member's name. */
									__(
										'Showing %s only: show everyone',
										'flotille-bridge-to-fluent'
									),
									chosen.member
								)
							: __(
									'Showing one member: show everyone',
									'flotille-bridge-to-fluent'
								) }
					</Button>
				) }
			</div>
			<Card>
				<CardBody>
					<DataViews
						data={ rows }
						fields={ fields }
						view={ view }
						onChangeView={ setView }
						isLoading={ loading }
						getItemId={ ( item ) => String( item.id ) }
						paginationInfo={ {
							totalItems: total,
							totalPages: Math.max(
								1,
								Math.ceil( total / view.perPage )
							),
						} }
						defaultLayouts={ { table: {} } }
					/>
				</CardBody>
			</Card>
			{ adjusting && (
				<Adjust
					member={ member }
					onClose={ () => setAdjusting( false ) }
					onSaved={ ( message ) => {
						setAdjusting( false );
						setNotice( { status: 'success', message } );
						speak( message );
						setRefresh( ( count ) => count + 1 );
					} }
				/>
			) }
		</div>
	);
}

const root = document.getElementById( 'flotille-bridge-to-fluent-admin' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
