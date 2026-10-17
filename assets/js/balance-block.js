/**
 * Editor script of the "Gift Card Balance" block (server rendered).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;

	wp.blocks.registerBlockType( 'brainlessitc-gift-cards-for-woocommerce/balance', {
		edit: function ( props ) {
			var blockProps = be.useBlockProps();
			return el(
				'div',
				blockProps,
				el(
					be.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Settings', 'brainlessitc-gift-cards-for-woocommerce' ) },
						el( wp.components.TextControl, {
							label: __( 'Title', 'brainlessitc-gift-cards-for-woocommerce' ),
							value: props.attributes.title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							}
						} )
					)
				),
				el( wp.components.Disabled, null, el( wp.serverSideRender, { block: 'brainlessitc-gift-cards-for-woocommerce/balance', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
