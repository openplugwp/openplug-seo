/**
 * Titles built by clicking. Each pattern becomes a row of pieces with free text between them, and shows how a
 * real page looks in Google. What is saved stays in the field of before: a text with codes such as {title}.
 */
( () => {
	const data = window.openplugSeoTitles;
	const tools = window.openplugSeoTools;
	const words = data.words;
	const make = ( tag, options = {}, ...children ) => {
		const element = Object.assign( document.createElement( tag ), options );
		element.append( ...children );
		return element;
	};
	const field = ( name ) => document.querySelector( `[name="${ data.option }[${ name }]"]` );
	const separator = field( 'separator' );
	const refreshers = [];
	// The language whose texts are being written: empty for the main one.
	const language = () => separator?.form.dataset.openplugLanguage ?? '';
	const pen = document.createElement( 'canvas' ).getContext( '2d' );

	/** Text, piece, text, piece, text: always a text at both ends. */
	const split = ( pattern ) => pattern.split( /(\{[a-z_]+\})/ );

	const build = ( input, kind, name, changed ) => {
		const usual = kind.usual[ name ];
		const label = document.querySelector( `label[for="${ input.id }"]` );
		// The name of a category, or of an author, is not a title.
		const called = ( code ) => code === '{title}' && ! /^(home|type_|archive_)/.test( kind.key ) ? words.name : words[ code ] ?? code;
		const row = make( 'div', { className: 'openplug-seo-pieces' } );
		// The pieces wait in a menu at the end of the field, instead of ten buttons under each.
		const list = make( 'div', { className: 'openplug-menu-list' } );
		const menu = make( 'details', { className: 'openplug-menu openplug-seo-insert' }, make( 'summary', { className: 'is-list', textContent: words.add } ), list );
		const line = make( 'div', { className: 'openplug-seo-line' }, row, menu );
		const back = make( 'button', { type: 'button', className: 'button-link', textContent: words.usual } );
		row.setAttribute( 'role', 'group' );
		if ( label ) {
			label.id = label.id || `${ input.id }-label`;
			row.setAttribute( 'aria-labelledby', label.id );
			label.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				row.querySelector( 'input:last-of-type' ).focus();
			} );
		}
		let tokens = [];
		let place = 0; // The text that has, or had, the cursor.
		let cursor = 0;

		const read = () => {
			tokens = split( input.value.trim() || ( kind.empty ? usual : '' ) );
			place = tokens.length - 1;
			cursor = tokens[ place ].length;
		};
		const text = () => tokens.join( '' ).replace( /\s+/g, ' ' ).trim();
		const store = () => {
			const now = text();
			// The usual one is saved as nothing: if it ever changes, this follows it.
			input.value = kind.empty && now === usual ? '' : now;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			back.hidden = now === usual;
			changed();
		};
		const size = ( box ) => {
			pen.font = getComputedStyle( box ).font || '14px sans-serif';
			box.style.width = `${ Math.max( 4, Math.ceil( pen.measureText( box.value ).width ) + 2 ) }px`;
		};
		const focus = () => {
			const box = row.querySelectorAll( 'input' )[ place / 2 ];
			box.focus();
			box.setSelectionRange( cursor, cursor );
		};
		// Takes away the piece at a place, and joins the texts around it.
		const remove = ( at ) => {
			const [ before, , after ] = tokens.slice( at - 1, at + 2 );
			const joined = before.endsWith( ' ' ) && after.startsWith( ' ' ) ? before + after.slice( 1 ) : before + after;
			tokens.splice( at - 1, 3, joined );
			place = at - 1;
			cursor = Math.min( before.length, joined.length );
			draw();
			store();
			focus();
		};
		const add = ( code ) => {
			const now = tokens[ place ];
			let before = now.slice( 0, cursor );
			let after = now.slice( cursor );
			before += ( before || place ) && ! before.endsWith( ' ' ) ? ' ' : '';
			after = ( after || place < tokens.length - 1 ) && ! after.startsWith( ' ' ) ? ` ${ after }` : after;
			tokens.splice( place, 1, before, code, after );
			place += 2;
			cursor = after.startsWith( ' ' ) ? 1 : 0;
			draw();
			store();
			focus();
		};
		const draw = () => {
			row.replaceChildren( ...tokens.map( ( token, at ) => {
				if ( at % 2 ) {
					const chip = make( 'span', { className: 'openplug-seo-piece' } );
					const sign = token === '{sep}' && ( separator?.value ?? kind.values?.[ '{sep}' ] );
					chip.append( make( 'span', { textContent: sign || called( token ), title: sign ? called( token ) : '' } ) );
					const cross = make( 'button', { type: 'button', textContent: '×', onclick: () => remove( at ) } );
					cross.setAttribute( 'aria-label', words.remove.replace( '%s', () => called( token ) ) );
					chip.append( cross );
					return chip;
				}
				const box = make( 'input', { type: 'text', value: token, autocomplete: 'off' } );
				box.setAttribute( 'aria-label', words.text );
				const note = () => {
					place = at;
					cursor = box.selectionStart;
				};
				[ 'focus', 'keyup', 'click', 'select' ].forEach( ( event ) => box.addEventListener( event, note ) );
				box.addEventListener( 'input', ( event ) => {
					event.stopPropagation(); // The field of before tells the page.
					tokens[ at ] = box.value;
					note();
					if ( /\{[a-z_]+\}/.test( box.value ) ) { // Who knows the codes can go on writing them.
						const parts = split( box.value );
						tokens.splice( at, 1, ...parts );
						place = at + parts.length - 1;
						cursor = 0;
						draw();
						focus();
					}
					size( box );
					store();
				} );
				box.addEventListener( 'change', ( event ) => event.stopPropagation() );
				box.addEventListener( 'keydown', ( event ) => {
					const start = box.selectionStart === 0 && box.selectionEnd === 0;
					const end = box.selectionStart === box.value.length && box.selectionEnd === box.value.length;
					const go = ( to, where ) => {
						event.preventDefault();
						place = to;
						cursor = where;
						focus();
					};
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						input.form.requestSubmit( input.form.querySelector( '[type="submit"]' ) );
					} else if ( event.key === 'Backspace' && start && at > 0 ) {
						event.preventDefault();
						remove( at - 1 );
					} else if ( event.key === 'Delete' && end && at < tokens.length - 1 ) {
						event.preventDefault();
						remove( at + 1 );
					} else if ( event.key === 'ArrowLeft' && start && at > 0 ) {
						go( at - 2, tokens[ at - 2 ].length );
					} else if ( event.key === 'ArrowRight' && end && at < tokens.length - 1 ) {
						go( at + 2, 0 );
					}
				} );
				return box;
			} ) );
			row.querySelectorAll( 'input' ).forEach( size );
		};
		// A click on the empty part goes on writing at the end.
		row.addEventListener( 'mousedown', ( event ) => {
			if ( event.target === row ) {
				event.preventDefault();
				place = tokens.length - 1;
				cursor = tokens[ place ].length;
				focus();
			}
		} );
		kind.pieces.forEach( ( code ) => {
			const button = make( 'button', { type: 'button', onclick: () => {
				menu.open = false;
				add( code );
			} }, called( code ) );
			const value = code === '{sep}' ? separator?.value ?? kind.values?.[ code ] : kind.values?.[ code ];
			if ( value ) { // What it becomes, on a real page.
				button.append( make( 'span', { textContent: value.length > 24 ? `${ value.slice( 0, 24 ).trim() }…` : value } ) );
			}
			button.setAttribute( 'aria-label', words.added.replace( '%s', () => called( code ) ) );
			list.append( button );
		} );
		back.addEventListener( 'click', () => {
			tokens = split( usual );
			place = tokens.length - 1;
			cursor = tokens[ place ].length;
			draw();
			store();
			focus();
		} );
		const start = () => {
			read();
			draw();
			back.hidden = text() === usual;
		};
		start();
		input.classList.add( 'openplug-seo-code' );
		input.after( line, back );
		// The boxes have no size while their group is closed.
		row.closest( 'details' )?.addEventListener( 'toggle', () => row.querySelectorAll( 'input' ).forEach( size ) );
		return { start, draw };
	};

	Object.entries( data.kinds ).forEach( ( [ key, kind ] ) => {
		kind.key = key;
		const inputs = Object.entries( kind.fields ).map( ( [ name, setting ] ) => [ name, field( setting ) ] ).filter( ( [ , input ] ) => input );
		if ( ! inputs.length ) {
			return;
		}
		const cell = inputs[ inputs.length - 1 ][ 1 ].closest( 'td' );
		let refresh = () => {};
		const builders = inputs.map( ( [ name, input ] ) => build( input, kind, name, () => refresh() ) );
		// The same field in the other languages. Empty: the text of the main one.
		const others = {};
		inputs.forEach( ( [ name, input ] ) => input.closest( 'td' ).querySelectorAll( '[data-openplug-language]' ).forEach( ( box ) => {
			const also = box.querySelector( 'input' );
			const main = input.value.trim() || kind.usual[ name ];
			( others[ box.dataset.openplugLanguage ] ??= [] ).push( [ name, also, main ] );
			builders.push( build( also, { ...kind, empty: true, usual: { [ name ]: main } }, name, () => refresh() ) );
		} ) );
		if ( kind.values ) {
			const look = document.querySelector( '#openplug-seo-result' ).content.cloneNode( true ).firstElementChild;
			const part = ( name ) => look.querySelector( `[data-part="${ name }"]` );
			look.hidden = false;
			look.querySelector( '.openplug-seo-devices' ).remove();
			look.prepend( make( 'p', { className: 'description', textContent: kind.name ? words.sample.replace( '%s', () => kind.name ) : words.home } ) );
			const missing = make( 'p', { className: 'openplug-seo-missing', hidden: true } );
			missing.setAttribute( 'role', 'status' );
			look.append( missing );
			cell.append( look );
			refresh = () => {
				const values = { ...kind.values, '{sep}': separator?.value ?? kind.values[ '{sep}' ] };
				const fields = others[ language() ] ?? inputs;
				const shown = Object.fromEntries( fields.map( ( [ name, input, main ] ) => [ name, tools.fill( input.value.trim() || ( main ?? ( kind.empty ? kind.usual[ name ] : '' ) ), values ) ] ) );
				part( 'site' ).textContent = values[ '{site}' ];
				part( 'address' ).textContent = tools.address( kind.url ).trail;
				part( 'title' ).textContent = shown.title || values[ '{site}' ];
				// An empty field of the home page leaves the choice to its text. A piece that is empty does not.
				const written = fields.some( ( [ name, input ] ) => name === 'description' && input.value.trim() );
				const description = shown.description || ( written ? '' : values[ '{excerpt}' ] );
				part( 'description' ).textContent = description;
				const why = description ? '' : key !== 'home' ? words.textless : values[ '{tagline}' ] ? words.untold : words.untagged;
				if ( missing.textContent !== why ) {
					missing.textContent = why;
				}
				missing.hidden = ! why;
			};
		} else {
			cell.append( make( 'p', { className: 'description', textContent: words.none } ) );
		}
		refresh();
		refreshers.push( ( again ) => {
			builders.forEach( ( builder ) => again ? builder.start() : builder.draw() );
			refresh();
		} );
	} );
	// An address that names a field: what is shown of it is the row of pieces.
	const arrive = () => {
		const input = /^#openplug-/.test( location.hash ) && document.getElementById( location.hash.slice( 1 ) );
		if ( input && input.matches( '.openplug-seo-code' ) ) {
			input.closest( 'tr' ).scrollIntoView( { block: 'center' } );
			input.nextElementSibling.querySelector( '.openplug-seo-pieces input:last-of-type' ).focus( { preventScroll: true } );
		}
	};
	window.addEventListener( 'hashchange', arrive );
	window.addEventListener( 'load', () => setTimeout( arrive ) ); // After the browser has looked for it, which takes the cursor away.
	// settings.js changes the language in the same click.
	document.querySelector( '.openplug-languages' )?.addEventListener( 'click', () => setTimeout( () => refreshers.forEach( ( refresh ) => refresh( false ) ) ) );
	separator?.addEventListener( 'change', () => refreshers.forEach( ( refresh ) => refresh( false ) ) );
	separator?.form.addEventListener( 'reset', () => setTimeout( () => refreshers.forEach( ( refresh ) => refresh( true ) ) ) );
} )();
