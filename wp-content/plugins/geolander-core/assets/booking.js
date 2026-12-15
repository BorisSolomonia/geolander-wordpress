/* Booking widget: live seasonal quotes + WhatsApp checkout handoff.
 * The server prices everything; this only reflects state. ~2 KB. */
(function () {
	'use strict';
	var cfg = window.glcBooking;
	if (!cfg) return;

	var $ = function (id) { return document.getElementById(id); };
	var fromEl = $('glc-b-from'), toEl = $('glc-b-to'), nameEl = $('glc-b-name'), emailEl = $('glc-b-email');
	var pickupEl = $('glc-b-pickup'), returnEl = $('glc-b-return');
	var pickupTimeEl = $('glc-b-pickup-time'), returnTimeEl = $('glc-b-return-time');
	var lines = $('glc-b-lines'), errEl = $('glc-b-error'), submit = $('glc-b-submit');
	var barDates = $('glc-bar-dates'), barCta = $('glc-bar-cta');
	if (!fromEl || !toEl || !pickupEl || !returnEl || !pickupTimeEl || !returnTimeEl || !submit) return;

	var current = null;
	var currencyContext = null;
	var currencyReady = !window.glcCurrency;
	var busy = false; // guards BOTH the submit button and the sticky-bar CTA
	var quoteVersion = 0, quoteController = null;
	// The lines a customer sees must add up to the total they see. Half a cent is
	// the most two honest sums of the same cents can differ by.
	var HALF_CENT = 0.005;

	// A time field's value as HH:MM, or '' while it is empty or half typed.
	function timeOf(el) {
		var m = /^([01]\d|2[0-3]):[0-5]\d/.exec(el.value || '');
		return m ? m[0] : '';
	}

	// The second check on every total: the server's own lines, added up here, must
	// equal the server's total. If they do not, something is wrong on one side and
	// no figure is shown at all.
	function linesAddUp(q) {
		var parts = [q.rental_total, q.pickup_fee, q.return_fee, q.pickup_time_fee, q.return_time_fee], sum = 0;
		for (var i = 0; i < parts.length; i++) sum += Number(parts[i]) || 0;
		return Math.abs(sum - Number(q.total)) <= HALF_CENT;
	}

	function fmtMoney(value, currency) {
		if (window.glcCurrency) return window.glcCurrency.format(value, currency || (current && current.currency) || cfg.base || 'EUR');
		var rules = cfg.fmt || {};
		var number = Number(value) || 0;
		var amount = (Math.abs(number - Math.round(number)) < 0.001 ? Math.round(number).toString() : number.toFixed(2)).replace(/\B(?=(\d{3})+(?!\d))/g, rules.sep || ',');
		if (rules.decimal && rules.decimal !== '.') amount = amount.replace('.', rules.decimal);
		return rules.symBefore === false ? amount + ' ' + (rules.symbol || '$') : (rules.symbol || '$') + amount;
	}

	// ISO date → the active locale's pattern (mirrors GLC_Format::date).
	function fmtDate(iso) {
		var p = (cfg.fmt && cfg.fmt.datePattern) || 'Y-m-d';
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
		if (!m) return iso;
		var Y = m[1], M = m[2], D = m[3];
		if (p === 'd.m.Y') return D + '.' + M + '.' + Y;
		if (p === 'd/m/Y') return D + '/' + M + '/' + Y;
		if (p === 'M j, Y') {
			var names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
			return names[parseInt(M, 10) - 1] + ' ' + parseInt(D, 10) + ', ' + Y;
		}
		return Y + '-' + M + '-' + D;
	}

	function setError(msg) {
		errEl.textContent = msg || '';
		errEl.hidden = !msg;
		if (msg) {
			lines.hidden = true;
			if ($('glc-b-currency')) $('glc-b-currency').textContent = cfg.i18n.currencyBookingNote || '';
			if ($('glc-bar-total')) $('glc-bar-total').textContent = '';
		}
		submit.disabled = busy || !current || !!msg;
	}

	function refresh() {
		if (!currencyReady) { submit.disabled = true; return; }
		var from = fromEl.value, to = toEl.value;
		var version = ++quoteVersion;
		if (quoteController) quoteController.abort();
		quoteController = new AbortController();
		current = null;
		lines.hidden = true;
		if ($('glc-b-currency')) $('glc-b-currency').textContent = cfg.i18n.currencyBookingNote || '';
		setError('');
		if (barDates) barDates.textContent = '';
		if ($('glc-bar-total')) $('glc-bar-total').textContent = '';
		if (!from || !to || to <= from) { setError(''); submit.disabled = true; return; }
		// Both handover times are part of the price, so nothing is priced without them.
		var pickupTime = timeOf(pickupTimeEl), returnTime = timeOf(returnTimeEl);
		if (!pickupTime || !returnTime) { setError(cfg.i18n.timeError); return; }
		submit.disabled = true;
		fetch(cfg.restQuote + '?car=' + cfg.carId + '&from=' + from + '&to=' + to + '&pickup=' + encodeURIComponent(pickupEl.value) + '&return=' + encodeURIComponent(returnEl.value) + '&pickup_time=' + encodeURIComponent(pickupTime) + '&return_time=' + encodeURIComponent(returnTime) + (currencyContext && currencyContext.token ? '&currency_context=' + encodeURIComponent(currencyContext.token) : ''), { signal: quoteController.signal, cache: 'no-store', credentials: 'same-origin' })
			.then(function (r) { return r.ok ? r.json() : Promise.reject(); })
			.then(function (q) {
				if (version !== quoteVersion) return;
				if (!linesAddUp(q)) { setError(cfg.i18n.quoteError); return; }
				current = q;
				var due = q.settlement || q;
				var note = $('glc-b-currency');
				if (note && cfg.i18n.currencyDue) {
					var values = [due.currency, fmtMoney(due.total, due.currency), fmtMoney(due.prepayment, due.currency), fmtMoney(due.balance, due.currency)];
					note.textContent = (q.currency !== due.currency ? cfg.i18n.currencyEstimate + ' ' : '') + cfg.i18n.currencyDue.replace(/%s/g, function () { return values.shift(); });
				}
				// Reflect only the most recently requested server-priced quote.
				var days = $('glc-b-days');
				if (days) days.textContent = q.days;
				$('glc-b-rental').textContent = fmtMoney(q.rental_total);
				$('glc-b-total').textContent = fmtMoney(q.total);
				$('glc-b-prepayment').textContent = fmtMoney(q.prepayment);
				$('glc-b-balance').textContent = fmtMoney(q.balance);
				// A line that is not shown holds no text either: a hidden "$0" is still a zero on the page.
				$('glc-b-pickup-fee').textContent = q.pickup_fee > 0 ? fmtMoney(q.pickup_fee) : '';
				$('glc-b-return-fee').textContent = q.return_fee > 0 ? fmtMoney(q.return_fee) : '';
				$('glc-b-pickup-row').hidden = !(q.pickup_fee > 0);
				$('glc-b-return-row').hidden = !(q.return_fee > 0);
				// Early or late handover: a line only when there is something to pay.
				$('glc-b-pickup-time-fee').textContent = q.pickup_time_fee > 0 ? fmtMoney(q.pickup_time_fee) : '';
				$('glc-b-return-time-fee').textContent = q.return_time_fee > 0 ? fmtMoney(q.return_time_fee) : '';
				$('glc-b-pickup-time-row').hidden = !(q.pickup_time_fee > 0);
				$('glc-b-return-time-row').hidden = !(q.return_time_fee > 0);
				lines.hidden = false;
				setError('');
				submit.disabled = busy;
				if (barDates) barDates.textContent = fmtDate(from) + ' → ' + fmtDate(to);
				var barTotal = $('glc-bar-total');
				if (barTotal) barTotal.textContent = fmtMoney(q.total);
				// Keep dates in the URL so sharing/back keeps state.
				var url = new URL(window.location);
				url.searchParams.set('from', from);
				url.searchParams.set('to', to);
				history.replaceState(null, '', url);
			})
			.catch(function () {
				if (version === quoteVersion) setError(cfg.i18n.quoteError);
			});
	}

	function checkout() {
		if (!current || busy) return;
		if (!nameEl || !nameEl.value.trim() || !emailEl || !emailEl.checkValidity()) {
			setError(cfg.i18n.customerError);
			if (emailEl && !emailEl.checkValidity()) emailEl.reportValidity();
			return;
		}
		busy = true;
		var submittedQuote = current;
		submit.disabled = true;
		// Open the destination tab synchronously, inside the click gesture, so
		// Safari/Firefox don't treat the later window.open() as an unsolicited
		// popup (the async fetch consumes the user-activation token). We steer
		// this blank tab to the WhatsApp/payment URL once the server responds;
		// if the browser blocked it anyway, fall back to a same-tab navigation.
		var win = window.open('', '_blank');
		if (win) win.opener = null;
		fetch(cfg.restCheckout, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({
				car: cfg.carId,
				from: fromEl.value,
				to: toEl.value,
				pickup: pickupEl.value,
				return: returnEl.value,
				pickup_time: timeOf(pickupTimeEl),
				return_time: timeOf(returnTimeEl),
				name: nameEl.value.trim(),
				email: emailEl.value.trim(),
				quote_token: submittedQuote.quote_token,
				currency_context: currencyContext && currencyContext.token ? currencyContext.token : undefined
			})
		})
			.then(function (r) { return r.ok ? r.json() : Promise.reject(); })
			.then(function (res) {
				busy = false;
				submit.disabled = !current;
				$('glc-b-next-title').textContent = '✓ ' + res.reference + ' — ' + cfg.i18n.nextTitle;
				$('glc-b-next-text').textContent = res.emailSent ? cfg.i18n.receiptSent : cfg.i18n.receiptNotSent;
				$('glc-b-next').hidden = false;
				// Conversion tracking: GA4 event always, Ads conversion when configured.
				if (typeof window.gtag === 'function') {
					window.gtag('event', 'booking_request', {
						currency: submittedQuote.currency || cfg.base || 'EUR',
						value: submittedQuote.total,
						car: cfg.carId
					});
					if (cfg.adsSendTo) {
						window.gtag('event', 'conversion', {
							send_to: cfg.adsSendTo,
							currency: submittedQuote.currency || cfg.base || 'EUR',
							value: submittedQuote.total,
							transaction_id: res.reference
						});
					}
				}
				if (win) { win.location = res.redirect; }
				else { window.location.href = res.redirect; }
			})
			.catch(function () {
				if (win) win.close();
				busy = false;
				current = null;
				setError(cfg.i18n.currencyRefresh || cfg.i18n.quoteError);
			});
	}

	fromEl.addEventListener('change', refresh);
	toEl.addEventListener('change', refresh);
	pickupEl.addEventListener('change', refresh);
	returnEl.addEventListener('change', refresh);
	pickupTimeEl.addEventListener('change', refresh);
	returnTimeEl.addEventListener('change', refresh);
	function customerChanged() {
		if (current && nameEl && nameEl.value.trim() && emailEl && emailEl.checkValidity()) {
			setError('');
			lines.hidden = false;
			submit.disabled = busy;
		}
	}
	if (nameEl) nameEl.addEventListener('input', customerChanged);
	if (emailEl) emailEl.addEventListener('input', customerChanged);
	submit.addEventListener('click', checkout);
	if (barCta) {
		barCta.addEventListener('click', function (e) {
			if (current) { e.preventDefault(); checkout(); }
		});
	}
	if (window.glcCurrency) {
		submit.disabled = true;
		window.glcCurrency.ready.then(function (context) {
			currencyContext = context;
			currencyReady = true;
			[pickupEl, returnEl].forEach(function (select) {
				Array.from(select.options).forEach(function (option) {
					var location = cfg.locations[option.value];
					if (!location || location.state !== 'priced') return;
					var amount = window.glcCurrency.convert(location.fee, 'USD', context.currency, context.fx);
					option.textContent = location.label + ' \u00b7 +' + fmtMoney(amount === null ? location.fee : amount, amount === null ? 'USD' : context.currency);
				});
			});
			refresh();
		});
	} else { refresh(); }
})();
