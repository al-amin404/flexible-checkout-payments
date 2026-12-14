(function ($) {
	'use strict';

	function gatewayLists() {
		var $modes = $('.fcp-payment-modes').first();
		var cash = $modes.attr('data-cash-gateways');
		var online = $modes.attr('data-online-gateways');
		return {
			cash: typeof cash === 'string' ? cash.split(',').filter(Boolean) : (fcpCheckout.cash || []),
			online: typeof online === 'string' ? online.split(',').filter(Boolean) : (fcpCheckout.online || [])
		};
	}

	function selectGateway(mode) {
		var gateways = gatewayLists();
		var ids = mode === 'cod' ? gateways.cash : gateways.online;
		if (!ids.length) return;
		$('#payment input[name="payment_method"]').prop('checked', false);
		var $gateway = $('#payment input[name="payment_method"]').filter(function () {
			return this.value === ids[0];
		}).first();
		if ($gateway.length) $gateway.prop('checked', true).trigger('change');
	}

	function showGateways(mode) {
		var gateways = gatewayLists();
		var allowed = mode === 'cod' ? gateways.cash : gateways.online;
		$('#payment .wc_payment_methods li').hide();
		$('#payment .wc_payment_methods li').each(function () {
			for (var i = 0; i < allowed.length; i++) {
				if ($(this).hasClass('payment_method_' + allowed[i])) {
					$(this).show();
					break;
				}
			}
		});
		$('.fcp-split-options').toggle(mode === 'split');
		$('#payment .wc_payment_methods').toggle(mode !== 'cod');
	}

	function ensureSelectedGateway(mode) {
		var gateways = gatewayLists();
		var allowed = mode === 'cod' ? gateways.cash : gateways.online;
		var $selected = $('#payment input[name="payment_method"]:checked');
		if (!$selected.length || allowed.indexOf($selected.val()) === -1) {
			selectGateway(mode);
		}
	}

	function updateReview() {
		$(document.body).trigger('update_checkout');
	}

	function updateSplitSummary() {
		if (($('input[name="fcp_mode"]:checked').val() || '') !== 'split') return;
		var $percent = $('input[name="fcp_split_percent"]:checked');
		if (!$percent.length) $percent = $('.fcp-percent-buttons input').first();
		var percent = parseInt($percent.val(), 10) || 0;
		var $total = $('.order-total .woocommerce-Price-amount.amount').last();
		var text = $total.text() || '';
		var number = text.replace(/[^\d.,]/g, '').replace(/,(?=\d{3}(?:\D|$))/g, '').replace(',', '.');
		var total = parseFloat(number);
		if (!isFinite(total)) return;
		var pay = total * percent / 100;
		var due = total - pay;
		var symbol = text.replace(/[0-9.,\s]/g, '');
		$('.fcp-pay-now').text(symbol + pay.toFixed(2));
		$('.fcp-due').text(symbol + due.toFixed(2));
	}

	$(document).on('change', 'input[name="fcp_mode"]', function () {
		var mode = $(this).val();
		showGateways(mode);
		selectGateway(mode);
		updateReview();
	});
	$(document).on('change', 'input[name="fcp_split_percent"]', updateReview);
	$(document.body).on('updated_checkout', function () {
		var $mode = $('input[name="fcp_mode"]:checked');
		if ($mode.length) {
			showGateways($mode.val());
			ensureSelectedGateway($mode.val());
		}
		updateSplitSummary();
	});
	$(function () {
		var $mode = $('input[name="fcp_mode"]:checked');
		if ($mode.length) showGateways($mode.val());
		updateSplitSummary();
	});
})(jQuery);
