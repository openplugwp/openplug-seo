/**
 * What the fields share, in the block editor, in the classic one, for terms and in the list of pages:
 * the same rules as page.php, and the width of a text in search results.
 */
( () => {
	const words = window.openplugSeo;

	const tidy = ( text ) => text.replace( /\s+/g, ' ' ).trim();
	const plain = ( html ) => {
		const page = new DOMParser().parseFromString( html.replaceAll( '<', ' <' ), 'text/html' );
		page.querySelectorAll( 'script, style' ).forEach( ( element ) => element.remove() );
		return tidy( page.body.textContent );
	};
	const fill = ( pattern, values ) => {
		if ( ! pattern.includes( '{' ) ) {
			return pattern.trim();
		}
		const text = tidy( pattern.replace( /\{[a-z_]+\}/g, ( name ) => values[ name ] ?? name ) );
		const sep = values[ '{sep}' ].replace( /[.*+?^${}()|[\]\\/]/g, '\\$&' );
		return sep ? text.replace( new RegExp( `^(?:${ sep }\\s+)+|(?:\\s+${ sep })+$|(?:\\s+${ sep })+(?=\\s+${ sep }\\s)`, 'g' ), '' ) : text;
	};

	// Search results cut by width, not by number of letters. The same numbers are in checks.php.
	const pen = document.createElement( 'canvas' ).getContext( '2d' );
	const fits = ( name, text ) => {
		pen.font = `${ name === 'title' ? 20 : 14 }px Arial, sans-serif`;
		return pen.measureText( text ).width <= ( name === 'title' ? 580 : 960 );
	};
	const size = ( name, text ) => ( ! text && name === 'description' ? words.none : fits( name, text ) ? words.fits : words.cut ).replace( '%s', [ ...text ].length );

	const shorten = ( text ) => {
		const letters = [ ...text ];
		if ( letters.length <= 160 && fits( 'description', text ) ) {
			return text;
		}
		const shorter = ( long ) => ( long.lastIndexOf( ' ' ) > 0 ? long.slice( 0, long.lastIndexOf( ' ' ) ) : [ ...long ].slice( 0, -1 ).join( '' ) );
		let cut = shorter( letters.slice( 0, 158 ).join( '' ) );
		while ( ! fits( 'description', cut + '…' ) ) {
			cut = shorter( cut );
		}
		return cut.replace( /[ ,;:.-]+$/, '' ) + '…';
	};

	// Without shortcodes.
	const summary = ( content ) => shorten( plain( content.replace( /\[\/?[a-z][^\]]*\]/gi, ' ' ) ) );

	const address = ( link ) => {
		const url = URL.canParse( link ) ? new URL( link ) : window.location;
		let path = url.pathname;
		try {
			path = decodeURIComponent( path );
		} catch {
			// Shown as it is.
		}
		return { host: url.host, trail: [ url.origin, ...path.split( '/' ).filter( Boolean ) ].join( ' › ' ) };
	};

	/** What is shown, from the fields and from what is being written. */
	const show = ( page, fields, now ) => {
		const values = { ...page.values, '{title}': plain( now.title ?? page.values[ '{title}' ] ), '{excerpt}': now.excerpt?.trim() ? shorten( plain( now.excerpt ) ) : now.text };
		const own = ( name, other ) => ( fields[ name ]?.trim() ? fill( fields[ name ], values ) : other );
		const usual = { title: fill( page.patterns.title, values ), description: fill( page.patterns.description || '{excerpt}', values ) };
		const title = own( 'title', usual.title );
		const description = own( 'description', usual.description );
		return {
			...address( now.url || page.url ),
			site: values[ '{site}' ],
			usual,
			title,
			description,
			social: { title: own( 'social_title', title ), description: own( 'social_description', description ), image: fields.image?.trim() || ( now.featured ?? page.featured ) || page.image },
		};
	};

	/** Asks which pages of the site a text names. */
	const links = async ( data, content ) => {
		const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'openplug_seo_links', _ajax_nonce: data.nonce, post: data.post, content } ) } );
		const answer = await response.json();
		if ( ! answer.success ) {
			throw new Error();
		}
		return answer.data;
	};
	const told = ( text, one ) => text.replace( /%([12])\$s/g, ( all, place ) => ( place === '1' ? one.words : one.name ) );

	const make = ( tag, name, text ) => Object.assign( document.createElement( tag ), { className: name ?? '', textContent: text ?? '' } );

	/**
	 * Draws the score of a page and what can be better on it, the most useful first.
	 * "go" may give, for the name of a thing, what leads to it on the page being written.
	 */
	const draw = ( node, data, answer, go = () => null ) => {
		const say = data.words;
		if ( ! answer ) {
			node.replaceChildren();
			return;
		}
		const parts = [];
		if ( answer.grade !== null ) {
			const top = make( 'div', `openplug-seo-score is-${ answer.state }` );
			const line = make( 'p' );
			line.append( make( 'strong', '', answer.grade ), make( 'span', '', say[ answer.state ] ) );
			const bar = make( 'div', 'openplug-seo-bar' );
			bar.setAttribute( 'role', 'img' );
			bar.setAttribute( 'aria-label', `${ say.score }: ${ say.of.replace( '%s', answer.grade ) }` );
			bar.append( make( 'span' ) );
			bar.firstChild.style.width = `${ answer.grade }%`;
			top.append( line, bar, make( 'p', 'openplug-seo-small', say.help ) );
			parts.push( top );
		} else if ( ! answer.words ) {
			parts.push( make( 'p', 'openplug-seo-small', say.none ) );
		}
		const list = make( 'ul', 'openplug-seo-look' );
		answer.things.forEach( ( thing ) => {
			const row = make( 'li', 'is-soon' );
			const text = make( 'span', '', thing.text );
			const there = go( thing.name );
			if ( there ) {
				const button = make( 'button', 'button-link', say.show );
				button.type = 'button';
				button.addEventListener( 'click', there );
				text.append( ' ', button );
			} else if ( thing.url ) {
				const link = make( 'a', '', say.open );
				Object.assign( link, { href: thing.url, target: '_blank', rel: 'noreferrer' } );
				text.append( ' ', link );
			}
			row.append( text );
			if ( thing.gain ) {
				const gain = make( 'span', 'openplug-seo-gain', say.gain.replace( '%s', thing.gain ) );
				gain.title = say.points.replace( '%s', thing.gain );
				row.append( gain );
			}
			list.append( row );
		} );
		if ( ! answer.things.length ) {
			const row = make( 'li', 'is-good' );
			row.append( make( 'span', '', say.good_all ) );
			list.append( row );
		}
		parts.push( list );
		if ( data.google ) {
			parts.push( make( 'p', 'openplug-seo-small', data.google ) );
		}
		node.replaceChildren( ...parts );
	};

	/** Asks the site for the score of what is being written: when it has changed, and not at every letter. */
	const grader = ( data, use, last = null ) => {
		let timer;
		let turn = 0;
		return ( now ) => {
			const sent = JSON.stringify( now );
			if ( sent === last ) {
				return;
			}
			last = sent;
			clearTimeout( timer );
			timer = setTimeout( async () => {
				const mine = ++turn;
				try {
					const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'openplug_seo_grade', _ajax_nonce: data.nonce, post: data.post, ...now } ) } );
					const answer = await response.json();
					if ( mine === turn && answer?.success ) {
						use( answer.data );
					}
				} catch {
					last = null; // The next change asks again.
				}
			}, 500 );
		};
	};

	window.openplugSeoTools = { address, draw, fill, fits, grader, links, plain, show, size, summary, told };
} )();
