/**
 * BrainlessITC Gift Cards gift cards for the Cart and Checkout blocks.
 *
 * Renders applied gift cards in the totals and a field to add a card. Changes
 * go through the Store API cart extensions endpoint (namespace "bitcgc").
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wc || ! wc.blocksCheckout || ! wp.plugins ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var checkout = wc.blocksCheckout;
	var Slot = checkout.ExperimentalDiscountsMeta || checkout.ExperimentalOrderMeta;
	var update = checkout.extensionCartUpdate;
	var settings = ( wc.wcSettings && wc.wcSettings.getSetting ) ? wc.wcSettings.getSetting( 'bitcgc-gift-cards_data', {} ) : {};

	if ( ! Slot || ! update ) {
		return;
	}

	var counter = 0;
	var PENDING_KEY = 'bitcgc_pending_code';

	// Code remembered from the "Shop now" link of a gift card email (see frontend.js).
	function pending( value ) {
		try {
			if ( ! window.localStorage ) {
				return '';
			}
			if ( value === null ) {
				window.localStorage.removeItem( PENDING_KEY );
				return '';
			}
			var match = /[?&]bitcgc_code=([^&#]*)/.exec( window.location.search );
			if ( match ) {
				window.localStorage.setItem( PENDING_KEY, decodeURIComponent( match[ 1 ].replace( /\+/g, ' ' ) ).replace( /[^A-Za-z0-9\-]/g, '' ).slice( 0, 64 ) );
			}
			return window.localStorage.getItem( PENDING_KEY ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function GiftCards( props ) {
		var data = ( props.extensions && props.extensions.bitcgc ) || { cards: [] };
		var cards = data.cards || [];
		var isCart = props.context === 'woocommerce/cart';
		var enabled = isCart ? settings.cartForm !== false : settings.checkoutForm !== false;

		var openState = useState( function () {
			return !! pending();
		} );
		var codeState = useState( function () {
			return pending();
		} );
		var busyState = useState( false );
		var errorState = useState( '' );
		var idState = useState( function () {
			counter += 1;
			return 'bitcgc-block-code-' + counter;
		} );

		var open = openState[ 0 ], setOpen = openState[ 1 ];
		var code = codeState[ 0 ], setCode = codeState[ 1 ];
		var busy = busyState[ 0 ], setBusy = busyState[ 1 ];
		var error = errorState[ 0 ], setError = errorState[ 1 ];
		var inputId = idState[ 0 ];

		function send( action, value ) {
			setBusy( true );
			setError( '' );
			return update( { namespace: 'bitcgc', data: { action: action, code: value } } )
				.then( function () {
					if ( action === 'apply' ) {
						pending( null );
						setCode( '' );
						setOpen( false );
					}
				} )
				.catch( function ( err ) {
					setError( ( err && err.message ) ? err.message : __( 'The gift card could not be applied.', 'brainlessitc-gift-cards-for-woocommerce' ) );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		var rows = cards.map( function ( card ) {
			return el(
				'div',
				{ key: card.id, className: 'wc-block-components-totals-item bitcgc-totals-item' },
				el( 'span', { className: 'wc-block-components-totals-item__label' }, sprintf( __( 'Gift card %s', 'brainlessitc-gift-cards-for-woocommerce' ), card.code ) ),
				el( 'span', { className: 'wc-block-components-totals-item__value' }, '−' + card.amount ),
				el(
					'div',
					{ className: 'wc-block-components-totals-item__description' },
					el(
						'button',
						{
							type: 'button',
							className: 'bitcgc-link-button',
							disabled: busy,
							onClick: function () {
								send( 'remove', card.id );
							},
							'aria-label': sprintf( __( 'Remove gift card %s', 'brainlessitc-gift-cards-for-woocommerce' ), card.code )
						},
						__( 'Remove', 'brainlessitc-gift-cards-for-woocommerce' )
					)
				)
			);
		} );

		var form = null;
		if ( enabled ) {
			form = el(
				'div',
				{ className: 'wc-block-components-totals-wrapper bitcgc-block' },
				! open
					? el(
						'button',
						{
							type: 'button',
							className: 'bitcgc-link-button bitcgc-block-toggle',
							'aria-expanded': 'false',
							onClick: function () {
								setOpen( true );
							}
						},
						__( 'Add a gift card', 'brainlessitc-gift-cards-for-woocommerce' )
					)
					: el(
						'form',
						{
							className: 'bitcgc-block-form',
							onSubmit: function ( event ) {
								event.preventDefault();
								if ( code.trim() ) {
									send( 'apply', code.trim() );
								}
							}
						},
						el( 'label', { htmlFor: inputId, className: 'bitcgc-block-label' }, __( 'Gift card code', 'brainlessitc-gift-cards-for-woocommerce' ) ),
						el(
							'div',
							{ className: 'bitcgc-block-row' },
							el( 'input', {
								id: inputId,
								type: 'text',
								className: 'bitcgc-block-input',
								value: code,
								autoComplete: 'off',
								autoFocus: true,
								disabled: busy,
								onChange: function ( event ) {
									setCode( event.target.value );
								}
							} ),
							el(
								'button',
								{ type: 'submit', className: 'wc-block-components-button wp-element-button contained bitcgc-block-apply', disabled: busy || ! code.trim() },
								busy ? __( 'Applying…', 'brainlessitc-gift-cards-for-woocommerce' ) : __( 'Apply', 'brainlessitc-gift-cards-for-woocommerce' )
							)
						)
					),
				error ? el( 'div', { className: 'bitcgc-block-error', role: 'alert' }, error ) : null
			);
		}

		if ( ! rows.length && ! form ) {
			return null;
		}

		return el(
			Fragment,
			null,
			rows.length ? el( 'div', { className: 'wc-block-components-totals-wrapper bitcgc-block-cards' }, rows ) : null,
			form
		);
	}

	wp.plugins.registerPlugin( 'bitcgc-gift-cards', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( Slot, null, el( GiftCards ) );
		}
	} );
}( window.wp, window.wc ) );
