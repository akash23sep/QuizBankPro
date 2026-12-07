document.addEventListener('DOMContentLoaded', function() {
	document.querySelectorAll('.qbp-settings-section').forEach(section => {
		const button = section.querySelector('.qbp-restore-defaults');
		if (!button) return;
		button.hidden = false;
		button.addEventListener('click', function() {
			section.querySelectorAll('[data-setting-default]').forEach(input => {
				if (input.type === 'checkbox') input.checked = input.dataset.settingDefault === '1';
				else input.value = input.dataset.settingDefault;
				input.dispatchEvent(new Event('change', { bubbles: true }));
			});
		});
	});
	const container = document.getElementById('qbp-rows-container');
	const addBtn = document.getElementById('qbp-add-row');
	const fileInput = document.getElementById('question_image');
	const previewContainer = document.getElementById('qbp-preview-container');
	const imagePreview = document.getElementById('qbp-image-preview');
	const removeImageCheckbox = document.getElementById('remove_question_image');
	const quizFileInput = document.getElementById('quiz_image');
	const quizPreviewContainer = document.getElementById('qbp-quiz-preview-container');
	const quizImagePreview = document.getElementById('qbp-quiz-image-preview');
	const removeQuizImageCheckbox = document.getElementById('remove_quiz_image');
	const quizScored = document.getElementById('quiz_is_scored');
	const scoringMode = document.getElementById('scoring_mode');
	const quizPassingScore = document.getElementById('passing_score');
	if (quizScored && scoringMode && quizPassingScore) {
		function syncQuizScoring() {
			scoringMode.disabled = !quizScored.checked;
			scoringMode.required = quizScored.checked;
			const overall = quizScored.checked && scoringMode.value === 'overall';
			quizPassingScore.disabled = !overall;
			quizPassingScore.required = overall;
		}
		quizScored.addEventListener('change', function() {
			if (!quizScored.checked && quizScored.dataset.existingQuiz === '1' && window.qbpAdmin && !window.confirm(qbpAdmin.quizUnscoredConfirm)) {
				quizScored.checked = true;
			}
			syncQuizScoring();
		});
		scoringMode.addEventListener('change', syncQuizScoring);
		syncQuizScoring();
	}

	function restoreQuestionPreview() {
		if (!previewContainer || !imagePreview) {
			return;
		}

		const originalSrc = imagePreview.dataset.originalSrc || '';
		if (originalSrc && !(removeImageCheckbox && removeImageCheckbox.checked)) {
			imagePreview.src = originalSrc;
			previewContainer.style.display = 'block';
		} else {
			imagePreview.src = '#';
			previewContainer.style.display = 'none';
		}
	}

	function restoreQuizPreview() {
		if (!quizPreviewContainer || !quizImagePreview) {
			return;
		}

		const originalSrc = quizImagePreview.dataset.originalSrc || '';
		if (originalSrc && !(removeQuizImageCheckbox && removeQuizImageCheckbox.checked)) {
			quizImagePreview.src = originalSrc;
			quizPreviewContainer.style.display = 'block';
		} else {
			quizImagePreview.src = '#';
			quizPreviewContainer.style.display = 'none';
		}
	}
	
	if (fileInput && previewContainer && imagePreview) {
		fileInput.addEventListener('change', function() {
			const file = this.files[0];
			if (file) {
				const reader = new FileReader();
				reader.onload = function(e) {
					imagePreview.src = e.target.result;
					previewContainer.style.display = 'block';
					if (removeImageCheckbox) {
						removeImageCheckbox.checked = false;
					}
				}
				reader.readAsDataURL(file);
			} else {
				restoreQuestionPreview();
			}
		});

		restoreQuestionPreview();
	}

	if (removeImageCheckbox) {
		removeImageCheckbox.addEventListener('change', function() {
			if (!fileInput || !fileInput.files || !fileInput.files.length) {
				restoreQuestionPreview();
			}
		});
	}

	if (quizFileInput && quizPreviewContainer && quizImagePreview) {
		quizFileInput.addEventListener('change', function() {
			const file = this.files[0];
			if (file) {
				const reader = new FileReader();
				reader.onload = function(e) {
					quizImagePreview.src = e.target.result;
					quizPreviewContainer.style.display = 'block';
					if (removeQuizImageCheckbox) {
						removeQuizImageCheckbox.checked = false;
					}
				}
				reader.readAsDataURL(file);
			} else {
				restoreQuizPreview();
			}
		});

		restoreQuizPreview();
	}

	if (removeQuizImageCheckbox) {
		removeQuizImageCheckbox.addEventListener('change', function() {
			if (!quizFileInput || !quizFileInput.files || !quizFileInput.files.length) {
				restoreQuizPreview();
			}
		});
	}

	const questionsTable = document.getElementById('qbp-questions-table');
	const questionsTableBody = document.getElementById('qbp-questions-table-body');
	const quizzesTable = document.getElementById('qbp-quizzes-table');
	const quizzesTableBody = document.getElementById('qbp-quizzes-table-body');

	function copyShortcodeFallback(text, button) {
		const input = document.createElement('textarea');
		input.value = text;
		input.setAttribute('readonly', '');
		input.style.position = 'fixed';
		input.style.opacity = '0';
		document.body.appendChild(input);
		input.select();
		let copied = false;
		try {
			copied = document.execCommand('copy');
		} catch (error) {
			copied = false;
		} finally {
			input.remove();
			button.focus();
		}
		return copied;
	}

	const copyTimers = new WeakMap();
	const copyRequests = new WeakMap();

	// Delegate clicks so controls in AJAX-replaced table rows continue to work.
	document.addEventListener('click', async function(event) {
		const button = event.target.closest('.qbp-copy-shortcode');
		if (!button) return;
		const container = button.closest('.qbp-shortcode');
		const code = container && container.querySelector('code');
		const status = container && container.querySelector('.qbp-copy-status');
		if (!code || !status) return;

		clearTimeout(copyTimers.get(status));
		const request = {};
		copyRequests.set(status, request);
		status.textContent = '';
		status.classList.remove('is-tooltip');
		let copied = false;
		if (navigator.clipboard && navigator.clipboard.writeText) {
			try {
				await navigator.clipboard.writeText(code.textContent);
				copied = true;
			} catch (error) {
				copied = copyShortcodeFallback(code.textContent, button);
			}
		} else {
			copied = copyShortcodeFallback(code.textContent, button);
		}
		if (copyRequests.get(status) !== request) return;
		const showTooltip = copied && !!container.closest('#qbp-quizzes-table');
		status.classList.toggle('is-error', !copied);
		status.classList.toggle('is-tooltip', showTooltip);
		status.textContent = copied ? (showTooltip ? container.dataset.copiedTooltip : container.dataset.copiedText) : container.dataset.errorText;
		if (showTooltip) {
			const rect = button.getBoundingClientRect();
			const left = Math.max(8, Math.min(rect.left, window.innerWidth - status.offsetWidth - 8));
			const below = rect.bottom + 6;
			const top = below + status.offsetHeight <= window.innerHeight - 8 ? below : Math.max(8, rect.top - status.offsetHeight - 6);
			status.style.left = left + 'px';
			status.style.top = top + 'px';
			copyTimers.set(status, setTimeout(function() {
				status.textContent = '';
				status.classList.remove('is-tooltip');
				copyTimers.delete(status);
			}, 500));
		}
	});

	function initSortableTable(table, tableBody, options) {
		if (!table || !tableBody || !options || !window.qbpAdmin || !qbpAdmin.ajaxUrl || !options.nonce) {
			return;
		}

		const sortButtons = table.querySelectorAll('.qbp-sort-button');
		if (!sortButtons.length) {
			return;
		}
		const pagination = options.pagination || null;
		const prev = pagination && pagination.querySelector('.qbp-table-prev');
		const next = pagination && pagination.querySelector('.qbp-table-next');
		let currentPage = pagination ? Number(pagination.dataset.page) : 1;
		let totalPages = pagination ? Number(pagination.dataset.pages) : 1;
		const topicSelect = options.topicSelect || null;
		const topicSearch = options.topicSearch || null;
		let currentTopic = '';

		function updateSortHeaders(activeColumn, activeOrder) {
			sortButtons.forEach(button => {
				const buttonColumn = button.dataset.sortColumn;
				const isActive = buttonColumn === activeColumn;
				const arrow = button.querySelector('.qbp-sort-arrow');
				const nextOrder = isActive && activeOrder === 'asc' ? 'desc' : 'asc';

				button.classList.toggle('is-active', isActive);
				button.dataset.sortNextOrder = nextOrder;
				button.setAttribute('aria-sort', isActive ? (activeOrder === 'desc' ? 'descending' : 'ascending') : 'none');

				if (arrow) {
					arrow.textContent = isActive ? (activeOrder === 'desc' ? '\u2191' : '\u2193') : '';
				}
			});

			table.dataset.currentOrderby = activeColumn;
			table.dataset.currentOrder = activeOrder;
		}

		function setSortLoading(isLoading) {
			table.classList.toggle('is-loading', isLoading);
			table.setAttribute('aria-busy', isLoading ? 'true' : 'false');
			if (topicSelect && topicSearch) {
				topicSelect.disabled = isLoading;
				topicSearch.disabled = isLoading;
			}
			sortButtons.forEach(button => {
				button.disabled = isLoading;
			});
			if (pagination) {
				prev.disabled = isLoading || currentPage <= 1;
				next.disabled = isLoading || currentPage >= totalPages;
			}
		}

		function loadTable(orderby, order, page, topic) {
				const requestData = new URLSearchParams();

				requestData.append('action', options.action);
				requestData.append('nonce', options.nonce);
				requestData.append('orderby', orderby);
				requestData.append('order', order);
				if (pagination) requestData.append('page_number', page);
				if (topicSelect && topicSearch) requestData.append('topic_id', topic);

				setSortLoading(true);

				fetch(qbpAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
					},
					body: requestData.toString()
				})
					.then(response => response.json())
					.then(response => {
						if (!response || !response.success || !response.data || typeof response.data.rows !== 'string') {
							throw new Error('Invalid sort response');
						}
						if (pagination) {
							currentPage = response.data.page;
							totalPages = response.data.pages;
							pagination.querySelector('.qbp-table-page-status').textContent = qbpAdmin.tablePageText.replace('%1$s', currentPage).replace('%2$s', totalPages).replace('%3$s', response.data.total);
						}

						if (topicSelect && topicSearch) currentTopic = topic;
						tableBody.innerHTML = response.data.rows;
						updateSortHeaders(response.data.orderby || orderby, response.data.order || order);
					})
					.catch(() => {
						if (options.errorText) {
							window.alert(options.errorText);
						}
					})
					.finally(() => {
						setSortLoading(false);
					});
		}
		sortButtons.forEach(button => {
			button.addEventListener('click', function() {
				loadTable(this.dataset.sortColumn || 'id', this.dataset.sortNextOrder || 'asc', 1, currentTopic);
			});
		});
		if (topicSelect && topicSearch) {
			setSortLoading(false);
			topicSearch.addEventListener('click', () => loadTable(table.dataset.currentOrderby, table.dataset.currentOrder, 1, topicSelect.value));
		}
		if (pagination) {
			setSortLoading(false);
			prev.addEventListener('click', () => loadTable(table.dataset.currentOrderby, table.dataset.currentOrder, currentPage - 1, currentTopic));
			next.addEventListener('click', () => loadTable(table.dataset.currentOrderby, table.dataset.currentOrder, currentPage + 1, currentTopic));
		}
	}

	initSortableTable(questionsTable, questionsTableBody, {
		action: 'qbp_sort_questions',
		nonce: window.qbpAdmin ? qbpAdmin.sortQuestionsNonce : '',
		errorText: window.qbpAdmin ? qbpAdmin.sortQuestionsErrorText : '',
		pagination: document.querySelector('.qbp-table-pagination[data-table-type="questions"]'),
		topicSelect: document.getElementById('qbp-questions-filter-topic'),
		topicSearch: document.getElementById('qbp-questions-filter-search')
	});

	initSortableTable(quizzesTable, quizzesTableBody, {
		action: 'qbp_sort_quizzes',
		nonce: window.qbpAdmin ? qbpAdmin.sortQuizzesNonce : '',
		errorText: window.qbpAdmin ? qbpAdmin.sortQuizzesErrorText : '',
		pagination: document.querySelector('.qbp-table-pagination[data-table-type="quizzes"]')
	});

	['quiz_topics', 'question_topics'].forEach(type => {
		const table = document.getElementById('qbp-' + type + '-table');
		const body = document.getElementById('qbp-' + type + '-table-body');
		const pagination = document.querySelector('.qbp-table-pagination[data-table-type="' + type + '"]');
		if (!table || !body || !pagination || !window.qbpAdmin || !qbpAdmin.topicTableNonce) return;
		const prev = pagination.querySelector('.qbp-table-prev');
		const next = pagination.querySelector('.qbp-table-next');
		let page = Number(pagination.dataset.page);
		let pages = Number(pagination.dataset.pages);
		prev.disabled = page <= 1;
		next.disabled = page >= pages;
		function loadTopicPage(requestedPage) {
			prev.disabled = true;
			next.disabled = true;
			table.classList.add('is-loading');
			table.setAttribute('aria-busy', 'true');
			const requestData = new URLSearchParams({ action: 'qbp_topic_table_page', nonce: qbpAdmin.topicTableNonce, table_type: type, page_number: String(requestedPage) });
			fetch(qbpAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: requestData.toString() })
				.then(response => response.json())
				.then(response => {
					if (!response || !response.success || !response.data || typeof response.data.rows !== 'string') throw new Error('Invalid response');
					body.innerHTML = response.data.rows;
					page = response.data.page;
					pages = response.data.pages;
					pagination.querySelector('.qbp-table-page-status').textContent = qbpAdmin.tablePageText.replace('%1$s', page).replace('%2$s', pages).replace('%3$s', response.data.total);
				})
				.catch(() => window.alert(qbpAdmin.tablePageErrorText))
				.finally(() => {
					table.classList.remove('is-loading');
					table.setAttribute('aria-busy', 'false');
					prev.disabled = page <= 1;
					next.disabled = page >= pages;
				});
		}
		prev.addEventListener('click', () => loadTopicPage(page - 1));
		next.addEventListener('click', () => loadTopicPage(page + 1));
	});

	const mappingForm = document.getElementById('qbp-mapping-form');
	const availableList = document.getElementById('qbp-available-questions');
	const assignedList = document.getElementById('qbp-assigned-questions');
	if (mappingForm && availableList && assignedList && window.qbpAdmin && qbpAdmin.mappingNonce) {
		const jsonField = mappingForm.querySelector('[name="qbp_sections_json"]');
		const deletedField = mappingForm.querySelector('[name="qbp_deleted_sections_json"]');
		const ready = mappingForm.querySelector('[name="qbp_mapping_ready"]');
		const saveButton = document.getElementById('qbp-save-mapping');
		const errorBox = document.getElementById('qbp-mapping-error');
		const retryButton = document.getElementById('qbp-mapping-retry');
		const quizId = mappingForm.querySelector('[name="target_quiz_id"]').value;
		const activeField = mappingForm.querySelector('[name="qbp_active_section"]');
		const tabs = document.querySelector('.qbp-section-tabs');
		const title = document.getElementById('qbp-section-title');
		const active = document.getElementById('qbp-section-active');
		const scored = document.getElementById('qbp-section-scored');
		const score = document.getElementById('qbp-section-score');
		const sectionScoringEnabled = mappingForm.dataset.sectionScoringEnabled === '1';
		const deleteSection = document.getElementById('qbp-section-delete');
		const moveLeft = document.getElementById('qbp-section-move-left');
		const moveRight = document.getElementById('qbp-section-move-right');
		const orderStatus = document.getElementById('qbp-section-order-status');
		let submitting = false;
		const columns = {};
		let assigned = [];
		let sections = [];
		let deletedSections = [];
		let draggedSection = null;
		let currentSection = null;
		let newCounter = 0;
		let generation = 0;
		let dragged = null;
		let valid = mappingForm.dataset.loadFailed !== '1';
		try {
			sections = JSON.parse(jsonField.value);
			deletedSections = JSON.parse(deletedField.value);
			if (!Array.isArray(sections) || !sections.length || !sections.every(section => section && typeof section.key === 'string' && Array.isArray(section.questions))) valid = false;
			if (!Array.isArray(deletedSections)) valid = false;
		} catch (error) {
			valid = false;
		}
		sections.forEach(section => { const match = /^new-(\d+)$/.exec(section.key); if (match) newCounter = Math.max(newCounter, Number(match[1])); });
		currentSection = sections.find(section => section.key === activeField.value) || sections[0];
		if (currentSection) assigned = currentSection.questions;
		let initialSnapshot = JSON.stringify([sections, deletedSections]);
		let draftAlreadySubmitted = mappingForm.dataset.submitted === '1';
		function saveCurrent() {
			if (!currentSection) return;
			currentSection.title = title.value;
			currentSection.active = active.checked;
			currentSection.scored = scored.checked;
			currentSection.score = score.value;
			currentSection.questions = assigned;
			jsonField.value = JSON.stringify(sections);
			deletedField.value = JSON.stringify(deletedSections);
		}
		function snapshot() { saveCurrent(); return JSON.stringify([sections, deletedSections]); }
		function syncScore() {
			scored.disabled = !sectionScoringEnabled;
			score.disabled = !sectionScoringEnabled || !scored.checked;
		}
		function renderTabs() {
			tabs.textContent = '';
			sections.forEach(section => {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'nav-tab qbp-section-tab' + (section === currentSection ? ' nav-tab-active' : '');
				button.draggable = valid;
				button.dataset.sectionKey = section.key;
				button.textContent = section.title.trim() || qbpAdmin.sectionDefaultText.replace('%s', String(sections.indexOf(section) + 1));
				button.title = qbpAdmin.sectionDragLabel.replace('%s', button.textContent);
				if (section === currentSection) button.setAttribute('aria-current', 'page');
				button.addEventListener('click', function() { if (section !== currentSection) { saveCurrent(); selectSection(section); } });
				button.addEventListener('dragstart', function(event) {
					draggedSection = section;
					event.dataTransfer.effectAllowed = 'move';
					event.dataTransfer.setData('text/plain', section.key);
					button.classList.add('is-dragging');
				});
				button.addEventListener('dragover', function(event) {
					if (!draggedSection || draggedSection === section) return;
					event.preventDefault();
					const after = event.clientX > button.getBoundingClientRect().left + button.offsetWidth / 2;
					button.classList.toggle('is-drop-before', !after);
					button.classList.toggle('is-drop-after', after);
				});
				button.addEventListener('dragleave', function() { button.classList.remove('is-drop-before', 'is-drop-after'); });
				button.addEventListener('drop', function(event) {
					if (!draggedSection || draggedSection === section) return;
					event.preventDefault();
					const after = event.clientX > button.getBoundingClientRect().left + button.offsetWidth / 2;
					const moving = draggedSection;
					draggedSection = null;
					const remaining = sections.filter(item => item !== moving);
					moveSection(moving, remaining.indexOf(section) + (after ? 1 : 0));
				});
				button.addEventListener('dragend', function() {
					draggedSection = null;
					tabs.querySelectorAll('.qbp-section-tab').forEach(tab => tab.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after'));
				});
				tabs.appendChild(button);
			});
			const add = document.createElement('button');
			add.type = 'button';
			add.className = 'nav-tab';
			add.textContent = qbpAdmin.sectionAddText;
			add.addEventListener('click', function() {
				saveCurrent();
				const section = { key: 'new-' + (++newCounter), title: qbpAdmin.sectionDefaultText.replace('%s', String(sections.length + 1)), active: true, scored: false, score: '', questions: [] };
				sections.push(section);
				selectSection(section);
			});
			tabs.appendChild(add);
			updateSectionControls();
		}
		function updateSectionControls() {
			const index = sections.indexOf(currentSection);
			deleteSection.disabled = !valid || sections.length <= 1;
			moveLeft.disabled = !valid || index <= 0;
			moveRight.disabled = !valid || index < 0 || index >= sections.length - 1;
		}
		function moveSection(section, targetIndex, focusButton) {
			const oldIndex = sections.indexOf(section);
			if (oldIndex < 0 || targetIndex < 0 || targetIndex >= sections.length || oldIndex === targetIndex) return;
			saveCurrent();
			sections.splice(oldIndex, 1);
			sections.splice(targetIndex, 0, section);
			saveCurrent();
			renderTabs();
			orderStatus.textContent = qbpAdmin.sectionMovedText.replace('%1$s', section.title).replace('%2$s', String(targetIndex + 1)).replace('%3$s', String(sections.length));
			if (focusButton) {
				if (!focusButton.disabled) focusButton.focus();
				else (focusButton === moveLeft ? moveRight : moveLeft).focus();
			}
		}
		moveLeft.addEventListener('click', function() { moveSection(currentSection, sections.indexOf(currentSection) - 1, moveLeft); });
		moveRight.addEventListener('click', function() { moveSection(currentSection, sections.indexOf(currentSection) + 1, moveRight); });
		deleteSection.addEventListener('click', function() {
			if (!valid || sections.length <= 1) return;
			saveCurrent();
			if (!window.confirm(qbpAdmin.sectionDeleteConfirm.replace('%s', currentSection.title))) return;
			const index = sections.indexOf(currentSection);
			if (/^[1-9][0-9]*$/.test(currentSection.key)) deletedSections.push(currentSection.key);
			sections.splice(index, 1);
			selectSection(sections[Math.min(index, sections.length - 1)]);
		});
		function selectSection(section) {
			currentSection = section;
			activeField.value = section.key;
			assigned = section.questions;
			title.value = section.title;
			active.checked = section.active;
			scored.checked = section.scored;
			score.value = section.score;
			syncScore();
			renderTabs();
			Object.values(columns).forEach(column => { column.page = 1; column.topic = ''; column.topicSelect.value = ''; });
			refresh();
		}
		title.addEventListener('input', function() { saveCurrent(); renderTabs(); });
		active.addEventListener('change', saveCurrent);
		scored.addEventListener('change', function() { syncScore(); saveCurrent(); });
		score.addEventListener('input', saveCurrent);
		mappingForm.addEventListener('submit', function(event) {
			saveCurrent();
			const invalid = sections.find(section => !section.title.trim() || section.title.trim().length > 255 || (section.scored && section.score.trim() && !/^0*(?:[0-9]|[1-9][0-9]|100)$/.test(section.score.trim())));
			if (invalid) {
				event.preventDefault();
				selectSection(invalid);
				window.alert(qbpAdmin.sectionInvalidText);
				return;
			}
			submitting = true;
		});
		window.addEventListener('beforeunload', function(event) {
			if (!submitting && (draftAlreadySubmitted || snapshot() !== initialSnapshot)) {
				event.preventDefault();
				event.returnValue = '';
			}
		});

		['available', 'assigned'].forEach(name => {
			const pagination = mappingForm.querySelector('.qbp-mapping-pagination[data-column="' + name + '"]');
			const filter = mappingForm.querySelector('.qbp-mapping-filter[data-column="' + name + '"]');
			columns[name] = {
				list: name === 'available' ? availableList : assignedList,
				empty: document.getElementById('qbp-' + name + '-empty'),
				prev: pagination.querySelector('.qbp-page-prev'),
				next: pagination.querySelector('.qbp-page-next'),
				status: pagination.querySelector('.qbp-page-status'),
				topicSelect: filter.querySelector('.qbp-mapping-topic'),
				search: filter.querySelector('.qbp-mapping-search'),
				topic: '', page: 1, total: 0, perPage: 5, sequence: 0, loading: false, failed: false
			};
		});

		function format(text, id) {
			return text.replace('%s', id);
		}

		function setControls() {
			const busy = Object.values(columns).some(column => column.loading || column.failed);
			saveButton.disabled = !valid || busy;
			ready.value = valid && !busy ? '1' : '0';
			Object.values(columns).forEach(column => {
				column.topicSelect.disabled = !valid || Object.values(columns).some(item => item.loading);
				column.search.disabled = column.topicSelect.disabled;
				column.prev.disabled = busy || column.page <= 1;
				column.next.disabled = busy || column.page >= Math.ceil(column.total / column.perPage);
				column.list.querySelectorAll('button').forEach(button => {
					button.disabled = busy || button.dataset.boundary === '1';
				});
				column.list.querySelectorAll('.qbp-mapping-question').forEach(row => {
					row.draggable = !busy && column === columns.assigned;
				});
			});
		}

		function makeButton(className, text, label, boundary) {
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'button ' + className;
			button.textContent = text;
			button.setAttribute('aria-label', label);
			button.dataset.boundary = boundary ? '1' : '0';
			return button;
		}

		function render(name, data) {
			const column = columns[name];
			column.page = data.page;
			column.total = data.total;
			column.perPage = data.per_page;
			column.list.textContent = '';
			column.empty.hidden = data.total !== 0;
			const pages = Math.max(1, Math.ceil(data.total / column.perPage));
			column.status.textContent = qbpAdmin.mappingPageText.replace('%1$s', data.page).replace('%2$s', pages).replace('%3$s', data.total);
			const rows = data.rows;
			rows.forEach(question => {
				const id = String(question.id);
				const row = document.createElement('li');
				row.className = 'qbp-mapping-question';
				row.dataset.questionId = id;
				if (name === 'assigned') {
					const handle = document.createElement('span');
					handle.className = 'qbp-mapping-drag dashicons dashicons-menu';
					handle.setAttribute('aria-hidden', 'true');
					row.appendChild(handle);
				}
				const label = document.createElement('span');
				label.className = 'qbp-mapping-label';
				label.textContent = '#' + id + ': ' + question.question_text + ' (' + (question.question_topic_name || qbpAdmin.mappingUnassignedText) + ')' + (Number(question.is_active) ? '' : ' (' + qbpAdmin.mappingInactiveText + ')');
				row.appendChild(label);
				const actions = document.createElement('span');
				actions.className = 'qbp-mapping-actions';
				if (name === 'available') {
					actions.appendChild(makeButton('qbp-mapping-add', qbpAdmin.mappingAddText, format(qbpAdmin.mappingAddLabel, id), false));
				} else {
					const index = assigned.indexOf(id);
					actions.appendChild(makeButton('qbp-mapping-up', '↑', format(qbpAdmin.mappingUpText, id), index === 0));
					actions.appendChild(makeButton('qbp-mapping-down', '↓', format(qbpAdmin.mappingDownText, id), index === assigned.length - 1));
					actions.appendChild(makeButton('qbp-mapping-remove', qbpAdmin.mappingRemoveText, format(qbpAdmin.mappingRemoveLabel, id), false));
				}
				row.appendChild(actions);
				column.list.appendChild(row);
			});
		}

		async function load(name) {
			const column = columns[name];
			const sequence = ++column.sequence;
			const state = generation;
			column.loading = true;
			column.failed = false;
			column.list.setAttribute('aria-busy', 'true');
			setControls();
			const excluded = sections.flatMap(section => section.questions);
			const sectionId = /^\d+$/.test(currentSection.key) ? currentSection.key : '0';
			const body = new URLSearchParams({ action: 'qbp_mapping_page', nonce: qbpAdmin.mappingNonce, quiz_id: quizId, section_id: sectionId, column: name, page_number: String(column.page), topic_id: column.topic, ids: JSON.stringify(assigned), excluded_ids: JSON.stringify(excluded) });
			try {
				const response = await fetch(qbpAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
				const result = await response.json();
				if (sequence !== column.sequence || state !== generation) return;
				if (!response.ok || !result.success || !result.data || !Array.isArray(result.data.rows) || !Number.isInteger(result.data.per_page) || result.data.per_page < 1 || result.data.per_page > 100) throw new Error(result.data && result.data.message || qbpAdmin.mappingErrorText);
				render(name, result.data);
			} catch (error) {
				if (sequence !== column.sequence || state !== generation) return;
				column.failed = true;
				errorBox.querySelector('p').textContent = error.message || qbpAdmin.mappingErrorText;
				errorBox.hidden = false;
			} finally {
				if (sequence === column.sequence && state === generation) {
					column.loading = false;
					column.list.setAttribute('aria-busy', 'false');
					if (!Object.values(columns).some(item => item.failed)) errorBox.hidden = true;
					setControls();
				}
			}
		}

		function refresh() {
			generation++;
			saveCurrent();
			load('available');
			load('assigned');
		}

		mappingForm.addEventListener('click', function(event) {
			const button = event.target.closest('button');
			if (!button || button.disabled) return;
			const filter = button.closest('.qbp-mapping-filter');
			if (filter && button.classList.contains('qbp-mapping-search')) {
				const name = filter.dataset.column;
				columns[name].topic = columns[name].topicSelect.value;
				columns[name].page = 1;
				load(name);
				return;
			}
			const pagination = button.closest('.qbp-mapping-pagination');
			if (pagination) {
				const name = pagination.dataset.column;
				columns[name].page += button.classList.contains('qbp-page-next') ? 1 : -1;
				load(name);
				return;
			}
			const row = button.closest('.qbp-mapping-question');
			if (!row) return;
			const id = row.dataset.questionId;
			const index = assigned.indexOf(id);
			if (button.classList.contains('qbp-mapping-add') && index === -1) {
				assigned.push(id);
				if (!columns.assigned.topic) columns.assigned.page = Math.ceil(assigned.length / columns.assigned.perPage);
			} else if (button.classList.contains('qbp-mapping-remove') && index !== -1) {
				assigned.splice(index, 1);
			} else if (button.classList.contains('qbp-mapping-up') && index > 0) {
				[assigned[index - 1], assigned[index]] = [assigned[index], assigned[index - 1]];
				if (!columns.assigned.topic) columns.assigned.page = Math.floor((index - 1) / columns.assigned.perPage) + 1;
			} else if (button.classList.contains('qbp-mapping-down') && index >= 0 && index < assigned.length - 1) {
				[assigned[index], assigned[index + 1]] = [assigned[index + 1], assigned[index]];
				if (!columns.assigned.topic) columns.assigned.page = Math.floor((index + 1) / columns.assigned.perPage) + 1;
			} else return;
			refresh();
		});

		assignedList.addEventListener('dragstart', function(event) {
			const row = event.target.closest('.qbp-mapping-question');
			if (!row || row.parentElement !== assignedList) return;
			dragged = row.dataset.questionId;
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', dragged);
			row.classList.add('is-dragging');
		});
		assignedList.addEventListener('dragover', function(event) {
			if (dragged) event.preventDefault();
		});
		assignedList.addEventListener('drop', function(event) {
			if (!dragged) return;
			event.preventDefault();
			const target = event.target.closest('.qbp-mapping-question');
			if (!target || target.dataset.questionId === dragged) return;
			const from = assigned.indexOf(dragged);
			const targetId = target.dataset.questionId;
			const after = event.clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
			assigned.splice(from, 1);
			assigned.splice(assigned.indexOf(targetId) + (after ? 1 : 0), 0, dragged);
			dragged = null;
			refresh();
		});
		assignedList.addEventListener('dragend', function(event) {
			event.target.classList.remove('is-dragging');
			dragged = null;
		});
		retryButton.addEventListener('click', function() { if (valid) refresh(); });
		if (valid) selectSection(currentSection);
	}
	if (!container || !addBtn) {
		return;
	}

	let defaultChoices = ["", "", "", ""];
	let dragSrcEl = null;
	let initialAnswers = [];
	let initialCorrect = [];
	let initialIds = [];
	try { initialIds = JSON.parse(container.dataset.answerIds || '[]'); if (!Array.isArray(initialIds)) { initialIds = []; } } catch (error) { initialIds = []; }

	try {
		initialAnswers = JSON.parse(container.dataset.answers || '[]');
		if (!Array.isArray(initialAnswers)) {
			initialAnswers = [];
		}
	} catch (error) {
		initialAnswers = [];
	}

	try {
		initialCorrect = JSON.parse(container.dataset.correct || '[]').map(String);
		if (!Array.isArray(initialCorrect)) {
			initialCorrect = [];
		}
	} catch (error) {
		initialCorrect = [];
	}

	function syncIndices() {
		const rows = container.querySelectorAll('.qbp-answer-row');
		rows.forEach((row, idx) => {
			const checkbox = row.querySelector('input[type="checkbox"]');
			checkbox.value = idx;
		});
	}

	function handleDragStart(e) {
		dragSrcEl = this;
		e.dataTransfer.effectAllowed = 'move';
		this.style.opacity = '0.4';
	}

	function handleDragOver(e) {
		if (e.preventDefault) { e.preventDefault(); }
		e.dataTransfer.dropEffect = 'move';
		return false;
	}

	function handleDragEnter(e) {
		this.classList.add('over');
		this.style.border = '2px dashed #2271b1';
	}

	function handleDragLeave(e) {
		this.classList.remove('over');
		this.style.border = '1px solid #ddd';
	}

	function handleDrop(e) {
		if (e.stopPropagation) { e.stopPropagation(); }
		if (dragSrcEl !== this) {
			const allRows = Array.from(container.children);
			const srcIdx = allRows.indexOf(dragSrcEl);
			const targetIdx = allRows.indexOf(this);
			if (srcIdx < targetIdx) {
				container.insertBefore(dragSrcEl, this.nextSibling);
			} else {
				container.insertBefore(dragSrcEl, this);
			}
		}
		return false;
	}

	function handleDragEnd(e) {
		this.style.opacity = '1.0';
		const rows = container.querySelectorAll('.qbp-answer-row');
		rows.forEach(row => {
			row.classList.remove('over');
			row.style.border = '1px solid #ddd';
		});
		syncIndices();
	}

	function createRow(textValue = "", isCorrect = false, answerId = '') {
		const rowIndex = container.querySelectorAll('.qbp-answer-row').length;
		const div = document.createElement('div');
		div.className = 'qbp-answer-row';
		div.draggable = true;
		div.style.display = 'flex';
		div.style.alignItems = 'center';
		div.style.gap = '8px';
		div.style.marginBottom = '8px';
		div.style.background = '#fff';
		div.style.padding = '8px';
		div.style.border = '1px solid #ddd';
		div.style.borderRadius = '3px';
		div.style.cursor = 'grab';

		div.innerHTML = `
			<span class="dashicons dashicons-menu" style="color:#2271b1; font-size:18px; width:18px; height:18px;" title="Drag handle"></span>
			<input type="checkbox" name="correct_answers[]" value="${rowIndex}" title="Check if Correct" style="margin:0;" ${isCorrect ? 'checked' : ''}>
			<input type="hidden" name="answer_ids[]">
			<input type="text" name="answers[]" placeholder="Type answer choice option..." style="flex-grow:1; margin:0;" required>
			<button type="button" class="qbp-remove-row" style="background:none; border:none; color:#bc0b0b; cursor:pointer; font-weight:bold; font-size:20px; padding:0 4px; margin:0; line-height:1;" title="Delete Option">×</button>
		`;
		div.querySelector('input[name="answer_ids[]"]').value = answerId;
		div.querySelector('input[name="answers[]"]').value = textValue;

		div.addEventListener('dragstart', handleDragStart, false);
		div.addEventListener('dragenter', handleDragEnter, false);
		div.addEventListener('dragover', handleDragOver, false);
		div.addEventListener('dragleave', handleDragLeave, false);
		div.addEventListener('drop', handleDrop, false);
		div.addEventListener('dragend', handleDragEnd, false);

		div.querySelector('.qbp-remove-row').addEventListener('click', function() {
			div.remove();
			syncIndices();
		});

		container.appendChild(div);
		syncIndices();
	}

	const seededChoices = initialAnswers.length ? initialAnswers : defaultChoices;
	seededChoices.forEach((txt, idx) => createRow(txt, initialCorrect.indexOf(String(idx)) !== -1, initialIds[idx] || ''));
	addBtn.addEventListener('click', () => createRow(""));
});
