/**
 * Reads the home page as a visitor does, and says if it has two of something that must be one.
 */
( async () => {
	const notice = document.querySelector( '#openplug-seo-twice' );
	const address = new URL( notice.dataset.home );
	address.searchParams.set( 'openplug-seo', Date.now() ); // Past the page cache, when there is one.
	try {
		const response = await fetch( address, { credentials: 'omit', cache: 'no-store' } );
		const page = new DOMParser().parseFromString( await response.text(), 'text/html' );
		notice.hidden = ! [ 'head > title', 'link[rel="canonical"]', 'meta[name="description"]' ].some( ( one ) => page.querySelectorAll( one ).length > 1 );
	} catch {
		// The site is closed, or at another address: nothing to say.
	}
} )();
