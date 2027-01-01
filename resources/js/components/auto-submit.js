/** Sends the form as soon as a field with data-auto-submit changes, e.g. the page size of the file list. */
document.addEventListener('change', (event) => {
	if (event.target.matches('[data-auto-submit]')) event.target.form.requestSubmit();
});
