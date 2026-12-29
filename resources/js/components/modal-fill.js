/**
 * Fills a shared modal with data from the button that opened it.
 *
 *   <button class="toggle-button" data-target="rename-modal" data-fill='{"key":"a/b.txt","name":"b.txt"}'>
 *   <input type="hidden" name="key" data-fill-value="key">
 *   <strong data-fill-text="name"></strong>
 */
document.addEventListener('click', (event) => {
	const button = event.target.closest('[data-fill]');
	const modal = button && document.getElementById(button.dataset.target);
	if (!modal) return;

	const data = JSON.parse(button.dataset.fill);

	modal.querySelectorAll('[data-fill-value]').forEach((input) => {
		input.value = data[input.dataset.fillValue] ?? '';
	});
	modal.querySelectorAll('[data-fill-text]').forEach((element) => {
		element.textContent = data[element.dataset.fillText] ?? '';
	});
});
