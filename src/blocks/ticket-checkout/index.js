import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './editor.css';

registerBlockType( metadata.name, {
	edit( { attributes, setAttributes } ) {
		const { eventId } = attributes;
		// eslint-disable-next-line react-hooks/rules-of-hooks -- `edit` is a block-editor component, not recognized as one by this rule's naming heuristic.
		const blockProps = useBlockProps();

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody
						title={ __( 'Ticket Checkout Settings', 'tixfin' ) }
					>
						<TextControl
							label={ __( 'Event ID', 'tixfin' ) }
							help={ __(
								'Leave empty to read the event from the ?tixfin_event_id= URL parameter (used when linking from an Event List block).',
								'tixfin'
							) }
							value={ eventId }
							onChange={ ( value ) =>
								setAttributes( { eventId: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>
				<Placeholder
					icon="tickets-alt"
					label={ __( 'Tixfin Ticket Checkout', 'tixfin' ) }
					instructions={
						eventId
							? __(
									'Ticket selection and checkout will render here on the front end.',
									'tixfin'
							  )
							: __(
									'Ticket selection and checkout will render here on the front end, for the event given by the current page’s ?tixfin_event_id= parameter.',
									'tixfin'
							  )
					}
				/>
			</div>
		);
	},
	save() {
		return null;
	},
} );
