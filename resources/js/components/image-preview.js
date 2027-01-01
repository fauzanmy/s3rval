/**
 * Removes an image preview that cannot be loaded, so that the file icon behind it shows (see media.css):
 *
 *   <span class="media-thumb"><img src="…" alt="" data-preview><svg class="icon">…</svg></span>
 */
const SELECTOR = 'img[data-preview]';

// Error events do not bubble, so this listens in the capture phase
document.addEventListener('error', (event) => {
	if (event.target instanceof Element && event.target.matches(SELECTOR)) event.target.remove();
}, true);

// Images that already failed before this script ran
document.querySelectorAll(SELECTOR).forEach((image) => {
	if (image.complete && image.naturalWidth === 0) image.remove();
});
