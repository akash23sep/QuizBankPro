document.addEventListener('DOMContentLoaded', function() {
	document.querySelectorAll('.qbp-quiz').forEach(function(quiz) {
		const body = quiz.querySelector('.qbp-quiz__body');
		if (!body) {
			return;
		}

		const questions = Array.from(body.querySelectorAll('.qbp-question'));
		const complete = body.querySelector('.qbp-quiz__complete');
		let current = 0;
		body.hidden = false;

		function updateProgress() {
			const answered = questions.filter(function(question) { return question.dataset.answered === '1'; }).length;
			const percent = Math.floor(answered * 100 / questions.length);
			questions.forEach(function(question) {
				question.querySelector('.qbp-question__progress-value').textContent = percent + '%';
				question.querySelector('.qbp-question__progress-track span').style.width = percent + '%';
			});
		}

		function show(index) {
			questions.forEach(function(question, questionIndex) {
				question.hidden = questionIndex !== index;
			});
			complete.hidden = index !== questions.length;
			current = index;
			const target = index === questions.length ? complete.querySelector('h3') : questions[index].querySelector('.qbp-question__heading');
			if (target) {
				target.focus();
			}
		}

		questions.forEach(function(question) {
			const answers = Array.from(question.querySelectorAll('.qbp-answer'));
			const required = Number(question.dataset.correctCount);
			const feedback = question.querySelector('.qbp-question__feedback');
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
				question.querySelector('[data-action="next"]').disabled = false;
			});
		});

		body.addEventListener('click', function(event) {
			const button = event.target.closest('button[data-action]');
			if (!button || !body.contains(button)) {
				return;
			}
			if (button.dataset.action === 'back' && current > 0) {
				show(current - 1);
			} else if (button.dataset.action === 'next' && current < questions.length && questions[current].dataset.answered === '1') {
				show(current + 1);
			}
		});
	});
});
