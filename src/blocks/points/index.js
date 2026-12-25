/**
 * Points block in the editor: its settings, and a preview with sample figures (the real balance belongs to whoever
 * views the page).
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RangeControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { starFilled } from '@wordpress/icons';

import metadata from './block.json';
import './style.scss';

function Edit( { attributes, setAttributes } ) {
	const { showRewards, showHistory, historyCount } = attributes;
	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'flotille-bridge-to-fluent' ) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show rewards',
							'flotille-bridge-to-fluent'
						) }
						help={ __(
							'Only on the shop site, where rewards can be redeemed.',
							'flotille-bridge-to-fluent'
						) }
						checked={ showRewards }
						onChange={ ( value ) =>
							setAttributes( { showRewards: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show history',
							'flotille-bridge-to-fluent'
						) }
						checked={ showHistory }
						onChange={ ( value ) =>
							setAttributes( { showHistory: value } )
						}
					/>
					{ showHistory && (
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'History entries',
								'flotille-bridge-to-fluent'
							) }
							min={ 1 }
							max={ 50 }
							value={ historyCount }
							onChange={ ( value ) =>
								setAttributes( { historyCount: value } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<p className="flotille-bridge-to-fluent-points-balance">
					{ __(
						'Your points: 350 (preview)',
						'flotille-bridge-to-fluent'
					) }
				</p>
				<p>
					{ __(
						'Each member sees their own balance here, the rewards they can redeem and their recent points.',
						'flotille-bridge-to-fluent'
					) }
				</p>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	icon: starFilled,
	edit: Edit,
} );
