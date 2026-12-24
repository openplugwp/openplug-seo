/**
 * The panel of the block editor: the fields, and how the page will look in search results and on social networks.
 */
( () => {
	const { createElement: el, Fragment, useEffect, useRef, useState } = window.wp.element;
	const { useDispatch, useSelect, select, subscribe } = window.wp.data;
	const { Button, CheckboxControl, PanelBody, SelectControl, TextControl, TextareaControl } = window.wp.components;
	const { MediaUpload, MediaUploadCheck } = window.wp.blockEditor;
	const { PluginDocumentSettingPanel, PluginSidebar, PluginSidebarMoreMenuItem } = window.wp.editor.PluginSidebar ? window.wp.editor : window.wp.editPost;
	const words = window.openplugSeo;
	const tools = window.openplugSeoTools;
	const labels = Object.assign( {}, ...Object.values( words.groups ).map( ( group ) => group.fields ) );
	const modern = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	// Text of the content being written. Reading it is heavy: only while the panel is open, and not at every letter.
	const useText = ( saved ) => {
		const read = () => {
			const editor = select( 'core/editor' );
			const content = editor.getEditedPostContent();
			// Until it changes, the text worked out by WordPress is the right one.
			return content === editor.getCurrentPostAttribute( 'content' ) ? null : tools.summary( content );
		};
		const [ text, setText ] = useState( read );
		useEffect( () => {
			let timer;
			const stop = subscribe( () => {
				clearTimeout( timer );
				timer = setTimeout( () => setText( read() ), 400 );
			} );
			return () => {
				clearTimeout( timer );
				stop();
			};
		}, [] );
		return text ?? saved;
	};

	const Result = ( { shown } ) => el( 'div', { className: 'openplug-seo-preview', role: 'group', 'aria-label': words.name },
		el( 'div', { className: 'openplug-seo-result', 'data-device': 'phone' },
			el( 'div', { className: 'openplug-seo-site' },
				words.icon ? el( 'img', { src: words.icon, alt: '' } ) : el( 'span', { className: 'dashicons dashicons-admin-site-alt3', 'aria-hidden': true } ),
				el( 'span', null, el( 'span', { 'data-part': 'site' }, shown.site ), el( 'span', { 'data-part': 'address' }, shown.trail ) )
			),
			el( 'strong', { 'data-part': 'title' }, shown.title ),
			el( 'span', { 'data-part': 'description' }, shown.description )
		)
	);

	const Card = ( { shown } ) => el( 'div', { className: 'openplug-seo-preview' },
		el( 'div', { className: 'openplug-seo-card' },
			shown.social.image ? el( 'img', { key: shown.social.image, src: shown.social.image, alt: '', onError: ( event ) => {
				event.target.hidden = true;
			} } ) : null,
			el( 'div', null,
				el( 'span', { 'data-part': 'host' }, shown.host ),
				el( 'strong', { 'data-part': 'title' }, shown.social.title ),
				el( 'span', { 'data-part': 'description' }, shown.social.description )
			)
		)
	);

	// Asks the AI connected to WordPress for a text, from what is being written now. It goes in the field.
	const Suggest = ( { what, set } ) => {
		const [ state, setState ] = useState( { busy: false, said: '', done: false } );
		const ask = async () => {
			setState( { ...state, busy: true, said: '' } );
			const editor = select( 'core/editor' );
			try {
				const response = await fetch( words.ai.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'openplug_seo_idea', _ajax_nonce: words.ai.nonce, page: words.ai.page, what, words: editor.getEditedPostAttribute( 'openplug_seo' )?.words ?? '', name: editor.getEditedPostAttribute( 'title' ) ?? '', content: tools.plain( editor.getEditedPostContent() ) } ) } );
				const answer = await response.json();
				if ( ! answer?.success ) {
					throw new Error( answer?.data?.message ?? words.more.failed );
				}
				set( answer.data.text );
				setState( { busy: false, said: words.ai.read, done: true } );
			} catch ( error ) {
				setState( { busy: false, said: error instanceof SyntaxError || error instanceof TypeError ? words.more.failed : error.message, done: state.done } );
			}
		};
		return el( 'div', { className: 'openplug-seo-suggest' },
			el( Button, { variant: 'tertiary', size: 'small', icon: 'lightbulb', iconSize: 16, onClick: ask, isBusy: state.busy, disabled: state.busy }, state.done ? words.ai.again : words.ai.suggest ),
			el( 'p', { role: 'status', className: 'openplug-seo-note' }, state.said )
		);
	};

	// What the page looks like outside, with what is being written now.
	const useShown = ( fields ) => {
		const text = useText( fields.text );
		const now = useSelect( ( choose ) => {
			const editor = choose( 'core/editor' );
			const featured = editor.getEditedPostAttribute( 'featured_media' );
			return {
				title: editor.getEditedPostAttribute( 'title' ),
				excerpt: editor.getEditedPostAttribute( 'excerpt' ),
				url: editor.getPermalink(),
				featured: featured ? choose( 'core' ).getEntityRecord( 'postType', 'attachment', featured )?.source_url : '',
			};
		}, [] );
		return { now, shown: tools.show( words.page, fields, { ...now, text } ) };
	};

	// Where the pictures without a text and the jumps in the headings are, as in checks.php, in the blocks as they are now.
	const inside = ( blocks ) => {
		const found = { pictures: [], headings: [] };
		let level = 1; // The title of the page.
		const visit = ( list ) => list.forEach( ( { name, clientId, attributes, innerBlocks } ) => {
			const alt = { 'core/image': attributes.alt, 'core/media-text': attributes.mediaType === 'image' ? attributes.mediaAlt : 'none' }[ name ] ?? '';
			if ( ( name === 'core/image' && attributes.url || name === 'core/media-text' && attributes.mediaUrl ) && ! String( alt ).trim() && ! words.known.decoration?.includes( attributes.id ?? attributes.mediaId ) ) {
				found.pictures.push( clientId );
			}
			if ( name === 'core/heading' ) {
				if ( attributes.level > level + 1 ) {
					found.headings.push( clientId );
				}
				level = attributes.level;
			}
			visit( innerBlocks );
		} );
		visit( blocks );
		return found;
	};

	// Goes to a block, and selects it.
	const reach = ( id ) => {
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( id );
		window.requestAnimationFrame( () => ( document.querySelector( 'iframe[name="editor-canvas"]' )?.contentDocument ?? document ).getElementById( `block-${ id }` )?.scrollIntoView( { block: 'center' } ) );
	};

	// The last answer stays while the panel is closed and opened again.
	let kept = words.grade?.now ?? null;

	// The score and what can be better on this page. The site works them out, as in the list of the pages: see grade.php.
	const Score = ( { fields, shown, open } ) => {
		const [ answer, setAnswer ] = useState( kept );
		const place = useRef();
		const now = useRef();
		now.current = () => {
			const editor = select( 'core/editor' );
			return {
				words: fields.words ?? '',
				title: shown.title,
				description: shown.description,
				written: fields.description?.trim() ? '1' : '',
				name: editor.getEditedPostAttribute( 'title' ) ?? '',
				address: editor.getEditedPostSlug?.() ?? '',
				content: editor.getEditedPostContent(),
			};
		};
		const hidden = fields.noindex === '1' || ( ! fields.noindex && words.known.hidden );
		useEffect( () => {
			// What is there at the beginning has its answer already.
			const ask = tools.grader( words.grade, ( data ) => {
				kept = data;
				setAnswer( data );
			}, kept && kept === words.grade.now ? JSON.stringify( now.current() ) : null );
			let timer;
			const look = () => {
				const page = now.current();
				if ( page.name || page.content ) {
					ask( page );
				}
			};
			const stop = subscribe( () => {
				clearTimeout( timer );
				timer = setTimeout( look, 400 );
			} );
			return () => {
				clearTimeout( timer );
				stop();
			};
		}, [] );
		useEffect( () => {
			if ( place.current ) {
				tools.draw( place.current, words.grade, answer, ( name ) => {
					const there = [ 'pictures', 'headings' ].includes( name ) ? inside( select( 'core/block-editor' ).getBlocks() )[ name ][ 0 ] : null;
					return there ? () => reach( there ) : null;
				} );
			}
		}, [ answer, hidden ] );
		return hidden ? el( 'ul', { className: 'openplug-seo-look' }, el( 'li', { className: 'is-off' }, el( 'span', null, words.look.hidden, ' ', el( Button, { variant: 'link', onClick: open }, words.look.show ) ) ) )
			: el( 'div', { ref: place, 'aria-live': 'polite' } );
	};

	// What people would type to find the page. When it is empty, one click takes the name of the page.
	const Words = ( { fields, set } ) => {
		const name = useSelect( ( choose ) => choose( 'core/editor' ).getEditedPostAttribute( 'title' ), [] );
		const ideas = fields.words?.trim() ? [] : [ ...new Set( [ ...words.grade.ideas ?? [], tools.plain( name ?? '' ) ].filter( Boolean ) ) ].slice( 0, 3 );
		return el( Fragment, null,
			el( TextControl, { ...modern, label: labels.words[ 0 ], help: labels.words[ 1 ], value: fields.words ?? '', onChange: set( 'words' ) } ),
			ideas.length ? el( 'div', { className: 'openplug-seo-ideas' }, ideas.map( ( idea ) => el( Button, { key: idea, variant: 'secondary', size: 'small', onClick: () => set( 'words' )( idea ) }, words.grade.words.use.replace( '%s', () => idea ) ) ) ) : null,
			words.ai ? el( Suggest, { what: 'words', set: set( 'words' ) } ) : null
		);
	};

	// Among the settings of the page, always in sight: how it looks in Google, its score with what can be better, its two texts.
	const Short = ( { fields } ) => {
		const { editPost } = useDispatch( 'core/editor' );
		const { shown } = useShown( fields );
		const set = ( name ) => ( value ) => editPost( { openplug_seo: { ...fields, [ name ]: value } } );
		const open = () => {
			const side = window.wp.data.dispatch( 'core/edit-post' ) ?? {};
			side.openGeneralSidebar?.( 'openplug-seo/openplug-seo' );
		};
		return el( Fragment, null,
			el( Result, { shown } ),
			el( Words, { fields, set } ),
			el( Score, { fields, shown, open } ),
			el( TextControl, { ...modern, label: labels.title[ 0 ], help: tools.size( 'title', shown.title ), placeholder: shown.usual.title, value: fields.title, onChange: set( 'title' ) } ),
			words.ai ? el( Suggest, { what: 'title', set: set( 'title' ) } ) : null,
			el( TextareaControl, { ...modern, label: labels.description[ 0 ], help: tools.size( 'description', shown.description ), placeholder: shown.usual.description, rows: 4, value: fields.description, onChange: set( 'description' ) } ),
			words.ai ? el( Suggest, { what: 'description', set: set( 'description' ) } ) : null,
			el( Button, { variant: 'secondary', onClick: open, className: 'openplug-seo-all' }, words.look.all )
		);
	};

	const Fields = ( { fields } ) => {
		const { editPost } = useDispatch( 'core/editor' );
		const { now, shown } = useShown( fields );
		const set = ( name ) => ( value ) => editPost( { openplug_seo: { ...fields, [ name ]: value } } );
		const input = ( Control, name, placeholder, help = labels[ name ][ 1 ], more = {} ) => el( Control, { ...modern, ...more, label: labels[ name ][ 0 ], help, placeholder, value: fields[ name ], onChange: set( name ) } );

		return el( Fragment, null,
			el( PanelBody, { title: words.groups.search.title },
				el( Result, { shown } ),
				input( TextControl, 'title', shown.usual.title, `${ tools.size( 'title', shown.title ) } · ${ labels.title[ 1 ] }` ),
				words.ai ? el( Suggest, { what: 'title', set: set( 'title' ) } ) : null,
				input( TextareaControl, 'description', shown.usual.description, `${ tools.size( 'description', shown.description ) } · ${ labels.description[ 1 ] }`, { rows: 4 } ),
				words.ai ? el( Suggest, { what: 'description', set: set( 'description' ) } ) : null
			),
			el( PanelBody, { title: words.groups.social.title, initialOpen: false },
				words.social ? el( Card, { shown } ) : el( 'p', null, words.off ),
				input( TextControl, 'social_title', shown.title ),
				input( TextareaControl, 'social_description', shown.description, labels.social_description[ 1 ], { rows: 3 } ),
				input( TextControl, 'image', '', labels.image[ 1 ], { type: 'url' } ),
				el( MediaUploadCheck, null, el( MediaUpload, {
					allowedTypes: [ 'image' ],
					onSelect: ( picture ) => set( 'image' )( picture.url ),
					render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, words.choose ),
				} ) ),
				fields.image ? el( Button, { variant: 'tertiary', onClick: () => set( 'image' )( '' ) }, words.remove ) : null
			),
			el( Main, { value: fields.main_category, set: set( 'main_category' ) } ),
			el( About, { value: fields.about, set: set( 'about' ), picture: fields.image || now.featured } ),
			words.asks ? el( Links ) : null,
			el( PanelBody, { title: words.groups.indexing.title, initialOpen: Boolean( fields.noindex || fields.canonical ) },
				// Where all those of its kind are hidden, a page can be shown all the same.
				words.page.choices ? el( SelectControl, { ...modern, label: labels.noindex[ 0 ], value: fields.noindex, options: words.page.choices, onChange: set( 'noindex' ) } ) : el( CheckboxControl, { __nextHasNoMarginBottom: true, label: labels.noindex[ 1 ], checked: fields.noindex === '1', onChange: ( on ) => set( 'noindex' )( on ? '1' : '' ) } ),
				input( TextControl, 'canonical', '', labels.canonical[ 1 ], { type: 'url' } )
			)
		);
	};

	// The category in the path. Only when there is a choice to make.
	const Main = ( { value, set } ) => {
		const terms = useSelect( ( choose ) => {
			const ids = words.tax ? choose( 'core/editor' ).getEditedPostAttribute( words.tax.field ) : null;
			return Array.isArray( ids ) && ids.length > 1 ? choose( 'core' ).getEntityRecords( 'taxonomy', words.tax.name, { include: ids, per_page: 100, _fields: 'id,name' } ) : null;
		}, [] );
		return terms?.length > 1 ? el( PanelBody, { title: words.more.path, initialOpen: Boolean( value ) },
			el( SelectControl, { ...modern, label: words.more.main, help: words.more.main_help, value, options: [ { value: '', label: words.more.first }, ...terms.map( ( term ) => ( { value: String( term.id ), label: window.wp.htmlEntities.decodeEntities( term.name ) } ) ) ], onChange: set } )
		) : null;
	};

	// What the page is about. It is saved as one text, with the kind and the answers.
	const About = ( { value, set, picture } ) => {
		const { type = '', ...answers } = value ? JSON.parse( value ) : {};
		const kind = words.kinds[ type ];
		const save = ( next ) => set( next.type ? JSON.stringify( next ) : '' );
		// The fields that two kinds have in common stay, when the kind changes.
		const missing = kind ? Object.entries( kind.fields ).filter( ( [ name, field ] ) => ( Array.isArray( field.need ) ? field.need[ 1 ].includes( answers[ field.need[ 0 ] ] ?? '' ) : field.need ) && ! answers[ name ]?.length ).map( ( [ , field ] ) => field.label ) : [];
		if ( [ 'Recipe', 'VideoObject' ].includes( type ) && ! picture ) {
			missing.push( words.more.picture );
		}
		const untold = kind ? Object.entries( kind.fields ).filter( ( [ name, field ] ) => field.with && Number( answers[ name ] ) && ! answers[ field.with ]?.length ).map( ( [ , field ] ) => `${ field.label } (${ kind.fields[ field.with ].label })` ) : [];
		const input = ( [ name, field ] ) => {
			const now = answers[ name ] ?? '';
			const change = ( answer ) => save( { type, ...answers, [ name ]: answer } );
			const usual = { ...modern, key: type + name, label: field.label + ( field.need ? ' *' : '' ), help: field.help, onChange: change };
			if ( field.type === 'lines' ) {
				return el( TextareaControl, { ...usual, rows: 6, value: Array.isArray( now ) ? now.join( '\n' ) : now, onChange: ( text ) => change( text.split( '\n' ) ) } );
			}
			if ( field.type === 'select' ) {
				return el( SelectControl, { ...usual, value: now, options: Object.entries( field.options ).map( ( [ option, label ] ) => ( { value: option, label } ) ) } );
			}
			if ( field.type === 'checkbox' ) {
				return el( CheckboxControl, { key: type + name, __nextHasNoMarginBottom: true, label: field.label, help: field.help, checked: now === '1', onChange: ( on ) => change( on ? '1' : '' ) } );
			}
			// A field for date and hour shows nothing when the hour is not there.
			return el( TextControl, { ...usual, value: field.type === 'datetime' && now.length === 10 ? `${ now }T00:00` : now, type: { datetime: 'datetime-local', date: 'date', url: 'url', number: 'number' }[ field.type ] ?? 'text' } );
		};
		return el( PanelBody, { title: words.more.about, initialOpen: Boolean( type ) },
			el( SelectControl, { ...modern, label: words.more.about, help: kind?.help, value: type, options: [ { value: '', label: words.more.ordinary }, ...Object.entries( words.kinds ).map( ( [ name, one ] ) => ( { value: name, label: one.label } ) ) ], onChange: ( next ) => save( { ...answers, type: next } ) } ),
			kind ? el( 'p', { role: 'status', className: missing.length ? 'openplug-seo-missing' : 'openplug-seo-note' }, missing.length ? words.more.missing.replace( '%s', () => missing.join( ', ' ) ) : ( untold.length ? words.more.untold.replace( '%s', () => untold.join( ', ' ) ) : words.more.complete ) ) : null,
			kind ? Object.entries( kind.fields ).map( input ) : null
		);
	};

	// Puts a link on some words, in the first text that has them free.
	const link = ( text, url ) => {
		const { applyFormat, create, toHTMLString } = window.wp.richText;
		const editor = select( 'core/block-editor' );
		const visit = ( blocks ) => blocks.some( ( block ) => {
			if ( [ 'core/paragraph', 'core/list-item' ].includes( block.name ) ) {
				const value = create( { html: String( block.attributes.content ?? '' ) } );
				for ( let start = value.text.indexOf( text ); start !== -1; start = value.text.indexOf( text, start + 1 ) ) {
					const free = value.formats.slice( start, start + text.length ).every( ( formats ) => ! formats?.some( ( format ) => format.type === 'core/link' ) );
					const whole = ! /[\p{L}\p{N}]/u.test( ( value.text[ start - 1 ] ?? '' ) + ( value.text[ start + text.length ] ?? '' ) );
					if ( free && whole ) {
						const linked = applyFormat( value, { type: 'core/link', attributes: { url } }, start, start + text.length );
						window.wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( block.clientId, { content: toHTMLString( { value: linked } ) } );
						return true;
					}
				}
			}
			return visit( block.innerBlocks );
		} );
		return visit( editor.getBlocks() );
	};

	const Links = () => {
		const [ state, setState ] = useState( { found: null, said: '' } );
		const [ busy, setBusy ] = useState( false );
		const look = async () => {
			setBusy( true );
			try {
				setState( { said: '', ...await tools.links( words.asks, select( 'core/editor' ).getEditedPostContent() ) } );
			} catch {
				setState( { found: null, said: words.more.failed } );
			}
			setBusy( false );
		};
		const add = ( one ) => {
			const done = link( one.words, one.address );
			setState( { ...state, said: done ? words.more.added : words.more.not_added, found: done ? state.found.filter( ( other ) => other !== one ) : state.found } );
		};
		return el( PanelBody, { title: words.more.links, initialOpen: false },
			el( 'p', null, words.more.links_help ),
			el( Button, { variant: 'secondary', onClick: look, isBusy: busy, disabled: busy }, busy ? words.more.looking : words.more.look ),
			el( 'div', { role: 'status' },
				state.said ? el( 'p', null, state.said ) : null,
				state.here ? el( 'p', null, state.here ) : null,
				state.found && ! state.found.length && ! state.said ? el( 'p', null, words.more.nothing ) : null
			),
			( state.found ?? [] ).map( ( one ) => el( 'div', { key: one.id, className: 'openplug-seo-suggested' },
				el( 'p', null, tools.told( words.more.found, one ) ),
				el( Button, { variant: 'secondary', size: 'small', onClick: () => add( one ) }, words.more.add ), ' ',
				el( 'a', { href: one.address, target: '_blank', rel: 'noreferrer' }, one.name )
			) )
		);
	};

	const PANEL = 'openplug-seo/openplug-seo-page';
	const Panel = () => {
		const fields = useSelect( ( choose ) => choose( 'core/editor' ).getEditedPostAttribute( 'openplug_seo' ), [] );
		// Open the first time: who does not know it is there would not look for it. Then it stays as one leaves it.
		useEffect( () => {
			const { isEditorPanelOpened } = select( 'core/editor' );
			try {
				if ( isEditorPanelOpened && ! window.localStorage.getItem( PANEL ) ) {
					window.localStorage.setItem( PANEL, '1' );
					if ( ! isEditorPanelOpened( PANEL ) ) {
						window.wp.data.dispatch( 'core/editor' ).toggleEditorPanelOpened( PANEL );
					}
				}
			} catch {
				// A browser that keeps nothing: the panel is there, closed.
			}
		}, [] );
		return fields && words.page ? el( Fragment, null,
			el( PluginDocumentSettingPanel, { name: 'openplug-seo-page', title: words.look.name, className: 'openplug-seo-panel' }, el( Short, { fields } ) ),
			el( PluginSidebarMoreMenuItem, { target: 'openplug-seo', icon: 'search' }, words.name ),
			el( PluginSidebar, { name: 'openplug-seo', title: words.name, icon: 'search', className: 'openplug-seo-panel' }, el( Fields, { fields } ) )
		) : null;
	};

	window.wp.plugins.registerPlugin( 'openplug-seo', { render: Panel } );
} )();
