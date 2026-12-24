/* The block with hours and contacts in the editor: what visitors will see, and what to show. */
( ( blocks, element, editor, components, render, i18n ) => {
	const el = element.createElement;
	const __ = i18n.__;
	blocks.registerBlockType( 'openplug/business', {
		edit: ( { attributes, setAttributes } ) => {
			const choice = ( name, label ) => el( components.ToggleControl, {
				key: name,
				label,
				checked: attributes[ name ],
				onChange: ( on ) => setAttributes( { [ name ]: on } ),
				__nextHasNoMarginBottom: true,
			} );
			return el( 'div', editor.useBlockProps(),
				el( editor.InspectorControls, null, el( components.PanelBody, { title: __( 'What to show', 'openplug-seo' ) },
					choice( 'contacts', __( 'Name, address, phone and email', 'openplug-seo' ) ),
					choice( 'hours', __( 'Hours of the week', 'openplug-seo' ) ),
					choice( 'days', __( 'Closed days and special hours', 'openplug-seo' ) )
				) ),
				el( components.Disabled, null, el( render, { block: 'openplug/business', attributes } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
