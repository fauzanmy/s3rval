/**
 * Prevents regular forms from being sent twice, e.g. by a double click while renaming a large file.
 * Forms sent through JavaScript manage their own buttons and have already called preventDefault.
 */
document.addEventListener('submit', (event) => {
	const form = event.target;
	if (event.defaultPrevented || form.method !== 'post') return;

	form.querySelectorAll('[type="submit"]').forEach((button) => { button.disabled = true; });
	form.setAttribute('aria-busy', 'true');
});

// A page reopened with the Back button must be usable again
window.addEventListener('pageshow', (event) => {
	if (!event.persisted) return;

	document.querySelectorAll('form[aria-busy]').forEach((form) => {
		form.removeAttribute('aria-busy');
		form.querySelectorAll('[type="submit"]').forEach((button) => { button.disabled = false; });
	});
});
