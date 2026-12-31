(function () {
	'use strict';
	var form = document.querySelector('[data-ask]'), list = document.querySelector('[data-doubts]');
	if (!form) { return; }
	var btn = form.querySelector('button'), box = form.querySelector('textarea'), note = form.querySelector('[data-note]'), left = form.querySelector('[data-left]');
	var total = left.textContent.replace(/^\d+ /, '');
	var say = function (t) { note.textContent = t; note.hidden = !t; };
	var post = function (data) {
		data._ajax_nonce = form.dataset.nonce;
		return fetch(form.dataset.ajax, { method: 'POST', body: new URLSearchParams(data), credentials: 'same-origin' }).then(function (r) {
			return r.text().then(function (t) {
				var j = null;
				try { j = JSON.parse(t); } catch (e) { /* not our answer */ }
				if (j && j.success) { return j.data; }
				throw { text: j && typeof j.data === 'string' ? j.data : 'This page was open for too long. Please copy your question, reload the page and try again.' };
			});
		});
	};
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		btn.disabled = true;
		btn.textContent = 'Looking in the notes…';
		say('');
		post({ action: 'fl_ask', question: box.value, lesson: form.dataset.lesson }).then(function (d) {
			list.insertAdjacentHTML('afterbegin', d.html);
			list.firstElementChild.scrollIntoView({ block: 'nearest' });
			left.textContent = d.left + ' ' + total;
			box.value = '';
			box.disabled = d.left < 1;
			btn.disabled = d.left < 1;
		}, function (e) {
			btn.disabled = false;
			say(e && e.text ? e.text : 'The internet was lost. Reload this page after a minute. Your answer may already be there.');
		}).then(function () { btn.textContent = 'Get answer'; });
	});
	list.addEventListener('click', function (e) {
		var b = e.target.closest('[data-report]');
		if (!b) { return; }
		b.disabled = true;
		post({ action: 'fl_report', id: b.closest('[data-doubt]').dataset.doubt }).then(function () {
			var p = document.createElement('p');
			p.className = 'small';
			p.textContent = 'Reported. Thank you, we will check this answer.';
			b.replaceWith(p);
		}, function () { b.disabled = false; b.textContent = 'Not sent. Tap to try again'; });
	});
})();
