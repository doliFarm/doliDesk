/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Pages of doliDesk with the class "dolidesk-look": the chips of the filters set their hidden field and send the form;
 * "+ ..." shows the other filters; the search refreshes the results while typing (pause of 300 ms), keeping the focus;
 * the fields with "data-dd-format" (zip, email, phone) are checked while typing, the same rules of dolideskCheckFormats().
 */
jQuery(function ($) {
	if (!$('body').hasClass('dolidesk-look')) {
		return;
	}
	// Chips: one value per group (a second click on the chip that is on removes the filter)
	$(document).on('click', 'button.dd-chip[data-field]', function (e) {
		e.preventDefault();
		var field = $('#' + $(this).data('field'));
		var value = String($(this).data('value'));
		field.val($(this).hasClass('dd-on') && value !== '' ? '' : value);
		field.closest('form').trigger('submit');
	});
	// Search while typing: the results of the same page with the filters of the form, the answers out of order ignored
	var timer = null;
	var seq = 0;
	var last = $('#dd-search-all').val();
	$(document).on('input', '#dd-search-all', function () {
		var input = $(this);
		clearTimeout(timer);
		timer = setTimeout(function () {
			if (input.val() === last) {
				return;
			}
			last = input.val();
			var form = input.closest('form');
			var url = form.attr('action') + '?' + form.serialize();
			var mine = ++seq;
			$.get(url, function (html) {
				if (mine !== seq) {
					return;
				}
				var page = $('<div>').append($.parseHTML(html));
				var target = $('#' + input.data('results'));
				var fresh = page.find('#' + input.data('results'));
				if (fresh.length) {
					target.replaceWith(fresh);
					$('.dd-header').replaceWith(page.find('.dd-header').first());
					if (window.history && window.history.replaceState) {
						window.history.replaceState(null, '', url);
					}
				}
			});
		}, 300);
	});
	// Formats: zip (5 digits in Italy), email, phone; the message under the field, the form not sent with a wrong value
	function ddFormatOk(input) {
		var v = $.trim(input.val());
		if (v === '') {
			return true;
		}
		switch (input.data('dd-format')) {
			case 'zip':
				return (input.data('dd-country') === 'IT' ? /^\d{5}$/ : /^[A-Za-z0-9][A-Za-z0-9 \-]{1,9}$/).test(v);
			case 'email':
				return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
			case 'phone':
				var digits = v.replace(/\D/g, '').length;
				return /^\+?[0-9 ().\/-]+$/.test(v) && digits >= 6 && digits <= 15;
		}
		return true;
	}
	function ddFormatShow(input) {
		var ok = ddFormatOk(input);
		var cell = input.closest('td');
		input.toggleClass('dd-invalid', !ok);
		cell.find('.dd-field-error[data-for="' + input.attr('name') + '"]').remove();
		if (!ok) {
			cell.append($('<div class="dd-field-error">').attr('data-for', input.attr('name')).text(input.data('dd-msg')));
		}
		return ok;
	}
	$(document).on('blur', 'input[data-dd-format]', function () {
		$(this).data('dd-checked', 1);
		ddFormatShow($(this));
	});
	$(document).on('input', 'input[data-dd-format]', function () {
		if ($(this).data('dd-checked')) {
			ddFormatShow($(this));
		}
	});
	$(document).on('submit', 'form', function (e) {
		var first = null;
		$(this).find('input[data-dd-format]').each(function () {
			$(this).data('dd-checked', 1);
			if (!ddFormatShow($(this)) && first === null) {
				first = $(this);
			}
		});
		var submitter = e.originalEvent && e.originalEvent.submitter;
		if (first !== null && !(submitter && submitter.name === 'cancel')) {
			e.preventDefault();
			first.trigger('focus');
		}
	});
	$(document).on('click', 'button.dd-more', function (e) {
		e.preventDefault();
		$('#' + $(this).data('target')).toggleClass('dd-hidden');
	});
});
