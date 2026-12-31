(function () {
	'use strict';
	var all = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

	// Result page: show only wrong, unanswered or correct questions
	var review = document.querySelector('[data-review]');
	if (review) {
		var tabs = all('[data-show]', review);
		tabs.forEach(function (b) {
			b.addEventListener('click', function () {
				tabs.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
				all('article', review).forEach(function (a) { a.hidden = b.dataset.show !== 'all' && a.dataset.state !== b.dataset.show; });
			});
		});
	}

	var form = document.getElementById('test');
	if (!form) { return; }
	// Coming back with the browser's Back button must not show an old timer
	window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });

	var find = function (s) { return form.querySelector(s); };
	var qs = all('.q', form), nums = all('[data-go]', form), ids = qs.map(function (q) { return +q.dataset.q; });
	var KEY = 'fl-test-' + form.dataset.id, tab = Math.random().toString(36).slice(2, 12);
	var n = +form.dataset.n, savedN = n, marked = JSON.parse(form.dataset.marked), seen = {}, at = 0;
	var timed = form.dataset.left !== '', end = Date.now() + form.dataset.left * 1000;
	var busy = false, over = false, sending = false, timer = 0, wait = 0, warned = {};
	var problem = find('[data-problem]'), savedText = find('[data-saved]'), palette = document.getElementById('palette'), ask = document.getElementById('ask');
	var say = function (t) { find('[data-say]').textContent = t; };
	var show = function (t) { problem.textContent = t; problem.hidden = !t; };
	var answerOf = function (q) { var i = q.querySelector('input:checked'); return i ? i.value : ''; };
	var answers = function () {
		var out = {};
		qs.forEach(function (q, i) { var a = answerOf(q); if (a) { out[ids[i]] = a; } });
		return out;
	};

	// Answers that did not reach the server last time (closed page, no internet)
	try {
		var old = JSON.parse(localStorage.getItem(KEY));
		if (old && old.n > n) {
			n = old.n;
			marked = old.m;
			qs.forEach(function (q, i) {
				all('input', q).forEach(function (r) { r.checked = old.a[ids[i]] === r.value; });
			});
		}
	} catch (e) { /* private mode: the server copy is used */ }

	var draw = function () {
		var c = { answered: 0, empty: 0, marked: 0 };
		qs.forEach(function (q, i) {
			var a = !!answerOf(q), m = marked.indexOf(ids[i]) > -1, b = nums[i];
			c[a ? 'answered' : 'empty']++;
			if (m) { c.marked++; }
			b.className = (a ? 'answered' : seen[i] ? 'seen' : '') + (m ? ' marked' : '');
			b.setAttribute('aria-label', 'Question ' + (i + 1) + (a ? ', answered' : ', not answered') + (m ? ', marked for review' : ''));
			if (i === at) { b.setAttribute('aria-current', 'true'); } else { b.removeAttribute('aria-current'); }
		});
		Object.keys(c).forEach(function (k) { find('[data-count=' + k + ']').textContent = c[k]; });
		var isMarked = marked.indexOf(ids[at]) > -1, mb = qs[at].querySelector('[data-mark-q]');
		mb.textContent = isMarked ? 'Marked. Tap to remove' : 'Mark for review';
		mb.classList.toggle('on', isMarked);
		qs[at].querySelector('[data-clear]').hidden = !answerOf(qs[at]);
		find('[data-prev]').disabled = at === 0;
		find('[data-next]').textContent = at === qs.length - 1 ? 'Finish' : 'Next';
		return c;
	};
	var go = function (i, focus) {
		at = Math.max(0, Math.min(qs.length - 1, i));
		seen[at] = true;
		qs.forEach(function (q, k) { q.hidden = k !== at; });
		draw();
		if (focus) {
			scrollTo(0, 0);
			qs[at].querySelector('legend').focus({ preventScroll: true });
		}
	};

	/* Saving */
	var lock = function (text) {
		over = true;
		clearTimeout(timer);
		show(text);
		all('input,button', form).forEach(function (e) { e.disabled = true; });
		if (ask.open) { ask.close(); }
		closePalette();
		scrollTo(0, 0);
	};
	var finished = function () {
		over = true;
		try { localStorage.removeItem(KEY); } catch (e) { /* nothing stored */ }
		location.replace(form.action);
	};
	var changed = function () {
		n++;
		try { localStorage.setItem(KEY, JSON.stringify({ n: n, a: answers(), m: marked })); } catch (e) { /* the server copy is used */ }
		draw();
		plan(20000);
	};
	var plan = function (ms) {
		if (!timer && !over) { timer = setTimeout(function () { timer = 0; save(false); }, ms); }
	};
	var post = function (submit, keep) {
		var body = new URLSearchParams({ action: 'fl_test_save', _ajax_nonce: form.dataset.nonce, attempt: form.dataset.id, n: n, tab: tab, answers: JSON.stringify(answers()), marked: JSON.stringify(marked), submit: submit ? '1' : '' });
		var stop = window.AbortController ? new AbortController() : null, t = setTimeout(function () { if (stop) { stop.abort(); } }, 20000);
		return fetch(form.dataset.ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: !!keep, signal: stop ? stop.signal : undefined }).then(function (r) {
			clearTimeout(t);
			if (r.status === 400 || r.status === 403 || r.status === 404) { throw new Error('login'); }
			if (!r.ok) { throw new Error('net'); }
			return r.json();
		}, function () { clearTimeout(t); throw new Error('net'); });
	};
	var save = function (submit, keep) {
		if (over && !submit) { return; }
		if (busy) { // One request at a time
			if (submit) { sending = true; } else { plan(3000); }
			return;
		}
		busy = true;
		var sent = n;
		if (submit) { sending = true; }
		post(submit, keep).then(function (r) {
			busy = false;
			wait = 0;
			var d = r.data;
			if (d.state === 'finished') { finished(); return; }
			if (d.state === 'stale') { lock('This test is open in another window or on another phone. Reload this page to continue here.'); over = true; return; }
			savedN = sent;
			if (n === sent) { try { localStorage.removeItem(KEY); } catch (e) { /* nothing stored */ } }
			if (timed && d.left !== null) { end = Date.now() + d.left * 1000; }
			savedText.textContent = 'Your answers are saved.';
			if (!sending) { show(''); }
			if (sending) { save(true); } else if (n > sent) { plan(20000); }
		}, function (e) {
			busy = false;
			if (e.message === 'login') {
				sending = false;
				lock('You are logged out, or this page was open for too long. Your answers are kept on this device. Reload this page to continue.');
				return;
			}
			wait = Math.min(wait ? wait * 2 : 3000, 30000);
			savedText.textContent = 'Not saved yet. We will try again.';
			if (sending) {
				show('No internet. We are still trying to send your test. Please keep this page open.' + (timed ? ' Answers must reach us within 1 minute after the time ends.' : ''));
				setTimeout(function () { save(true); }, Math.min(wait, 5000));
			} else {
				show('No internet. Your answers are kept on this device. You can continue the test.');
				plan(wait);
			}
		});
	};
	var submit = function (text) {
		if (sending && over) { return; }
		lock(text);
		save(true);
	};

	/* Buttons */
	form.addEventListener('change', function (e) { if (e.target.type === 'radio') { changed(); } });
	form.addEventListener('submit', function (e) { e.preventDefault(); });
	var opener = find('[data-palette-open]');
	var closePalette = function () {
		if (!palette.classList.contains('open')) { return; }
		palette.classList.remove('open');
		opener.setAttribute('aria-expanded', 'false');
	};
	var confirmFinish = function () {
		var c = draw();
		closePalette();
		ask.querySelector('[data-ask-text]').textContent = c.answered + ' answered, ' + c.empty + ' not answered' + (c.marked ? ', ' + c.marked + ' marked for review' : '') + '.';
		if (ask.showModal) { ask.showModal(); } else if (confirm('Submit this test? You cannot change your answers after you submit.')) { submit('Sending your test…'); }
	};
	form.addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b || over) { return; }
		if (b.dataset.go) { closePalette(); go(+b.dataset.go, true); }
		if ('prev' in b.dataset) { go(at - 1, true); }
		if ('next' in b.dataset) { if (at === qs.length - 1) { confirmFinish(); } else { go(at + 1, true); } }
		if ('clear' in b.dataset) { all('input', qs[at]).forEach(function (r) { r.checked = false; }); changed(); qs[at].querySelector('input').focus(); }
		if ('markQ' in b.dataset) {
			var id = ids[at];
			marked = marked.indexOf(id) > -1 ? marked.filter(function (x) { return x !== id; }) : marked.concat(id);
			changed();
		}
		if ('paletteOpen' in b.dataset) {
			palette.classList.add('open');
			opener.setAttribute('aria-expanded', 'true');
			nums[at].focus();
		}
		if ('paletteClose' in b.dataset) { closePalette(); opener.focus(); }
		if ('finish' in b.dataset) { confirmFinish(); }
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && palette.classList.contains('open')) { closePalette(); opener.focus(); } });
	ask.querySelector('[data-back]').addEventListener('click', function () { ask.close(); });
	ask.querySelector('[data-submit]').addEventListener('click', function () { submit('Sending your test…'); });
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'hidden') { if (n > savedN) { save(false, true); } } else { tick(); }
	});
	window.addEventListener('online', function () { if (n > savedN) { save(false); } });

	/* Timer: the server decides, this only shows it */
	var tick = function () {
		if (!timed || over) { return; }
		var left = Math.max(0, Math.ceil((end - Date.now()) / 1000)), h = Math.floor(left / 3600), m = Math.floor(left / 60) % 60, s = left % 60;
		var box = find('[data-timer]');
		box.textContent = (h ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (s < 10 ? '0' : '') + s;
		box.parentNode.classList.toggle('low', left <= 300);
		[300, 60].forEach(function (x) {
			if (left <= x && left > x - 30 && !warned[x]) { warned[x] = true; say(x === 300 ? '5 minutes left' : '1 minute left'); }
		});
		if (left === 0) { submit('Time is over. Sending your answers…'); }
	};
	go(0);
	if (n > savedN) { plan(500); }
	tick();
	setInterval(tick, 500);
})();
