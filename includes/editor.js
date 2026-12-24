/**
 * Preview while writing, in the classic editor and for terms; pictures from the Media Library; length of
 * the texts in the list of pages. The block editor has sidebar.js.
 * Everything can be filled in and saved without this file.
 */
( () => {
	const words = window.openplugSeo;

	// Pictures: a button next to the address.
	const pictures = '.openplug-seo-fields #openplug-seo-field-image, .openplug-settings #openplug-image, #openplug-logo';
	document.querySelectorAll( pictures ).forEach( ( input ) => {
		if ( ! window.wp?.media ) {
			return;
		}
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button openplug-seo-choose';
		button.textContent = words.choose;
		input.after( document.createElement( 'br' ), button );
		let frame;
		button.addEventListener( 'click', () => {
			if ( ! frame ) {
				frame = window.wp.media( { title: words.choose, library: { type: 'image' }, button: { text: words.use }, multiple: false } );
				frame.on( 'select', () => {
					input.value = frame.state().get( 'selection' ).first().toJSON().url;
					input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				} );
			}
			frame.open();
		} );
	} );

	const tools = window.openplugSeoTools;

	// How long each text is.
	document.querySelectorAll( '.openplug-seo-texts textarea[data-size]' ).forEach( ( area ) => {
		const note = document.createElement( 'p' );
		note.className = 'description';
		const line = document.createElement( 'div' );
		line.className = 'openplug-seo-under';
		area.after( line );
		line.append( note, ...( area.closest( 'td' )?.querySelectorAll( ':scope > .openplug-ai' ) ?? [] ) );
		const values = area.dataset.values ? JSON.parse( area.dataset.values ) : { '{sep}': '' };
		const refresh = () => {
			const text = area.value.trim() ? tools.fill( area.value, values ) : area.placeholder;
			note.textContent = tools.size( area.dataset.size, text );
			note.classList.toggle( 'is-wrong', ! tools.fits( area.dataset.size, text ) );
		};
		const grow = () => {
			area.style.height = 'auto';
			area.style.height = `${ area.scrollHeight + 2 }px`;
		};
		area.addEventListener( 'input', refresh );
		refresh();
		if ( ! window.CSS?.supports( 'field-sizing', 'content' ) ) { // The browser does it, where it can.
			area.addEventListener( 'input', grow );
			grow();
		}
	} );

	const box = document.querySelector( '.openplug-seo-fields' );
	if ( ! box ) {
		return;
	}
	// What the page is about: only the form of the kind chosen.
	const about = box.querySelector( '#openplug-seo-about' );
	if ( about ) {
		const choose = () => box.querySelectorAll( '[data-about]' ).forEach( ( form ) => {
			form.hidden = form.dataset.about !== about.value;
		} );
		about.addEventListener( 'change', choose );
		choose();
	}

	// The pages this text names.
	const links = box.querySelector( '[data-openplug-links]' );
	links?.querySelector( 'button' ).addEventListener( 'click', async ( event ) => {
		const said = links.querySelector( '[role="status"]' );
		const line = ( text ) => Object.assign( document.createElement( 'p' ), { textContent: text } );
		event.target.disabled = true;
		said.replaceChildren( line( words.more.looking ) );
		try {
			const answer = await tools.links( JSON.parse( links.dataset.openplugLinks ), written().content );
			said.replaceChildren( line( answer.here ), ...answer.found.map( ( one ) => {
				const row = line( tools.told( words.more.found, one ) + ' ' );
				const copy = Object.assign( document.createElement( 'button' ), { type: 'button', className: 'button button-small', textContent: words.more.copy } );
				copy.addEventListener( 'click', async () => {
					await navigator.clipboard?.writeText( one.address );
					copy.textContent = navigator.clipboard ? words.more.copied : one.address;
				} );
				row.append( copy );
				return row;
			} ), ...( answer.found.length ? [] : [ line( words.more.nothing ) ] ) );
		} catch {
			said.replaceChildren( line( words.more.failed ) );
		}
		event.target.disabled = false;
	} );

	const page = JSON.parse( box.dataset.openplugSeo );
	const field = ( name ) => box.querySelector( `#openplug-seo-field-${ name.replace( '_', '-' ) }` );
	const part = ( preview, name ) => box.querySelector( `[data-preview="${ preview }"] [data-part="${ name }"]` );
	const value = ( selector ) => document.querySelector( selector )?.value;

	// What is being written, in the classic editor or on the page of a term.
	const term = document.querySelector( '#edittag' );
	const area = term ? 'description' : 'content';
	const written = () => {
		const visual = window.tinymce?.get( area );
		return {
			title: value( term ? '#name' : '#title' ),
			excerpt: term ? '' : value( '#excerpt' ),
			content: ( visual && ! visual.isHidden() ? visual.getContent() : value( `#${ area }` ) ) ?? '',
			featured: document.querySelector( '#postimagediv' ) ? document.querySelector( '#set-post-thumbnail img' )?.src ?? '' : undefined,
		};
	};

	const notes = {};
	[ 'title', 'description' ].forEach( ( name ) => {
		const note = document.createElement( 'p' );
		note.className = 'description';
		note.id = `openplug-seo-${ name }-size`;
		field( name ).after( note );
		field( name ).setAttribute( 'aria-describedby', `${ note.id } openplug-seo-field-${ name }-help` );
		notes[ name ] = note;
	} );

	// The score: of what is saved at first, then of what is being written.
	const graded = box.querySelector( '[data-openplug-grade]' );
	const grades = graded ? JSON.parse( graded.dataset.openplugGrade ) : null;
	graded && tools.draw( graded, grades, grades.now );
	let ask = null;
	const grade = ( shown, now ) => {
		if ( ! graded || ( ! now.title && ! now.content ) ) {
			return;
		}
		const page = { words: field( 'words' ).value, title: shown.title, description: shown.description, written: field( 'description' ).value.trim() ? '1' : '', name: now.title ?? '', address: document.querySelector( '#editable-post-name-full' )?.textContent ?? value( '#post_name' ) ?? '', content: now.content };
		ask ??= tools.grader( grades, ( answer ) => tools.draw( graded, grades, answer ), grades.now ? JSON.stringify( page ) : null );
		ask( page );
	};

	let first = null; // Content when the page was opened: its text was worked out by WordPress.
	const refresh = () => {
		const now = written();
		first ??= now.content;
		now.text = now.content === first ? page.text : tools.summary( now.content );
		const fields = Object.fromEntries( [ 'title', 'description', 'social_title', 'social_description', 'image' ].map( ( name ) => [ name, field( name ).value ] ) );
		const shown = tools.show( page, fields, now );
		grade( shown, now );
		field( 'title' ).placeholder = shown.usual.title;
		field( 'description' ).placeholder = shown.usual.description;
		field( 'social_title' ).placeholder = shown.title;
		field( 'social_description' ).placeholder = shown.description;
		notes.title.textContent = tools.size( 'title', shown.title );
		notes.description.textContent = tools.size( 'description', shown.description );
		part( 'search', 'site' ).textContent = shown.site;
		part( 'search', 'address' ).textContent = shown.trail;
		part( 'search', 'title' ).textContent = shown.title;
		part( 'search', 'description' ).textContent = shown.description;
		if ( part( 'social', 'title' ) ) {
			part( 'social', 'host' ).textContent = shown.host;
			part( 'social', 'title' ).textContent = shown.social.title;
			part( 'social', 'description' ).textContent = shown.social.description;
			const image = box.querySelector( '.openplug-seo-card img' );
			const source = shown.social.image;
			if ( image.getAttribute( 'src' ) !== ( source || null ) ) {
				image.hidden = ! source;
				source ? image.setAttribute( 'src', source ) : image.removeAttribute( 'src' );
			}
		}
		box.querySelectorAll( '.openplug-seo-preview' ).forEach( ( preview ) => {
			preview.hidden = false;
		} );
	};

	let timer;
	const later = () => {
		clearTimeout( timer );
		timer = setTimeout( refresh, 300 );
	};
	box.querySelector( '.openplug-seo-card img' )?.addEventListener( 'error', ( event ) => {
		event.target.hidden = true;
	} );
	box.querySelectorAll( 'button[data-device]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			box.querySelectorAll( 'button[data-device]' ).forEach( ( other ) => other.setAttribute( 'aria-pressed', String( other === button ) ) );
			box.querySelector( '.openplug-seo-result' ).dataset.device = button.dataset.device;
		} );
	} );
	box.addEventListener( 'input', refresh );
	document.addEventListener( 'input', later );
	window.jQuery?.( document ).on( 'tinymce-editor-init', ( event, editor ) => {
		if ( editor.id === area ) {
			first = editor.getContent(); // The visual editor writes the same content in its own way.
		}
		editor.on( 'input change keyup', later );
		later();
	} );
	const picture = document.querySelector( '#postimagediv' );
	picture && new MutationObserver( later ).observe( picture, { childList: true, subtree: true } );
	refresh();
} )();
