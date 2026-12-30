/* global jQuery, mlwsBulk */
( function ( $ ) {
	'use strict';

	var cfg = window.mlwsBulk;
	var t = cfg.i18n;
	var $table = $( '#mlws-bulk-table' );
	var $body = $table.find( 'tbody' );
	var $status = $( '#mlws-bulk-status' );
	var $publish = $( '#mlws-publish' );
	var shown = 0;
	var checked = 0;

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return str.replace( /%(\d+\$)?[ds]/g, function () {
			return args[ i++ ];
		} );
	}

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data ) );
	}

	// Estado de la publicación en Mercado Libre, con el motivo si ML la frenó.
	function publishedCell( row ) {
		var $cell = $( '<td>' ).append(
			$( '<span>' ).css( 'color', row.status.problem ? '#b32d2e' : '' ).text( row.status.label )
		);
		if ( row.status.reason ) {
			$cell.append( $( '<br>' ), $( '<small>' ).text( row.status.reason ) );
		}
		if ( row.stale ) {
			$cell.append( $( '<br>' ), $( '<small style="color:#996800">' ).text( t.stale ) );
		}
		if ( row.status.ended ) {
			$cell.append( $( '<br>' ), $( '<small>' ).text( t.republish ) );
		}
		if ( row.permalink ) {
			$cell.append( $( '<br>' ), $( '<small>' ).append(
				$( '<a target="_blank" rel="noopener">' ).attr( 'href', row.permalink ).text( t.viewItem )
			) );
		}
		return $cell;
	}

	function stateCell( row ) {
		if ( row.state === 'published' ) {
			return publishedCell( row );
		}
		if ( row.state === 'ready' ) {
			var $cell = $( '<td>' ).append( $( '<span style="color:#008a20">' ).text( '✓ ' + t.ready ) );
			$.each( row.warnings || [], function ( i, warning ) {
				$cell.append( $( '<br>' ), $( '<small style="color:#996800">' ).text( warning ) );
			} );
			return $cell;
		}
		return $( '<td style="color:#b32d2e">' ).text( fmt( t.missing, row.missing.join( ', ' ) ) );
	}

	function categoryCell( row ) {
		var $cell = $( '<td>' );
		if ( row.state === 'published' ) {
			return $cell.text( '—' );
		}
		var $input = $( '<input type="text" style="width:120px">' ).val( row.category );
		$input.on( 'change', function () {
			var value = $.trim( $input.val() ).toUpperCase();
			if ( ! value ) {
				return;
			}
			$cell.find( '.mlws-cat-name' ).text( t.saving );
			post( 'mlws_bulk_set_category', { product_id: row.id, category: value } ).done( function ( res ) {
				if ( res.success ) {
					$cell.closest( 'tr' ).replaceWith( buildRow( res.data ) );
					updatePublish();
				} else {
					$cell.find( '.mlws-cat-name' ).css( 'color', '#b32d2e' ).text( res.data.message );
				}
			} );
		} );
		return $cell.append( $input, $( '<br>' ), $( '<small class="mlws-cat-name">' ).text( row.cat_name || '' ) );
	}

	function buildRow( row ) {
		var $check = $( '<input type="checkbox" class="mlws-row-check">' )
			.val( row.id )
			.prop( 'checked', row.state === 'ready' )
			.prop( 'disabled', row.state !== 'ready' );

		return $( '<tr>' ).attr( 'data-state', row.state ).append(
			$( '<td>' ).append( $check ),
			$( '<td>' ).append(
				$( '<a target="_blank">' ).attr( 'href', row.edit ).text( row.name ),
				$( '<br>' ),
				$( '<small>' ).text( 'SKU ' + ( row.sku || '—' ) )
			),
			$( '<td>' ).text( '$' + row.price ),
			categoryCell( row ),
			stateCell( row )
		);
	}

	function updatePublish() {
		var n = $body.find( '.mlws-row-check:checked' ).length;
		$publish.toggle( n > 0 ).prop( 'disabled', false ).text( fmt( t.publishBtn, n ) );
	}

	function checkedValues( selector ) {
		return $( selector + ':checked' ).map( function () {
			return this.value;
		} ).get();
	}

	function analyze( page ) {
		post( 'mlws_bulk_preview', {
			page: page,
			min_price: $( '#mlws-min-price' ).val(),
			include: checkedValues( '.mlws-cat-include' ),
			exclude: checkedValues( '.mlws-cat-exclude' )
		} ).done( function ( res ) {
			if ( ! res.success ) {
				$status.css( 'color', '#b32d2e' ).text( res.data.message );
				$( '#mlws-analyze' ).prop( 'disabled', false );
				return;
			}
			res.data.rows.forEach( function ( row ) {
				$body.append( buildRow( row ) );
			} );
			shown += res.data.rows.length;
			checked += res.data.checked;
			updatePublish();

			if ( res.data.done ) {
				$status.text( fmt( t.done, shown, $body.find( 'tr[data-state="ready"]' ).length ) );
				$( '#mlws-analyze' ).prop( 'disabled', false );
				return;
			}
			$status.text( fmt( t.analyzing, checked, res.data.total ) );
			analyze( page + 1 );
		} ).fail( function () {
			$status.css( 'color', '#b32d2e' ).text( 'Error de red.' );
			$( '#mlws-analyze' ).prop( 'disabled', false );
		} );
	}

	$( '#mlws-analyze' ).on( 'click', function () {
		$( this ).prop( 'disabled', true );
		$body.empty();
		shown = 0;
		checked = 0;
		$publish.hide();
		$table.show();
		$status.css( 'color', '' ).text( fmt( t.analyzing, 0, 0 ) );
		analyze( 1 );
	} );

	$( '#mlws-check-all' ).on( 'change', function () {
		$body.find( '.mlws-row-check:not(:disabled)' ).prop( 'checked', this.checked );
		updatePublish();
	} );

	$body.on( 'change', '.mlws-row-check', updatePublish );

	if ( cfg.auto ) {
		$( '#mlws-analyze' ).trigger( 'click' );
	}

	$publish.on( 'click', function () {
		var ids = $body.find( '.mlws-row-check:checked' ).map( function () {
			return this.value;
		} ).get();
		if ( ! ids.length || ! window.confirm( fmt( t.confirm, ids.length ) ) ) {
			return;
		}
		$publish.prop( 'disabled', true );
		post( 'mlws_bulk_publish', { ids: ids } ).done( function ( res ) {
			if ( ! res.success ) {
				$status.css( 'color', '#b32d2e' ).text( res.data.message );
				$publish.prop( 'disabled', false );
				return;
			}
			$status.css( 'color', '' ).text( fmt( t.queued, res.data.queued ) );
			$body.find( '.mlws-row-check:checked' ).each( function () {
				$( this ).prop( 'checked', false ).prop( 'disabled', true )
					.closest( 'tr' ).attr( 'data-state', 'queued' ).find( 'td' ).last().text( t.inQueue );
			} );
			$publish.hide();
		} );
	} );
}( jQuery ) );
