/**
 * Copies the public URL of a file:
 *
 *   <button type="button" data-copy-url="/files/url?key=photo.jpg">Copy URL</button>
 *
 * The server checks the access status when the button is clicked, so the URL of a private file is never copied.
 * Server response: 200 {"url": "...", "message": "..."} or another status with {"message": "..."}.
 */
import { showToast } from './toast.js';

const FAILED = 'Could not get the URL. Reload the page and try again.';

async function copy(text) {
	if (navigator.clipboard) {
		await navigator.clipboard.writeText(text);
		return;
	}

	// The Clipboard API is not available over plain HTTP, e.g. on an internal server
	const field = document.createElement('textarea');
	field.value = text;
	field.readOnly = true;
	field.className = 'sr-only';
	const focused = document.activeElement;
	document.body.append(field);
	field.select();
	const copied = document.execCommand('copy');
	field.remove();
	focused?.focus();
	if (!copied) throw new Error('Copy was blocked');
}

document.addEventListener('click', async (event) => {
	const button = event.target.closest('[data-copy-url]');
	if (!button || button.getAttribute('aria-busy') === 'true') return;

	button.setAttribute('aria-busy', 'true');
	try {
		const response = await fetch(button.dataset.copyUrl, { headers: { Accept: 'application/json' } });
		const data = await response.json();

		if (!response.ok || !data.url) {
			showToast(data.message || FAILED, 'warning');
			return;
		}

		try {
			await copy(data.url);
			showToast(data.message || 'URL copied.', 'success');
		} catch {
			showToast(`Copy this URL: ${data.url}`, 'info');
		}
	} catch {
		showToast(FAILED, 'danger');
	} finally {
		button.removeAttribute('aria-busy');
	}
});
