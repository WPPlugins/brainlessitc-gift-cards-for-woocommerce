/**
 * BrainlessITC Gift Cards - admin.
 */
( function ( $ ) {
	'use strict';

	var params = window.bitcgcAdmin || {};

	/* Product edit screen: show the general fields that apply to gift cards. */
	function initProductType() {
		var $data = $( '#woocommerce-product-data' );
		if ( ! $data.length || ! params.productType ) {
			return;
		}
		var cls = 'show_if_' + params.productType;

		// Tax fields and inventory fields are shared with simple products.
		$data.find( '._tax_status_field' ).closest( '.options_group' ).addClass( cls );
		$data.find( '#inventory_product_data .show_if_simple, #inventory_product_data ._manage_stock_field' ).addClass( cls );
		$( 'select#product-type' ).trigger( 'change' );
	}

	/* Copy a code. */
	$( document ).on( 'click', '.bitcgc-copy', function () {
		var $button = $( this );
		var text = $( '#' + $button.data( 'target' ) ).text();
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( function () {
				var label = $button.text();
				$button.text( params.copied || 'Copied' );
				setTimeout( function () {
					$button.text( label );
				}, 1500 );
			} );
		}
	} );

	/* Confirm deletion. */
	$( document ).on( 'click', '.bitcgc-delete', function ( event ) {
		if ( ! window.confirm( params.confirmDelete ) ) {
			event.preventDefault();
		}
	} );
	$( document ).on( 'submit', '#posts-filter, .bitcgc-wrap form[method="get"]', function () {
		var action = $( this ).find( 'select[name="action"]' ).val();
		if ( 'bitcgc_delete' === action || 'bitcgc_delete' === $( this ).find( 'select[name="action2"]' ).val() ) {
			return window.confirm( params.confirmDelete );
		}
		return true;
	} );

	/* Media picker (settings). */
	var frame;
	$( document ).on( 'click', '.bitcgc-image-field__choose', function ( event ) {
		event.preventDefault();
		var $field = $( this ).closest( '.bitcgc-image-field' );
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		frame = window.wp.media( {
			title: params.chooseImage,
			button: { text: params.useImage },
			library: { type: 'image' },
			multiple: false
		} );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
			$field.find( 'input[type="hidden"]' ).val( attachment.id ).trigger( 'change' );
			$field.find( '.bitcgc-image-field__preview' ).empty().append( $( '<img alt="">' ).attr( 'src', url ) );
			$field.find( '.bitcgc-image-field__remove' ).prop( 'hidden', false );
		} );
		frame.open();
	} );
	$( document ).on( 'click', '.bitcgc-image-field__remove', function ( event ) {
		event.preventDefault();
		var $field = $( this ).closest( '.bitcgc-image-field' );
		$field.find( 'input[type="hidden"]' ).val( '' ).trigger( 'change' );
		$field.find( '.bitcgc-image-field__preview' ).empty();
		$( this ).prop( 'hidden', true );
	} );

	$( initProductType );
}( jQuery ) );
