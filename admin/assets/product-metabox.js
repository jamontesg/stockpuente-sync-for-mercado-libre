/* global jQuery, mlwsProduct */
( function ( $ ) {
	'use strict';

	var cfg = window.mlwsProduct;
	var $category = $( '#mlws_category_id' );
	var $predictions = $( '#mlws-predictions' );
	var $attrs = $( '#mlws-attributes tbody' );

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data ) );
	}

	function productTitle() {
		return $( '#title' ).val() || '';
	}

	// Guarda los valores escritos para no perderlos al redibujar la tabla.
	function currentValues() {
		var values = {};
		$attrs.find( 'tr' ).each( function () {
			var $row = $( this );
			values[ $row.data( 'id' ) ] = $row.find( 'input' ).val();
		} );
		return values;
	}

	function renderAttributes( list, suggested, woo ) {
		woo = woo || {};
		var values = $.extend( {}, suggested || {} );
		Object.keys( woo ).forEach( function ( id ) {
			delete values[ id ];
		} );
		values = $.extend( values, currentValues() );
		$attrs.empty();

		if ( ! list.length ) {
			$attrs.append( $( '<tr>' ).append( $( '<td colspan="2">' ).text( cfg.i18n.noRequired ) ) );
			return;
		}

		list.forEach( function ( attr ) {
			var listId = 'mlws-values-' + attr.id;
			var $input = $( '<input type="text" class="regular-text">' )
				.attr( 'name', 'mlws_attributes[' + attr.id + ']' )
				.val( values[ attr.id ] || '' );

			// Si el dato ya está en Woo, se envía solo: se muestra sin copiarlo.
			if ( woo[ attr.id ] ) {
				$input.attr( 'placeholder', cfg.i18n.fromWoo.replace( '%s', function () {
					return woo[ attr.id ];
				} ) );
			}

			var $cell = $( '<td>' ).append( $input );

			if ( attr.values.length ) {
				var $list = $( '<datalist>' ).attr( 'id', listId );
				attr.values.forEach( function ( v ) {
					$list.append( $( '<option>' ).attr( 'value', v ) );
				} );
				$input.attr( 'list', listId );
				$cell.append( $list );
			}

			$attrs.append(
				$( '<tr>' ).attr( 'data-id', attr.id ).append(
					$( '<td style="width:40%">' ).append( $( '<strong>' ).text( attr.name ), ' ', $( '<code>' ).text( attr.id ) ),
					$cell
				)
			);
		} );
	}

	function loadCategory( id, suggested ) {
		if ( ! id ) {
			return;
		}
		$( '#mlws-category-name' ).text( cfg.i18n.loading );
		post( 'mlws_category_attributes', { category: id, product_id: cfg.productId } ).done( function ( res ) {
			if ( ! res.success ) {
				$( '#mlws-category-name' ).text( res.data.message );
				return;
			}
			var note = res.data.leaf ? '' : ' ⚠ elige una subcategoría (esta no es final)';
			$( '#mlws-category-name' ).text( res.data.path + note );
			renderAttributes( res.data.attributes, suggested, res.data.woo );
		} );
	}

	$( '#mlws-predict' ).on( 'click', function () {
		$predictions.text( cfg.i18n.loading );
		post( 'mlws_predict_category', { title: productTitle() } ).done( function ( res ) {
			$predictions.empty();
			if ( ! res.success ) {
				$predictions.text( res.data.message );
				return;
			}
			if ( ! res.data.length ) {
				$predictions.text( cfg.i18n.noResults );
				return;
			}
			res.data.forEach( function ( cat ) {
				$( '<button type="button" class="button button-small" style="margin:0 6px 6px 0">' )
					.text( cat.name + ' (' + cat.id + ')' )
					.on( 'click', function () {
						$category.val( cat.id );
						$predictions.empty();
						loadCategory( cat.id, cat.attributes );
					} )
					.appendTo( $predictions );
			} );
		} );
	} );

	$category.on( 'change', function () {
		loadCategory( $.trim( $category.val() ).toUpperCase() );
	} );

	$( '#mlws-sync-now' ).on( 'click', function () {
		var $btn = $( this );
		var $out = $( '#mlws-sync-result' );
		if ( ! cfg.productId || $( '#auto_draft' ).val() === '1' ) {
			$out.text( cfg.i18n.saveFirst );
			return;
		}
		$btn.prop( 'disabled', true );
		$out.text( cfg.i18n.loading );
		post( 'mlws_sync_now', { product_id: cfg.productId } )
			.done( function ( res ) {
				$out.empty();
				if ( ! res.success ) {
					$out.css( 'color', '#b32d2e' ).text( res.data.message );
					return;
				}
				$out.css( 'color', '' ).text( res.data.message + ' ' );
				if ( res.data.permalink ) {
					$( '<a target="_blank" rel="noopener">' ).attr( 'href', res.data.permalink ).text( res.data.item_id ).appendTo( $out );
				}
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	$( '#mlws-unlink' ).on( 'click', function () {
		if ( ! window.confirm( cfg.i18n.confirmUnlink ) ) {
			return;
		}
		post( 'mlws_unlink', { product_id: cfg.productId } ).done( function ( res ) {
			if ( res.success ) {
				window.location.reload();
			}
		} );
	} );

	// Al abrir el producto, mostrar el nombre de la categoría y sus atributos.
	loadCategory( $.trim( $category.val() ) );
}( jQuery ) );
