/**
 * Indexed Fields page: Select all / Deselect all per group, and the live
 * "Sending X of Y fields" count in the summary card.
 *
 * The page works without this script; it only saves clicks and keeps the
 * count current before saving.
 *
 * @package algolia-woo-indexer
 */

( function () {
	"use strict";

	var FIELD_SELECTOR = "input[type='checkbox'][name='algolia_woo_indexer_fields[]']";

	/**
	 * Update the summary count from the ticked field checkboxes.
	 *
	 * The translated format comes from data-algowoo-format, with %1$s for the
	 * ticked fields and %2$s for the total.
	 *
	 * @param {HTMLElement} count Element showing the count.
	 */
	function updateCount( count ) {
		var format  = count.getAttribute( "data-algowoo-format" ) || "";
		var total   = count.getAttribute( "data-algowoo-total" ) || "0";
		var checked = document.querySelectorAll( FIELD_SELECTOR + ":checked" ).length;

		count.textContent = format.replace( "%1$s", String( checked ) ).replace( "%2$s", total );
	}

	/**
	 * Check or uncheck every enabled field checkbox in a group.
	 *
	 * @param {HTMLElement} group   Card holding the checkboxes.
	 * @param {boolean}     checked Whether the checkboxes should be checked.
	 */
	function setGroup( group, checked ) {
		group.querySelectorAll( FIELD_SELECTOR + ":not(:disabled)" ).forEach( function ( checkbox ) {
			checkbox.checked = checked;
		} );
	}

	document.addEventListener( "DOMContentLoaded", function () {
		var count = document.querySelector( ".algowoo-indexed-fields .algowoo-count" );
		var refresh = function () {
			if ( count ) {
				updateCount( count );
			}
		};

		document.querySelectorAll( "[data-algowoo-group]" ).forEach( function ( group ) {
			group.querySelectorAll( "[data-algowoo-action]" ).forEach( function ( button ) {
				button.addEventListener( "click", function () {
					setGroup( group, "all" === button.getAttribute( "data-algowoo-action" ) );
					refresh();
				} );
			} );
		} );

		document.querySelectorAll( FIELD_SELECTOR ).forEach( function ( checkbox ) {
			checkbox.addEventListener( "change", refresh );
		} );
	} );
}() );
