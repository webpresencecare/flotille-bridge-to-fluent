/**
 * Settings screen: one form for the whole plugin, saved at once through the plugin's REST route.
 *
 * Sections: parts (what runs), points events (switch, points, daily limit), rewards, points options (shop site,
 * zero-commission referrals, forms, coupon email), FluentCommunity dates, community activity, contacts (CRM site,
 * status there, consent, lists, deletions, "Copy existing contacts"), and deleting data on uninstall.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import '../shared/screen.scss';

const PATH = '/flotille-bridge-to-fluent/v1/settings';
const CONFIG = window.flotilleBridgeToFluent || {};

function Section( { title, children } ) {
	return (
		<Card>
			<CardHeader>
				<h2>{ title }</h2>
			</CardHeader>
			<CardBody>
				<div className="flotille-bridge-to-fluent-form">
					{ children }
				</div>
			</CardBody>
		</Card>
	);
}

function siteOptions( sites, empty ) {
	return [ { value: '0', label: empty } ].concat(
		sites.map( ( site ) => ( {
			value: String( site.id ),
			label: site.name,
		} ) )
	);
}

function slugText( value ) {
	return Array.isArray( value ) ? value.join( ', ' ) : value;
}

function Events( { events, values, onChange } ) {
	return (
		<table className="flotille-bridge-to-fluent-events">
			<thead>
				<tr>
					<th>{ __( 'Event', 'flotille-bridge-to-fluent' ) }</th>
					<th>{ __( 'Points', 'flotille-bridge-to-fluent' ) }</th>
					<th>
						{ __(
							'Most per day (0: no limit)',
							'flotille-bridge-to-fluent'
						) }
					</th>
				</tr>
			</thead>
			<tbody>
				{ Object.entries( events ).map( ( [ id, event ] ) => {
					const value = values[ id ];
					const change = ( key, next ) =>
						onChange( {
							...values,
							[ id ]: { ...value, [ key ]: next },
						} );
					return (
						<tr key={ id }>
							<td>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ `${ event.label } (${ event.source })` }
									help={ event.help }
									checked={ value.on }
									onChange={ ( on ) => change( 'on', on ) }
								/>
							</td>
							<td>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min={ 0 }
									label={ __(
										'Points',
										'flotille-bridge-to-fluent'
									) }
									hideLabelFromVision
									value={ String( value.points ) }
									onChange={ ( next ) =>
										change( 'points', Number( next ) || 0 )
									}
								/>
							</td>
							<td>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min={ 0 }
									label={ __(
										'Most per day',
										'flotille-bridge-to-fluent'
									) }
									hideLabelFromVision
									value={ String( value.daily ) }
									onChange={ ( next ) =>
										change( 'daily', Number( next ) || 0 )
									}
								/>
							</td>
						</tr>
					);
				} ) }
			</tbody>
		</table>
	);
}

function Rewards( { rewards, onChange } ) {
	const change = ( index, key, next ) =>
		onChange(
			rewards.map( ( reward, at ) =>
				at === index ? { ...reward, [ key ]: next } : reward
			)
		);
	return (
		<>
			{ rewards.length === 0 && (
				<p>
					{ __(
						'No rewards yet: members can collect points but not spend them.',
						'flotille-bridge-to-fluent'
					) }
				</p>
			) }
			{ rewards.map( ( reward, index ) => (
				<div
					className="flotille-bridge-to-fluent-reward"
					key={ reward.id }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'flotille-bridge-to-fluent' ) }
						help={ __(
							'Empty: the discount, for example “20% off”.',
							'flotille-bridge-to-fluent'
						) }
						value={ reward.label }
						maxLength={ 100 }
						onChange={ ( next ) => change( index, 'label', next ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 1 }
						label={ __(
							'Cost in points',
							'flotille-bridge-to-fluent'
						) }
						value={ String( reward.cost ) }
						onChange={ ( next ) =>
							change( index, 'cost', Number( next ) || 0 )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Discount', 'flotille-bridge-to-fluent' ) }
						value={ reward.type }
						options={ [
							{
								value: 'percentage',
								label: __(
									'Percentage',
									'flotille-bridge-to-fluent'
								),
							},
							{
								value: 'fixed',
								label: __(
									'Fixed amount',
									'flotille-bridge-to-fluent'
								),
							},
						] }
						onChange={ ( next ) => change( index, 'type', next ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 0 }
						step="0.01"
						label={
							'percentage' === reward.type
								? __(
										'Percent off',
										'flotille-bridge-to-fluent'
									)
								: __(
										'Amount off (shop currency)',
										'flotille-bridge-to-fluent'
									)
						}
						value={ String( reward.amount ) }
						onChange={ ( next ) =>
							change( index, 'amount', Number( next ) || 0 )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 0 }
						label={ __(
							'Valid for (days, 0: no end)',
							'flotille-bridge-to-fluent'
						) }
						value={ String( reward.days ) }
						onChange={ ( next ) =>
							change( index, 'days', Number( next ) || 0 )
						}
					/>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ () =>
							onChange(
								rewards.filter( ( _, at ) => at !== index )
							)
						}
					>
						{ __( 'Remove', 'flotille-bridge-to-fluent' ) }
					</Button>
				</div>
			) ) }
			<Button
				__next40pxDefaultSize
				variant="secondary"
				disabled={ rewards.length >= 20 }
				accessibleWhenDisabled
				onClick={ () =>
					onChange( [
						...rewards,
						{
							id: Math.random().toString( 36 ).slice( 2, 10 ),
							label: '',
							cost: 500,
							type: 'percentage',
							amount: 10,
							days: 30,
						},
					] )
				}
			>
				{ __( 'Add a reward', 'flotille-bridge-to-fluent' ) }
			</Button>
		</>
	);
}

function CopyContacts( { sites, crmSite, saved } ) {
	const [ site, setSite ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( '' );
	const copy = async () => {
		setBusy( true );
		setResult( '' );
		let page = 1;
		let copied = 0;
		try {
			for (;;) {
				const answer = await apiFetch( {
					path: '/flotille-bridge-to-fluent/v1/contacts/copy',
					method: 'POST',
					data: { site: Number( site ), page },
				} );
				copied += answer.copied;
				setResult(
					sprintf(
						/* translators: 1: contacts copied so far, 2: all contacts of the site. */
						__(
							'%1$d of %2$d copied…',
							'flotille-bridge-to-fluent'
						),
						copied,
						answer.total
					)
				);
				if ( answer.done ) {
					const message = sprintf(
						/* translators: 1: contacts copied, 2: all contacts of the site. */
						__(
							'Done: %1$d of %2$d contacts copied.',
							'flotille-bridge-to-fluent'
						),
						copied,
						answer.total
					);
					setResult( message );
					speak( message );
					break;
				}
				page++;
			}
		} catch ( failure ) {
			setResult( failure.message );
			speak( failure.message, 'assertive' );
		}
		setBusy( false );
	};
	const others = sites.filter( ( one ) => one.id !== crmSite );
	return (
		<>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __(
					'Copy the existing contacts of a site',
					'flotille-bridge-to-fluent'
				) }
				help={
					saved
						? __(
								'New and changed contacts are copied on their own; this copies those already there.',
								'flotille-bridge-to-fluent'
							)
						: __(
								'Save the settings with Contacts switched on first.',
								'flotille-bridge-to-fluent'
							)
				}
				value={ site }
				options={ siteOptions(
					others,
					__( 'Choose a site', 'flotille-bridge-to-fluent' )
				).map( ( option ) =>
					'0' === option.value ? { ...option, value: '' } : option
				) }
				onChange={ setSite }
			/>
			<div className="flotille-bridge-to-fluent-actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					isBusy={ busy }
					disabled={ ! saved || '' === site || busy }
					accessibleWhenDisabled
					onClick={ copy }
				>
					{ __(
						'Copy existing contacts',
						'flotille-bridge-to-fluent'
					) }
				</Button>
				{ result && <span role="status">{ result }</span> }
			</div>
		</>
	);
}

