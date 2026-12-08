document.addEventListener('DOMContentLoaded', function() {
	function initQuiz(quiz) {
		const body = quiz.querySelector('.qbp-quiz__body');
		if (!body) { return; }
		const questions = Array.from(body.querySelectorAll('.qbp-question'));
		const originalQuestions = questions.slice();
		const originalAnswers = new Map(questions.map(function(q) { return [q.dataset.questionId, Array.from(q.querySelectorAll('.qbp-answer'))]; }));
		const complete = body.querySelector('.qbp-quiz__complete');
		const track = body.querySelector('.qbp-question__progress-track');
		const progressWrap = body.querySelector('.qbp-progress-wrap');
		const restart = body.querySelector('[data-action="restart"]');
		const dialog = body.querySelector('.qbp-restart-dialog');
		const resume = body.querySelector('.qbp-quiz__resume');
		if (!questions.length || !complete || !track || !progressWrap || !restart || !dialog || !resume) { return; }
		const progressLabels = questions.map(function(question) { return question.querySelector('.qbp-question__progress'); });
		const segments = Array.from(track.querySelectorAll('.qbp-question__progress-segment'));
		const grid = progressWrap.querySelector('.qbp-question-grid');
		const gridItems = Array.from(grid.querySelectorAll('.qbp-question-grid__item'));
		const gridToggles = progressLabels.map(function(label) { return label.querySelector('.qbp-question__grid-toggle'); });
		const completeTitle = complete.querySelector('h3').textContent;
		const completeMessage = complete.querySelector('.qbp-quiz__complete-message').textContent;
		const storageKey = 'qbp_progress_u' + (quiz.dataset.userId || '0') + '_q' + (quiz.dataset.quizId || window.location.pathname);
		const versionKey = storageKey + '_version';
		const storageConfig = quiz.querySelector('.qbp-quiz__storage-config');
		const storageEnabled = !!storageConfig && storageConfig.dataset.enabled === '1';
		const fingerprint = quiz.dataset.quizFingerprint;
		const autoCheck = quiz.dataset.showCheckAnswerButton === '0';
		const stats = window.qbpCreateStats ? window.qbpCreateStats(quiz, questions, storageEnabled) : null;
		const retentionDays = storageConfig ? Number(storageConfig.dataset.retentionDays) : 30;
		const maxAge = (Number.isInteger(retentionDays) && retentionDays >= 1 && retentionDays <= 100 ? retentionDays : 30) * 24 * 60 * 60 * 1000;
		let current = 0;
		let visited = new Set();
		let hasProgress = false;
		let versionConflict = false;
		let completedAttempt = false;
		let awaitingResume = false;
		body.hidden = false;

		function shuffle(items) {
			const result = items.slice();
			for (let i = result.length - 1; i > 0; i--) {
				const j = Math.floor(Math.random() * (i + 1));
				[result[i], result[j]] = [result[j], result[i]];
			}
			return result;
		}
		function validOrder(ids, nodes, idFor) {
			const known = new Set(nodes.map(idFor));
			return Array.isArray(ids) && ids.length === nodes.length && known.size === nodes.length && new Set(ids).size === nodes.length && ids.every(function(id) { return typeof id === 'string' && known.has(id); });
		}
		function arrange(saved) {
			const byId = new Map(questions.map(function(question) { return [question.dataset.questionId, question]; }));
			let order;
			if (saved && validOrder(saved.questionOrder, questions, function(q) { return q.dataset.questionId; })) {
				order = saved.questionOrder.map(function(id) { return byId.get(id); });
			} else if (saved || quiz.dataset.questionOrder === 'ordered') {
				order = saved ? questions.slice() : originalQuestions.slice();
			} else if (quiz.dataset.questionOrder === 'section') {
				const groups = new Map();
				questions.forEach(function(q) { const key = q.dataset.sectionId; if (!groups.has(key)) { groups.set(key, []); } groups.get(key).push(q); });
				groups.forEach(function(group, key) { groups.set(key, shuffle(group)); });
				order = questions.map(function(q) { return groups.get(q.dataset.sectionId).pop(); });
			} else { order = shuffle(questions); }
			questions.splice(0, questions.length, ...order);
			progressLabels.splice(0, progressLabels.length, ...questions.map(function(q) { return q.querySelector('.qbp-question__progress'); }));
			gridToggles.splice(0, gridToggles.length, ...progressLabels.map(function(label) { return label.querySelector('.qbp-question__grid-toggle'); }));
			questions.forEach(function(q, index) {
				body.insertBefore(q, complete);
				const format = function(text) { return text.replace('%1$d', index + 1).replace('%2$d', questions.length); };
				q.querySelector('.qbp-question__progress-long').textContent = format(quiz.dataset.progressLong);
				q.querySelector('.qbp-question__progress-short').textContent = format(quiz.dataset.progressShort);
				q.querySelector('[data-action="back"]').disabled = index === 0;
				q.querySelector('[data-action="next"]').textContent = index === questions.length - 1 ? quiz.dataset.finishLabel : quiz.dataset.nextLabel;
				const field = q.querySelector('.qbp-question__answers');
				const answers = saved ? Array.from(field.querySelectorAll('.qbp-answer')) : originalAnswers.get(q.dataset.questionId).slice();
				const idFor = function(answer) { return answer.querySelector('input').value; };
				const savedOrder = saved && saved.answerOrder && saved.answerOrder[q.dataset.questionId];
				const answerMap = new Map(answers.map(function(answer) { return [idFor(answer), answer]; }));
				const orderedAnswers = validOrder(savedOrder, answers, idFor) ? savedOrder.map(function(id) { return answerMap.get(id); }) : (saved || quiz.dataset.shuffleAnswers !== '1' ? answers : shuffle(answers));
				orderedAnswers.forEach(function(answer) { field.appendChild(answer); });
			});
		}

		function readStorage(key) {
			if (!storageEnabled) { return null; }
			try { return window.localStorage.getItem(key); } catch (error) { return null; }
		}
		function writeStorage(key, value) {
			if (!storageEnabled) { return false; }
			try { window.localStorage.setItem(key, value); return true; } catch (error) { return false; }
		}
		function removeStorage(key) {
			if (!storageEnabled) { return; }
			try { window.localStorage.removeItem(key); } catch (error) { /* Storage is optional. */ }
		}
		function notify(key, value) {
			if (!storageEnabled) { return; }
			window.dispatchEvent(new CustomEvent('qbp-progress-change', { detail: { key: key, value: value, source: quiz } }));
		}
		function parseProgress(raw) {
			try {
				const saved = JSON.parse(raw);
				if (!saved || typeof saved !== 'object' || Array.isArray(saved) || (saved.version !== 1 && saved.version !== 2) ||
					typeof saved.fingerprint !== 'string' || !saved.fingerprint ||
					!Number.isSafeInteger(saved.currentIndex) ||
					(saved.currentQuestionId !== null && typeof saved.currentQuestionId !== 'string') ||
					typeof saved.isCompleted !== 'boolean' || !Number.isFinite(saved.updatedAt) ||
					saved.updatedAt <= 0 || saved.updatedAt > Date.now() + 5 * 60 * 1000 ||
					!saved.answers || typeof saved.answers !== 'object' || Array.isArray(saved.answers)) { return null; }
				if (!Object.keys(saved.answers).every(function(id) {
					const answer = saved.answers[id];
					return answer && typeof answer === 'object' && !Array.isArray(answer) &&
						Array.isArray(answer.selected) && answer.selected.every(function(value) { return typeof value === 'string'; }) &&
						typeof answer.checked === 'boolean';
				})) { return null; }
				if (saved.visitedQuestionIds !== undefined && (!Array.isArray(saved.visitedQuestionIds) || !saved.visitedQuestionIds.every(function(id) { return typeof id === 'string'; }))) { return null; }
				if (saved.version === 2 && (typeof saved.completedAttempt !== 'boolean' || !validOrder(saved.questionOrder, questions, function(q) { return q.dataset.questionId; }) || !saved.answerOrder || typeof saved.answerOrder !== 'object' || Array.isArray(saved.answerOrder) || !questions.every(function(q) { return validOrder(saved.answerOrder[q.dataset.questionId], Array.from(q.querySelectorAll('.qbp-answer input')), function(input) { return input.value; }); }))) { return null; }
				return saved;
			} catch (error) { return null; }
		}
		function setGridOpen(open) {
			const hadFocus = !open && grid.contains(document.activeElement);
			if (hadFocus && gridToggles[current]) { gridToggles[current].focus(); }
			gridToggles.forEach(function(toggle) { toggle.setAttribute('aria-expanded', String(open)); });
			grid.classList.toggle('is-open', open);
			grid.setAttribute('aria-hidden', String(!open));
			grid.inert = !open;
			return hadFocus;
		}

		function updateProgress() {
			const restartDisabled = !hasProgress && current === 0 && !body.querySelector('.qbp-answer input:checked');
			restart.setAttribute('aria-disabled', String(restartDisabled));
			restart.tabIndex = restartDisabled ? -1 : 0;
			const answered = questions.filter(function(question) { return question.dataset.answered === '1'; }).length;
			const percent = Math.floor(answered * 100 / questions.length);
			progressLabels.forEach(function(label) { if (label) { label.querySelector('.qbp-question__progress-value').textContent = percent + '%'; } });
			segments.forEach(function(segment, index) {
				const result = questions[index].dataset.result;
				const isAvailable = visited.has(questions[index].dataset.questionId) && questions[index].dataset.answered !== '1';
				segment.classList.toggle('is-correct', result === 'correct');
				segment.classList.toggle('is-wrong', result === 'wrong');
				segment.classList.toggle('is-current', index === current);
				segment.classList.toggle('is-available', isAvailable);
				segment.querySelector('.qbp-question__progress-status').textContent = track.dataset[result || 'unanswered'];
				segment.querySelector('.qbp-question__progress-current').textContent = index === current ? track.dataset.current : (isAvailable ? track.dataset.available : '');
				const item = gridItems[index];
				item.classList.toggle('is-correct', result === 'correct');
				item.classList.toggle('is-wrong', result === 'wrong');
				item.classList.toggle('is-current', index === current);
				item.classList.toggle('is-available', isAvailable);
				item.disabled = !isAvailable && result !== 'correct' && result !== 'wrong';
				item.querySelector('.qbp-question-grid__status').textContent = track.dataset[result || 'unanswered'];
				item.querySelector('.qbp-question-grid__current').textContent = index === current ? track.dataset.current : (isAvailable ? track.dataset.available : '');
				if (index === current) { item.setAttribute('aria-current', 'step'); }
				else { item.removeAttribute('aria-current'); }
			});
			if (current < segments.length) {
				const trackBounds = track.getBoundingClientRect();
				const segmentBounds = segments[current].getBoundingClientRect();
				if (segmentBounds.left < trackBounds.left) {
					track.scrollLeft += segmentBounds.left - trackBounds.left;
				} else if (segmentBounds.right > trackBounds.right) {
					track.scrollLeft += segmentBounds.right - trackBounds.right;
				}
			}
		}
		function formatResult(format, values) {
			return format.replace(/%([123])\$s|%%/g, function(match, number) {
				return number ? values[Number(number) - 1] : '%';
			});
		}
		function validThreshold(value) {
			return /^(?:[0-9]|[1-9][0-9]|100)$/.test(value);
		}
		function renderResults() {
			const icon = complete.querySelector('.qbp-quiz__complete-icon');
			const score = complete.querySelector('.qbp-quiz__score');
			const sectionResults = complete.querySelector('.qbp-quiz__section-results');
			const sectionRows = Array.from(sectionResults.querySelectorAll('.qbp-quiz__section-result'));
			const title = complete.querySelector('h3');
			const message = complete.querySelector('.qbp-quiz__complete-message');
			let verdict = 'neutral';
			score.hidden = true;
			sectionResults.hidden = true;
			if (complete.dataset.isScored === '1' && complete.dataset.scoringMode === 'overall') {
				if (!validThreshold(complete.dataset.passingScore)) {
					verdict = 'incomplete';
				} else {
					const correct = questions.filter(question => question.dataset.result === 'correct').length;
					const percent = Math.floor(correct * 100 / questions.length);
					verdict = percent >= Number(complete.dataset.passingScore) ? 'passed' : 'failed';
					score.textContent = formatResult(complete.dataset.scoreFormat, [percent, correct, questions.length]);
					score.hidden = false;
				}
			} else if (complete.dataset.isScored === '1' && complete.dataset.scoringMode === 'per_section') {
				sectionResults.hidden = false;
				const knownSections = new Set(sectionRows.map(row => row.dataset.sectionId));
				let incomplete = questions.some(question => !knownSections.has(question.dataset.sectionId));
				let scoredSections = 0;
				let allPassed = true;
				sectionRows.forEach(function(row) {
					const members = questions.filter(question => question.dataset.sectionId === row.dataset.sectionId);
					const correct = members.filter(question => question.dataset.result === 'correct').length;
					const percent = members.length ? Math.floor(correct * 100 / members.length) : null;
					const scored = row.dataset.scored === '1';
					const thresholdValid = validThreshold(row.dataset.passingScore);
					const sectionIncomplete = scored && (!members.length || !thresholdValid);
					let status = complete.dataset.notScored;
					if (scored) {
						scoredSections++;
						if (sectionIncomplete) {
							incomplete = true;
							status = complete.dataset.sectionIncomplete;
						} else {
							const passed = percent >= Number(row.dataset.passingScore);
							allPassed = allPassed && passed;
							status = passed ? complete.dataset.passed : complete.dataset.failed;
						}
					}
					row.querySelector('.qbp-quiz__section-status').textContent = status;
					row.querySelector('.qbp-quiz__section-score').textContent = percent === null ? complete.dataset.noQuestions : formatResult(complete.dataset.sectionScoreFormat, [percent, correct, members.length]);
					row.querySelector('.qbp-quiz__section-threshold').textContent = !scored ? '' : (thresholdValid ? formatResult(complete.dataset.thresholdFormat, [row.dataset.passingScore]) : complete.dataset.noThreshold);
				});
				verdict = incomplete || !scoredSections ? 'incomplete' : (allPassed ? 'passed' : 'failed');
			} else if (complete.dataset.isScored === '1') {
				verdict = 'incomplete';
			}
			icon.classList.toggle('is-failed', verdict === 'failed');
			icon.classList.toggle('is-neutral', verdict === 'neutral' || verdict === 'incomplete');
			icon.textContent = verdict === 'passed' ? '\u2713' : (verdict === 'failed' ? '\u2717' : '\u2013');
			title.textContent = verdict === 'passed' ? complete.dataset.passTitle : (verdict === 'failed' ? complete.dataset.failTitle : (verdict === 'incomplete' ? complete.dataset.incompleteTitle : completeTitle));
			message.textContent = verdict === 'passed' ? complete.dataset.passMessage : (verdict === 'failed' ? complete.dataset.failMessage : (verdict === 'incomplete' ? complete.dataset.incompleteMessage : completeMessage));
		}
		function show(index, focusHeading, keepGridOpen) {
			const gridHadFocus = keepGridOpen ? grid.contains(document.activeElement) : setGridOpen(false);
			if (keepGridOpen && gridHadFocus) { document.activeElement.blur(); }
			questions.forEach(function(question, questionIndex) { question.hidden = questionIndex !== index; });
			complete.hidden = index !== questions.length;
			progressWrap.hidden = index === questions.length;
			current = index;
			if (index < questions.length) { visited.add(questions[index].dataset.questionId); }
			if (index === questions.length) { renderResults(); }
			if (index < questions.length) {
				questions[index].querySelector('.qbp-question__instruction-row').appendChild(restart);
				const image = questions[index].querySelector('.qbp-question__image');
				questions[index].insertBefore(progressWrap, image || questions[index].querySelector('.qbp-question__heading'));
			} else { body.insertBefore(progressWrap, complete); }
			updateProgress();
			if (keepGridOpen && gridHadFocus && index < questions.length) {
				gridItems[index].focus({ preventScroll: true });
			} else if (focusHeading || gridHadFocus) {
				const target = index === questions.length ? complete.querySelector('h3') : questions[index].querySelector('.qbp-question__heading');
				if (target) {
					if (index < questions.length && questions[index].querySelector('.qbp-question__image')) {
						track.scrollIntoView({ block: 'start' });
						target.focus({ preventScroll: true });
					} else { target.focus(); }
				}
			}
		}
		function clearQuestions() {
			questions.forEach(function(question) {
				delete question.dataset.answered;
				delete question.dataset.result;
				question.querySelectorAll('.qbp-answer').forEach(function(answer) {
					const input = answer.querySelector('input');
					input.checked = false;
					input.disabled = false;
					answer.classList.remove('is-correct', 'is-wrong');
					answer.querySelectorAll('.qbp-answer__result').forEach(function(result) { result.hidden = true; });
				});
				const explanation = question.querySelector('.qbp-question__explanation');
				if (explanation) { explanation.hidden = true; }
				const feedback = question.querySelector('.qbp-question__feedback-message');
				feedback.textContent = '';
				feedback.classList.remove('is-correct', 'is-wrong');
				question.querySelector('[data-action="check"]').disabled = true;
				question.querySelector('[data-action="next"]').disabled = true;
				const hint = question.querySelector('.qbp-question__hint');
				if (hint) { hint.open = false; }
			});
			const score = complete.querySelector('.qbp-quiz__score');
			score.textContent = '';
			score.hidden = true;
			const icon = complete.querySelector('.qbp-quiz__complete-icon');
			icon.textContent = '\u2013';
			icon.classList.remove('is-failed', 'is-neutral');
			complete.querySelector('.qbp-quiz__section-results').hidden = true;
			complete.querySelector('h3').textContent = completeTitle;
			complete.querySelector('.qbp-quiz__complete-message').textContent = completeMessage;
		}
		function resetQuiz(focusHeading, clearStorage) {
			if (stats) { stats.reset(); }
			clearQuestions();
			visited.clear();
			hasProgress = false;
			completedAttempt = false;
			awaitingResume = false;
			resume.hidden = true;
			arrange(null);
			show(0, focusHeading);
			if (clearStorage && !versionConflict && (!readStorage(versionKey) || readStorage(versionKey) === fingerprint)) {
				removeStorage(storageKey);
				notify(storageKey, null);
			}
		}
		function evaluate(question) {
			const answers = Array.from(question.querySelectorAll('.qbp-answer'));
			const selected = answers.filter(function(answer) { return answer.querySelector('input').checked; });
			if (!selected.length || question.dataset.answered === '1') { return false; }
			const correct = selected.length === Number(question.dataset.correctCount) && selected.every(function(answer) { return answer.dataset.correct === '1'; });
			question.dataset.answered = '1';
			question.dataset.result = correct ? 'correct' : 'wrong';
			question.querySelector('[data-action="check"]').disabled = true;
			answers.forEach(function(answer) {
				const input = answer.querySelector('input');
				if (answer.dataset.correct === '1') {
					answer.classList.add('is-correct');
					answer.querySelector('.qbp-answer__result--correct').hidden = false;
				} else if (input.checked) {
					answer.classList.add('is-wrong');
					answer.querySelector('.qbp-answer__result--wrong').hidden = false;
				}
				input.disabled = true;
			});
			const feedback = question.querySelector('.qbp-question__feedback-message');
			feedback.textContent = correct ? feedback.dataset.success : feedback.dataset.error;
			feedback.classList.add(correct ? 'is-correct' : 'is-wrong');
			const explanation = question.querySelector('.qbp-question__explanation');
			if (explanation) { explanation.hidden = false; }
			question.querySelector('[data-action="next"]').disabled = false;
			return true;
		}
		function readyForAutoCheck(question, selectedCount) {
			const input = question.querySelector('.qbp-answer input');
			const required = input && input.type === 'checkbox' ? Number(question.dataset.correctCount) : 1;
			return autoCheck && Number.isInteger(required) && required > 0 && selectedCount >= required;
		}
		function applyProgress(saved, focusHeading, restoreResults) {
			arrange(saved);
			clearQuestions();
			completedAttempt = saved.version === 2 ? saved.completedAttempt : saved.isCompleted;
			visited = new Set(saved.visitedQuestionIds || []);
			visited.add(questions[0].dataset.questionId);
			questions.forEach(function(question) {
				const answer = Object.prototype.hasOwnProperty.call(saved.answers, question.dataset.questionId) ? saved.answers[question.dataset.questionId] : null;
				if (!answer) { return; }
				visited.add(question.dataset.questionId);
				const inputs = Array.from(question.querySelectorAll('.qbp-answer input'));
				const selected = new Set(answer.selected);
				inputs.forEach(function(input) { input.checked = selected.has(input.value); });
				const matched = inputs.filter(function(input) { return input.checked; }).length;
				question.querySelector('[data-action="check"]').disabled = matched === 0;
				if (matched === selected.size && matched > 0 && (answer.checked || readyForAutoCheck(question, matched))) { evaluate(question); }
			});
			const unanswered = questions.findIndex(function(question) { return question.dataset.answered !== '1'; });
			let index = questions.findIndex(function(question) { return question.dataset.questionId === saved.currentQuestionId; });
			if (index < 0) { index = Math.max(0, Math.min(saved.currentIndex, questions.length - 1)); }
			if (saved.isCompleted || (restoreResults && completedAttempt)) { index = unanswered < 0 ? questions.length : unanswered; }
			if (unanswered >= 0) { completedAttempt = false; }
			hasProgress = true;
			show(index, focusHeading);
		}
		function saveProgress() {
			if (awaitingResume) { return; }
			hasProgress = true;
			updateProgress();
			if (!storageEnabled) { return; }
			if (versionConflict || !fingerprint) { return; }
			const activeVersion = readStorage(versionKey);
			if (activeVersion && activeVersion !== fingerprint) { versionConflict = true; return; }
			const existing = readStorage(storageKey);
			const existingProgress = existing && parseProgress(existing);
			if (existingProgress && existingProgress.fingerprint !== fingerprint) { versionConflict = true; return; }
			const answers = Object.create(null);
			const answerOrder = Object.create(null);
			questions.forEach(function(question) {
				answerOrder[question.dataset.questionId] = Array.from(question.querySelectorAll('.qbp-answer input')).map(function(input) { return input.value; });
				const selected = Array.from(question.querySelectorAll('.qbp-answer input')).filter(function(input) { return input.checked; }).map(function(input) { return input.value; });
				if (selected.length || question.dataset.answered === '1') {
					answers[question.dataset.questionId] = { selected: selected, checked: question.dataset.answered === '1' };
				}
			});
			const saved = JSON.stringify({ version: 2, fingerprint: fingerprint, currentIndex: Math.min(current, questions.length - 1), currentQuestionId: current < questions.length ? questions[current].dataset.questionId : null, isCompleted: current === questions.length, completedAttempt: completedAttempt, questionOrder: questions.map(function(q) { return q.dataset.questionId; }), answerOrder: answerOrder, updatedAt: Date.now(), answers: answers, visitedQuestionIds: Array.from(visited) });
			writeStorage(storageKey, saved);
			notify(storageKey, saved);
		}
		function receiveChange(key, raw) {
			if (key === versionKey) {
				if (raw && raw !== fingerprint) {
					versionConflict = true;
					if (dialog.open) { dialog.close(); show(current, true); }
				}
				return;
			}
			if (key !== storageKey && key !== null) { return; }
			if (versionConflict) { return; }
			if (raw === null) {
				const wasOpen = dialog.open;
				if (wasOpen) { dialog.close(); }
				resetQuiz(wasOpen, false);
				return;
			}
			const saved = parseProgress(raw);
			if (!saved || Date.now() - saved.updatedAt > maxAge) { return; }
			if (saved.fingerprint !== fingerprint) {
				versionConflict = true;
				if (dialog.open) { dialog.close(); show(current, true); }
				return;
			}
			const wasOpen = dialog.open;
			if (wasOpen) { dialog.close(); }
			awaitingResume = false;
			resume.hidden = true;
			applyProgress(saved, wasOpen);
		}
		window.addEventListener('storage', function(event) {
			if (!storageEnabled) { return; }
			// Events may be queued behind newer writes; apply the current value.
			try { if (event.storageArea !== window.localStorage) { return; } } catch (error) { return; }
			if (event.key === storageKey || event.key === versionKey) { receiveChange(event.key, readStorage(event.key)); }
			else if (event.key === null) { receiveChange(null, readStorage(storageKey)); }
		});
		window.addEventListener('qbp-progress-change', function(event) {
			if (!storageEnabled) { return; }
			if (event.detail.source !== quiz) { receiveChange(event.detail.key, event.detail.value); }
		});
		document.addEventListener('visibilitychange', function() {
			if (document.visibilityState === 'hidden' && hasProgress) { saveProgress(); }
		});
		dialog.addEventListener('click', function(event) {
			if (event.target !== dialog) { return; }
			const bounds = dialog.getBoundingClientRect();
			if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) { dialog.close(); }
		});
		questions.forEach(function(question) {
			const check = question.querySelector('[data-action="check"]');
			question.addEventListener('change', function(event) {
				if (!event.target.matches('.qbp-answer input') || question.dataset.answered === '1') { return; }
				const selectedCount = question.querySelectorAll('.qbp-answer input:checked').length;
				check.disabled = selectedCount === 0;
				if (readyForAutoCheck(question, selectedCount) && evaluate(question) && stats) { stats.answer(question); }
				saveProgress();
			});
			check.addEventListener('click', function() {
				if (!check.disabled && evaluate(question)) { if (stats) { stats.answer(question); } updateProgress(); saveProgress(); }
			});
		});
		track.addEventListener('click', function() {
			setGridOpen(!grid.classList.contains('is-open'));
		});
		body.addEventListener('keydown', function(event) {
			if (event.key === 'Escape' && grid.classList.contains('is-open') && !dialog.open) {
				event.preventDefault();
				setGridOpen(false);
				gridToggles[current].focus();
			}
		});
		body.addEventListener('click', function(event) {
			const button = event.target.closest('button[data-action], a[data-action="restart"]');
			if (!button || !body.contains(button)) { return; }
			if (button.dataset.action === 'resume' && awaitingResume) {
				awaitingResume = false;
				resume.hidden = true;
				show(current, true);
			} else if (button.dataset.action === 'restart-prompt' && awaitingResume) {
				if (typeof dialog.showModal === 'function') { dialog.showModal(); }
				else if (window.confirm(dialog.querySelector('p').textContent)) { resetQuiz(true, true); }
			} else if (button.dataset.action === 'toggle-grid') {
				setGridOpen(button.getAttribute('aria-expanded') !== 'true');
			} else if (button.dataset.action === 'collapse-grid') {
				setGridOpen(false);
			} else if (button.dataset.action === 'jump-question') {
				const index = Number(button.dataset.index);
				if (!Number.isInteger(index) || index < 0 || index >= questions.length || button.disabled || (index !== current && !button.classList.contains('is-available') && questions[index].dataset.answered !== '1')) { return; }
				const changed = index !== current;
				if (changed) { show(index, false, true); saveProgress(); }
			} else if (button.dataset.action === 'restart') {
				event.preventDefault();
				if (restart.getAttribute('aria-disabled') === 'true') { return; }
				if (typeof dialog.showModal === 'function') { dialog.showModal(); }
				else if (window.confirm(dialog.querySelector('p').textContent)) { resetQuiz(true, true); }
			} else if (button.dataset.action === 'cancel-restart' && dialog.open) {
				dialog.close();
			} else if (button.dataset.action === 'confirm-restart' && dialog.open) {
				dialog.close();
				resetQuiz(true, true);
			} else if (button.dataset.action === 'retake' && current === questions.length) {
				resetQuiz(true, true);
			} else if (button.dataset.action === 'review' && current === questions.length) {
				show(0, true); saveProgress();
			} else if (button.dataset.action === 'back' && current > 0) {
				show(current - 1, true, grid.classList.contains('is-open')); saveProgress();
			} else if (button.dataset.action === 'next' && current < questions.length && questions[current].dataset.answered === '1') {
				let next = current + 1;
				if (next === questions.length) {
					const unanswered = questions.findIndex(function(question) { return question.dataset.answered !== '1'; });
					if (unanswered >= 0) { next = unanswered; }
				}
				if (next === questions.length) { if (!completedAttempt && stats) { stats.complete(); } completedAttempt = true; }
				show(next, true, next < questions.length && grid.classList.contains('is-open')); saveProgress();
			}
		});
		if (storageEnabled && fingerprint) {
			const raw = readStorage(storageKey);
			if (raw !== null) {
				const saved = parseProgress(raw);
				if (!saved || (saved.fingerprint !== fingerprint && !(saved.version === 1 && saved.fingerprint === quiz.dataset.legacyFingerprint)) || Date.now() - saved.updatedAt > maxAge) {
					removeStorage(storageKey);
					notify(storageKey, null);
				} else {
					if (saved.version === 1) { saved.fingerprint = fingerprint; writeStorage(storageKey, JSON.stringify(saved)); }
					applyProgress(saved, false, true);
					if (!completedAttempt) {
						awaitingResume = true;
						questions.forEach(function(q) { q.hidden = true; });
						progressWrap.hidden = true;
						complete.hidden = true;
						resume.hidden = false;
					}
				}
			}
			writeStorage(versionKey, fingerprint);
			notify(versionKey, fingerprint);
		}
		if (!hasProgress) { arrange(null); show(0, false); }
	}
	document.querySelectorAll('.qbp-quiz').forEach(initQuiz);
});