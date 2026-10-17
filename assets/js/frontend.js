/**
 * BrainlessITC Gift Cards - frontend.
 */
( function ( $ ) {
	'use strict';

	var params = window.bitcgcParams || { i18n: {} };

	function endpoint( name ) {
		return params.ajaxUrl.toString().replace( '%%endpoint%%', name );
	}

	/* ---------------------------------------------------------------------
	 * Product page purchase form.
	 * ------------------------------------------------------------------ */
	function initPurchaseForm( $form ) {
		var $preview = $form.find( '.bitcgc-preview' );

		function setPreview( key, value ) {
			$preview.find( '[data-bitcgc-preview="' + key + '"]' ).text( value );
		}

		function currentAmountLabel() {
			var $checked = $form.find( 'input[name="bitcgc_amount"]:checked' );
			return $checked.length ? ( $checked.data( 'price' ) || '' ) : '';
		}

		function syncAmount() {
			$form.find( '.bitcgc-amount' ).each( function () {
				$( this ).toggleClass( 'is-selected', $( this ).find( 'input' ).is( ':checked' ) );
			} );
			setPreview( 'amount', currentAmountLabel() );
			$form.trigger( 'bitcgc_amount_changed' );
		}

		function syncToSelf() {
			var self = $form.find( 'input[name="bitcgc_to_self"]' ).is( ':checked' );
			$form.find( '.bitcgc-recipient' ).prop( 'hidden', self );
			$form.find( 'input[name="bitcgc_recipient_email"]' ).prop( 'required', ! self );
			setPreview( 'to', self ? '' : ( $form.find( 'input[name="bitcgc_recipient_name"]' ).val() || '' ) );
		}

		function syncCounter() {
			var max = parseInt( $form.data( 'max-length' ), 10 );
			var $message = $form.find( 'textarea[name="bitcgc_message"]' );
			if ( max > 0 && $message.length && params.i18n.charsLeft ) {
				var left = Math.max( 0, max - $message.val().length );
				$form.find( '.bitcgc-counter' ).text( params.i18n.charsLeft.replace( '%d', left ) );
			}
		}

		$form.on( 'change', 'input[name="bitcgc_amount"]', syncAmount );
		$form.on( 'change', 'input[name="bitcgc_to_self"]', syncToSelf );
		$form.on( 'input', '[data-bitcgc-input]', function () {
			setPreview( $( this ).data( 'bitcgc-input' ), $( this ).val() );
			if ( 'message' === $( this ).data( 'bitcgc-input' ) ) {
				syncCounter();
			}
		} );

		$form.on( 'submit', function ( event ) {
			var self = $form.find( 'input[name="bitcgc_to_self"]' ).is( ':checked' );
			var $email = $form.find( 'input[name="bitcgc_recipient_email"]' );
			var email = $.trim( $email.val() || '' );
			$form.find( '.bitcgc-field-error' ).remove();
			$email.removeAttr( 'aria-invalid' );
			if ( ! self && $email.length && $email.is( ':visible' ) && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
				event.preventDefault();
				$email.attr( 'aria-invalid', 'true' ).trigger( 'focus' );
				$( '<p class="bitcgc-field-error" role="alert"></p>' ).text( params.i18n.invalidEmail ).insertAfter( $email );
			}
		} );

		syncAmount();
		syncToSelf();
		syncCounter();
	}

	/* ---------------------------------------------------------------------
	 * Classic cart / checkout redeem form.
	 * ------------------------------------------------------------------ */
	function refresh( context ) {
		if ( 'checkout' === context ) {
			$( document.body ).trigger( 'update_checkout' );
		} else if ( $( 'form.woocommerce-cart-form' ).length ) {
			$( 'form.woocommerce-cart-form :input[name="update_cart"]' ).prop( 'disabled', false );
			$( document.body ).trigger( 'wc_update_cart' );
		} else {
			window.location.reload();
		}
	}

	function showMessage( $box, message, isError ) {
		$box.text( message || '' ).toggleClass( 'is-error', !! isError ).toggleClass( 'is-success', ! isError );
	}

	/* ---------------------------------------------------------------------
	 * Code from the "Shop now" link of a gift card email: remembered in the
	 * browser and filled in on the cart / checkout. Applying it still needs
	 * a click on the regular form.
	 * ------------------------------------------------------------------ */
	var PENDING_KEY = 'bitcgc_pending_code';

	function pendingStore() {
		try {
			return window.localStorage || null;
		} catch ( e ) {
			return null;
		}
	}

	function setPending( code ) {
		var store = pendingStore();
		try {
			if ( store && code ) {
				store.setItem( PENDING_KEY, code );
			} else if ( store ) {
				store.removeItem( PENDING_KEY );
			}
		} catch ( e ) {}
	}

	function getPending() {
		var store = pendingStore();
		try {
			return store ? ( store.getItem( PENDING_KEY ) || '' ) : '';
		} catch ( e ) {
			return '';
		}
	}

	function capturePending() {
		var match = /[?&]bitcgc_code=([^&#]*)/.exec( window.location.search );
		if ( ! match ) {
			return;
		}
		var code = '';
		try {
			code = decodeURIComponent( match[ 1 ].replace( /\+/g, ' ' ) );
		} catch ( e ) {}
		code = code.replace( /[^A-Za-z0-9\-]/g, '' ).slice( 0, 64 );
		setPending( code );
		if ( window.history && window.history.replaceState ) {
			var url = window.location.href.replace( /([?&])bitcgc_code=[^&#]*&?/, '$1' ).replace( /[?&](#|$)/, '$1' );
			window.history.replaceState( window.history.state, '', url );
		}
	}

	function fillPending() {
		var code = getPending();
		var $form = $( '.bitcgc-redeem__form' ).first();
		if ( ! code || ! $form.length ) {
			return;
		}
		var $input = $form.find( 'input[name="bitcgc_code"]' );
		if ( $input.val() ) {
			return;
		}
		$input.val( code );
		if ( $form.prop( 'hidden' ) ) {
			$form.prop( 'hidden', false );
			$form.closest( '.bitcgc-redeem' ).find( '.bitcgc-redeem__toggle' ).attr( 'aria-expanded', 'true' );
		}
		if ( params.i18n.pendingCode ) {
			showMessage( $form.find( '.bitcgc-redeem__message' ), params.i18n.pendingCode, false );
		}
	}

	$( document ).on( 'click', '.bitcgc-redeem__toggle', function ( event ) {
		event.preventDefault();
		var $form = $( this ).closest( '.bitcgc-redeem' ).find( '.bitcgc-redeem__form' );
		var show = $form.prop( 'hidden' );
		$form.prop( 'hidden', ! show );
		$( this ).attr( 'aria-expanded', show ? 'true' : 'false' );
		if ( show ) {
			$form.find( 'input[name="bitcgc_code"]' ).trigger( 'focus' );
		}
	} );

	$( document ).on( 'submit', '.bitcgc-redeem__form', function ( event ) {
		event.preventDefault();
		var $form = $( this );
		var $wrap = $form.closest( '.bitcgc-redeem' );
		var $input = $form.find( 'input[name="bitcgc_code"]' );
		var $box = $form.find( '.bitcgc-redeem__message' );
		var code = $.trim( $input.val() || '' );

		if ( ! code ) {
			showMessage( $box, params.i18n.enterCode, true );
			return;
		}

		$form.addClass( 'is-busy' ).find( 'button' ).prop( 'disabled', true );

		$.post( endpoint( 'bitcgc_apply_card' ), { code: code, bitcgc_nonce: $form.find( 'input[name="bitcgc_nonce"]' ).val() } )
			.done( function ( response ) {
				var ok = response && response.success;
				showMessage( $box, response && response.data ? response.data.message : params.i18n.error, ! ok );
				if ( ok ) {
					$input.val( '' );
					setPending( '' );
					refresh( $wrap.data( 'context' ) );
				}
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : params.i18n.error;
				showMessage( $box, message, true );
			} )
			.always( function () {
				$form.removeClass( 'is-busy' ).find( 'button' ).prop( 'disabled', false );
			} );
	} );

	$( document ).on( 'click', '.bitcgc-remove-card', function ( event ) {
		event.preventDefault();
		var $link = $( this );
		var context = $link.closest( '.woocommerce-checkout-review-order-table' ).length ? 'checkout' : 'cart';
		$.post( endpoint( 'bitcgc_remove_card' ), { code: $link.data( 'code' ), bitcgc_nonce: params.cartNonce } )
			.always( function () {
				refresh( context );
			} );
	} );

	/* ---------------------------------------------------------------------
	 * Balance checker.
	 * ------------------------------------------------------------------ */
	$( document ).on( 'submit', '.bitcgc-balance__form', function ( event ) {
		event.preventDefault();
		var $form = $( this );
		var $result = $form.find( '.bitcgc-balance__result' );
		$form.find( 'button' ).prop( 'disabled', true );
		$.post( endpoint( 'bitcgc_check_balance' ), $form.serialize() )
			.done( function ( response ) {
				$result.text( response && response.data ? response.data.message : params.i18n.error )
					.toggleClass( 'is-success', !! ( response && response.success ) )
					.toggleClass( 'is-error', ! ( response && response.success ) );
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : params.i18n.error;
				$result.text( message ).addClass( 'is-error' ).removeClass( 'is-success' );
			} )
			.always( function () {
				$form.find( 'button' ).prop( 'disabled', false );
			} );
	} );

	capturePending();

	$( function () {
		$( 'form.bitcgc-form' ).each( function () {
			initPurchaseForm( $( this ) );
		} );
		fillPending();
	} );
	$( document.body ).on( 'updated_wc_div updated_checkout', fillPending );
}( jQuery ) );
