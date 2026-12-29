/** Short message in the corner of the screen. Its container is #toast in layouts/app.php. */
const CLASSES = {
	success: 'alert-success',
	warning: 'alert-warning',
	danger: 'alert-danger',
	info: 'alert-info',
};

let timer;

export function showToast(message, type = 'info') {
	const container = document.getElementById('toast');
	if (!container) return;

	const text = document.createElement('p');
	text.className = 'alert-body break-words';
	text.textContent = message;

	const alert = document.createElement('div');
	alert.className = `alert shadow-lg ${CLASSES[type] ?? CLASSES.info}`;
	alert.append(text);
	container.replaceChildren(alert);

	clearTimeout(timer);
	timer = setTimeout(() => container.replaceChildren(), type === 'success' ? 3000 : 8000);
}

const PENDING = 's3rval.toast';

/** Shows a success message after the next page has loaded. */
export function toastAfterReload(message) {
	sessionStorage.setItem(PENDING, message);
}

const pending = sessionStorage.getItem(PENDING);
if (pending) {
	sessionStorage.removeItem(PENDING);
	showToast(pending, 'success');
}
