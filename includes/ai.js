/**
 * The buttons that ask the AI connected to WordPress for a text. It goes in the field, marked as something to read:
 * nothing is saved by this file.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/ai.js, not the copies.
 */
( () => {
	const words = window.openplugAi;
	const make = ( tag, options, ...children ) => {
		const element = Object.assign( document.createElement( tag ), options );
		element.append( ...children );
		return element;
	};
	const field = ( button ) => document.getElementById( button.dataset.openplugInto );
	const write = ( input, text ) => {
		input.value = text;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};
	const note = ( button, text, back ) => {
		let line = button.parentElement.querySelector( '.openplug-ai-note' );
		if ( ! line ) {
			line = make( 'span', { className: 'openplug-ai-note' } );
			line.setAttribute( 'role', 'status' );
			button.after( line );
		}
		line.classList.toggle( 'is-wrong', back === undefined );
		line.replaceChildren( text );
		if ( back !== undefined ) {
			line.append( ' ', make( 'button', { type: 'button', className: 'button-link', textContent: words.undo, onclick: () => {
				write( field( button ), back );
				line.replaceChildren();
			} } ) );
		}
	};
	// Answers whether to go on with the others.
	const ask = async ( button, signal ) => {
		const input = field( button );
		const before = input.value;
		button.disabled = true;
		input.setAttribute( 'aria-busy', 'true' );
		try {
			const response = await fetch( words.url, { method: 'POST', credentials: 'same-origin', signal, body: new URLSearchParams( JSON.parse( button.dataset.openplugAi ) ) } );
			const answer = await response.json();
			if ( ! answer?.success ) {
				note( button, answer?.data?.message || words.failed );
				return ! answer?.data?.stop && typeof answer?.success === 'boolean';
			}
			if ( input.value !== before ) {
				return true; // Somebody has written there in the meantime: theirs is better.
			}
			write( input, answer.data.text );
			note( button, words.read, before );
			button.dataset.done = '1';
			return true;
		} catch ( error ) {
			if ( error.name !== 'AbortError' ) {
				note( button, words.failed );
			}
			return false;
		} finally {
			button.disabled = false;
			input.removeAttribute( 'aria-busy' );
		}
	};

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-openplug-ai]' );
		if ( button ) {
			ask( button );
		}
	} );

	document.querySelectorAll( '[data-openplug-ai-all]' ).forEach( ( button ) => {
		const said = button.parentElement.querySelector( '.openplug-ai-said' );
		const label = [ ...button.childNodes ];
		let going = null;
		button.addEventListener( 'click', async () => {
			if ( going ) {
				going.abort();
				return;
			}
			const kind = button.dataset.openplugAiAll;
			const all = [ ...document.querySelectorAll( '[data-openplug-ai]' ) ].filter( ( one ) => ( ! kind || JSON.parse( one.dataset.openplugAi ).kind === kind ) && one.offsetParent && field( one ) && ! field( one ).disabled && ! field( one ).value.trim() );
			if ( ! all.length ) {
				said.textContent = words.none;
				return;
			}
			going = new AbortController();
			button.textContent = words.stop;
			let done = 0;
			let next = 0;
			let on = true;
			const show = () => {
				said.textContent = words.going.replace( '%1$s', done ).replace( '%2$s', all.length );
			};
			show();
			// Three together: quick, and light enough for a small hosting plan.
			await Promise.all( [ 0, 1, 2 ].map( async () => {
				while ( on && next < all.length && ! going.signal.aborted ) {
					const one = all[ next++ ];
					on = await ask( one, going.signal ) && on;
					done += one.dataset.done ? 1 : 0;
					show();
				}
			} ) );
			going = null;
			button.replaceChildren( ...label );
			said.textContent = words.done.replace( '%s', done );
		} );
	} );
} )();
