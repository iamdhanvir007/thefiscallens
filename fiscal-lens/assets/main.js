(function () {
	'use strict';
	document.documentElement.classList.remove('no-js');
	var all = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };

	// Phone menu
	var btn = document.querySelector('.menu-btn'), menu = document.getElementById('site-menu');
	if (btn && menu) {
		var setMenu = function (open) { menu.classList.toggle('open', open); btn.setAttribute('aria-expanded', open); };
		btn.addEventListener('click', function () { setMenu(!menu.classList.contains('open')); });
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && menu.classList.contains('open')) { setMenu(false); btn.focus(); }
		});
	}

	// Filters apply as soon as a choice is made
	all('[data-filters]').forEach(function (form) {
		form.classList.add('auto');
		form.addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') { form.submit(); } });
	});

	// Forms: show that sending is in progress and stop double sending
	all('form[data-busy]').forEach(function (form) {
		var b = form.querySelector('button'), label = b.textContent;
		form.addEventListener('submit', function () { b.disabled = true; b.textContent = form.dataset.busy; });
		window.addEventListener('pageshow', function () { b.disabled = false; b.textContent = label; });
	});

	// The YouTube player loads only when asked for, which saves data
	all('[data-video]').forEach(function (link) {
		link.addEventListener('click', function (e) {
			if (e.ctrlKey || e.metaKey || e.shiftKey) { return; }
			e.preventDefault();
			var box = document.createElement('div'), f = document.createElement('iframe');
			box.className = 'video';
			f.src = 'https://www.youtube-nocookie.com/embed/' + link.dataset.video + '?autoplay=1&rel=0';
			f.title = link.dataset.title;
			f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
			f.allowFullscreen = true;
			f.referrerPolicy = 'strict-origin-when-cross-origin';
			box.appendChild(f);
			link.replaceWith(box);
			f.focus();
		});
	});

	// Progress: in the account when logged in, otherwise on this device
	var KEY = 'fl-done', done = [], canSave = true, me = window.flUser;
	try {
		done = JSON.parse(localStorage.getItem(KEY)) || [];
		if (!Array.isArray(done)) { done = []; }
		localStorage.setItem(KEY, JSON.stringify(done));
	} catch (e) { canSave = false; done = []; }
	var device = done;
	if (me) { done = me.done; canSave = true; }
	var send = function (kind, ids, on) {
		var body = new URLSearchParams({ action: 'fl_save', _ajax_nonce: me.nonce, kind: kind, ids: ids.join(','), on: on ? '1' : '' });
		return fetch(me.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw new Error(); } });
	};
	// One saving button at a time; the page shows only what was really saved
	var press = function (b, kind, id, on, after) {
		b.disabled = true;
		b.textContent = 'Saving…';
		send(kind, [id], on).then(function () { b.disabled = false; after(true); }, function () {
			b.disabled = false; after(false);
			b.textContent = 'Not saved. Tap to try again';
		});
	};
	var isDone = function (id) { return done.indexOf(String(id)) !== -1; };

	all('a[data-lesson]').forEach(function (a) {
		if (isDone(a.dataset.lesson)) {
			a.classList.add('done');
			a.insertAdjacentHTML('beforeend', '<span class="sr"> done</span>');
		}
	});

	var mark = document.querySelector('[data-mark]');
	if (mark && canSave) {
		var draw = function () {
			var d = isDone(mark.dataset.mark);
			mark.textContent = d ? 'Done. Tap to undo' : 'Mark as done';
			mark.className = 'btn ' + (d ? 'btn-line' : 'btn-navy');
		};
		mark.hidden = false;
		mark.removeAttribute('aria-pressed');
		draw();
		mark.addEventListener('click', function () {
			var id = mark.dataset.mark;
			var next = isDone(id) ? done.filter(function (x) { return x !== id; }) : done.concat(id);
			if (me) {
				press(mark, 'done', id, !isDone(id), function (ok) { if (ok) { done = next; } draw(); });
				return;
			}
			done = next;
			localStorage.setItem(KEY, JSON.stringify(done));
			draw();
		});
	}

	all('[data-save]').forEach(function (b) {
		b.addEventListener('click', function () {
			var on = b.dataset.on !== '1';
			press(b, 'saved', b.dataset.save, on, function (ok) {
				if (ok) { b.dataset.on = on ? '1' : '0'; }
				b.textContent = b.dataset.on === '1' ? 'Saved. Tap to remove' : 'Save for later';
			});
		});
	});

	// Dashboard: offer lessons marked on this device before login
	var offer = document.querySelector('[data-device]'), extra = me ? device.filter(function (id) { return !isDone(id); }) : [];
	if (offer && extra.length) {
		var forget = function () { try { localStorage.removeItem(KEY); } catch (e) { /* nothing to remove */ } };
		offer.querySelector('[data-device-text]').textContent = extra.length + (extra.length === 1 ? ' lesson was' : ' lessons were') + ' marked as done on this device before you logged in.';
		offer.hidden = false;
		offer.querySelector('[data-device-no]').addEventListener('click', function () { forget(); offer.hidden = true; });
		offer.querySelector('[data-device-add]').addEventListener('click', function (e) {
			var b = e.target;
			b.disabled = true;
			send('done', extra, true).then(function () { forget(); location.reload(); }, function () { b.disabled = false; b.textContent = 'Not saved. Try again'; });
		});
	}

	var box = document.querySelector('[data-progress]');
	if (box) {
		var list = all('.lesson-list a[data-lesson]'), count = list.filter(function (a) { return isDone(a.dataset.lesson); }).length;
		box.querySelector('[data-done]').textContent = count;
		box.querySelector('progress').value = count;
		var next = list.filter(function (a) { return !isDone(a.dataset.lesson); })[0], go = document.querySelector('[data-continue]');
		if (count && go) {
			go.textContent = next ? 'Continue learning' : 'Watch again';
			go.href = (next || list[0]).href;
		}
	}
})();
