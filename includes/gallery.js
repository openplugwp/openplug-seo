/**
 * The list of pictures: with a text written, Tab goes straight to the next one. Everything is saved without
 * this file too.
 */
( () => {
	const form = document.querySelector( '.openplug-seo-pictures' );
	const bar = form.querySelector( '.openplug-save' );
	const note = form.querySelector( '.openplug-unsaved' );
	const before = () => new URLSearchParams( new FormData( form ) ).toString();
	const saved = before();
	let leaving = false;

	const refresh = () => {
		const changed = before() !== saved;
		bar.classList.toggle( 'is-needed', changed );
		const text = changed ? form.dataset.unsaved : '';
		if ( note.textContent !== text ) {
			note.textContent = text;
		}
	};
	form.querySelectorAll( '.openplug-seo-picture' ).forEach( ( card ) => {
		const field = card.querySelector( 'input[type="text"]' );
		const mark = card.querySelector( 'input[type="checkbox"]' );
		const idea = card.querySelector( '[data-idea]' );
		if ( ! field ) {
			return;
		}
		const update = () => {
			const written = field.value.trim() !== '';
			mark.disabled = written; // One or the other. And Tab goes past it.
			mark.checked = mark.checked && ! written;
			field.disabled = mark.checked;
			if ( idea ) {
				idea.hidden = written || mark.checked;
			}
			card.classList.toggle( 'is-done', written || mark.checked );
			refresh();
		};
		field.addEventListener( 'input', update );
		mark.addEventListener( 'change', update );
		idea?.addEventListener( 'click', () => {
			field.value = idea.dataset.idea;
			field.focus();
			update();
		} );
		update(); // The browser may have kept what was written before a reload.
	} );
	form.addEventListener( 'change', refresh );
	form.addEventListener( 'submit', () => {
		leaving = true;
	} );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( ! leaving && before() !== saved ) {
			event.preventDefault();
		}
	} );
	const first = form.querySelector( 'input[type="text"]' );
	if ( first && ! window.location.hash && ! document.querySelector( '.notice-error' ) ) {
		first.focus( { preventScroll: true } );
	}
} )();
