import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './editor.css';

registerBlockType( metadata.name, {
	edit( { attributes, setAttributes } ) {
		const { eventsPerPage, layout, detailPageId } = attributes;
		// eslint-disable-next-line react-hooks/rules-of-hooks -- `edit` is a block-editor component, not recognized as one by this rule's naming heuristic.
		const blockProps = useBlockProps();

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title={ __( 'Event List Settings', 'tixfin' ) }>
						<RangeControl
							label={ __( 'Events per page', 'tixfin' ) }
							value={ eventsPerPage }
							onChange={ ( value ) =>
								setAttributes( { eventsPerPage: value } )
							}
							min={ 1 }
							max={ 24 }
						/>
						<SelectControl
							label={ __( 'Layout', 'tixfin' ) }
							value={ layout }
							options={ [
								{
									label: __( 'Grid', 'tixfin' ),
									value: 'grid',
								},
								{
									label: __( 'List', 'tixfin' ),
									value: 'list',
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { layout: value } )
							}
						/>
						<TextControl
							label={ __( 'Detail page ID', 'tixfin' ) }
							help={ __(
								'The ID of the page containing the ticket checkout block. Leave 0 to link on the current page.',
								'tixfin'
							) }
							type="number"
							value={ detailPageId }
							onChange={ ( value ) =>
								setAttributes( {
									detailPageId: Number( value ) || 0,
								} )
							}
						/>
					</PanelBody>
				</InspectorControls>
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
				/>
			</div>
		);
	},
	save() {
		return null;
	},
} );
