document.addEventListener('DOMContentLoaded', function() {
	const enabled = document.getElementById('qbp-stats-enabled');
	const mode = document.getElementById('qbp-stats-mode');
	const batch = document.getElementById('qbp-stats-batch');
	const cleanup = document.getElementById('qbp-stats-cleanup');
	const retention = document.getElementById('qbp-stats-retention');
	if (!enabled || !mode || !batch || !cleanup || !retention) { return; }
	function sync() {
		mode.disabled = !enabled.checked;
		batch.disabled = !enabled.checked || mode.value !== 'batch';
		batch.required = !batch.disabled;
		retention.disabled = !cleanup.checked;
		retention.required = !retention.disabled;
	}
	enabled.addEventListener('change', sync);
	mode.addEventListener('change', sync);
	cleanup.addEventListener('change', sync);
	sync();
});