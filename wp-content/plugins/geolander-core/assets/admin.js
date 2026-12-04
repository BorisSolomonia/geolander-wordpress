/*
 * The car edit screen: the gallery picker, and what the server answered when
 * the boxes under the editor were saved.
 */
jQuery(function ($) {
	var cfg = window.glcCarEditor || {};
	var frame;
	var mainPhoto = $('#glc-gallery-main');

	function markMainPhoto() {
		$('#glc-gallery-preview img').removeClass('glc-main-photo')
			.filter(function () { return String($(this).data('photo-id')) === mainPhoto.val(); })
			.addClass('glc-main-photo');
	}
	mainPhoto.on('change', markMainPhoto);
	markMainPhoto();
	$('#glc-gallery-select').on('click', function (e) {
		e.preventDefault();
		if (frame) {
			frame.open();
			return;
		}
		frame = wp.media({
			title: cfg.pickTitle || '',
			multiple: 'add',
			library: { type: 'image' },
		});
		frame.on('open', function () {
			var ids = $('#glc_gallery').val().split(',').filter(Boolean);
			var selection = frame.state().get('selection');
			selection.reset();
			ids.forEach(function (id) {
				var att = wp.media.attachment(id);
				att.fetch();
				selection.add(att);
			});
		});
		frame.on('select', function () {
			var models = frame.state().get('selection').models;
			$('#glc_gallery').val(models.map(function (m) { return m.id; }).join(','));
			var previous = mainPhoto.val();
			var preview = $('#glc-gallery-preview').empty();
			mainPhoto.empty().append($('<option>', { value: '', text: cfg.keepMain }));
			models.forEach(function (m, index) {
				var sizes = m.get('sizes') || {};
				var url = (sizes.thumbnail || sizes.full || {}).url || m.get('url');
				preview.append($('<img>', { src: url, alt: m.get('alt') || '', 'data-photo-id': m.id }));
				mainPhoto.append($('<option>', { value: m.id, text: m.get('title') || String(index + 1) }));
			});
			var stillSelected = models.some(function (m) { return String(m.id) === previous; });
			mainPhoto.val(stillSelected ? previous : (models.length ? String(models[0].id) : '0'));
			if (!models.length) {
				mainPhoto.append($('<option>', { value: '0', text: cfg.noMain })).val('0');
			}
			markMainPhoto();
		});
		frame.open();
	});

	/*
	 * The block editor saves these boxes behind the page and shows nothing of
	 * the answer. The details and the gallery go through a check that refuses a
	 * save made from a page opened before someone else's change: when that
	 * happens the owner has to be told, and when the owner's own save went
	 * through, the page has to learn the car's new revision or its next save
	 * would be refused.
	 */
	var data = window.wp && wp.data;
	/*
	 * The main photo is chosen on the car's own screen, through the same check
	 * as the gallery. The editor's "Featured image" panel would send it past
	 * that check (the server refuses it), so the panel is not offered here.
	 */
	var panels = data && data.dispatch('core/editor');
	if (panels && panels.removeEditorPanel) {
		panels.removeEditorPanel('featured-image');
	}
	var editor = data && data.select('core/edit-post');
	if (!editor || !editor.isSavingMetaBoxes || !cfg.status) {
		return;
	}
	var NOTICE = 'glc-store-notice';
	var saving = false;
	data.subscribe(function () {
		var now = editor.isSavingMetaBoxes();
		var done = saving && !now;
		saving = now;
		if (!done) {
			return;
		}
		window.fetch(cfg.status, { credentials: 'same-origin' })
			.then(function (response) { return response.ok ? response.json() : null; })
			.then(function (answer) {
				if (!answer) {
					return;
				}
				if (answer.refused) {
					data.dispatch('core/notices').createErrorNotice(answer.lines.join(' '), { id: NOTICE, isDismissible: true });
				} else {
					data.dispatch('core/notices').removeNotice(NOTICE);
					// Only a revision this very save produced: the server sends none otherwise.
					if (answer.rev !== null) {
						$('#glc_rev').val(answer.rev);
					}
				}
			})
			.catch(function () {});
	});
});
