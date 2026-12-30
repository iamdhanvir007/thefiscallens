(function () {
	'use strict';
	// Question form: show only the boxes for the chosen type
	var type = document.getElementById('flq_type');
	if (type) {
		var show = function () {
			document.querySelectorAll('[data-types]').forEach(function (el) { el.hidden = el.dataset.types !== type.value; });
		};
		type.addEventListener('change', show);
		show();
	}
	// Stop double sending
	document.querySelectorAll('form[data-once]').forEach(function (form) {
		form.addEventListener('submit', function () {
			var b = form.querySelector('button');
			b.textContent = 'Adding. Please wait…';
			setTimeout(function () { b.disabled = true; }, 0);
		});
	});

	// Questions inside a paper or lesson
	document.querySelectorAll('.fl-list').forEach(function (box) {
		var rows = JSON.parse(box.dataset.list), input = box.querySelector('[name=fl_qids]'), list = box.querySelector('.fl-rows'),
			count = box.querySelector('.fl-count'), results = box.querySelector('.fl-results'), find = box.querySelector('.fl-find');
		var el = function (tag, text) { var n = document.createElement(tag); if (text) { n.textContent = text; } return n; };
		var button = function (label, name, act) {
			var b = el('button', label);
			b.type = 'button'; b.className = 'button button-small'; b.setAttribute('aria-label', name); b.addEventListener('click', act);
			return b;
		};
		var draw = function () {
			input.value = rows.map(function (r) { return r.id; }).join(',');
			count.textContent = rows.length + (rows.length === 1 ? ' question' : ' questions');
			list.textContent = '';
			rows.forEach(function (r, i) {
				var li = el('li'), text = el('span', r.text + ' '), move = function (to, cls) {
					return function () {
						rows.splice(to, 0, rows.splice(i, 1)[0]); draw();
						var b = list.children[to].querySelectorAll('button')[cls]; if (b.disabled) { b = list.children[to].querySelectorAll('button')[1 - cls]; } b.focus();
					};
				};
				text.appendChild(el('small', r.type));
				var up = button('Up', 'Move question ' + (i + 1) + ' up', move(i - 1, 0)), down = button('Down', 'Move question ' + (i + 1) + ' down', move(i + 1, 1));
				up.disabled = i === 0; down.disabled = i === rows.length - 1;
				li.append(text, up, down, button('Remove', 'Remove question ' + (i + 1) + ' from this list', function () { rows.splice(i, 1); draw(); }));
				list.appendChild(li);
			});
		};
		var search = function () {
			results.textContent = 'Looking…';
			var q = new URLSearchParams({ action: 'fl_find_questions', _ajax_nonce: flAdmin.nonce, s: find.value, fl_subject: box.querySelector('.fl-fl_subject').value, fl_topic: box.querySelector('.fl-fl_topic').value, skip: input.value });
			fetch(flAdmin.ajax + '?' + q, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw 0; } return r.json(); }).then(function (r) {
				var found = r.data.rows, wrap = el('div');
				results.textContent = '';
				if (!found.length) { results.textContent = 'No other questions match.'; return; }
				found.forEach(function (row) {
					var l = el('label'), c = el('input'), s = el('span', row.text + ' ');
					c.type = 'checkbox'; c.value = row.id; s.appendChild(el('small', row.type)); l.append(c, s); wrap.appendChild(l);
				});
				var all = button('Select all', 'Select all questions shown', function () { wrap.querySelectorAll('input').forEach(function (c) { c.checked = true; }); });
				var add = button('Add selected', 'Add selected questions', function () {
					var ids = Array.prototype.map.call(wrap.querySelectorAll('input:checked'), function (c) { return +c.value; });
					if (!ids.length) { return; }
					rows = rows.concat(found.filter(function (f) { return ids.indexOf(f.id) !== -1; }));
					draw(); search();
				});
				add.className = 'button button-primary button-small';
				results.append(el('p', r.data.total > found.length ? 'Showing the first ' + found.length + ' of ' + r.data.total + '.' : r.data.total + ' found.'), all, ' ', add, wrap);
			}).catch(function () { results.textContent = 'The search did not work. Reload this page and try again.'; });
		};
		box.querySelector('.fl-go').addEventListener('click', search);
		find.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
		draw();
	});
})();
