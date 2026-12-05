<?php
/**
 * Pinvora Customer-Facing Delivery Checker Widget Template
 *
 * This template can be overridden by copying it to yourtheme/pinvora/checker-widget.php.
 *
 * @package Pinvora/Templates
 * @version 1.0.0
 *
 * @var int    $product_id Current WooCommerce product ID.
 * @var string $widget_title Heading text.
 * @var string $widget_button_text Submit button text.
 * @var string $widget_placeholder Input placeholder.
 * @var string $saved_pincode Remembered PIN code from session.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="pinvora-widget" data-product-id="<?php echo esc_attr( $product_id ); ?>">
	<?php if ( ! empty( $widget_title ) ) : ?>
		<div class="pinvora-widget-header">
			<svg class="pinvora-icon-truck" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/>
				<path d="M15 18H9"/>
				<path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/>
				<circle cx="17" cy="18" r="2"/>
				<circle cx="7" cy="18" r="2"/>
			</svg>
			<span class="pinvora-widget-title"><?php echo esc_html( $widget_title ); ?></span>
		</div>
	<?php endif; ?>

	<div class="pinvora-form">
		<div class="pinvora-input-wrapper">
			<span class="pinvora-input-icon" aria-hidden="true">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
					<circle cx="12" cy="10" r="3"/>
				</svg>
			</span>
			<input
				type="text"
				name="pinvora_pincode"
				class="pinvora-input"
				placeholder="<?php echo esc_attr( $widget_placeholder ); ?>"
				value="<?php echo esc_attr( $saved_pincode ); ?>"
				autocomplete="postal-code"
				maxlength="10"
				inputmode="numeric"
				aria-label="<?php echo esc_attr( $widget_placeholder ); ?>"
			/>
			<button type="button" class="pinvora-button">
				<span class="pinvora-button-text"><?php echo esc_html( $widget_button_text ); ?></span>
				<span class="pinvora-spinner" aria-hidden="true"></span>
			</button>
		</div>
	</div>

	<div class="pinvora-result-container" style="display: none;" aria-live="polite"></div>
</div>
