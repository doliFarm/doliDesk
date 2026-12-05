/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Pages of doliDesk with the class "dolidesk-look": the chips of the filters set their hidden field and send the form;
 * "+ ..." shows the other filters; the search refreshes the results while typing (pause of 300 ms), keeping the focus.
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
	$(document).on('click', 'button.dd-more', function (e) {
		e.preventDefault();
		$('#' + $(this).data('target')).toggleClass('dd-hidden');
	});
});
