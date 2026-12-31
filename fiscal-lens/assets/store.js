(function () {
	'use strict';
	var box = document.querySelector('[data-buy]');
	if (!box) { return; }
	var btn = box.querySelector('button'), note = box.querySelector('[data-note]'), label = btn.textContent, d = box.dataset;
	var say = function (t) { note.textContent = t; note.hidden = !t; };
	var ready = function () { btn.disabled = false; btn.textContent = label; };
	var fail = function (e) { ready(); say(e && e.text ? e.text : 'No internet. Please try again. No money was taken.'); };
	var post = function (data) {
		data._ajax_nonce = d.nonce;
		return fetch(d.ajax, { method: 'POST', body: new URLSearchParams(data), credentials: 'same-origin' }).then(function (r) {
			return r.text().then(function (t) {
				var j = null;
				try { j = JSON.parse(t); } catch (e) { /* not our answer */ }
				if (j && j.success) { return j.data; }
				throw { text: j && typeof j.data === 'string' ? j.data : 'This page was open for too long. Please reload it and try again.' };
			});
		});
	};
	var way = function () { var c = box.querySelector('[name=gateway]:checked'); return c ? c.value : ''; };
	var phone = box.querySelector('[data-phone]');
	var showPhone = function () { if (phone) { phone.hidden = way() !== 'payu'; } };
	box.addEventListener('change', function () { say(''); showPhone(); });
	window.addEventListener('pageshow', function (e) { if (e.persisted) { ready(); } showPhone(); });
	showPhone();
	// Razorpay's own payment window. Loaded only when someone buys.
	var load = function () {
		return new Promise(function (ok, no) {
			if (window.Razorpay) { ok(); return; }
			var s = document.createElement('script');
			s.src = 'https://checkout.razorpay.com/v1/checkout.js';
			s.onload = ok;
			s.onerror = function () { s.remove(); no(); };
			document.head.appendChild(s);
		});
	};
	var confirmPaid = function (r, tries) {
		btn.disabled = true;
		btn.textContent = 'Checking the payment…';
		say('Please keep this page open.');
		post({ action: 'fl_paid', order: r.razorpay_order_id, payment: r.razorpay_payment_id, signature: r.razorpay_signature }).then(function () { location.href = d.done; }, function (e) {
			// The payment is made. The Purchases page asks Razorpay again.
			if ((e && e.text) || tries < 1) { location.href = d.done; return; }
			setTimeout(function () { confirmPaid(r, tries - 1); }, 2000);
		});
	};
	btn.addEventListener('click', function () {
		btn.disabled = true;
		btn.textContent = 'Please wait…';
		say('');
		var w = way();
		(w === 'razorpay' ? load() : Promise.resolve()).then(function () {
			return post({ action: 'fl_buy', item: d.buy, gateway: w, phone: phone && w === 'payu' ? phone.querySelector('input').value : '' });
		}).then(function (o) {
			if (o.owned) { location.href = d.done; return; }
			if (o.go) { location.href = o.go; return; }
			if (o.form) { // PayU opens from a form
				var f = document.createElement('form');
				f.method = 'post';
				f.action = o.form.action;
				Object.keys(o.form.fields).forEach(function (k) {
					var i = document.createElement('input');
					i.type = 'hidden'; i.name = k; i.value = o.form.fields[k];
					f.appendChild(i);
				});
				document.body.appendChild(f);
				HTMLFormElement.prototype.submit.call(f);
				return;
			}
			var paid = false;
			new window.Razorpay({
				key: o.key, order_id: o.order, amount: o.amount, currency: 'INR',
				name: 'The Fiscal Lens', description: o.title,
				prefill: { name: o.name, email: o.email },
				theme: { color: '#1F406D' },
				handler: function (r) { paid = true; confirmPaid(r, 4); },
				modal: { ondismiss: function () {
					if (paid) { return; }
					ready();
					say('The payment was not finished. If money was taken, open Purchases in your dashboard after a few minutes.');
				} }
			}).open();
		}).catch(fail);
	});
})();
