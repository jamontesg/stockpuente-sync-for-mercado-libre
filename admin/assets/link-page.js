/* global jQuery, mlwsLink */
( function ( $ ) {
	'use strict';

	var cfg = window.mlwsLink;
	var t = cfg.i18n;
	var $table = $( '#mlws-listings' );
	var $body = $table.find( 'tbody' );
	var $status = $( '#mlws-scan-status' );
	var $linkAll = $( '#mlws-link-all' );
	var count = 0;

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return str.replace( /%(\d+\$)?d/g, function () {
			return args[ i++ ];
		} );
	}

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data ) );
	}

	function stateLabel( state ) {
		return { linked: t.linked, sku_match: t.skuMatch, none: t.none, unsupported: t.unsupported }[ state ] || state;
	}

	function productCell( p ) {
		if ( ! p ) {
			return $( '<td>' ).text( '—' );
		}
		return $( '<td>' ).append(
			$( '<a target="_blank">' ).attr( 'href', p.edit ).text( '#' + p.id + ' ' + p.name ),
			$( '<br>' ),
			$( '<small>' ).text( 'SKU ' + ( p.sku || '—' ) + ' · $' + p.price + ' · stock ' + p.stock )
		);
	}

	function markLinked( $row, product ) {
		$row.attr( 'data-state', 'linked' );
		$row.find( '.mlws-state' ).text( t.linked );
		$row.find( 'td' ).eq( 4 ).replaceWith( productCell( product ) );
		$row.find( 'td' ).eq( 5 ).empty().text( '✓' );
		updateLinkAll();
		applyFilters();
	}

	function link( $row, itemId, product ) {
		var $cell = $row.find( 'td' ).eq( 5 );
		var $msg = $cell.find( '.mlws-msg' );
		$cell.find( 'button' ).prop( 'disabled', true );
		return post( 'mlws_link', { item_id: itemId, product: product } )
			.done( function ( res ) {
				if ( res.success ) {
					markLinked( $row, res.data );
				} else {
					$msg.css( 'color', '#b32d2e' ).text( res.data.message );
				}
			} )
			.always( function () {
				$cell.find( 'button' ).prop( 'disabled', false );
			} );
	}

	function actionCell( row, $row ) {
		var $cell = $( '<td>' );
		var $msg = $( '<div class="mlws-msg">' ).text( row.note || '' );

		if ( row.state === 'sku_match' ) {
			$( '<button type="button" class="button button-small">' ).text( t.link ).on( 'click', function () {
				if ( window.confirm( t.confirmOne ) ) {
					link( $row, row.item_id, String( row.product.id ) );
				}
			} ).appendTo( $cell );
		} else if ( row.state === 'none' ) {
			var $input = $( '<input type="text" style="width:160px">' ).attr( 'placeholder', t.manualPh );
			$cell.append(
				$input,
				' ',
				$( '<button type="button" class="button button-small">' ).text( t.link ).on( 'click', function () {
					var value = $.trim( $input.val() );
					if ( value && window.confirm( t.confirmOne ) ) {
						link( $row, row.item_id, value );
					}
				} )
			);
		} else if ( row.state === 'linked' ) {
			$cell.text( '✓' );
		}

		return $cell.append( $msg );
	}

	function addRow( row ) {
		var $row = $( '<tr>' ).attr( 'data-state', row.state ).data( 'row', row );
		var $thumb = row.thumbnail ? $( '<img width="50" height="50" style="object-fit:contain" alt="">' ).attr( 'src', row.thumbnail.replace( /^http:/, 'https:' ) ) : '';

		$row.append(
			$( '<td>' ).append( $thumb ),
			$( '<td>' ).append(
				$( '<a target="_blank" rel="noopener">' ).attr( 'href', row.permalink ).text( row.title ),
				$( '<br>' ),
				$( '<small>' ).append( $( '<code>' ).text( row.item_id ), ' · ' + row.status + ' · ', $( '<strong class="mlws-state">' ).text( stateLabel( row.state ) ) )
			),
			$( '<td>' ).text( row.sku || '—' ),
			$( '<td>' ).text( '$' + row.price + ' · ' + row.stock ),
			productCell( row.product )
		);
		$row.append( actionCell( row, $row ) );
		$body.append( $row );
	}

	function updateLinkAll() {
		var n = $body.find( 'tr[data-state="sku_match"]' ).length;
		$linkAll.toggle( n > 0 ).text( fmt( t.linkAll, n ) );
	}

	function applyFilters() {
		var show = {};
		$( '#mlws-filters input' ).each( function () {
			show[ $( this ).data( 'state' ) ] = this.checked;
		} );
		$body.find( 'tr' ).each( function () {
			$( this ).toggle( !! show[ $( this ).attr( 'data-state' ) ] );
		} );
	}

	function scan( scrollId ) {
		post( 'mlws_scan_listings', { scroll_id: scrollId || '' } ).done( function ( res ) {
			if ( ! res.success ) {
				$status.css( 'color', '#b32d2e' ).text( res.data.message );
				$( '#mlws-scan' ).prop( 'disabled', false );
				return;
			}
			res.data.rows.forEach( addRow );
			count += res.data.rows.length;
			applyFilters();
			updateLinkAll();

			if ( res.data.done || ! res.data.scroll_id ) {
				$status.text( fmt( t.done, count ) );
				$( '#mlws-scan' ).prop( 'disabled', false );
				return;
			}
			$status.text( fmt( t.scanning, count, res.data.total ) );
			scan( res.data.scroll_id );
		} ).fail( function () {
			$status.css( 'color', '#b32d2e' ).text( 'Error de red.' );
			$( '#mlws-scan' ).prop( 'disabled', false );
		} );
	}

	$( '#mlws-scan' ).on( 'click', function () {
		$( this ).prop( 'disabled', true );
		$body.empty();
		count = 0;
		$status.css( 'color', '' ).text( fmt( t.scanning, 0, 0 ) );
		$table.show();
		$( '#mlws-filters' ).show();
		scan( '' );
	} );

	$( '#mlws-filters' ).on( 'change', 'input', applyFilters );

	// Vincula de a una para no saturar la API.
	$linkAll.on( 'click', function () {
		var $rows = $body.find( 'tr[data-state="sku_match"]' );
		if ( ! $rows.length || ! window.confirm( fmt( t.confirmAll, $rows.length ) ) ) {
			return;
		}
		$linkAll.prop( 'disabled', true );
		var queue = $rows.toArray();
		( function next() {
			var el = queue.shift();
			if ( ! el ) {
				$linkAll.prop( 'disabled', false );
				return;
			}
			var row = $( el ).data( 'row' );
			link( $( el ), row.item_id, String( row.product.id ) ).always( next );
		}() );
	} );
}( jQuery ) );
