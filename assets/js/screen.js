/* The one screen (SPEC §9). Plain JS over wp.apiFetch; the routes are in src/Rest/Routes.php. */
( function ( wp, cfg ) {
	'use strict';
	const sprintf = wp.i18n.sprintf;
	// The wrapper keeps the text domain in one place.
	const t = function ( text ) {
		// eslint-disable-next-line @wordpress/i18n-no-variables
		return wp.i18n.__( text, 'performant-webp-and-avif-converter' );
	};
	const base = '/' + cfg.namespace;
	const $ = function ( id ) {
		return document.getElementById( id );
	};
	const timers = {};

	function call( path, method, data ) {
		const args = { path: base + path, method: method || 'GET' };
		if ( data ) {
			args.data = data;
		}
		return wp.apiFetch( args );
	}

	function link( href, text ) {
		const a = document.createElement( 'a' );
		a.href = href;
		a.textContent = text;
		a.target = '_blank';
		a.rel = 'noopener';
		return a;
	}

	function showError( err ) {
		const box = $( 'perfconv-error' );
		const message = ( err && err.message ) || t( 'Something went wrong.' );
		box.textContent = message + ' ';
		box.appendChild( link( cfg.learn, t( 'Learn more' ) ) );
	}

	function busy( state ) {
		return 'running' === state || 'cancelling' === state;
	}

	function left( run ) {
		return Math.max( 0, run.total - run.done - run.skipped );
	}

	function convertText( run, current ) {
		if ( 'idle' === run.state ) {
			return '';
		}
		return sprintf(
			/* translators: 1: image title, 2: converted, 3: skipped, 4: left */
			t( 'Converting %1$s: %2$d done, %3$d skipped, %4$d left' ),
			current ? current.title : '',
			run.done,
			run.skipped,
			left( run )
		);
	}

	function plainText( doneLabel, skippedLabel ) {
		return function ( run ) {
			if ( 'idle' === run.state ) {
				return '';
			}
			const parts = [
				run.done + ' ' + doneLabel,
				run.skipped + ' ' + skippedLabel,
				left( run ) + ' ' + t( 'left' ),
			];
			return parts.join( ', ' );
		};
	}

	// Polls GET /run?job= every 2 seconds while the job is running.
	function watch( job, out, text, onDone ) {
		clearTimeout( timers[ job ] );
		call( '/run?job=' + job ).then( function ( res ) {
			const run = res.run;
			out.textContent = text( run, res.current );
			if ( 'convert' === job ) {
				$( 'perfconv-cancel' ).hidden = ! busy( run.state );
			}
			if ( busy( run.state ) ) {
				timers[ job ] = setTimeout( function () {
					watch( job, out, text, onDone );
				}, 2000 );
			} else if ( onDone ) {
				onDone( run );
			}
		}, showError );
	}

	function skippedRow( row ) {
		const p = document.createElement( 'p' );
		if ( row.thumb_url ) {
			const img = document.createElement( 'img' );
			img.src = row.thumb_url;
			img.alt = '';
			img.width = 40;
			img.height = 40;
			p.appendChild( img );
		}
		const a = document.createElement( 'a' );
		a.href = 'post.php?post=' + row.id + '&action=edit';
		a.textContent = row.title;
		p.appendChild( document.createTextNode( ' ' ) );
		p.appendChild( a );
		p.appendChild(
			document.createTextNode( ' — ' + row.label + ' ' + row.fix + ' ' )
		);
		p.appendChild( link( row.learn, t( 'Learn more' ) ) );
		return p;
	}

	function loadSkipped( page ) {
		const box = $( 'perfconv-skipped' );
		call( '/skipped?per_page=50&page=' + page ).then( function ( res ) {
			box.textContent = '';
			if ( ! res.rows.length ) {
				box.textContent = t( 'Nothing skipped.' );
				return;
			}
			let last = null;
			res.rows.forEach( function ( row ) {
				if ( row.reason !== last ) {
					last = row.reason;
					const h = document.createElement( 'h3' );
					const count = res.counts[ row.reason ] || 0;
					h.textContent = row.label + ' (' + count + ')';
					box.appendChild( h );
				}
				box.appendChild( skippedRow( row ) );
			} );
			if ( res.total > page * 50 ) {
				const more = document.createElement( 'button' );
				more.className = 'button';
				more.textContent = t( 'Next page' );
				more.onclick = function () {
					loadSkipped( page + 1 );
				};
				box.appendChild( more );
			}
		}, showError );
	}

	function start( path, job, out, text, data ) {
		call( path, 'POST', data ).then( function () {
			watch( job, out, text, function () {
				loadSkipped( 1 );
			} );
		}, showError );
	}

	// A refused quality shows the route's message next to the field it is about.
	function showFieldErrors( form, err ) {
		let shown = false;
		[ 'webp_quality', 'avif_quality' ].forEach( function ( name ) {
			const value = Number( form[ name ].value );
			const bad = '' === form[ name ].value || value < 1 || value > 100;
			if ( bad && /quality/.test( err.code || '' ) ) {
				document.querySelector(
					'[data-for="' + name + '"]'
				).textContent = err.message;
				shown = true;
			}
		} );
		if ( ! shown ) {
			showError( err );
		}
	}

	function saveSettings( event ) {
		event.preventDefault();
		const f = event.target.elements;
		const result = $( 'perfconv-settings-result' );
		document
			.querySelectorAll( '.perfconv-field-error' )
			.forEach( function ( el ) {
				el.textContent = '';
			} );
		result.textContent = '';
		const data = {
			on_upload: f.on_upload.checked,
			keep_data: f.keep_data.checked,
			webp_quality: f.webp_quality.value,
			avif_quality: f.avif_quality.value,
			formats: {
				webp: f[ 'formats.webp' ].checked,
				avif: f[ 'formats.avif' ].checked,
			},
		};
		call( '/settings', 'POST', data ).then(
			function () {
				result.textContent = t( 'Saved.' );
			},
			function ( err ) {
				showFieldErrors( f, err );
			}
		);
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const progress = $( 'perfconv-progress' );
		$( 'perfconv-run' ).onclick = function () {
			start( '/run', 'convert', progress, convertText );
		};
		$( 'perfconv-cancel' ).onclick = function () {
			call( '/run/cancel', 'POST' ).then( function () {
				watch( 'convert', progress, convertText );
			}, showError );
		};
		$( 'perfconv-probe' ).onclick = function () {
			call( '/probe', 'POST' ).then( function ( res ) {
				$( 'perfconv-sentence' ).textContent = res.probe.sentence;
			}, showError );
		};
		$( 'perfconv-remove-all' ).onclick = function () {
			const sure = t(
				'Remove every converted file? The originals are not touched.'
			);
			// The issue asks for a confirm() dialog.
			// eslint-disable-next-line no-alert
			if ( window.confirm( sure ) ) {
				const text = plainText( t( 'removed' ), t( 'skipped' ) );
				const out = $( 'perfconv-remove-progress' );
				start( '/remove', 'remove', out, text, { all: true } );
			}
		};
		$( 'perfconv-check' ).onclick = function () {
			const text = plainText( t( 'checked' ), t( 'fixed' ) );
			start( '/check', 'check', $( 'perfconv-check-progress' ), text );
		};
		const one = $( 'perfconv-remove-one' );
		if ( one ) {
			one.onclick = function () {
				const id = Number( one.dataset.id );
				call( '/remove', 'POST', { id } ).then( function () {
					$( 'perfconv-remove-one-result' ).textContent =
						t( 'Removed.' );
				}, showError );
			};
		}
		const copy = $( 'perfconv-copy' );
		if ( copy ) {
			copy.onclick = function () {
				const box = $( 'perfconv-diagnostics' );
				box.select();
				window.navigator.clipboard.writeText( box.value ).then(
					function () {
						$( 'perfconv-copied' ).textContent = t( 'Copied.' );
					},
					function () {
						$( 'perfconv-copied' ).textContent = t(
							'Could not copy. Select the text and copy it.'
						);
					}
				);
			};
		}
		$( 'perfconv-settings' ).addEventListener( 'submit', saveSettings );

		loadSkipped( 1 );
		watch( 'convert', progress, convertText );
	} );
} )( window.wp, window.perfconvScreen );
