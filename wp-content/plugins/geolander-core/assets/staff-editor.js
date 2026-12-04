(function (wp, sections, landing) {
	const el = wp.element.createElement;
	const render = wp.serverSideRender.ServerSideRender || wp.serverSideRender.default || wp.serverSideRender;
	Object.entries(sections).forEach(function ([name, title]) {
		if (wp.blocks.getBlockType(name)) return;
		wp.blocks.registerBlockType(name, {
			apiVersion: 3,
			title,
			category: 'widgets',
			icon: 'layout',
			attributes: name === 'geolander/fleet-grid' ? { count: { type: 'integer', default: -1 } } : {},
			supports: { html: false },
			edit: function (props) {
				return el('div', wp.blockEditor.useBlockProps(),
					el('strong', null, title),
					el(render, { block: name, attributes: props.attributes })
				);
			},
			save: function () { return null; }
		});
	});
	if (!landing) return;
	let saving = false;
	wp.data.subscribe(function () {
		const editor = wp.data.select('core/edit-post');
		const now = Boolean(editor?.isSavingMetaBoxes?.());
		const finished = saving && !now;
		saving = now;
		if (!finished) return;
		fetch(landing.status, { credentials: 'same-origin' })
			.then(response => response.ok ? response.json() : null)
			.then(result => {
				if (!result?.success) return;
				const status = document.getElementById('glc-landing-save-status');
				const link = document.getElementById('glc-landing-public-url');
				if (!status || !link) return;
				status.textContent = result.data.message;
				link.href = result.data.url || '#';
				link.textContent = result.data.url;
				link.parentElement.hidden = !result.data.url;
			})
			.catch(() => {});
	});
})(window.wp, window.glcEditorSections, window.glcLandingEditor);
