/**
 * Community screen: for each site that shares its community activity, its members, posts and comments of the last
 * 30 days, and its spaces and courses with their members; then one member's spaces and courses on every sharing site.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	Spinner,
} from '@wordpress/components';
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import { MemberPicker } from '../shared/member-picker';
import '../shared/screen.scss';

const BASE = '/flotille-bridge-to-fluent/v1';
const CONFIG = window.flotilleBridgeToFluent || {};
const NUMBER = new Intl.NumberFormat();

function Site( { site } ) {
	return (
		<Card>
			<CardHeader>
				<h2>{ site.name }</h2>
			</CardHeader>
			<CardBody>
				<dl className="flotille-bridge-to-fluent-totals">
					<div>
						<dt>
							{ __( 'Members', 'flotille-bridge-to-fluent' ) }
						</dt>
						<dd>{ NUMBER.format( site.members ) }</dd>
					</div>
					<div>
						<dt>
							{ __(
								'Posts, 30 days',
								'flotille-bridge-to-fluent'
							) }
						</dt>
						<dd>{ NUMBER.format( site.posts ) }</dd>
					</div>
					<div>
						<dt>
							{ __(
								'Comments, 30 days',
								'flotille-bridge-to-fluent'
							) }
						</dt>
						<dd>{ NUMBER.format( site.comments ) }</dd>
					</div>
				</dl>
				{ site.spaces.length > 0 && (
					<table className="widefat striped">
						<thead>
							<tr>
								<th>
									{ __(
										'Space or course',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Kind',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Privacy',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Members',
										'flotille-bridge-to-fluent'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ site.spaces.map( ( space ) => (
								<tr key={ space.id }>
									<td>{ space.title }</td>
									<td>
										{ 'course' === space.type
											? __(
													'Course',
													'flotille-bridge-to-fluent'
												)
											: __(
													'Space',
													'flotille-bridge-to-fluent'
												) }
									</td>
									<td>{ space.privacy }</td>
									<td>{ NUMBER.format( space.members ) }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
			</CardBody>
		</Card>
	);
}

function Member() {
	const [ user, setUser ] = useState( 0 );
	const [ rows, setRows ] = useState( null );
	useEffect( () => {
		if ( ! user ) {
			setRows( null );
			return;
		}
		apiFetch( {
			path: addQueryArgs( `${ BASE }/community/member`, { user } ),
		} )
			.then( ( found ) => {
				setRows( found );
				speak(
					sprintf(
						/* translators: %d: number of spaces and courses. */
						__(
							'%d spaces and courses found.',
							'flotille-bridge-to-fluent'
						),
						found.length
					)
				);
			} )
			.catch( () => setRows( [] ) );
	}, [ user ] );
	return (
		<Card>
			<CardHeader>
				<h2>
					{ __(
						'A member’s spaces and courses',
						'flotille-bridge-to-fluent'
					) }
				</h2>
			</CardHeader>
			<CardBody>
				<div className="flotille-bridge-to-fluent-form">
					<MemberPicker
						label={ __( 'Member', 'flotille-bridge-to-fluent' ) }
						value={ user }
						onChange={ setUser }
					/>
				</div>
				{ rows && 0 === rows.length && (
					<p>
						{ __(
							'None on the sharing sites.',
							'flotille-bridge-to-fluent'
						) }
					</p>
				) }
				{ rows && rows.length > 0 && (
					<table className="widefat striped">
						<thead>
							<tr>
								<th>
									{ __(
										'Site',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Space or course',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Role',
										'flotille-bridge-to-fluent'
									) }
								</th>
								<th>
									{ __(
										'Since',
										'flotille-bridge-to-fluent'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( row, index ) => (
								<tr key={ index }>
									<td>{ row.site }</td>
									<td>{ row.title }</td>
									<td>{ row.role }</td>
									<td>{ row.since }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
			</CardBody>
		</Card>
	);
}

function App() {
	const [ summary, setSummary ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const load = ( refresh = false ) => {
		setBusy( true );
		apiFetch( {
			path: addQueryArgs( `${ BASE }/community/summary`, {
				refresh: refresh || undefined,
			} ),
		} )
			.then( setSummary )
			.catch( ( failure ) => setError( failure.message ) )
			.finally( () => setBusy( false ) );
	};
	useEffect( () => load(), [] );

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! summary ) {
		return <Spinner />;
	}
	return (
		<div className="flotille-bridge-to-fluent-screen">
			<div className="flotille-bridge-to-fluent-actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					isBusy={ busy }
					disabled={ busy }
					accessibleWhenDisabled
					onClick={ () => load( true ) }
				>
					{ __( 'Refresh', 'flotille-bridge-to-fluent' ) }
				</Button>
				<span>
					{ sprintf(
						/* translators: %s: date and time. */
						__( 'Figures of %s.', 'flotille-bridge-to-fluent' ),
						summary.built
					) }
				</span>
			</div>
			{ 0 === summary.sites.length && (
				<Notice status="info" isDismissible={ false }>
					{ CONFIG.multisite
						? __(
								'No site shares its community activity yet: choose them in Settings, Community activity.',
								'flotille-bridge-to-fluent'
							)
						: __(
								'FluentCommunity does not run on this site.',
								'flotille-bridge-to-fluent'
							) }
				</Notice>
			) }
			{ summary.sites.map( ( site ) => (
				<Site key={ site.id } site={ site } />
			) ) }
			<Member />
		</div>
	);
}

const root = document.getElementById( 'flotille-bridge-to-fluent-admin' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
