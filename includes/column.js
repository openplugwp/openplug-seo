/**
 * The window that opens from the column "Search results": title and description, with the preview of Google.
 * Without this file the same link opens the editor.
 */
( () => {
	const box = document.querySelector( '#openplug-seo-window' );
	const said = document.querySelector( '#openplug-seo-said' );
	const tools = window.openplugSeoTools;
	const form = box.querySelector( 'form' );
	const fields = [ 'words', 'title', 'description', 'noindex' ];
	const graded = box.querySelector( '.openplug-seo-graded' );
	let grade = null;
	const part = ( name ) => box.querySelector( `[data-part="${ name }"]` );
	const wrong = box.querySelector( '.openplug-seo-wrong' );
	const note = box.querySelector( '.openplug-seo-note' );
	const away = box.querySelector( '.openplug-seo-away' );
	const save = form.querySelector( '[type="submit"]' );
	let page = null;
	let opened = null; // The link it was opened from.

	const ask = async ( action, more = {} ) => {
		const response = await fetch( box.dataset.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action, _ajax_nonce: box.dataset.nonce, post: opened.dataset.post, ...more } ) } );
		const answer = await response.json().catch( () => null );
		// WordPress answers with a number when the key of the page is too old, or nobody is logged in any more.
		return typeof answer?.success === 'boolean' ? answer : { success: false, away: [ 400, 403 ].includes( response.status ) };
	};
	const hidden = () => ( page.preview.choices ? form.elements.choice.value : form.elements.noindex.checked ? '1' : '' );
	const value = ( name ) => ( name === 'noindex' ? hidden() : form.elements[ name ].value );
	const changed = () => page && fields.filter( ( name ) => value( name ).trim() !== page.fields[ name ] );

	const say = ( text, old = false ) => {
		wrong.textContent = text;
		away.hidden = ! old;
	};

	const refresh = () => {
		const shown = tools.show( page.preview, { title: value( 'title' ), description: value( 'description' ) }, { text: page.preview.text } );
		if ( grade ) {
			grade( { words: value( 'words' ), title: shown.title, description: shown.description, written: value( 'description' ).trim() ? '1' : '' } );
		}
		form.elements.title.placeholder = shown.usual.title;
		form.elements.description.placeholder = shown.usual.description;
		box.querySelector( '#openplug-seo-window-ts' ).textContent = tools.size( 'title', shown.title );
		box.querySelector( '#openplug-seo-window-ds' ).textContent = tools.size( 'description', shown.description );
		part( 'site' ).textContent = shown.site;
		part( 'address' ).textContent = shown.trail;
		part( 'title' ).textContent = shown.title;
		part( 'description' ).textContent = shown.description;
	};

	const open = async ( link ) => {
		opened = link;
		page = null;
		say( '' );
		link.setAttribute( 'aria-busy', 'true' );
		try {
			const answer = await ask( 'openplug_seo_read' );
			if ( answer.away ) {
				if ( window.confirm( box.dataset.expired ) ) { // eslint-disable-line no-alert
					window.location.reload();
				}
				return;
			}
			if ( ! answer.success ) {
				throw new Error( answer.data?.message );
			}
			page = answer.data;
		} catch ( error ) {
			window.alert( error.message && ! ( error instanceof SyntaxError || error instanceof TypeError ) ? error.message : box.dataset.unread ); // eslint-disable-line no-alert
			return;
		} finally {
			link.removeAttribute( 'aria-busy' );
		}
		box.querySelector( 'h2' ).textContent = link.dataset.name;
		form.elements.words.value = page.fields.words;
		form.elements.title.value = page.fields.title;
		form.elements.description.value = page.fields.description;
		form.elements.noindex.checked = page.fields.noindex === '1';
		// All those of its kind are hidden: this one can be shown all the same.
		form.elements.noindex.closest( 'p' ).hidden = Boolean( page.preview.choices );
		form.elements.choice.closest( 'p' ).hidden = ! page.preview.choices;
		form.elements.choice.replaceChildren( ...( page.preview.choices ?? [] ).map( ( choice ) => new Option( choice.label, choice.value ) ) );
		form.elements.choice.value = page.fields.noindex;
		note.textContent = page.note;
		note.hidden = ! page.note;
		box.querySelector( '[data-editor]' ).href = link.href;
		box.querySelector( '.openplug-seo-preview' ).hidden = false;
		const { grade: score } = page;
		grade = tools.grader( score, ( answer ) => {
			if ( page ) {
				tools.draw( graded, score, answer );
			}
		} );
		tools.draw( graded, score, score.now );
		refresh();
		box.showModal();
		form.elements.words.focus();
	};
	const close = () => {
		if ( ! changed().length || window.confirm( box.dataset.unsaved ) ) { // eslint-disable-line no-alert
			box.close();
		}
	};

	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '.openplug-seo-open' );
		if ( link && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey ) {
			event.preventDefault();
			open( link );
		}
	} );
	document.addEventListener( 'keydown', ( event ) => {
		if ( event.key === ' ' && event.target.matches?.( '.openplug-seo-open' ) ) {
			event.preventDefault(); // It is a button to who hears the page.
			open( event.target );
		}
	} );
	form.addEventListener( 'input', () => refresh() );
	away.querySelector( 'button' ).addEventListener( 'click', () => window.location.reload() );
	box.querySelector( '[data-close]' ).addEventListener( 'click', close );
	box.addEventListener( 'cancel', ( event ) => {
		event.preventDefault();
		close();
	} );
	box.addEventListener( 'close', () => opened?.focus() );
	form.elements.description.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' ) { // On one line, as it is shown.
			event.preventDefault();
		}
	} );
	box.querySelectorAll( 'button[data-device]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			box.querySelectorAll( 'button[data-device]' ).forEach( ( other ) => other.setAttribute( 'aria-pressed', String( other === button ) ) );
			box.querySelector( '.openplug-seo-result' ).dataset.device = button.dataset.device;
		} );
	} );
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const names = changed();
		if ( ! names.length ) {
			box.close();
			return;
		}
		save.disabled = true;
		say( '' );
		try {
			const more = {};
			names.forEach( ( name ) => {
				more[ `fields[${ name }]` ] = value( name );
				more[ `was[${ name }]` ] = page.was[ name ];
			} );
			const answer = await ask( 'openplug_seo_write', more );
			if ( answer.success ) {
				const place = opened.parentElement;
				place.innerHTML = answer.data.cell;
				opened = place.querySelector( '.openplug-seo-open' );
				said.textContent = said.dataset.saved;
				page = null;
				box.close();
			} else {
				say( answer.away ? box.dataset.away : answer.data?.message ?? box.dataset.failed, answer.away );
			}
		} catch ( error ) {
			say( box.dataset.failed );
		}
		save.disabled = false;
	} );
} )();
