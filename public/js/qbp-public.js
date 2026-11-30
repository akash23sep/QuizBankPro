document.addEventListener('DOMContentLoaded', function() {
	document.querySelectorAll('.qbp-quiz').forEach(function(quiz) {
		const body = quiz.querySelector('.qbp-quiz__body');
		if (!body) {
			return;
		}

		const questions = Array.from(body.querySelectorAll('.qbp-question'));
		const complete = body.querySelector('.qbp-quiz__complete');
		const track = body.querySelector('.qbp-question__progress-track');
		const segments = Array.from(track.querySelectorAll('.qbp-question__progress-segment'));
		let current = 0;
		body.hidden = false;

		function updateProgress() {
			const answered = questions.filter(function(question) { return question.dataset.answered === '1'; }).length;
			const percent = Math.floor(answered * 100 / questions.length);
			questions.forEach(function(question) {
				question.querySelector('.qbp-question__progress-value').textContent = percent + '%';
			});
			segments.forEach(function(segment, index) {
				const result = questions[index].dataset.result;
				segment.classList.toggle('is-correct', result === 'correct');
				segment.classList.toggle('is-wrong', result === 'wrong');
				segment.classList.toggle('is-current', index === current);
				segment.querySelector('.qbp-question__progress-status').textContent = track.dataset[result || 'unanswered'];
				segment.querySelector('.qbp-question__progress-current').textContent = index === current ? track.dataset.current : '';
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

		function show(index) {
			questions.forEach(function(question, questionIndex) {
				question.hidden = questionIndex !== index;
			});
			complete.hidden = index !== questions.length;
			current = index;
			if (index === questions.length && complete.hasAttribute('data-passing-score')) {
				const correct = questions.filter(function(question) { return question.dataset.result === 'correct'; }).length;
				const percent = Math.floor(correct * 100 / questions.length);
				const passed = percent >= Number(complete.dataset.passingScore);
				const icon = complete.querySelector('.qbp-quiz__complete-icon');
				const score = complete.querySelector('.qbp-quiz__score');
				const values = [percent, correct, questions.length];
				icon.textContent = passed ? '\u2713' : '\u2717';
				icon.classList.toggle('is-failed', !passed);
				complete.querySelector('h3').textContent = passed ? complete.dataset.passTitle : complete.dataset.failTitle;
				complete.querySelector('.qbp-quiz__complete-message').textContent = passed ? complete.dataset.passMessage : complete.dataset.failMessage;
				score.textContent = complete.dataset.scoreFormat.replace(/%([123])\$s|%%/g, function(match, number) {
					return number ? values[Number(number) - 1] : '%';
				});
				score.hidden = false;
			}
			if (index < questions.length) {
				const image = questions[index].querySelector('.qbp-question__image');
				questions[index].insertBefore(track, image || questions[index].querySelector('.qbp-question__heading'));
			}
			updateProgress();
			const target = index === questions.length ? complete.querySelector('h3') : questions[index].querySelector('.qbp-question__heading');
			if (target) {
				if (index < questions.length && questions[index].querySelector('.qbp-question__image')) {
					track.scrollIntoView({ block: 'start' });
					target.focus({ preventScroll: true });
				} else {
					target.focus();
				}
			}
		}

		function resetQuiz() {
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
				if (explanation) {
					explanation.hidden = true;
				}
				const feedback = question.querySelector('.qbp-question__feedback-message');
				feedback.textContent = '';
				feedback.classList.remove('is-correct', 'is-wrong');
				question.querySelector('[data-action="check"]').disabled = true;
				question.querySelector('[data-action="next"]').disabled = true;
				const hint = question.querySelector('.qbp-question__hint');
				if (hint) {
					hint.open = false;
				}
			});
			show(0);
		}

		questions.forEach(function(question) {
			const answers = Array.from(question.querySelectorAll('.qbp-answer'));
			const required = Number(question.dataset.correctCount);
			const feedback = question.querySelector('.qbp-question__feedback-message');
			const check = question.querySelector('[data-action="check"]');
			question.addEventListener('change', function(event) {
				if (!event.target.matches('input') || question.dataset.answered === '1') {
					return;
				}
				check.disabled = !answers.some(function(answer) { return answer.querySelector('input').checked; });
			});

			check.addEventListener('click', function() {
				if (check.disabled || question.dataset.answered === '1') {
					return;
				}
				const selected = answers.filter(function(answer) { return answer.querySelector('input').checked; });
				if (!selected.length) {
					return;
				}

				const correct = selected.length === required && selected.every(function(answer) { return answer.dataset.correct === '1'; });
				question.dataset.answered = '1';
				question.dataset.result = correct ? 'correct' : 'wrong';
				updateProgress();
				check.disabled = true;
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
				feedback.textContent = correct ? feedback.dataset.success : feedback.dataset.error;
				feedback.classList.add(correct ? 'is-correct' : 'is-wrong');
				const explanation = question.querySelector('.qbp-question__explanation');
				if (explanation) {
					explanation.hidden = false;
				}
				question.querySelector('[data-action="next"]').disabled = false;
			});
		});

		body.addEventListener('click', function(event) {
			const button = event.target.closest('button[data-action]');
			if (!button || !body.contains(button)) {
				return;
			}
			if (button.dataset.action === 'retake' && current === questions.length) {
				resetQuiz();
			} else if (button.dataset.action === 'review' && current === questions.length) {
				show(0);
			} else if (button.dataset.action === 'back' && current > 0) {
				show(current - 1);
			} else if (button.dataset.action === 'next' && current < questions.length && questions[current].dataset.answered === '1') {
				show(current + 1);
			}
		});
		updateProgress();
	});
});
