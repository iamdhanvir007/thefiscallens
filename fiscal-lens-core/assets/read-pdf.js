// Reads the text of your PDF notes in this browser and sends only the text to your website.
const data = JSON.parse(document.getElementById('fl-read-data').textContent);
const button = document.getElementById('fl-read'), note = document.getElementById('fl-read-note');

const send = async (fields) => {
	const r = await fetch(data.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'fl_pdf_text', _ajax_nonce: data.nonce, ...fields }) });
	const j = await r.json();
	if (!j.success) { throw new Error(j.data); }
	return j.data;
};

const readOne = async (lib, pdf, say) => {
	// Same address, even if the site is opened with http or www
	const url = new URL(pdf.url);
	const doc = await lib.getDocument({ url: location.origin + url.pathname + url.search, isEvalSupported: false }).promise;
	let batch = [], from = 1, chars = 0, bad = 0, size = 0, state = '';
	for (let n = 1; n <= doc.numPages; n++) {
		say('page ' + n + ' of ' + doc.numPages);
		const page = await doc.getPage(n);
		const text = (await page.getTextContent()).items.map((i) => (i.str || '') + (i.hasEOL ? '\n' : '')).join('');
		page.cleanup();
		// Letters that the PDF does not name come out as empty marks
		bad += (text.match(/[\u0000\uFFFD\uE000-\uF8FF]/g) || []).length;
		batch.push(text.replace(/\u0000/g, ''));
		chars += text.trim().length;
		size += text.length;
		if (n === doc.numPages || batch.length === 20 || size > 100000) {
			state = await send({ id: pdf.id, part: pdf.part, url: pdf.url, from, pages: JSON.stringify(batch), last: n === doc.numPages ? 1 : '', total: doc.numPages, chars, bad });
			from = n + 1;
			batch = [];
			size = 0;
		}
	}
	return state;
};

button.addEventListener('click', async () => {
	button.disabled = true;
	let done = 0, bad = 0;
	try {
		const lib = await import(data.lib + 'pdf.min.js');
		lib.GlobalWorkerOptions.workerSrc = data.lib + 'pdf.worker.min.js';
		for (const pdf of data.list) {
			const cell = document.querySelector('[data-pdf="' + pdf.id + pdf.part + '"]');
			note.textContent = 'Reading ' + (done + bad + 1) + ' of ' + data.list.length + '. Please keep this page open.';
			try {
				const result = await readOne(lib, pdf, (t) => { cell.textContent = 'Reading ' + t; });
				cell.textContent = result.state;
				cell.nextElementSibling.textContent = result.start;
				done++;
			} catch (e) {
				cell.textContent = 'This file could not be read. Check that it opens and has no password.';
				bad++;
			}
		}
		note.textContent = 'Finished. ' + done + ' read' + (bad ? ', ' + bad + ' with a problem.' : '.');
	} catch (e) {
		note.textContent = 'The PDF reader could not start. Please use a new version of Chrome, Edge, Firefox or Safari.';
	}
});
