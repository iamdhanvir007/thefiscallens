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

	// Progress, kept on this device until student login opens
	var KEY = 'fl-done', done = [], canSave = true;
	try {
		done = JSON.parse(localStorage.getItem(KEY)) || [];
		if (!Array.isArray(done)) { done = []; }
		localStorage.setItem(KEY, JSON.stringify(done));
	} catch (e) { canSave = false; done = []; }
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
			done = isDone(id) ? done.filter(function (x) { return x !== id; }) : done.concat(id);
			localStorage.setItem(KEY, JSON.stringify(done));
			draw();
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
