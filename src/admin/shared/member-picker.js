/**
 * A member chooser: searches the network's accounts through the plugin's REST route (name, login or email).
 */
import apiFetch from '@wordpress/api-fetch';
import { ComboboxControl } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const BASE = '/flotille-bridge-to-fluent/v1';

const toOptions = ( members ) =>
	members.map( ( member ) => ( {
		value: String( member.id ),
		label: member.label,
	} ) );

/**
 * Searches the network's members (name, login or email).
 *
 * @param {Object}               props
 * @param {number}               props.value    Chosen member ID.
 * @param {(id: number) => void} props.onChange Called with a member ID.
 * @param {string}               props.label    Label.
 */
export function MemberPicker( { value, onChange, label } ) {
	const [ options, setOptions ] = useState( [] );
	// A member chosen beforehand (from a link) is shown by name.
	useEffect( () => {
		if ( value > 0 ) {
			apiFetch( {
				path: addQueryArgs( `${ BASE }/members`, { include: value } ),
			} )
				.then( ( members ) => setOptions( toOptions( members ) ) )
				.catch( () => {} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- only the first value.
	}, [] );
	const search = useCallback( ( text ) => {
		if ( text.length < 2 ) {
			return;
		}
		apiFetch( {
			path: addQueryArgs( `${ BASE }/members`, { search: text } ),
		} )
			.then( ( members ) => setOptions( toOptions( members ) ) )
			.catch( () => setOptions( [] ) );
	}, [] );
	return (
		<ComboboxControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={
				/* translators: Help text under the field that picks a member. */
				__(
					'Type two letters or more of a name or email.',
					'flotille-bridge-to-fluent'
				)
			}
			value={ value ? String( value ) : null }
			options={ options }
			onFilterValueChange={ search }
			onChange={ ( id ) => onChange( id ? Number( id ) : 0 ) }
		/>
	);
}
