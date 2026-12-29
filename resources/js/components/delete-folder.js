/**
 * Deletes the folder of form[data-delete-folder] in stages.
 * Each request deletes at most 1000 objects, so large folders do not run into PHP's time limit.
 */
const FAILED = 'The folder could not be deleted completely. Reload the page and try again.';

async function remove(form) {
	const status = form.querySelector('[data-delete-status]');
	const submit = form.querySelector('[type="submit"]');
	const data = new FormData(form);
	let total = 0;

	submit.disabled = true;
	form.dataset.busy = '';
	status.className = 'mt-3 text-sm text-secondary';
	status.textContent = 'Deleting…';

	try {
		for (;;) {
			const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
			const result = await response.json().catch(() => ({}));
			if (!response.ok) throw new Error(result.message || FAILED);

			if (result.done) {
				window.location.assign(result.redirect);
				return;
			}

			total += result.deleted;
			if (result.failed > 0) {
				throw new Error(`The provider refused to delete ${result.failed} objects, e.g. ${result.examples.join(', ')}.`);
			}
			status.textContent = `Deleting… ${total} objects deleted so far.`;
		}
	} catch (error) {
		status.className = 'mt-3 text-sm break-words text-danger';
		status.textContent = `${error.message} ${total} objects were deleted.`;
		submit.disabled = false;
		delete form.dataset.busy;
	}
}

// Messages about a previous folder must not remain when the modal is opened for another folder
document.addEventListener('click', (event) => {
	if (!event.target.closest('[data-fill][data-target="delete-folder-modal"]')) return;

	const form = document.querySelector('form[data-delete-folder]');
	if (form && !('busy' in form.dataset)) form.querySelector('[data-delete-status]').textContent = '';
});

document.addEventListener('submit', (event) => {
	const form = event.target.closest('form[data-delete-folder]');
	if (!form) return;

	event.preventDefault();
	if (!('busy' in form.dataset)) remove(form);
});
