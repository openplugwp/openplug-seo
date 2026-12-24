/**
 * Runs a long job in short steps and shows how far it is.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/shared/progress.js, not the copies.
 */
document.querySelectorAll( '[data-openplug-job]' ).forEach( ( box ) => {
	const bar = box.querySelector( 'progress' );
	const text = box.querySelector( '[role="status"]' );
	const data = JSON.parse( box.dataset.openplugJob );
	let failures = 0;

	const step = async () => {
		try {
			const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: data.action, _ajax_nonce: data.nonce } ) } );
			const answer = await response.json();
			failures = 0;
			box.hidden = false;
			bar.value = answer.data.progress;
			text.textContent = answer.data.message;
			if ( ! answer.success || answer.data.done ) {
				if ( answer.data.done ) {
					window.location.href = data.back;
				}
				return;
			}
			setTimeout( step, 300 );
		} catch ( error ) {
			// A slow server may drop one step: the next one goes on from the same point.
			failures++;
			if ( failures < 6 ) {
				setTimeout( step, 3000 * failures );
			} else {
				text.textContent = data.stopped;
			}
		}
	};

	const button = document.querySelector( data.button );
	if ( button ) {
		button.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			button.disabled = true;
			box.hidden = false;
			step();
		} );
	} else {
		step();
	}
} );
