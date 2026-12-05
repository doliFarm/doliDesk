/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Pages of doliDesk with the class "dolidesk-look": the entry of the left menu of the current page is shown as active
 * (same page and same filter "search_issue"); the chips of the filters set their hidden field and send the form.
 */
jQuery(function ($) {
	if (!$('body').hasClass('dolidesk-look')) {
		return;
	}
	var here = new URL(window.location.href);
	var issue = here.searchParams.get('search_issue') || '';
	$('#id-left .blockvmenufirst a.vmenu, #id-left .blockvmenufirst a.vsmenu').each(function () {
		var url = new URL(this.href, window.location.href);
		if (url.pathname === here.pathname && (url.searchParams.get('search_issue') || '') === issue) {
			$(this).addClass('dd-active');
		}
	});

	// Chips: one value per group (a second click on the chip that is on removes the filter)
	$(document).on('click', 'button.dd-chip[data-field]', function (e) {
		e.preventDefault();
		var field = $('#' + $(this).data('field'));
		var value = String($(this).data('value'));
		field.val($(this).hasClass('dd-on') && value !== '' ? '' : value);
		field.closest('form').trigger('submit');
	});
	$(document).on('click', 'button.dd-more', function (e) {
		e.preventDefault();
		$('#' + $(this).data('target')).toggleClass('dd-hidden');
	});
});