function App() {
	const [ payload, setPayload ] = useState( null );
	const [ data, setData ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const notify = ( status, message ) => {
		setNotice( { status, message } );
		speak( message, 'error' === status ? 'assertive' : 'polite' );
	};

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( ( answer ) => {
				setPayload( answer );
				setData( answer.settings );
			} )
			.catch( ( failure ) => notify( 'error', failure.message ) );
	}, [] );

	if ( ! data ) {
		return notice ? (
			<Notice status="error" isDismissible={ false }>
				{ notice.message }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const { events, sites, defaults, pages } = payload;
	const set = ( group, key, value ) =>
		setData( ( current ) => ( {
			...current,
			[ group ]: { ...current[ group ], [ key ]: value },
		} ) );
	const changed =
		JSON.stringify( data ) !== JSON.stringify( payload.settings );

	const save = async () => {
		setBusy( true );
		try {
			const answer = await apiFetch( {
				path: PATH,
				method: 'POST',
				data: { settings: data },
			} );
			setPayload( answer );
			setData( answer.settings );
			notify(
				'success',
				__( 'Settings saved.', 'flotille-bridge-to-fluent' )
			);
		} catch ( failure ) {
			notify( 'error', failure.message );
		}
		setBusy( false );
	};

	const multisite = CONFIG.multisite;
	const formIds = data.points.forms.join( ', ' );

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

			<Section title={ __( 'Parts', 'flotille-bridge-to-fluent' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Points', 'flotille-bridge-to-fluent' ) }
					help={ __(
						'Members earn points for the events below and spend them on rewards. Also adds a Points section, smart codes, automation steps and a condition to FluentCRM.',
						'flotille-bridge-to-fluent'
					) }
					checked={ data.parts.points }
					onChange={ ( on ) => set( 'parts', 'points', on ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Account page', 'flotille-bridge-to-fluent' ) }
					help={ __(
						'Adds tabs to FluentCart’s account page, so members find everything in one place, and a “My account” link to FluentCommunity’s menu.',
						'flotille-bridge-to-fluent'
					) }
					checked={ data.parts.account }
					onChange={ ( on ) => set( 'parts', 'account', on ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'FluentCommunity dates',
						'flotille-bridge-to-fluent'
					) }
					help={ __(
						'Real dates instead of “3 days ago” in FluentCommunity.',
						'flotille-bridge-to-fluent'
					) }
					checked={ data.parts.dates }
					onChange={ ( on ) => set( 'parts', 'dates', on ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Community activity',
						'flotille-bridge-to-fluent'
					) }
					help={ __(
						'A Community activity section on FluentCRM contacts, and the Community screen.',
						'flotille-bridge-to-fluent'
					) }
					checked={ data.parts.community }
					onChange={ ( on ) => set( 'parts', 'community', on ) }
				/>
				{ multisite && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Subsite contacts to the main CRM',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'Contacts added or changed in a subsite’s FluentCRM are added or updated in the CRM site’s FluentCRM, tagged with their site.',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.parts.contacts }
						onChange={ ( on ) => set( 'parts', 'contacts', on ) }
					/>
				) }
			</Section>

			{ data.parts.points && (
				<>
					<Section
						title={ __(
							'Points for each event',
							'flotille-bridge-to-fluent'
						) }
					>
						<Events
							events={ events }
							values={ data.points.events }
							onChange={ ( next ) =>
								set( 'points', 'events', next )
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Fluent Forms: form IDs that give points',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'Separated by commas. Empty: every form.',
								'flotille-bridge-to-fluent'
							) }
							value={ formIds }
							onChange={ ( next ) =>
								set(
									'points',
									'forms',
									next
										.split( /[\s,]+/ )
										.map( Number )
										.filter( ( id ) => id > 0 )
								)
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Count referrals with zero commission',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'For a points-only programme at 0%: FluentAffiliate skips referrals worth nothing unless this is on.',
								'flotille-bridge-to-fluent'
							) }
							checked={ data.points.zero_commission }
							onChange={ ( on ) =>
								set( 'points', 'zero_commission', on )
							}
						/>
					</Section>

					<Section
						title={ __( 'Rewards', 'flotille-bridge-to-fluent' ) }
					>
						<p>
							{ __(
								'Each reward is a single-use FluentCart coupon for the member’s email only.',
								'flotille-bridge-to-fluent'
							) }
						</p>
						<Rewards
							rewards={ data.points.rewards }
							onChange={ ( next ) =>
								set( 'points', 'rewards', next )
							}
						/>
						{ multisite && (
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Shop site',
									'flotille-bridge-to-fluent'
								) }
								help={ __(
									'The site where FluentCart runs: rewards are redeemed there, with the Points block.',
									'flotille-bridge-to-fluent'
								) }
								value={ String( data.points.shop_site ) }
								options={ siteOptions(
									sites,
									__(
										'The main site',
										'flotille-bridge-to-fluent'
									)
								) }
								onChange={ ( next ) =>
									set( 'points', 'shop_site', Number( next ) )
								}
							/>
						) }
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Points page',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'A page of the shop site with the Points block, for sites without FluentCart’s account page: FluentCommunity’s menu then gets a “My points” link to it. Changed the shop site? Save first, then choose its page.',
								'flotille-bridge-to-fluent'
							) }
							value={ String( data.points.page ) }
							options={ [
								{
									value: '0',
									label: __(
										'None',
										'flotille-bridge-to-fluent'
									),
								},
							].concat(
								pages.map( ( one ) => ( {
									value: String( one.id ),
									label: one.name,
								} ) )
							) }
							onChange={ ( next ) =>
								set( 'points', 'page', Number( next ) )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Email the coupon code',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'Off: send your own email with a FluentCRM automation (trigger “Points redeemed”, smart code {{bridge_points.last_coupon}}).',
								'flotille-bridge-to-fluent'
							) }
							checked={ data.points.email }
							onChange={ ( on ) => set( 'points', 'email', on ) }
						/>
						{ data.points.email && (
							<>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Subject',
										'flotille-bridge-to-fluent'
									) }
									placeholder={ defaults.email_subject }
									value={ data.points.email_subject }
									maxLength={ 200 }
									onChange={ ( next ) =>
										set( 'points', 'email_subject', next )
									}
								/>
								<TextareaControl
									__nextHasNoMarginBottom
									label={ __(
										'Text',
										'flotille-bridge-to-fluent'
									) }
									help={ __(
										'Empty: the text shown in grey, in each member’s language. Placeholders: {name}, {code}, {reward}, {expiry}.',
										'flotille-bridge-to-fluent'
									) }
									placeholder={ defaults.email_body }
									rows={ 8 }
									value={ data.points.email_body }
									onChange={ ( next ) =>
										set( 'points', 'email_body', next )
									}
								/>
							</>
						) }
					</Section>
				</>
			) }

			{ data.parts.account && (
				<Section
					title={ __( 'Account page', 'flotille-bridge-to-fluent' ) }
				>
					<p>
						{ __(
							'Tabs added to FluentCart’s account page (FluentCart, Settings, Pages), on the shop site. A tab shows only where its plugin runs.',
							'flotille-bridge-to-fluent'
						) }
					</p>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Points', 'flotille-bridge-to-fluent' ) }
						help={ __(
							'Balance, rewards to redeem and recent points (when Points is on).',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.account.tabs.includes( 'points' ) }
						onChange={ ( on ) =>
							set(
								'account',
								'tabs',
								on
									? [ ...data.account.tabs, 'points' ]
									: data.account.tabs.filter(
											( tab ) => tab !== 'points'
										)
							)
						}
					/>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Community', 'flotille-bridge-to-fluent' ) }
						help={ __(
							'Spaces and courses on this site and the sites that share their activity, with links to the community and the member’s profile.',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.account.tabs.includes( 'community' ) }
						onChange={ ( on ) =>
							set(
								'account',
								'tabs',
								on
									? [ ...data.account.tabs, 'community' ]
									: data.account.tabs.filter(
											( tab ) => tab !== 'community'
										)
							)
						}
					/>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Email preferences',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'FluentCRM’s own form: name, mailing lists, unsubscribe.',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.account.tabs.includes( 'email' ) }
						onChange={ ( on ) =>
							set(
								'account',
								'tabs',
								on
									? [ ...data.account.tabs, 'email' ]
									: data.account.tabs.filter(
											( tab ) => tab !== 'email'
										)
							)
						}
					/>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Affiliate', 'flotille-bridge-to-fluent' ) }
						help={ __(
							'FluentAffiliate’s portal: referral link and referrals, or the form to join.',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.account.tabs.includes( 'affiliate' ) }
						onChange={ ( on ) =>
							set(
								'account',
								'tabs',
								on
									? [ ...data.account.tabs, 'affiliate' ]
									: data.account.tabs.filter(
											( tab ) => tab !== 'affiliate'
										)
							)
						}
					/>
				</Section>
			) }

			{ data.parts.dates && (
				<Section
					title={ __(
						'FluentCommunity dates',
						'flotille-bridge-to-fluent'
					) }
				>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Dates', 'flotille-bridge-to-fluent' ) }
						value={ data.dates.mode }
						options={ [
							{
								value: 'smart',
								label: __(
									'“3 hours ago” while recent, then the date',
									'flotille-bridge-to-fluent'
								),
							},
							{
								value: 'absolute',
								label: __(
									'Always the date',
									'flotille-bridge-to-fluent'
								),
							},
						] }
						onChange={ ( next ) => set( 'dates', 'mode', next ) }
					/>
					{ 'smart' === data.dates.mode && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="number"
							min={ 1 }
							label={ __(
								'Show the date after (hours)',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'168: one week. 720: 30 days.',
								'flotille-bridge-to-fluent'
							) }
							value={ String( data.dates.hours ) }
							onChange={ ( next ) =>
								set( 'dates', 'hours', Number( next ) || 1 )
							}
						/>
					) }
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Date format',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'Empty: FluentCommunity’s own format. Otherwise a dayjs format, for example D MMM YYYY, HH:mm.',
							'flotille-bridge-to-fluent'
						) }
						value={ data.dates.format }
						maxLength={ 60 }
						onChange={ ( next ) => set( 'dates', 'format', next ) }
					/>
				</Section>
			) }

			{ data.parts.community && (
				<Section
					title={ __(
						'Community activity',
						'flotille-bridge-to-fluent'
					) }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 1 }
						max={ 50 }
						label={ __(
							'Posts and comments listed on a contact, per site',
							'flotille-bridge-to-fluent'
						) }
						value={ String( data.community.limit ) }
						onChange={ ( next ) =>
							set( 'community', 'limit', Number( next ) || 1 )
						}
					/>
					{ multisite && (
						<fieldset>
							<legend>
								{ __(
									'Sites that share their community activity',
									'flotille-bridge-to-fluent'
								) }
							</legend>
							<p className="description">
								{ __(
									'Their members’ posts and comments show on contacts of the other sites, and their figures on the Community screen. A site always shows its own activity on its own contacts.',
									'flotille-bridge-to-fluent'
								) }
							</p>
							{ sites.map( ( site ) => (
								<CheckboxControl
									__nextHasNoMarginBottom
									key={ site.id }
									label={ site.name }
									checked={ data.community.sites.includes(
										site.id
									) }
									onChange={ ( on ) =>
										set(
											'community',
											'sites',
											on
												? [
														...data.community.sites,
														site.id,
													]
												: data.community.sites.filter(
														( id ) => id !== site.id
													)
										)
									}
								/>
							) ) }
						</fieldset>
					) }
				</Section>
			) }

			{ multisite && data.parts.contacts && (
				<Section
					title={ __( 'Contacts', 'flotille-bridge-to-fluent' ) }
				>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'CRM site', 'flotille-bridge-to-fluent' ) }
						help={ __(
							'The site whose FluentCRM receives every other site’s contacts.',
							'flotille-bridge-to-fluent'
						) }
						value={ String( data.contacts.crm_site ) }
						options={ siteOptions(
							sites,
							__( 'The main site', 'flotille-bridge-to-fluent' )
						) }
						onChange={ ( next ) =>
							set( 'contacts', 'crm_site', Number( next ) )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Status on the CRM site',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'Overview only: copied contacts are transactional on the CRM site, so they never receive its marketing emails, unless they have a consent tag or list on their site. Unsubscribes, bounces and complaints are always copied.',
							'flotille-bridge-to-fluent'
						) }
						value={ data.contacts.status }
						options={ [
							{
								value: 'same',
								label: __(
									'Same as on their site',
									'flotille-bridge-to-fluent'
								),
							},
							{
								value: 'overview',
								label: __(
									'Overview only, unless they consent',
									'flotille-bridge-to-fluent'
								),
							},
						] }
						onChange={ ( next ) =>
							set( 'contacts', 'status', next )
						}
					/>
					{ 'overview' === data.contacts.status && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Consent tags or lists (slugs)',
								'flotille-bridge-to-fluent'
							) }
							help={ __(
								'Separated by commas, for example global-news. A contact with one of these tags or lists on their site keeps their status on the CRM site.',
								'flotille-bridge-to-fluent'
							) }
							value={ slugText( data.contacts.consent ) }
							onChange={ ( next ) =>
								set( 'contacts', 'consent', next )
							}
						/>
					) }
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Lists on the CRM site (slugs)',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'Separated by commas. Every copied contact joins these lists; a missing list is made.',
							'flotille-bridge-to-fluent'
						) }
						value={ slugText( data.contacts.lists ) }
						onChange={ ( next ) =>
							set( 'contacts', 'lists', next )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Deletions reach the other sites',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'A contact deleted on the CRM site is deleted on every other site. A contact deleted on another site is deleted on the CRM site only when the contact there has that site’s tag (“Site: …”) and no other site’s tag: with another site’s tag on it, only that site’s tag is removed, and without that site’s tag nothing changes. Before switching this on, give the CRM site’s own tag to every contact there that you want to keep. Erase Personal Data then deletes the person on every site. Unsubscribes, bounces and complaints on the CRM site always reach every site.',
							'flotille-bridge-to-fluent'
						) }
						checked={ data.contacts.deletions }
						onChange={ ( on ) =>
							set( 'contacts', 'deletions', on )
						}
					/>
					<CopyContacts
						sites={ sites }
						crmSite={ data.contacts.crm_site || CONFIG.mainSite }
						saved={ payload.settings.parts.contacts && ! changed }
					/>
				</Section>
			) }

			<Section title={ __( 'Uninstall', 'flotille-bridge-to-fluent' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Delete data on uninstall',
						'flotille-bridge-to-fluent'
					) }
					help={ __(
						'When the plugin is deleted, also delete the points history and these settings. Off: they stay in the database.',
						'flotille-bridge-to-fluent'
					) }
					checked={ data.delete_data }
					onChange={ ( on ) =>
						setData( ( current ) => ( {
							...current,
							delete_data: on,
						} ) )
					}
				/>
			</Section>

			<div className="flotille-bridge-to-fluent-save">
				<Button
					__next40pxDefaultSize
					variant="primary"
					isBusy={ busy }
					disabled={ ! changed || busy }
					accessibleWhenDisabled
					onClick={ save }
				>
					{ __( 'Save changes', 'flotille-bridge-to-fluent' ) }
				</Button>
			</div>
		</div>
	);
}

const root = document.getElementById( 'flotille-bridge-to-fluent-admin' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
