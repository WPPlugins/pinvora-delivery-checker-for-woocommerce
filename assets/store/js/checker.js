/**
 * Pinvora Storefront Delivery Checker Interaction Engine
 */
(function ($) {
	'use strict';

	$(function () {
		var storeData = window.pinvoraStoreData || {};

		/**
		 * Perform the AJAX delivery check.
		 *
		 * @param {jQuery} $widget Widget root element.
		 * @param {string} pincode Customer entered PIN code.
		 */
		function checkDelivery($widget, pincode) {
			var $input = $widget.find('.pinvora-input');
			var $btn = $widget.find('.pinvora-button');
			var $result = $widget.find('.pinvora-result-container');
			var productId = $widget.data('product-id') || 0;

			var cleanPin = $.trim(pincode);
			if (!cleanPin) {
				renderError($result, storeData.i18n ? storeData.i18n.emptyPincode : 'Please enter a valid PIN code.');
				$input.trigger('focus');
				return;
			}

			// Set loading state
			$btn.addClass('pinvora-loading').prop('disabled', true);
			$input.prop('disabled', true);
			$result.slideUp(150);

			$.ajax({
				url: storeData.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: {
					action: 'pinvora_check_pincode',
					security: storeData.nonce,
					pincode: cleanPin,
					product_id: productId,
				},
				success: function (res) {
					$btn.removeClass('pinvora-loading').prop('disabled', false);
					$input.prop('disabled', false);

					if (res.success && res.data && res.data.is_serviceable) {
						renderSuccess($result, res.data);
					} else {
						var errorMsg = res.data && res.data.message ? res.data.message : (storeData.i18n ? storeData.i18n.error : 'Delivery not available.');
						renderError($result, errorMsg);
					}
				},
				error: function () {
					$btn.removeClass('pinvora-loading').prop('disabled', false);
					$input.prop('disabled', false);
					renderError($result, storeData.i18n ? storeData.i18n.error : 'Unable to check delivery. Please try again.');
				},
			});
		}

		/**
		 * Render successful delivery result with modern SVG icons and rich badges.
		 */
		function renderSuccess($container, data) {
			var html = '<div class="pinvora-result-success">';
			
			// Main message header with checkmark icon
			html += '<div class="pinvora-result-header">';
			html += '<span class="pinvora-result-icon pinvora-icon-success" aria-hidden="true">';
			html += '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
			html += '</span>';
			html += '<div class="pinvora-result-message">' + escapeHtml(data.message) + '</div>';
			html += '</div>';

			html += '<div class="pinvora-result-badges">';

			// COD Badge
			if (data.is_cod_available) {
				html += '<span class="pinvora-badge pinvora-badge-cod-yes">';
				html += '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
				html += '<span>Cash on Delivery Available</span></span>';
			} else {
				html += '<span class="pinvora-badge pinvora-badge-cod-no">';
				html += '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
				html += '<span>Prepaid Orders Only</span></span>';
			}

			// Delivery Duration Badge
			if (data.duration_days) {
				html += '<span class="pinvora-badge pinvora-badge-duration">';
				html += '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
				html += '<span>' + escapeHtml(data.duration_days) + '</span></span>';
			}

			// Processing Time Badge
			if (data.processing_days && data.processing_days > 0 && data.processing_text) {
				html += '<span class="pinvora-badge pinvora-badge-processing">';
				html += '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>';
				html += '<span>' + escapeHtml(data.processing_text) + '</span></span>';
			}

			// City/State info if available
			if (data.city || data.state) {
				var location = $.trim((data.city || '') + (data.city && data.state ? ', ' : '') + (data.state || ''));
				if (location) {
					html += '<span class="pinvora-badge pinvora-badge-location">';
					html += '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>';
					html += '<span>' + escapeHtml(location) + '</span></span>';
				}
			}

			html += '</div></div>';

			$container.html(html).slideDown(220);
		}

		/**
		 * Render error/unserviceable message.
		 */
		function renderError($container, message) {
			var html = '<div class="pinvora-result-error">';
			html += '<div class="pinvora-result-header">';
			html += '<span class="pinvora-result-icon pinvora-icon-error" aria-hidden="true">';
			html += '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>';
			html += '</span>';
			html += '<div class="pinvora-result-message">' + escapeHtml(message) + '</div>';
			html += '</div>';
			html += '</div>';

			$container.html(html).slideDown(220);
		}

		/**
		 * Helper to escape HTML characters.
		 */
		function escapeHtml(str) {
			if (!str) return '';
			return $('<div>').text(str).html();
		}

		// Bind events to all widgets on the page
		$('.pinvora-widget').each(function () {
			var $widget = $(this);
			var $input = $widget.find('.pinvora-input');
			var $btn = $widget.find('.pinvora-button');

			$btn.on('click', function (e) {
				e.preventDefault();
				checkDelivery($widget, $input.val());
			});

			$input.on('keypress', function (e) {
				if (e.which === 13) {
					e.preventDefault();
					checkDelivery($widget, $input.val());
				}
			});

			// If a saved PIN code is already populated, auto-trigger check
			if ($input.val()) {
				checkDelivery($widget, $input.val());
			}
		});
	});
})(jQuery);
