/**
 * Sends the files of form[data-upload] one by one, with progress per file.
 * Files larger than data-part-size are split and sent in parts, so PHP's limits do not apply to them.
 * The file rows are created by dropzone.js.
 */
import { setFiles } from './dropzone.js';
import { toastAfterReload } from './toast.js';

const PART_ATTEMPTS = 3;

let uploading = false;
/** Unfinished upload in parts: { url, fields } to cancel it. */
let pending = null;

/** Sends one POST. Errors carry the HTTP status, or 0 if the connection was lost. */
function post(url, fields, onProgress) {
	const data = new FormData();
	Object.entries(fields).forEach(([name, value]) => data.append(name, value));

	return new Promise((resolve, reject) => {
		const fail = (message, status) => reject(Object.assign(new Error(message), { status }));
		const request = new XMLHttpRequest();
		request.open('POST', url);
		request.setRequestHeader('Accept', 'application/json');
		request.responseType = 'json';
		request.upload.addEventListener('progress', (event) => {
			if (event.lengthComputable && event.total > 0) onProgress?.(event.loaded / event.total);
		});
		request.addEventListener('load', () => {
			if (request.status === 201 && request.response) resolve(request.response);
			else fail(request.response?.message || 'The server did not accept this file.', request.status);
		});
		request.addEventListener('error', () => fail('The connection was lost. Try again.', 0));
		request.send(data);
	});
}

/** Network or provider failures are retried; refusals (4xx) are not. */
async function postPart(url, fields, onProgress) {
	for (let attempt = 1; ; attempt++) {
		try {
			return await post(url, fields, onProgress);
		} catch (error) {
			if (attempt === PART_ATTEMPTS || (error.status > 0 && error.status < 500)) throw error;
			await new Promise((resolve) => { setTimeout(resolve, attempt * 2000); });
		}
	}
}

/** Discards the parts already sent. sendBeacon still goes out while the page is being closed. */
function cancelPending() {
	if (!pending) return;

	const data = new FormData();
	Object.entries(pending.fields).forEach(([name, value]) => data.append(name, value));
	navigator.sendBeacon(pending.url, data);
	pending = null;
}

async function sendInParts(form, file, partSize, onProgress) {
	const target = { _token: form.elements._token.value, path: form.elements.path.value, name: file.name };
	const { upload } = await post(`${form.action}/start`, { ...target, size: file.size });
	const fields = { ...target, upload };
	pending = { url: `${form.action}/cancel`, fields };

	try {
		for (let start = 0, part = 1; start < file.size; start += partSize, part++) {
			const blob = file.slice(start, start + partSize);
			await postPart(`${form.action}/part`, { ...fields, part, file: blob }, (sent) => {
				onProgress(Math.floor(((start + sent * blob.size) / file.size) * 100));
			});
		}
		await post(`${form.action}/finish`, { ...fields, size: file.size });
		pending = null;
	} catch (error) {
		cancelPending();
		throw error;
	}
}

function send(form, file, onProgress) {
	const partSize = Number(form.dataset.partSize);
	if (partSize > 0 && file.size > partSize) return sendInParts(form, file, partSize, onProgress);

	const fields = { _token: form.elements._token.value, path: form.elements.path.value, file };
	return post(form.action, fields, (sent) => onProgress(Math.round(sent * 100)));
}

function setBadge(row, type, text) {
	const badge = row.querySelector('.badge');
	badge.className = `badge ${type}`;
	badge.textContent = text;
}

function addProgress(row, name) {
	const track = document.createElement('div');
	track.className = 'progress progress-sm';
	track.setAttribute('role', 'progressbar');
	track.setAttribute('aria-label', `Uploading ${name}`);
	track.setAttribute('aria-valuemin', '0');
	track.setAttribute('aria-valuemax', '100');

	const bar = document.createElement('div');
	bar.className = 'progress-bar';
	bar.style.width = '0%';
	track.append(bar);
	row.querySelector('.file-body').append(track);

	return (percent) => {
		bar.style.width = `${percent}%`;
		track.setAttribute('aria-valuenow', String(percent));
		// 100% means it has reached the server; the server is still passing it on to the storage
		setBadge(row, 'badge-primary', percent < 100 ? `${percent}%` : 'Saving…');
	};
}

async function upload(form) {
	const input = form.querySelector('input[type="file"]');
	const list = form.querySelector('[data-dropzone-list]');
	const status = form.querySelector('[data-upload-status]');
	const submit = form.querySelector('[type="submit"]');
	const files = Array.from(input.files);
	const rows = Array.from(list.children);
	const failures = [];

	uploading = true;
	submit.disabled = true;
	input.disabled = true;
	list.querySelectorAll('[data-dropzone-remove]').forEach((button) => { button.disabled = true; });

	for (const [index, file] of files.entries()) {
		status.textContent = `Uploading file ${index + 1} of ${files.length}.`;
		const onProgress = addProgress(rows[index], file.name);
		onProgress(0);

		try {
			await send(form, file, onProgress);
			setBadge(rows[index], 'badge-success', 'Uploaded');
		} catch (error) {
			setBadge(rows[index], 'badge-danger', 'Failed');
			failures.push({ file, message: error.message });
		}
	}

	uploading = false;
	const uploaded = files.length - failures.length;
	const summary = `${uploaded} ${uploaded === 1 ? 'file' : 'files'} uploaded.`;

	if (failures.length === 0) {
		toastAfterReload(summary);
		window.location.reload();
		return;
	}

	// Only the failed files stay selected, so pressing Upload again retries just those
	submit.disabled = false;
	input.disabled = false;
	setFiles(input, failures.map(({ file }) => file));
	Array.from(list.children).forEach((row, index) => {
		setBadge(row, 'badge-danger', 'Failed');
		const reason = document.createElement('p');
		reason.className = 'text-xs text-danger';
		reason.textContent = failures[index].message;
		row.querySelector('.file-body').append(reason);
	});

	status.textContent = `${summary} ${failures.length} failed. `;
	if (uploaded > 0) {
		const link = document.createElement('a');
		link.className = 'font-medium text-link hover:underline';
		link.href = window.location.href;
		link.textContent = 'Refresh the file list';
		status.append(link);
	}
}

document.addEventListener('submit', (event) => {
	const form = event.target.closest('form[data-upload]');
	if (!form) return;

	event.preventDefault();
	if (!uploading) upload(form);
});

// The browser's own warning if the page is closed during an upload
window.addEventListener('beforeunload', (event) => {
	if (uploading) event.preventDefault();
});
window.addEventListener('pagehide', cancelPending);
