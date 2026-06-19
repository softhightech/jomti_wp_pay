jQuery(function ($) {
    function getLoadingMessage() {
        return JomtiCheckout.processingMessage || JomtiCheckout.message;
    }

    function isJomtiSelected() {
        const selected = $('input[name="payment_method"]:checked').val();
        return selected === JomtiCheckout.gatewayId;
    }

    $('form.checkout').on('checkout_place_order_' + JomtiCheckout.gatewayId, function () {
        if (!isJomtiSelected()) {
            return true;
        }

        const $button = $('#place_order');
        $button.prop('disabled', true).addClass('processing');
        $button.attr('aria-busy', 'true');

        if ($('#jomti-checkout-loading').length === 0) {
            $('<div id="jomti-checkout-loading" class="jomti-checkout-loading" />')
            .text(getLoadingMessage())
                .appendTo('form.checkout');
        }

        return true;
    });

    $(document.body).on('checkout_error updated_checkout', function () {
        $('#place_order').prop('disabled', false).removeClass('processing');
        $('#place_order').removeAttr('aria-busy');
        $('#jomti-checkout-loading').remove();
    });
});
