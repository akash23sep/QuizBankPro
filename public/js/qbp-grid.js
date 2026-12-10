document.addEventListener('DOMContentLoaded', function() {
	function sameOrder(ids, expected) {
		return Array.isArray(ids) && ids.length === expected.length && new Set(ids).size === expected.length && ids.every(function(id) { return typeof id === 'string' && expected.includes(id); });
	}
	function threshold(value) { return /^(?:[0-9]|[1-9][0-9]|100)$/.test(String(value)); }
	function read(key) { try { return window.localStorage.getItem(key); } catch (error) { return null; } }
	function initCard(card) {
		const grid = card.closest('.qbp-grid');
		if (!grid || grid.dataset.storageEnabled !== '1') { return; }
		const showProgress = grid.dataset.showProgress === '1';
		const showBadges = grid.dataset.showBadges === '1';
		const retentionDays = Number(grid.dataset.retentionDays);
		const maxAge = (Number.isInteger(retentionDays) && retentionDays >= 1 && retentionDays <= 100 ? retentionDays : 30) * 24 * 60 * 60 * 1000;
		let quiz;
		try { quiz = JSON.parse(card.dataset.quiz); } catch (error) { return; }
		const key = 'qbp_progress_u' + (card.dataset.userId || '0') + '_q' + card.dataset.quizId;
		const status = card.querySelector('.qbp-grid-card__status');
		const progress = card.querySelector('.qbp-grid-card__progress');
		const segments = card.querySelector('.qbp-grid-card__segments');
		const stateLabel = card.querySelector('.qbp-grid-card__state-label');
		const ctaLabel = card.querySelector('.qbp-grid-card__cta-label');
		const questions = quiz.questions;
		const byId = new Map(questions.map(function(q) { return [q.id, q]; }));
		function refresh() {
			status.hidden = true;
			progress.hidden = true;
			stateLabel.hidden = false;
			stateLabel.textContent = card.dataset.notStarted;
			ctaLabel.textContent = card.dataset.start;
			segments.replaceChildren();
			let saved;
			try { saved = JSON.parse(read(key)); } catch (error) { return; }
			if (!saved || typeof saved !== 'object' || Array.isArray(saved) || (saved.version !== 1 && saved.version !== 2) ||
				(saved.fingerprint !== quiz.fingerprint && !(saved.version === 1 && saved.fingerprint === quiz.legacy)) ||
				!Number.isSafeInteger(saved.currentIndex) || (saved.currentQuestionId !== null && typeof saved.currentQuestionId !== 'string') ||
				typeof saved.isCompleted !== 'boolean' || !Number.isFinite(saved.updatedAt) || saved.updatedAt <= 0 ||
				saved.updatedAt > Date.now() + 5 * 60 * 1000 || Date.now() - saved.updatedAt > maxAge ||
				!saved.answers || typeof saved.answers !== 'object' || Array.isArray(saved.answers) ||
				!Object.keys(saved.answers).every(function(id) { const answer = saved.answers[id]; return answer && typeof answer === 'object' && !Array.isArray(answer) && Array.isArray(answer.selected) && answer.selected.every(function(value) { return typeof value === 'string'; }) && typeof answer.checked === 'boolean'; }) ||
				(saved.visitedQuestionIds !== undefined && (!Array.isArray(saved.visitedQuestionIds) || !saved.visitedQuestionIds.every(function(id) { return typeof id === 'string'; })))) { return; }
			const currentVersion = read(key + '_version');
			if (currentVersion && currentVersion !== quiz.fingerprint && !(saved.version === 1 && currentVersion === quiz.legacy)) { return; }
			if (saved.version === 2 && (typeof saved.completedAttempt !== 'boolean' || !sameOrder(saved.questionOrder, questions.map(function(q) { return q.id; })) || !saved.answerOrder || typeof saved.answerOrder !== 'object' || Array.isArray(saved.answerOrder) || !questions.every(function(q) { return sameOrder(saved.answerOrder[q.id], q.answers.map(function(a) { return a.id; })); }))) { return; }
			const order = saved.version === 2 ? saved.questionOrder : questions.map(function(q) { return q.id; });
			const results = new Map();
			order.forEach(function(id) {
				const q = byId.get(id);
				const answer = Object.prototype.hasOwnProperty.call(saved.answers, id) ? saved.answers[id] : null;
				let result = '';
				if (answer) {
					const chosen = new Set(answer.selected);
					const matched = q.answers.filter(function(a) { return chosen.has(a.id); });
					const correctCount = q.answers.filter(function(a) { return a.correct; }).length;
					const autoReady = quiz.autoCheck && matched.length >= (q.multi ? correctCount : 1);
					if (matched.length === chosen.size && matched.length > 0 && (answer.checked || autoReady)) {
						result = matched.length === correctCount && matched.every(function(a) { return a.correct; }) ? 'correct' : 'wrong';
					}
				}
				results.set(id, result);
				const segment = document.createElement('span');
				segment.className = 'qbp-grid-card__segment' + (result ? ' is-' + result : '');
				segments.appendChild(segment);
			});
			const answered = Array.from(results.values()).filter(Boolean).length;
			const completed = (saved.isCompleted || (saved.version === 2 && saved.completedAttempt)) && answered === questions.length;
			let verdict = 'in-progress';
			if (completed) {
				verdict = 'completed';
				if (quiz.scored === 1 && quiz.mode === 'overall') {
					const correct = Array.from(results.values()).filter(function(result) { return result === 'correct'; }).length;
					verdict = threshold(quiz.threshold) ? (Math.floor(correct * 100 / questions.length) >= Number(quiz.threshold) ? 'passed' : 'failed') : 'unavailable';
				} else if (quiz.scored === 1 && quiz.mode === 'per_section') {
					const sections = new Map(quiz.sections.map(function(section) { return [section.id, section]; }));
					let incomplete = questions.some(function(q) { return !sections.has(q.section); });
					let count = 0;
					let passed = true;
					quiz.sections.forEach(function(section) {
						if (section.scored !== 1) { return; }
						count++;
						const members = questions.filter(function(q) { return q.section === section.id; });
						if (!members.length || !threshold(section.threshold)) { incomplete = true; return; }
						const correct = members.filter(function(q) { return results.get(q.id) === 'correct'; }).length;
						passed = passed && Math.floor(correct * 100 / members.length) >= Number(section.threshold);
					});
					verdict = incomplete || !count ? 'unavailable' : (passed ? 'passed' : 'failed');
				} else if (quiz.scored === 1) { verdict = 'unavailable'; }
			}
			status.className = 'qbp-grid-card__status is-' + verdict;
			status.querySelector('.qbp-grid-card__status-label').textContent = verdict === 'in-progress' ? card.dataset.inProgress : card.dataset[verdict];
			ctaLabel.textContent = verdict === 'in-progress' ? card.dataset.continue : (verdict === 'failed' ? card.dataset.tryAgain : card.dataset.retake);
			stateLabel.textContent = verdict === 'in-progress' ? card.dataset.inProgress : card.dataset[verdict];
			stateLabel.hidden = showProgress;
			card.querySelector('.qbp-grid-card__progress-label').textContent = card.dataset.progressFormat.replace('%1$d', answered).replace('%2$d', questions.length);
			status.hidden = !showBadges;
			progress.hidden = !showProgress;
		}
		window.addEventListener('storage', function(event) {
			try { if (event.storageArea !== window.localStorage) { return; } } catch (error) { return; }
			if (event.key === key || event.key === key + '_version' || event.key === null) { refresh(); }
		});
		window.addEventListener('qbp-progress-change', function(event) { if (event.detail && (event.detail.key === key || event.detail.key === key + '_version')) { refresh(); } });
		document.addEventListener('visibilitychange', function() { if (document.visibilityState === 'visible') { refresh(); } });
		refresh();
	}
	document.querySelectorAll('.qbp-grid-card').forEach(initCard);
});