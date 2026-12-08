/* Statistics storage is independent of quiz progress; failures never block the player. */
window.qbpCreateStats = function(quiz, questions, progressStorageEnabled) {
	const config = quiz.querySelector('.qbp-quiz__stats-config');
	const key = 'qbp_stats_u' + (quiz.dataset.userId || '0') + '_q' + quiz.dataset.quizId;
	if (!config) { try { window.localStorage.removeItem(key); } catch (error) { /* Optional. */ } return null; }
	if (Date.now() > Number(config.dataset.cacheUntil) * 1000) { return null; }
	if (!window.fetch || !window.crypto || !window.crypto.getRandomValues) { return null; }
	const endpoint = config.dataset.endpoint;
	const batchSize = Math.min(10, Math.max(2, Number(config.dataset.batchSize) || 5));
	let state = null;
	let sending = false;
	let timer = null;
	let forceFlush = false;
	let blocked = false;
	const pendingAttempts = [];
	function uuid() {
		const bytes = new Uint8Array(16);
		window.crypto.getRandomValues(bytes);
		bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
		const hex = Array.from(bytes, function(b) { return b.toString(16).padStart(2, '0'); }).join('');
		return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
	}
	function save() {
		if (!progressStorageEnabled || !state) { return; }
		try {
			const progress = window.localStorage.getItem('qbp_progress_u' + (quiz.dataset.userId || '0') + '_q' + quiz.dataset.quizId);
			state.progressUpdatedAt = progress ? JSON.parse(progress).updatedAt : null;
			window.localStorage.setItem(key, JSON.stringify(state));
		} catch (error) { /* Optional. */ }
	}
	function load() {
		if (!progressStorageEnabled) { return null; }
		try {
			const value = JSON.parse(window.localStorage.getItem(key));
			const progressKey = 'qbp_progress_u' + (quiz.dataset.userId || '0') + '_q' + quiz.dataset.quizId;
			const raw = window.localStorage.getItem(progressKey);
			const progress = raw ? JSON.parse(raw) : null;
			if (progress && value && Number.isFinite(value.progressUpdatedAt) && Math.abs(progress.updatedAt - value.progressUpdatedAt) < 120000 && value.epoch === config.dataset.epoch && value.fingerprint === quiz.dataset.quizFingerprint && typeof value.attempt === 'string' && typeof value.snapshot === 'string' && Array.isArray(value.queue) && value.queue.length <= 502 && Array.isArray(value.answered)) { return value; }
			window.localStorage.removeItem(key);
		} catch (error) { /* Optional. */ }
		return null;
	}
	function fresh() { return { epoch: config.dataset.epoch, fingerprint: quiz.dataset.quizFingerprint, snapshot: config.dataset.snapshot, attempt: uuid(), queue: [], answered: [], started: false, completed: false }; }
	function selected(question) { return Array.from(question.querySelectorAll('.qbp-answer input:checked')).map(function(input) { return input.value; }); }
	function event(type) { return { id: uuid(), type: type, time: Date.now() }; }
	function flush(force) {
		if (force) { forceFlush = true; }
		const current = pendingAttempts.length ? pendingAttempts[0] : state;
		if (!current || sending || !current.queue.length) { return; }
		forceFlush = false;
		const items = current.queue.slice(0, 10);
		sending = true;
		let succeeded = false;
		window.fetch(endpoint, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ snapshot: current.snapshot, attempt: current.attempt, events: items }), keepalive: true }).then(function(response) {
			if (response.status === 403 || response.status === 400 || response.status === 413) {
				blocked = true;
				current.queue = []; if (state === current) { save(); } return null;
			}
			if (!response.ok) { throw new Error('Statistics temporarily unavailable'); }
			return response.json();
		}).then(function(result) {
			if (result && Array.isArray(result.accepted)) { succeeded = result.accepted.length > 0; current.queue = current.queue.filter(function(item) { return !result.accepted.includes(item.id); }); if (state === current) { save(); } }
		}).catch(function() { /* Retry in the background; do not affect the quiz. */ }).finally(function() {
			sending = false;
			if (pendingAttempts[0] === current && !current.queue.length) { pendingAttempts.shift(); }
			const pending = pendingAttempts.length || (state && state.queue.length);
			if (pending && (pendingAttempts.length || forceFlush || !succeeded)) { clearTimeout(timer); timer = setTimeout(function() { flush(true); }, succeeded ? 0 : 30000); }
		});
	}
	state = load();
	if (state && state.queue.length) { timer = setTimeout(function() { flush(true); }, 0); }
	document.addEventListener('visibilitychange', function() { if (document.visibilityState === 'hidden') { flush(true); } });
	return {
		answer: function(question) {
			try {
				if (blocked) { return; }
				if (!state) { state = fresh(); }
				const id = question.dataset.questionId;
				if (state.answered.includes(id)) { return; }
				const first = !state.started;
				if (first) { state.queue.push(event('quiz_started')); state.started = true; }
				const answer = event('question_answered'); answer.question = id; answer.selected = selected(question);
				state.queue.push(answer); state.answered.push(id); save();
				const allAnswered = questions.every(function(q) { return q.dataset.answered === '1'; });
				const queuedAnswers = state.queue.filter(function(item) { return item.type === 'question_answered'; }).length;
				if (first || allAnswered || config.dataset.mode === 'answer' || queuedAnswers >= batchSize) { flush(true); }
			} catch (error) { /* Stats must not interrupt the player. */ }
		},
		complete: function() {
			try {
				if (blocked) { return; }
				if (!state) { state = fresh(); }
				if (state.completed) { return; }
				const done = event('quiz_completed'); done.answers = {};
				questions.forEach(function(q) { done.answers[q.dataset.questionId] = selected(q); });
				state.queue.push(done); state.completed = true; save(); flush(true);
			} catch (error) { /* Stats must not interrupt the player. */ }
		},
		reset: function() {
			try { if (state && state.queue.length) { pendingAttempts.push(state); } state = null; flush(true); if (progressStorageEnabled) { window.localStorage.removeItem(key); } } catch (error) { /* Optional. */ }
		}
	};
};