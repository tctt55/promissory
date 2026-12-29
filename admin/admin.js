/* Promissory admin: show the fields that apply, signers by borrower, more rows. */
( function () {
	'use strict';

	function each( sel, root, fn ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( sel ), fn );
	}
	function showFor( root, attr, value ) {
		each( '[' + attr + ']', root, function ( el ) {
			var on = ( ' ' + el.getAttribute( attr ) + ' ' ).indexOf( ' ' + value + ' ' ) !== -1;
			el.hidden = ! on;
			each( 'input, select, textarea', el, function ( f ) {
				f.disabled = ! on;
			} );
		} );
	}

	// Note form.
	each( '.prom-note-form', null, function ( form ) {
		var rate = form.querySelector( '[data-prom-rate]' );
		var ptype = form.querySelector( '[data-prom-ptype]' );
		var maker = form.querySelector( '[data-prom-maker]' );
		var signer = form.querySelector( '[data-prom-signer]' );
		var wrap = form.querySelector( '[data-prom-signer-wrap]' );
		var signers = {};
		try {
			signers = JSON.parse( form.getAttribute( 'data-signers' ) || '{}' ) || {};
		} catch ( e ) {}

		function sync() {
			showFor( form, 'data-rate', rate.value );
			showFor( form, 'data-ptype', ptype.value );
		}
		function syncSigners() {
			var list = signers[ maker.value ] || [];
			var cur = signer.value || signer.getAttribute( 'data-current' );
			signer.innerHTML = '';
			list.forEach( function ( s ) {
				var o = document.createElement( 'option' );
				o.value = s.id;
				o.textContent = s.name;
				if ( String( s.id ) === String( cur ) ) {
					o.selected = true;
				}
				signer.appendChild( o );
			} );
			wrap.hidden = ! list.length;
			signer.disabled = ! list.length;
		}
		rate.addEventListener( 'change', sync );
		ptype.addEventListener( 'change', sync );
		maker.addEventListener( 'change', syncSigners );
		sync();
		syncSigners();
	} );

	// Entry form.
	each( '.prom-entry-form', null, function ( form ) {
		var type = form.querySelector( '[data-prom-type]' );
		var alloc = form.querySelector( '[data-prom-alloc]' );
		function sync() {
			showFor( form, 'data-show', type.value );
			var manual = alloc.checked && type.value === 'payment';
			each( '[data-show-alloc]', form, function ( el ) {
				el.hidden = ! manual;
				each( 'input', el, function ( f ) {
					f.disabled = ! manual;
				} );
			} );
			each( '[data-hide-alloc]', form, function ( el ) {
				el.hidden = manual;
			} );
		}
		type.addEventListener( 'change', sync );
		alloc.addEventListener( 'change', sync );
		sync();
	} );

	// Party form.
	each( '.prom-party-form', null, function ( form ) {
		function sync() {
			var k = form.querySelector( '[data-prom-kind]:checked' );
			var company = k && k.value === 'company';
			each( '[data-company]', form, function ( el ) {
				el.hidden = ! company;
			} );
		}
		each( '[data-prom-kind]', form, function ( r ) {
			r.addEventListener( 'change', sync );
		} );
		sync();
		var add = form.querySelector( '[data-prom-add-row]' );
		if ( add ) {
			add.addEventListener( 'click', function () {
				var body = form.querySelector( '[data-prom-rows]' );
				var last = body.lastElementChild;
				var n = body.children.length;
				var row = last.cloneNode( true );
				each( 'input, textarea', row, function ( f ) {
					f.name = f.name.replace( /\[\d+\]/, '[' + n + ']' );
					f.value = f.type === 'hidden' ? '0' : '';
				} );
				body.appendChild( row );
			} );
		}
	} );

	// "Show all" payments to come.
	each( '[data-prom-more]', null, function ( b ) {
		b.addEventListener( 'click', function () {
			each( '.prom-more', b.closest( '.prom-panel' ), function ( r ) {
				r.hidden = false;
			} );
			b.hidden = true;
		} );
	} );
} )();
