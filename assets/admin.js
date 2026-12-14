(function ($) {
	'use strict';

	function initSelects(root) {
		$(root).find('.fcp-enhanced-select').selectWoo({
			width: '100%',
			allowClear: true
		});
	}

	function reindexRules() {
		$('.fcp-restrictions-table tbody tr').each(function (index) {
			$(this).find('[name]').each(function () {
				this.name = this.name.replace(/restrictions\]\[\d+\]/, 'restrictions][' + index + ']');
			});
		});
	}

	$(function () {
		initSelects(document);
		$('.fcp-restrictions-table tbody tr').find('td:first').append('<button type="button" class="button-link fcp-remove-rule">Remove rule</button>');

		$('#fcp-add-rule').on('click', function () {
			var $tbody = $('.fcp-restrictions-table tbody');
			var $clone = $tbody.find('tr').first().clone();
			$clone.find('.select2-container').remove();
			$clone.find('.fcp-remove-rule').remove();
			$clone.find('.fcp-enhanced-select')
				.removeClass('select2-hidden-accessible')
				.removeAttr('data-select2-id aria-hidden tabindex')
				.removeData('select2');
			$clone.find('select').val('').trigger('change');
			$clone.find('td:first').append('<button type="button" class="button-link fcp-remove-rule">' + 'Remove rule' + '</button>');
			$tbody.append($clone);
			reindexRules();
			initSelects($clone);
		});

		$(document).on('click', '.fcp-remove-rule', function () {
			var $rows = $('.fcp-restrictions-table tbody tr');
			if ($rows.length > 1) {
				$(this).closest('tr').remove();
				reindexRules();
			}
		});
	});
})(jQuery);
